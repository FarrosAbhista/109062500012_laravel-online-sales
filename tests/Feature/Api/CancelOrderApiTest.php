<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ShippingService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CancelOrderApiTest extends TestCase
{
    use RefreshDatabase;

    private function buatPesanan(User $customer, Product $product, string $status, int $qty = 2): Order
    {
        $shipping = ShippingService::create([
            'courier' => 'JNE',
            'service' => 'REG',
            'eta' => '2-3 hari',
            'cost' => 20000,
            'is_active' => true,
        ]);

        $subtotal = $product->price * $qty;

        $order = Order::create([
            'code' => 'ORD-TEST-' . uniqid(),
            'user_id' => $customer->id,
            'shipping_service_id' => $shipping->id,
            'recipient_name' => 'Pelanggan',
            'phone' => '081234567890',
            'address' => 'Purwokerto',
            'shipping_courier' => 'JNE',
            'shipping_service' => 'REG',
            'shipping_eta' => '2-3 hari',
            'subtotal' => $subtotal,
            'shipping_cost' => 20000,
            'grand_total' => $subtotal + 20000,
            'status' => $status,
            'ordered_at' => now(),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => $product->price,
            'quantity' => $qty,
            'subtotal' => $subtotal,
        ]);

        return $order;
    }

    private function buatProduk(int $stock = 6): Product
    {
        $category = Category::create(['name' => 'Elektronik', 'slug' => 'elektronik']);

        return Product::create([
            'category_id' => $category->id,
            'sku' => 'SKU-CANCEL',
            'name' => 'Mouse Wireless',
            'slug' => 'mouse-wireless',
            'description' => 'Produk contoh',
            'price' => 150000,
            'stock' => $stock,
            'is_active' => true,
        ]);
    }

    public function test_customer_can_cancel_pending_order_and_stock_is_restored(): void
    {
        $customer = User::create([
            'name' => 'Pelanggan',
            'email' => 'customer@example.com',
            'password' => 'password123',
            'role' => 'customer',
        ]);
        Sanctum::actingAs($customer, ['customer']);

        $product = $this->buatProduk(6);
        $order = $this->buatPesanan($customer, $product, 'pending', 2);

        $response = $this->patchJson("/api/v1/orders/{$order->id}/cancel");

        $response->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'IN',
            'quantity' => 2,
        ]);
        $this->assertSame(8, $product->fresh()->stock);
    }

    public function test_customer_cannot_cancel_validated_order(): void
    {
        $customer = User::create([
            'name' => 'Pelanggan',
            'email' => 'customer@example.com',
            'password' => 'password123',
            'role' => 'customer',
        ]);
        Sanctum::actingAs($customer, ['customer']);

        $product = $this->buatProduk(6);
        $order = $this->buatPesanan($customer, $product, 'validated', 2);

        $response = $this->patchJson("/api/v1/orders/{$order->id}/cancel");

        $response->assertStatus(422);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'validated']);
        $this->assertSame(6, $product->fresh()->stock);
    }

    public function test_customer_cannot_cancel_another_customers_order(): void
    {
        $pemilik = User::create([
            'name' => 'Pemilik',
            'email' => 'pemilik@example.com',
            'password' => 'password123',
            'role' => 'customer',
        ]);
        $penyusup = User::create([
            'name' => 'Penyusup',
            'email' => 'penyusup@example.com',
            'password' => 'password123',
            'role' => 'customer',
        ]);
        Sanctum::actingAs($penyusup, ['customer']);

        $product = $this->buatProduk(6);
        $order = $this->buatPesanan($pemilik, $product, 'pending', 2);

        $response = $this->patchJson("/api/v1/orders/{$order->id}/cancel");

        $response->assertNotFound();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'pending']);
        $this->assertSame(6, $product->fresh()->stock);
    }
}