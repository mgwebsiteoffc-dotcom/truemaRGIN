<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiCreditTransaction extends Model
{
    protected $table = 'api_credit_transactions';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'credits_delta' => 'integer',
        'balance_after' => 'integer',
    ];
}
