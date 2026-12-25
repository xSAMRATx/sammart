<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
 protected $fillable = ['order_id','product_id','product_variant_id','product_name','variant_name','price','quantity','line_total'];

 protected function casts(): array { return ['price'=>'decimal:2','line_total'=>'decimal:2']; }
 
}
