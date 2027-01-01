<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('order_status_histories',function(Blueprint $t){
   $t->id(); $t->foreignId('order_id')->constrained()->cascadeOnDelete();
   $t->string('status')->index(); $t->timestamps();
   $t->index(['order_id','created_at']);
  });
  DB::table('orders')->orderBy('id')->chunkById(100,function($orders){
   foreach($orders as $order){
    DB::table('order_status_histories')->insert([
     'order_id'=>$order->id,'status'=>'pending',
     'created_at'=>$order->created_at,'updated_at'=>$order->created_at,
    ]);
    if($order->status !== 'pending'){
     DB::table('order_status_histories')->insert([
      'order_id'=>$order->id,'status'=>$order->status,
      'created_at'=>$order->updated_at,'updated_at'=>$order->updated_at,
     ]);
    }
   }
  });
 }
 public function down(): void { Schema::dropIfExists('order_status_histories'); }
};
