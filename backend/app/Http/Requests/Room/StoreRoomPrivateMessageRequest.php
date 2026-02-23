<?php

namespace App\Http\Requests\Room;

use Illuminate\Foundation\Http\FormRequest;

class StoreRoomPrivateMessageRequest extends FormRequest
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
        if ($this->has('text')) {
            $this->merge([
                'text' => trim((string) $this->input('text')),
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
            'recipient_id' => ['required', 'integer', 'min:1'],
            'text' => ['required', 'string', 'min:1', 'max:2000'],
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
            'recipient_id.required' => 'Поле :attribute обязательно для заполнения.',
            'recipient_id.integer' => 'Поле :attribute должно быть числом.',
            'recipient_id.min' => 'Поле :attribute должно быть больше нуля.',
            'text.required' => 'Поле :attribute обязательно для заполнения.',
            'text.string' => 'Поле :attribute должно быть строкой.',
            'text.min' => 'Поле :attribute должно содержать минимум :min символ.',
            'text.max' => 'Поле :attribute не должно превышать :max символов.',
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
            'recipient_id' => 'получатель',
            'text' => 'сообщение',
        ];
    }
}
