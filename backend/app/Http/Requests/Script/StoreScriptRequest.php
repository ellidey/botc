<?php

namespace App\Http\Requests\Script;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreScriptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $json = $this->input('json');
        if (is_string($json)) {
            $decoded = json_decode($json, true);
            if (is_array($decoded)) {
                $this->merge(['json' => $decoded]);
            }
        }

        if ($this->has('name')) {
            $this->merge([
                'name' => trim((string) $this->input('name')),
            ]);
        }

        if ($this->has('change_note')) {
            $this->merge(['change_note' => trim((string) $this->input('change_note'))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'description' => ['nullable', 'string', 'max:3000'],
            'change_note' => [$this->isMethod('put') ? 'required' : 'nullable', 'string', 'max:1000'],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_cover' => ['sometimes', 'boolean'],
            'json' => ['required', 'array', 'min:2', 'max:250'],
            'json.*' => ['required'],
        ];
    }

    public function messages(): array
    {
        return [
            'change_note.required' => 'Опиши изменения в новой версии сценария.',
            'change_note.max' => 'Описание изменений не должно превышать 1000 символов.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $script = $this->input('json');

            if (! is_array($script) || ! array_is_list($script)) {
                $validator->errors()->add('json', 'Сценарий должен быть массивом в формате Bloodstar JSON.');
                return;
            }

            $metadata = $script[0] ?? null;
            if (! is_array($metadata) || ($metadata['id'] ?? null) !== '_meta') {
                $validator->errors()->add('json', 'Первым элементом JSON должны быть метаданные сценария (_meta).');
                return;
            }

            $allowedTeams = ['townsfolk', 'outsider', 'minion', 'demon', 'traveller', 'traveler', 'fabled'];
            $roleIds = [];
            $roleCount = 0;
            $roleCodes = array_values(array_unique(array_filter(
                array_map(static function (mixed $role): string {
                    if (is_string($role)) {
                        return trim($role);
                    }

                    return is_array($role) && array_keys($role) === ['code']
                        ? trim((string) $role['code'])
                        : '';
                }, array_slice($script, 1)),
            )));
            $knownRoleCodes = Role::query()
                ->whereIn('code', $roleCodes)
                ->pluck('code')
                ->flip()
                ->all();

            foreach (array_slice($script, 1) as $index => $role) {
                $code = is_string($role)
                    ? trim($role)
                    : (is_array($role) && array_keys($role) === ['code'] ? trim((string) $role['code']) : null);

                if ($code !== null) {
                    $id = $code;
                    if ($id === '' || ! isset($knownRoleCodes[$id])) {
                        $validator->errors()->add("json.{$index}", "Роль с кодом «{$id}» не найдена.");
                        continue;
                    }
                } elseif (is_array($role)) {
                    $id = trim((string) ($role['id'] ?? ''));
                    $name = trim((string) ($role['name'] ?? ''));
                    $team = strtolower(trim((string) ($role['team'] ?? '')));

                    if ($id === '' || $name === '' || ! in_array($team, $allowedTeams, true)) {
                        $validator->errors()->add(
                            "json.{$index}",
                            'У объекта роли должны быть id, name и допустимая команда.',
                        );
                        continue;
                    }
                } else {
                    $validator->errors()->add("json.{$index}", 'Роль должна быть строковым code или объектом.');
                    continue;
                }

                if (isset($roleIds[$id])) {
                    $validator->errors()->add("json.{$index}.id", 'Идентификаторы ролей должны быть уникальными.');
                    continue;
                }

                $roleIds[$id] = true;
                $roleCount++;
            }

            if ($roleCount === 0) {
                $validator->errors()->add('json', 'В сценарии должна быть хотя бы одна роль.');
            }
        });
    }
}
