<?php
namespace App\Http\Controllers\Api;
use App\Enums\PaymentMethod;
use App\Models\Order;
use App\Services\StripePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
class PaymentController extends ApiController
{
 public function __construct(private StripePaymentService $stripe) {}
 public function checkout(Request $request, Order $order): JsonResponse
 {
   abort_unless($order->user_id === $request->user()->id,403);
   abort_unless($order->payment_method === PaymentMethod::Stripe,422,'This order is not a card payment order.');
   return $this->ok(['checkout_url'=>$this->stripe->checkoutUrl($order)]);
 }
 public function webhook(Request $request): Response
 {
   $ok = $this->stripe->handleWebhook($request->getContent(),$request->header('Stripe-Signature'));
   return response($ok ? 'ok' : 'invalid', $ok ? 200 : 400);
 }
}
