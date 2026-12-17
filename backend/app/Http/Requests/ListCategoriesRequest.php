<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ListCategoriesRequest extends FormRequest
{
    /**
     * Authorization hook: may this person make this request at all?
     * The categories list is public, so the answer is always yes.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Validation rules for the query string (?type=...).
     * If a rule fails, Laravel stops here and answers 422 with a JSON
     * list of errors. The controller never runs.
     */
    public function rules(): array
    {
        return [
            'type' => ['nullable', 'string', 'in:product,service'],
        ];
    }
}
