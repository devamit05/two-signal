<?php

namespace App\Models;

use App\Support\SupabaseAudiences;
use Illuminate\Database\Eloquent\Model;

class StudPointTransaction extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'remote_id' => 'integer',
            'points' => 'integer',
            'transaction_date' => 'datetime',
        ];
    }

    public function getConnectionName(): ?string
    {
        return SupabaseAudiences::enabled() ? SupabaseAudiences::connection() : null;
    }
}
