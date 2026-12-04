import { Link } from 'react-router-dom';
import { discountPercent, formatCents } from '../lib/money';
import type { ProductCard as Card } from '../lib/types';

/** The seed data has no cover images, so each product gets a stable gradient derived from its name. */
function coverStyle(name: string): React.CSSProperties {
  let h = 0;
  for (const ch of name) h = (h * 31 + ch.charCodeAt(0)) % 360;
  return { background: `linear-gradient(145deg, hsl(${h} 70% 42%), hsl(${(h + 50) % 360} 65% 22%))` };
}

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
