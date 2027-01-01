<?php

namespace App\Services\Fees\Data;

use App\Enums\ChallanLineType;

/** One line of a challan before it is persisted. Amount is signed (discounts negative). */
final readonly class ChallanLine
{
    public function __construct(
        public ChallanLineType $type,
        public string $description,
        public int $amount,
        public ?int $studentId = null,
        public ?int $feeHeadId = null,
        public ?int $concessionId = null,
        public ?string $descriptionUr = null,
    ) {}

    public function toItemAttributes(int $sortOrder): array
    {
        return [
            'line_type' => $this->type,
            'description' => mb_substr($this->description, 0, 150),
            'description_ur' => $this->descriptionUr ? mb_substr($this->descriptionUr, 0, 150) : null,
            'amount' => $this->amount,
            'student_id' => $this->studentId,
            'fee_head_id' => $this->feeHeadId,
            'fee_concession_id' => $this->concessionId,
            'sort_order' => min($sortOrder, 255),
        ];
    }
}
