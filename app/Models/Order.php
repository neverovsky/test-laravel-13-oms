<?php

namespace App\Models;

use App\OrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['status'])]
class Order extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
        ];
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }


    public function getOrderProductsLocked(): \Illuminate\Database\Eloquent\Collection
    {
        return Product::query()
            ->lockForUpdate()
            ->whereIn('id', $this->orderItems()->pluck('product_id'))
            ->orderBy('id', 'asc')
            ->get()->keyBy('id');
    }

    public function getLocked(): Order
    {
        return Order::query()->lockForUpdate()->findOrFail($this->id);
    }

}
