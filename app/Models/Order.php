<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $fillable = [
        'user_id',
        'order_number',

        'subtotal',
        'discount',
        'shipping',
        'gst',
        'total',
        'coupon_code',

        'status',
        'name',
        'email',
        'phone',
        'address',
    ];

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
