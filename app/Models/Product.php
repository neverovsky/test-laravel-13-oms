<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Product extends Model
{
    use HasFactory;

    public function decreaseStock($qty): int
    {
        return Product::query()->where('id', $this->id)->decrement('stock', $qty);
    }
}
