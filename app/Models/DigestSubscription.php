<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DigestSubscription extends Model
{
    protected $table = 'digest_subscriptions';
    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];
}
