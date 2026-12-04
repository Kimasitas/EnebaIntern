import { useRef, useState, type FormEvent } from 'react';
import { Link, Navigate, useNavigate } from 'react-router-dom';
import { api, ApiError } from '../lib/api';
import { formatCents } from '../lib/money';
import type { Order } from '../lib/types';
import { useAuth } from '../state/AuthContext';
import { useCart } from '../state/CartContext';

/** Turns the API's error codes into something a buyer can act on. */
function explain(err: unknown): { message: string; fixInCart: boolean } {
  if (err instanceof ApiError) {
    switch (err.body?.code) {
      case 'out_of_stock':
        return { message: 'Someone just bought the last keys for one of your items. Nothing was charged.', fixInCart: true };
      case 'price_changed':
        return { message: 'A price changed since you added the item. Nothing was charged. Review your cart and try again.', fixInCart: true };
      case 'offer_not_found':
        return { message: 'One of the offers in your cart is no longer available. Nothing was charged.', fixInCart: true };
      case 'busy':
        return { message: err.message, fixInCart: false };
      default:
        return { message: err.message, fixInCart: false };
    }
  }
  return { message: 'Could not reach the server. Nothing was charged. Please try again.', fixInCart: false };
}

export default function Checkout() {
  const { items, totalCents, clear } = useCart();
  const { token } = useAuth();
  const navigate = useNavigate();

  const [card, setCard] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<{ message: string; fixInCart: boolean } | null>(null);

  // Emptying the cart after a successful payment must not bounce the buyer to /cart on its way to the order page.
  const paid = useRef(false);
  if (paid.current) return null;
  if (items.length === 0) return <Navigate to="/cart" replace />;

  async function pay(e: FormEvent) {
    e.preventDefault();
    if (busy) return;   // a double click must not send two orders
    setBusy(true);
    setError(null);
    try {
      const { order } = await api<{ order: Order }>('/api/checkout', {
        method: 'POST',
        token,
        body: {
          items: items.map((i) => ({ offerId: i.offerId, quantity: i.quantity })),
          cardNumber: card,
          expectedTotalCents: totalCents,   // what the buyer saw; the server refuses if it no longer matches
        },
      });
      paid.current = true;
      clear();
      navigate(`/orders/${order.id}`, { replace: true, state: { justBought: true } });
    } catch (err) {
      setError(explain(err));
      setBusy(false);
    }
  }

  return (
    <div className="container page cart">
      <h1>Checkout</h1>
      <div className="cart-layout">
        <form className="panel auth-form" onSubmit={pay}>
          <h2>Payment</h2>
          <label>
            Card number
            <input inputMode="numeric" autoComplete="off" placeholder="4242 4242 4242 4242" value={card} onChange={(e) => setCard(e.target.value)} required />
          </label>
          <p className="muted test-cards">
            This is a simulation, no real money moves. Test cards: <code>4242 4242 4242 4242</code> pays,{' '}
            <code>4000 0000 0000 0002</code> is declined, <code>4000 0000 0000 9995</code> has insufficient funds.
          </p>

          {error && (
            <p className="form-error" role="alert">
              {error.message} {error.fixInCart && <Link to="/cart" className="row-more">Back to cart</Link>}
            </p>
          )}

          <button className="btn btn-primary" disabled={busy}>{busy ? 'Processing…' : `Pay ${formatCents(totalCents)}`}</button>
        </form>

        <aside className="buybox">
          <h2>Order summary</h2>
          {items.map((i) => (
            <div key={i.offerId} className="summary-row">
              <span>{i.quantity} × {i.productName} <em className="muted">({i.platform})</em></span>
              <span>{formatCents(i.priceCents * i.quantity)}</span>
            </div>
          ))}
          <div className="summary-row"><span>Total</span><strong className="summary-total">{formatCents(totalCents)}</strong></div>
        </aside>
      </div>
    </div>
  );
}
