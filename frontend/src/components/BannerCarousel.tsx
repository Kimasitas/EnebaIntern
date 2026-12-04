import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import type { Banner } from '../lib/types';

const GRADIENTS = [
  'linear-gradient(110deg, #7a2cf0, #d12253)',
  'linear-gradient(110deg, #1f6fe0, #63e3c2)',
  'linear-gradient(110deg, #e0791f, #fad318)',
];

export default function BannerCarousel({ banners }: { banners: Banner[] }) {
  const [i, setI] = useState(0);

  useEffect(() => {
    if (banners.length < 2) return;
    const t = setInterval(() => setI((n) => (n + 1) % banners.length), 6000);
    return () => clearInterval(t);
  }, [banners.length, i]);   // `i` in deps: a manual click restarts the timer

  if (banners.length === 0) return null;
  const b = banners[i % banners.length];

  return (
    <section className="banner" aria-roledescription="carousel">
      <Link
        to={b.linkUrl}
        className="banner-slide"
        style={b.imageUrl ? { backgroundImage: `url(${b.imageUrl})` } : { background: GRADIENTS[i % GRADIENTS.length] }}
      >
        <h2>{b.title}</h2>
        {b.subtitle && <p>{b.subtitle}</p>}
        <span className="btn btn-primary">Shop now</span>
      </Link>
      {banners.length > 1 && (
        <div className="banner-dots">
          {banners.map((x, n) => (
            <button key={x.id} aria-label={`Banner ${n + 1}`} aria-current={n === i} onClick={() => setI(n)} />
          ))}
        </div>
      )}
    </section>
  );
}
