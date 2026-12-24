<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartOrderTest extends TestCase
{
    use RefreshDatabase;

    private function product(int $price = 50000, int $stock = 5, array $extra = []): Product
    {
        $cat = Category::firstOrCreate(['slug' => 'burger'], ['name' => 'Burger', 'icon' => '🍔']);

        return Product::create(array_merge([
            'category_id' => $cat->id, 'name' => 'Burger ' . uniqid(), 'slug' => 'burger-' . uniqid(),
            'price' => $price, 'stock' => $stock, 'is_active' => true,
        ], $extra));
    }

    private function checkout(User $user, array $override = [])
    {
        $this->actingAs($user)->get('/checkout')->assertOk();
        $token = session('checkout_token');

        return $this->actingAs($user)->post('/checkout', array_merge([
            'receiver_name' => 'Nguyen Van A', 'phone' => '0912345678',
            'address' => '1 Le Loi', 'checkout_token' => $token,
        ], $override));
    }

    public function test_add_to_cart_and_stock_limit(): void
    {
        $p = $this->product(50000, 3);

        $this->post("/cart/add/{$p->id}", ['quantity' => 2])->assertSessionHas('success');
        $this->assertSame(2, session('cart')[$p->id]);

        $this->post("/cart/add/{$p->id}", ['quantity' => 2])->assertSessionHas('error'); // 4 > 3
        $this->assertSame(2, session('cart')[$p->id]);
    }

    public function test_cannot_add_inactive_or_out_of_stock_product(): void
    {
        $hidden = $this->product(10000, 5, ['is_active' => false]);
        $empty = $this->product(10000, 0);

        $this->post("/cart/add/{$hidden->id}", ['quantity' => 1])->assertSessionHas('error');
        $this->post("/cart/add/{$empty->id}", ['quantity' => 1])->assertSessionHas('error');
        $this->assertEmpty(session('cart', []));
    }

    public function test_cart_update_and_remove(): void
    {
        $p = $this->product(20000, 10);
        $this->post("/cart/add/{$p->id}", ['quantity' => 1]);

        $this->patch("/cart/{$p->id}", ['quantity' => 4]);
        $this->assertSame(4, session('cart')[$p->id]);

        $this->delete("/cart/{$p->id}");
        $this->assertArrayNotHasKey($p->id, session('cart', []));
    }

    public function test_totals_shipping_and_coupon(): void
    {
        $p = $this->product(60000, 10);
        \App\Models\Coupon::create(['code' => 'CAFE10', 'discount_percent' => 10, 'min_order' => 100000]);

        $this->post("/cart/add/{$p->id}", ['quantity' => 2]); // 120.000 → có phí ship 15.000
        $this->post('/cart-coupon', ['code' => 'cafe10'])->assertSessionHas('success');

        $totals = app(\App\Services\CartService::class)->totals();
        $this->assertSame(120000, $totals['subtotal']);
        $this->assertSame(15000, $totals['shipping']);
        $this->assertSame(12000, $totals['discount']);
        $this->assertSame(123000, $totals['total']);

        $this->post('/cart-coupon', ['code' => 'NOPE'])->assertSessionHas('error');
    }

    public function test_place_order_decrements_stock_and_snapshots_price(): void
    {
        $user = User::factory()->create();
        $p = $this->product(50000, 5);
        $this->post("/cart/add/{$p->id}", ['quantity' => 2]);

        $this->checkout($user)->assertRedirect();

        $order = Order::firstOrFail();
        $this->assertSame(Order::PENDING, $order->status);
        $this->assertSame(115000, $order->total); // 100.000 + 15.000 ship
        $this->assertSame(3, $p->fresh()->stock);
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'price' => 50000, 'quantity' => 2]);

        // Đổi giá sau khi đặt không ảnh hưởng đơn cũ.
        $p->update(['price' => 99000]);
        $this->assertSame(50000, $order->items()->first()->price);
        $this->assertEmpty(session('cart', []));
    }

    public function test_double_submit_does_not_create_duplicate_orders(): void
    {
        $user = User::factory()->create();
        $p = $this->product(80000, 5);
        $this->post("/cart/add/{$p->id}", ['quantity' => 1]);

        $this->actingAs($user)->get('/checkout');
        $payload = [
            'receiver_name' => 'A', 'phone' => '0912345678', 'address' => 'X', 'checkout_token' => session('checkout_token'),
        ];

        $this->actingAs($user)->post('/checkout', $payload);
        $this->actingAs($user)->post('/checkout', $payload); // gửi lại cùng token

        $this->assertSame(1, Order::count());
    }

    public function test_checkout_validation_and_empty_cart(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/checkout')->assertRedirect(route('cart.index'));

        $p = $this->product();
        $this->post("/cart/add/{$p->id}", ['quantity' => 1]);
        $this->checkout($user, ['phone' => 'abc', 'address' => ''])->assertSessionHasErrors(['phone', 'address']);
        $this->assertSame(0, Order::count());
    }

    public function test_order_fails_if_stock_dropped_after_adding_to_cart(): void
    {
        $user = User::factory()->create();
        $p = $this->product(50000, 3);
        $this->post("/cart/add/{$p->id}", ['quantity' => 3]);
        $p->update(['stock' => 1]); 

        $this->checkout($user)->assertSessionHas('error');
        $this->assertSame(0, Order::count());
        $this->assertSame(1, $p->fresh()->stock);
    }

    public function test_customer_cancel_rules_and_stock_restore(): void
    {
        $user = User::factory()->create();
        $p = $this->product(50000, 5);
        $this->post("/cart/add/{$p->id}", ['quantity' => 2]);
        $this->checkout($user);
        $order = Order::firstOrFail();

        $this->actingAs($user)->post("/orders/{$order->id}/cancel")->assertSessionHas('success');
        $this->assertSame(Order::CANCELLED, $order->fresh()->status);
        $this->assertSame(5, $p->fresh()->stock); // đã hoàn kho

        // Đơn đã xác nhận thì khách không tự hủy được.
        $confirmed = Order::create([
            'code' => 'CFTEST1', 'user_id' => $user->id, 'receiver_name' => 'A', 'phone' => '0912345678',
            'address' => 'X', 'subtotal' => 1, 'total' => 1, 'status' => Order::CONFIRMED,
        ]);
        $this->actingAs($user)->post("/orders/{$confirmed->id}/cancel")->assertSessionHas('error');
        $this->assertSame(Order::CONFIRMED, $confirmed->fresh()->status);
    }

    public function test_customer_cannot_view_someone_elses_order(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $order = Order::create([
            'code' => 'CFTEST2', 'user_id' => $owner->id, 'receiver_name' => 'A', 'phone' => '0912345678',
            'address' => 'X', 'subtotal' => 1, 'total' => 1,
        ]);

        $this->actingAs($other)->get("/orders/{$order->id}")->assertForbidden();
        $this->actingAs($owner)->get("/orders/{$order->id}")->assertOk();
    }

    public function test_staff_status_flow_and_revenue_only_counts_completed(): void
    {
        $staff = User::factory()->create();
        $staff->forceFill(['role' => 'staff'])->save();
        $customer = User::factory()->create();
        $order = Order::create([
            'code' => 'CFTEST3', 'user_id' => $customer->id, 'receiver_name' => 'A', 'phone' => '0912345678',
            'address' => 'X', 'subtotal' => 100000, 'total' => 100000,
        ]);

    
        $this->actingAs($staff)->patch("/admin/orders/{$order->id}/status", ['status' => 'completed'])->assertSessionHas('error');
        $this->assertSame(0, (int) Order::completed()->sum('total'));

        foreach (['confirmed', 'preparing', 'delivering', 'completed'] as $s) {
            $this->actingAs($staff)->patch("/admin/orders/{$order->id}/status", ['status' => $s])->assertSessionHas('success');
        }
        $this->assertSame(100000, (int) Order::completed()->sum('total'));
    }
}
