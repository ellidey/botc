<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'team',
        'edition',
        'alignment',
        'description',
        'image',
        'image_good',
        'image_evil',
        'first_night',
        'first_night_reminder',
        'other_night',
        'other_night_reminder',
        'reminders',
        'reminders_global',
        'setup',
        'special',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reminders' => 'array',
            'reminders_global' => 'array',
            'setup' => 'boolean',
            'special' => 'array',
        ];
    }

    /**
     * Build the full role format consumed by script and game clients.
     *
     * @return array<string, mixed>
     */
    public function toScriptJson(): array
    {
        $role = [
            'id' => $this->code,
            'name' => $this->name,
            'team' => $this->team,
            'edition' => $this->edition,
            'alignment' => $this->alignment,
            'ability' => $this->description,
            'image' => $this->image,
            'imageGood' => $this->image_good,
            'imageEvil' => $this->image_evil,
            'setup' => (bool) $this->setup,
        ];

        if ($this->first_night !== null) {
            $role['firstNight'] = (float) $this->first_night;
        }
        if ($this->first_night_reminder !== null) {
            $role['firstNightReminder'] = $this->first_night_reminder;
        }
        if ($this->other_night !== null) {
            $role['otherNight'] = (float) $this->other_night;
        }
        if ($this->other_night_reminder !== null) {
            $role['otherNightReminder'] = $this->other_night_reminder;
        }
        if ($this->reminders !== null) {
            $role['reminders'] = $this->reminders;
        }
        if ($this->reminders_global !== null) {
            $role['remindersGlobal'] = $this->reminders_global;
        }
        if ($this->special !== null) {
            $role['special'] = $this->special;
        }

        return $role;
    }
}
