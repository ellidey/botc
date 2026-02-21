<?php

namespace App\Http\Requests\Room;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRoomCloseRequest extends FormRequest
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
            'close_in_minutes' => ['required', 'nullable', 'integer', 'min:1', 'max:10080'],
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
            'close_in_minutes.required' => 'Поле :attribute обязательно для заполнения.',
            'close_in_minutes.integer' => 'Поле :attribute должно быть целым числом.',
            'close_in_minutes.min' => 'Поле :attribute должно быть не меньше :min.',
            'close_in_minutes.max' => 'Поле :attribute должно быть не больше :max.',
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
            'close_in_minutes' => 'время до удаления комнаты (в минутах)',
        ];
    }
}

