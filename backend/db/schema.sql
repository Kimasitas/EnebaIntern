-- Marketplace schema (MySQL 8+). Prices are integer cents to avoid float rounding.
-- InnoDB + utf8mb4 so foreign keys, transactions and row locks (SKIP LOCKED) work.

CREATE TABLE users (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email         VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sellers (
    id     BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name   VARCHAR(120) NOT NULL,
    rating DECIMAL(2,1) NOT NULL DEFAULT 5.0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- A product = one game on one platform in one region.
CREATE TABLE products (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug         VARCHAR(191) NOT NULL UNIQUE,
    name         VARCHAR(255) NOT NULL,
    description  TEXT NOT NULL,
    platform     VARCHAR(40) NOT NULL,         -- e.g. 'PC', 'PlayStation', 'Xbox', 'Nintendo'
    region       VARCHAR(40) NOT NULL,         -- e.g. 'Global', 'Europe', 'North America'
    cover_url    VARCHAR(500),
    sales_count  INT NOT NULL DEFAULT 0,       -- drives "best sellers"
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX products_platform_idx (platform),
    INDEX products_region_idx (region),
    INDEX products_sales_idx (sales_count)
    -- No FULLTEXT index: search is done in PHP (see src/Search/Scorer.php), which handles typos.
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One seller's listing of one product.
CREATE TABLE offers (
    id                   BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id           BIGINT UNSIGNED NOT NULL,
    seller_id            BIGINT UNSIGNED NOT NULL,
    price_cents          INT UNSIGNED NOT NULL CHECK (price_cents > 0),
    original_price_cents INT UNSIGNED NULL,    -- set when discounted; drives "deals"
    created_at           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX offers_product_price_idx (product_id, price_cents),
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (seller_id)  REFERENCES sellers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The stock: one row per sellable digital key.
CREATE TABLE `keys` (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offer_id   BIGINT UNSIGNED NOT NULL,
    key_value  VARCHAR(255) NOT NULL,
    status     ENUM('available', 'sold') NOT NULL DEFAULT 'available',
    sold_at    TIMESTAMP NULL,
    claim_token CHAR(32) NULL,   -- stamped by the checkout that claimed this key (see KeyClaimer)
    -- MySQL has no partial indexes; (offer_id, status) lets the claim query seek straight to available rows.
    INDEX keys_offer_status_idx (offer_id, status),
    INDEX keys_claim_idx (claim_token),
    FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE orders (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     BIGINT UNSIGNED NOT NULL,
    total_cents INT UNSIGNED NOT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX orders_user_idx (user_id, created_at),
    FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE order_items (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id    BIGINT UNSIGNED NOT NULL,
    offer_id    BIGINT UNSIGNED NOT NULL,
    key_id      BIGINT UNSIGNED NOT NULL UNIQUE,   -- UNIQUE: a key can never be delivered twice
    price_cents INT UNSIGNED NOT NULL,             -- price paid, frozen at purchase time
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (offer_id) REFERENCES offers(id),
    FOREIGN KEY (key_id)   REFERENCES `keys`(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Homepage banner block (the one block with hand-authored content).
CREATE TABLE banners (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title      VARCHAR(200) NOT NULL,
    subtitle   VARCHAR(300),
    image_url  VARCHAR(500),
    link_url   VARCHAR(500) NOT NULL,
    position   INT NOT NULL DEFAULT 0,
    active     TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Homepage layout. The frontend renders exactly these blocks, in this order, and each block
-- fetches its own content from its own endpoint. Nothing about the homepage is hardcoded there.
CREATE TABLE home_blocks (
    id        BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type      VARCHAR(40)  NOT NULL,              -- how the frontend draws it: banner_carousel | product_row
    title     VARCHAR(120) NOT NULL DEFAULT '',
    endpoint  VARCHAR(200) NOT NULL,              -- where this block loads its own content from
    position  INT NOT NULL DEFAULT 0,
    active    TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
