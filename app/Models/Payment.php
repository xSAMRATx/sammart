<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
 protected $fillable = ['order_id','method','status','amount','currency','gateway_session_id','gateway_payment_id','paid_at'];

 protected function casts(): array { return ['method'=>PaymentMethod::class,'status'=>PaymentStatus::class,'amount'=>'decimal:2','paid_at'=>'datetime']; }
 public function order(): BelongsTo { return $this->belongsTo(Order::class); }
}
