<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A PDMS row already created in the gateway's PDMS module, with the gateway's id for it. */
class GatewayExport extends Model
{
    protected $fillable = ['model_type', 'model_id', 'gateway_id'];
}
