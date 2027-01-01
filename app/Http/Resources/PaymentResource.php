<?php

namespace App\Http\Resources;

use App\Models\FeePayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FeePayment */
class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'receipt_no' => $this->receipt_no,
            'amount' => $this->amount,
            'allocated_amount' => $this->allocated_amount,
            'unallocated_amount' => $this->unallocated_amount,
            'method' => $this->method->value,
            'reference_no' => $this->reference_no,
            'paid_on' => $this->paid_on->toDateString(),
            'received_at' => $this->received_at?->toIso8601String(),
            'payer_name' => $this->payer_name,
            'notes' => $this->notes,
            'voided_at' => $this->voided_at?->toIso8601String(),
            'void_reason' => $this->void_reason,
            'receipt_sent_at' => $this->receipt_sent_at?->toIso8601String(),
            'received_by' => $this->whenLoaded('receiver', fn () => $this->receiver?->name),
            'family' => $this->whenLoaded('family', fn () => [
                'id' => $this->family->id,
                'family_code' => $this->family->family_code,
                'father_name' => $this->family->father_name,
                'primary_whatsapp_number' => $this->family->primary_whatsapp_number,
            ]),
            'allocations' => $this->whenLoaded('allocations', fn () => $this->allocations->map(fn ($a) => [
                'challan_id' => $a->fee_challan_id,
                'challan_no' => $a->challan->challan_no,
                'billing_month' => $a->challan->billing_month?->toDateString(),
                'amount' => $a->amount,
            ])),
        ];
    }
}
