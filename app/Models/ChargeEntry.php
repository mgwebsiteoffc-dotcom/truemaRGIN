<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChargeEntry extends Model
{
    protected $table = 'charge_entries';
    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];
}
