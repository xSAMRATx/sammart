<?php
namespace App\Http\Controllers\Api;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
class WishlistController extends ApiController
{
 public function index(Request $request): JsonResponse
 {
   $products = Product::query()->whereHas('wishlists',fn($q)=>$q->where('user_id',$request->user()->id))->with('category')->get();
   return $this->ok(ProductResource::collection($products));
 }
 public function toggle(Request $request, Product $product): JsonResponse
 {
   $w = $request->user()->wishlists()->where('product_id',$product->id)->first();
   if ($w) { $w->delete(); return $this->ok(['wishlisted'=>false],'Removed from wishlist'); }
   $request->user()->wishlists()->create(['product_id'=>$product->id]);
   return $this->ok(['wishlisted'=>true],'Added to wishlist');
 }
}
