<?php
namespace App\Http\Resources;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
class CouponResource extends JsonResource
{
 public function toArray(Request $request): array { return ['id'=>$this->id,'code'=>$this->code,'type'=>$this->type->value,'value'=>(float)$this->value,'min_order'=>(float)$this->min_order,'usage_limit'=>$this->usage_limit,'used_count'=>$this->used_count,'expires_at'=>$this->expires_at?->toISOString(),'is_active'=>$this->is_active]; }
}
