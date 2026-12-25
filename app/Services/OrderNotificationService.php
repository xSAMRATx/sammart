<?php
namespace App\Services;
use App\Mail\OrderNotificationMail;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
class OrderNotificationService
{
 public function send(Order $order, string $event): void
 {
  $order->loadMissing('user');
  if (!$order->user?->email) return;
  $send = fn () => Mail::to($order->user->email)->queue(new OrderNotificationMail($order, $event));
  DB::transactionLevel() > 0 ? DB::afterCommit($send) : $send();
 }
}
