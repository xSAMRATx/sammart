<?php
namespace Tests\Feature;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Audit workflow: cart item owner flow -> coupon cap -> order lifecycle guards
// -> Stripe re-checkout guard -> auth case/throttle -> filters/settings/seeder.
class SamMartAuditTest extends TestCase
{
    use RefreshDatabase;
    private User $customer; private User $admin; private Product $product;
    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('currency_code','BDT'); Setting::set('delivery_charge','80'); Setting::set('free_delivery_above','2000');
        $this->customer = User::factory()->create(['role'=>UserRole::Customer]);
        $this->admin = User::factory()->create(['role'=>UserRole::Admin]);
        $cat = Category::create(['name'=>'Electronics','slug'=>'electronics']);
        $this->product = Product::create(['category_id'=>$cat->id,'name'=>'Headphones','slug'=>'headphones',
            'price'=>1000,'stock'=>10,'is_active'=>true]);
    }
    private function placeOrder(string $method = 'cod', ?string $coupon = null): Order
    {
        $this->actingAs($this->customer)->postJson('/api/cart',['product_id'=>$this->product->id,'quantity'=>2])->assertOk();
        $id = $this->actingAs($this->customer)->postJson('/api/orders',[
            'customer_name'=>'Demo','customer_phone'=>'017','shipping_address'=>'House 1',
            'city'=>'Dhaka','payment_method'=>$method,'coupon_code'=>$coupon,
        ])->assertCreated()->json('data.id');
        return Order::findOrFail($id);
    }
    public function test_cart_item_update_delete_and_wrong_owner(): void
    {
        $this->actingAs($this->customer)->postJson('/api/cart',['product_id'=>$this->product->id])->assertOk();
        $itemId = $this->actingAs($this->customer)->getJson('/api/cart')->json('data.items.0.id');
        $stranger = User::factory()->create(['role'=>UserRole::Customer]);
        $this->actingAs($stranger)->patchJson("/api/cart/{$itemId}",['quantity'=>3])->assertForbidden();
        $this->actingAs($stranger)->deleteJson("/api/cart/{$itemId}")->assertForbidden();
        $this->actingAs($this->customer)->patchJson("/api/cart/{$itemId}",['quantity'=>3])
            ->assertOk()->assertJsonPath('data.items.0.quantity',3);
        $this->actingAs($this->customer)->deleteJson("/api/cart/{$itemId}")
            ->assertOk()->assertJsonCount(0,'data.items');
    }
    public function test_coupon_percent_capped_and_code_case_unique(): void
    {
        // Percent coupon over 100 would make the order total negative.
        $this->actingAs($this->admin)->postJson('/api/admin/coupons',[
            'code'=>'TOOMUCH','type'=>'percent','value'=>150,
        ])->assertUnprocessable();
        $this->actingAs($this->admin)->postJson('/api/admin/coupons',[
            'code'=>'eid25','type'=>'percent','value'=>25,
        ])->assertCreated()->assertJsonPath('data.code','EID25');
        // Same code in another case is a validation error, not a database 500.
        $this->actingAs($this->admin)->postJson('/api/admin/coupons',[
            'code'=>'Eid25','type'=>'fixed','value'=>100,
        ])->assertUnprocessable();
    }
    public function test_admin_cancel_restores_stock_and_coupon_and_lifecycle_guards(): void
    {
        Coupon::create(['code'=>'SAVE10','type'=>'percent','value'=>10,'min_order'=>0,'is_active'=>true]);
        $order = $this->placeOrder(coupon:'SAVE10');
        $this->assertSame(8,$this->product->fresh()->stock);
        $this->assertSame(1,Coupon::where('code','SAVE10')->value('used_count'));
        $this->actingAs($this->admin)->patchJson("/api/admin/orders/{$order->id}/status",[
            'status'=>OrderStatus::Cancelled->value,
        ])->assertOk()->assertJsonPath('data.status',OrderStatus::Cancelled->value);
        $this->assertSame(10,$this->product->fresh()->stock);
        $this->assertSame(0,Coupon::where('code','SAVE10')->value('used_count'));
        // Cancelled is terminal and cannot be marked paid.
        $this->actingAs($this->admin)->patchJson("/api/admin/orders/{$order->id}/status",[
            'status'=>OrderStatus::Pending->value,
        ])->assertUnprocessable();
        $this->actingAs($this->admin)->patchJson("/api/admin/orders/{$order->id}/status",[
            'status'=>OrderStatus::Cancelled->value,'payment_status'=>PaymentStatus::Paid->value,
        ])->assertUnprocessable();
    }
    public function test_paid_order_cannot_cancel_and_status_cannot_go_backwards(): void
    {
        $order = $this->placeOrder();
        $this->actingAs($this->admin)->patchJson("/api/admin/orders/{$order->id}/status",[
            'status'=>OrderStatus::Confirmed->value,'payment_status'=>PaymentStatus::Paid->value,
        ])->assertOk();
        // Customer cancel of a paid order would keep the money and restore stock.
        $this->actingAs($this->customer)->postJson("/api/orders/{$order->id}/cancel")->assertUnprocessable();
        $this->actingAs($this->admin)->patchJson("/api/admin/orders/{$order->id}/status",[
            'status'=>OrderStatus::Pending->value,
        ])->assertUnprocessable();
        // Paid can only move to refunded, never back to pending.
        $this->actingAs($this->admin)->patchJson("/api/admin/orders/{$order->id}/status",[
            'status'=>OrderStatus::Confirmed->value,'payment_status'=>PaymentStatus::Pending->value,
        ])->assertUnprocessable();
        $this->assertSame(8,$this->product->fresh()->stock);
    }
    public function test_stripe_checkout_blocked_when_paid_or_cancelled_and_session_reused(): void
    {
        config(['services.stripe.secret'=>'sk_test_demo']);
        Http::fake([
            'api.stripe.com/v1/checkout/sessions/cs_open' => Http::response(['id'=>'cs_open','status'=>'open','url'=>'https://checkout.stripe.com/pay/cs_open']),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id'=>'cs_open','url'=>'https://checkout.stripe.com/pay/cs_open']),
        ]);
        $order = $this->placeOrder('stripe');
        $this->actingAs($this->customer)->postJson("/api/orders/{$order->id}/stripe-checkout")
            ->assertOk()->assertJsonPath('data.checkout_url','https://checkout.stripe.com/pay/cs_open');
        // Retry reuses the open session (GET) instead of a second payable session.
        $this->actingAs($this->customer)->postJson("/api/orders/{$order->id}/stripe-checkout")->assertOk();
        Http::assertSentCount(2);
        $order->update(['payment_status'=>PaymentStatus::Paid]);
        $this->actingAs($this->customer)->postJson("/api/orders/{$order->id}/stripe-checkout")->assertUnprocessable();
        $order->update(['payment_status'=>PaymentStatus::Pending,'status'=>OrderStatus::Cancelled]);
        $this->actingAs($this->customer)->postJson("/api/orders/{$order->id}/stripe-checkout")->assertUnprocessable();
    }
    public function test_email_case_login_and_login_throttle(): void
    {
        $this->postJson('/api/register',[
            'name'=>'Case User','email'=>'Case@SamMart.Test',
            'password'=>'password123','password_confirmation'=>'password123',
        ])->assertCreated()->assertJsonPath('data.user.email','case@sammart.test');
        $this->postJson('/api/login',['email'=>'CASE@sammart.test','password'=>'password123'])->assertOk();
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/login',['email'=>'case@sammart.test','password'=>'wrong'])->assertUnprocessable();
        }
        // Sixth attempt inside a minute is throttled (5/minute limit).
        $this->postJson('/api/login',['email'=>'case@sammart.test','password'=>'wrong'])->assertStatus(429);
    }
    public function test_min_rating_filter_and_inactive_product_checkout_guard(): void
    {
        Review::create(['user_id'=>$this->customer->id,'product_id'=>$this->product->id,'rating'=>5]);
        $other = Product::create(['category_id'=>$this->product->category_id,'name'=>'Cable','slug'=>'cable',
            'price'=>100,'stock'=>5,'is_active'=>true]);
        Review::create(['user_id'=>$this->admin->id,'product_id'=>$other->id,'rating'=>2]);
        $this->getJson('/api/products?min_rating=4')->assertOk()
            ->assertJsonCount(1,'data.data')->assertJsonPath('data.data.0.slug','headphones');
        // Product deactivated after adding to cart cannot check out.
        $this->actingAs($this->customer)->postJson('/api/cart',['product_id'=>$this->product->id])->assertOk();
        $this->product->update(['is_active'=>false]);
        $this->actingAs($this->customer)->postJson('/api/orders',[
            'customer_name'=>'Demo','customer_phone'=>'017','shipping_address'=>'H',
            'city'=>'Dhaka','payment_method'=>'cod',
        ])->assertUnprocessable();
    }
    public function test_settings_currency_normalized_and_reseed_keeps_admin_changes(): void
    {
        $this->actingAs($this->admin)->patchJson('/api/admin/settings',['currency_code'=>'usd'])
            ->assertOk()->assertJsonPath('data.currency_code','USD');
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email','admin@sammart.test')->firstOrFail();
        $admin->update(['password'=>Hash::make('changed-secret')]);
        Setting::set('currency_code','EUR');
        $this->seed(DatabaseSeeder::class);
        // Re-seed refreshes demo catalog only; admin password/settings stay.
        $this->assertTrue(Hash::check('changed-secret',$admin->fresh()->password));
        $this->assertSame('EUR',Setting::get('currency_code'));
    }
}
