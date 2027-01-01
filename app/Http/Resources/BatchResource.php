<?php

namespace App\Http\Resources;

use App\Models\ChallanBatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ChallanBatch */
class BatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'billing_month' => $this->billing_month->toDateString(),
            'scope' => $this->scope,
            'scope_label' => match ($this->scope) {
                'section' => ($this->schoolClass?->name ?? '').' - '.($this->section?->name ?? ''),
                'class' => $this->schoolClass?->name ?? 'Class',
                default => 'Whole school',
            },
            'issue_date' => $this->issue_date->toDateString(),
            'due_date' => $this->due_date->toDateString(),
            'status' => $this->status,
            'expected_count' => $this->expected_count,
            'generated_count' => $this->generated_count,
            'skipped_count' => $this->skipped_count,
            'failed_count' => $this->failed_count,
            'total_amount' => $this->total_amount,
            'progress' => $this->progress(),
            'error' => $this->error,
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator?->name),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
