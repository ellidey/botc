<?php

namespace App\Http\Requests\Room;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRoomSeatRequest extends FormRequest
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
            'table_seat' => ['required', 'string', 'regex:/^seat-(?:[1-9]|1[0-9]|20)$/'],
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
            'table_seat.required' => 'Поле :attribute обязательно для заполнения.',
            'table_seat.string' => 'Поле :attribute должно быть строкой.',
            'table_seat.regex' => 'Укажите корректное место за столом.',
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
            'table_seat' => 'место за столом',
        ];
    }
}

