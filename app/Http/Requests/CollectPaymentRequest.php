<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Rules\TenantExists;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CollectPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-fees');
    }

    public function rules(): array
    {
        return [
            'family_id' => ['required', 'integer', TenantExists::in('families')],
            'challan_id' => ['nullable', 'integer', TenantExists::in('fee_challans')],
            'amount' => ['required', 'integer', 'min:1', 'max:10000000'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference_no' => ['nullable', 'string', 'max:60', Rule::requiredIf(fn () => $this->input('method') !== PaymentMethod::Cash->value)],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'payer_name' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:255'],
            'client_uuid' => ['nullable', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return ['reference_no.required' => 'Enter the bank stamp / transaction ID for non-cash payments.'];
    }
}
