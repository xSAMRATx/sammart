<?php
namespace Tests\Feature;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Mail\OrderNotificationMail;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// Phase 2b workflow: place order -> queued email -> invoice PDF -> admin status email -> guards.
class SamMartInvoiceEmailTest extends TestCase
{
 use RefreshDatabase;
 private User $customer; private User $admin; private Product $product;
 protected function setUp(): void
 {
  parent::setUp();
  Setting::set('shop_name','SamMart'); Setting::set('currency_code','BDT'); Setting::set('currency_symbol','Tk');
  Setting::set('delivery_charge','80'); Setting::set('free_delivery_above','2000');
  $this->customer = User::factory()->create(['role'=>UserRole::Customer]);
  $this->admin = User::factory()->create(['role'=>UserRole::Admin]);
  $cat = Category::create(['name'=>'Electronics','slug'=>'electronics']);
  $this->product = Product::create(['category_id'=>$cat->id,'name'=>'Headphones','slug'=>'headphones','price'=>1000,'stock'=>10,'is_active'=>true]);
 }
 private function placeOrder(): Order
 {
  $this->actingAs($this->customer)->postJson('/api/cart',['product_id'=>$this->product->id])->assertOk();
  $id = $this->actingAs($this->customer)->postJson('/api/orders',[
   'customer_name'=>'Demo','customer_phone'=>'017','shipping_address'=>'House 1','city'=>'Dhaka','payment_method'=>'cod',
  ])->assertCreated()->json('data.id');
  return Order::findOrFail($id);
 }
 public function test_order_placed_email_is_queued_and_invoice_pdf_downloads(): void
 {
  Mail::fake();
  $order = $this->placeOrder();
  Mail::assertQueued(OrderNotificationMail::class, fn ($mail) => $mail->event === 'placed' && $mail->hasTo($this->customer->email));
  $response = $this->actingAs($this->customer)->get('/api/orders/'.$order->id.'/invoice');
  $response->assertOk()->assertHeader('Content-Type','application/pdf');
  $this->assertStringStartsWith('%PDF-1.4', $response->getContent());
  $this->assertStringContainsString($order->order_code, $response->getContent());
  $this->actingAs($this->admin)->get('/api/orders/'.$order->id.'/invoice')->assertOk();
 }
 public function test_invoice_guard_and_admin_status_paid_emails(): void
 {
  Mail::fake();
  $order = $this->placeOrder();
  $stranger = User::factory()->create(['role'=>UserRole::Customer]);
  $this->actingAs($stranger)->get('/api/orders/'.$order->id.'/invoice')->assertForbidden();
  $this->actingAs($this->admin)->patchJson('/api/admin/orders/'.$order->id.'/status',['status'=>OrderStatus::Confirmed->value])->assertOk();
  Mail::assertQueued(OrderNotificationMail::class, fn ($mail) => $mail->event === 'status');
  $this->actingAs($this->admin)->patchJson('/api/admin/orders/'.$order->id.'/status',[
   'status'=>OrderStatus::Delivered->value,'payment_status'=>PaymentStatus::Paid->value,
  ])->assertOk();
  Mail::assertQueued(OrderNotificationMail::class, fn ($mail) => $mail->event === 'paid');
  $order->update(['status'=>OrderStatus::Cancelled]);
  $this->actingAs($this->customer)->get('/api/orders/'.$order->id.'/invoice')->assertUnprocessable();
 }
 public function test_cancel_email_is_queued(): void
 {
  Mail::fake();
  $order = $this->placeOrder();
  $this->actingAs($this->customer)->postJson('/api/orders/'.$order->id.'/cancel')->assertOk();
  Mail::assertQueued(OrderNotificationMail::class, fn ($mail) => $mail->event === 'status' && $mail->order->status === OrderStatus::Cancelled);
 }
}
