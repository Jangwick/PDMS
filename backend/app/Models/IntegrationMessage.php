<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One batch received on POST /api/integrations/receive. */
class IntegrationMessage extends Model
{
    protected $fillable = [
        'integration_client_id',
        'source',
        'type',
        'status',
        'record_count',
        'accepted',
        'rejected',
        'payload',
        'ip_address',
    ];

    protected $casts = [
        'rejected' => 'array',
        'payload' => 'array',
    ];
}
