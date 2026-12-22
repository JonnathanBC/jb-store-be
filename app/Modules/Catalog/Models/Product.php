<?php

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

#[Fillable([
    'sku',
    'name',
    'slug',
    'description',
    'image_path',
    'stock',
    'base_price',
    'price'
])]
class Product extends Model
{
    //
    use HasUuids;

    protected $keyType = 'string';
    public $incrementing = false;

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
