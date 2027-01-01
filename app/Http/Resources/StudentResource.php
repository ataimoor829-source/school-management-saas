<?php

namespace App\Http\Resources;

use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Student */
class StudentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'admission_no' => $this->admission_no,
            'roll_no' => $this->roll_no,
            'name' => $this->name,
            'name_ur' => $this->name_ur,
            'gender' => $this->gender,
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'b_form_no' => $this->b_form_no,
            'family_id' => $this->family_id,
            'school_class_id' => $this->school_class_id,
            'section_id' => $this->section_id,
            'transport_route_id' => $this->transport_route_id,
            'admission_date' => $this->admission_date?->toDateString(),
            'status' => $this->status->value,
            'left_on' => $this->left_on?->toDateString(),
            'leaving_reason' => $this->leaving_reason,
            'tuition_fee_override' => $this->tuition_fee_override,
            'blood_group' => $this->blood_group,
            'previous_school' => $this->previous_school,
            'notes' => $this->notes,
            'class_name' => $this->whenLoaded('schoolClass', fn () => $this->schoolClass?->name),
            'section_name' => $this->whenLoaded('section', fn () => $this->section?->name),
            'route_name' => $this->whenLoaded('transportRoute', fn () => $this->transportRoute?->name),
            'family' => $this->whenLoaded('family', fn () => [
                'id' => $this->family->id,
                'family_code' => $this->family->family_code,
                'father_name' => $this->family->father_name,
                'primary_whatsapp_number' => $this->family->primary_whatsapp_number,
            ]),
        ];
    }
}
