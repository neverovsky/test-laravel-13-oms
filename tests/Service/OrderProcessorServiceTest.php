<?php

namespace Tests\Service;

use App\Exceptions\Order\AlreadyProcessedException;
use App\Exceptions\Order\OutOfStockException;
use App\Exceptions\Order\ProductNotExistsException;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\OrderStatus;
use App\Service\OrderProcessorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrderProcessorServiceTest extends TestCase
{
    use RefreshDatabase;

    private OrderProcessorService $orderProcessorService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orderProcessorService = new OrderProcessorService;
    }

    private function createPendingOrder(): Order
    {
        return Order::factory()->create(['status' => OrderStatus::PENDING]);
    }

    private function createProcessedOrder(): Order
    {
        return Order::factory()->create(['status' => OrderStatus::PROCESSED]);
    }


    private function addItem(Order $order, int $stock, int $quantity): Product
    {
        $product = Product::factory()->create(['stock' => $stock]);

        OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
        ]);

        return $product;
    }

    public function test_already_processed()
    {
        $order = $this->createProcessedOrder();

        $this->expectException(AlreadyProcessedException::class);

        $this->orderProcessorService->process($order);
    }

    public function test_product_not_found()
    {
        $order = $this->createPendingOrder();
        $product = $this->addItem($order, stock: 5, quantity: 2);

        // delete product for reproduce
        DB::statement('PRAGMA defer_foreign_keys = ON');
        OrderItem::where('order_id', $order->id)->update(['product_id' => 999999]);

        try {
            $this->orderProcessorService->process($order);
            $this->fail('ProductNotExistsException not thrown');
        } catch (ProductNotExistsException) {
            // expected
        }

        $this->assertSame(5, $product->fresh()->stock);
        $this->assertSame(OrderStatus::PENDING, $order->fresh()->status);
    }


    public function test_out_of_stock()
    {
        $order = $this->createPendingOrder();
        $product = $this->addItem($order, stock: 1, quantity: 2);

        try {
            $this->orderProcessorService->process($order);
            $this->fail('OutOfStockException not thrown');
        } catch (OutOfStockException) {
            // expected
        }

        $this->assertSame(1, $product->fresh()->stock);
        $this->assertSame(OrderStatus::PENDING, $order->fresh()->status);
    }

    public function test_nothing_changes_when_only_one_product_is_out_of_stock()
    {
        $order = $this->createPendingOrder();
        $enoughStock = $this->addItem($order, stock: 10, quantity: 2);
        $notEnoughStock = $this->addItem($order, stock: 1, quantity: 5);
        $alsoEnoughStock = $this->addItem($order, stock: 3, quantity: 3);

        try {
            $this->orderProcessorService->process($order);
            $this->fail('OutOfStockException not thrown');
        } catch (OutOfStockException) {
            // expected
        }

        $this->assertSame(10, $enoughStock->fresh()->stock);
        $this->assertSame(1, $notEnoughStock->fresh()->stock);
        $this->assertSame(3, $alsoEnoughStock->fresh()->stock);
        $this->assertSame(OrderStatus::PENDING, $order->fresh()->status);
    }

    public function test_process_decreases_stock_and_marks_order_processed()
    {
        $order = $this->createPendingOrder();
        $product1 = $this->addItem($order, stock: 5, quantity: 2);
        $product2 = $this->addItem($order, stock: 3, quantity: 3);
        $product3 = $this->addItem($order, stock: 10, quantity: 1);

        $this->orderProcessorService->process($order);

        $this->assertSame(3, $product1->fresh()->stock);
        $this->assertSame(0, $product2->fresh()->stock);
        $this->assertSame(9, $product3->fresh()->stock);
        $this->assertSame(OrderStatus::PROCESSED, $order->fresh()->status);
    }

    public function test_stock_never_goes_negative_when_orders_compete_for_same_product()
    {
        $product = Product::factory()->create(['stock' => 3]);

        $firstOrder = $this->createPendingOrder();
        $secondOrder = $this->createPendingOrder();

        foreach ([$firstOrder, $secondOrder] as $order) {
            OrderItem::factory()->create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'quantity' => 2,
            ]);
        }

        $this->orderProcessorService->process($firstOrder);

        try {
            $this->orderProcessorService->process($secondOrder);
            $this->fail('OutOfStockException not thrown');
        } catch (OutOfStockException) {
            // expected
        }

        $this->assertSame(1, $product->fresh()->stock);
        $this->assertSame(OrderStatus::PROCESSED, $firstOrder->fresh()->status);
        $this->assertSame(OrderStatus::PENDING, $secondOrder->fresh()->status);
    }
}
