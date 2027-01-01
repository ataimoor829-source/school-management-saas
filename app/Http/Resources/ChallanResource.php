<?php

namespace App\Http\Resources;

use App\Models\FeeChallan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FeeChallan */
class ChallanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'challan_no' => $this->challan_no,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'billing_month' => $this->billing_month?->toDateString(),
            'issue_date' => $this->issue_date?->toDateString(),
            'due_date' => $this->due_date?->toDateString(),
            'valid_until' => $this->valid_until?->toDateString(),
            'current_charges' => $this->current_charges,
            'discount_amount' => $this->discount_amount,
            'arrears_amount' => $this->arrears_amount,
            'late_fee_amount' => $this->late_fee_amount,
            'total_amount' => $this->total_amount,
            'paid_amount' => $this->paid_amount,
            'balance' => $this->balance,
            'carried_forward_amount' => $this->carried_forward_amount,
            'print_count' => $this->print_count,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancel_reason' => $this->cancel_reason,
            'family' => $this->whenLoaded('family', fn () => [
                'id' => $this->family->id,
                'family_code' => $this->family->family_code,
                'father_name' => $this->family->father_name,
                'primary_whatsapp_number' => $this->family->primary_whatsapp_number,
            ]),
            'student' => $this->whenLoaded('student', fn () => $this->student ? ['id' => $this->student->id, 'name' => $this->student->name] : null),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'line_type' => $item->line_type->value,
                'description' => $item->description,
                'description_ur' => $item->description_ur,
                'amount' => $item->amount,
                'student_id' => $item->student_id,
                'student_name' => $item->relationLoaded('student') ? $item->student?->name : null,
            ])),
            'payments' => $this->whenLoaded('allocations', fn () => $this->allocations->map(fn ($a) => [
                'id' => $a->payment->id,
                'receipt_no' => $a->payment->receipt_no,
                'paid_on' => $a->payment->paid_on->toDateString(),
                'method' => $a->payment->method->value,
                'amount' => $a->amount,
                'voided' => $a->payment->isVoided(),
            ])),
            'carried_from' => $this->whenLoaded('carriedFrom', fn () => $this->carriedFrom->map(fn ($c) => [
                'id' => $c->id, 'challan_no' => $c->challan_no, 'amount' => $c->carried_forward_amount,
            ])),
            'carried_forward_to' => $this->whenLoaded('carriedForwardTo', fn () => $this->carriedForwardTo
                ? ['id' => $this->carriedForwardTo->id, 'challan_no' => $this->carriedForwardTo->challan_no]
                : null),
        ];
    }
}
