<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DelhiveryLog extends Model
{
    protected $fillable = [
        'order_id',
        'waybill',
        'endpoint',
        'method',
        'request_payload',
        'response_payload',
        'http_code',
        'success',
        'error_message',
    ];

    protected $casts = [
        'success'   => 'boolean',
        'http_code' => 'integer',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}