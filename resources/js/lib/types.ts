export interface User { id:number; name:string; email:string; role:'customer'|'admin' }
export interface Category { id:number; name:string; slug:string; image_url:string|null; is_active?:boolean; products_count?:number }
export interface ShopSettings { shop_name:string; currency_code:string; currency_symbol:string; delivery_charge:number; free_delivery_above:number }
export interface Address { id:number; name:string; phone:string; address:string; city:string; is_default:boolean }
export interface Variant { id:number; name:string; price:number; stock:number }
export interface Review { id:number; rating:number; comment:string|null; user_name?:string; created_at:string }
export interface Product { id:number; name:string; slug:string; description:string|null; price:number; compare_price:number|null; stock:number; image_url:string|null; is_featured:boolean; is_active?:boolean; category?:Category; variants?:Variant[]; reviews?:Review[]; reviews_avg_rating?:number|null; reviews_count?:number }
export interface CartItem { id:number; product:Product; variant:Variant|null; quantity:number; unit_price:number; line_total:number }
export interface CartSummary { subtotal:number; discount:number; delivery_charge:number; total:number }
export interface OrderItem { id:number; product_name:string; variant_name:string|null; price:number; quantity:number; line_total:number }
export interface OrderStatusHistory { status:string; status_label:string; created_at:string }
export interface Order { id:number; order_code:string; status:string; status_label:string; payment_method:string; payment_status:string; subtotal:number; discount:number; delivery_charge:number; total:number; coupon_code:string|null; customer_name:string; customer_phone:string; shipping_address:string; city:string; items?:OrderItem[]; customer?:{id:number;name:string;email:string}; status_history?:OrderStatusHistory[]; created_at:string; updated_at?:string }
export interface Paginated<T> { data:T[]; current_page:number; last_page:number; total:number }
