import { createContext, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';

export interface CartItem {
  offerId: number;
  productSlug: string;
  productName: string;
  platform: string;
  region: string;
  sellerName: string;
  priceCents: number;   // the price the buyer SAW; checkout re-checks it against the server
  quantity: number;
}

interface CartValue {
  items: CartItem[];
  count: number;
  totalCents: number;
  add: (item: Omit<CartItem, 'quantity'>, quantity?: number) => void;
  setQuantity: (offerId: number, quantity: number) => void;
  remove: (offerId: number) => void;
  clear: () => void;
  replace: (items: CartItem[]) => void;   // used by the cart page to re-sync prices and stock with the server
}

const STORAGE_KEY = 'keystone.cart';
const MAX_QUANTITY = 10; // same limit the API enforces

function load(): CartItem[] {
  try {
    const raw = localStorage.getItem(STORAGE_KEY);
    return raw ? (JSON.parse(raw) as CartItem[]) : [];
  } catch {
    return [];
  }
}

const CartContext = createContext<CartValue | null>(null);

export function CartProvider({ children }: { children: ReactNode }) {
  const [items, setItems] = useState<CartItem[]>(load);

  // The cart lives in the browser, so guests can fill it before signing in.
  useEffect(() => {
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(items));
    } catch {
      /* storage full or blocked: the cart still works for this visit */
    }
  }, [items]);

  const value = useMemo<CartValue>(() => ({
    items,
    count: items.reduce((n, i) => n + i.quantity, 0),
    totalCents: items.reduce((sum, i) => sum + i.priceCents * i.quantity, 0),
    add: (item, quantity = 1) =>
      setItems((cur) => {
        const existing = cur.find((i) => i.offerId === item.offerId);
        if (!existing) return [...cur, { ...item, quantity: Math.min(quantity, MAX_QUANTITY) }];
        return cur.map((i) =>
          i.offerId === item.offerId
            ? { ...i, priceCents: item.priceCents, quantity: Math.min(i.quantity + quantity, MAX_QUANTITY) }
            : i,
        );
      }),
    setQuantity: (offerId, quantity) =>
      setItems((cur) =>
        cur.map((i) => (i.offerId === offerId ? { ...i, quantity: Math.max(1, Math.min(quantity, MAX_QUANTITY)) } : i)),
      ),
    remove: (offerId) => setItems((cur) => cur.filter((i) => i.offerId !== offerId)),
    clear: () => setItems([]),
    replace: (next) => setItems(next),
  }), [items]);

  return <CartContext.Provider value={value}>{children}</CartContext.Provider>;
}

export function useCart(): CartValue {
  const ctx = useContext(CartContext);
  if (!ctx) throw new Error('useCart must be used inside <CartProvider>');
  return ctx;
}
