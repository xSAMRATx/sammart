<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('users', fn(Blueprint $t)=>$t->string('role')->default('customer')->index());
  Schema::create('categories',function(Blueprint $t){$t->id();$t->string('name');$t->string('slug')->unique();$t->string('image_url')->nullable();$t->boolean('is_active')->default(true);$t->timestamps();});
  Schema::create('products',function(Blueprint $t){$t->id();$t->foreignId('category_id')->constrained()->cascadeOnDelete();$t->string('name');$t->string('slug')->unique();$t->text('description')->nullable();$t->decimal('price',12,2);$t->decimal('compare_price',12,2)->nullable();$t->unsignedInteger('stock')->default(0);$t->string('image_url')->nullable();$t->boolean('is_featured')->default(false);$t->boolean('is_active')->default(true);$t->timestamps();$t->index(['is_active','is_featured']);});
  Schema::create('product_variants',function(Blueprint $t){$t->id();$t->foreignId('product_id')->constrained()->cascadeOnDelete();$t->string('name');$t->decimal('price',12,2);$t->unsignedInteger('stock')->default(0);$t->timestamps();});
  Schema::create('coupons',function(Blueprint $t){$t->id();$t->string('code')->unique();$t->string('type');$t->decimal('value',12,2);$t->decimal('min_order',12,2)->default(0);$t->unsignedInteger('usage_limit')->nullable();$t->unsignedInteger('used_count')->default(0);$t->timestamp('expires_at')->nullable();$t->boolean('is_active')->default(true);$t->timestamps();});
  Schema::create('carts',function(Blueprint $t){$t->id();$t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();$t->timestamps();});
  Schema::create('cart_items',function(Blueprint $t){$t->id();$t->foreignId('cart_id')->constrained()->cascadeOnDelete();$t->foreignId('product_id')->constrained()->cascadeOnDelete();$t->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();$t->unsignedInteger('quantity')->default(1);$t->timestamps();$t->unique(['cart_id','product_id','product_variant_id']);});
  Schema::create('wishlists',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->foreignId('product_id')->constrained()->cascadeOnDelete();$t->timestamps();$t->unique(['user_id','product_id']);});
  Schema::create('addresses',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->string('name');$t->string('phone');$t->string('address');$t->string('city');$t->boolean('is_default')->default(false);$t->timestamps();});
  Schema::create('orders',function(Blueprint $t){$t->id();$t->string('order_code')->unique();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->string('status')->default('pending')->index();$t->string('payment_method');$t->string('payment_status')->default('pending')->index();$t->decimal('subtotal',12,2);$t->decimal('discount',12,2)->default(0);$t->decimal('delivery_charge',12,2)->default(0);$t->decimal('total',12,2);$t->string('coupon_code')->nullable();$t->string('customer_name');$t->string('customer_phone');$t->string('shipping_address');$t->string('city');$t->text('note')->nullable();$t->timestamps();});
  Schema::create('order_items',function(Blueprint $t){$t->id();$t->foreignId('order_id')->constrained()->cascadeOnDelete();$t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();$t->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();$t->string('product_name');$t->string('variant_name')->nullable();$t->decimal('price',12,2);$t->unsignedInteger('quantity');$t->decimal('line_total',12,2);$t->timestamps();});
  Schema::create('payments',function(Blueprint $t){$t->id();$t->foreignId('order_id')->constrained()->cascadeOnDelete();$t->string('method');$t->string('status')->default('pending');$t->decimal('amount',12,2);$t->string('currency',3)->default('BDT');$t->string('gateway_session_id')->nullable()->unique();$t->string('gateway_payment_id')->nullable()->index();$t->timestamp('paid_at')->nullable();$t->timestamps();});
  Schema::create('reviews',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->foreignId('product_id')->constrained()->cascadeOnDelete();$t->unsignedTinyInteger('rating');$t->text('comment')->nullable();$t->timestamps();$t->unique(['user_id','product_id']);});
  Schema::create('settings',function(Blueprint $t){$t->id();$t->string('key')->unique();$t->string('value')->nullable();$t->timestamps();});
 }
 public function down(): void {
  foreach(['settings','reviews','payments','order_items','orders','addresses','wishlists','cart_items','carts','coupons','product_variants','products','categories'] as $t) Schema::dropIfExists($t);
  Schema::table('users', fn(Blueprint $t)=>$t->dropColumn('role'));
 }
};
