<?php

namespace App\Http\Requests;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FamilyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-students');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'primary_whatsapp_number' => Phone::normalize($this->input('primary_whatsapp_number')),
            'secondary_phone' => Phone::normalize($this->input('secondary_phone')),
            'father_cnic' => preg_replace('/\D/', '', (string) $this->input('father_cnic')) ?: null,
        ]);
    }

    public function rules(): array
    {
        $family = $this->route('family');

        return [
            'father_name' => ['required', 'string', 'max:100'],
            'father_name_ur' => ['nullable', 'string', 'max:100'],
            'father_cnic' => [
                'nullable', 'digits:13',
                Rule::unique('families', 'father_cnic')->where('school_id', tenant()->id())->ignore($family?->id),
            ],
            'father_occupation' => ['nullable', 'string', 'max:100'],
            'mother_name' => ['nullable', 'string', 'max:100'],
            'guardian_name' => ['nullable', 'string', 'max:100'],
            'guardian_relation' => ['nullable', 'string', 'max:30'],
            'primary_whatsapp_number' => ['required', 'regex:/^923\d{9}$/'],
            'secondary_phone' => ['nullable', 'regex:/^92\d{9,10}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'area' => ['nullable', 'string', 'max:60'],
            'preferred_language' => ['required', Rule::in(['en', 'ur'])],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'primary_whatsapp_number.regex' => 'Enter a Pakistani mobile number, e.g. 0300-1234567.',
            'father_cnic.digits' => 'CNIC must have 13 digits, e.g. 35202-1234567-1.',
            'father_cnic.unique' => 'A family with this CNIC already exists.',
        ];
    }
}
