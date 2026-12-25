<?php
namespace App\Services;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
class StripePaymentService
{
 // Stripe zero-decimal currencies: amount is whole units, never multiplied by 100.
 private const ZERO_DECIMAL = ['bif','clp','djf','gnf','jpy','kmf','krw','mga','pyg','rwf','ugx','vnd','vuv','xaf','xof','xpf'];
 public function __construct(private OrderNotificationService $notifications) {}
 public function checkoutUrl(Order $order): string
 {
   $secret = config('services.stripe.secret');
   if (!$secret) throw ValidationException::withMessages(['payment_method'=>['Card payment is not configured yet. Please choose Cash on Delivery.']]);
   if ($order->status === OrderStatus::Cancelled) throw ValidationException::withMessages(['payment_method'=>['This order is cancelled.']]);
   if ($order->payment_status === PaymentStatus::Paid) throw ValidationException::withMessages(['payment_method'=>['This order is already paid.']]);
   if ($order->payment_status === PaymentStatus::Refunded) throw ValidationException::withMessages(['payment_method'=>['This order was refunded. Please place a new order.']]);
   $payment = $order->payments()->where('status',PaymentStatus::Pending)->latest()->first();
   // Reuse the open session on retry instead of creating a second payable session.
   if ($payment?->gateway_session_id) {
     $existing = Http::withToken($secret)->get('https://api.stripe.com/v1/checkout/sessions/'.$payment->gateway_session_id);
     if ($existing->successful() && $existing->json('status') === 'open' && $existing->json('url')) return $existing->json('url');
     if ($existing->successful() && $existing->json('status') === 'complete') {
       throw ValidationException::withMessages(['payment_method'=>['Payment is already being confirmed for this order.']]);
     }
   }
   $currency = strtolower(Setting::get('currency_code'));
   $amount = $this->minorAmount((float)$order->total,$currency);
   if ($amount < 1) throw ValidationException::withMessages(['payment_method'=>['Card payment is not available for this order total. Please choose Cash on Delivery.']]);
   $response = Http::asForm()->withToken($secret)
     ->withHeaders(['Idempotency-Key'=>'sammart-order-'.$order->id.'-'.($payment?->gateway_session_id ?? 'first')])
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
 // Full refund at the gateway first. Manual/COD payments have no gateway id,
 // so there is nothing to call and the caller just records the refund.
 public function refund(Order $order): void
 {
   $payment = $order->payments()->where('status',PaymentStatus::Paid)->latest()->first();
   if (!$payment?->gateway_payment_id) return;
   $secret = config('services.stripe.secret');
   if (!$secret) throw ValidationException::withMessages(['payment_status'=>['Card refund is not configured yet, so this order was not marked refunded.']]);
   $response = Http::asForm()->withToken($secret)
     ->withHeaders(['Idempotency-Key'=>'sammart-refund-'.$payment->id])
     ->post('https://api.stripe.com/v1/refunds',['payment_intent'=>$payment->gateway_payment_id]);
   if (!$response->successful() || !in_array($response->json('status'),['succeeded','pending'],true)) {
     throw ValidationException::withMessages(['payment_status'=>['Stripe could not refund this payment, so the order was not marked refunded.']]);
   }
 }
 public function handleWebhook(string $payload, ?string $signature): bool
 {
   $secret = config('services.stripe.webhook_secret');
   if (!$secret || !$signature) return false;
   $timestamp = ''; $signatures = [];
   foreach (explode(',',$signature) as $piece) {
     [$k,$v] = array_pad(explode('=',$piece,2),2,'');
     if ($k === 't') $timestamp = $v;
     if ($k === 'v1') $signatures[] = $v; // secret rotation sends more than one v1
   }
   if (!$timestamp || !$signatures || abs(time()-(int)$timestamp) > 300) return false;
   $expected = hash_hmac('sha256',$timestamp.'.'.$payload,$secret);
   $valid = false;
   foreach ($signatures as $candidate) $valid = hash_equals($expected,$candidate) || $valid;
   if (!$valid) return false;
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
 private function minorAmount(float $total, string $currency): int
 {
   return in_array(strtolower($currency),self::ZERO_DECIMAL,true) ? (int)round($total) : (int)round($total*100);
 }
 private function markPaid(array $session): bool
 {
   return DB::transaction(function() use ($session) {
     $payment = Payment::query()->lockForUpdate()->where('gateway_session_id',$session['id'] ?? '')->first();
     // Session id may be missing locally if saving it failed after Stripe created it;
     // metadata order id + amount/currency checks below still protect this fallback.
     if (!$payment && !empty($session['metadata']['order_id'])) {
       $payment = Payment::query()->lockForUpdate()
         ->where('order_id',(int)$session['metadata']['order_id'])
         ->where('status',PaymentStatus::Pending)->latest()->first();
     }
     if (!$payment) return false;
     if ($payment->status === PaymentStatus::Paid) return true;
     if ($payment->status !== PaymentStatus::Pending) return true; // refunded/failed: never re-mark paid
     $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);
     if ((int)($session['amount_total'] ?? 0) !== $this->minorAmount((float)$order->total,$payment->currency)
         || strtolower($session['currency'] ?? '') !== strtolower($payment->currency)
         || (int)($session['metadata']['order_id'] ?? 0) !== $order->id) return false;
     $payment->update(['status'=>PaymentStatus::Paid,'gateway_session_id'=>$session['id'] ?? $payment->gateway_session_id,'gateway_payment_id'=>$session['payment_intent'] ?? null,'paid_at'=>now()]);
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
     if ($payment->status === PaymentStatus::Refunded) return true;
     if ((int)($charge['amount_refunded'] ?? 0) < (int)($charge['amount'] ?? 0)) return true;
     $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);
     $payment->update(['status'=>PaymentStatus::Refunded]);
     if ($order->payment_status !== PaymentStatus::Refunded) {
       $order->update(['payment_status'=>PaymentStatus::Refunded]);
       $order->load(['items','user']);
       $this->notifications->send($order,'refunded');
     }
     return true;
   });
 }
}
