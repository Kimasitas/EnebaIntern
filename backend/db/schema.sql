-- Marketplace schema (PostgreSQL). Prices are integer cents to avoid float rounding.

CREATE EXTENSION IF NOT EXISTS pg_trgm;   -- typo-tolerant / partial-name search

CREATE TABLE users (
    id            BIGSERIAL PRIMARY KEY,
    email         TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    created_at    TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE sellers (
    id     BIGSERIAL PRIMARY KEY,
    name   TEXT NOT NULL,
    rating NUMERIC(2,1) NOT NULL DEFAULT 5.0
);

-- A product = one game on one platform in one region.
CREATE TABLE products (
    id           BIGSERIAL PRIMARY KEY,
    slug         TEXT NOT NULL UNIQUE,
    name         TEXT NOT NULL,
    description  TEXT NOT NULL DEFAULT '',
    platform     TEXT NOT NULL,            -- e.g. 'PC', 'PlayStation', 'Xbox', 'Nintendo'
    region       TEXT NOT NULL,            -- e.g. 'Global', 'Europe', 'North America'
    cover_url    TEXT,
    sales_count  INTEGER NOT NULL DEFAULT 0,   -- drives "best sellers"
    created_at   TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX products_platform_idx ON products (platform);
CREATE INDEX products_region_idx   ON products (region);
CREATE INDEX products_name_trgm    ON products USING gin (name gin_trgm_ops);

-- One seller's listing of one product.
CREATE TABLE offers (
    id                  BIGSERIAL PRIMARY KEY,
    product_id          BIGINT NOT NULL REFERENCES products(id) ON DELETE CASCADE,
    seller_id           BIGINT NOT NULL REFERENCES sellers(id),
    price_cents         INTEGER NOT NULL CHECK (price_cents > 0),
    original_price_cents INTEGER,          -- set when discounted; drives "deals"
    created_at          TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX offers_product_price_idx ON offers (product_id, price_cents);

-- The stock: one row per sellable digital key.
CREATE TABLE keys (
    id         BIGSERIAL PRIMARY KEY,
    offer_id   BIGINT NOT NULL REFERENCES offers(id) ON DELETE CASCADE,
    key_value  TEXT NOT NULL,
    status     TEXT NOT NULL DEFAULT 'available' CHECK (status IN ('available', 'sold')),
    sold_at    TIMESTAMPTZ
);

-- Partial index: only available keys, so the claim query stays fast as sold keys pile up.
CREATE INDEX keys_available_idx ON keys (offer_id) WHERE status = 'available';

CREATE TABLE orders (
    id          BIGSERIAL PRIMARY KEY,
    user_id     BIGINT NOT NULL REFERENCES users(id),
    total_cents INTEGER NOT NULL,
    created_at  TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE order_items (
    id          BIGSERIAL PRIMARY KEY,
    order_id    BIGINT NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
    offer_id    BIGINT NOT NULL REFERENCES offers(id),
    key_id      BIGINT NOT NULL UNIQUE REFERENCES keys(id),   -- UNIQUE: a key can never be delivered twice
    price_cents INTEGER NOT NULL      -- price paid, frozen at purchase time
);

CREATE INDEX orders_user_idx ON orders (user_id, created_at DESC);

-- Homepage banner block (the one block with hand-authored content).
CREATE TABLE banners (
    id         BIGSERIAL PRIMARY KEY,
    title      TEXT NOT NULL,
    subtitle   TEXT,
    image_url  TEXT,
    link_url   TEXT NOT NULL,
    position   INTEGER NOT NULL DEFAULT 0,
    active     BOOLEAN NOT NULL DEFAULT true
);
