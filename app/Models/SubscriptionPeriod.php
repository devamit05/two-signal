<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionPeriod extends Model
{
    protected $fillable = [
        'app_user_id',
        'revenuecat_customer_id',
        'rc_subscription_id',
        'store_transaction_id',
        'product_id',
        'plan_type',
        'period_type',
        'starts_at',
        'ends_at',
        'paid_months',
        'refunded_at',
        'source',
        'environment',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'refunded_at' => 'datetime',
            'paid_months' => 'integer',
        ];
    }

    public function appUser(): BelongsTo
    {
        return $this->belongsTo(AppUser::class);
    }

    /**
     * @return array{
     *     starts_at: CarbonInterface,
     *     ends_at: CarbonInterface|null,
     *     paid_months: int,
     *     period_type: string,
     *     plan_type: string,
     *     refunded_at: CarbonInterface|null
     * }
     */
    public function toLengthArray(): array
    {
        return [
            'starts_at' => $this->starts_at,
            'ends_at' => $this->ends_at,
            'paid_months' => (int) $this->paid_months,
            'period_type' => (string) $this->period_type,
            'plan_type' => (string) $this->plan_type,
            'refunded_at' => $this->refunded_at,
        ];
    }
}
