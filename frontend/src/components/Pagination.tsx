interface Props {
  page: number;
  totalPages: number;
  onPage: (page: number) => void;
}

/** 1 … 4 5 [6] 7 8 … 20 - always the first, the last and a window around the current page. */
function pageList(page: number, total: number): (number | '…')[] {
  const keep = new Set([1, total, page - 1, page, page + 1]);
  const out: (number | '…')[] = [];
  let prev = 0;
  for (const n of [...keep].filter((n) => n >= 1 && n <= total).sort((a, b) => a - b)) {
    if (n - prev > 1) out.push('…');
    out.push(n);
    prev = n;
  }
  return out;
}

export default function Pagination({ page, totalPages, onPage }: Props) {
  if (totalPages <= 1) return null;
  return (
    <nav className="pagination" aria-label="Pages">
      <button disabled={page <= 1} onClick={() => onPage(page - 1)}>‹</button>
      {pageList(page, totalPages).map((n, i) =>
        n === '…'
          ? <span key={`gap${i}`}>…</span>
          : <button key={n} aria-current={n === page} onClick={() => onPage(n)}>{n}</button>
      )}
      <button disabled={page >= totalPages} onClick={() => onPage(page + 1)}>›</button>
    </nav>
  );
}
