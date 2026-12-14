ALTER TABLE products
  ADD COLUMN IF NOT EXISTS coupon_eligible TINYINT(1) NOT NULL DEFAULT 1 AFTER active,
  ADD COLUMN IF NOT EXISTS commission_eligible TINYINT(1) NOT NULL DEFAULT 1 AFTER coupon_eligible,
  ADD COLUMN IF NOT EXISTS featured_order INT NOT NULL DEFAULT 100 AFTER commission_eligible;

ALTER TABLE orders
  ADD UNIQUE KEY IF NOT EXISTS uq_orders_tracking_hash (tracking_token_hash);

ALTER TABLE creators
  ADD COLUMN IF NOT EXISTS archived_at DATETIME NULL AFTER active;

CREATE TABLE IF NOT EXISTS media (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id BIGINT UNSIGNED NULL,
  variant_id BIGINT UNSIGNED NULL,
  path VARCHAR(255) NOT NULL,
  alt VARCHAR(220) NOT NULL,
  is_demo TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 100,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_media_product (product_id, sort_order),
  INDEX idx_media_variant (variant_id, sort_order),
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY (variant_id) REFERENCES variants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
