<?php

namespace App\Http\Requests\Room;

use App\Models\Room;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRoomRequest extends FormRequest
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
        if ($this->has('identifier')) {
            $this->merge([
                'identifier' => trim((string) $this->input('identifier')),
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
            'identifier' => [
                'required',
                'string',
                'min:3',
                'max:64',
                Rule::unique('rooms', 'identifier')->whereNull('deleted_at'),
            ],
            'type' => [
                'required',
                Rule::in([Room::TYPE_PUBLIC, Room::TYPE_PRIVATE]),
            ],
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
            'identifier.required' => 'Поле :attribute обязательно для заполнения.',
            'identifier.string' => 'Поле :attribute должно быть строкой.',
            'identifier.min' => 'Поле :attribute должно содержать минимум :min символа.',
            'identifier.max' => 'Поле :attribute не должно превышать :max символов.',
            'identifier.unique' => 'Комната с таким идентификатором уже существует.',
            'type.required' => 'Поле :attribute обязательно для заполнения.',
            'type.in' => 'Поле :attribute содержит недопустимое значение.',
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
            'identifier' => 'идентификатор комнаты',
            'type' => 'тип комнаты',
        ];
    }
}

