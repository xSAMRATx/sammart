
import { ButtonHTMLAttributes, InputHTMLAttributes, ReactNode, SelectHTMLAttributes, useEffect } from 'react';
import { Link } from 'react-router-dom';
import { Product } from '../lib/types';
import { useShop } from '../lib/shop';

export function Button({ variant='primary', className='', type='button', ...props }: ButtonHTMLAttributes<HTMLButtonElement> & { variant?:'primary'|'secondary'|'danger'|'ghost' }) {
  const styles = {
    primary:'bg-brand-600 text-white hover:bg-brand-700 disabled:opacity-50',
    secondary:'bg-white dark:bg-zinc-900 border border-zinc-300 dark:border-zinc-700 hover:border-brand-600 disabled:opacity-50',
    danger:'bg-red-600 text-white hover:bg-red-700 disabled:opacity-50',
    ghost:'hover:bg-zinc-100 dark:hover:bg-zinc-800',
  }[variant];
  return <button type={type} className={`inline-flex items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition ${styles} ${className}`} {...props} />;
}
export function Input({ label, className='', ...props }: InputHTMLAttributes<HTMLInputElement> & { label?:string }) {
  return <label className="block">{label && <span className="mb-1 block text-sm font-medium">{label}</span>}
    <input className={`w-full rounded-xl border border-zinc-300 bg-white px-3.5 py-2.5 text-sm outline-none focus:border-brand-600 focus:ring-2 focus:ring-brand-100 dark:border-zinc-700 dark:bg-zinc-900 dark:focus:ring-brand-700/30 ${className}`} {...props} /></label>;
}
export function Select({ label, children, className='', ...props }: SelectHTMLAttributes<HTMLSelectElement> & { label?:string }) {
  return <label className="block">{label && <span className="mb-1 block text-sm font-medium">{label}</span>}
    <select className={`w-full rounded-xl border border-zinc-300 bg-white px-3.5 py-2.5 text-sm outline-none focus:border-brand-600 dark:border-zinc-700 dark:bg-zinc-900 ${className}`} {...props}>{children}</select></label>;
}
export function Badge({ children, tone='zinc' }: { children:ReactNode; tone?:'zinc'|'green'|'amber'|'red'|'blue' }) {
  const tones={zinc:'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',green:'bg-brand-50 text-brand-700 dark:bg-brand-700/20 dark:text-brand-100',amber:'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300',red:'bg-red-50 text-red-700 dark:bg-red-500/10 dark:text-red-300',blue:'bg-blue-50 text-blue-700 dark:bg-blue-500/10 dark:text-blue-300'};
  return <span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-semibold capitalize ${tones[tone]}`}>{children}</span>;
}
export function statusTone(status:string): 'green'|'amber'|'red'|'blue'|'zinc' {
  if (['delivered','paid'].includes(status)) return 'green';
  if (['pending','processing'].includes(status)) return 'amber';
  if (['cancelled','failed','refunded'].includes(status)) return 'red';
  if (['confirmed','shipped'].includes(status)) return 'blue';
  return 'zinc';
}
export function Card({ children, className='' }: { children:ReactNode; className?:string }) {
  return <div className={`rounded-2xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900 ${className}`}>{children}</div>;
}
export function EmptyState({ title, text }: { title:string; text?:string }) {
  return <Card className="p-10 text-center"><p className="text-lg font-bold">{title}</p>{text && <p className="mt-1 text-sm text-zinc-500">{text}</p>}</Card>;
}
export function SkeletonGrid() {
  return <div className="grid grid-cols-2 gap-4 md:grid-cols-4">{Array.from({length:8}).map((_,i)=><div key={i} className="h-64 animate-pulse rounded-2xl bg-zinc-200 dark:bg-zinc-800" />)}</div>;
}
export function Pagination({ page, lastPage, onPage }: { page:number; lastPage:number; onPage:(p:number)=>void }) {
  if (lastPage<=1) return null;
  return <div className="mt-8 flex items-center justify-center gap-2">
    <Button variant="secondary" disabled={page<=1} onClick={()=>onPage(page-1)}>Prev</Button>
    <span className="text-sm text-zinc-500">Page {page} of {lastPage}</span>
    <Button variant="secondary" disabled={page>=lastPage} onClick={()=>onPage(page+1)}>Next</Button></div>;
}
export function Stars({ rating }: { rating?:number|null }) {
  if (!rating) return <span className="text-xs text-zinc-400">No reviews yet</span>;
  return <span className="text-sm text-amber-500">{'★'.repeat(Math.round(rating))}<span className="ml-1 text-zinc-500">{rating}</span></span>;
}
export function ProductCard({ product, onAdd }: { product:Product; onAdd?:(p:Product)=>void }) {
  const { money } = useShop();
  const off = product.compare_price ? Math.round((1-product.price/product.compare_price)*100) : 0;
  return <Card className="group overflow-hidden">
    <Link to={`/product/${product.slug}`} className="block">
      <div className="relative aspect-[4/3] overflow-hidden bg-zinc-100 dark:bg-zinc-800">
        {product.image_url && <img src={product.image_url} srcSet={`${product.image_url.replace('w=1600','w=640')} 640w, ${product.image_url.replace('w=1600','w=1024')} 1024w, ${product.image_url} 1600w`} sizes="(max-width:768px) 50vw, 25vw" alt={product.name} loading="lazy" className="h-full w-full object-cover transition duration-300 group-hover:scale-105" />}
        {off>0 && <span className="absolute left-3 top-3"><Badge tone="red">-{off}%</Badge></span>}
        {product.stock===0 && <span className="absolute right-3 top-3"><Badge tone="zinc">Out of stock</Badge></span>}
      </div>
      <div className="p-4">
        <p className="text-xs font-semibold uppercase tracking-wide text-brand-600">{product.category?.name}</p>
        <h3 className="mt-1 line-clamp-1 font-bold">{product.name}</h3>
        <div className="mt-1"><Stars rating={product.reviews_avg_rating} /></div>
        <p className="mt-2 font-extrabold text-brand-700 dark:text-brand-500">{money(product.price)}
          {product.compare_price && <span className="ml-2 text-sm font-normal text-zinc-400 line-through">{money(product.compare_price)}</span>}</p>
      </div>
    </Link>
    {onAdd && <div className="px-4 pb-4"><Button className="w-full" disabled={product.stock===0} onClick={()=>onAdd(product)}>Add to Cart</Button></div>}
  </Card>;
}
export function Modal({ open, title, onClose, children }: { open:boolean; title:string; onClose:()=>void; children:ReactNode }) {
  useEffect(() => {
    if (!open) return;
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose(); };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [open, onClose]);
  if (!open) return null;
  return <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" onClick={onClose}>
    <div role="dialog" aria-modal="true" aria-label={title} className="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-2xl bg-white p-6 dark:bg-zinc-900" onClick={(e)=>e.stopPropagation()}>
      <div className="mb-4 flex items-center justify-between"><h2 className="text-lg font-bold">{title}</h2>
      <button onClick={onClose} className="rounded-lg px-2 py-1 hover:bg-zinc-100 dark:hover:bg-zinc-800" aria-label="Close">✕</button></div>
      {children}</div></div>;
}
