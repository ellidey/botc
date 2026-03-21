<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Fabled extends Model
{
    use HasFactory;

    public const TYPE_STORYTELLER = 'storyteller';
    public const TYPE_CHRONICLER = 'chronicler';

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'fabled';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'image',
        'description',
        'type',
    ];

    /**
     * Rooms that use this fabled legend.
     */
    public function rooms(): BelongsToMany
    {
        return $this->belongsToMany(Room::class, 'fabled_room')
            ->withPivot('position');
    }
}
