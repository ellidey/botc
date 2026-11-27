<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScriptComment extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'script_id',
        'body',
    ];

    public function script(): BelongsTo
    {
        return $this->belongsTo(Script::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
