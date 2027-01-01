<?php

namespace App\Services\Cash;

use App\Enums\CashDirection;
use App\Models\CashCategory;
use App\Models\CashEntry;
use App\Models\CashRegisterDay;
use App\Services\ActivityLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The daily petty-cash register.
 *
 * Each day opens with the last closed day's closing balance plus the net of
 * any days in between that were never closed. Closing a day records the cash
 * physically counted, the amount handed to the owner and the variance; the
 * remainder is carried forward. A closed day is frozen: later postings that
 * belong to it (a backdated receipt, a voided receipt) go into the first open
 * day instead, so closed totals never change.
 */
class CashBookService
{
    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * @return array{date: CarbonImmutable, opening: int, total_in: int, total_out: int, expected: int, register: ?CashRegisterDay, entries: Collection<int, CashEntry>}
     */
    public function day(CarbonImmutable $date): array
    {
        $register = $this->registerFor($date);

        $entries = CashEntry::query()->with(['category', 'recorder'])->whereDate('entry_date', $date)
            ->orderBy('created_at')->orderBy('id')->get();
        $valid = $entries->whereNull('voided_at');
        $totalIn = (int) $valid->where('direction', CashDirection::In)->sum('amount');
        $totalOut = (int) $valid->where('direction', CashDirection::Out)->sum('amount');
        $opening = $register?->isClosed() ? $register->opening_balance : $this->openingFor($date);

        return [
            'date' => $date,
            'opening' => $opening,
            'total_in' => $totalIn,
            'total_out' => $totalOut,
            'expected' => $opening + $totalIn - $totalOut,
            'register' => $register,
            'entries' => $entries,
        ];
    }

    /** Cash in hand at the start of a day. */
    public function openingFor(CarbonImmutable $date): int
    {
        $lastClosed = CashRegisterDay::query()->whereNotNull('closed_at')->whereDate('date', '<', $date)->latest('date')->first();

        $net = CashEntry::query()->valid()->whereDate('entry_date', '<', $date)
            ->when($lastClosed, fn ($q) => $q->whereDate('entry_date', '>', $lastClosed->date))
            ->selectRaw('COALESCE(SUM(CASE WHEN direction = ? THEN amount ELSE -amount END), 0) as net', [CashDirection::In->value])
            ->value('net');

        return (int) ($lastClosed?->closing_balance ?? 0) + (int) $net;
    }

    public function isClosed(CarbonImmutable $date): bool
    {
        return (bool) $this->registerFor($date)?->isClosed();
    }

    /** The date a posting for $date should use: $date itself, or today if $date is already closed. */
    public function postingDate(CarbonImmutable $date): CarbonImmutable
    {
        if (! $this->isClosed($date)) {
            return $date;
        }

        $today = CarbonImmutable::today();
        if ($this->isClosed($today)) {
            throw ValidationException::withMessages(['entry_date' => "Today's cash register is already closed. Ask the owner to reopen it."]);
        }

        return $today;
    }

    /** @param array{entry_date: string, cash_category_id: int, amount: int, description?: ?string, party_name?: ?string, reference_no?: ?string, client_uuid?: ?string} $data */
    public function record(array $data, int $userId): CashEntry
    {
        if (! empty($data['client_uuid']) && ($existing = CashEntry::query()->where('client_uuid', $data['client_uuid'])->first())) {
            return $existing;
        }

        $date = CarbonImmutable::parse($data['entry_date'])->startOfDay();
        $this->ensureOpen($date);

        $category = CashCategory::query()->findOrFail($data['cash_category_id']);

        return CashEntry::create([
            ...$data,
            'entry_date' => $date,
            'direction' => $category->direction,
            'recorded_by' => $userId,
        ]);
    }

    public function void(CashEntry $entry, string $reason, int $userId): void
    {
        if ($entry->voided_at) {
            throw ValidationException::withMessages(['reason' => 'This entry is already void.']);
        }
        if ($entry->fee_payment_id || $entry->source_type) {
            throw ValidationException::withMessages(['reason' => 'This entry was posted automatically. Void the receipt or salary it came from instead.']);
        }
        $this->ensureOpen($entry->entry_date->toImmutable());

        $entry->forceFill(['voided_at' => now(), 'voided_by' => $userId, 'void_reason' => $reason])->save();
        $this->activity->log('cash.voided', $entry, ['amount' => $entry->amount, 'reason' => $reason]);
    }

    public function close(CarbonImmutable $date, int $countedCash, int $handedToOwner, ?string $notes, int $userId): CashRegisterDay
    {
        return DB::transaction(function () use ($date, $countedCash, $handedToOwner, $notes, $userId) {
            if ($date->isAfter(CarbonImmutable::today())) {
                throw ValidationException::withMessages(['counted_cash' => 'You cannot close a future day.']);
            }
            if (CashRegisterDay::query()->whereNotNull('closed_at')->whereDate('date', '>', $date)->exists()) {
                throw ValidationException::withMessages(['counted_cash' => 'A later day is already closed. Reopen it first.']);
            }
            $unclosed = $this->earliestUnclosedDayWithEntries($date);
            if ($unclosed) {
                throw ValidationException::withMessages(['counted_cash' => "Close {$unclosed->format('d/m/Y')} first: it has entries and is still open."]);
            }
            if ($handedToOwner > $countedCash) {
                throw ValidationException::withMessages(['handed_to_owner' => 'You cannot hand over more cash than was counted.']);
            }

            $day = $this->day($date);
            $register = $this->registerFor($date, lock: true) ?? new CashRegisterDay(['date' => $date]);

            if ($register->isClosed()) {
                throw ValidationException::withMessages(['counted_cash' => 'This day is already closed.']);
            }

            $register->fill([
                'opening_balance' => $day['opening'],
                'total_in' => $day['total_in'],
                'total_out' => $day['total_out'],
                'expected_closing' => $day['expected'],
                'counted_cash' => $countedCash,
                'variance' => $countedCash - $day['expected'],
                'handed_to_owner' => $handedToOwner,
                'closing_balance' => $countedCash - $handedToOwner,
                'notes' => $notes,
                'closed_by' => $userId,
                'closed_at' => now(),
            ])->save();

            if ($register->variance !== 0) {
                $this->activity->log('cash.variance', $register, ['variance' => $register->variance, 'date' => $date->toDateString()]);
            }

            return $register;
        });
    }

    public function reopen(CarbonImmutable $date, int $userId): void
    {
        $register = $this->registerFor($date);

        if (! $register?->isClosed()) {
            throw ValidationException::withMessages(['date' => 'This day is not closed.']);
        }
        if (CashRegisterDay::query()->whereNotNull('closed_at')->whereDate('date', '>', $date)->exists()) {
            throw ValidationException::withMessages(['date' => 'Reopen the later closed days first, newest first.']);
        }

        $register->forceFill(['closed_at' => null, 'closed_by' => null, 'counted_cash' => null, 'variance' => null, 'closing_balance' => null, 'handed_to_owner' => 0])->save();
        $this->activity->log('cash.reopened', $register, ['date' => $date->toDateString(), 'by' => $userId]);
    }

    private function ensureOpen(CarbonImmutable $date): void
    {
        if ($this->isClosed($date)) {
            throw ValidationException::withMessages(['entry_date' => "The register for {$date->format('d/m/Y')} is closed."]);
        }
    }

    private function registerFor(CarbonImmutable $date, bool $lock = false): ?CashRegisterDay
    {
        return CashRegisterDay::query()->whereDate('date', $date)->when($lock, fn ($q) => $q->lockForUpdate())->first();
    }

    private function earliestUnclosedDayWithEntries(CarbonImmutable $before): ?CarbonImmutable
    {
        $lastClosed = CashRegisterDay::query()->whereNotNull('closed_at')->whereDate('date', '<', $before)->latest('date')->value('date');

        $date = CashEntry::query()->valid()->whereDate('entry_date', '<', $before)
            ->when($lastClosed, fn ($q) => $q->whereDate('entry_date', '>', $lastClosed))
            ->min('entry_date');

        return $date ? CarbonImmutable::parse($date)->startOfDay() : null;
    }
}
