<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $fillable = [
        'store_description',
        'email',
        'phone',
        'address',
        'shipping_fee',
        'free_shipping_limit',
        'payment_mode',
        'maintenance',
    ];
}
