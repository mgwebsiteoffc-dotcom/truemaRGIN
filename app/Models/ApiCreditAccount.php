<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiCreditAccount extends Model
{
    protected $table = 'api_credit_accounts';

    protected $primaryKey = 'workspace_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['balance' => 'integer'];
}
