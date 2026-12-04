import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import FilterPanel from '../components/FilterPanel';
import Pagination from '../components/Pagination';
import ProductCard from '../components/ProductCard';
import { useApi } from '../hooks/useApi';
import type { ProductPage } from '../lib/types';

const PER_PAGE = 24;

const SORTS: [value: string, label: string][] = [
  ['popular', 'Most popular'],
  ['price_asc', 'Price: low to high'],
  ['price_desc', 'Price: high to low'],
  ['newest', 'Newest'],
  ['name', 'Name A–Z'],
];

/**
 * The URL is the single source of truth: every filter, the sort, the search text and the page live
 * in the query string. That makes results shareable, and the back button just works.
 */
export default function Store() {
  const [params, setParams] = useSearchParams();
  const get = (key: string) => params.get(key) ?? '';

  const [showFilters, setShowFilters] = useState(false);   // phones only; the panel is always visible on wide screens
  const q = get('q').trim();
  const sort = get('sort') || (q ? 'relevance' : 'popular');

  /** Change some parameters (null removes one). Any change except paging itself goes back to page 1. */
  function set(changes: Record<string, string | null>) {
    const next = new URLSearchParams(params);
    for (const [k, v] of Object.entries(changes)) {
      if (v === null || v === '') next.delete(k);
      else next.set(k, v);
    }
    if (!('page' in changes)) next.delete('page');
    setParams(next);
  }

  const api = new URLSearchParams(params);
  api.set('per_page', String(PER_PAGE));
  const result = useApi<ProductPage>('/api/products?' + api.toString());

  const total = result.status === 'ok' ? result.data.total : null;
  const sorts = q ? [['relevance', 'Best match'] as [string, string], ...SORTS.slice(1)] : SORTS;

  // After the page or the filters change, start from the top of the results.
  useEffect(() => { window.scrollTo({ top: 0 }); }, [params.toString()]);   // eslint-disable-line react-hooks/exhaustive-deps

  return (
    <div className="container page store">
      <FilterPanel get={get} set={set} open={showFilters} />

      <section className="store-results">
        <div className="store-head">
          <div>
            <h1>{q ? `Results for “${q}”` : 'All games'}</h1>
            {total !== null && <p className="muted">{total} {total === 1 ? 'game' : 'games'}</p>}
          </div>
          <button className="btn btn-outline filters-toggle" onClick={() => setShowFilters((v) => !v)} aria-expanded={showFilters}>
            Filters
          </button>
          <label className="sort">
            Sort by
            <select value={sort} onChange={(e) => set({ sort: e.target.value })}>
              {sorts.map(([v, label]) => <option key={v} value={v}>{label}</option>)}
            </select>
          </label>
        </div>

        {result.status === 'loading' && (
          <div className="store-grid">{Array.from({ length: 8 }, (_, n) => <div key={n} className="card card-skeleton" />)}</div>
        )}
        {result.status === 'error' && <p className="row-error">Couldn't load games ({result.message}).</p>}
        {result.status === 'ok' && (
          result.data.items.length === 0
            ? <p className="empty">No games match. Try a different spelling or clear some filters.</p>
            : <div className="store-grid">{result.data.items.map((p) => <ProductCard key={p.id} product={p} />)}</div>
        )}

        {result.status === 'ok' && (
          <Pagination page={result.data.page} totalPages={result.data.totalPages} onPage={(n) => set({ page: String(n) })} />
        )}
      </section>
    </div>
  );
}
