<?php
namespace App\Http\Controllers\Api;
use App\Enums\OrderStatus;
use App\Http\Resources\ReviewResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
class ReviewController extends ApiController
{
 public function store(Request $request, Product $product): JsonResponse
 {
   $data = $request->validate(['rating'=>['required','integer','min:1','max:5'],'comment'=>['nullable','string','max:1000']]);
   $purchased = $request->user()->orders()->where('status',OrderStatus::Delivered)
     ->whereHas('items',fn($q)=>$q->where('product_id',$product->id))->exists();
   if (!$purchased) throw ValidationException::withMessages(['rating'=>['Only delivered buyers can review this product.']]);
   $review = $product->reviews()->updateOrCreate(['user_id'=>$request->user()->id],$data);
   return $this->ok(new ReviewResource($review->load('user')),'Review saved',201);
 }
}
