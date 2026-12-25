<?php

namespace App\Models;

use App\Enums\CouponType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Coupon extends Model
{
 protected $fillable = ['code','type','value','min_order','usage_limit','used_count','expires_at','is_active'];

 protected function casts(): array { return ['type'=>CouponType::class,'value'=>'decimal:2','min_order'=>'decimal:2','expires_at'=>'datetime','is_active'=>'boolean']; }
 
}
