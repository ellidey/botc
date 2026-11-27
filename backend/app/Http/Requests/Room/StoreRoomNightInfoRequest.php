<?php

namespace App\Http\Requests\Room;

use Illuminate\Foundation\Http\FormRequest;

class StoreRoomNightInfoRequest extends FormRequest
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
        $messages = $this->input('messages');
        if (! is_array($messages)) {
            return;
        }

        $this->merge([
            'messages' => array_map(
                static function (mixed $message): mixed {
                    if (! is_array($message)) {
                        return $message;
                    }

                    return [
                        'id' => isset($message['id']) ? trim((string) $message['id']) : null,
                        'kind' => trim((string) ($message['kind'] ?? '')),
                        'label' => trim((string) ($message['label'] ?? '')),
                        'icon' => isset($message['icon']) ? trim((string) $message['icon']) : null,
                        'imageSrc' => isset($message['imageSrc']) ? trim((string) $message['imageSrc']) : null,
                        'tone' => isset($message['tone']) ? trim((string) $message['tone']) : null,
                        'lineBreak' => $message['lineBreak'] ?? null,
                    ];
                },
                $messages,
            ),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'seat_id' => ['required', 'integer', 'min:1', 'max:20'],
            'messages' => ['required', 'array', 'min:1'],
            'messages.*.id' => ['nullable', 'string', 'max:120'],
            'messages.*.kind' => ['required', 'string', 'max:50'],
            'messages.*.label' => ['required', 'string', 'max:500'],
            'messages.*.icon' => ['nullable', 'string', 'max:100'],
            'messages.*.imageSrc' => ['nullable', 'string', 'max:2048'],
            'messages.*.tone' => ['nullable', 'string', 'max:50'],
            'messages.*.lineBreak' => ['nullable', 'boolean'],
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
            'seat_id.required' => 'Поле :attribute обязательно для заполнения.',
            'seat_id.integer' => 'Поле :attribute должно быть целым числом.',
            'seat_id.min' => 'Поле :attribute должно быть не меньше :min.',
            'seat_id.max' => 'Поле :attribute должно быть не больше :max.',
            'messages.required' => 'Поле :attribute обязательно для заполнения.',
            'messages.array' => 'Поле :attribute должно быть списком.',
            'messages.min' => 'Поле :attribute должно содержать хотя бы один элемент.',
            'messages.*.kind.required' => 'Для каждого элемента поля :attribute должен быть указан тип.',
            'messages.*.kind.string' => 'Тип элемента поля :attribute должен быть строкой.',
            'messages.*.label.required' => 'Для каждого элемента поля :attribute должен быть указан текст.',
            'messages.*.label.string' => 'Текст элемента поля :attribute должен быть строкой.',
            'messages.*.label.max' => 'Текст элемента поля :attribute не должен превышать :max символов.',
            'messages.*.icon.string' => 'Иконка элемента поля :attribute должна быть строкой.',
            'messages.*.imageSrc.string' => 'Изображение элемента поля :attribute должно быть строкой.',
            'messages.*.tone.string' => 'Тон элемента поля :attribute должен быть строкой.',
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
            'seat_id' => 'место',
            'messages' => 'ночная информация',
            'messages.*.kind' => 'тип сообщения',
            'messages.*.label' => 'текст сообщения',
            'messages.*.icon' => 'иконка сообщения',
            'messages.*.imageSrc' => 'изображение сообщения',
            'messages.*.tone' => 'тон сообщения',
        ];
    }
}
