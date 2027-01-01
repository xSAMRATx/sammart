<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
 protected $fillable = ['order_code','user_id','status','payment_method','payment_status','subtotal','discount','delivery_charge','total','coupon_code','customer_name','customer_phone','shipping_address','city','note'];

 protected function casts(): array { return ['status'=>OrderStatus::class,'payment_method'=>PaymentMethod::class,'payment_status'=>PaymentStatus::class,'subtotal'=>'decimal:2','discount'=>'decimal:2','delivery_charge'=>'decimal:2','total'=>'decimal:2']; }
 public function items(): HasMany { return $this->hasMany(OrderItem::class); }
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
 public function payments(): HasMany { return $this->hasMany(Payment::class); }
 public function statusHistories(): HasMany { return $this->hasMany(OrderStatusHistory::class)->oldest(); }
 protected static function booted(): void
 {
  static::created(fn(Order $order)=>$order->statusHistories()->create(['status'=>$order->status]));
  static::updated(function(Order $order){
   if($order->wasChanged('status')) $order->statusHistories()->create(['status'=>$order->status]);
  });
 }
}
