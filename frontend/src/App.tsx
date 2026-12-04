import { Route, Routes } from 'react-router-dom';
import Layout from './components/Layout';
import RequireAuth from './components/RequireAuth';
import Home from './pages/Home';
import Product from './pages/Product';
import Store from './pages/Store';
import Stub from './pages/Stub';

export default function App() {
  return (
    <Routes>
      <Route element={<Layout />}>
        <Route index element={<Home />} />
        <Route path="store" element={<Store />} />
        <Route path="p/:slug" element={<Product />} />
        <Route path="cart" element={<Stub title="Cart" />} />
        <Route path="login" element={<Stub title="Sign in" />} />
        <Route path="register" element={<Stub title="Create account" />} />

        {/* Signed-in only */}
        <Route path="checkout" element={<RequireAuth><Stub title="Checkout" /></RequireAuth>} />
        <Route path="orders" element={<RequireAuth><Stub title="Your orders" /></RequireAuth>} />

        <Route path="*" element={<Stub title="Page not found" />} />
      </Route>
    </Routes>
  );
}
