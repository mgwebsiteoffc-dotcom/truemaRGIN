<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompetitorPrice extends Model
{
    protected $table = 'competitor_prices';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'price_paise' => 'integer',
        'mrp_paise' => 'integer',
        'previous_price_paise' => 'integer',
        'in_stock' => 'boolean',
        'is_current' => 'boolean',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
    ];
}
