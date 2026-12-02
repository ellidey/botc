<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScriptVersion extends Model
{
    protected $fillable = [
        'script_id', 'version', 'change_note', 'name', 'image', 'cover_image', 'description', 'color', 'json',
    ];

    protected function casts(): array
    {
        return ['json' => 'array'];
    }

    public function script(): BelongsTo
    {
        return $this->belongsTo(Script::class);
    }

    /** @return array<int, mixed> */
    public function expandedJson(): array
    {
        $stored = is_array($this->json) ? $this->json : [];
        $metadata = null;
        $roles = [];
        foreach ($stored as $index => $entry) {
            if (is_array($entry) && (($entry['id'] ?? null) === '_meta' || ($index === 0 && ! isset($entry['team'])))) {
                $metadata ??= $entry;
            } else {
                $roles[] = $entry;
            }
        }

        $codes = array_values(array_unique(array_filter(array_map(static function (mixed $entry): ?string {
            if (is_string($entry)) return trim($entry) ?: null;
            if (is_array($entry) && array_keys($entry) === ['code']) return trim((string) $entry['code']) ?: null;
            return null;
        }, $roles))));
        $rolesByCode = Role::query()->whereIn('code', $codes)->get()->keyBy('code');

        foreach ($roles as $index => $entry) {
            $code = is_string($entry) ? trim($entry) : (is_array($entry) && array_keys($entry) === ['code'] ? trim((string) $entry['code']) : null);
            if ($code !== null && ($role = $rolesByCode->get($code)) instanceof Role) {
                $roles[$index] = $role->toScriptJson();
            }
        }

        return array_values($metadata === null ? $roles : [$metadata, ...$roles]);
    }
}
