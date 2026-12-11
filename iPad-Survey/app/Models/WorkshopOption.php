<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkshopOption extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'ipad_instance_id',
        'text',
    ];

    public function ipadInstance(): BelongsTo
    {
        return $this->belongsTo(IpadInstance::class);
    }

    public function answerOptions(): HasMany
    {
        return $this->hasMany(AnswerOption::class)->orderBy('sort_order');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(Response::class);
    }
}
