<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IpadInstance extends Model
{
    use HasFactory;

    public const DEFAULT_PROMPT = 'Aan welke workshop heb je meegedaan?';

    const UPDATED_AT = null;

    protected $attributes = [
        'header_text' => self::DEFAULT_PROMPT,
        'question_text' => self::DEFAULT_PROMPT,
        'is_active' => true,
    ];

    protected $fillable = [
        'name',
        'description',
        'header_text',
        'is_active',
        'created_at',
        'question_text',
        'pairing_code',
        'last_seen_at',
        'department_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'last_seen_at' => 'datetime',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function answerOptions(): HasMany
    {
        return $this->hasMany(AnswerOption::class)->orderBy('sort_order');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(Response::class);
    }

    public function workshopOptions(): HasMany
    {
        return $this->hasMany(WorkshopOption::class);
    }

    public function activeWorkshopOptions(): HasMany
    {
        return $this->workshopOptions()->whereNull('archived_at');
    }
}
