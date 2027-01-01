<?php
namespace App\Services;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
class OrderService
{
 public function __construct(private CartService $carts, private OrderNotificationService $notifications) {}
 public function place(User $user, array $data): Order
 {
   return DB::transaction(function() use ($user,$data) {
     $cart = $this->carts->cartFor($user);
     Cart::query()->lockForUpdate()->findOrFail($cart->id);
     $cart->load(['items.product.category','items.variant']);
     if ($cart->items->isEmpty()) throw ValidationException::withMessages(['cart'=>['Your cart is empty.']]);
     $summary = $this->carts->summary($cart, $data['coupon_code'] ?? null, lockCoupon: true);
     foreach ($cart->items as $item) {
       if (!$item->product->is_active) {
         throw ValidationException::withMessages(['cart'=>["{$item->product->name} is no longer available."]]);
       }
       $stockRow = $item->variant
         ? ProductVariant::query()->lockForUpdate()->findOrFail($item->variant->id)
         : Product::query()->lockForUpdate()->findOrFail($item->product_id);
       if ($stockRow->stock < $item->quantity) {
         throw ValidationException::withMessages(['cart'=>["Not enough stock for {$item->product->name}."]]);
       }
       $stockRow->decrement('stock',$item->quantity);
     }
     $order = Order::create([
       'order_code'=>'SM-'.strtoupper(Str::random(8)),'user_id'=>$user->id,
       'status'=>OrderStatus::Pending,'payment_method'=>PaymentMethod::from($data['payment_method']),
       'payment_status'=>PaymentStatus::Pending,'subtotal'=>$summary['subtotal'],'discount'=>$summary['discount'],
       'delivery_charge'=>$summary['delivery_charge'],'total'=>$summary['total'],
       'coupon_code'=>$summary['coupon']?->code,'customer_name'=>$data['customer_name'],
       'customer_phone'=>$data['customer_phone'],'shipping_address'=>$data['shipping_address'],
       'city'=>$data['city'],'note'=>$data['note'] ?? null,
     ]);
     foreach ($cart->items as $item) {
       $order->items()->create(['product_id'=>$item->product_id,'product_variant_id'=>$item->product_variant_id,'product_name'=>$item->product->name,
         'variant_name'=>$item->variant?->name,'price'=>$item->unitPrice(),'quantity'=>$item->quantity,
         'line_total'=>round($item->unitPrice()*$item->quantity,2)]);
     }
     Payment::create(['order_id'=>$order->id,'method'=>$order->payment_method,'status'=>PaymentStatus::Pending,
       'amount'=>$order->total,'currency'=>strtoupper(Setting::get('currency_code'))]);
     $summary['coupon']?->increment('used_count');
     $cart->items()->delete();
     $order->load(['items','user','statusHistories']);
     $this->notifications->send($order,'placed');
     return $order;
   });
 }
 public function cancel(Order $order): Order
 {
   return DB::transaction(function() use ($order) {
     $order = Order::query()->lockForUpdate()->with('items')->findOrFail($order->id);
     if (!$order->status->isCancellable()) throw ValidationException::withMessages(['status'=>['This order can no longer be cancelled.']]);
     if ($order->payment_status === PaymentStatus::Paid) throw ValidationException::withMessages(['status'=>['Paid order cannot be cancelled before refund.']]);
     foreach ($order->items as $item) {
       if ($item->product_variant_id) ProductVariant::query()->whereKey($item->product_variant_id)->increment('stock',$item->quantity);
       elseif ($item->product_id) Product::query()->whereKey($item->product_id)->increment('stock',$item->quantity);
     }
     if ($order->coupon_code) Coupon::query()->where('code',$order->coupon_code)->where('used_count','>',0)->decrement('used_count');
     $order->update(['status'=>OrderStatus::Cancelled]);
     $order->load(['user','statusHistories']);
     $this->notifications->send($order,'status');
     return $order;
   });
 }
}
