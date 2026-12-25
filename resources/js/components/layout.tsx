import { ReactNode, useEffect, useState } from 'react';
import { Link, NavLink, useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { api } from '../lib/api';
import { useAuth } from '../lib/auth';
import { Button } from './ui';
import { useShop } from '../lib/shop';

export function Layout({ children }: { children: ReactNode }) {
  const { user, logout } = useAuth();
  const { settings, money } = useShop();
  const navigate = useNavigate();
  const [dark, setDark] = useState(() => localStorage.getItem('sammart_theme') === 'dark');
  useEffect(() => {
    document.documentElement.classList.toggle('dark', dark);
    localStorage.setItem('sammart_theme', dark ? 'dark' : 'light');
  }, [dark]);
  const cart = useQuery({
    queryKey: ['cart'], enabled: !!user,
    queryFn: async () => (await api.get('/cart')).data.data,
  });
  const count = cart.data?.items?.reduce((s: number, i: { quantity: number }) => s + i.quantity, 0) ?? 0;
  const linkCls = ({ isActive }: { isActive: boolean }) =>
    `rounded-lg px-3 py-2 text-sm font-semibold ${isActive ? 'text-brand-600' : 'hover:text-brand-600'}`;
  return (
    <div className="flex min-h-screen flex-col">
      <a href="#main" className="sr-only focus:not-sr-only focus:bg-brand-600 focus:px-4 focus:py-2 focus:text-white">Skip to content</a>
      <div className="bg-zinc-900 px-4 py-2 text-center text-xs font-semibold text-white dark:bg-zinc-800">🚚 Free delivery over {money(settings.free_delivery_above)} · Cash on Delivery · Easy 7-day returns</div>
      <header className="sticky top-0 z-40 border-b border-zinc-200 bg-white/90 backdrop-blur dark:border-zinc-800 dark:bg-zinc-950/90">
        <div className="mx-auto flex max-w-7xl items-center gap-2 px-4 py-3">
          <Link to="/" className="mr-2 text-2xl font-black tracking-tight">Sam<span className="text-brand-600">Mart</span></Link>
          <nav className="hidden items-center md:flex">
            <NavLink to="/" className={linkCls}>Home</NavLink>
            <NavLink to="/shop" className={linkCls}>Shop</NavLink>
            {user && <><NavLink to="/orders" className={linkCls}>My Orders</NavLink><NavLink to="/wishlist" className={linkCls}>Wishlist</NavLink><NavLink to="/addresses" className={linkCls}>Addresses</NavLink></>}
            {user?.role === 'admin' && <NavLink to="/admin" className={linkCls}>Admin</NavLink>}
          </nav>
          <div className="ml-auto flex items-center gap-1">
            <button onClick={() => setDark(!dark)} className="rounded-lg px-2.5 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-800" aria-label="Toggle theme">{dark ? '☀️' : '🌙'}</button>
            {user && <Link to="/cart" className="relative rounded-lg px-3 py-2 text-sm font-semibold hover:text-brand-600">Cart
              {count > 0 && <span className="absolute -right-0.5 -top-0.5 rounded-full bg-brand-600 px-1.5 text-xs font-bold text-white">{count}</span>}</Link>}
            {user ? <>
              <span className="hidden px-2 text-sm text-zinc-500 sm:block">Hi, {user.name.split(' ')[0]}</span>
              <Button variant="secondary" onClick={async () => { await logout(); navigate('/'); }}>Logout</Button>
            </> : <>
              <Link to="/login"><Button variant="ghost">Login</Button></Link>
              <Link to="/register"><Button>Register</Button></Link>
            </>}
          </div>
        </div>
        <nav className="flex items-center gap-1 px-4 pb-2 md:hidden">
          <NavLink to="/" className={linkCls}>Home</NavLink>
          <NavLink to="/shop" className={linkCls}>Shop</NavLink>
          {user && <NavLink to="/orders" className={linkCls}>Orders</NavLink>}
          {user?.role === 'admin' && <NavLink to="/admin" className={linkCls}>Admin</NavLink>}
        </nav>
      </header>
      <main id="main" className="mx-auto w-full max-w-7xl flex-1 px-4 py-8">{children}</main>
      <footer className="border-t border-zinc-200 py-8 text-center text-sm text-zinc-500 dark:border-zinc-800">
        <p className="font-bold text-zinc-700 dark:text-zinc-300">SamMart</p>
        <p className="mt-1">Shop smart, live better. Cash on delivery available across Bangladesh.</p>
      </footer>
    </div>
  );
}
