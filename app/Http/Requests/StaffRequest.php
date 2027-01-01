<?php

namespace App\Http\Requests;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => Phone::normalize($this->input('phone')),
            'cnic' => preg_replace('/\D/', '', (string) $this->input('cnic')) ?: null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $staff = $this->route('staff');

        return [
            'name' => ['required', 'string', 'max:100'],
            'name_ur' => ['nullable', 'string', 'max:100'],
            'employee_code' => ['nullable', 'string', 'max:20', Rule::unique('staff')->where('school_id', tenant()->id())->ignore($staff)],
            'father_or_husband_name' => ['nullable', 'string', 'max:100'],
            'cnic' => ['nullable', 'digits:13'],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'phone' => ['nullable', 'regex:/^92\d{9,10}$/'],
            'designation' => ['nullable', 'string', 'max:60'],
            'staff_type' => ['required', Rule::in(['teaching', 'non_teaching'])],
            'qualification' => ['nullable', 'string', 'max:100'],
            'joining_date' => ['nullable', 'date'],
            'base_salary' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'bank_account_number' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** Salary and bank details are only changed by the owner. */
    public function safeData(): array
    {
        $data = $this->validated();

        if (! Gate::allows('manage-payroll')) {
            unset($data['base_salary'], $data['bank_account_number']);
        }

        if (($data['is_active'] ?? true) === false) {
            $data['leaving_date'] ??= today()->toDateString();
        }

        return $data;
    }
}
