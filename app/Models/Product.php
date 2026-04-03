<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = [
        'category_id',
        'name',
        'slug',
        'description',
        'type',
        'longevity',
        'price',
        'sale_price',
        'image',
        'is_active',

        'instagram',
        'facebook',
        'pinterest',
        'linkedin',
        'twitter',
        'youtube',
        'is_offer',
    ];

    protected $appends = ['image_url'];

    public function getImageUrlAttribute()
    {
        return $this->image
            ? asset('storage/'.$this->image)
            : null;
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }
}
