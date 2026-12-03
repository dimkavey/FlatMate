<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaskTemplate extends Model
{
    public const RECURRENCE_NONE = 'none';
    public const RECURRENCE_DAILY = 'daily';
    public const RECURRENCE_WEEKLY = 'weekly';
    public const RECURRENCE_MONTHLY = 'monthly';

    public const RECURRENCE_LABELS = [
        self::RECURRENCE_NONE => 'Jednorazowo',
        self::RECURRENCE_DAILY => 'Codziennie',
        self::RECURRENCE_WEEKLY => 'Co tydzień',
        self::RECURRENCE_MONTHLY => 'Co miesiąc',
    ];

    protected $fillable = [
        'flat_id',
        'created_by',
        'title',
        'description',
        'recurrence',
        'rotate_assignees',
        'default_assignee_id',
    ];

    protected $casts = [
        'rotate_assignees' => 'boolean',
    ];

    public function flat(): BelongsTo
    {
        return $this->belongsTo(Flat::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function defaultAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'default_assignee_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function recurrenceLabel(): string
    {
        return self::RECURRENCE_LABELS[$this->recurrence] ?? $this->recurrence;
    }
}
