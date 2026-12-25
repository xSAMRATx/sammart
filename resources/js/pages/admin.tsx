import { FormEvent, useState } from 'react';
import { Link, NavLink, Outlet } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api, apiError } from '../lib/api';
import { dateTime, money } from '../lib/format';
import { Category, Order, Paginated, Product } from '../lib/types';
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
        <NavLink to="/admin/customers" className={cls}>Customers</NavLink>
        <NavLink to="/admin/settings" className={cls}>Settings</NavLink>
      </Card></aside>
      <div><Outlet /></div>
    </div>
  );
}

export function AdminDashboard() {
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
  const qc = useQueryClient();
  const [page, setPage] = useState(1); const [search, setSearch] = useState('');
  const [open, setOpen] = useState(false); const [editing, setEditing] = useState<Product | null>(null);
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
    image_url: p.image_url ?? '', is_featured: p.is_featured, is_active: true }); setOpen(true); };
  const set = (k: string) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) =>
    setForm({ ...form, [k]: e.target.type === 'checkbox' ? (e.target as HTMLInputElement).checked : e.target.value });
  return (
    <div>
      <div className="flex flex-wrap items-center gap-3">
        <h1 className="flex-1 text-3xl font-black">Products</h1>
        <Input placeholder="Search..." value={search} onChange={(e) => { setSearch(e.target.value); setPage(1); }} className="w-56" />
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
                <span className="font-bold">{p.name}</span>{p.is_featured && <Badge tone="green">Featured</Badge>}</div></td>
              <td className="p-4">{p.category?.name}</td><td className="p-4 font-semibold">{money(p.price)}</td>
              <td className="p-4">{p.stock <= 5 ? <Badge tone="amber">{p.stock}</Badge> : p.stock}</td>
              <td className="p-4"><div className="flex gap-2">
                <Button variant="secondary" onClick={() => openEdit(p)}>Edit</Button>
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
          <label className="flex items-center gap-2 text-sm font-semibold">
            <input type="checkbox" checked={form.is_featured} onChange={set('is_featured')} className="h-4 w-4 accent-emerald-600" /> Featured product</label>
          <Button className="w-full py-3" disabled={save.isPending}>{save.isPending ? 'Saving...' : 'Save Product'}</Button>
        </form>
      </Modal>
    </div>
  );
}

export function AdminOrders() {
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
        <Select value={status} onChange={(e) => { setStatus(e.target.value); setPage(1); }} className="w-48">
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
              <Select value={o.status} onChange={(e) => update.mutate({ id: o.id, status: e.target.value })} className="w-44">
                {['pending','confirmed','processing','shipped','delivered','cancelled'].map((s) => <option key={s} value={s}>{s}</option>)}
              </Select>
              {o.payment_status !== 'paid' && <Button variant="secondary" onClick={() => update.mutate({ id: o.id, status: o.status, payment_status: 'paid' })}>Mark Paid</Button>}
              <Link to={`/orders/${o.id}`}><Button variant="ghost">View</Button></Link>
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
