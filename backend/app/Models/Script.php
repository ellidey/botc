<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Script extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'creator_id',
        'image',
        'cover_image',
        'description',
        'color',
        'json',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'json' => 'array',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function favoritedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'script_favorites')->withTimestamps();
    }

    public function likes(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'script_likes')->withTimestamps();
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ScriptComment::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ScriptVersion::class)->orderByDesc('version');
    }

    /**
     * Return the stored compact script with role codes expanded for clients.
     *
     * @return array<int, mixed>
     */
    public function expandedJson(): array
    {
        $storedScript = is_array($this->json) ? $this->json : [];
        $metadata = null;
        $roles = [];

        foreach ($storedScript as $index => $entry) {
            if (is_array($entry) && (($entry['id'] ?? null) === '_meta' || ($index === 0 && ! isset($entry['team'])))) {
                $metadata ??= $entry;
                continue;
            }

            $roles[] = $entry;
        }

        $codes = [];

        foreach ($roles as $entry) {
            $code = $this->roleCodeFromEntry($entry);
            if ($code !== null) {
                $codes[] = $code;
            }
        }

        $rolesByCode = Role::query()
            ->whereIn('code', array_values(array_unique($codes)))
            ->get()
            ->keyBy('code');

        foreach ($roles as $index => $entry) {
            $code = $this->roleCodeFromEntry($entry);
            if ($code === null) {
                continue;
            }

            $role = $rolesByCode->get($code);
            if ($role instanceof Role) {
                $roles[$index] = $role->toScriptJson();
            }
        }

        return array_values($metadata === null ? $roles : [$metadata, ...$roles]);
    }

    private function roleCodeFromEntry(mixed $entry): ?string
    {
        if (is_string($entry)) {
            return trim($entry);
        }

        if (is_array($entry) && array_keys($entry) === ['code']) {
            return trim((string) $entry['code']);
        }

        return null;
    }
}
