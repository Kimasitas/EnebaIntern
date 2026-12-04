import { useEffect, useState, type FormEvent } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { SearchIcon } from './Icons';
import type { ProductCard as Card } from '../lib/types';
import { api } from '../lib/api';
import { formatCents } from '../lib/money';
import { Link } from 'react-router-dom';

/**
 * The search field in the header, available on every page.
 * Submitting goes to /store?q=..., where the results are shown.
 *
 * TODO (together): the live suggestions dropdown - debounce the typing, call /api/search?q=...&limit=6,
 * cancel the previous request when a new key is pressed, and handle keyboard up/down/enter.
 */

function useDebounced<T>(value: T, ms:number): T {
  const [debounced, setDebounced] = useState(value);

  useEffect(() => {
    const handler = setTimeout(() => setDebounced(value), ms);
    return () => clearTimeout(handler);
}, [value, ms]);

  return debounced;
}

export default function SearchBox() {
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const [text, setText] = useState(params.get('q') ?? '');
  const [items, setItems] = useState<Card[]>([]);
  const debounced = useDebounced(text, 250);
  
  useEffect(() => {
    const q = params.get('q') ?? '';
    setText(q);
  }, [params]);

  useEffect(() => {
    const controller = new AbortController();

    if (debounced.trim().length >= 2) {
      api<{ items: Card[] }>(
        `/api/search?q=${encodeURIComponent(debounced.trim())}&limit=6`,
      { signal: controller.signal }).then(r => setItems(r.items)).catch(() => { if (!controller.signal.aborted) setItems([]); });
    } else {
      setItems([]);
    }
    return () => controller.abort();
  }, [debounced]);

  function submit(e: FormEvent) {
    e.preventDefault();
    const q = text.trim();
    navigate(q ? `/store?q=${encodeURIComponent(q)}` : '/store');
  }

  return (
    <form className="search" role="search" onSubmit={submit}>
      <SearchIcon className="search-icon" />
      <input
        type="search"
        value={text}
        onChange={(e) => setText(e.target.value)}
        placeholder="Search for games, gift cards and more"
        aria-label="Search products"
      />
      {items.length > 0 && (
      <ul className="suggestions" role="listbox">
        {items.map((item) => (
          <li key={item.id} role="option">
            <Link to={`/p/${item.slug}`}>
            <span className="suggestion-name">{item.name}</span>
            <span className="suggestion-meta">{item.platform} . {formatCents(item.priceCents)}</span>
            </Link>
          </li>
        ))}
      </ul>
      )}
    </form>
  );
}
