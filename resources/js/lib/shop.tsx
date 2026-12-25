import { createContext, ReactNode, useContext } from 'react';
import { useQuery } from '@tanstack/react-query';
import { api } from './api';
import { ShopSettings } from './types';

// Shop settings are the center of truth (admin panel); currency symbol and
// free-delivery threshold come from here, never hardcoded in components.
const fallback: ShopSettings = {
  shop_name: 'SamMart', currency_code: 'BDT', currency_symbol: 'Tk',
  delivery_charge: 80, free_delivery_above: 2000,
};
interface ShopCtx { settings: ShopSettings; money: (v: number) => string }
const Ctx = createContext<ShopCtx>(null!);
export const useShop = () => useContext(Ctx);

export function ShopProvider({ children }: { children: ReactNode }) {
  const home = useQuery({ queryKey: ['home'], queryFn: async () => (await api.get('/home')).data.data });
  const settings: ShopSettings = home.data?.settings ?? fallback;
  const money = (v: number) =>
    `${settings.currency_symbol} ${v.toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}`;
  return <Ctx.Provider value={{ settings, money }}>{children}</Ctx.Provider>;
}
