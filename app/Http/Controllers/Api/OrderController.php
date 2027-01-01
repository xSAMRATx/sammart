<?php
namespace App\Http\Controllers\Api;
use App\Enums\PaymentMethod;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Enums\OrderStatus;
use App\Services\InvoiceService;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class OrderController extends ApiController
{
 public function __construct(private OrderService $orders) {}
 public function index(Request $request): JsonResponse
 {
   return $this->ok(OrderResource::collection($request->user()->orders()->with('items')->latest()->paginate(10))->response()->getData(true));
 }
 public function store(Request $request): JsonResponse
 {
   $data = $request->validate([
     'customer_name'=>['required','string','max:100'],'customer_phone'=>['required','string','max:30'],
     'shipping_address'=>['required','string','max:500'],'city'=>['required','string','max:100'],
     'note'=>['nullable','string','max:500'],'coupon_code'=>['nullable','string','max:50'],
     'payment_method'=>['required',Rule::enum(PaymentMethod::class)],
   ]);
   $order = $this->orders->place($request->user(),$data);
   return $this->ok(new OrderResource($order),'Order placed',201);
 }
 public function show(Request $request, Order $order): JsonResponse
 {
   abort_unless($order->user_id === $request->user()->id || $request->user()->isAdmin(),403);
   return $this->ok(new OrderResource($order->load(['items','statusHistories'])));
 }
 public function invoice(Request $request, Order $order, InvoiceService $invoices): Response
 {
   abort_unless($order->user_id === $request->user()->id || $request->user()->isAdmin(),403);
   abort_if($order->status === OrderStatus::Cancelled,422,'Invoice is not available for a cancelled order.');
   return $invoices->download($order);
 }
 public function cancel(Request $request, Order $order): JsonResponse
 {
   abort_unless($order->user_id === $request->user()->id,403);
   return $this->ok(new OrderResource($this->orders->cancel($order)->load(['items','statusHistories'])),'Order cancelled');
 }
}
