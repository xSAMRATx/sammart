import { FormEvent, useState } from 'react';
import { Link, Navigate, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, apiError, downloadFile } from '../lib/api';
import { useAuth } from '../lib/auth';
import { dateTime } from '../lib/format';
import { useShop } from '../lib/shop';
import { Address, CartItem, CartSummary, Order, Paginated } from '../lib/types';
import { Badge, Button, Card, EmptyState, Input, Pagination, ProductCard, Select, statusTone } from '../components/ui';
import { useAddToCart } from './shop';
import { Product } from '../lib/types';

function AuthShell({ title, children }: { title: string; children: React.ReactNode }) {
  return <div className="mx-auto max-w-md"><Card className="p-8">
    <h1 className="mb-1 text-center text-2xl font-black">Sam<span className="text-brand-600">Mart</span></h1>
    <p className="mb-6 text-center text-sm text-zinc-500">{title}</p>{children}</Card></div>;
}
export function LoginPage() {
  const { login } = useAuth(); const navigate = useNavigate();
  const [email, setEmail] = useState('customer@sammart.test'); const [password, setPassword] = useState('password');
  const [error, setError] = useState(''); const [busy, setBusy] = useState(false);
  const submit = async (e: FormEvent) => { e.preventDefault(); setBusy(true); setError('');
    try { const u = await login(email, password); navigate(u.role === 'admin' ? '/admin' : '/'); }
    catch (err) { setError(apiError(err)); } finally { setBusy(false); } };
  return <AuthShell title="Welcome back">
    <form onSubmit={submit} className="space-y-4">
      <Input label="Email" type="email" required value={email} onChange={(e) => setEmail(e.target.value)} />
      <Input label="Password" type="password" required value={password} onChange={(e) => setPassword(e.target.value)} />
      {error && <p className="rounded-xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-700 dark:bg-red-500/10">{error}</p>}
      <Button type="submit" className="w-full py-3" disabled={busy}>{busy ? 'Logging in...' : 'Login'}</Button>
      <p className="text-center text-sm"><Link to="/forgot-password" className="font-bold text-brand-600">Forgot password?</Link></p>
      <p className="text-center text-sm text-zinc-500">Demo admin: admin@sammart.test / password</p>
      <p className="text-center text-sm">New here? <Link to="/register" className="font-bold text-brand-600">Create account</Link></p>
    </form></AuthShell>;
}
export function RegisterPage() {
  const { register } = useAuth(); const navigate = useNavigate();
  const [form, setForm] = useState({ name: '', email: '', password: '', confirm: '' });
  const [error, setError] = useState(''); const [busy, setBusy] = useState(false);
  const set = (k: string) => (e: React.ChangeEvent<HTMLInputElement>) => setForm({ ...form, [k]: e.target.value });
  const submit = async (e: FormEvent) => { e.preventDefault(); setBusy(true); setError('');
    try { await register(form.name, form.email, form.password, form.confirm); navigate('/'); }
    catch (err) { setError(apiError(err)); } finally { setBusy(false); } };
  return <AuthShell title="Create your account">
    <form onSubmit={submit} className="space-y-4">
      <Input label="Name" required value={form.name} onChange={set('name')} />
      <Input label="Email" type="email" required value={form.email} onChange={set('email')} />
      <Input label="Password" type="password" required minLength={8} value={form.password} onChange={set('password')} />
      <Input label="Confirm Password" type="password" required value={form.confirm} onChange={set('confirm')} />
      {error && <p className="rounded-xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-700 dark:bg-red-500/10">{error}</p>}
      <Button type="submit" className="w-full py-3" disabled={busy}>{busy ? 'Creating...' : 'Register'}</Button>
      <p className="text-center text-sm">Already have an account? <Link to="/login" className="font-bold text-brand-600">Login</Link></p>
    </form></AuthShell>;
}

export function ForgotPasswordPage() {
  const [email, setEmail] = useState('');
  const [message, setMessage] = useState(''); const [error, setError] = useState(''); const [busy, setBusy] = useState(false);
  const submit = async (e: FormEvent) => { e.preventDefault(); setBusy(true); setError(''); setMessage('');
    try { const r = await api.post('/forgot-password', { email }); setMessage(r.data.message); }
    catch (err) { setError(apiError(err)); } finally { setBusy(false); } };
  return <AuthShell title="Reset your password">
    <form onSubmit={submit} className="space-y-4">
      <Input label="Email" type="email" required value={email} onChange={(e) => setEmail(e.target.value)} />
      {message && <p className="rounded-xl bg-brand-50 px-4 py-3 text-sm font-semibold text-brand-700 dark:bg-brand-700/20 dark:text-brand-100">{message}</p>}
      {error && <p className="rounded-xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-700 dark:bg-red-500/10">{error}</p>}
      <Button type="submit" className="w-full py-3" disabled={busy}>{busy ? 'Sending...' : 'Send reset link'}</Button>
      <p className="text-center text-sm">Remembered it? <Link to="/login" className="font-bold text-brand-600">Login</Link></p>
    </form></AuthShell>;
}
export function ResetPasswordPage() {
  const [params] = useSearchParams(); const navigate = useNavigate();
  const [form, setForm] = useState({ email: params.get('email') ?? '', password: '', confirm: '' });
  const [error, setError] = useState(''); const [busy, setBusy] = useState(false);
  const set = (k: string) => (e: React.ChangeEvent<HTMLInputElement>) => setForm({ ...form, [k]: e.target.value });
  const submit = async (e: FormEvent) => { e.preventDefault(); setBusy(true); setError('');
    try { await api.post('/reset-password', { token: params.get('token') ?? '', email: form.email, password: form.password, password_confirmation: form.confirm }); navigate('/login'); }
    catch (err) { setError(apiError(err)); } finally { setBusy(false); } };
  return <AuthShell title="Choose a new password">
    <form onSubmit={submit} className="space-y-4">
      <Input label="Email" type="email" required value={form.email} onChange={set('email')} />
      <Input label="New Password" type="password" required minLength={8} value={form.password} onChange={set('password')} />
      <Input label="Confirm Password" type="password" required value={form.confirm} onChange={set('confirm')} />
      {error && <p className="rounded-xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-700 dark:bg-red-500/10">{error}</p>}
      <Button type="submit" className="w-full py-3" disabled={busy}>{busy ? 'Resetting...' : 'Reset password'}</Button>
      <p className="text-center text-sm">Link expired? <Link to="/forgot-password" className="font-bold text-brand-600">Request a new one</Link></p>
    </form></AuthShell>;
}

export function CartPage() {
  const { money } = useShop();
  const qc = useQueryClient(); const navigate = useNavigate();
  const [coupon, setCoupon] = useState(''); const [summary, setSummary] = useState<CartSummary | null>(null);
  const [message, setMessage] = useState('');
  const cart = useQuery({ queryKey: ['cart'], queryFn: async () => (await api.get('/cart')).data.data as { items: CartItem[]; summary: CartSummary } });
  const refresh = () => { qc.invalidateQueries({ queryKey: ['cart'] }); setSummary(null); };
  const update = useMutation({ mutationFn: (d: { id: number; quantity: number }) => api.patch(`/cart/${d.id}`, { quantity: d.quantity }), onSuccess: refresh, onError: (e) => setMessage(apiError(e)) });
  const remove = useMutation({ mutationFn: (id: number) => api.delete(`/cart/${id}`), onSuccess: refresh, onError: (e) => setMessage(apiError(e)) });
  const applyCoupon = useMutation({ mutationFn: () => api.post('/cart/summary', { coupon_code: coupon }),
    onSuccess: (r) => { setSummary(r.data.data); setMessage('Coupon applied ✓'); }, onError: (e) => setMessage(apiError(e)) });
  if (cart.isLoading) return <p className="text-center text-zinc-500">Loading cart...</p>;
  const items = cart.data?.items ?? [];
  const totals = summary ?? cart.data?.summary;
  if (items.length === 0) return <EmptyState title="Your cart is empty" text="Add some products from the shop." />;
  return (
    <div>
      <h1 className="text-3xl font-black">Shopping Cart</h1>
      {message && <p className="mt-4 rounded-xl bg-brand-50 px-4 py-3 font-semibold text-brand-700 dark:bg-brand-700/20 dark:text-brand-100">{message}</p>}
      <div className="mt-6 grid gap-6 lg:grid-cols-3">
        <div className="space-y-3 lg:col-span-2">
          {items.map((item) => (
            <Card key={item.id} className="flex gap-4 p-4">
              {item.product.image_url && <img src={item.product.image_url} alt={item.product.name} className="h-20 w-20 rounded-xl object-cover" />}
              <div className="flex-1">
                <Link to={`/product/${item.product.slug}`} className="font-bold hover:text-brand-600">{item.product.name}</Link>
                {item.variant && <p className="text-sm text-zinc-500">{item.variant.name}</p>}
                <p className="mt-1 font-bold text-brand-700 dark:text-brand-500">{money(item.unit_price)}</p>
              </div>
              <div className="flex flex-col items-end justify-between">
                <div className="flex items-center gap-2">
                  <Button variant="secondary" aria-label="Decrease quantity" onClick={() => update.mutate({ id: item.id, quantity: Math.max(1, item.quantity - 1) })}>−</Button>
                  <span className="w-6 text-center font-bold">{item.quantity}</span>
                  <Button variant="secondary" aria-label="Increase quantity" onClick={() => update.mutate({ id: item.id, quantity: item.quantity + 1 })}>+</Button>
                </div>
                <p className="font-extrabold">{money(item.line_total)}</p>
                <button onClick={() => remove.mutate(item.id)} className="text-sm font-semibold text-red-600">Remove</button>
              </div>
            </Card>
          ))}
        </div>
        <Card className="h-fit p-6">
          <h2 className="text-lg font-black">Order Summary</h2>
          <div className="mt-4 flex gap-2">
            <Input aria-label="Coupon code" placeholder="Coupon code" value={coupon} onChange={(e) => setCoupon(e.target.value)} />
            <Button variant="secondary" disabled={!coupon || applyCoupon.isPending} onClick={() => applyCoupon.mutate()}>Apply</Button>
          </div>
          <p className="mt-2 text-xs text-zinc-500">Try WELCOME10 or SAMMART200</p>
          {totals && <dl className="mt-5 space-y-2 text-sm">
            <div className="flex justify-between"><dt>Subtotal</dt><dd className="font-semibold">{money(totals.subtotal)}</dd></div>
            <div className="flex justify-between"><dt>Discount</dt><dd className="font-semibold text-brand-600">−{money(totals.discount)}</dd></div>
            <div className="flex justify-between"><dt>Delivery</dt><dd className="font-semibold">{totals.delivery_charge === 0 ? 'FREE' : money(totals.delivery_charge)}</dd></div>
            <div className="flex justify-between border-t border-zinc-200 pt-3 text-base font-black dark:border-zinc-800"><dt>Total</dt><dd>{money(totals.total)}</dd></div>
          </dl>}
          <Button className="mt-6 w-full py-3" onClick={() => navigate(`/checkout${coupon && summary ? `?coupon=${encodeURIComponent(coupon)}` : ''}`)}>Proceed to Checkout</Button>
        </Card>
      </div>
    </div>
  );
}

export function CheckoutPage() {
  const { money } = useShop();
  const { user } = useAuth(); const navigate = useNavigate(); const qc = useQueryClient();
  const coupon = new URLSearchParams(location.search).get('coupon') ?? '';
  const [form, setForm] = useState({ customer_name: user?.name ?? '', customer_phone: '', shipping_address: '', city: 'Dhaka', note: '', payment_method: 'cod' });
  const [error, setError] = useState('');
  const cart = useQuery({ queryKey: ['cart'], queryFn: async () => (await api.get('/cart')).data.data });
  const addresses = useQuery({ queryKey: ['addresses'], queryFn: async () => (await api.get('/addresses')).data.data as Address[] });
  const summary = useQuery({ queryKey: ['summary', coupon], queryFn: async () => (await api.post('/cart/summary', { coupon_code: coupon || undefined })).data.data as CartSummary });
  const place = useMutation({ mutationFn: async () => {
      const r = await api.post('/orders', { ...form, coupon_code: coupon || undefined });
      if (form.payment_method === 'stripe') {
        const pay = await api.post(`/orders/${r.data.data.id}/stripe-checkout`);
        window.location.href = pay.data.data.checkout_url;
        return r;
      }
      return r;
    },
    onSuccess: (r) => { qc.invalidateQueries({ queryKey: ['cart'] }); if (form.payment_method !== 'stripe') navigate(`/orders/${r.data.data.id}`); },
    onError: (e) => setError(apiError(e)) });
  const set = (k: string) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) => setForm({ ...form, [k]: e.target.value });
  if (cart.data && cart.data.items.length === 0) return <Navigate to="/cart" />;
  return (
    <div>
      <h1 className="text-3xl font-black">Checkout</h1>
      <form onSubmit={(e) => { e.preventDefault(); place.mutate(); }} className="mt-6 grid gap-6 lg:grid-cols-3">
        <Card className="space-y-4 p-6 lg:col-span-2">
          <h2 className="text-lg font-black">Delivery Information</h2>
          {addresses.data && addresses.data.length > 0 && (
            <Select label="Saved Address" defaultValue="" onChange={(e) => {
              const a = addresses.data?.find((x) => x.id === Number(e.target.value));
              if (a) setForm({ ...form, customer_name: a.name, customer_phone: a.phone, shipping_address: a.address, city: a.city });
            }}>
              <option value="">Choose a saved address...</option>
              {addresses.data.map((a) => <option key={a.id} value={a.id}>{a.name} — {a.address}, {a.city}{a.is_default ? ' (default)' : ''}</option>)}
            </Select>
          )}
          <div className="grid gap-4 sm:grid-cols-2">
            <Input label="Full Name" required value={form.customer_name} onChange={set('customer_name')} />
            <Input label="Phone" required placeholder="01XXXXXXXXX" value={form.customer_phone} onChange={set('customer_phone')} />
          </div>
          <Input label="Shipping Address" required value={form.shipping_address} onChange={set('shipping_address')} />
          <Input label="City" required value={form.city} onChange={set('city')} />
          <Input label="Note (optional)" value={form.note} onChange={set('note')} />
          <Select label="Payment Method" value={form.payment_method} onChange={set('payment_method')}>
            <option value="cod">Cash on Delivery</option>
            <option value="stripe">Card Payment (Stripe)</option>
          </Select>
          {error && <p className="rounded-xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-700 dark:bg-red-500/10">{error}</p>}
        </Card>
        <Card className="h-fit p-6">
          <h2 className="text-lg font-black">Summary</h2>
          {summary.data && <dl className="mt-4 space-y-2 text-sm">
            <div className="flex justify-between"><dt>Subtotal</dt><dd className="font-semibold">{money(summary.data.subtotal)}</dd></div>
            <div className="flex justify-between"><dt>Discount</dt><dd className="font-semibold text-brand-600">−{money(summary.data.discount)}</dd></div>
            <div className="flex justify-between"><dt>Delivery</dt><dd className="font-semibold">{summary.data.delivery_charge === 0 ? 'FREE' : money(summary.data.delivery_charge)}</dd></div>
            <div className="flex justify-between border-t border-zinc-200 pt-3 text-base font-black dark:border-zinc-800"><dt>Total</dt><dd>{money(summary.data.total)}</dd></div>
          </dl>}
          <Button type="submit" className="mt-6 w-full py-3" disabled={place.isPending}>{place.isPending ? 'Placing order...' : 'Place Order'}</Button>
        </Card>
      </form>
    </div>
  );
}

export function OrdersPage() {
  const { money } = useShop();
  const [page, setPage] = useState(1);
  const orders = useQuery({ queryKey: ['orders', page], queryFn: async () => (await api.get('/orders', { params: { page } })).data.data as Paginated<Order> });
  if (orders.isLoading) return <p className="text-center text-zinc-500">Loading orders...</p>;
  if (!orders.data || orders.data.data.length === 0) return <EmptyState title="No orders yet" text="Your orders will appear here." />;
  return (
    <div>
      <h1 className="text-3xl font-black">My Orders</h1>
      <div className="mt-6 space-y-3">
        {orders.data.data.map((o) => (
          <Link key={o.id} to={`/orders/${o.id}`}><Card className="flex flex-wrap items-center gap-3 p-5 transition hover:border-brand-600">
            <div className="flex-1"><p className="font-black">{o.order_code}</p><p className="text-sm text-zinc-500">{dateTime(o.created_at)} · {o.items?.length ?? 0} items</p></div>
            <Badge tone={statusTone(o.status)}>{o.status_label}</Badge>
            <Badge tone={statusTone(o.payment_status)}>{o.payment_status}</Badge>
            <p className="font-extrabold">{money(o.total)}</p>
          </Card></Link>
        ))}
      </div>
      <Pagination page={orders.data.current_page} lastPage={orders.data.last_page} onPage={setPage} />
    </div>
  );
}

export function OrderDetailsPage() {
  const { money } = useShop();
  const { id } = useParams(); const qc = useQueryClient(); const [message, setMessage] = useState('');
  const order = useQuery({ queryKey: ['order', id], queryFn: async () => (await api.get(`/orders/${id}`)).data.data as Order });
  const cancel = useMutation({ mutationFn: () => api.post(`/orders/${id}/cancel`),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['order', id] }); setMessage('Order cancelled. Stock restored.'); },
    onError: (e) => setMessage(apiError(e)) });
  if (order.isLoading) return <p className="text-center text-zinc-500">Loading order...</p>;
  if (!order.data) return <EmptyState title="Order not found" />;
  const o = order.data;
  const steps = ['pending', 'confirmed', 'processing', 'shipped', 'delivered'];
  const stepIndex = steps.indexOf(o.status);
  return (
    <div className="mx-auto max-w-3xl">
      <div className="flex flex-wrap items-center gap-3">
        <h1 className="text-3xl font-black">{o.order_code}</h1>
        <Badge tone={statusTone(o.status)}>{o.status_label}</Badge>
        <Badge tone={statusTone(o.payment_status)}>{o.payment_method.toUpperCase()} · {o.payment_status}</Badge>
      </div>
      <p className="mt-1 text-sm text-zinc-500">Placed {dateTime(o.created_at)}</p>
      {message && <p className="mt-4 rounded-xl bg-brand-50 px-4 py-3 font-semibold text-brand-700 dark:bg-brand-700/20 dark:text-brand-100">{message}</p>}
      <Card className="mt-6 p-6">
        <h2 className="mb-5 text-lg font-black">Order Timeline</h2>
        {o.status !== 'cancelled' && <div className="flex items-center">
          {steps.map((s, i) => (
            <div key={s} className="flex min-w-0 flex-1 items-center last:flex-none">
              <div className="min-w-0 text-center">
                <div className={`mx-auto flex h-9 w-9 items-center justify-center rounded-full text-sm font-bold ${i <= stepIndex ? 'bg-brand-600 text-white' : 'bg-zinc-200 text-zinc-500 dark:bg-zinc-800'}`}>{i <= stepIndex ? '✓' : i + 1}</div>
                <p className="mt-1 break-words text-[11px] font-semibold capitalize sm:text-xs">{s}</p>
              </div>
              {i < steps.length - 1 && <div className={`mx-1 mb-5 h-1 min-w-2 flex-1 rounded ${i < stepIndex ? 'bg-brand-600' : 'bg-zinc-200 dark:bg-zinc-800'}`} />}
            </div>
          ))}
        </div>}
        {o.status_history && o.status_history.length > 0 && (
          <ol className="mt-6 space-y-0">
            {o.status_history.map((history, i) => (
              <li key={`${history.status}-${history.created_at}-${i}`} className="relative flex gap-3 pb-5 last:pb-0">
                {i < o.status_history!.length - 1 && <span className="absolute left-[7px] top-4 h-full w-0.5 bg-zinc-200 dark:bg-zinc-800" />}
                <span className={`relative mt-1 h-4 w-4 shrink-0 rounded-full border-4 border-white dark:border-zinc-900 ${history.status === 'cancelled' ? 'bg-red-500' : 'bg-brand-600'}`} />
                <div className="min-w-0">
                  <p className="font-bold">{history.status === 'pending' ? 'Order Placed' : history.status_label}</p>
                  <p className="text-sm text-zinc-500">{dateTime(history.created_at)}</p>
                </div>
              </li>
            ))}
          </ol>
        )}
      </Card>
      <Card className="mt-6 p-6">
        <h2 className="mb-4 text-lg font-black">Items</h2>
        {o.items?.map((item) => (
          <div key={item.id} className="flex justify-between border-b border-zinc-100 py-3 last:border-0 dark:border-zinc-800">
            <div><p className="font-semibold">{item.product_name}</p><p className="text-sm text-zinc-500">{item.variant_name ?? ''} {money(item.price)} × {item.quantity}</p></div>
            <p className="font-bold">{money(item.line_total)}</p>
          </div>
        ))}
        <dl className="mt-4 space-y-2 text-sm">
          <div className="flex justify-between"><dt>Subtotal</dt><dd>{money(o.subtotal)}</dd></div>
          <div className="flex justify-between"><dt>Discount {o.coupon_code ? `(${o.coupon_code})` : ''}</dt><dd>−{money(o.discount)}</dd></div>
          <div className="flex justify-between"><dt>Delivery</dt><dd>{o.delivery_charge === 0 ? 'FREE' : money(o.delivery_charge)}</dd></div>
          <div className="flex justify-between border-t border-zinc-200 pt-3 text-base font-black dark:border-zinc-800"><dt>Total</dt><dd>{money(o.total)}</dd></div>
        </dl>
      </Card>
      <Card className="mt-6 p-6">
        <h2 className="mb-2 text-lg font-black">Delivery Address</h2>
        <p className="font-semibold">{o.customer_name} · {o.customer_phone}</p>
        <p className="text-zinc-600 dark:text-zinc-300">{o.shipping_address}, {o.city}</p>
      </Card>
      <div className="mt-6 flex flex-wrap gap-3">
        {o.status !== 'cancelled' && <Button variant="secondary" onClick={() => downloadFile(`/orders/${o.id}/invoice`, `invoice-${o.order_code}.pdf`).catch((e) => setMessage(apiError(e)))}>⬇ Download Invoice PDF</Button>}
        {['pending', 'confirmed'].includes(o.status) && (
          <Button variant="danger" disabled={cancel.isPending} onClick={() => cancel.mutate()}>Cancel Order</Button>
        )}
      </div>
    </div>
  );
}

export function WishlistPage() {
  const { add, message } = useAddToCart();
  const wishlist = useQuery({ queryKey: ['wishlist'], queryFn: async () => (await api.get('/wishlist')).data.data });
  if (wishlist.isLoading) return <p className="text-center text-zinc-500">Loading wishlist...</p>;
  if (!wishlist.data || wishlist.data.length === 0) return <EmptyState title="Wishlist is empty" text="Tap ♥ Wishlist on any product to save it here." />;
  return (
    <div>
      <h1 className="text-3xl font-black">My Wishlist</h1>
      {message && <p className="mt-4 rounded-xl bg-brand-50 px-4 py-3 font-semibold text-brand-700 dark:bg-brand-700/20 dark:text-brand-100">{message}</p>}
      <div className="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
        {wishlist.data.map((p: Product) => <ProductCard key={p.id} product={p} onAdd={(x) => add(x)} />)}
      </div>
    </div>
  );
}

export function PaymentResultPage({ success }: { success: boolean }) {
  const orderId = new URLSearchParams(location.search).get('order');
  return (
    <div className="mx-auto max-w-md text-center">
      <p className="text-6xl" aria-hidden>{success ? '✅' : '↩️'}</p>
      <h1 className="mt-4 text-3xl font-black">{success ? 'Payment Processing' : 'Payment Cancelled'}</h1>
      <p className="mt-2 text-zinc-500">{success
        ? 'We are confirming your payment securely. Your order will show Paid once confirmation arrives.'
        : 'No charge was made. Your order is saved — you can pay later or choose Cash on Delivery.'}</p>
      <div className="mt-6 flex justify-center gap-3">
        {orderId && <Link to={`/orders/${orderId}`}><Button>View Order</Button></Link>}
        <Link to="/shop"><Button variant="secondary">Continue Shopping</Button></Link>
      </div>
    </div>
  );
}

export function AddressesPage() {
  const qc = useQueryClient();
  const [form, setForm] = useState({ name: '', phone: '', address: '', city: 'Dhaka', is_default: false });
  const [editingId, setEditingId] = useState<number | null>(null);
  const [message, setMessage] = useState('');
  const addresses = useQuery({ queryKey: ['addresses'], queryFn: async () => (await api.get('/addresses')).data.data as Address[] });
  const refresh = () => qc.invalidateQueries({ queryKey: ['addresses'] });
  const resetForm = () => { setEditingId(null); setForm({ name: '', phone: '', address: '', city: 'Dhaka', is_default: false }); };
  const save = useMutation({ mutationFn: () => editingId ? api.patch(`/addresses/${editingId}`, form) : api.post('/addresses', form),
    onSuccess: () => { setMessage(editingId ? 'Address updated ✓' : 'Address saved ✓'); resetForm(); refresh(); },
    onError: (e) => setMessage(apiError(e)) });
  const remove = useMutation({ mutationFn: (id: number) => api.delete(`/addresses/${id}`),
    onSuccess: refresh, onError: (e) => setMessage(apiError(e)) });
  const set = (k: string) => (e: React.ChangeEvent<HTMLInputElement>) =>
    setForm({ ...form, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value });
  return (
    <div className="mx-auto max-w-3xl">
      <h1 className="text-3xl font-black">My Addresses</h1>
      <p className="mt-1 text-sm text-zinc-500">Saved addresses can be picked at checkout.</p>
      {message && <p className="mt-4 rounded-xl bg-brand-50 px-4 py-3 font-semibold text-brand-700 dark:bg-brand-700/20 dark:text-brand-100">{message}</p>}
      <form onSubmit={(e) => { e.preventDefault(); save.mutate(); }}>
        <Card className="mt-6 space-y-4 p-6">
          <h2 className="text-lg font-black">{editingId ? 'Edit Address' : 'Add Address'}</h2>
          <div className="grid gap-4 sm:grid-cols-2">
            <Input label="Full Name" required value={form.name} onChange={set('name')} />
            <Input label="Phone" required placeholder="01XXXXXXXXX" value={form.phone} onChange={set('phone')} />
          </div>
          <Input label="Address" required value={form.address} onChange={set('address')} />
          <Input label="City" required value={form.city} onChange={set('city')} />
          <label className="flex items-center gap-2 text-sm font-semibold">
            <input type="checkbox" checked={form.is_default} onChange={set('is_default')} className="h-4 w-4 accent-emerald-600" /> Make this my default address</label>
          <div className="flex flex-wrap gap-3"><Button type="submit" className="flex-1 py-3" disabled={save.isPending}>{save.isPending ? 'Saving...' : editingId ? 'Update Address' : 'Save Address'}</Button>{editingId && <Button type="button" variant="secondary" className="py-3" onClick={resetForm}>Cancel Edit</Button>}</div>
        </Card>
      </form>
      <div className="mt-6 space-y-3">
        {addresses.isLoading ? <p className="text-center text-zinc-500">Loading addresses...</p>
          : !addresses.data || addresses.data.length === 0
            ? <EmptyState title="No saved addresses" text="Add one above to use it at checkout." />
            : addresses.data.map((a) => (
              <Card key={a.id} className="flex flex-wrap items-center gap-3 p-5">
                <div className="flex-1">
                  <p className="font-black">{a.name} <span className="font-normal text-zinc-500">· {a.phone}</span></p>
                  <p className="text-sm text-zinc-500">{a.address}, {a.city}</p>
                </div>
                {a.is_default && <Badge tone="green">Default</Badge>}
                <Button variant="secondary" onClick={() => { setEditingId(a.id); setForm({ name: a.name, phone: a.phone, address: a.address, city: a.city, is_default: a.is_default }); window.scrollTo({ top: 0, behavior: 'smooth' }); }}>Edit</Button>
                <Button variant="danger" onClick={() => remove.mutate(a.id)}>Delete</Button>
              </Card>
            ))}
      </div>
    </div>
  );
}
