<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JourneyStepRun extends Model
{
    protected $fillable = [
        'journey_enrollment_id',
        'step_index',
        'status',
    ];

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(JourneyEnrollment::class, 'journey_enrollment_id');
    }
}
