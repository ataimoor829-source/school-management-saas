<?php

namespace App\Services\Fees;

use App\Enums\ChallanLineType;
use App\Enums\ChallanStatus;
use App\Enums\ChallanType;
use App\Jobs\GenerateChallansForFamilies;
use App\Models\AcademicSession;
use App\Models\ChallanBatch;
use App\Models\Family;
use App\Models\FeeChallan;
use App\Models\FeeHead;
use App\Models\School;
use App\Models\Student;
use App\Services\ActivityLogger;
use App\Services\Fees\Data\ChallanLine;
use App\Services\Fees\Data\ChallanOptions;
use App\Services\NumberSequence;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Bus\Batch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Monthly challan generation with arrears carry-forward.
 *
 * For each family (or each student, when the school bills per student):
 *  - skip if a challan for that month already exists (dedupe_key);
 *  - close every open challan as `carried_forward`, moving its balance onto the
 *    new challan as one arrears line (plus a late fee if it was overdue);
 *  - add this month's charges/discounts from FeeCalculator;
 *  - apply any advance the family paid earlier.
 * Each family runs in its own transaction with the family row locked, so a
 * payment being collected at the counter can't interleave with generation.
 */
class FeeChallanService
{
    public const FAMILIES_PER_JOB = 25;

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly FeeCalculator $calculator,
        private readonly NumberSequence $numbers,
        private readonly PaymentService $payments,
        private readonly ActivityLogger $activity,
    ) {}

    // ------------------------------------------------------------------ batches

    /**
     * Start a batch for the whole school, one class, or one section.
     * Family grouping: a family is included if ANY active child is in scope, and
     * its challan covers all siblings (one challan per family per month).
     */
    public function startBatch(
        CarbonInterface $month,
        ?int $classId = null,
        ?int $sectionId = null,
        ?CarbonInterface $issueDate = null,
        ?CarbonInterface $dueDate = null,
        ?int $userId = null,
        bool $queue = true,
    ): ChallanBatch {
        $school = $this->tenant->schoolOrFail();
        $options = ChallanOptions::forMonth($school, $month, $issueDate, $dueDate, null, $userId);

        $familyIds = Student::query()
            ->active()
            ->whereDate('admission_date', '<=', $options->billingMonth->endOfMonth())
            ->when($classId, fn ($q) => $q->where('school_class_id', $classId))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->distinct()
            ->orderBy('family_id')
            ->pluck('family_id');

        $batch = ChallanBatch::create([
            'billing_month' => $options->billingMonth,
            'scope' => $sectionId ? 'section' : ($classId ? 'class' : 'school'),
            'school_class_id' => $classId,
            'section_id' => $sectionId,
            'issue_date' => $options->issueDate,
            'due_date' => $options->dueDate,
            'status' => ChallanBatch::PENDING,
            'expected_count' => $familyIds->count(),
            'created_by' => $userId,
        ]);

        if ($familyIds->isEmpty()) {
            $batch->update(['status' => ChallanBatch::COMPLETED, 'completed_at' => now()]);

            return $batch;
        }

        if (! $queue) {
            $batch->update(['status' => ChallanBatch::PROCESSING, 'started_at' => now()]);
            $this->processFamilies($batch, $familyIds->all());
            $batch->refresh()->update(['status' => ChallanBatch::COMPLETED, 'completed_at' => now()]);

            return $batch;
        }

        // Mark as processing BEFORE dispatch: on a sync queue the whole batch (and its
        // `finally` callback) runs inside dispatch() and must not be overwritten after.
        $batch->update(['status' => ChallanBatch::PROCESSING, 'started_at' => now()]);
        $batchId = $batch->id;
        $jobs = $familyIds->chunk(self::FAMILIES_PER_JOB)
            ->map(fn (Collection $ids) => new GenerateChallansForFamilies($batchId, $ids->values()->all()))
            ->all();

        $busBatch = Bus::batch($jobs)
            ->name("challans:{$school->slug}:{$options->billingMonth->format('Y-m')}")
            ->allowFailures()
            ->finally(static function (Batch $bus) use ($batchId): void {
                ChallanBatch::acrossSchools()->whereKey($batchId)->update([
                    'status' => $bus->failedJobs > 0 ? ChallanBatch::FAILED : ChallanBatch::COMPLETED,
                    'completed_at' => now(),
                ]);
            })
            ->dispatch();

        ChallanBatch::query()->whereKey($batchId)->update(['job_batch_id' => $busBatch->id]);

        return $batch;
    }

    /** Called by the queued job for one chunk of families; updates batch counters atomically. */
    public function processFamilies(ChallanBatch $batch, array $familyIds): void
    {
        $options = new ChallanOptions(
            CarbonImmutable::instance($batch->billing_month),
            CarbonImmutable::instance($batch->issue_date),
            CarbonImmutable::instance($batch->due_date),
            CarbonImmutable::instance($batch->due_date)->endOfMonth()->startOfDay(),
            $batch->id,
            $batch->created_by,
        );

        $generated = $skipped = $failed = $amount = 0;
        $errors = [];

        foreach (Family::query()->whereIn('id', $familyIds)->get() as $family) {
            try {
                $challans = $this->generateForFamily($family, $options);

                if ($challans->isEmpty()) {
                    $skipped++;
                } else {
                    $generated++;
                    $amount += $challans->sum('total_amount');
                }
            } catch (Throwable $e) {
                $failed++;
                $errors[] = "{$family->family_code}: {$e->getMessage()}";
                report($e);
            }
        }

        ChallanBatch::query()->whereKey($batch->id)->update([
            'generated_count' => DB::raw('generated_count + '.$generated),
            'skipped_count' => DB::raw('skipped_count + '.$skipped),
            'failed_count' => DB::raw('failed_count + '.$failed),
            'total_amount' => DB::raw('total_amount + '.$amount),
        ]);

        if ($errors !== []) {
            $batch->refresh();
            $batch->update(['error' => ltrim($batch->error."\n".implode("\n", $errors))]);
        }
    }

    // --------------------------------------------------------------- per family

    /**
     * Generate the month's challan(s) for one family. Returns the challans created
     * (empty when skipped: already generated, or nothing to bill).
     *
     * @return Collection<int, FeeChallan>
     */
    public function generateForFamily(Family $family, ChallanOptions $options): Collection
    {
        return DB::transaction(function () use ($family, $options) {
            $family = Family::query()->whereKey($family->id)->lockForUpdate()->firstOrFail();
            $school = $this->tenant->schoolOrFail();
            $session = AcademicSession::forDate($options->billingMonth) ?? AcademicSession::current();

            $siblings = $family->activeStudents()
                ->with(['schoolClass', 'transportRoute'])
                ->whereDate('admission_date', '<=', $options->billingMonth->endOfMonth())
                ->get();

            $groups = $school->challan_grouping === 'student'
                ? $siblings->sortBy('id')->values()->map(fn (Student $s) => collect([$s]))
                : collect([$siblings]);

            if ($groups->isEmpty()) {
                $groups = collect([collect()]);   // no active children: may still carry arrears
            }

            $created = collect();

            foreach ($groups->values() as $index => $students) {
                $studentId = $school->challan_grouping === 'student' ? $students->first()?->id : null;
                $dedupeKey = $options->dedupeKey($family->id, $studentId);

                if (FeeChallan::query()->where('dedupe_key', $dedupeKey)->exists()) {
                    continue;
                }

                $toCarry = FeeChallan::query()
                    ->where('family_id', $family->id)
                    ->open()
                    ->when($school->challan_grouping === 'student', fn ($q) => $q->where(
                        fn ($q) => $q->where('student_id', $studentId)
                            ->when($index === 0, fn ($q) => $q->orWhereNull('student_id'))
                    ))
                    ->orderBy('due_date')->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                // When a student-grouped family has no active children, don't emit empty challans.
                if ($students->isEmpty() && $toCarry->isEmpty()) {
                    continue;
                }

                $lines = $this->calculator->linesFor($students, $siblings, $options->billingMonth, $session);
                array_push($lines, ...$this->arrearsLines($toCarry, $options, $school));

                if ($lines === [] || ($students->isEmpty() && $toCarry->sum('balance') === 0)) {
                    continue;
                }

                $challan = $this->persist($family, $studentId, $session, ChallanType::Monthly, $options, $lines, $dedupeKey);
                $this->carryForward($toCarry, $challan);
                $this->payments->applyAdvances($family, $challan);

                $created->push($challan->refresh());
            }

            return $created;
        });
    }

    /**
     * Imported opening arrears for a family (onboarding). Stays open until paid
     * or carried into the next monthly challan.
     */
    public function createOpeningBalance(Family $family, int $amount, CarbonInterface $asOf, ?string $note = null, ?int $userId = null): FeeChallan
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Opening balance must be more than zero.']);
        }

        return DB::transaction(function () use ($family, $amount, $asOf, $note, $userId) {
            $date = CarbonImmutable::instance($asOf)->startOfDay();
            $options = new ChallanOptions($date->startOfMonth(), $date, $date, $date->endOfMonth()->startOfDay(), null, $userId);
            $line = new ChallanLine(ChallanLineType::Arrears, $note ?: 'Opening balance (previous dues)', $amount, descriptionUr: 'سابقہ بقایا جات');

            $challan = $this->persist($family, null, AcademicSession::forDate($date), ChallanType::OpeningBalance, $options, [$line], null);
            $this->activity->log('challan.opening_balance', $challan, ['amount' => $amount]);

            return $challan;
        });
    }

    /**
     * One-off challan (admission, trip, fine) outside the monthly cycle.
     *
     * @param  list<ChallanLine>  $lines
     */
    public function createAdHoc(Family $family, array $lines, CarbonInterface $dueDate, ChallanType $type = ChallanType::AdHoc, ?int $studentId = null, ?int $userId = null): FeeChallan
    {
        return DB::transaction(function () use ($family, $lines, $dueDate, $type, $studentId, $userId) {
            $due = CarbonImmutable::instance($dueDate)->startOfDay();
            $options = new ChallanOptions(now()->toImmutable()->startOfMonth(), now()->toImmutable()->startOfDay(), $due, $due->endOfMonth()->startOfDay(), null, $userId);

            $challan = $this->persist($family, $studentId, AcademicSession::current(), $type, $options, $lines, null);
            $this->payments->applyAdvances($family, $challan);

            return $challan->refresh();
        });
    }

    /**
     * Cancel a challan that has no payments against it. Challans it had absorbed
     * as arrears are reopened with their balances restored.
     */
    public function cancel(FeeChallan $challan, string $reason, ?int $userId = null): FeeChallan
    {
        return DB::transaction(function () use ($challan, $reason, $userId) {
            Family::query()->whereKey($challan->family_id)->lockForUpdate()->first();
            $challan = FeeChallan::query()->whereKey($challan->id)->lockForUpdate()->firstOrFail();

            if ($challan->status === ChallanStatus::Cancelled) {
                return $challan;
            }

            if ($challan->status === ChallanStatus::CarriedForward) {
                throw new RuntimeException('This challan was carried into a later challan; cancel the later challan first.');
            }

            if ($challan->paid_amount > 0) {
                throw new RuntimeException('Void the payments on this challan before cancelling it.');
            }

            foreach ($challan->carriedFrom()->lockForUpdate()->get() as $source) {
                $source->forceFill([
                    'status' => ChallanStatus::Unpaid,      // re-resolved below
                    'carried_forward_to_id' => null,
                    'carried_forward_amount' => 0,
                ]);
                ChallanStatusResolver::apply($source)->save();
            }

            $challan->forceFill([
                'status' => ChallanStatus::Cancelled,
                'balance' => 0,
                'dedupe_key' => null,
                'cancelled_at' => now(),
                'cancelled_by' => $userId,
                'cancel_reason' => $reason,
            ])->save();

            $this->activity->log('challan.cancelled', $challan, [
                'challan_no' => $challan->challan_no,
                'total_amount' => $challan->total_amount,
                'reason' => $reason,
            ], $userId);

            return $challan;
        });
    }

    /** Daily sweep: open challans past due date become `overdue`. Returns rows changed. */
    public function markOverdue(?CarbonInterface $today = null): int
    {
        $today = ($today ?? now())->toDateString();

        return FeeChallan::query()
            ->whereIn('status', [ChallanStatus::Unpaid, ChallanStatus::Partial])
            ->where('balance', '>', 0)
            ->whereDate('due_date', '<', $today)
            ->update(['status' => ChallanStatus::Overdue, 'updated_at' => now()]);
    }

    /** Late fee a school charges on one overdue challan as of a date. */
    public function lateFeeFor(FeeChallan $challan, School $school, CarbonInterface $asOf): int
    {
        if ($challan->balance <= 0 || ! $challan->due_date->lt($asOf->copy()->startOfDay())) {
            return 0;
        }

        $days = (int) $challan->due_date->diffInDays($asOf->copy()->startOfDay());
        $fee = (int) $school->late_fee_fixed + $days * (int) $school->late_fee_per_day;

        return $school->late_fee_cap !== null ? min($fee, (int) $school->late_fee_cap) : $fee;
    }

    // ------------------------------------------------------------------ helpers

    /** @return list<ChallanLine> */
    private function arrearsLines(Collection $toCarry, ChallanOptions $options, School $school): array
    {
        $balance = (int) $toCarry->sum('balance');

        if ($balance <= 0) {
            return [];
        }

        $refs = $toCarry->pluck('challan_no')->take(4)->implode(', ').($toCarry->count() > 4 ? ', …' : '');
        $lines = [new ChallanLine(ChallanLineType::Arrears, "Arrears ({$refs})", $balance, descriptionUr: 'بقایا جات')];

        // Opening balances are imported history, not late payments: no late fee on them.
        $lateFee = $toCarry
            ->reject(fn (FeeChallan $c) => $c->type === ChallanType::OpeningBalance)
            ->sum(fn (FeeChallan $c) => $this->lateFeeFor($c, $school, $options->issueDate));

        if ($lateFee > 0) {
            $lines[] = new ChallanLine(
                ChallanLineType::LateFee,
                'Late payment fine',
                $lateFee,
                feeHeadId: FeeHead::byCode(FeeHead::LATE_FEE)?->id,
                descriptionUr: 'جرمانہ تاخیر',
            );
        }

        return $lines;
    }

    /** @param list<ChallanLine> $lines */
    private function persist(
        Family $family,
        ?int $studentId,
        ?AcademicSession $session,
        ChallanType $type,
        ChallanOptions $options,
        array $lines,
        ?string $dedupeKey,
    ): FeeChallan {
        $sum = fn (ChallanLineType ...$types) => (int) collect($lines)
            ->filter(fn (ChallanLine $l) => in_array($l->type, $types, true))
            ->sum('amount');

        $current = $sum(ChallanLineType::Charge);
        $discount = min($current, -$sum(ChallanLineType::Discount));
        $arrears = $sum(ChallanLineType::Arrears, ChallanLineType::Adjustment);
        $late = $sum(ChallanLineType::LateFee);
        $total = max(0, $current - $discount + $arrears + $late);

        $challan = new FeeChallan([
            'family_id' => $family->id,
            'student_id' => $studentId,
            'academic_session_id' => $session?->id,
            'challan_batch_id' => $options->batchId,
            'challan_no' => $this->numbers->challanNo($options->issueDate),
            'type' => $type,
            'billing_month' => $type === ChallanType::Monthly ? $options->billingMonth : null,
            'issue_date' => $options->issueDate,
            'due_date' => $options->dueDate,
            'valid_until' => $options->validUntil,
            'current_charges' => $current,
            'discount_amount' => $discount,
            'arrears_amount' => $arrears,
            'late_fee_amount' => $late,
            'total_amount' => $total,
            'paid_amount' => 0,
            'status' => ChallanStatus::Unpaid,
            'dedupe_key' => $dedupeKey,
            'created_by' => $options->createdBy,
        ]);
        ChallanStatusResolver::apply($challan)->save();

        $challan->items()->createMany(
            collect($lines)->values()->map(fn (ChallanLine $l, int $i) => $l->toItemAttributes($i))->all()
        );

        return $challan;
    }

    private function carryForward(Collection $toCarry, FeeChallan $into): void
    {
        foreach ($toCarry as $old) {
            $old->forceFill([
                'status' => ChallanStatus::CarriedForward,
                'carried_forward_to_id' => $into->id,
                'carried_forward_amount' => $old->balance,
                'balance' => 0,
            ])->save();
        }
    }
}
