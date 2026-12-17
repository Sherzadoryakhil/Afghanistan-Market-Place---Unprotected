<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Search, filter and sort parameters of the public list (REQ-12, 13, 14, 27).
 *
 * Every value comes from the URL, so every value is validated: a filter can
 * only be a number, a short word from a fixed list, or a short text.
 * Unknown parameters are simply ignored.
 */
class ListAdvertisementsRequest extends FormRequest
{
    public const SORTS = ['newest', 'oldest', 'price_asc', 'price_desc'];

    public function authorize(): bool
    {
        // The list is public.
        return true;
    }

    public function rules(): array
    {
        $maxPrice = ['nullable', 'numeric', 'min:0', 'max:9999999999.99'];

        // Compare with min_price only when a min_price was actually sent.
        // Without this check, "?max_price=500" alone would be refused.
        if ($this->filled('min_price')) {
            $maxPrice[] = 'gte:min_price';
        }

        return [
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'string', Rule::in(['product', 'service'])],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'location_id' => ['nullable', 'integer', 'min:1'],
            'min_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'max_price' => $maxPrice,
            'sort' => ['nullable', 'string', Rule::in(self::SORTS)],
        ];
    }
}
