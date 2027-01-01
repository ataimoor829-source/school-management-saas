<?php

namespace App\Http\Resources;

use App\Models\WhatsappMessage;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WhatsappMessage */
class WhatsappMessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'recipient_name' => $this->recipient_name,
            'recipient_phone' => $this->recipient_phone,
            'phone_display' => Phone::display($this->recipient_phone),
            'locale' => $this->locale,
            'body' => $this->body,
            'link' => $this->deepLink(),
            'family_id' => $this->family_id,
            'student_name' => $this->whenLoaded('student', fn () => $this->student?->name),
            'family_code' => $this->whenLoaded('family', fn () => $this->family?->family_code),
            'opened_at' => $this->opened_at?->toIso8601String(),
            'sent_at' => $this->sent_at?->toIso8601String(),
        ];
    }
}
