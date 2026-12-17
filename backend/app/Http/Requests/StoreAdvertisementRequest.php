<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAdvertisementRequest extends FormRequest
{
    public function authorize(): bool
    {
        // "Must be logged in and active" is enforced by the route middleware
        // (auth:sanctum + active), so any request that reaches here is allowed.
        return true;
    }

    /**
     * Rules for creating a PRODUCT or SERVICE ad (REQ-5, REQ-9, REQ-27).
     *
     * Note what is NOT here: user_id, status, removed_reason. The client
     * cannot send them, and the controller never reads them.
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(['product', 'service'])],
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'price' => $this->priceRules($this->input('type')),
            // The category must exist AND match the ad's type.
            'category_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')->where('type', $this->input('type')),
            ],
            'location_id' => ['required', 'integer', Rule::exists('locations', 'id')],
        ];
    }

    /**
     * Decision D-10: a product needs a price; a service may leave it empty
     * ("contact me"). When a price is given it follows the same money rules:
     * 0 or more, at most 2 decimals, fits the decimal(12,2) column.
     *
     * An empty or missing type is treated like a product (price required),
     * so an empty request still reports every missing field.
     */
    protected function priceRules(mixed $type): array
    {
        return [
            $type === 'service' ? 'nullable' : 'required',
            'numeric',
            'decimal:0,2',
            'min:0',
            'max:9999999999.99',
        ];
    }
}
