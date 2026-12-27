ALTER TABLE product_variations
  ADD COLUMN material VARCHAR(120) NULL AFTER color,
  ADD COLUMN image_url VARCHAR(1000) NULL AFTER sale_price,
  ADD INDEX idx_product_variations_active (product_id, is_active);

CREATE TABLE IF NOT EXISTS product_attribute_options (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  attribute_type ENUM('color','material','size') NOT NULL,
  option_value VARCHAR(120) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_product_attribute_option (attribute_type, option_value),
  INDEX idx_product_attribute_active (attribute_type, is_active, sort_order, option_value)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO product_attribute_options (attribute_type, option_value)
SELECT 'color', color FROM products WHERE color IS NOT NULL AND TRIM(color) <> ''
UNION
SELECT 'material', material FROM products WHERE material IS NOT NULL AND TRIM(material) <> ''
UNION
SELECT 'size', size FROM products WHERE size IS NOT NULL AND TRIM(size) <> '';

CREATE TABLE IF NOT EXISTS product_bookings (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id BIGINT UNSIGNED NULL,
  variation_id BIGINT UNSIGNED NULL,
  product_name VARCHAR(220) NOT NULL,
  product_slug VARCHAR(220) NOT NULL,
  sku_snapshot VARCHAR(100) NULL,
  color VARCHAR(120) NULL,
  material VARCHAR(120) NULL,
  size VARCHAR(80) NULL,
  quantity TINYINT UNSIGNED NOT NULL DEFAULT 1,
  unit_price DECIMAL(12,2) NOT NULL,
  payment_type ENUM('booking','full') NOT NULL,
  amount_due DECIMAL(12,2) NOT NULL,
  qr_image_url VARCHAR(1000) NOT NULL,
  customer_name VARCHAR(160) NOT NULL,
  phone VARCHAR(24) NOT NULL,
  payment_reference VARCHAR(100) NULL,
  payment_status ENUM('awaiting_payment','awaiting_review','confirmed','rejected','cancelled') NOT NULL DEFAULT 'awaiting_payment',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_product_bookings_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL,
  CONSTRAINT fk_product_bookings_variation FOREIGN KEY (variation_id) REFERENCES product_variations(id) ON DELETE SET NULL,
  UNIQUE KEY uq_product_booking_payment_reference (payment_reference),
  INDEX idx_product_bookings_status_created (payment_status, created_at),
  INDEX idx_product_bookings_customer_phone (phone, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO website_settings (setting_key, setting_value, is_public) VALUES
  ('product_payments', '{"bookingEnabled":true,"bookingAmount":2,"fullPaymentEnabled":true,"qrImage":""}', 1);

INSERT IGNORE INTO products (name, slug, sku, short_description, description, price, stock, material, size, color, image_url, status, is_featured, is_bestseller, is_new_arrival)
VALUES
  ('Demo: Laddu Gopal Festive Poshak', 'demo-laddu-gopal-festive-poshak', 'DEMO-POSH-001', 'Sample product for testing color, size, material and price variations.', 'Demo item only. Replace its photos, details and prices with your real product information.', 499.00, 20, 'Cotton', '0', 'Red', '/images/image (6).jpg', 'published', 0, 0, 0),
  ('Demo: Radha Rani Silk Dress', 'demo-radha-rani-silk-dress', 'DEMO-POSH-002', 'Sample silk dress with selectable combinations.', 'Demo item only. Replace its photos, details and prices with your real product information.', 699.00, 20, 'Silk', '1', 'Pink', '/images/image (8).jpg', 'published', 0, 0, 0),
  ('Demo: Gopal Ji Velvet Poshak', 'demo-gopal-ji-velvet-poshak', 'DEMO-POSH-003', 'Sample velvet outfit with different variation prices.', 'Demo item only. Replace its photos, details and prices with your real product information.', 899.00, 20, 'Velvet', '2', 'Green', '/images/image (10).jpg', 'published', 0, 0, 0),
  ('Demo: Kanha Ji Cotton Dress', 'demo-kanha-ji-cotton-dress', 'DEMO-POSH-004', 'Sample cotton outfit for checking product options.', 'Demo item only. Replace its photos, details and prices with your real product information.', 399.00, 20, 'Cotton', '0', 'Yellow', '/images/image (9).jpg', 'published', 0, 0, 0)
;

INSERT IGNORE INTO product_categories (product_id, category_id)
SELECT p.id, c.id
FROM products p
JOIN categories c ON c.slug = 'dresses'
WHERE p.slug IN (
  'demo-laddu-gopal-festive-poshak',
  'demo-radha-rani-silk-dress',
  'demo-gopal-ji-velvet-poshak',
  'demo-kanha-ji-cotton-dress'
);

INSERT IGNORE INTO product_attribute_options (attribute_type, option_value, sort_order)
VALUES
  ('color', 'Red', 10), ('color', 'Blue', 20), ('color', 'Pink', 30), ('color', 'Green', 40), ('color', 'Yellow', 50),
  ('material', 'Cotton', 10), ('material', 'Silk', 20), ('material', 'Velvet', 30),
  ('size', '0', 10), ('size', '1', 20), ('size', '2', 30), ('size', '3', 40);

INSERT INTO product_variations (product_id, sku, color, material, size, price, sale_price, image_url, stock, is_active)
SELECT p.id, v.sku, v.color, v.material, v.size, v.price, v.sale_price, v.image_url, 5, 1
FROM (
  SELECT 'DEMO-POSH-001-R-C-0' AS sku, 'Red' AS color, 'Cotton' AS material, '0' AS size, 399.00 AS price, NULL AS sale_price, '/images/image (6).jpg' AS image_url
  UNION ALL SELECT 'DEMO-POSH-001-R-C-1', 'Red', 'Cotton', '1', 429.00, NULL, '/images/image (6).jpg'
  UNION ALL SELECT 'DEMO-POSH-001-R-S-0', 'Red', 'Silk', '0', 529.00, 499.00, '/images/image (6).jpg'
  UNION ALL SELECT 'DEMO-POSH-001-R-S-1', 'Red', 'Silk', '1', 559.00, 529.00, '/images/image (6).jpg'
  UNION ALL SELECT 'DEMO-POSH-001-B-C-0', 'Blue', 'Cotton', '0', 399.00, NULL, '/images/image (7).jpg'
  UNION ALL SELECT 'DEMO-POSH-001-B-C-1', 'Blue', 'Cotton', '1', 429.00, NULL, '/images/image (7).jpg'
  UNION ALL SELECT 'DEMO-POSH-001-B-S-0', 'Blue', 'Silk', '0', 529.00, 499.00, '/images/image (7).jpg'
  UNION ALL SELECT 'DEMO-POSH-001-B-S-1', 'Blue', 'Silk', '1', 559.00, 529.00, '/images/image (7).jpg'

  UNION ALL SELECT 'DEMO-POSH-002-P-S-1', 'Pink', 'Silk', '1', 699.00, 649.00, '/images/image (8).jpg'
  UNION ALL SELECT 'DEMO-POSH-002-P-S-2', 'Pink', 'Silk', '2', 729.00, 679.00, '/images/image (8).jpg'
  UNION ALL SELECT 'DEMO-POSH-002-P-V-1', 'Pink', 'Velvet', '1', 799.00, 749.00, '/images/image (8).jpg'
  UNION ALL SELECT 'DEMO-POSH-002-P-V-2', 'Pink', 'Velvet', '2', 829.00, 779.00, '/images/image (8).jpg'
  UNION ALL SELECT 'DEMO-POSH-002-R-S-1', 'Red', 'Silk', '1', 699.00, 649.00, '/images/image (11).jpg'
  UNION ALL SELECT 'DEMO-POSH-002-R-S-2', 'Red', 'Silk', '2', 729.00, 679.00, '/images/image (11).jpg'
  UNION ALL SELECT 'DEMO-POSH-002-R-V-1', 'Red', 'Velvet', '1', 799.00, 749.00, '/images/image (11).jpg'
  UNION ALL SELECT 'DEMO-POSH-002-R-V-2', 'Red', 'Velvet', '2', 829.00, 779.00, '/images/image (11).jpg'

  UNION ALL SELECT 'DEMO-POSH-003-G-V-2', 'Green', 'Velvet', '2', 899.00, 849.00, '/images/image (10).jpg'
  UNION ALL SELECT 'DEMO-POSH-003-G-V-3', 'Green', 'Velvet', '3', 929.00, 879.00, '/images/image (10).jpg'
  UNION ALL SELECT 'DEMO-POSH-003-G-S-2', 'Green', 'Silk', '2', 829.00, 799.00, '/images/image (10).jpg'
  UNION ALL SELECT 'DEMO-POSH-003-G-S-3', 'Green', 'Silk', '3', 859.00, 829.00, '/images/image (10).jpg'
  UNION ALL SELECT 'DEMO-POSH-003-B-V-2', 'Blue', 'Velvet', '2', 899.00, 849.00, '/images/image (7).jpg'
  UNION ALL SELECT 'DEMO-POSH-003-B-V-3', 'Blue', 'Velvet', '3', 929.00, 879.00, '/images/image (7).jpg'
  UNION ALL SELECT 'DEMO-POSH-003-B-S-2', 'Blue', 'Silk', '2', 829.00, 799.00, '/images/image (7).jpg'
  UNION ALL SELECT 'DEMO-POSH-003-B-S-3', 'Blue', 'Silk', '3', 859.00, 829.00, '/images/image (7).jpg'

  UNION ALL SELECT 'DEMO-POSH-004-Y-C-0', 'Yellow', 'Cotton', '0', 349.00, 329.00, '/images/image (9).jpg'
  UNION ALL SELECT 'DEMO-POSH-004-Y-C-1', 'Yellow', 'Cotton', '1', 379.00, 359.00, '/images/image (9).jpg'
  UNION ALL SELECT 'DEMO-POSH-004-Y-S-0', 'Yellow', 'Silk', '0', 449.00, 429.00, '/images/image (9).jpg'
  UNION ALL SELECT 'DEMO-POSH-004-Y-S-1', 'Yellow', 'Silk', '1', 479.00, 459.00, '/images/image (9).jpg'
  UNION ALL SELECT 'DEMO-POSH-004-P-C-0', 'Pink', 'Cotton', '0', 349.00, 329.00, '/images/image (8).jpg'
  UNION ALL SELECT 'DEMO-POSH-004-P-C-1', 'Pink', 'Cotton', '1', 379.00, 359.00, '/images/image (8).jpg'
  UNION ALL SELECT 'DEMO-POSH-004-P-S-0', 'Pink', 'Silk', '0', 449.00, 429.00, '/images/image (8).jpg'
  UNION ALL SELECT 'DEMO-POSH-004-P-S-1', 'Pink', 'Silk', '1', 479.00, 459.00, '/images/image (8).jpg'
) v
JOIN products p ON p.sku = SUBSTRING_INDEX(v.sku, '-', 3)
ON DUPLICATE KEY UPDATE
  product_id = VALUES(product_id),
  color = VALUES(color),
  material = VALUES(material),
  size = VALUES(size),
  price = VALUES(price),
  sale_price = VALUES(sale_price),
  image_url = VALUES(image_url),
  stock = VALUES(stock),
  is_active = VALUES(is_active);
