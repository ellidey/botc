<?php

namespace App\Http\Requests\Room;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRoomHandRaisedRequest extends FormRequest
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
            'hand_raised' => ['required', 'boolean'],
            'from_nomination' => ['sometimes', 'boolean'],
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
            'hand_raised.required' => 'Поле :attribute обязательно для заполнения.',
            'hand_raised.boolean' => 'Поле :attribute должно быть логическим значением.',
            'from_nomination.boolean' => 'Поле :attribute должно быть логическим значением.',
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
            'hand_raised' => 'состояние поднятой руки',
            'from_nomination' => 'флаг номинации',
        ];
    }
}
