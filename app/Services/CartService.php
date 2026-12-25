<?php
namespace App\Services;
use App\Enums\CouponType;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Validation\ValidationException;
class CartService
{
 public function cartFor(User $user): Cart
 {
   return Cart::query()->createOrFirst(['user_id'=>$user->id])->load(['items.product.category','items.variant']);
 }
 public function summary(Cart $cart, ?string $couponCode = null, bool $lockCoupon = false): array
 {
   $subtotal = round($cart->items->sum(fn($i)=>$i->unitPrice()*$i->quantity),2);
   $discount = 0.0; $coupon = null;
   if ($couponCode) {
     $couponQuery = Coupon::query()->where('code',strtoupper($couponCode))->where('is_active',true);
     $coupon = ($lockCoupon ? $couponQuery->lockForUpdate() : $couponQuery)->first();
     if (!$coupon || ($coupon->expires_at && $coupon->expires_at->isPast()) || ($coupon->usage_limit && $coupon->used_count >= $coupon->usage_limit)) {
       throw ValidationException::withMessages(['coupon_code'=>['Coupon is not valid.']]);
     }
     if ($subtotal < (float)$coupon->min_order) {
       throw ValidationException::withMessages(['coupon_code'=>['Order total is below coupon minimum.']]);
     }
     $discount = $coupon->type === CouponType::Percent ? round($subtotal*(float)$coupon->value/100,2) : (float)$coupon->value;
     $discount = min($discount,$subtotal);
   }
   $freeAbove = (float) Setting::get('free_delivery_above');
   $charge = (float) Setting::get('delivery_charge');
   $delivery = $subtotal === 0.0 || ($subtotal-$discount) >= $freeAbove ? 0.0 : $charge;
   return ['subtotal'=>$subtotal,'discount'=>$discount,'delivery_charge'=>$delivery,'total'=>round($subtotal-$discount+$delivery,2),'coupon'=>$coupon];
 }
}
