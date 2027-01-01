<?php
namespace App\Http\Controllers\Api;
use App\Enums\CouponType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Http\Resources\CouponResource;
use App\Http\Resources\OrderResource;
use App\Http\Resources\ProductResource;
use App\Http\Resources\ProductVariantResource;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Services\OrderNotificationService;
use App\Services\OrderService;
use App\Services\StripePaymentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
class AdminController extends ApiController
{
 public function __construct(private OrderNotificationService $notifications, private OrderService $orders, private StripePaymentService $stripe) {}
 public function dashboard(): JsonResponse
 {
   return $this->ok([
     'stats'=>[
       'revenue'=>(float)Order::query()->where('payment_status',PaymentStatus::Paid)->where('status','!=',OrderStatus::Cancelled)->sum('total'),
       'orders'=>Order::count(),'products'=>Product::count(),
       'customers'=>User::query()->where('role',UserRole::Customer)->count(),
       'pending_orders'=>Order::query()->where('status',OrderStatus::Pending)->count(),
       'low_stock'=>Product::query()->where('is_active',true)->where('stock','<=',5)->count(),
     ],
     'recent_orders'=>OrderResource::collection(Order::query()->with(['items','user'])->latest()->take(8)->get()),
     'low_stock_products'=>ProductResource::collection(Product::query()->where('is_active',true)->where('stock','<=',5)->with('category')->orderBy('stock')->take(8)->get()),
   ]);
 }
 public function products(Request $request): JsonResponse
 {
   $q = Product::query()->with(['category','variants'])->latest();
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
 public function storeVariant(Request $request, Product $product): JsonResponse
 {
   $variant = $product->variants()->create($this->variantData($request, $product));
   return $this->ok(new ProductVariantResource($variant),'Variant created',201);
 }
 public function updateVariant(Request $request, Product $product, ProductVariant $variant): JsonResponse
 {
   abort_if($variant->product_id !== $product->id, 404);
   $variant->update($this->variantData($request, $product, $variant));
   return $this->ok(new ProductVariantResource($variant),'Variant updated');
 }
 public function destroyVariant(Product $product, ProductVariant $variant): JsonResponse
 {
   abort_if($variant->product_id !== $product->id, 404);
   $variant->delete();
   return $this->ok(null,'Variant deleted');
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
   $newStatus = OrderStatus::from($data['status']);
   $newPayment = isset($data['payment_status']) ? PaymentStatus::from($data['payment_status']) : $order->payment_status;
   // Cancel goes through OrderService: stock + coupon restore, paid guard, email.
   if ($newStatus === OrderStatus::Cancelled && $order->status !== OrderStatus::Cancelled) {
     if ($newPayment !== $order->payment_status) throw ValidationException::withMessages(['payment_status'=>['Refund the payment before cancelling this order.']]);
     return $this->ok(new OrderResource($this->orders->cancel($order)->load(['items','user','statusHistories'])),'Order updated');
   }
   if ($newPayment === PaymentStatus::Refunded && $order->payment_status === PaymentStatus::Paid
       && $order->status !== OrderStatus::Cancelled) {
     $this->stripe->refund($order);
   }
   $order = DB::transaction(function() use ($order,$newStatus,$newPayment) {
     $order = Order::query()->lockForUpdate()->findOrFail($order->id);
     $flow = [OrderStatus::Pending,OrderStatus::Confirmed,OrderStatus::Processing,OrderStatus::Shipped,OrderStatus::Delivered];
     if ($order->status === OrderStatus::Cancelled && $newStatus !== OrderStatus::Cancelled) {
       throw ValidationException::withMessages(['status'=>['A cancelled order cannot be reopened.']]);
     }
     if ($newStatus !== OrderStatus::Cancelled
         && array_search($newStatus,$flow,true) < array_search($order->status,$flow,true)) {
       throw ValidationException::withMessages(['status'=>['Order status cannot move backwards.']]);
     }
     if ($newPayment !== $order->payment_status) {
       $allowed = match($order->payment_status) {
         PaymentStatus::Pending => [PaymentStatus::Paid,PaymentStatus::Failed],
         PaymentStatus::Failed => [PaymentStatus::Paid],
         PaymentStatus::Paid => [PaymentStatus::Refunded],
         PaymentStatus::Refunded => [],
       };
       if ($order->status === OrderStatus::Cancelled || !in_array($newPayment,$allowed,true)) {
         throw ValidationException::withMessages(['payment_status'=>['This payment status change is not allowed.']]);
       }
     }
     $oldStatus = $order->status; $oldPayment = $order->payment_status;
     $order->update(['status'=>$newStatus,'payment_status'=>$newPayment]);
     if ($newPayment === PaymentStatus::Paid) {
       $order->payments()->where('status',PaymentStatus::Pending)->update(['status'=>PaymentStatus::Paid,'paid_at'=>now()]);
     }
     if ($newPayment === PaymentStatus::Refunded) {
       $order->payments()->where('status',PaymentStatus::Paid)->update(['status'=>PaymentStatus::Refunded]);
     }
     $order->load(['items','user','statusHistories']);
     if ($newPayment === PaymentStatus::Refunded && $oldPayment !== PaymentStatus::Refunded) $this->notifications->send($order,'refunded');
     elseif ($newPayment === PaymentStatus::Paid && $oldPayment !== PaymentStatus::Paid) $this->notifications->send($order,'paid');
     elseif ($newStatus !== $oldStatus) $this->notifications->send($order,'status');
     return $order;
   });
   return $this->ok(new OrderResource($order),'Order updated');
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
   $customers = User::query()->where('role',UserRole::Customer)->withCount('orders')->latest()->paginate(15)
     ->through(fn(User $u)=>['id'=>$u->id,'name'=>$u->name,'email'=>$u->email,'orders_count'=>$u->orders_count,'created_at'=>$u->created_at?->toISOString()]);
   return $this->ok($customers);
 }
 public function settings(): JsonResponse
 {
   return $this->ok(Setting::query()->pluck('value','key'));
 }
 public function updateSettings(Request $request): JsonResponse
 {
   $data = $request->validate(['shop_name'=>['nullable','string','max:100'],'currency_code'=>['nullable','string','size:3','alpha'],'currency_symbol'=>['nullable','string','max:10'],'delivery_charge'=>['nullable','numeric','min:0'],'free_delivery_above'=>['nullable','numeric','min:0']]);
   foreach ($data as $k=>$v) if ($v !== null) Setting::set($k,$k === 'currency_code' ? strtoupper((string)$v) : (string)$v);
   return $this->ok(Setting::query()->pluck('value','key'),'Settings updated');
 }

 public function analytics(): JsonResponse
 {
   $days = collect(range(6,0))->map(fn($i)=>now()->subDays($i)->toDateString());
   $sales = Order::query()->where('payment_status',PaymentStatus::Paid)->where('status','!=',OrderStatus::Cancelled)
     ->where('created_at','>=',now()->subDays(6)->startOfDay())
     ->selectRaw('DATE(created_at) as day, SUM(total) as total, COUNT(*) as orders')
     ->groupBy('day')->get()->keyBy('day');
   $top = \App\Models\OrderItem::query()
     ->join('orders','orders.id','=','order_items.order_id')
     ->where('orders.status','!=',OrderStatus::Cancelled)
     ->selectRaw('order_items.product_name, SUM(order_items.quantity) as sold, SUM(order_items.line_total) as revenue')
     ->groupBy('order_items.product_name')->orderByDesc('sold')->take(5)->get();
   return $this->ok([
     'daily_sales'=>$days->map(fn($d)=>['day'=>$d,'total'=>(float)($sales[$d]->total ?? 0),'orders'=>(int)($sales[$d]->orders ?? 0)])->values(),
     'top_products'=>$top,
     'orders_by_status'=>Order::query()->selectRaw('status, COUNT(*) as count')->groupBy('status')->get()
       ->map(fn($r)=>['status'=>$r->status->value,'count'=>(int)$r->count]),
     'revenue_by_method'=>Order::query()->where('payment_status',PaymentStatus::Paid)->where('status','!=',OrderStatus::Cancelled)
       ->selectRaw('payment_method, SUM(total) as total')->groupBy('payment_method')->get()
       ->map(fn($r)=>['method'=>$r->payment_method->value,'total'=>(float)$r->total]),
   ]);
 }
 public function storeCoupon(Request $request): JsonResponse
 {
   return $this->ok(new CouponResource(Coupon::create($this->couponData($request))),'Coupon created',201);
 }
 public function updateCoupon(Request $request, Coupon $coupon): JsonResponse
 {
   $coupon->update($this->couponData($request,$coupon));
   return $this->ok(new CouponResource($coupon->refresh()),'Coupon updated');
 }
 public function destroyCoupon(Coupon $coupon): JsonResponse { $coupon->delete(); return $this->ok(null,'Coupon deleted'); }
 private function couponData(Request $request, ?Coupon $coupon = null): array
 {
   $request->merge(['code'=>strtoupper((string)$request->input('code'))]);
   return $request->validate(['code'=>['required','string','max:50',Rule::unique('coupons','code')->ignore($coupon?->id)],
     'type'=>['required',Rule::enum(CouponType::class)],
     'value'=>['required','numeric','min:0',Rule::when($request->input('type') === CouponType::Percent->value,['max:100'])],
     'min_order'=>['nullable','numeric','min:0'],'usage_limit'=>['nullable','integer','min:1'],
     'expires_at'=>['nullable','date'],'is_active'=>['nullable','boolean']]);
 }
 public function updateCategory(Request $request, Category $category): JsonResponse
 {
   $data = $request->validate(['name'=>['required','string','max:100'],'image_url'=>['nullable','url','max:500'],'is_active'=>['nullable','boolean']]);
   $category->update($data);
   return $this->ok($category,'Category updated');
 }
 public function destroyCategory(Category $category): JsonResponse
 {
   abort_if($category->products()->exists(),422,'Category has products. Move them first.');
   $category->delete();
   return $this->ok(null,'Category deleted');
 }
 private function variantData(Request $request, Product $product, ?ProductVariant $variant = null): array
 {
   return $request->validate([
     'name'=>['required','string','max:100',
       Rule::unique('product_variants','name')->where('product_id',$product->id)->ignore($variant?->id)],
     'price'=>['required','numeric','min:0'],'stock'=>['required','integer','min:0'],
   ]);
 }
 private function productData(Request $request): array
 {
   return $request->validate([
     'category_id'=>['required','exists:categories,id'],'name'=>['required','string','max:150'],
     'description'=>['nullable','string','max:3000'],'price'=>['required','numeric','min:0'],
     'compare_price'=>['nullable','numeric','gt:price'],'stock'=>['required','integer','min:0'],
     'image_url'=>['nullable','url','max:500'],'is_featured'=>['nullable','boolean'],'is_active'=>['nullable','boolean'],
   ]);
 }
}
