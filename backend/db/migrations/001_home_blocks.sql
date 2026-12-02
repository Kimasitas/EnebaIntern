-- Run once on a database created before home_blocks existed.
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

INSERT INTO home_blocks (type, title, endpoint, position, active) VALUES
  ('banner_carousel', '', '/api/home/banners', 0, 1),
  ('product_row', 'Best sellers', '/api/home/best-sellers', 1, 1),
  ('product_row', 'Hot deals', '/api/home/deals', 2, 1),
  ('product_row', 'New arrivals', '/api/home/new-releases', 3, 1);
