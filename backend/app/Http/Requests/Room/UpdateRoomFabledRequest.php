<?php

namespace App\Http\Requests\Room;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRoomFabledRequest extends FormRequest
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
            'fabled_ids' => ['present', 'array', 'max:50'],
            'fabled_ids.*' => ['integer', 'distinct', 'exists:fabled,id'],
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
            'fabled_ids.present' => 'Поле :attribute должно присутствовать в запросе.',
            'fabled_ids.array' => 'Поле :attribute должно быть массивом.',
            'fabled_ids.max' => 'Поле :attribute не должно содержать больше :max элементов.',
            'fabled_ids.*.integer' => 'Каждое значение поля :attribute должно быть целым числом.',
            'fabled_ids.*.distinct' => 'Легенды не должны повторяться.',
            'fabled_ids.*.exists' => 'Одна из выбранных легенд не найдена.',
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
            'fabled_ids' => 'список легенд',
            'fabled_ids.*' => 'список легенд',
        ];
    }
}
