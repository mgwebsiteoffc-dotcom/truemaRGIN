<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiPurchase extends Model
{
    protected $table = 'api_purchases';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'credits' => 'integer',
        'validity_days' => 'integer',
        'provider_price_paise' => 'integer',
        'markup_paise_per_credit' => 'integer',
        'markup_percent' => 'float',
        'markup_paise' => 'integer',
        'base_price_paise' => 'integer',
        'gst_percent' => 'float',
        'gst_paise' => 'integer',
        'gst_included_paise' => 'integer',
        'price_paise' => 'integer',
        'prices_include_gst' => 'boolean',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function workspace()
    {
        return $this->belongsTo(Workspace::class, 'workspace_id', 'id');
    }
}
