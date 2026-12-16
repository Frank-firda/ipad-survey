<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AnswerOption extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'ipad_instance_id',
        'value',
        'text',
        'sort_order',
    ];

    protected $casts = [
        'value' => 'integer',
        'sort_order' => 'integer',
    ];

    public function ipadInstance(): BelongsTo
    {
        return $this->belongsTo(IpadInstance::class);
    }

    public function responses(): HasMany
    {
        return $this->hasMany(Response::class);
    }
}
