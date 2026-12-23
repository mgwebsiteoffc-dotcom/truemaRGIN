<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PriceCheck extends Model
{
    protected $table = 'price_checks';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['checked_at' => 'datetime'];
}
