<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiWebhookEvent extends Model
{
    protected $table = 'api_webhook_events';

    protected $primaryKey = 'event_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'provider_event_at' => 'datetime',
    ];
}
