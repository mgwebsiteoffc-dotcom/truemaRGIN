<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiPlan extends Model
{
    protected $table = 'api_plans';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'credits' => 'integer',
        'provider_price_paise' => 'integer',
        'validity_days' => 'integer',
        'markup_paise_per_credit' => 'integer',
        'markup_percent' => 'float',
        'is_estimate' => 'boolean',
        'active' => 'boolean',
        'sort_order' => 'integer',
        'razorpay_plan_price_paise' => 'integer',
    ];
}
