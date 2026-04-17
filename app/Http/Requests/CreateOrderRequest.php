<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'order_code' => ['required', 'string', 'min:1', 'max:64', 'regex:/^[A-Za-z0-9_\-\.]+$/'],
            'amount' => ['required', 'integer', 'min:1000', 'max:500000000'],
            'description' => ['nullable', 'string', 'max:255'],
            'callback_url' => ['nullable', 'url', 'max:500'],
            'expires_in' => ['nullable', 'integer', 'min:60', 'max:86400'],
            'bank_account_id' => ['nullable', 'integer', 'exists:bank_accounts,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'order_code.regex' => 'order_code may only contain letters, digits, underscore, hyphen and dot',
        ];
    }
}
