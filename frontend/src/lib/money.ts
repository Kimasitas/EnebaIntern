const eur = new Intl.NumberFormat('en-IE', { style: 'currency', currency: 'EUR' });

/** Prices are integer cents everywhere, formatted only here, at the last moment. */
export function formatCents(cents: number): string {
  return eur.format(cents / 100);
}

/** Percentage off, rounded, or null when there is no real discount. */
export function discountPercent(priceCents: number, originalCents: number | null): number | null {
  if (originalCents === null || originalCents <= priceCents) return null;
  return Math.round(((originalCents - priceCents) / originalCents) * 100);
}
