import { useEffect, useState } from 'react';
import { Link, useLocation, useParams } from 'react-router-dom';
import type { Remote } from '../hooks/useApi';
import { api } from '../lib/api';
import { formatCents } from '../lib/money';
import type { Order } from '../lib/types';
import { useAuth } from '../state/AuthContext';

const when = (iso: string) => new Date(iso).toLocaleString('en-GB', { dateStyle: 'medium', timeStyle: 'short' });

/** Like useApi, but sends the signed-in user's token. */
function useAuthedApi<T>(path: string): Remote<T> {
  const { token } = useAuth();
  const [state, setState] = useState<Remote<T>>({ status: 'loading' });
  useEffect(() => {
    const ctrl = new AbortController();
    setState({ status: 'loading' });
    api<T>(path, { token, signal: ctrl.signal })
      .then((data) => setState({ status: 'ok', data }))
      .catch((e: unknown) => !ctrl.signal.aborted && setState({ status: 'error', message: e instanceof Error ? e.message : 'Something went wrong' }));
    return () => ctrl.abort();
  }, [path, token]);
  return state;
}

export function OrderList() {
  const r = useAuthedApi<{ orders: { id: number; totalCents: number; createdAt: string; itemCount: number }[] }>('/api/orders');

  return (
    <div className="container page">
      <h1>Your orders</h1>
      {r.status === 'loading' && <p className="muted">Loading…</p>}
      {r.status === 'error' && <p className="row-error">Couldn't load your orders ({r.message}).</p>}
      {r.status === 'ok' && (r.data.orders.length === 0
        ? <p className="muted">No orders yet. <Link to="/store" className="row-more">Browse all games</Link></p>
        : r.data.orders.map((o) => (
          <Link key={o.id} to={`/orders/${o.id}`} className="cart-row order-row">
            <strong>Order #{o.id}</strong>
            <span className="muted">{when(o.createdAt)}</span>
            <span className="muted">{o.itemCount} {o.itemCount === 1 ? 'key' : 'keys'}</span>
            <strong>{formatCents(o.totalCents)}</strong>
          </Link>
        )))}
    </div>
  );
}

function CopyKey({ value }: { value: string }) {
  const [copied, setCopied] = useState(false);
  async function copy() {
    try {
      await navigator.clipboard.writeText(value);
      setCopied(true);
      setTimeout(() => setCopied(false), 1500);
    } catch { /* clipboard blocked: the key is still selectable text */ }
  }
  return <button className="btn btn-outline copy" onClick={copy}>{copied ? 'Copied' : 'Copy'}</button>;
}

export function OrderDetail() {
  const { id } = useParams();
  const location = useLocation();
  const justBought = (location.state as { justBought?: boolean } | null)?.justBought;
  const r = useAuthedApi<{ order: Order }>(`/api/orders/${encodeURIComponent(id ?? '')}`);

  if (r.status === 'loading') return <div className="container page"><p className="muted">Loading…</p></div>;
  if (r.status === 'error') {
    return <div className="container page"><h1>Order not found</h1><p><Link to="/orders" className="row-more">Your orders</Link></p></div>;
  }
  const o = r.data.order;

  return (
    <div className="container page">
      {justBought && <div className="success">Payment successful. Your keys are below, and always available under Your orders.</div>}
      <h1>Order #{o.id}</h1>
      <p className="muted">{when(o.createdAt)} · {formatCents(o.totalCents)}</p>

      {o.items.map((it, n) => (
        <div key={n} className="cart-row key-row">
          <div className="cart-info">
            <Link to={`/p/${it.productSlug}`}><strong>{it.productName}</strong></Link>
            <span className="muted">{it.platform} · {it.region} · sold by {it.sellerName} · {formatCents(it.priceCents)}</span>
          </div>
          <code className="key-value">{it.key}</code>
          <CopyKey value={it.key} />
        </div>
      ))}
    </div>
  );
}
