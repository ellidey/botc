<?php

namespace App\Http\Requests\Room;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRoomSeatsConfigRequest extends FormRequest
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
            'table_seat_ids' => ['present', 'array', 'max:20'],
            'table_seat_ids.*' => ['integer', 'min:1', 'max:20', 'distinct'],
            'remove_seat_id' => ['sometimes', 'integer', 'min:1', 'max:20'],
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
            'table_seat_ids.present' => 'Поле :attribute должно присутствовать в запросе.',
            'table_seat_ids.array' => 'Поле :attribute должно быть массивом.',
            'table_seat_ids.max' => 'Поле :attribute не должно содержать больше :max элементов.',
            'table_seat_ids.*.integer' => 'Каждое значение поля :attribute должно быть целым числом.',
            'table_seat_ids.*.min' => 'Номер места не может быть меньше :min.',
            'table_seat_ids.*.max' => 'Номер места не может быть больше :max.',
            'table_seat_ids.*.distinct' => 'Номера мест не должны повторяться.',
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
            'table_seat_ids' => 'список стульев',
            'table_seat_ids.*' => 'список стульев',
        ];
    }
}
