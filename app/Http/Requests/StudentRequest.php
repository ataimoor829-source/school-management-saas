<?php

namespace App\Http\Requests;

use App\Enums\StudentStatus;
use App\Models\Section;
use App\Rules\TenantExists;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-students');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'b_form_no' => preg_replace('/\D/', '', (string) $this->input('b_form_no')) ?: null,
        ]);
    }

    public function rules(): array
    {
        return [
            'family_id' => ['required', 'integer', TenantExists::in('families')],
            'name' => ['required', 'string', 'max:100'],
            'name_ur' => ['nullable', 'string', 'max:100'],
            'gender' => ['required', Rule::in(['male', 'female'])],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'b_form_no' => ['nullable', 'digits:13'],
            'school_class_id' => ['required', 'integer', TenantExists::in('school_classes')],
            'section_id' => ['nullable', 'integer', TenantExists::in('sections')],
            'roll_no' => ['nullable', 'string', 'max:10'],
            'admission_date' => ['required', 'date'],
            'status' => ['sometimes', Rule::enum(StudentStatus::class)],
            'left_on' => ['nullable', 'date', 'required_if:status,left,struck_off,graduated'],
            'leaving_reason' => ['nullable', 'string', 'max:255'],
            'transport_route_id' => ['nullable', 'integer', TenantExists::in('transport_routes')],
            'tuition_fee_override' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'blood_group' => ['nullable', 'string', 'max:5'],
            'previous_school' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $sectionId = $this->input('section_id');

            if ($sectionId && ! Section::query()->whereKey($sectionId)->where('school_class_id', $this->input('school_class_id'))->exists()) {
                $validator->errors()->add('section_id', 'This section does not belong to the selected class.');
            }
        }];
    }
}
