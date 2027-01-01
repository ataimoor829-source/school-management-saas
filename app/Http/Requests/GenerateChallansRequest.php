<?php

namespace App\Http\Requests;

use App\Rules\TenantExists;
use Illuminate\Foundation\Http\FormRequest;

class GenerateChallansRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-fees');
    }

    public function rules(): array
    {
        return [
            'month' => ['required', 'date_format:Y-m'],
            'school_class_id' => ['nullable', 'integer', TenantExists::in('school_classes')],
            'section_id' => ['nullable', 'integer', TenantExists::in('sections')],
            'issue_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:issue_date'],
        ];
    }
}
