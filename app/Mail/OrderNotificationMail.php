<?php
namespace App\Mail;
use App\Models\Order;
use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
class OrderNotificationMail extends Mailable implements ShouldQueue
{
 use Queueable, SerializesModels;
 public function __construct(public Order $order, public string $event) {}
 public function envelope(): Envelope
 {
  $shop = Setting::get('shop_name', config('app.name', 'SamMart'));
  $subject = match ($this->event) {
   'placed' => $shop.' order '.$this->order->order_code.' received',
   'paid' => $shop.' payment confirmed for '.$this->order->order_code,
   'refunded' => $shop.' refund processed for '.$this->order->order_code,
   default => $shop.' order '.$this->order->order_code.' update: '.$this->order->status->label(),
  };
  return new Envelope(subject: $subject);
 }
 public function content(): Content
 {
  return new Content(view: 'emails.order-notification', with: [
   'shop' => Setting::get('shop_name', config('app.name', 'SamMart')),
   'currency' => Setting::get('currency_symbol', Setting::get('currency_code', '')),
   'orderUrl' => url('/orders/'.$this->order->id),
  ]);
 }
}
