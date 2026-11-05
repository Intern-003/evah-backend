<?php

namespace App\Models;
use App\Models\ProductVariant;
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
            ? url('public/storage/'.$this->image)
            : null;
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }
    public function variants()
{
    return $this->hasMany(ProductVariant::class)
        ->orderBy('sort_order')
        ->orderBy('id');
}

public function activeVariants()
{
    return $this->hasMany(ProductVariant::class)
        ->where('is_active', true)
        ->orderBy('sort_order')
        ->orderBy('id');
}
}
