<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompetitorWatch extends Model
{
    protected $table = 'competitor_watches';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'platforms' => 'array',
        'places' => 'array',
        'pack_qty' => 'float',
        'every_hours' => 'integer',
    ];
}
