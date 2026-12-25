<!doctype html>
<html lang="en"><body style="margin:0;background:#f4f4f5;font-family:Arial,sans-serif;color:#18181b">
<div style="max-width:620px;margin:32px auto;background:#fff;border-radius:18px;padding:32px">
<p style="margin:0;color:#059669;font-weight:800;letter-spacing:.08em">{{ strtoupper($shop) }}</p>
<h1 style="font-size:28px;margin:12px 0">
@if($event === 'placed') Order received 🎉
@elseif($event === 'paid') Payment confirmed ✅
@elseif($event === 'refunded') Refund processed ↩️
@else Order update: {{ $order->status->label() }} @endif
</h1>
<p>Hi {{ $order->customer_name }}, your order <strong>{{ $order->order_code }}</strong> is now <strong>{{ $order->status->label() }}</strong>.</p>
<p>Payment: <strong>{{ strtoupper($order->payment_method->value) }} / {{ $order->payment_status->value }}</strong><br>
Total: <strong>{{ $currency }} {{ number_format((float) $order->total, 2) }}</strong></p>
<table style="width:100%;border-collapse:collapse;margin:20px 0">
@foreach($order->items as $item)
<tr><td style="padding:10px 0;border-bottom:1px solid #e4e4e7">{{ $item->product_name }} × {{ $item->quantity }}</td><td style="padding:10px 0;border-bottom:1px solid #e4e4e7;text-align:right">{{ $currency }} {{ number_format((float) $item->line_total, 2) }}</td></tr>
@endforeach
</table>
<a href="{{ $orderUrl }}" style="display:inline-block;background:#059669;color:#fff;text-decoration:none;font-weight:700;padding:12px 20px;border-radius:999px">Track your order</a>
<p style="color:#71717a;font-size:13px;margin-top:28px">Thank you for shopping with {{ $shop }}.</p>
</div></body></html>
