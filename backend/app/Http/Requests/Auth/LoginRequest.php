<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Get custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'Поле :attribute обязательно для заполнения.',
            'email.string' => 'Поле :attribute должно быть строкой.',
            'email.email' => 'Поле :attribute должно быть корректным email-адресом.',
            'email.max' => 'Поле :attribute не должно превышать :max символов.',
            'password.required' => 'Поле :attribute обязательно для заполнения.',
            'password.string' => 'Поле :attribute должно быть строкой.',
            'remember.boolean' => 'Поле :attribute должно быть логическим значением.',
        ];
    }

    /**
     * Get custom attribute names.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'email' => 'email',
            'password' => 'пароль',
            'remember' => 'запомнить меня',
        ];
    }
}

