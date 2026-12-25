<?php
namespace App\Services;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
class StripePaymentService
{
 public function __construct(private OrderNotificationService $notifications) {}
 public function checkoutUrl(Order $order): string
 {
   $secret = config('services.stripe.secret');
   if (!$secret) throw ValidationException::withMessages(['payment_method'=>['Card payment is not configured yet. Please choose Cash on Delivery.']]);
   $currency = strtolower(Setting::get('currency_code','BDT'));
   $zeroDecimal = ['jpy','krw','vnd','ugx','clp','isk'];
   $amount = in_array($currency,$zeroDecimal,true) ? (int)round((float)$order->total) : (int)round((float)$order->total*100);
   $response = Http::asForm()->withToken($secret)->withHeaders(['Idempotency-Key'=>'sammart-order-'.$order->id])
     ->post('https://api.stripe.com/v1/checkout/sessions',[
       'mode'=>'payment','success_url'=>url('/payment/success?order='.$order->id),
       'cancel_url'=>url('/payment/cancel?order='.$order->id),
       'expires_at'=>now()->addMinutes(30)->timestamp,
       'line_items[0][quantity]'=>1,
       'line_items[0][price_data][currency]'=>$currency,
       'line_items[0][price_data][unit_amount]'=>$amount,
       'line_items[0][price_data][product_data][name]'=>'SamMart Order '.$order->order_code,
       'metadata[order_id]'=>$order->id,
     ]);
   if (!$response->successful() || !$response->json('url')) {
     throw ValidationException::withMessages(['payment_method'=>['Could not start card payment. Please try Cash on Delivery.']]);
   }
   $order->payments()->where('status',PaymentStatus::Pending)->update([
     'gateway_session_id'=>$response->json('id'),'currency'=>strtoupper($currency),
   ]);
   return $response->json('url');
 }
 public function handleWebhook(string $payload, ?string $signature): bool
 {
   $secret = config('services.stripe.webhook_secret');
   if (!$secret || !$signature) return false;
   $parts = [];
   foreach (explode(',',$signature) as $piece) {
     [$k,$v] = array_pad(explode('=',$piece,2),2,'');
     $parts[$k] = $v;
   }
   if (empty($parts['t']) || empty($parts['v1']) || abs(time()-(int)$parts['t']) > 300) return false;
   $expected = hash_hmac('sha256',$parts['t'].'.'.$payload,$secret);
   if (!hash_equals($expected,$parts['v1'])) return false;
   $event = json_decode($payload,true);
   $type = $event['type'] ?? '';
   $object = $event['data']['object'] ?? [];
   if (in_array($type,['checkout.session.completed','checkout.session.async_payment_succeeded'],true)
       && ($object['payment_status'] ?? '') === 'paid') {
     return $this->markPaid($object);
   }
   if ($type === 'charge.refunded') return $this->markRefunded($object);
   return true;
 }
 private function markPaid(array $session): bool
 {
   return DB::transaction(function() use ($session) {
     $payment = Payment::query()->lockForUpdate()->where('gateway_session_id',$session['id'] ?? '')->first();
     if (!$payment) return false;
     if ($payment->status === PaymentStatus::Paid) return true;
     $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);
     $expected = in_array(strtolower($payment->currency),['jpy','krw','vnd','ugx','clp','isk'],true)
       ? (int)round((float)$order->total) : (int)round((float)$order->total*100);
     if ((int)($session['amount_total'] ?? 0) !== $expected
         || strtolower($session['currency'] ?? '') !== strtolower($payment->currency)
         || (int)($session['metadata']['order_id'] ?? 0) !== $order->id) return false;
     $payment->update(['status'=>PaymentStatus::Paid,'gateway_payment_id'=>$session['payment_intent'] ?? null,'paid_at'=>now()]);
     $order->update(['payment_status'=>PaymentStatus::Paid]);
     $order->load(['items','user']);
     $this->notifications->send($order,'paid');
     return true;
   });
 }
 private function markRefunded(array $charge): bool
 {
   return DB::transaction(function() use ($charge) {
     $payment = Payment::query()->lockForUpdate()->where('gateway_payment_id',$charge['payment_intent'] ?? '')->first();
     if (!$payment) return false;
     if ((int)($charge['amount_refunded'] ?? 0) < (int)($charge['amount'] ?? 0)) return true;
     $payment->update(['status'=>PaymentStatus::Refunded]);
     $order = $payment->order;
     if ($order->payment_status !== PaymentStatus::Refunded) {
       $order->update(['payment_status'=>PaymentStatus::Refunded]);
       $order->load(['items','user']);
       $this->notifications->send($order,'refunded');
     }
     return true;
   });
 }
}
