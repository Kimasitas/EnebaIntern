import { Link } from 'react-router-dom';
import { useApi } from '../hooks/useApi';
import type { Banner, HomeBlock, ProductCard as Card } from '../lib/types';
import BannerCarousel from './BannerCarousel';
import ProductCard from './ProductCard';

/**
 * One homepage block. It knows its own `endpoint` and loads its own content, independently of its
 * siblings: a slow or failing block shows its own placeholder and never blocks the others.
 */
export default function HomeBlockView({ block }: { block: HomeBlock }) {
  switch (block.type) {
    case 'banner_carousel':
      return <BannerBlock block={block} />;
    case 'product_row':
      return <ProductRow block={block} />;
    default:
      return null;   // an unknown type from a newer backend is skipped, not a crash
  }
}

function BannerBlock({ block }: { block: HomeBlock }) {
  const r = useApi<{ items: Banner[] }>(block.endpoint);
  if (r.status === 'loading') return <div className="banner banner-skeleton" />;
  if (r.status === 'error') return null;
  return <BannerCarousel banners={r.data.items} />;
}

function ProductRow({ block }: { block: HomeBlock }) {
  const r = useApi<{ items: Card[] }>(block.endpoint);

  return (
    <section className="row-block">
      <div className="row-head">
        <h2>{block.title}</h2>
        <Link to="/store" className="row-more">See all</Link>
      </div>
      {r.status === 'loading' && (
        <div className="row-grid">{Array.from({ length: 5 }, (_, n) => <div key={n} className="card card-skeleton" />)}</div>
      )}
      {r.status === 'error' && <p className="row-error">Couldn't load this section ({r.message}).</p>}
      {r.status === 'ok' && (
        r.data.items.length === 0
          ? <p className="row-error">Nothing here yet.</p>
          : <div className="row-grid">{r.data.items.map((p) => <ProductCard key={p.id} product={p} />)}</div>
      )}
    </section>
  );
}
