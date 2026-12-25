<?php
namespace Tests\Feature;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// Workflow: admin manages variants (shop can sell them) -> paid order refund
// (COD recorded, Stripe refunded at gateway first, failure keeps Paid).
class SamMartVariantRefundTest extends TestCase
{
    use RefreshDatabase;
    private User $admin; private User $customer; private Product $product;
    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('currency_code','BDT'); Setting::set('delivery_charge','80'); Setting::set('free_delivery_above','2000');
        $this->admin = User::factory()->create(['role'=>UserRole::Admin]);
        $this->customer = User::factory()->create(['role'=>UserRole::Customer]);
        $cat = Category::create(['name'=>'Fashion','slug'=>'fashion']);
        $this->product = Product::create(['category_id'=>$cat->id,'name'=>'T-Shirt','slug'=>'t-shirt','price'=>500,'stock'=>10,'is_active'=>true]);
    }
    private function paidOrder(?string $gatewayPaymentId = null): Order
    {
        $order = Order::create(['order_code'=>'SM-TEST-'.uniqid(),'user_id'=>$this->customer->id,'status'=>'confirmed',
            'payment_method'=>$gatewayPaymentId ? 'stripe' : 'cod','payment_status'=>PaymentStatus::Paid,
            'subtotal'=>1000,'total'=>1080,'customer_name'=>'Demo','customer_phone'=>'017','shipping_address'=>'House 1','city'=>'Dhaka']);
        Payment::create(['order_id'=>$order->id,'method'=>$gatewayPaymentId ? 'stripe' : 'cod','status'=>PaymentStatus::Paid,
            'amount'=>1080,'currency'=>'BDT','gateway_payment_id'=>$gatewayPaymentId,'paid_at'=>now()]);
        return $order;
    }
    public function test_admin_variant_crud_duplicate_and_customer_blocked(): void
    {
        $created = $this->actingAs($this->admin)->postJson("/api/admin/products/{$this->product->id}/variants",
            ['name'=>'Large','price'=>550,'stock'=>5])->assertCreated()->json('data');
        // Same name on the same product is a validation error, not a duplicate row.
        $this->actingAs($this->admin)->postJson("/api/admin/products/{$this->product->id}/variants",
            ['name'=>'Large','price'=>550,'stock'=>5])->assertUnprocessable();
        $this->actingAs($this->customer)->postJson("/api/admin/products/{$this->product->id}/variants",
            ['name'=>'Small','price'=>450,'stock'=>5])->assertForbidden();
        $this->actingAs($this->admin)->patchJson("/api/admin/products/{$this->product->id}/variants/{$created['id']}",
            ['name'=>'XL','price'=>600,'stock'=>3])->assertOk()->assertJsonPath('data.name','XL');
        // Variant of another product under this product id is 404.
        $other = Product::create(['category_id'=>$this->product->category_id,'name'=>'Cap','slug'=>'cap','price'=>200,'stock'=>5,'is_active'=>true]);
        $this->actingAs($this->admin)->deleteJson("/api/admin/products/{$other->id}/variants/{$created['id']}")->assertNotFound();
        // Admin product list carries variants for the manager UI.
        $this->actingAs($this->admin)->getJson('/api/admin/products?search=T-Shirt')->assertOk()
            ->assertJsonPath('data.data.0.variants.0.name','XL');
        $this->actingAs($this->admin)->deleteJson("/api/admin/products/{$this->product->id}/variants/{$created['id']}")->assertOk();
        $this->assertDatabaseCount('product_variants',0);
    }
    public function test_cod_refund_records_and_emails(): void
    {
        Mail::fake();
        $order = $this->paidOrder();
        $this->actingAs($this->admin)->patchJson("/api/admin/orders/{$order->id}/status",
            ['status'=>'confirmed','payment_status'=>PaymentStatus::Refunded->value])
            ->assertOk()->assertJsonPath('data.payment_status',PaymentStatus::Refunded->value);
        $this->assertSame(PaymentStatus::Refunded,$order->payments()->first()->status);
        Mail::assertQueuedCount(1);
    }
    public function test_stripe_refund_calls_gateway_and_failure_keeps_paid(): void
    {
        config(['services.stripe.secret'=>'sk_test_demo']);
        $order = $this->paidOrder('pi_123');
        Http::fake(['api.stripe.com/v1/refunds' => Http::response(['id'=>'re_1','status'=>'succeeded'])]);
        $this->actingAs($this->admin)->patchJson("/api/admin/orders/{$order->id}/status",
            ['status'=>'confirmed','payment_status'=>PaymentStatus::Refunded->value])->assertOk();
        Http::assertSent(fn ($r) => str_contains($r->url(),'/v1/refunds') && $r['payment_intent'] === 'pi_123');
        $this->assertSame(PaymentStatus::Refunded,$order->fresh()->payment_status);

    }
    public function test_stripe_refund_failure_keeps_paid(): void
    {
        // Gateway failure must not fake a local refund.
        config(['services.stripe.secret'=>'sk_test_demo']);
        $order = $this->paidOrder('pi_456');
        Http::fake(['api.stripe.com/v1/refunds' => Http::response(['error'=>['message'=>'no']],402)]);
        $this->actingAs($this->admin)->patchJson("/api/admin/orders/{$order->id}/status",
            ['status'=>'confirmed','payment_status'=>PaymentStatus::Refunded->value])->assertUnprocessable();
        $this->assertSame(PaymentStatus::Paid,$order->fresh()->payment_status);
    }
}
