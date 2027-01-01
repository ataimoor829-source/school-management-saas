<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A required reason, for cancelling a challan or voiding a receipt (audit-logged). */
class ReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // route middleware enforces the ability
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:255']];
    }
}
