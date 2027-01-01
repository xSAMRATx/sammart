import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { AuthProvider, useAuth } from './lib/auth';
import { ShopProvider } from './lib/shop';
import { Layout } from './components/layout';
import { EmptyState } from './components/ui';
import { HomePage, ProductPage, ShopPage } from './pages/shop';
import { AddressesPage, CartPage, CheckoutPage, ForgotPasswordPage, LoginPage, OrderDetailsPage, OrdersPage, PaymentResultPage, RegisterPage, ResetPasswordPage, WishlistPage } from './pages/account';
import { AdminAnalytics, AdminCategories, AdminCoupons, AdminCustomers, AdminDashboard, AdminLayout, AdminOrders, AdminProducts, AdminSettings } from './pages/admin';

const queryClient = new QueryClient({ defaultOptions: { queries: { staleTime: 30_000, retry: 1 } } });

function RequireAuth({ children }: { children: React.ReactNode }) {
  const { user } = useAuth();
  return user ? <>{children}</> : <Navigate to="/login" replace />;
}
function RequireAdmin({ children }: { children: React.ReactNode }) {
  const { user } = useAuth();
  if (!user) return <Navigate to="/login" replace />;
  return user.role === 'admin' ? <>{children}</> : <EmptyState title="Admin access required" />;
}

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <QueryClientProvider client={queryClient}>
      <AuthProvider>
       <ShopProvider>
        <BrowserRouter>
          <Layout>
            <Routes>
              <Route path="/" element={<HomePage />} />
              <Route path="/shop" element={<ShopPage />} />
              <Route path="/product/:slug" element={<ProductPage />} />
              <Route path="/login" element={<LoginPage />} />
              <Route path="/register" element={<RegisterPage />} />
              <Route path="/forgot-password" element={<ForgotPasswordPage />} />
              <Route path="/reset-password" element={<ResetPasswordPage />} />
              <Route path="/cart" element={<RequireAuth><CartPage /></RequireAuth>} />
              <Route path="/checkout" element={<RequireAuth><CheckoutPage /></RequireAuth>} />
              <Route path="/orders" element={<RequireAuth><OrdersPage /></RequireAuth>} />
              <Route path="/wishlist" element={<RequireAuth><WishlistPage /></RequireAuth>} />
              <Route path="/addresses" element={<RequireAuth><AddressesPage /></RequireAuth>} />
              <Route path="/payment/success" element={<PaymentResultPage success />} />
              <Route path="/payment/cancel" element={<PaymentResultPage success={false} />} />
              <Route path="/orders/:id" element={<RequireAuth><OrderDetailsPage /></RequireAuth>} />
              <Route path="/admin" element={<RequireAdmin><AdminLayout /></RequireAdmin>}>
                <Route index element={<AdminDashboard />} />
                <Route path="products" element={<AdminProducts />} />
                <Route path="orders" element={<AdminOrders />} />
                <Route path="analytics" element={<AdminAnalytics />} />
                <Route path="categories" element={<AdminCategories />} />
                <Route path="coupons" element={<AdminCoupons />} />
                <Route path="customers" element={<AdminCustomers />} />
                <Route path="settings" element={<AdminSettings />} />
              </Route>
              <Route path="*" element={<EmptyState title="Page not found" text="The page you are looking for does not exist." />} />
            </Routes>
          </Layout>
        </BrowserRouter>
       </ShopProvider>
      </AuthProvider>
    </QueryClientProvider>
  </StrictMode>,
);
