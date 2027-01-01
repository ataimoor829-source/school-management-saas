<?php

namespace App\Http\Resources;

use App\Models\Family;
use App\Support\Fmt;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Family */
class FamilyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'family_code' => $this->family_code,
            'father_name' => $this->father_name,
            'father_name_ur' => $this->father_name_ur,
            'father_cnic' => $this->father_cnic,
            'father_cnic_display' => Fmt::cnic($this->father_cnic),
            'father_occupation' => $this->father_occupation,
            'mother_name' => $this->mother_name,
            'guardian_name' => $this->guardian_name,
            'guardian_relation' => $this->guardian_relation,
            'primary_whatsapp_number' => $this->primary_whatsapp_number,
            'phone_display' => Phone::display($this->primary_whatsapp_number),
            'secondary_phone' => $this->secondary_phone,
            'address' => $this->address,
            'area' => $this->area,
            'preferred_language' => $this->preferred_language,
            'notes' => $this->notes,
            'is_active' => $this->is_active,
            'outstanding' => $this->whenHas('outstanding', fn () => (int) $this->outstanding),
            'advance' => $this->whenHas('advance', fn () => (int) $this->advance),
            'active_students_count' => $this->whenCounted('activeStudents'),
            'students' => StudentResource::collection($this->whenLoaded('students')),
            'active_students' => StudentResource::collection($this->whenLoaded('activeStudents')),
        ];
    }
}
