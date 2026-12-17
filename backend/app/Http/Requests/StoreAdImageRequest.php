<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Upload rules (REQ-8, REQ-30). Ownership is checked earlier by the route
 * middleware (can:update), so only the owner reaches this class.
 */
class StoreAdImageRequest extends FormRequest
{
    /** At most this many pictures per ad (our own rule; the SRS gives no number). */
    public const MAX_IMAGES_PER_AD = 5;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'images' => ['required', 'array', 'min:1', 'max:'.self::MAX_IMAGES_PER_AD],
            'images.*' => [
                'required',
                'file',
                // 'image' checks the real content. SVG is not allowed: it is
                // XML and can carry scripts.
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048', // kilobytes = 2 MB
                'dimensions:max_width=4000,max_height=4000',
            ],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $existing = $this->route('advertisement')->images()->count();
                $new = count($this->file('images', []));

                if ($existing + $new > self::MAX_IMAGES_PER_AD) {
                    $validator->errors()->add(
                        'images',
                        'An ad can have at most '.self::MAX_IMAGES_PER_AD.' images.'
                    );
                }
            },
        ];
    }
}
