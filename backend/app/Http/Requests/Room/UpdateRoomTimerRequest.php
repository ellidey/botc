<?php

namespace App\Http\Requests\Room;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoomTimerRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('unit')) {
            $this->merge([
                'unit' => strtolower(trim((string) $this->input('unit'))),
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'unit' => ['required', 'string', Rule::in(['seconds', 'minutes'])],
            'value' => ['required', 'integer', 'min:1', 'max:1440'],
            'pause_on_nominations' => ['nullable', 'boolean'],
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
            'unit.required' => 'Поле :attribute обязательно для заполнения.',
            'unit.string' => 'Поле :attribute должно быть строкой.',
            'unit.in' => 'Поле :attribute содержит недопустимое значение.',
            'value.required' => 'Поле :attribute обязательно для заполнения.',
            'value.integer' => 'Поле :attribute должно быть целым числом.',
            'value.min' => 'Поле :attribute должно быть не меньше :min.',
            'value.max' => 'Поле :attribute не должно быть больше :max.',
            'pause_on_nominations.boolean' => 'Поле :attribute должно быть логическим значением.',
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
            'unit' => 'единица измерения таймера',
            'value' => 'значение таймера',
            'pause_on_nominations' => 'пауза на номинациях',
        ];
    }
}
