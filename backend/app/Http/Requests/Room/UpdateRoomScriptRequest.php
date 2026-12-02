<?php

namespace App\Http\Requests\Room;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRoomScriptRequest extends FormRequest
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
            'script_id' => ['required', 'integer', 'exists:scripts,id'],
            'script_version_id' => ['nullable', 'integer', 'exists:script_versions,id'],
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
            'script_id.required' => 'Поле :attribute обязательно для заполнения.',
            'script_id.integer' => 'Поле :attribute должно быть целым числом.',
            'script_id.exists' => 'Выбранный сценарий не найден.',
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
            'script_id' => 'сценарий',
        ];
    }
}
