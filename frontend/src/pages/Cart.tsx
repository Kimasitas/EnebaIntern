import { useEffect } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../lib/api';
import { formatCents } from '../lib/money';
import type { ProductDetail } from '../lib/types';
import { useCart, type CartItem } from '../state/CartContext';

export default function Cart() {
  const { items, totalCents, setQuantity, remove, replace } = useCart();

  // The cart is stored in the browser, so prices and stock may have moved since the item was added.
  // On opening the cart, re-read every product and correct: new price, quantity capped to the keys
  // left, and offers that sold out or vanished are dropped.
  useEffect(() => {
    const slugs = [...new Set(items.map((i) => i.productSlug))];
    if (slugs.length === 0) return;
    const ctrl = new AbortController();

    Promise.all(slugs.map((s) =>
      api<ProductDetail>(`/api/products/${encodeURIComponent(s)}`, { signal: ctrl.signal })
        .then((d) => [s, d.offers] as const)
        .catch(() => [s, null] as const),          // network trouble: leave those items untouched
    )).then((results) => {
      if (ctrl.signal.aborted) return;
      const offersBySlug = new Map(results);
      const fixed = items.flatMap((i): CartItem[] => {
        const offers = offersBySlug.get(i.productSlug);
        if (!offers) return offers === null ? [i] : [];
        const o = offers.find((x) => x.id === i.offerId);
        if (!o) return [];
        return [{ ...i, priceCents: o.priceCents, quantity: Math.min(i.quantity, o.keysLeft, 10) }];
      });
      if (JSON.stringify(fixed) !== JSON.stringify(items)) replace(fixed);
    });
    return () => ctrl.abort();
  // Only on opening the cart: re-running on every quantity click would fight the user.
  }, []);   // eslint-disable-line react-hooks/exhaustive-deps

  if (items.length === 0) {
    return (
      <div className="container page">
        <h1>Your cart is empty</h1>
        <p className="muted">Find something to play. <Link to="/store" className="row-more">Browse all games</Link></p>
      </div>
    );
  }

  return (
    <div className="container page cart">
      <h1>Your cart</h1>
      <div className="cart-layout">
        <div>
          {items.map((i) => (
            <div key={i.offerId} className="cart-row">
              <div className="cart-info">
                <Link to={`/p/${i.productSlug}`}><strong>{i.productName}</strong></Link>
                <span className="muted">{i.platform} · {i.region} · sold by {i.sellerName}</span>
              </div>
              <div className="qty">
                <button aria-label="Fewer" onClick={() => setQuantity(i.offerId, i.quantity - 1)} disabled={i.quantity <= 1}>−</button>
                <span>{i.quantity}</span>
                <button aria-label="More" onClick={() => setQuantity(i.offerId, i.quantity + 1)} disabled={i.quantity >= 10}>+</button>
              </div>
              <strong className="cart-line">{formatCents(i.priceCents * i.quantity)}</strong>
              <button className="link-btn" onClick={() => remove(i.offerId)}>Remove</button>
            </div>
          ))}
        </div>

        <aside className="buybox">
          <div className="summary-row"><span>Total</span><strong className="summary-total">{formatCents(totalCents)}</strong></div>
          <Link to="/checkout" className="btn btn-primary">Checkout</Link>
          <Link to="/store" className="btn btn-outline">Keep shopping</Link>
        </aside>
      </div>
    </div>
  );
}
