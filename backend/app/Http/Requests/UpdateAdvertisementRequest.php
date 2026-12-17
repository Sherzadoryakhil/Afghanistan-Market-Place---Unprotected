<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * Rules for editing an ad (REQ-6, REQ-10, REQ-27). It reuses the creation
 * rules, with these differences:
 *  - 'type' cannot be changed. It is not in the rules, so it never reaches
 *    the database even if the client sends it.
 *  - the category and the price rule follow the type of THIS ad (taken from
 *    the database, not from the request).
 *
 * Ownership is already checked by the route middleware (can:update), which
 * runs before this class, so a non-owner gets 403 and never sees validation errors.
 */
class UpdateAdvertisementRequest extends StoreAdvertisementRequest
{
    public function rules(): array
    {
        $type = $this->route('advertisement')->type;

        $rules = parent::rules();

        unset($rules['type']);

        $rules['price'] = $this->priceRules($type);
        $rules['category_id'] = [
            'required',
            'integer',
            Rule::exists('categories', 'id')->where('type', $type),
        ];

        return $rules;
    }
}
