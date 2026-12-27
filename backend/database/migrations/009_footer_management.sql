CREATE TABLE IF NOT EXISTS footer_settings (
  id TINYINT UNSIGNED PRIMARY KEY,
  store_name VARCHAR(160) NOT NULL DEFAULT '',
  brand_tagline VARCHAR(160) NULL,
  store_address TEXT NULL,
  maps_url VARCHAR(1000) NULL,
  phone VARCHAR(80) NULL,
  whatsapp VARCHAR(80) NULL,
  whatsapp_label VARCHAR(100) NULL,
  email VARCHAR(254) NULL,
  business_hours VARCHAR(500) NULL,
  business_hours_label VARCHAR(100) NULL DEFAULT 'Business Hours',
  maps_label VARCHAR(100) NULL DEFAULT 'View store location',
  logo_url VARCHAR(1000) NULL,
  description TEXT NULL,
  copyright_text VARCHAR(255) NULL,
  store_name_enabled TINYINT(1) NOT NULL DEFAULT 1,
  brand_tagline_enabled TINYINT(1) NOT NULL DEFAULT 1,
  address_enabled TINYINT(1) NOT NULL DEFAULT 1,
  maps_enabled TINYINT(1) NOT NULL DEFAULT 1,
  phone_enabled TINYINT(1) NOT NULL DEFAULT 1,
  whatsapp_enabled TINYINT(1) NOT NULL DEFAULT 1,
  email_enabled TINYINT(1) NOT NULL DEFAULT 1,
  business_hours_enabled TINYINT(1) NOT NULL DEFAULT 1,
  logo_enabled TINYINT(1) NOT NULL DEFAULT 1,
  description_enabled TINYINT(1) NOT NULL DEFAULT 1,
  copyright_enabled TINYINT(1) NOT NULL DEFAULT 1,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS footer_sections (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  section_key VARCHAR(80) NULL UNIQUE,
  title VARCHAR(160) NOT NULL,
  kind ENUM('links','support','social','payment','information','custom') NOT NULL DEFAULT 'links',
  placement ENUM('main','bottom') NOT NULL DEFAULT 'main',
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_footer_sections_visible_sort (is_enabled, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS footer_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  section_id BIGINT UNSIGNED NOT NULL,
  label VARCHAR(190) NOT NULL,
  url VARCHAR(1000) NULL,
  image_url VARCHAR(1000) NULL,
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_footer_items_visible_sort (section_id, is_enabled, sort_order),
  CONSTRAINT fk_footer_items_section FOREIGN KEY (section_id) REFERENCES footer_sections(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO footer_settings (
  id, store_name, brand_tagline, whatsapp, whatsapp_label, business_hours,
  business_hours_label, maps_label, description, copyright_text
) VALUES (
  1, 'Rudranjali Store', 'Bhakti Store', '918637824619', 'WhatsApp Us',
  'Mon - Sat: 10:00 AM - 8:00 PM', 'Business Hours', 'View store location',
  'Premium handcrafted dresses, accessories & singhasan for Laddu Gopal. Made with love and devotion for your deities.',
  '© {year} {store}. Handcrafted with Devotion.'
);

INSERT INTO footer_sections (section_key, title, kind, is_enabled, sort_order)
SELECT 'quick-links', 'Quick Links', 'links', 1, 10
WHERE NOT EXISTS (SELECT 1 FROM footer_sections WHERE section_key = 'quick-links');
INSERT INTO footer_sections (section_key, title, kind, is_enabled, sort_order)
SELECT 'specialities', 'Specialities', 'links', 1, 20
WHERE NOT EXISTS (SELECT 1 FROM footer_sections WHERE section_key = 'specialities');
INSERT INTO footer_sections (section_key, title, kind, is_enabled, sort_order)
SELECT 'support', 'Support', 'support', 1, 30
WHERE NOT EXISTS (SELECT 1 FROM footer_sections WHERE section_key = 'support');
INSERT INTO footer_sections (section_key, title, kind, placement, is_enabled, sort_order)
SELECT 'legal-links', 'Legal links', 'information', 'bottom', 1, 10
WHERE NOT EXISTS (SELECT 1 FROM footer_sections WHERE section_key = 'legal-links');

INSERT INTO footer_items (section_id, label, url, sort_order)
SELECT fs.id, links.label, links.url, links.sort_order
FROM footer_sections fs
CROSS JOIN (
  SELECT 'All Products' AS label, '/products' AS url, 10 AS sort_order
  UNION ALL SELECT 'Dresses', '/category/dresses', 20
  UNION ALL SELECT 'Accessories', '/category/accessories', 30
  UNION ALL SELECT 'Singhasan', '/category/singhasan', 40
) links
WHERE fs.section_key = 'quick-links'
  AND NOT EXISTS (SELECT 1 FROM footer_items WHERE section_id = fs.id);

INSERT INTO footer_items (section_id, label, url, sort_order)
SELECT fs.id, links.label, links.url, links.sort_order
FROM footer_sections fs
CROSS JOIN (
  SELECT 'Festival Special' AS label, '/category/festival' AS url, 10 AS sort_order
  UNION ALL SELECT 'Bestsellers', '/products?bestseller=true', 20
  UNION ALL SELECT 'New Arrivals', '/products?new=true', 30
  UNION ALL SELECT 'Shringar & Jewelry', '/category/jewelry', 40
) links
WHERE fs.section_key = 'specialities'
  AND NOT EXISTS (SELECT 1 FROM footer_items WHERE section_id = fs.id);

INSERT INTO footer_items (section_id, label, url, sort_order)
SELECT fs.id, links.label, links.url, links.sort_order
FROM footer_sections fs
CROSS JOIN (
  SELECT 'Privacy Policy' AS label, '/privacy' AS url, 10 AS sort_order
  UNION ALL SELECT 'Terms of Service', '/terms', 20
) links
WHERE fs.section_key = 'legal-links'
  AND NOT EXISTS (SELECT 1 FROM footer_items WHERE section_id = fs.id);
