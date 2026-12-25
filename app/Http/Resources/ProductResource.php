<?php
namespace App\Http\Resources;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
class ProductResource extends JsonResource
{
 public function toArray(Request $request): array { return ['id'=>$this->id,'name'=>$this->name,'slug'=>$this->slug,'description'=>$this->description,'price'=>(float)$this->price,'compare_price'=>$this->compare_price!==null?(float)$this->compare_price:null,'stock'=>$this->stock,'image_url'=>$this->image_url,'is_featured'=>$this->is_featured,'is_active'=>$this->is_active,'category'=>new CategoryResource($this->whenLoaded('category')),'variants'=>ProductVariantResource::collection($this->whenLoaded('variants')),'reviews'=>ReviewResource::collection($this->whenLoaded('reviews')),'reviews_avg_rating'=>$this->reviews_avg_rating!==null?round((float)$this->reviews_avg_rating,1):null,'reviews_count'=>$this->whenCounted('reviews')]; }
}
