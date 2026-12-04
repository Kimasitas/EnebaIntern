import { Link, useNavigate, useParams } from 'react-router-dom';
import { useApi } from '../hooks/useApi';
import { coverStyle } from '../lib/cover';
import { discountPercent, formatCents } from '../lib/money';
import type { Offer, ProductDetail } from '../lib/types';
import { useCart } from '../state/CartContext';

export default function Product() {
  const { slug = '' } = useParams();
  const result = useApi<ProductDetail>(`/api/products/${encodeURIComponent(slug)}`);

  if (result.status === 'loading') return <div className="container page"><div className="product-skeleton" /></div>;
  if (result.status === 'error') {
    return (
      <div className="container page">
        <h1>Game not found</h1>
        <p className="muted">{result.message}. <Link to="/store" className="row-more">Browse all games</Link></p>
      </div>
    );
  }
  return <ProductView detail={result.data} />;
}

function ProductView({ detail }: { detail: ProductDetail }) {
  const { product: p, offers } = detail;
  const { add } = useCart();
  const navigate = useNavigate();
  const best = offers[0];   // the API sends offers cheapest first

  function addToCart(o: Offer, thenCheckout: boolean) {
    add({
      offerId: o.id,
      productSlug: p.slug,
      productName: p.name,
      platform: p.platform,
      region: p.region,
      sellerName: o.sellerName,
      priceCents: o.priceCents,
    });
    if (thenCheckout) navigate('/cart');
  }

  const off = best ? discountPercent(best.priceCents, best.originalCents) : null;

  return (
    <div className="container page product">
      <div className="product-top">
        <div className="product-cover" style={p.coverUrl ? undefined : coverStyle(p.name)}>
          {p.coverUrl && <img src={p.coverUrl} alt="" />}
          <span className="card-platform">{p.platform}</span>
        </div>

        <div className="product-info">
          <h1>{p.name}</h1>
          <p className="product-meta"><span>{p.platform}</span><span className="card-region">{p.region}</span></p>
          <p className="product-desc">{p.description}</p>
          <ul className="product-facts">
            <li>Instant digital delivery of your key after payment</li>
            <li>Sold by independent sellers, cheapest offer first</li>
          </ul>
        </div>

        <aside className="buybox">
          {best ? (
            <>
              <div className="buybox-from">Best price</div>
              <div className="buybox-price">
                {off !== null && best.originalCents !== null && <s>{formatCents(best.originalCents)}</s>}
                <strong>{formatCents(best.priceCents)}</strong>
                {off !== null && <span className="card-off inline">-{off}%</span>}
              </div>
              <div className="buybox-seller">Sold by {best.sellerName}</div>
              <button className="btn btn-primary" onClick={() => addToCart(best, true)}>Buy now</button>
              <button className="btn btn-outline" onClick={() => addToCart(best, false)}>Add to cart</button>
            </>
          ) : (
            <p className="muted">Out of stock. No seller has a key for this game right now.</p>
          )}
        </aside>
      </div>

      <section className="offers">
        <h2>{offers.length === 1 ? '1 offer' : `${offers.length} offers`}</h2>
        {offers.length === 0 && <p className="muted">Check back soon.</p>}
        {offers.map((o, i) => {
          const d = discountPercent(o.priceCents, o.originalCents);
          return (
            <div key={o.id} className="offer-row">
              <div className="offer-seller">
                <strong>{o.sellerName}</strong>
                <span className="muted">★ {o.sellerRating.toFixed(1)}</span>
                {i === 0 && <span className="badge-best">Best price</span>}
              </div>
              <div className="offer-stock">{o.keysLeft === 1 ? 'Last key' : `${o.keysLeft} keys left`}</div>
              <div className="offer-price">
                {d !== null && o.originalCents !== null && <s>{formatCents(o.originalCents)}</s>}
                <strong>{formatCents(o.priceCents)}</strong>
              </div>
              <button className="btn btn-primary" onClick={() => addToCart(o, false)}>Add to cart</button>
            </div>
          );
        })}
      </section>
    </div>
  );
}
