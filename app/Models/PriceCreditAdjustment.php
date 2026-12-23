<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PriceCreditAdjustment extends Model
{
    protected $table = 'price_credit_adjustments';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'amount' => 'integer',
        'previous_limit' => 'integer',
        'new_limit' => 'integer',
    ];
}
