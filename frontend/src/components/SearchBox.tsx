import { useEffect, useState, type FormEvent } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { SearchIcon } from './Icons';
import type { ProductCard as Card } from '../lib/types';
import { api } from '../lib/api';

/**
 * The search field in the header, available on every page.
 * Submitting goes to /store?q=..., where the results are shown.
 *
 * TODO (together): the live suggestions dropdown - debounce the typing, call /api/search?q=...&limit=6,
 * cancel the previous request when a new key is pressed, and handle keyboard up/down/enter.
 */
export default function SearchBox() {
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const [text, setText] = useState(params.get('q') ?? '');
  const [items, setItems] = useState<Card[]>([]);
  
  useEffect(() => {
    const q = params.get('q') ?? '';
    setText(q);
  }, [params]);

  useEffect(() => {
    if (text.trim().length >= 2) {
      api<{ items: Card[] }>(`/api/search?q=${encodeURIComponent(text.trim())}&limit=6`)
    } else {
      const controller = new AbortController();
    }
  }, [text]);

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
    </form>
  );
}
