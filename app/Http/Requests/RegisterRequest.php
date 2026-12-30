<?php

namespace App\Http\Requests;

use App\Services\Turnstile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => __('Enter your name.'),
            'name.*' => __('Use a shorter name.'),
            'email.required' => __('Enter your email address.'),
            'email.unique' => __('This email already has an account. Sign in instead.'),
            'email.*' => __('Enter a valid email address.'),
            'password.required' => __('Enter a password.'),
            'password.confirmed' => __('The two passwords do not match.'),
            'password.*' => __('Use at least 8 characters.'),
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(Turnstile $turnstile): array
    {
        return [
            function (Validator $validator) use ($turnstile): void {
                if ($validator->errors()->isNotEmpty() || ! $turnstile->enabled()) {
                    return;
                }

                if (! $turnstile->passes($this->input(Turnstile::FIELD))) {
                    $validator->errors()->add(Turnstile::FIELD, __('Confirm that you are not a robot, then try again.'));
                }
            },
        ];
    }
}
