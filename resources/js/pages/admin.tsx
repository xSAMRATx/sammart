import { FormEvent, useState } from 'react';
import { Link, NavLink, Outlet } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, apiError, downloadFile } from '../lib/api';
import { dateTime } from '../lib/format';
import { useShop } from '../lib/shop';
import { Category, Order, Paginated, Product, Variant } from '../lib/types';
import { Badge, Button, Card, EmptyState, Input, Modal, Pagination, Select, statusTone } from '../components/ui';

export function AdminLayout() {
  const cls = ({ isActive }: { isActive: boolean }) =>
    `block rounded-xl px-4 py-2.5 text-sm font-semibold ${isActive ? 'bg-brand-600 text-white' : 'hover:bg-zinc-100 dark:hover:bg-zinc-800'}`;
  return (
    <div className="grid gap-6 md:grid-cols-[220px_1fr]">
      <aside><Card className="space-y-1 p-3">
        <NavLink to="/admin" end className={cls}>Dashboard</NavLink>
        <NavLink to="/admin/products" className={cls}>Products</NavLink>
        <NavLink to="/admin/orders" className={cls}>Orders</NavLink>
        <NavLink to="/admin/analytics" className={cls}>Analytics</NavLink>
        <NavLink to="/admin/categories" className={cls}>Categories</NavLink>
        <NavLink to="/admin/coupons" className={cls}>Coupons</NavLink>
        <NavLink to="/admin/customers" className={cls}>Customers</NavLink>
        <NavLink to="/admin/settings" className={cls}>Settings</NavLink>
      </Card></aside>
      <div><Outlet /></div>
    </div>
  );
}

export function AdminDashboard() {
  const { money } = useShop();
  const dash = useQuery({ queryKey: ['admin-dashboard'], queryFn: async () => (await api.get('/admin/dashboard')).data.data });
  if (dash.isLoading) return <p className="text-zinc-500">Loading dashboard...</p>;
  if (!dash.data) return <EmptyState title="Could not load dashboard" />;
  const s = dash.data.stats;
  const cards = [
    ['Revenue (Paid)', money(s.revenue)], ['Total Orders', s.orders], ['Pending Orders', s.pending_orders],
    ['Products', s.products], ['Customers', s.customers], ['Low Stock', s.low_stock],
  ];
  return (
    <div className="space-y-6">
      <h1 className="text-3xl font-black">Admin Dashboard</h1>
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-3">
        {cards.map(([label, value]) => <Card key={label as string} className="p-5"><p className="text-sm text-zinc-500">{label}</p><p className="mt-1 text-2xl font-black">{value}</p></Card>)}
      </div>
      <Card className="p-6">
        <h2 className="mb-4 text-lg font-black">Recent Orders</h2>
        {dash.data.recent_orders.length === 0 ? <p className="text-sm text-zinc-500">No orders yet.</p> :
          dash.data.recent_orders.map((o: Order) => (
            <div key={o.id} className="flex flex-wrap items-center gap-3 border-b border-zinc-100 py-3 last:border-0 dark:border-zinc-800">
              <div className="flex-1"><p className="font-bold">{o.order_code}</p><p className="text-sm text-zinc-500">{o.customer?.name} · {dateTime(o.created_at)}</p></div>
              <Badge tone={statusTone(o.status)}>{o.status_label}</Badge><p className="font-extrabold">{money(o.total)}</p>
            </div>))}
      </Card>
      {dash.data.low_stock_products.length > 0 && <Card className="p-6">
        <h2 className="mb-4 text-lg font-black">Low Stock</h2>
        {dash.data.low_stock_products.map((p: Product) => (
          <div key={p.id} className="flex justify-between py-2"><span className="font-semibold">{p.name}</span><Badge tone="amber">{p.stock} left</Badge></div>
        ))}
      </Card>}
    </div>
  );
}

const emptyProduct = { category_id: '', name: '', description: '', price: '', compare_price: '', stock: '10', image_url: '', is_featured: false, is_active: true };

export function AdminProducts() {
  const { money } = useShop();
  const qc = useQueryClient();
  const [page, setPage] = useState(1); const [search, setSearch] = useState('');
  const [open, setOpen] = useState(false); const [editing, setEditing] = useState<Product | null>(null);
  const [variantProduct, setVariantProduct] = useState<Product | null>(null);
  const [form, setForm] = useState(emptyProduct); const [message, setMessage] = useState('');
  const products = useQuery({ queryKey: ['admin-products', page, search],
    queryFn: async () => (await api.get('/admin/products', { params: { page, search: search || undefined } })).data.data as Paginated<Product> });
  const categories = useQuery({ queryKey: ['categories'], queryFn: async () => (await api.get('/categories')).data.data as Category[] });
  const save = useMutation({
    mutationFn: () => {
      const payload = { ...form, category_id: Number(form.category_id), price: Number(form.price),
        compare_price: form.compare_price ? Number(form.compare_price) : null, stock: Number(form.stock),
        image_url: form.image_url || null };
      return editing ? api.patch(`/admin/products/${editing.id}`, payload) : api.post('/admin/products', payload);
    },
    onSuccess: () => { setOpen(false); setMessage('Product saved ✓'); qc.invalidateQueries({ queryKey: ['admin-products'] }); },
    onError: (e) => setMessage(apiError(e)),
  });
  const remove = useMutation({ mutationFn: (id: number) => api.delete(`/admin/products/${id}`),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['admin-products'] }), onError: (e) => setMessage(apiError(e)) });
  const openNew = () => { setEditing(null); setForm({ ...emptyProduct, category_id: String(categories.data?.[0]?.id ?? '') }); setOpen(true); };
  const openEdit = (p: Product) => { setEditing(p); setForm({ category_id: String(p.category?.id ?? ''), name: p.name, description: p.description ?? '',
    price: String(p.price), compare_price: p.compare_price ? String(p.compare_price) : '', stock: String(p.stock),
    image_url: p.image_url ?? '', is_featured: p.is_featured, is_active: p.is_active ?? true }); setOpen(true); };
  const set = (k: string) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) =>
    setForm({ ...form, [k]: e.target.type === 'checkbox' ? (e.target as HTMLInputElement).checked : e.target.value });
  return (
    <div>
      <div className="flex flex-wrap items-center gap-3">
        <h1 className="flex-1 text-3xl font-black">Products</h1>
        <Input aria-label="Search products" placeholder="Search..." value={search} onChange={(e) => { setSearch(e.target.value); setPage(1); }} className="w-56" />
        <Button onClick={openNew}>+ New Product</Button>
      </div>
      {message && <p className="mt-4 rounded-xl bg-brand-50 px-4 py-3 font-semibold text-brand-700 dark:bg-brand-700/20 dark:text-brand-100">{message}</p>}
      <Card className="mt-6 overflow-x-auto">
        <table className="w-full min-w-[640px] text-left text-sm">
          <thead><tr className="border-b border-zinc-200 text-zinc-500 dark:border-zinc-800">
            <th className="p-4">Product</th><th className="p-4">Category</th><th className="p-4">Price</th><th className="p-4">Stock</th><th className="p-4">Actions</th></tr></thead>
          <tbody>{products.data?.data.map((p) => (
            <tr key={p.id} className="border-b border-zinc-100 last:border-0 dark:border-zinc-800">
              <td className="p-4"><div className="flex items-center gap-3">
                {p.image_url && <img src={p.image_url} alt="" className="h-11 w-11 rounded-lg object-cover" />}
                <span className="font-bold">{p.name}</span>{p.is_featured && <Badge tone="green">Featured</Badge>}{p.is_active === false && <Badge tone="red">Inactive</Badge>}</div></td>
              <td className="p-4">{p.category?.name}</td><td className="p-4 font-semibold">{money(p.price)}</td>
              <td className="p-4">{p.stock <= 5 ? <Badge tone="amber">{p.stock}</Badge> : p.stock}</td>
              <td className="p-4"><div className="flex gap-2">
                <Button variant="secondary" onClick={() => openEdit(p)}>Edit</Button>
                <Button variant="secondary" onClick={() => setVariantProduct(p)}>Variants{p.variants?.length ? ` (${p.variants.length})` : ''}</Button>
                <Button variant="danger" onClick={() => { if (confirm(`Delete ${p.name}?`)) remove.mutate(p.id); }}>Delete</Button>
              </div></td>
            </tr>))}</tbody>
        </table>
        {products.data && products.data.data.length === 0 && <p className="p-6 text-center text-zinc-500">No products found.</p>}
      </Card>
      {products.data && <Pagination page={products.data.current_page} lastPage={products.data.last_page} onPage={setPage} />}
      <Modal open={open} title={editing ? 'Edit Product' : 'New Product'} onClose={() => setOpen(false)}>
        <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate(); }} className="space-y-4">
          <Input label="Name" required value={form.name} onChange={set('name')} />
          <Select label="Category" required value={form.category_id} onChange={set('category_id')}>
            <option value="">Select category</option>
            {categories.data?.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
          </Select>
          <Input label="Description" value={form.description} onChange={set('description')} />
          <div className="grid grid-cols-3 gap-3">
            <Input label="Price" type="number" min={0} step="0.01" required value={form.price} onChange={set('price')} />
            <Input label="Compare Price" type="number" min={0} step="0.01" value={form.compare_price} onChange={set('compare_price')} />
            <Input label="Stock" type="number" min={0} required value={form.stock} onChange={set('stock')} />
          </div>
          <Input label="Image URL" type="url" value={form.image_url} onChange={set('image_url')} />
          <div className="flex gap-6">
            <label className="flex items-center gap-2 text-sm font-semibold">
              <input type="checkbox" checked={form.is_featured} onChange={set('is_featured')} className="h-4 w-4 accent-emerald-600" /> Featured product</label>
            <label className="flex items-center gap-2 text-sm font-semibold">
              <input type="checkbox" checked={form.is_active} onChange={set('is_active')} className="h-4 w-4 accent-emerald-600" /> Active (visible in shop)</label>
          </div>
          <Button type="submit" className="w-full py-3" disabled={save.isPending}>{save.isPending ? 'Saving...' : 'Save Product'}</Button>
        </form>
      </Modal>
      {variantProduct && <VariantManager product={products.data?.data.find((p) => p.id === variantProduct.id) ?? variantProduct} onClose={() => setVariantProduct(null)} />}
    </div>
  );
}

function VariantManager({ product, onClose }: { product: Product; onClose: () => void }) {
  const { money } = useShop();
  const qc = useQueryClient();
  const [form, setForm] = useState({ name: '', price: String(product.price), stock: '10' });
  const [editing, setEditing] = useState<Variant | null>(null);
  const [message, setMessage] = useState('');
  const refresh = () => qc.invalidateQueries({ queryKey: ['admin-products'] });
  const save = useMutation({
    mutationFn: () => {
      const payload = { name: form.name, price: Number(form.price), stock: Number(form.stock) };
      return editing
        ? api.patch(`/admin/products/${product.id}/variants/${editing.id}`, payload)
        : api.post(`/admin/products/${product.id}/variants`, payload);
    },
    onSuccess: () => { setEditing(null); setForm({ name: '', price: String(product.price), stock: '10' }); setMessage('Variant saved ✓'); refresh(); },
    onError: (e) => setMessage(apiError(e)),
  });
  const remove = useMutation({ mutationFn: (id: number) => api.delete(`/admin/products/${product.id}/variants/${id}`),
    onSuccess: refresh, onError: (e) => setMessage(apiError(e)) });
  const startEdit = (v: Variant) => { setEditing(v); setForm({ name: v.name, price: String(v.price), stock: String(v.stock) }); };
  return (
    <Modal open title={`Variants — ${product.name}`} onClose={onClose}>
      <div className="space-y-4">
        {message && <p className="rounded-xl bg-brand-50 px-4 py-3 font-semibold text-brand-700 dark:bg-brand-700/20 dark:text-brand-100">{message}</p>}
        {(product.variants?.length ?? 0) === 0
          ? <p className="text-sm text-zinc-500">No variants yet. Add size/color options below — customers pick one on the product page.</p>
          : product.variants!.map((v) => (
            <div key={v.id} className="flex flex-wrap items-center gap-2 border-b border-zinc-100 pb-3 last:border-0 dark:border-zinc-800">
              <p className="flex-1 font-bold">{v.name} <span className="font-normal text-zinc-500">· {money(v.price)} · {v.stock} in stock</span></p>
              <Button variant="secondary" onClick={() => startEdit(v)}>Edit</Button>
              <Button variant="danger" onClick={() => { if (confirm(`Delete variant ${v.name}?`)) remove.mutate(v.id); }}>Delete</Button>
            </div>))}
        <form onSubmit={(e: FormEvent) => { e.preventDefault(); save.mutate(); }} className="space-y-3">
          <Input label="Variant name (e.g. Large, Red)" required value={form.name}
            onChange={(e) => setForm({ ...form, name: e.target.value })} />
          <div className="grid grid-cols-2 gap-3">
            <Input label="Price" type="number" min={0} step="0.01" required value={form.price}
              onChange={(e) => setForm({ ...form, price: e.target.value })} />
            <Input label="Stock" type="number" min={0} required value={form.stock}
              onChange={(e) => setForm({ ...form, stock: e.target.value })} />
          </div>
          <div className="flex gap-2">
            <Button type="submit" className="flex-1" disabled={save.isPending}>{editing ? 'Save Variant' : 'Add Variant'}</Button>
            {editing && <Button variant="secondary" onClick={() => { setEditing(null); setForm({ name: '', price: String(product.price), stock: '10' }); }}>Cancel edit</Button>}
          </div>
        </form>
      </div>
    </Modal>
  );
}

export function AdminOrders() {
  const { money } = useShop();
  const qc = useQueryClient();
  const [page, setPage] = useState(1); const [status, setStatus] = useState('');
  const [message, setMessage] = useState('');
  const orders = useQuery({ queryKey: ['admin-orders', page, status],
    queryFn: async () => (await api.get('/admin/orders', { params: { page, status: status || undefined } })).data.data as Paginated<Order> });
  const update = useMutation({
    mutationFn: (d: { id: number; status: string; payment_status?: string }) => api.patch(`/admin/orders/${d.id}/status`, d),
    onSuccess: () => { setMessage('Order updated ✓'); qc.invalidateQueries({ queryKey: ['admin-orders'] }); },
    onError: (e) => setMessage(apiError(e)),
  });
  return (
    <div>
      <div className="flex flex-wrap items-center gap-3">
        <h1 className="flex-1 text-3xl font-black">Orders</h1>
        <Select aria-label="Filter by status" value={status} onChange={(e) => { setStatus(e.target.value); setPage(1); }} className="w-48">
          <option value="">All Statuses</option>
          {['pending','confirmed','processing','shipped','delivered','cancelled'].map((s) => <option key={s} value={s}>{s}</option>)}
        </Select>
      </div>
      {message && <p className="mt-4 rounded-xl bg-brand-50 px-4 py-3 font-semibold text-brand-700 dark:bg-brand-700/20 dark:text-brand-100">{message}</p>}
      <div className="mt-6 space-y-3">
        {orders.data?.data.map((o) => (
          <Card key={o.id} className="p-5">
            <div className="flex flex-wrap items-center gap-3">
              <div className="flex-1">
                <p className="font-black">{o.order_code} <span className="font-normal text-zinc-500">· {o.customer?.name} ({o.customer_phone})</span></p>
                <p className="text-sm text-zinc-500">{dateTime(o.created_at)} · {o.shipping_address}, {o.city}</p>
                <p className="mt-1 text-sm">{o.items?.map((i) => `${i.product_name} ×${i.quantity}`).join(', ')}</p>
              </div>
              <Badge tone={statusTone(o.payment_status)}>{o.payment_method.toUpperCase()} · {o.payment_status}</Badge>
              <p className="font-extrabold">{money(o.total)}</p>
            </div>
            <div className="mt-4 flex flex-wrap gap-2">
              <Select aria-label="Order status" value={o.status} onChange={(e) => update.mutate({ id: o.id, status: e.target.value })} className="w-44">
                {['pending','confirmed','processing','shipped','delivered','cancelled'].map((s) => <option key={s} value={s}>{s}</option>)}
              </Select>
              {(o.payment_status === 'pending' || o.payment_status === 'failed') && <Button variant="secondary" onClick={() => update.mutate({ id: o.id, status: o.status, payment_status: 'paid' })}>Mark Paid</Button>}
              {o.payment_status === 'paid' && o.status !== 'cancelled' && <Button variant="danger" disabled={update.isPending}
                onClick={() => { if (confirm(`Refund ${money(o.total)} for ${o.order_code}? Card payments are refunded at Stripe first.`)) update.mutate({ id: o.id, status: o.status, payment_status: 'refunded' }); }}>Refund</Button>}
              <Link to={`/orders/${o.id}`}><Button variant="ghost">View</Button></Link>
              {o.status !== 'cancelled' && <Button variant="secondary" onClick={() => downloadFile(`/orders/${o.id}/invoice`, `invoice-${o.order_code}.pdf`).catch((e) => setMessage(apiError(e)))}>Invoice PDF</Button>}
            </div>
          </Card>
        ))}
        {orders.data && orders.data.data.length === 0 && <EmptyState title="No orders" />}
      </div>
      {orders.data && <Pagination page={orders.data.current_page} lastPage={orders.data.last_page} onPage={setPage} />}
    </div>
  );
}

export function AdminCustomers() {
  const [page, setPage] = useState(1);
  const customers = useQuery({ queryKey: ['admin-customers', page],
    queryFn: async () => (await api.get('/admin/customers', { params: { page } })).data.data });
  const rows = customers.data?.data ?? [];
  return (
    <div>
      <h1 className="text-3xl font-black">Customers</h1>
      <Card className="mt-6 overflow-x-auto">
        <table className="w-full min-w-[560px] text-left text-sm">
          <thead><tr className="border-b border-zinc-200 text-zinc-500 dark:border-zinc-800">
            <th className="p-4">Name</th><th className="p-4">Email</th><th className="p-4">Orders</th><th className="p-4">Joined</th></tr></thead>
          <tbody>{rows.map((c: { id: number; name: string; email: string; orders_count: number; created_at: string }) => (
            <tr key={c.id} className="border-b border-zinc-100 last:border-0 dark:border-zinc-800">
              <td className="p-4 font-bold">{c.name}</td><td className="p-4">{c.email}</td>
              <td className="p-4">{c.orders_count}</td><td className="p-4">{dateTime(c.created_at)}</td></tr>
          ))}</tbody>
        </table>
        {rows.length === 0 && <p className="p-6 text-center text-zinc-500">No customers yet.</p>}
      </Card>
      {customers.data && <Pagination page={customers.data.current_page} lastPage={customers.data.last_page} onPage={setPage} />}
    </div>
  );
}

export function AdminSettings() {
  const qc = useQueryClient();
  const [form, setForm] = useState<Record<string, string>>({});
  const [message, setMessage] = useState('');
  const settings = useQuery({ queryKey: ['admin-settings'],
    queryFn: async () => { const d = (await api.get('/admin/settings')).data.data; setForm(d); return d; } });
  const save = useMutation({ mutationFn: () => api.patch('/admin/settings', form),
    onSuccess: () => { setMessage('Settings saved ✓'); qc.invalidateQueries({ queryKey: ['home'] }); },
    onError: (e) => setMessage(apiError(e)) });
  const field = (key: string, label: string, type = 'text') => (
    <Input label={label} type={type} value={form[key] ?? ''} onChange={(e) => setForm({ ...form, [key]: e.target.value })} />
  );
  if (settings.isLoading) return <p className="text-zinc-500">Loading settings...</p>;
  return (
    <div className="max-w-xl">
      <h1 className="text-3xl font-black">Shop Settings</h1>
      <p className="mt-1 text-sm text-zinc-500">Center of truth: currency and delivery rules come from here, never hardcoded.</p>
      {message && <p className="mt-4 rounded-xl bg-brand-50 px-4 py-3 font-semibold text-brand-700 dark:bg-brand-700/20 dark:text-brand-100">{message}</p>}
      <Card className="mt-6 space-y-4 p-6">
        {field('shop_name', 'Shop Name')}
        <div className="grid grid-cols-2 gap-4">{field('currency_code', 'Currency Code')}{field('currency_symbol', 'Currency Symbol')}</div>
        <div className="grid grid-cols-2 gap-4">{field('delivery_charge', 'Delivery Charge', 'number')}{field('free_delivery_above', 'Free Delivery Above', 'number')}</div>
        <Button className="w-full py-3" disabled={save.isPending} onClick={() => save.mutate()}>Save Settings</Button>
      </Card>
    </div>
  );
}

export function AdminAnalytics() {
  const { money } = useShop();
  const q = useQuery({ queryKey: ['admin-analytics'], queryFn: async () => (await api.get('/admin/analytics')).data.data });
  if (q.isLoading) return <p className="text-zinc-500">Loading analytics...</p>;
  if (!q.data) return <EmptyState title="Could not load analytics" />;
  const max = Math.max(1, ...q.data.daily_sales.map((d: { total: number }) => d.total));
  return (
    <div className="space-y-6">
      <h1 className="text-3xl font-black">Analytics</h1>
      <Card className="p-6">
        <h2 className="mb-5 text-lg font-black">Paid Sales — Last 7 Days</h2>
        <div className="flex h-44 items-end gap-2" role="img" aria-label="Bar chart of paid sales for the last seven days">
          {q.data.daily_sales.map((d: { day: string; total: number; orders: number }) => (
            <div key={d.day} className="flex flex-1 flex-col items-center gap-2">
              <span className="text-xs font-bold">{d.total > 0 ? money(d.total) : ''}</span>
              <svg className="h-[120px] w-full" viewBox="0 0 100 120" preserveAspectRatio="none" aria-hidden="true"><rect x="0" y={120 - Math.max(4, (d.total / max) * 120)} width="100" height={Math.max(4, (d.total / max) * 120)} rx="8" className="fill-brand-600" /></svg>
              <span className="text-xs text-zinc-500">{d.day.slice(5)}</span>
            </div>
          ))}
        </div>
      </Card>
      <div className="grid gap-6 lg:grid-cols-2">
        <Card className="p-6">
          <h2 className="mb-4 text-lg font-black">Top Products</h2>
          {q.data.top_products.length === 0 ? <p className="text-sm text-zinc-500">No sales yet.</p> :
            q.data.top_products.map((p: { product_name: string; sold: number; revenue: number }) => (
              <div key={p.product_name} className="flex justify-between border-b border-zinc-100 py-2.5 last:border-0 dark:border-zinc-800">
                <span className="font-semibold">{p.product_name}</span>
                <span className="text-sm text-zinc-500">{p.sold} sold · <b className="text-zinc-800 dark:text-zinc-100">{money(Number(p.revenue))}</b></span>
              </div>))}
        </Card>
        <Card className="p-6">
          <h2 className="mb-4 text-lg font-black">Orders by Status</h2>
          {q.data.orders_by_status.map((r: { status: string; count: number }) => (
            <div key={r.status} className="flex justify-between py-2"><Badge tone={statusTone(r.status)}>{r.status}</Badge><b>{r.count}</b></div>
          ))}
          <h2 className="mb-3 mt-6 text-lg font-black">Revenue by Method</h2>
          {q.data.revenue_by_method.length === 0 ? <p className="text-sm text-zinc-500">No paid orders yet.</p> :
            q.data.revenue_by_method.map((r: { method: string; total: number }) => (
              <div key={r.method} className="flex justify-between py-2"><span className="font-semibold uppercase">{r.method}</span><b>{money(r.total)}</b></div>
            ))}
        </Card>
      </div>
    </div>
  );
}

export function AdminCoupons() {
  const { money } = useShop();
  const qc = useQueryClient();
  const [form, setForm] = useState({ code: '', type: 'percent', value: '10', min_order: '0', usage_limit: '', expires_at: '', is_active: true });
  const [editingId, setEditingId] = useState<number | null>(null);
  const [message, setMessage] = useState('');
  const coupons = useQuery({ queryKey: ['admin-coupons'], queryFn: async () => (await api.get('/admin/coupons')).data.data });
  const resetForm = () => { setEditingId(null); setForm({ code: '', type: 'percent', value: '10', min_order: '0', usage_limit: '', expires_at: '', is_active: true }); };
  const save = useMutation({
    mutationFn: () => {
      const data = { ...form, value: Number(form.value), min_order: Number(form.min_order),
        usage_limit: form.usage_limit ? Number(form.usage_limit) : null, expires_at: form.expires_at || null };
      return editingId ? api.patch(`/admin/coupons/${editingId}`, data) : api.post('/admin/coupons', data);
    },
    onSuccess: () => { setMessage(editingId ? 'Coupon updated ✓' : 'Coupon created ✓'); resetForm(); qc.invalidateQueries({ queryKey: ['admin-coupons'] }); },
    onError: (e) => setMessage(apiError(e)),
  });
  const remove = useMutation({ mutationFn: (id: number) => api.delete(`/admin/coupons/${id}`),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['admin-coupons'] }), onError: (e) => setMessage(apiError(e)) });
  const set = (k: string) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) =>
    setForm({ ...form, [k]: e.target instanceof HTMLInputElement && e.target.type === 'checkbox' ? e.target.checked : e.target.value });
  return (
    <div>
      <h1 className="text-3xl font-black">Coupons</h1>
      {message && <p className="mt-4 rounded-xl bg-brand-50 px-4 py-3 font-semibold text-brand-700 dark:bg-brand-700/20 dark:text-brand-100">{message}</p>}
      <Card className="mt-6 p-6">
        <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
          <Input label="Code" placeholder="EID25" value={form.code} onChange={set('code')} />
          <Select label="Type" value={form.type} onChange={set('type')}><option value="percent">Percent %</option><option value="fixed">Fixed amount</option></Select>
          <Input label="Value" type="number" min={0} value={form.value} onChange={set('value')} />
          <Input label="Min Order" type="number" min={0} value={form.min_order} onChange={set('min_order')} />
          <Input label="Usage Limit" type="number" min={1} value={form.usage_limit} onChange={set('usage_limit')} />
          <Input label="Expires At" type="date" value={form.expires_at} onChange={set('expires_at')} />
        </div>
        <label className="mt-4 flex items-center gap-2 text-sm font-semibold">
          <input type="checkbox" checked={form.is_active} onChange={set('is_active')} className="h-4 w-4 accent-emerald-600" /> Active coupon</label>
        <div className="mt-4 flex flex-wrap gap-3">
          <Button disabled={!form.code || save.isPending} onClick={() => save.mutate()}>{save.isPending ? 'Saving...' : editingId ? 'Update Coupon' : 'Create Coupon'}</Button>
          {editingId && <Button variant="secondary" onClick={resetForm}>Cancel Edit</Button>}
        </div>
      </Card>
      <div className="mt-6 space-y-3">
        {coupons.data?.map((c: { id: number; code: string; type: string; value: number; min_order: number; used_count: number; usage_limit: number | null; expires_at: string | null; is_active: boolean }) => (
          <Card key={c.id} className="flex flex-wrap items-center gap-3 p-5">
            <p className="flex-1 font-black">{c.code} <span className="font-normal text-zinc-500">
              {c.type === 'percent' ? `${c.value}% off` : `${money(c.value)} off`} · min {money(c.min_order)} · used {c.used_count}{c.usage_limit ? `/${c.usage_limit}` : ''}
              {c.expires_at ? ` · expires ${dateTime(c.expires_at)}` : ''}</span></p>
            {!c.is_active && <Badge tone="red">Inactive</Badge>}
            <Button variant="secondary" onClick={() => { setEditingId(c.id); setForm({ code: c.code, type: c.type, value: String(c.value), min_order: String(c.min_order), usage_limit: c.usage_limit ? String(c.usage_limit) : '', expires_at: c.expires_at?.slice(0, 10) ?? '', is_active: c.is_active }); window.scrollTo({ top: 0, behavior: 'smooth' }); }}>Edit</Button>
            <Button variant="danger" onClick={() => remove.mutate(c.id)}>Delete</Button>
          </Card>
        ))}
      </div>
    </div>
  );
}

export function AdminCategories() {
  const qc = useQueryClient();
  const [name, setName] = useState(''); const [message, setMessage] = useState('');
  const categories = useQuery({ queryKey: ['admin-categories'], queryFn: async () => (await api.get('/admin/categories')).data.data });
  const create = useMutation({ mutationFn: () => api.post('/admin/categories', { name }),
    onSuccess: () => { setName(''); setMessage('Category created ✓'); qc.invalidateQueries({ queryKey: ['admin-categories'] }); qc.invalidateQueries({ queryKey: ['categories'] }); },
    onError: (e) => setMessage(apiError(e)) });
  const remove = useMutation({ mutationFn: (id: number) => api.delete(`/admin/categories/${id}`),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['admin-categories'] }), onError: (e) => setMessage(apiError(e)) });
  const toggle = useMutation({ mutationFn: (c: Category) => api.patch(`/admin/categories/${c.id}`, { name: c.name, is_active: !(c.is_active ?? true) }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['admin-categories'] }); qc.invalidateQueries({ queryKey: ['categories'] }); },
    onError: (e) => setMessage(apiError(e)) });
  return (
    <div>
      <h1 className="text-3xl font-black">Categories</h1>
      {message && <p className="mt-4 rounded-xl bg-brand-50 px-4 py-3 font-semibold text-brand-700 dark:bg-brand-700/20 dark:text-brand-100">{message}</p>}
      <Card className="mt-6 flex gap-3 p-6">
        <Input aria-label="New category name" placeholder="New category name" value={name} onChange={(e) => setName(e.target.value)} />
        <Button disabled={!name || create.isPending} onClick={() => create.mutate()}>Add</Button>
      </Card>
      <div className="mt-6 space-y-3">
        {categories.data?.map((c: Category & { products_count: number }) => (
          <Card key={c.id} className="flex items-center gap-3 p-5">
            <p className="flex-1 font-black">{c.name} <span className="font-normal text-zinc-500">· {c.products_count} products</span>
              {c.is_active === false && <span className="ml-2"><Badge tone="red">Inactive</Badge></span>}</p>
            <Button variant="secondary" onClick={() => toggle.mutate(c)}>{c.is_active === false ? 'Activate' : 'Deactivate'}</Button>
            <Button variant="danger" onClick={() => remove.mutate(c.id)}>Delete</Button>
          </Card>
        ))}
      </div>
    </div>
  );
}
