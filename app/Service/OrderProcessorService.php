<?php

namespace App\Service;

use App\Exceptions\Order\AlreadyProcessedException;
use App\Exceptions\Order\OutOfStockException;
use App\Exceptions\Order\ProductNotExistsException;
use App\Models\Order;
use App\Models\Product;
use App\OrderStatus;
use Illuminate\Support\Facades\DB;

class OrderProcessorService
{
    /**
     * @param Order $order
     * @return true
     * @throws \Throwable|OutOfStockException
     */
    public function process(Order $order): true
    {
        // check if all items exists and have qty
        DB::transaction(function () use ($order) {

            $order = $order->getLocked();

            if ($order->status == OrderStatus::PROCESSED) {
                throw new AlreadyProcessedException('Already processed');
            }

            $orderItems = $order->orderItems;

            $products = $order->getOrderProductsLocked();

            foreach ($orderItems as $orderItem) {
                /**
                 * @var Product $product
                 */
                $product = $products[$orderItem->product_id] ?? null;
                if(!$product){
                    throw new ProductNotExistsException('Product not found');
                }
                if ($orderItem->quantity < 1 || $orderItem->quantity > $product->stock) {
                    throw new OutOfStockException("Product out of stock");
                }
                $product->decreaseStock($orderItem->quantity);
            }
            $order->status = OrderStatus::PROCESSED;
            $order->save();
        });

        return true;
    }
}
