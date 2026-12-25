<?php
namespace App\Http\Controllers\Api;
use App\Http\Resources\CartItemResource;
use App\Models\CartItem;
use App\Models\Product;
use App\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
class CartController extends ApiController
{
 public function __construct(private CartService $carts) {}
 public function index(Request $request): JsonResponse { return $this->payload($request); }
 public function store(Request $request): JsonResponse
 {
   $data = $request->validate(['product_id'=>['required','exists:products,id'],'product_variant_id'=>['nullable','exists:product_variants,id'],'quantity'=>['nullable','integer','min:1','max:99']]);
   $product = Product::query()->where('is_active',true)->findOrFail($data['product_id']);
   $variant = !empty($data['product_variant_id']) ? $product->variants()->findOrFail($data['product_variant_id']) : null;
   $qty = $data['quantity'] ?? 1;
   if (($variant?->stock ?? $product->stock) < $qty) throw ValidationException::withMessages(['quantity'=>['Not enough stock.']]);
   $cart = $this->carts->cartFor($request->user());
   $item = $cart->items()->firstOrNew(['product_id'=>$product->id,'product_variant_id'=>$variant?->id]);
   $item->quantity = ($item->exists ? $item->quantity : 0) + $qty;
   if (($variant?->stock ?? $product->stock) < $item->quantity) throw ValidationException::withMessages(['quantity'=>['Not enough stock.']]);
   $item->save();
   return $this->payload($request,'Added to cart');
 }
 public function update(Request $request, CartItem $cartItem): JsonResponse
 {
   abort_unless($cartItem->cart->user_id === $request->user()->id,403);
   $data = $request->validate(['quantity'=>['required','integer','min:1','max:99']]);
   $cartItem->load(['product','variant']);
   if (($cartItem->variant?->stock ?? $cartItem->product->stock) < $data['quantity']) throw ValidationException::withMessages(['quantity'=>['Not enough stock.']]);
   $cartItem->update($data);
   return $this->payload($request,'Cart updated');
 }
 public function destroy(Request $request, CartItem $cartItem): JsonResponse
 {
   abort_unless($cartItem->cart->user_id === $request->user()->id,403);
   $cartItem->delete();
   return $this->payload($request,'Removed from cart');
 }
 public function summary(Request $request): JsonResponse
 {
   $data = $request->validate(['coupon_code'=>['nullable','string','max:50']]);
   $cart = $this->carts->cartFor($request->user());
   $s = $this->carts->summary($cart,$data['coupon_code'] ?? null);
   unset($s['coupon']);
   return $this->ok($s);
 }
 private function payload(Request $request, string $message='Success'): JsonResponse
 {
   $cart = $this->carts->cartFor($request->user());
   $s = $this->carts->summary($cart); unset($s['coupon']);
   return $this->ok(['items'=>CartItemResource::collection($cart->items),'summary'=>$s],$message);
 }
}
