<?php
namespace Tests\Feature;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Advanced: Stripe checkout + verified webhook, filters, analytics, address, admin coupon/category.
class SamMartAdvancedTest extends TestCase
{
    use RefreshDatabase;
    private User $customer; private User $admin; private Product $product;
    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('currency_code', 'BDT'); Setting::set('delivery_charge', '80'); Setting::set('free_delivery_above', '2000');
        $this->customer = User::factory()->create(['role' => UserRole::Customer]);
        $this->admin = User::factory()->create(['role' => UserRole::Admin]);
        $cat = Category::create(['name' => 'Electronics', 'slug' => 'electronics']);
        $this->product = Product::create(['category_id' => $cat->id, 'name' => 'Headphones', 'slug' => 'headphones',
            'price' => 1000, 'stock' => 10, 'is_active' => true]);
    }
    private function placeStripeOrder(): int
    {
        $this->actingAs($this->customer)->postJson('/api/cart', ['product_id' => $this->product->id])->assertOk();
        return $this->actingAs($this->customer)->postJson('/api/orders', [
            'customer_name' => 'Demo', 'customer_phone' => '017', 'shipping_address' => 'H',
            'city' => 'Dhaka', 'payment_method' => 'stripe',
        ])->assertCreated()->json('data.id');
    }
    public function test_stripe_checkout_and_webhook_only_marks_paid(): void
    {
        config(['services.stripe.secret' => 'sk_test_demo', 'services.stripe.webhook_secret' => 'whsec_demo']);
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/pay/cs_test_1'], 200)]);
        $orderId = $this->placeStripeOrder();
        $this->actingAs($this->customer)->postJson("/api/orders/{$orderId}/stripe-checkout")
            ->assertOk()->assertJsonPath('data.checkout_url', 'https://checkout.stripe.com/pay/cs_test_1');
        // Success redirect alone never marks paid.
        $this->assertSame('pending', Order::find($orderId)->payment_status->value);
        $payload = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => [
            'id' => 'cs_test_1', 'payment_status' => 'paid', 'amount_total' => 108000,
            'currency' => 'bdt', 'payment_intent' => 'pi_1', 'metadata' => ['order_id' => $orderId],
        ]]]);
        $t = time();
        $sig = 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$payload, 'whsec_demo');
        $this->call('POST', '/api/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], $payload)
            ->assertOk();
        $this->assertSame('paid', Order::find($orderId)->payment_status->value);
        // Duplicate webhook is idempotent, bad signature rejected.
        $this->call('POST', '/api/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk();
        $this->call('POST', '/api/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't='.$t.',v1=bad', 'CONTENT_TYPE' => 'application/json'], $payload)
            ->assertStatus(400);
    }
    public function test_advanced_filters(): void
    {
        Product::create(['category_id' => $this->product->category_id, 'name' => 'Cheap Cable', 'slug' => 'cable',
            'price' => 100, 'stock' => 0, 'is_active' => true]);
        $this->getJson('/api/products?in_stock=1')->assertOk()->assertJsonCount(1, 'data.data');
        $this->getJson('/api/products?min_price=500&max_price=1500')->assertOk()->assertJsonCount(1, 'data.data');
        $this->getJson('/api/products?sort=price_low')->assertOk()->assertJsonPath('data.data.0.name', 'Cheap Cable');
    }
    public function test_address_book_and_admin_analytics_coupon_category(): void
    {
        $this->actingAs($this->customer)->postJson('/api/addresses', [
            'name' => 'Demo', 'phone' => '017', 'address' => 'House 1', 'city' => 'Dhaka', 'is_default' => true,
        ])->assertCreated();
        $this->actingAs($this->customer)->getJson('/api/addresses')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->admin)->getJson('/api/admin/analytics')->assertOk()
            ->assertJsonCount(7, 'data.daily_sales');
        $this->actingAs($this->admin)->postJson('/api/admin/coupons', [
            'code' => 'eid25', 'type' => 'percent', 'value' => 25, 'min_order' => 2000,
        ])->assertCreated()->assertJsonPath('data.code', 'EID25');
        $catId = $this->actingAs($this->admin)->postJson('/api/admin/categories', ['name' => 'Toys'])
            ->assertCreated()->json('data.id');
        $this->actingAs($this->admin)->deleteJson("/api/admin/categories/{$catId}")->assertOk();
        // Category with products cannot be deleted.
        $this->actingAs($this->admin)->deleteJson('/api/admin/categories/'.$this->product->category_id)->assertUnprocessable();
    }
}
