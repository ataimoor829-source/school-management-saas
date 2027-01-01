<?php

namespace App\Services\Fees\Data;

use App\Models\School;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final readonly class ChallanOptions
{
    public function __construct(
        public CarbonImmutable $billingMonth,
        public CarbonImmutable $issueDate,
        public CarbonImmutable $dueDate,
        public CarbonImmutable $validUntil,
        public ?int $batchId = null,
        public ?int $createdBy = null,
    ) {}

    /**
     * Sensible defaults: issued today, due on the school's due day of the billing
     * month (or 7 days after issue if that day has passed), valid to month end of due date.
     */
    public static function forMonth(
        School $school,
        CarbonInterface $month,
        ?CarbonInterface $issueDate = null,
        ?CarbonInterface $dueDate = null,
        ?int $batchId = null,
        ?int $createdBy = null,
    ): self {
        $month = CarbonImmutable::instance($month)->startOfMonth();
        $issue = CarbonImmutable::instance($issueDate ?? now())->startOfDay();

        if ($dueDate === null) {
            $day = min(max(1, (int) $school->fee_due_day), $month->daysInMonth);
            $dueDate = $month->setDay($day);

            if ($dueDate->lt($issue)) {
                $dueDate = $issue->addDays(7);
            }
        }

        $due = CarbonImmutable::instance($dueDate)->startOfDay();

        return new self($month, $issue, $due, $due->endOfMonth()->startOfDay(), $batchId, $createdBy);
    }

    public function dedupeKey(int $familyId, ?int $studentId): string
    {
        return $this->billingMonth->format('Y-m').($studentId ? ":S:{$studentId}" : ":F:{$familyId}");
    }
}
