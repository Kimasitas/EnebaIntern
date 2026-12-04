import { Link } from 'react-router-dom';
import { discountPercent, formatCents } from '../lib/money';
import { coverStyle } from '../lib/cover';
import type { ProductCard as Card } from '../lib/types';

export default function ProductCard({ product: p }: { product: Card }) {
  const off = discountPercent(p.priceCents, p.originalCents);

  return (
    <Link to={`/p/${p.slug}`} className="card">
      <div className="card-cover" style={p.coverUrl ? undefined : coverStyle(p.name)}>
        {p.coverUrl && <img src={p.coverUrl} alt="" loading="lazy" />}
        <span className="card-platform">{p.platform}</span>
        {off !== null && <span className="card-off">-{off}%</span>}
      </div>
      <div className="card-body">
        <div className="card-name">{p.name}</div>
        <div className="card-region">{p.region}</div>
        <div className="card-price">
          {p.originalCents !== null && off !== null && <s>{formatCents(p.originalCents)}</s>}
          <strong>{formatCents(p.priceCents)}</strong>
        </div>
        <div className="card-offers">{p.offerCount} {p.offerCount === 1 ? 'offer' : 'offers'}</div>
      </div>
    </Link>
  );
}
