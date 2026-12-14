<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Response extends Model
{
    use HasFactory;

    const UPDATED_AT = null;

    protected $fillable = [
        'ipad_instance_id',
        'answer_option_id',
        'workshop_option_id',
        'answer_text',
        'client_uuid',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function ipadInstance(): BelongsTo
    {
        return $this->belongsTo(IpadInstance::class);
    }

    public function answerOption(): BelongsTo
    {
        return $this->belongsTo(AnswerOption::class);
    }

    public function workshopOption(): BelongsTo
    {
        return $this->belongsTo(WorkshopOption::class);
    }
}
