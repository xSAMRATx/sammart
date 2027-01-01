<?php
namespace Tests\Feature;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// The whole flow in one diagram:
//   Customer places order -> Pending history
//     -> Admin confirms/ships -> each real status change adds one dated history row
//     -> Payment-only update -> no duplicate timeline row
//   Customer cancels another order -> Pending + Cancelled history
//   Another customer opens the order -> 403
class OrderStatusTimelineTest extends TestCase
{
    use RefreshDatabase;
    private User $customer; private User $admin; private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('currency_code', 'BDT');
        Setting::set('delivery_charge', '80');
        Setting::set('free_delivery_above', '2000');
        $this->customer = User::factory()->create(['role' => UserRole::Customer]);
        $this->admin = User::factory()->create(['role' => UserRole::Admin]);
        $category = Category::create(['name' => 'Electronics', 'slug' => 'electronics']);
        $this->product = Product::create(['category_id' => $category->id, 'name' => 'Headphones',
            'slug' => 'headphones', 'price' => 1000, 'stock' => 10, 'is_active' => true]);
    }

    private function placeOrder(): int
    {
        $this->actingAs($this->customer)->postJson('/api/cart', ['product_id' => $this->product->id])->assertOk();
        return $this->actingAs($this->customer)->postJson('/api/orders', [
            'customer_name' => 'Demo', 'customer_phone' => '017', 'shipping_address' => 'House 1',
            'city' => 'Dhaka', 'payment_method' => 'cod',
        ])->assertCreated()->assertJsonPath('data.status_history.0.status', 'pending')->json('data.id');
    }

    public function test_order_timeline_records_each_status_change_once(): void
    {
        $orderId = $this->placeOrder();
        $this->actingAs($this->admin)->patchJson("/api/admin/orders/{$orderId}/status", ['status' => 'confirmed'])->assertOk();
        $this->actingAs($this->admin)->patchJson("/api/admin/orders/{$orderId}/status", ['status' => 'shipped'])->assertOk();
        $this->actingAs($this->admin)->patchJson("/api/admin/orders/{$orderId}/status", [
            'status' => 'shipped', 'payment_status' => 'paid',
        ])->assertOk();

        $response = $this->actingAs($this->customer)->getJson("/api/orders/{$orderId}")
            ->assertOk()->assertJsonCount(3, 'data.status_history');
        $this->assertSame(['pending', 'confirmed', 'shipped'],
            collect($response->json('data.status_history'))->pluck('status')->all());
        $this->assertNotEmpty($response->json('data.status_history.2.created_at'));

        $stranger = User::factory()->create(['role' => UserRole::Customer]);
        $this->actingAs($stranger)->getJson("/api/orders/{$orderId}")->assertForbidden();
    }

    public function test_cancelled_order_timeline_is_kept(): void
    {
        $orderId = $this->placeOrder();
        $this->actingAs($this->customer)->postJson("/api/orders/{$orderId}/cancel")
            ->assertOk()->assertJsonCount(2, 'data.status_history')
            ->assertJsonPath('data.status_history.1.status', OrderStatus::Cancelled->value);
        $this->assertSame(['pending', 'cancelled'],
            Order::findOrFail($orderId)->statusHistories->pluck('status')->map(fn($status) => $status->value)->all());
    }
}
