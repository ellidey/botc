<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use App\Services\TableMedia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected static function booted(): void
    {
        static::updated(function (User $user) {
            $room = $user->getOriginal('room_id');
            if (!$room || !$user->wasChanged(['room_id', 'table_seat'])) {
                return;
            }

            $previous = TableMedia::voiceChannels($user->getOriginal('table_seat'));
            $channels = $user->wasChanged('room_id')
                ? [...$previous, 'video']
                : array_diff($previous, TableMedia::voiceChannels($user->table_seat));
            if (!$user->wasChanged('room_id') && (bool) $user->getOriginal('table_seat') !== (bool) $user->table_seat) {
                $channels[] = 'video';
            }
            $call = Cache::get("voice:active:{$room}:{$user->id}");
            if ($call) {
                $channels[] = $call;
            }
            DB::afterCommit(fn () => app(TableMedia::class)->disconnect($room, $user->id, $channels));
        });
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'avatar',
        'room_id',
        'table_seat',
        'hand_raised',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'profile_privacy' => 'array',
            'password' => 'hashed',
            'hand_raised' => 'boolean',
        ];
    }

    /**
     * Rooms created by user.
     */
    public function createdRooms(): HasMany
    {
        return $this->hasMany(Room::class, 'creator_id');
    }

    /**
     * Scenarios shared by this user.
     */
    public function createdScripts(): HasMany
    {
        return $this->hasMany(Script::class, 'creator_id');
    }

    public function favoriteScripts(): BelongsToMany
    {
        return $this->belongsToMany(Script::class, 'script_favorites')->withTimestamps();
    }

    public function likedScripts(): BelongsToMany
    {
        return $this->belongsToMany(Script::class, 'script_likes')->withTimestamps();
    }

    public function scriptComments(): HasMany
    {
        return $this->hasMany(ScriptComment::class);
    }

    /**
     * Active room where user is seated.
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    /**
     * Messages sent by user.
     */
    public function sentMessages(): HasMany
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    /**
     * Messages addressed to user.
     */
    public function receivedMessages(): HasMany
    {
        return $this->hasMany(Message::class, 'recipient_id');
    }

    /**
     * Night information sent by user.
     */
    public function sentNightInfos(): HasMany
    {
        return $this->hasMany(NightInfo::class, 'sender_id');
    }

    /**
     * Night information received by user.
     */
    public function receivedNightInfos(): HasMany
    {
        return $this->hasMany(NightInfo::class, 'recipient_id');
    }
}
