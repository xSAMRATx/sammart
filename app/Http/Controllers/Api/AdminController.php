<?php
namespace App\Http\Controllers\Api;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Http\Resources\CouponResource;
use App\Http\Resources\OrderResource;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
class AdminController extends ApiController
{
 public function dashboard(): JsonResponse
 {
   return $this->ok([
     'stats'=>[
       'revenue'=>(float)Order::query()->where('payment_status',PaymentStatus::Paid)->sum('total'),
       'orders'=>Order::count(),'products'=>Product::count(),
       'customers'=>User::query()->where('role',UserRole::Customer)->count(),
       'pending_orders'=>Order::query()->where('status',OrderStatus::Pending)->count(),
       'low_stock'=>Product::query()->where('stock','<=',5)->count(),
     ],
     'recent_orders'=>OrderResource::collection(Order::query()->with(['items','user'])->latest()->take(8)->get()),
     'low_stock_products'=>ProductResource::collection(Product::query()->where('stock','<=',5)->with('category')->orderBy('stock')->take(8)->get()),
   ]);
 }
 public function products(Request $request): JsonResponse
 {
   $q = Product::query()->with('category')->latest();
   if ($request->filled('search')) $q->where('name','like','%'.$request->string('search').'%');
   return $this->ok(ProductResource::collection($q->paginate(15))->response()->getData(true));
 }
 public function storeProduct(Request $request): JsonResponse
 {
   $data = $this->productData($request);
   $data['slug'] = Str::slug($data['name']).'-'.Str::lower(Str::random(5));
   return $this->ok(new ProductResource(Product::create($data)->load('category')),'Product created',201);
 }
 public function updateProduct(Request $request, Product $product): JsonResponse
 {
   $product->update($this->productData($request));
   return $this->ok(new ProductResource($product->load('category')),'Product updated');
 }
 public function destroyProduct(Product $product): JsonResponse
 {
   $product->delete();
   return $this->ok(null,'Product deleted');
 }
 public function orders(Request $request): JsonResponse
 {
   $data = $request->validate(['status'=>['nullable',Rule::enum(OrderStatus::class)]]);
   $q = Order::query()->with(['items','user'])->latest();
   if (!empty($data['status'])) $q->where('status',$data['status']);
   return $this->ok(OrderResource::collection($q->paginate(15))->response()->getData(true));
 }
 public function updateOrderStatus(Request $request, Order $order): JsonResponse
 {
   $data = $request->validate(['status'=>['required',Rule::enum(OrderStatus::class)],'payment_status'=>['nullable',Rule::enum(PaymentStatus::class)]]);
   $order->update($data);
   if ($order->payment_status === PaymentStatus::Paid) {
     $order->payments()->where('status',PaymentStatus::Pending)->update(['status'=>PaymentStatus::Paid,'paid_at'=>now()]);
   }
   return $this->ok(new OrderResource($order->load(['items','user'])),'Order updated');
 }
 public function categories(): JsonResponse { return $this->ok(Category::query()->withCount('products')->orderBy('name')->get()); }
 public function storeCategory(Request $request): JsonResponse
 {
   $data = $request->validate(['name'=>['required','string','max:100'],'image_url'=>['nullable','url','max:500']]);
   $data['slug'] = Str::slug($data['name']).'-'.Str::lower(Str::random(5));
   return $this->ok(Category::create($data),'Category created',201);
 }
 public function coupons(): JsonResponse { return $this->ok(CouponResource::collection(Coupon::query()->latest()->get())); }
 public function customers(): JsonResponse
 {
   return $this->ok(User::query()->where('role',UserRole::Customer)->withCount('orders')->latest()->paginate(15));
 }
 public function settings(): JsonResponse
 {
   return $this->ok(Setting::query()->pluck('value','key'));
 }
 public function updateSettings(Request $request): JsonResponse
 {
   $data = $request->validate(['shop_name'=>['nullable','string','max:100'],'currency_code'=>['nullable','string','size:3'],'currency_symbol'=>['nullable','string','max:10'],'delivery_charge'=>['nullable','numeric','min:0'],'free_delivery_above'=>['nullable','numeric','min:0']]);
   foreach ($data as $k=>$v) if ($v !== null) Setting::set($k,(string)$v);
   return $this->ok(Setting::query()->pluck('value','key'),'Settings updated');
 }
 private function productData(Request $request): array
 {
   return $request->validate([
     'category_id'=>['required','exists:categories,id'],'name'=>['required','string','max:150'],
     'description'=>['nullable','string','max:3000'],'price'=>['required','numeric','min:0'],
     'compare_price'=>['nullable','numeric','min:0'],'stock'=>['required','integer','min:0'],
     'image_url'=>['nullable','url','max:500'],'is_featured'=>['nullable','boolean'],'is_active'=>['nullable','boolean'],
   ]);
 }
}
