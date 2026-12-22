<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiSetting extends Model
{
    protected $table = 'api_settings';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $guarded = [];

    protected $hidden = ['api_key'];

    protected $casts = [
        'provider_cost_paise_per_credit' => 'integer',
        'markup_paise_per_credit' => 'integer',
        'gst_percent' => 'float',
        'prices_include_gst' => 'boolean',
        'enabled' => 'boolean',
    ];
}
