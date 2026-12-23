<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiSubscription extends Model
{
    protected $table = 'api_subscriptions';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'credits_per_month' => 'integer',
        'price_paise' => 'integer',
        'current_period_start' => 'datetime',
        'current_period_end' => 'datetime',
        'credits_through' => 'datetime',
        'last_provider_event_at' => 'datetime',
        'cancel_at_period_end' => 'boolean',
        'total_count' => 'integer',
    ];

    public function workspace()
    {
        return $this->belongsTo(Workspace::class, 'workspace_id', 'id');
    }

    public function purchase()
    {
        return $this->belongsTo(ApiPurchase::class, 'api_purchase_id', 'id');
    }

    public function plan()
    {
        return $this->belongsTo(ApiPlan::class, 'api_plan_id', 'id');
    }
}
