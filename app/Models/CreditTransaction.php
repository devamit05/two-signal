<?php

namespace App\Models;

use App\Support\SupabaseAudiences;
use Illuminate\Database\Eloquent\Model;

class CreditTransaction extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'occurred_on' => 'date',
            'points_delta' => 'integer',
            'balance' => 'integer',
        ];
    }

    public function getConnectionName(): ?string
    {
        return SupabaseAudiences::enabled() ? SupabaseAudiences::connection() : null;
    }
}
