import type { CSSProperties } from 'react';

/** The seed data has no cover images, so each product gets a stable gradient derived from its name. */
export function coverStyle(name: string): CSSProperties {
  let h = 0;
  for (const ch of name) h = (h * 31 + ch.charCodeAt(0)) % 360;
  return { background: `linear-gradient(145deg, hsl(${h} 70% 42%), hsl(${(h + 50) % 360} 65% 22%))` };
}
