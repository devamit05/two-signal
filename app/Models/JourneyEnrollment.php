<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JourneyEnrollment extends Model
{
    protected $fillable = [
        'journey_id',
        'app_user_id',
        'state',
        'current_step',
        'next_run_at',
        'entered_at',
        'completed_at',
        'exit_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'current_step' => 'integer',
            'next_run_at' => 'datetime',
            'entered_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function journey(): BelongsTo
    {
        return $this->belongsTo(Journey::class);
    }

    public function appUser(): BelongsTo
    {
        return $this->belongsTo(AppUser::class);
    }

    public function stepRuns(): HasMany
    {
        return $this->hasMany(JourneyStepRun::class);
    }
}
