<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DigestLog extends Model
{
    protected $table = 'digest_logs';
    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];
}
