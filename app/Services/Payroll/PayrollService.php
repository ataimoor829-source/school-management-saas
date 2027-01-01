<?php

namespace App\Services\Payroll;

use App\Enums\AttendanceStatus;
use App\Enums\CashDirection;
use App\Enums\LeaveType;
use App\Models\CashCategory;
use App\Models\CashEntry;
use App\Models\Holiday;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\SalaryAdvance;
use App\Models\SalaryAdvanceRecovery;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Services\ActivityLogger;
use App\Services\Cash\CashBookService;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Monthly salary sheet.
 *
 *   net = base − (base ÷ working days × unpaid leave days) − advance instalment + allowances − other deductions
 *
 * Unpaid leave days: absent days, leave marked "unpaid", half a day for each
 * half day, and working days before the joining date or after the leaving
 * date. A draft can be rebuilt any time (manual allowances and deductions are
 * kept). Finalizing records the advance recoveries; paying in cash posts each
 * salary to the daily cash book.
 */
class PayrollService
{
    public function __construct(
        private readonly CashBookService $cashBook,
        private readonly ActivityLogger $activity,
    ) {}

    public function prepare(CarbonImmutable $month, int $userId): PayrollRun
    {
        $month = $month->startOfMonth();

        return DB::transaction(function () use ($month, $userId) {
            $run = PayrollRun::query()->whereDate('month', $month)->lockForUpdate()->first();

            if ($run && $run->status !== 'draft') {
                throw ValidationException::withMessages(['month' => 'This month is already finalized.']);
            }

            $workingDays = $this->workingDays($month);
            $run ??= PayrollRun::create(['month' => $month, 'working_days' => count($workingDays), 'created_by' => $userId]);
            $run->update(['working_days' => count($workingDays)]);

            $existing = $run->items()->get()->keyBy('staff_id');
            $staff = Staff::query()
                ->where(fn ($q) => $q->whereNull('joining_date')->orWhereDate('joining_date', '<=', $month->endOfMonth()))
                ->where(fn ($q) => $q->where('is_active', true)->orWhereDate('leaving_date', '>=', $month))
                ->where('base_salary', '>', 0)
                ->get();

            $unpaid = $this->unpaidDays($month, $workingDays, $staff);
            $advances = SalaryAdvance::query()->whereIn('status', ['outstanding', 'partially_recovered'])
                ->whereDate('given_on', '<=', $month->endOfMonth())->orderBy('given_on')->get()->groupBy('staff_id');

            foreach ($staff as $member) {
                $item = $existing->pull($member->id) ?? new PayrollItem(['payroll_run_id' => $run->id, 'staff_id' => $member->id]);
                $item->fill([
                    'base_salary' => $member->base_salary,
                    'working_days' => count($workingDays),
                    'unpaid_leave_days' => $unpaid[$member->id] ?? 0,
                ]);
                $item->leave_deduction = $this->leaveDeduction($item);
                $item->advance_deduction = $this->advanceDue($advances->get($member->id, collect()), $this->beforeAdvance($item));
                $item->net_salary = $this->net($item);
                $item->save();
            }

            // Staff no longer eligible (e.g. salary set to zero).
            PayrollItem::query()->whereIn('id', $existing->pluck('id'))->delete();

            return $this->refreshTotals($run);
        });
    }

    /** @param array{unpaid_leave_days?: float|string, allowances?: int, other_deductions?: int, advance_deduction?: int, notes?: ?string} $data */
    public function updateItem(PayrollItem $item, array $data): PayrollItem
    {
        $run = $item->run;
        if ($run->status !== 'draft') {
            throw ValidationException::withMessages(['allowances' => 'The sheet is finalized. Reopen it to make changes.']);
        }

        $item->fill($data);
        if ((float) $item->unpaid_leave_days > $item->working_days) {
            throw ValidationException::withMessages(['unpaid_leave_days' => 'Cannot exceed the working days.']);
        }
        $item->leave_deduction = $this->leaveDeduction($item);

        $maxAdvance = SalaryAdvance::query()->where('staff_id', $item->staff_id)->whereIn('status', ['outstanding', 'partially_recovered'])->get()->sum(fn ($a) => $a->outstanding());
        if ($item->advance_deduction > $maxAdvance) {
            throw ValidationException::withMessages(['advance_deduction' => 'More than the outstanding advance (PKR '.number_format($maxAdvance).').']);
        }

        $item->net_salary = $this->net($item);
        if ($this->beforeAdvance($item) - $item->advance_deduction < 0) {
            throw ValidationException::withMessages(['other_deductions' => 'Deductions cannot be more than the salary.']);
        }
        $item->save();
        $this->refreshTotals($run);

        return $item;
    }

    public function finalize(PayrollRun $run, int $userId): PayrollRun
    {
        return DB::transaction(function () use ($run, $userId) {
            $run = PayrollRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
            if ($run->status !== 'draft') {
                throw ValidationException::withMessages(['month' => 'Already finalized.']);
            }

            foreach ($run->items()->where('advance_deduction', '>', 0)->get() as $item) {
                $remaining = $item->advance_deduction;
                $advances = SalaryAdvance::query()->where('staff_id', $item->staff_id)->whereIn('status', ['outstanding', 'partially_recovered'])
                    ->orderBy('given_on')->orderBy('id')->lockForUpdate()->get();

                foreach ($advances as $advance) {
                    $take = min($remaining, $advance->outstanding());
                    if ($take <= 0) {
                        continue;
                    }
                    SalaryAdvanceRecovery::create(['salary_advance_id' => $advance->id, 'payroll_item_id' => $item->id, 'amount' => $take]);
                    $advance->recovered_amount += $take;
                    $advance->status = $advance->outstanding() === 0 ? 'recovered' : 'partially_recovered';
                    $advance->save();
                    $remaining -= $take;
                }
            }

            $run->update(['status' => 'finalized', 'finalized_at' => now()]);
            $this->activity->log('payroll.finalized', $run, ['month' => $run->month->format('Y-m'), 'total_net' => $run->total_net, 'by' => $userId]);

            return $run;
        });
    }

    /** Undo a finalize while nobody has been paid yet. */
    public function reopen(PayrollRun $run): PayrollRun
    {
        return DB::transaction(function () use ($run) {
            if ($run->status === 'draft') {
                return $run;
            }
            if ($run->items()->whereNotNull('paid_on')->exists()) {
                throw ValidationException::withMessages(['month' => 'Some salaries are already paid; the sheet cannot be reopened.']);
            }

            $recoveries = SalaryAdvanceRecovery::query()->whereIn('payroll_item_id', $run->items()->pluck('id'))->with('advance')->get();
            foreach ($recoveries as $recovery) {
                $advance = $recovery->advance;
                $advance->recovered_amount -= $recovery->amount;
                $advance->status = $advance->recovered_amount > 0 ? 'partially_recovered' : 'outstanding';
                $advance->save();
                $recovery->delete();
            }

            $run->update(['status' => 'draft', 'finalized_at' => null]);

            return $run;
        });
    }

    /** @param Collection<int, PayrollItem> $items */
    public function pay(PayrollRun $run, Collection $items, string $method, CarbonImmutable $paidOn, int $userId): int
    {
        if ($run->status === 'draft') {
            throw ValidationException::withMessages(['month' => 'Finalize the salary sheet before paying.']);
        }

        return DB::transaction(function () use ($run, $items, $method, $paidOn, $userId) {
            $count = 0;

            foreach ($items->whereNull('paid_on') as $item) {
                $item->update(['payment_method' => $method, 'paid_on' => $paidOn]);

                if ($method === 'cash' && $item->net_salary > 0) {
                    CashEntry::create([
                        'entry_date' => $this->cashBook->postingDate($paidOn),
                        'direction' => CashDirection::Out,
                        'cash_category_id' => CashCategory::system(CashCategory::SALARY)->id,
                        'amount' => $item->net_salary,
                        'description' => 'Salary '.$run->month->format('M Y').' - '.$item->staff->name,
                        'party_name' => $item->staff->name,
                        'source_type' => $item->getMorphClass(),
                        'source_id' => $item->id,
                        'recorded_by' => $userId,
                    ]);
                }
                $count++;
            }

            if (! $run->items()->whereNull('paid_on')->exists()) {
                $run->update(['status' => 'paid']);
            }

            return $count;
        });
    }

    /** @param array{staff_id: int, amount: int, given_on: string, monthly_installment?: ?int, reason?: ?string, method: string} $data */
    public function giveAdvance(array $data, int $userId): SalaryAdvance
    {
        return DB::transaction(function () use ($data, $userId) {
            $advance = SalaryAdvance::create([
                ...collect($data)->except('method')->all(),
                'approved_by' => $userId,
            ]);

            if ($data['method'] === 'cash') {
                CashEntry::create([
                    'entry_date' => $this->cashBook->postingDate(CarbonImmutable::parse($data['given_on'])->startOfDay()),
                    'direction' => CashDirection::Out,
                    'cash_category_id' => CashCategory::system(CashCategory::SALARY_ADVANCE)->id,
                    'amount' => $advance->amount,
                    'description' => 'Salary advance - '.$advance->staff->name.($advance->reason ? " ({$advance->reason})" : ''),
                    'party_name' => $advance->staff->name,
                    'source_type' => $advance->getMorphClass(),
                    'source_id' => $advance->id,
                    'recorded_by' => $userId,
                ]);
            }

            return $advance;
        });
    }

    /** @return list<CarbonImmutable> */
    public function workingDays(CarbonImmutable $month): array
    {
        $weekdays = array_map('intval', tenant()->schoolOrFail()->working_days ?: [1, 2, 3, 4, 5, 6]);
        $holidays = Holiday::query()->whereDate('date', '>=', $month)->whereDate('date', '<=', $month->endOfMonth())
            ->pluck('date')->map(fn ($d) => CarbonImmutable::parse($d)->toDateString())->flip();

        $days = [];
        foreach (CarbonPeriod::create($month, $month->endOfMonth()) as $day) {
            $day = CarbonImmutable::parse($day);
            if (in_array($day->isoWeekday(), $weekdays, true) && ! $holidays->has($day->toDateString())) {
                $days[] = $day;
            }
        }

        return $days;
    }

    /**
     * @param  list<CarbonImmutable>  $workingDays
     * @param  Collection<int, Staff>  $staff
     * @return array<int, float>
     */
    private function unpaidDays(CarbonImmutable $month, array $workingDays, Collection $staff): array
    {
        $working = collect($workingDays)->map->toDateString()->flip();
        $marks = StaffAttendance::query()->whereIn('staff_id', $staff->pluck('id'))
            ->whereDate('date', '>=', $month)->whereDate('date', '<=', $month->endOfMonth())->get()->groupBy('staff_id');

        $result = [];
        foreach ($staff as $member) {
            $days = 0.0;
            foreach ($marks->get($member->id, collect()) as $mark) {
                if (! $working->has($mark->date->toDateString())) {
                    continue;
                }
                $days += match (true) {
                    $mark->status === AttendanceStatus::Absent => 1.0,
                    $mark->status === AttendanceStatus::Leave && $mark->leave_type === LeaveType::Unpaid => 1.0,
                    $mark->status === AttendanceStatus::HalfDay => 0.5,
                    default => 0.0,
                };
            }
            foreach ($workingDays as $day) {
                if (($member->joining_date && $day->lt($member->joining_date)) || ($member->leaving_date && $day->gt($member->leaving_date))) {
                    $days += 1.0;
                }
            }
            $result[$member->id] = min($days, (float) count($workingDays));
        }

        return $result;
    }

    /** @param Collection<int, SalaryAdvance> $advances */
    private function advanceDue(Collection $advances, int $available): int
    {
        $due = $advances->sum(fn (SalaryAdvance $a) => min($a->outstanding(), $a->monthly_installment ?: $a->outstanding()));

        return max(0, min($due, $available));
    }

    private function leaveDeduction(PayrollItem $item): int
    {
        return $item->working_days > 0 ? (int) round($item->base_salary / $item->working_days * (float) $item->unpaid_leave_days) : 0;
    }

    private function beforeAdvance(PayrollItem $item): int
    {
        return $item->base_salary - $item->leave_deduction + (int) $item->allowances - (int) $item->other_deductions;
    }

    private function net(PayrollItem $item): int
    {
        return max(0, $this->beforeAdvance($item) - (int) $item->advance_deduction);
    }

    private function refreshTotals(PayrollRun $run): PayrollRun
    {
        $items = $run->items()->get();
        $gross = $items->sum(fn ($i) => $i->base_salary + $i->allowances);

        $run->update([
            'total_gross' => $gross,
            'total_deductions' => $gross - $items->sum('net_salary'),
            'total_net' => $items->sum('net_salary'),
        ]);

        return $run;
    }
}
