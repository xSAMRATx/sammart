<?php
namespace App\Http\Resources;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
class OrderResource extends JsonResource
{
 public function toArray(Request $request): array { return ['id'=>$this->id,'order_code'=>$this->order_code,'status'=>$this->status->value,'status_label'=>$this->status->label(),'payment_method'=>$this->payment_method->value,'payment_status'=>$this->payment_status->value,'subtotal'=>(float)$this->subtotal,'discount'=>(float)$this->discount,'delivery_charge'=>(float)$this->delivery_charge,'total'=>(float)$this->total,'coupon_code'=>$this->coupon_code,'customer_name'=>$this->customer_name,'customer_phone'=>$this->customer_phone,'shipping_address'=>$this->shipping_address,'city'=>$this->city,'note'=>$this->note,'items'=>OrderItemResource::collection($this->whenLoaded('items')),'customer'=> $this->whenLoaded('user',fn()=>['id'=>$this->user->id,'name'=>$this->user->name,'email'=>$this->user->email]),'created_at'=>$this->created_at?->toISOString(),'updated_at'=>$this->updated_at?->toISOString(),
 'status_history'=>$this->whenLoaded('statusHistories',fn()=>$this->statusHistories->map(fn($history)=>[
  'status'=>$history->status->value,'status_label'=>$history->status->label(),
  'created_at'=>$history->created_at?->toISOString(),
 ])->values())]; }
}
