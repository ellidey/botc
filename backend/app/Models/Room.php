<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Room extends Model
{
    use HasFactory, SoftDeletes;

    public const TYPE_PUBLIC = 'public';
    public const TYPE_PRIVATE = 'private';
    public const STATUS_WAIT_START = 'wait:start';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'identifier',
        'type',
        'status',
        'table_seat_ids',
        'script_id',
        'creator_id',
        'closed_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'table_seat_ids' => 'array',
            'closed_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    /**
     * Room creator.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    /**
     * Linked game script.
     */
    public function script(): BelongsTo
    {
        return $this->belongsTo(Script::class, 'script_id');
    }

    /**
     * Users currently seated in this room.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'room_id');
    }

    /**
     * Messages sent in this room.
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'room_id');
    }
}
