<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkshopOption extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'ipad_instance_id',
        'workshop_id',
        'text',
        'archived_at',
    ];

    protected $casts = [
        'archived_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $option): void {
            $option->text = trim((string) $option->text);

            if ($option->workshop_id) {
                $workshop = Workshop::query()->find($option->workshop_id);

                if ($workshop && $option->text === '') {
                    $option->text = $workshop->text;
                }

                return;
            }

            if ($option->text === '') {
                return;
            }

            $workshop = Workshop::findOrCreateByName($option->text);
            $option->workshop_id = $workshop->id;
            $option->text = $workshop->text;
        });
    }

    public function ipadInstance(): BelongsTo
    {
        return $this->belongsTo(IpadInstance::class);
    }

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class);
    }

    public function isArchived(): bool
    {
        if ($this->relationLoaded('workshop') && $this->workshop) {
            return $this->workshop->isArchived();
        }

        if ($this->workshop_id) {
            return (bool) $this->workshop()->whereNotNull('archived_at')->exists();
        }

        return $this->archived_at !== null;
    }

    public function responses(): HasMany
    {
        return $this->hasMany(Response::class);
    }
}
