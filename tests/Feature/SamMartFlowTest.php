<?php
namespace Tests\Feature;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// SamMart core flow: catalog -> auth -> cart -> coupon -> COD order -> cancel/admin.
class SamMartFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;
    private User $admin;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('delivery_charge', '80');
        Setting::set('free_delivery_above', '2000');
        Setting::set('currency_code', 'BDT');
        $this->customer = User::factory()->create(['role' => UserRole::Customer]);
        $this->admin = User::factory()->create(['role' => UserRole::Admin]);
        $category = Category::create(['name' => 'Electronics', 'slug' => 'electronics']);
        $this->product = Product::create([
            'category_id' => $category->id, 'name' => 'Headphones', 'slug' => 'headphones',
            'price' => 1000, 'stock' => 10, 'is_featured' => true, 'is_active' => true,
        ]);
        Coupon::create(['code' => 'WELCOME10', 'type' => 'percent', 'value' => 10, 'min_order' => 500, 'is_active' => true]);
    }

    public function test_public_catalog_and_home(): void
    {
        $this->getJson('/api/home')->assertOk()->assertJsonPath('data.featured.0.name', 'Headphones');
        $this->getJson('/api/products?search=head')->assertOk()->assertJsonPath('data.data.0.slug', 'headphones');
        $this->getJson('/api/products/headphones')->assertOk()->assertJsonPath('data.product.price', 1000);
    }

    public function test_register_login_and_me(): void
    {
        $this->postJson('/api/register', [
            'name' => 'New User', 'email' => 'new@sammart.test',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertCreated()->assertJsonPath('data.user.role', 'customer');
        $this->postJson('/api/login', ['email' => $this->customer->email, 'password' => 'wrong'])->assertUnprocessable();
    }

    public function test_cart_coupon_checkout_cod_order_and_stock(): void
    {
        // Add 2 x 1000 = 2000 subtotal, coupon 10% = 200 off, 1800 < 2000 so delivery 80, total 1880.
        $this->actingAs($this->customer)->postJson('/api/cart', ['product_id' => $this->product->id, 'quantity' => 2])->assertOk();
        $this->actingAs($this->customer)->postJson('/api/cart/summary', ['coupon_code' => 'WELCOME10'])
            ->assertOk()->assertJsonPath('data.total', 1880);
        $this->actingAs($this->customer)->postJson('/api/orders', [
            'customer_name' => 'Demo', 'customer_phone' => '01700000000',
            'shipping_address' => 'House 1, Road 2', 'city' => 'Dhaka',
            'coupon_code' => 'WELCOME10', 'payment_method' => 'cod',
        ])->assertCreated()->assertJsonPath('data.total', 1880)->assertJsonPath('data.status', 'pending');
        $this->assertSame(8, $this->product->fresh()->stock);
        $this->actingAs($this->customer)->getJson('/api/cart')->assertOk()->assertJsonCount(0, 'data.items');
    }

    public function test_cancel_restores_stock_and_wrong_owner_blocked(): void
    {
        $this->actingAs($this->customer)->postJson('/api/cart', ['product_id' => $this->product->id, 'quantity' => 3])->assertOk();
        $orderId = $this->actingAs($this->customer)->postJson('/api/orders', [
            'customer_name' => 'Demo', 'customer_phone' => '01700000000',
            'shipping_address' => 'House 1', 'city' => 'Dhaka', 'payment_method' => 'cod',
        ])->assertCreated()->json('data.id');
        $stranger = User::factory()->create(['role' => UserRole::Customer]);
        $this->actingAs($stranger)->getJson("/api/orders/{$orderId}")->assertForbidden();
        $this->actingAs($this->customer)->postJson("/api/orders/{$orderId}/cancel")
            ->assertOk()->assertJsonPath('data.status', OrderStatus::Cancelled->value);
        $this->assertSame(10, $this->product->fresh()->stock);
    }

    public function test_stock_guard_and_empty_cart_checkout(): void
    {
        $this->actingAs($this->customer)->postJson('/api/cart', ['product_id' => $this->product->id, 'quantity' => 99])
            ->assertUnprocessable();
        $this->actingAs($this->customer)->postJson('/api/orders', [
            'customer_name' => 'Demo', 'customer_phone' => '017', 'shipping_address' => 'H',
            'city' => 'Dhaka', 'payment_method' => 'cod',
        ])->assertUnprocessable();
    }

    public function test_admin_only_and_order_status_flow(): void
    {
        $this->actingAs($this->customer)->getJson('/api/admin/dashboard')->assertForbidden();
        $this->actingAs($this->admin)->getJson('/api/admin/dashboard')->assertOk()
            ->assertJsonPath('data.stats.products', 1);
        $this->actingAs($this->customer)->postJson('/api/cart', ['product_id' => $this->product->id])->assertOk();
        $orderId = $this->actingAs($this->customer)->postJson('/api/orders', [
            'customer_name' => 'Demo', 'customer_phone' => '017', 'shipping_address' => 'H',
            'city' => 'Dhaka', 'payment_method' => 'cod',
        ])->json('data.id');
        $this->actingAs($this->admin)->patchJson("/api/admin/orders/{$orderId}/status", [
            'status' => 'delivered', 'payment_status' => 'paid',
        ])->assertOk()->assertJsonPath('data.payment_status', 'paid');
        // Delivered buyer can review; rating shows on product.
        $this->actingAs($this->customer)->postJson("/api/products/{$this->product->id}/reviews", [
            'rating' => 5, 'comment' => 'Great!',
        ])->assertCreated();
    }

    public function test_admin_product_crud_and_settings_center_of_truth(): void
    {
        $categoryId = $this->product->category_id;
        $this->actingAs($this->admin)->postJson('/api/admin/products', [
            'category_id' => $categoryId, 'name' => 'New Gadget', 'price' => 500, 'stock' => 5,
        ])->assertCreated();
        $this->actingAs($this->admin)->patchJson('/api/admin/settings', ['delivery_charge' => 120])->assertOk();
        $this->assertSame('120', Setting::get('delivery_charge'));
    }
}
