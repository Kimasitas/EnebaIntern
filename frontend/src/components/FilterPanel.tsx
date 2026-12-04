import { useEffect, useState } from 'react';
import { useApi } from '../hooks/useApi';
import type { FacetValue, Filters } from '../lib/types';

interface Props {
  get: (key: string) => string;
  set: (changes: Record<string, string | null>) => void;
  open?: boolean;
}

const csv = (s: string) => (s ? s.split(',') : []);

/** Checkbox group backed by a comma-separated URL parameter, e.g. platform=PC,Xbox. */
function Facet({ title, param, values, get, set }: { title: string; param: string; values: FacetValue[] } & Props) {
  const selected = csv(get(param));

  function toggle(name: string) {
    const next = selected.includes(name) ? selected.filter((v) => v !== name) : [...selected, name];
    set({ [param]: next.length ? next.join(',') : null });
  }

  return (
    <fieldset className="facet">
      <legend>{title}</legend>
      {values.map((v) => (
        <label key={v.name}>
          <input type="checkbox" checked={selected.includes(v.name)} onChange={() => toggle(v.name)} />
          <span>{v.name}</span>
          <em>{v.count}</em>
        </label>
      ))}
    </fieldset>
  );
}

export default function FilterPanel({ get, set, open }: Props) {
  const filters = useApi<Filters>('/api/filters');

  // Price boxes are applied on submit, not per keystroke, so typing "25" doesn't fire a request for "2".
  const [min, setMin] = useState(get('min_price'));
  const [max, setMax] = useState(get('max_price'));
  useEffect(() => { setMin(get('min_price')); setMax(get('max_price')); }, [get('min_price'), get('max_price')]);  // eslint-disable-line react-hooks/exhaustive-deps

  if (filters.status !== 'ok') {
    return <aside className={'filters' + (open ? ' open' : '')}>{filters.status === 'error' && <p className="row-error">Filters unavailable.</p>}</aside>;
  }
  const f = filters.data;
  const anyActive = ['platform', 'region', 'min_price', 'max_price', 'deals'].some((k) => get(k));

  return (
    <aside className={'filters' + (open ? ' open' : '')}>
      <Facet title="Platform" param="platform" values={f.platforms} get={get} set={set} />
      <Facet title="Region" param="region" values={f.regions} get={get} set={set} />

      <form
        className="facet"
        onSubmit={(e) => { e.preventDefault(); set({ min_price: min || null, max_price: max || null }); }}
      >
        <legend>Price (€)</legend>
        <div className="price-row">
          <input inputMode="decimal" placeholder={String(Math.floor(f.minPriceCents / 100))} value={min} onChange={(e) => setMin(e.target.value)} aria-label="Minimum price" />
          <span>–</span>
          <input inputMode="decimal" placeholder={String(Math.ceil(f.maxPriceCents / 100))} value={max} onChange={(e) => setMax(e.target.value)} aria-label="Maximum price" />
          <button className="btn btn-outline" type="submit">Go</button>
        </div>
      </form>

      <label className="deals-toggle">
        <input type="checkbox" checked={!!get('deals')} onChange={(e) => set({ deals: e.target.checked ? '1' : null })} />
        <span>On sale only</span>
      </label>

      {anyActive && (
        <button className="btn btn-outline clear" onClick={() => set({ platform: null, region: null, min_price: null, max_price: null, deals: null })}>
          Clear filters
        </button>
      )}
    </aside>
  );
}
