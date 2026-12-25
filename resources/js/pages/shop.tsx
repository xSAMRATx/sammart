import { useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, apiError } from '../lib/api';
import { useAuth } from '../lib/auth';
import { useShop } from '../lib/shop';
import { Category, Paginated, Product } from '../lib/types';
import { Badge, Button, Card, EmptyState, Input, Pagination, ProductCard, Select, SkeletonGrid, Stars } from '../components/ui';

export function useAddToCart() {
  const { user } = useAuth();
  const navigate = useNavigate();
  const qc = useQueryClient();
  const [message, setMessage] = useState('');
  const mutation = useMutation({
    mutationFn: (data: { product_id: number; product_variant_id?: number; quantity?: number }) => api.post('/cart', data),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['cart'] }); setMessage('Added to cart ✓'); },
    onError: (e) => setMessage(apiError(e)),
  });
  const add = (product: Product, variantId?: number, quantity = 1) => {
    if (!user) { navigate('/login'); return; }
    mutation.mutate({ product_id: product.id, product_variant_id: variantId, quantity });
  };
  return { add, message };
}

export function HomePage() {
  const { money } = useShop();
  const { add, message } = useAddToCart();
  const home = useQuery({ queryKey: ['home'], queryFn: async () => (await api.get('/home')).data.data });
  if (home.isLoading) return <SkeletonGrid />;
  if (home.isError) return <EmptyState title="Could not load shop" text="Please refresh the page." />;
  const { categories, featured, latest, settings } = home.data;
  return (
    <div className="space-y-12">
      <section className="overflow-hidden rounded-3xl bg-gradient-to-br from-brand-700 to-brand-500 px-6 py-14 text-white sm:px-12">
        <p className="text-sm font-bold uppercase tracking-widest text-brand-100">Welcome to {settings.shop_name}</p>
        <h1 className="mt-2 max-w-2xl text-4xl font-black leading-tight sm:text-5xl">Everything you need, delivered to your door.</h1>
        <p className="mt-3 max-w-xl text-brand-50">Electronics, fashion, home essentials and grocery. Free delivery on orders over {money(settings.free_delivery_above)}.</p>
        <Link to="/shop" className="mt-6 inline-block rounded-xl bg-white px-6 py-3 font-bold text-brand-700 hover:bg-brand-50">Start Shopping</Link>
      </section>
      {message && <p className="rounded-xl bg-brand-50 px-4 py-3 font-semibold text-brand-700 dark:bg-brand-700/20 dark:text-brand-100">{message}</p>}
      <section className="grid grid-cols-2 gap-4 lg:grid-cols-4">
        {[['🚚','Fast Delivery','Inside Dhaka 24-48 hours'],['💵','Cash on Delivery','Pay when you receive'],['↩️','Easy Returns','7-day return policy'],['🛡️','Quality Checked','Every product verified']].map(([icon,title,text])=>(
          <Card key={title} className="p-5 text-center"><p className="text-3xl" aria-hidden>{icon}</p><p className="mt-2 font-bold">{title}</p><p className="text-sm text-zinc-500">{text}</p></Card>))}
      </section>
      <section>
        <h2 className="mb-4 text-2xl font-black">Shop by Category</h2>
        <div className="grid grid-cols-2 gap-4 md:grid-cols-4">
          {categories.map((c: Category) => (
            <Link key={c.id} to={`/shop?category=${c.slug}`}>
              <Card className="p-6 text-center transition hover:border-brand-600">
                <p className="text-lg font-bold">{c.name}</p>
                <p className="mt-1 text-sm text-zinc-500">{c.products_count} products</p>
              </Card>
            </Link>
          ))}
        </div>
      </section>
      <section>
        <div className="mb-4 flex items-center justify-between"><h2 className="text-2xl font-black">Featured Products</h2><Link to="/shop" className="font-semibold text-brand-600">View all →</Link></div>
        <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">{featured.map((p: Product) => <ProductCard key={p.id} product={p} onAdd={(x) => add(x)} />)}</div>
      </section>
      <section>
        <h2 className="mb-4 text-2xl font-black">New Arrivals</h2>
        <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">{latest.map((p: Product) => <ProductCard key={p.id} product={p} onAdd={(x) => add(x)} />)}</div>
      </section>
    </div>
  );
}

export function ShopPage() {
  const [params, setParams] = useSearchParams();
  const { add, message } = useAddToCart();
  const [search, setSearch] = useState(params.get('search') ?? '');
  const category = params.get('category') ?? '';
  const sort = params.get('sort') ?? 'latest';
  const page = Number(params.get('page') ?? 1);
  const minPrice = params.get('min_price') ?? ''; const maxPrice = params.get('max_price') ?? '';
  const minRating = params.get('min_rating') ?? ''; const inStock = params.get('in_stock') === '1';
  const categories = useQuery({ queryKey: ['categories'], queryFn: async () => (await api.get('/categories')).data.data as Category[] });
  const products = useQuery({
    queryKey: ['products', search, category, sort, page, minPrice, maxPrice, minRating, inStock],
    queryFn: async () => (await api.get('/products', { params: { search: search || undefined, category: category || undefined, sort, page, per_page: 12, min_price: minPrice || undefined, max_price: maxPrice || undefined, min_rating: minRating || undefined, in_stock: inStock ? 1 : undefined } })).data.data as Paginated<Product>,
  });
  const set = (key: string, value: string) => { const p = new URLSearchParams(params); value ? p.set(key, value) : p.delete(key); p.delete('page'); setParams(p); };
  return (
    <div>
      <h1 className="text-3xl font-black">Shop</h1>
      {message && <p className="mt-4 rounded-xl bg-brand-50 px-4 py-3 font-semibold text-brand-700 dark:bg-brand-700/20 dark:text-brand-100">{message}</p>}
      <div className="mt-6 grid gap-3 sm:grid-cols-3">
        <Input aria-label="Search products" placeholder="Search products..." value={search} onChange={(e) => setSearch(e.target.value)} />
        <Select aria-label="Category" value={category} onChange={(e) => set('category', e.target.value)}>
          <option value="">All Categories</option>
          {categories.data?.map((c) => <option key={c.id} value={c.slug}>{c.name}</option>)}
        </Select>
        <Select aria-label="Sort products" value={sort} onChange={(e) => set('sort', e.target.value)}>
          <option value="latest">Latest</option><option value="price_low">Price: Low to High</option>
          <option value="price_high">Price: High to Low</option><option value="rating">Top Rated</option><option value="name">Name A-Z</option>
        </Select>
      </div>
      <div className="mt-3 grid gap-3 sm:grid-cols-4">
        <Input type="number" min={0} placeholder="Min price" aria-label="Minimum price" value={minPrice} onChange={(e) => set('min_price', e.target.value)} />
        <Input type="number" min={0} placeholder="Max price" aria-label="Maximum price" value={maxPrice} onChange={(e) => set('max_price', e.target.value)} />
        <Select aria-label="Minimum rating" value={minRating} onChange={(e) => set('min_rating', e.target.value)}>
          <option value="">Any rating</option><option value="4">4★ & up</option><option value="3">3★ & up</option>
        </Select>
        <label className="flex items-center gap-2 rounded-xl border border-zinc-300 px-3.5 py-2.5 text-sm font-semibold dark:border-zinc-700">
          <input type="checkbox" checked={inStock} onChange={(e) => set('in_stock', e.target.checked ? '1' : '')} className="h-4 w-4 accent-emerald-600" /> In stock only</label>
      </div>
      <div className="mt-8">
        {products.isLoading ? <SkeletonGrid /> : products.data && products.data.data.length > 0 ? <>
          <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">{products.data.data.map((p) => <ProductCard key={p.id} product={p} onAdd={(x) => add(x)} />)}</div>
          <Pagination page={products.data.current_page} lastPage={products.data.last_page} onPage={(p) => { const x = new URLSearchParams(params); x.set('page', String(p)); setParams(x); }} />
        </> : <EmptyState title="No products found" text="Try a different search or category." />}
      </div>
    </div>
  );
}

export function ProductPage() {
  const { money } = useShop();
  const { slug } = useParams();
  const { add, message } = useAddToCart();
  const { user } = useAuth();
  const qc = useQueryClient();
  const [variantId, setVariantId] = useState<number | undefined>();
  const [quantity, setQuantity] = useState(1);
  const [rating, setRating] = useState(5);
  const [comment, setComment] = useState('');
  const [reviewMsg, setReviewMsg] = useState('');
  const query = useQuery({ queryKey: ['product', slug], queryFn: async () => (await api.get(`/products/${slug}`)).data.data });
  const wishlist = useMutation({
    mutationFn: (id: number) => api.post(`/wishlist/${id}`),
    onSuccess: (r) => setReviewMsg(r.data.message), onError: (e) => setReviewMsg(apiError(e)),
  });
  const review = useMutation({
    mutationFn: (id: number) => api.post(`/products/${id}/reviews`, { rating, comment }),
    onSuccess: () => { setReviewMsg('Review saved ✓'); qc.invalidateQueries({ queryKey: ['product', slug] }); },
    onError: (e) => setReviewMsg(apiError(e)),
  });
  if (query.isLoading) return <SkeletonGrid />;
  if (query.isError || !query.data) return <EmptyState title="Product not found" />;
  const product: Product = query.data.product;
  const related: Product[] = query.data.related;
  const variant = product.variants?.find((v) => v.id === variantId);
  const price = variant?.price ?? product.price;
  const stock = variant?.stock ?? product.stock;
  return (
    <div className="space-y-12">
      <div className="grid gap-8 md:grid-cols-2">
        <div className="overflow-hidden rounded-3xl bg-zinc-100 dark:bg-zinc-800">
          {product.image_url && <img src={product.image_url} alt={product.name} className="aspect-[4/3] w-full object-cover" />}
        </div>
        <div>
          <Badge tone="green">{product.category?.name}</Badge>
          <h1 className="mt-3 text-3xl font-black">{product.name}</h1>
          <div className="mt-2"><Stars rating={product.reviews_avg_rating} /> <span className="text-sm text-zinc-500">({product.reviews_count ?? 0} reviews)</span></div>
          <p className="mt-4 text-3xl font-black text-brand-700 dark:text-brand-500">{money(price)}
            {product.compare_price && <span className="ml-3 text-lg font-normal text-zinc-400 line-through">{money(product.compare_price)}</span>}</p>
          <p className="mt-4 leading-relaxed text-zinc-600 dark:text-zinc-300">{product.description}</p>
          <p className="mt-4 text-sm font-semibold">{stock > 0 ? <span className="text-brand-600">In stock ({stock})</span> : <span className="text-red-600">Out of stock</span>}</p>
          {product.variants && product.variants.length > 0 && (
            <div className="mt-5"><p className="mb-2 text-sm font-bold">Variant</p>
              <div className="flex flex-wrap gap-2">{product.variants.map((v) => (
                <button key={v.id} onClick={() => setVariantId(v.id)} className={`rounded-xl border px-4 py-2 text-sm font-semibold ${variantId === v.id ? 'border-brand-600 bg-brand-50 text-brand-700 dark:bg-brand-700/20' : 'border-zinc-300 dark:border-zinc-700'}`}>{v.name} · {money(v.price)}</button>
              ))}</div></div>
          )}
          <div className="mt-6 flex items-center gap-3">
            <Input aria-label="Quantity" type="number" min={1} max={99} value={quantity} onChange={(e) => setQuantity(Math.max(1, Number(e.target.value)))} className="w-24" />
            <Button disabled={stock === 0} onClick={() => add(product, variantId, quantity)} className="flex-1 py-3">Add to Cart</Button>
            {user && <Button variant="secondary" onClick={() => wishlist.mutate(product.id)}>♥ Wishlist</Button>}
          </div>
          {(message || reviewMsg) && <p className="mt-4 rounded-xl bg-brand-50 px-4 py-3 font-semibold text-brand-700 dark:bg-brand-700/20 dark:text-brand-100">{message || reviewMsg}</p>}
        </div>
      </div>
      <section className="grid gap-8 md:grid-cols-2">
        <div>
          <h2 className="mb-4 text-2xl font-black">Reviews</h2>
          {product.reviews && product.reviews.length > 0 ? product.reviews.map((r) => (
            <Card key={r.id} className="mb-3 p-4"><Stars rating={r.rating} /><p className="mt-1 font-semibold">{r.user_name}</p><p className="text-sm text-zinc-600 dark:text-zinc-300">{r.comment}</p></Card>
          )) : <EmptyState title="No reviews yet" text="Delivered buyers can review this product." />}
        </div>
        {user && <Card className="h-fit p-6">
          <h3 className="mb-4 text-lg font-bold">Write a Review</h3>
          <Select label="Rating" value={rating} onChange={(e) => setRating(Number(e.target.value))}>
            {[5,4,3,2,1].map((n) => <option key={n} value={n}>{n} ★</option>)}
          </Select>
          <div className="mt-3"><Input label="Comment" value={comment} onChange={(e) => setComment(e.target.value)} placeholder="How was the product?" /></div>
          <Button className="mt-4 w-full" disabled={review.isPending} onClick={() => review.mutate(product.id)}>Submit Review</Button>
        </Card>}
      </section>
      {related.length > 0 && <section>
        <h2 className="mb-4 text-2xl font-black">Related Products</h2>
        <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">{related.map((p) => <ProductCard key={p.id} product={p} onAdd={(x) => add(x)} />)}</div>
      </section>}
    </div>
  );
}
