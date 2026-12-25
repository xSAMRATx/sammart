<?php
namespace App\Http\Controllers\Api;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class CatalogController extends ApiController
{
 public function home(): JsonResponse
 {
   return $this->ok([
     'settings'=>['shop_name'=>Setting::get('shop_name'),'currency_code'=>Setting::get('currency_code'),'currency_symbol'=>Setting::get('currency_symbol'),'delivery_charge'=>(float)Setting::get('delivery_charge'),'free_delivery_above'=>(float)Setting::get('free_delivery_above')],
     'categories'=>CategoryResource::collection(Category::query()->where('is_active',true)->withCount('products')->get()),
     'featured'=>ProductResource::collection(Product::query()->where('is_active',true)->where('is_featured',true)->with('category')->withAvg('reviews','rating')->withCount('reviews')->latest()->take(8)->get()),
     'latest'=>ProductResource::collection(Product::query()->where('is_active',true)->with('category')->withAvg('reviews','rating')->withCount('reviews')->latest()->take(8)->get()),
   ]);
 }
 public function categories(): JsonResponse
 {
   return $this->ok(CategoryResource::collection(Category::query()->where('is_active',true)->withCount('products')->orderBy('name')->get()));
 }
 public function products(Request $request): JsonResponse
 {
   $data = $request->validate(['search'=>['nullable','string','max:100'],'category'=>['nullable','string'],'min_price'=>['nullable','numeric','min:0'],'max_price'=>['nullable','numeric','min:0'],'sort'=>['nullable',Rule::in(['latest','price_low','price_high','rating','name'])],'min_rating'=>['nullable','numeric','min:0','max:5'],'in_stock'=>['nullable','boolean'],'featured'=>['nullable','boolean'],'per_page'=>['nullable','integer','min:1','max:50']]);
   $query = Product::query()->where('is_active',true)->with('category')->withAvg('reviews','rating')->withCount('reviews');
   if (!empty($data['search'])) $query->where(fn($q)=>$q->where('name','like','%'.$data['search'].'%')->orWhere('description','like','%'.$data['search'].'%'));
   if (!empty($data['category'])) $query->whereHas('category',fn($q)=>$q->where('slug',$data['category']));
   if (isset($data['min_price'])) $query->where('price','>=',$data['min_price']);
   if (isset($data['max_price'])) $query->where('price','<=',$data['max_price']);
   if (!empty($data['in_stock'])) $query->where('stock','>',0);
   if (!empty($data['featured'])) $query->where('is_featured',true);
   if (isset($data['min_rating'])) $query->whereRaw('(select avg(rating) from reviews where reviews.product_id = products.id) >= CAST(? AS DECIMAL(10,2))',[(float)$data['min_rating']]);
   match($data['sort'] ?? 'latest') {
     'price_low'=>$query->orderBy('price'),'price_high'=>$query->orderByDesc('price'),
     'rating'=>$query->orderByDesc('reviews_avg_rating'),'name'=>$query->orderBy('name'),default=>$query->latest(),
   };
   return $this->ok(ProductResource::collection($query->paginate($data['per_page'] ?? 12))->response()->getData(true));
 }
 public function product(Product $product): JsonResponse
 {
   abort_unless($product->is_active,404);
   $product->load(['category','variants','reviews.user'])->loadAvg('reviews','rating')->loadCount('reviews');
   $related = Product::query()->where('is_active',true)->where('category_id',$product->category_id)->whereKeyNot($product->id)->with('category')->take(4)->get();
   return $this->ok(['product'=>new ProductResource($product),'related'=>ProductResource::collection($related)]);
 }
}
