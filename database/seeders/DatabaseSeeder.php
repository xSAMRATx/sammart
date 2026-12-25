<?php
namespace Database\Seeders;
use App\Enums\CouponType;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
class DatabaseSeeder extends Seeder
{
 public function run(): void
 {
   foreach (['shop_name'=>'SamMart','currency_code'=>'BDT','currency_symbol'=>'Tk','delivery_charge'=>'80','free_delivery_above'=>'2000'] as $k=>$v) Setting::set($k,$v);
   User::updateOrCreate(['email'=>'admin@sammart.test'],['name'=>'SamMart Admin','password'=>'password','role'=>UserRole::Admin]);
   User::updateOrCreate(['email'=>'customer@sammart.test'],['name'=>'Demo Customer','password'=>'password','role'=>UserRole::Customer]);
   $catalog = [
     'Electronics'=>[
       ['Wireless Headphones',3490,4990,40,'Noise-cancelling over-ear headphones with 40-hour battery.','https://images.unsplash.com/photo-1505740420928-5e560c06d30e?w=1600&q=90&auto=format&fit=crop'],
       ['Smart Watch Series 5',5990,7990,25,'Fitness tracking, AMOLED display, Bluetooth calling.','https://images.unsplash.com/photo-1523275335684-37898b6baf30?w=1600&q=90&auto=format&fit=crop'],
       ['Mechanical Keyboard',4290,null,30,'Hot-swappable switches, RGB backlight, aluminium frame.','https://images.unsplash.com/photo-1618384887929-16ec33fab9ef?w=1600&q=90&auto=format&fit=crop'],
       ['Bluetooth Speaker',2190,2990,50,'Portable speaker with deep bass and IPX6 splash proof.','https://images.unsplash.com/photo-1608043152269-423dbba4e7e1?w=1600&q=90&auto=format&fit=crop'],
     ],
     'Fashion'=>[
       ['Premium Cotton T-Shirt',790,1190,120,'220 GSM combed cotton, regular fit, pre-shrunk.','https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?w=1600&q=90&auto=format&fit=crop'],
       ['Running Shoes',3290,4590,35,'Lightweight knit upper with responsive foam sole.','https://images.unsplash.com/photo-1542291026-7eec264c27ff?w=1600&q=90&auto=format&fit=crop'],
       ['Leather Wallet',1290,null,60,'Full-grain leather bifold with RFID shield.','https://images.unsplash.com/photo-1627123424574-724758594e93?w=1600&q=90&auto=format&fit=crop'],
       ['Aviator Sunglasses',1490,1990,45,'UV400 polarized lenses, metal frame.','https://images.unsplash.com/photo-1572635196237-14b3f281503f?w=1600&q=90&auto=format&fit=crop'],
     ],
     'Home & Living'=>[
       ['Ceramic Dinner Set',2890,3890,20,'16-piece stoneware set, microwave safe.','https://images.unsplash.com/photo-1603199506016-b9a594b593c0?w=1600&q=90&auto=format&fit=crop'],
       ['Desk Lamp',1190,null,55,'Dimmable LED lamp with USB charging port.','https://images.unsplash.com/photo-1507473885765-e6ed057f782c?w=1600&q=90&auto=format&fit=crop'],
       ['Cotton Bed Sheet Set',1890,2490,40,'King size, 300 thread count Egyptian cotton.','https://images.unsplash.com/photo-1522771739844-6a9f6d5f14af?w=1600&q=90&auto=format&fit=crop'],
       ['Aroma Diffuser',990,1390,70,'Ultrasonic diffuser with 7 ambient light modes.','https://images.unsplash.com/photo-1608571423902-eed4a5ad8108?w=1600&q=90&auto=format&fit=crop'],
     ],
     'Grocery'=>[
       ['Organic Honey 500g',650,850,80,'Raw unfiltered honey from Sundarbans flowers.','https://images.unsplash.com/photo-1587049352846-4a222e784d38?w=1600&q=90&auto=format&fit=crop'],
       ['Premium Basmati Rice 5kg',890,null,100,'Long-grain aged basmati, export quality.','https://images.unsplash.com/photo-1586201375761-83865001e31c?w=1600&q=90&auto=format&fit=crop'],
       ['Cold Pressed Mustard Oil 1L',420,520,90,'Wood-pressed, no added preservatives.','https://images.unsplash.com/photo-1474979266404-7eaacbcd87c5?w=1600&q=90&auto=format&fit=crop'],
       ['Mixed Nuts 400g',780,980,65,'Almonds, cashews, walnuts and raisins.','https://images.unsplash.com/photo-1599599810769-bcde5a160d32?w=1600&q=90&auto=format&fit=crop'],
     ],
   ];
   foreach ($catalog as $catName=>$items) {
     $cat = Category::updateOrCreate(['slug'=>Str::slug($catName)],['name'=>$catName,'is_active'=>true]);
     foreach ($items as $i=>[$name,$price,$compare,$stock,$desc,$img]) {
       $p = Product::updateOrCreate(['slug'=>Str::slug($name)],[
         'category_id'=>$cat->id,'name'=>$name,'description'=>$desc,'price'=>$price,
         'compare_price'=>$compare,'stock'=>$stock,'image_url'=>$img,
         'is_featured'=>$i<2,'is_active'=>true,
       ]);
       if ($catName==='Fashion' && str_contains($name,'T-Shirt')) {
         foreach (['M','L','XL'] as $size) $p->variants()->updateOrCreate(['name'=>'Size '.$size],['price'=>$price,'stock'=>40]);
       }
     }
   }
   Coupon::updateOrCreate(['code'=>'WELCOME10'],['type'=>CouponType::Percent,'value'=>10,'min_order'=>1000,'usage_limit'=>1000,'is_active'=>true]);
   Coupon::updateOrCreate(['code'=>'SAMMART200'],['type'=>CouponType::Fixed,'value'=>200,'min_order'=>2500,'usage_limit'=>500,'is_active'=>true]);
 }
}
