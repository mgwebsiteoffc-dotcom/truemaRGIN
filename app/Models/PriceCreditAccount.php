<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PriceCreditAccount extends Model
{
    protected $table = 'price_credit_accounts';

    protected $primaryKey = 'workspace_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['credit_limit' => 'integer'];
}
