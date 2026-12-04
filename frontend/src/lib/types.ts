// Shapes of the JSON the PHP API returns. Kept in one place so a backend change shows up as a
// TypeScript error here, not as a blank screen at runtime.

export interface ProductCard {
  id: number;
  slug: string;
  name: string;
  platform: string;
  region: string;
  coverUrl: string | null;
  priceCents: number;          // cheapest in-stock offer
  originalCents: number | null; // that same offer's pre-discount price, if discounted
  offerCount: number;
}

export interface ProductPage {
  items: ProductCard[];
  total: number;
  page: number;
  perPage: number;
  totalPages: number;
}

export interface Offer {
  id: number;
  sellerName: string;
  sellerRating: number;
  priceCents: number;
  originalCents: number | null;
  keysLeft: number;
}

export interface ProductDetail {
  product: {
    id: number;
    slug: string;
    name: string;
    description: string;
    platform: string;
    region: string;
    coverUrl: string | null;
  };
  offers: Offer[];
}

export interface HomeBlock {
  id: number;
  type: 'banner_carousel' | 'product_row';
  title: string;
  endpoint: string;
}

export interface Banner {
  id: number;
  title: string;
  subtitle: string | null;
  imageUrl: string | null;
  linkUrl: string;
}

export interface OrderItem {
  productSlug: string;
  productName: string;
  platform: string;
  region: string;
  sellerName: string;
  priceCents: number;
  key: string;
}

export interface Order {
  id: number;
  totalCents: number;
  createdAt: string;
  items: OrderItem[];
}

export interface User {
  id: number;
  email: string;
}

export interface FacetValue {
  name: string;
  count: number;
}

export interface Filters {
  platforms: FacetValue[];
  regions: FacetValue[];
  minPriceCents: number;
  maxPriceCents: number;
}
