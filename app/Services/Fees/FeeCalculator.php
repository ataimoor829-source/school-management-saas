<?php

namespace App\Services\Fees;

use App\Enums\ChallanLineType;
use App\Enums\ChallanStatus;
use App\Enums\FeeFrequency;
use App\Models\AcademicSession;
use App\Models\FeeChallanItem;
use App\Models\FeeConcession;
use App\Models\FeeHead;
use App\Models\FeeStructure;
use App\Models\SiblingDiscountRule;
use App\Models\Student;
use App\Models\StudentFeeItem;
use App\Services\Fees\Data\ChallanLine;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Works out a family's current-month charges and discounts. Pure calculation:
 * reads fee setup, writes nothing.
 *
 * Per student, in order:
 *  1. Class fee structure for the session (tuition uses the student's negotiated
 *     override when set). Monthly heads every month; annual heads only in their
 *     billing_months; one-time heads (admission) only for a student admitted in
 *     this or the previous month who has never been billed that head.
 *  2. Transport from the student's route.
 *  3. Student-specific fee items (add a head, or override a structure amount).
 *  4. Discounts on discountable heads:
 *     - Manual concessions (student or whole family), % or fixed.
 *     - Automatic sibling discount by birth-order-in-school: siblings ranked by
 *       class level (eldest first); rank 1 pays full, rank N gets the rule for the
 *       highest position <= N. Skipped on a head where a concession says it
 *       replaces the sibling discount.
 *     Total discount on a line never exceeds the charge.
 */
class FeeCalculator
{
    /** @var array<int, array{heads: Collection, structures: Collection, rules: Collection}> */
    private array $cache = [];

    /**
     * @param  Collection<int, Student>  $students  students to bill (with schoolClass, transportRoute)
     * @param  Collection<int, Student>  $siblings  ALL active students of the family, for ranking
     * @return list<ChallanLine>
     */
    public function linesFor(Collection $students, Collection $siblings, CarbonImmutable $month, ?AcademicSession $session): array
    {
        if ($students->isEmpty()) {
            return [];
        }

        $setup = $this->setup($session);
        $heads = $setup['heads'];
        $tuition = $heads->firstWhere('code', FeeHead::TUITION);
        $transport = $heads->firstWhere('code', FeeHead::TRANSPORT);
        $ranks = $this->siblingRanks($siblings);
        $studentIds = $students->pluck('id')->all();

        $feeItems = StudentFeeItem::query()->whereIn('student_id', $studentIds)->activeInMonth($month)->get()->groupBy('student_id');
        $concessions = FeeConcession::query()
            ->activeInMonth($month)
            ->where(fn ($q) => $q->whereIn('student_id', $studentIds)
                ->orWhere(fn ($q) => $q->whereNull('student_id')->where('family_id', $students->first()->family_id)))
            ->get();
        $alreadyBilledOneTime = $this->billedOneTimeHeads($studentIds, $heads);

        $lines = [];
        $label = $month->format('M Y');

        foreach ($students as $student) {
            /** @var array<int, int> $charges fee_head_id => amount */
            $charges = [];

            foreach ($setup['structures']->get($student->school_class_id, collect()) as $structure) {
                $head = $heads->get($structure->fee_head_id);

                if ($head === null || ! $this->isDue($head, $student, $month, $alreadyBilledOneTime)) {
                    continue;
                }

                $charges[$head->id] = $head->code === FeeHead::TUITION && $student->tuition_fee_override !== null
                    ? $student->tuition_fee_override
                    : $structure->amount;
            }

            if ($tuition && $student->tuition_fee_override !== null && ! isset($charges[$tuition->id])) {
                $charges[$tuition->id] = $student->tuition_fee_override;
            }

            if ($transport && $student->transportRoute?->is_active && $student->transportRoute->monthly_fee > 0) {
                $charges[$transport->id] = $student->transportRoute->monthly_fee;
            }

            foreach ($feeItems->get($student->id, collect()) as $item) {
                if ($heads->has($item->fee_head_id)) {
                    $charges[$item->fee_head_id] = $item->amount;
                }
            }

            $charges = array_filter($charges, fn (int $amount) => $amount > 0);
            uksort($charges, fn ($a, $b) => [$heads[$a]->sort_order, $a] <=> [$heads[$b]->sort_order, $b]);

            foreach ($charges as $headId => $amount) {
                $head = $heads[$headId];

                $lines[] = new ChallanLine(
                    ChallanLineType::Charge,
                    "{$head->name} - {$label}",
                    $amount,
                    $student->id,
                    $head->id,
                    descriptionUr: $head->name_ur,
                );

                if ($head->is_discountable) {
                    array_push($lines, ...$this->discountsFor(
                        $student, $head, $amount, $ranks[$student->id] ?? 1, $tuition, $setup['rules'], $concessions,
                    ));
                }
            }
        }

        return $lines;
    }

    /** @return list<ChallanLine> */
    private function discountsFor(
        Student $student,
        FeeHead $head,
        int $amount,
        int $rank,
        ?FeeHead $tuition,
        Collection $rules,
        Collection $concessions,
    ): array {
        $lines = [];
        $remaining = $amount;
        $isTuition = $tuition && $head->id === $tuition->id;

        $applicable = $concessions->filter(fn (FeeConcession $c) => ($c->student_id === null || $c->student_id === $student->id)
            && ($c->fee_head_id === $head->id || ($c->fee_head_id === null && $isTuition)));

        foreach ($applicable as $concession) {
            $discount = min($remaining, $concession->discount_type === 'percentage'
                ? Money::percent($amount, min(100, $concession->value))
                : $concession->value);

            if ($discount > 0) {
                $remaining -= $discount;
                $lines[] = new ChallanLine(
                    ChallanLineType::Discount,
                    $this->concessionLabel($concession).' - '.$head->name,
                    -$discount,
                    $student->id,
                    $head->id,
                    $concession->id,
                );
            }
        }

        $siblingBlocked = $applicable->contains(fn (FeeConcession $c) => $c->replaces_sibling_discount);

        if (! $siblingBlocked && $rank >= 2 && $remaining > 0) {
            $rule = $rules
                ->filter(fn (SiblingDiscountRule $r) => $r->sibling_position <= $rank
                    && ($r->fee_head_id === $head->id || ($r->fee_head_id === null && $isTuition)))
                ->sortByDesc('sibling_position')
                ->first();

            if ($rule !== null) {
                $discount = min($remaining, $rule->discount_type === 'percentage'
                    ? Money::percent($amount, min(100, $rule->value))
                    : $rule->value);

                if ($discount > 0) {
                    $suffix = $rule->discount_type === 'percentage' ? "{$rule->value}%" : Money::pkr($rule->value);
                    $lines[] = new ChallanLine(
                        ChallanLineType::Discount,
                        "Sibling discount ({$this->ordinal($rank)} child, {$suffix})",
                        -$discount,
                        $student->id,
                        $head->id,
                        descriptionUr: 'بہن بھائی رعایت',
                    );
                }
            }
        }

        return $lines;
    }

    private function isDue(FeeHead $head, Student $student, CarbonImmutable $month, array $alreadyBilledOneTime): bool
    {
        if (! $head->is_active) {
            return false;
        }

        return match ($head->frequency) {
            FeeFrequency::Monthly, FeeFrequency::Annual => $head->isBilledInMonth($month->month),
            FeeFrequency::OneTime => ! isset($alreadyBilledOneTime[$student->id][$head->id])
                && $student->admission_date !== null
                && $student->admission_date->between($month->subMonthNoOverflow()->startOfMonth(), $month->endOfMonth()),
            FeeFrequency::AdHoc => false,
        };
    }

    /**
     * Rank siblings eldest-first by class level, then earliest admission, then id.
     *
     * @return array<int, int> student_id => rank (1-based)
     */
    public function siblingRanks(Collection $siblings): array
    {
        return $siblings
            ->sort(fn (Student $a, Student $b) => [
                -($a->schoolClass?->level ?? 0), $a->admission_date?->timestamp ?? 0, $a->id,
            ] <=> [
                -($b->schoolClass?->level ?? 0), $b->admission_date?->timestamp ?? 0, $b->id,
            ])
            ->values()
            ->mapWithKeys(fn (Student $s, int $i) => [$s->id => $i + 1])
            ->all();
    }

    /** @return array<int, array<int, true>> student_id => [fee_head_id => true] */
    private function billedOneTimeHeads(array $studentIds, Collection $heads): array
    {
        $oneTimeIds = $heads->filter(fn (FeeHead $h) => $h->frequency === FeeFrequency::OneTime)->keys()->all();

        if ($oneTimeIds === []) {
            return [];
        }

        $billed = [];

        FeeChallanItem::query()
            ->whereIn('student_id', $studentIds)
            ->whereIn('fee_head_id', $oneTimeIds)
            ->where('line_type', ChallanLineType::Charge)
            ->whereHas('challan', fn ($q) => $q->where('status', '!=', ChallanStatus::Cancelled))
            ->get(['student_id', 'fee_head_id'])
            ->each(function ($item) use (&$billed) {
                $billed[$item->student_id][$item->fee_head_id] = true;
            });

        return $billed;
    }

    /** Fee setup is per school+session; cache it across a batch of families. */
    private function setup(?AcademicSession $session): array
    {
        $key = $session?->id ?? 0;

        return $this->cache[$key] ??= [
            'heads' => FeeHead::query()->get()->keyBy('id'),
            'structures' => $session
                ? FeeStructure::query()->where('academic_session_id', $session->id)->get()->groupBy('school_class_id')
                : collect(),
            'rules' => SiblingDiscountRule::query()->get(),
        ];
    }

    public function flush(): void
    {
        $this->cache = [];
    }

    private function concessionLabel(FeeConcession $c): string
    {
        $what = match ($c->reason) {
            'staff_child' => 'Staff child concession',
            'orphan' => 'Orphan concession',
            'merit' => 'Merit scholarship',
            'need' => 'Need-based concession',
            'sibling' => 'Sibling concession',
            default => 'Concession',
        };

        return $what.' ('.($c->discount_type === 'percentage' ? "{$c->value}%" : Money::pkr($c->value)).')';
    }

    private function ordinal(int $n): string
    {
        return $n.match (true) {
            $n % 100 >= 11 && $n % 100 <= 13 => 'th',
            $n % 10 === 1 => 'st',
            $n % 10 === 2 => 'nd',
            $n % 10 === 3 => 'rd',
            default => 'th',
        };
    }
}
