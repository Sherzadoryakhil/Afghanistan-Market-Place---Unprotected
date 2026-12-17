<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Logged in and active is enforced by the route middleware.
        // Who may write in WHICH conversation is checked in the controller.
        return true;
    }

    /**
     * Laravel already trims the text and turns "" into null, so a message
     * of only spaces fails "required".
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:2000'],
        ];
    }
}
