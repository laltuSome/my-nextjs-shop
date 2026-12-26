CREATE TABLE IF NOT EXISTS puja_presets (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  slug VARCHAR(190) NOT NULL UNIQUE,
  item_slugs JSON NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO puja_items (bengali_name, english_name, slug, category, default_unit, available_units, default_quantity, sort_order, is_active) VALUES
('সিঁদুর', 'Sindoor', 'sindoor', 'Puja essentials', 'gram', '["gram","packet"]', 50, 10, 1),
('জবা ফুল', 'Joba Phool', 'joba-phool', 'Flowers', 'piece', '["piece","bunch"]', 108, 20, 1),
('ঘি', 'Ghee', 'ghee', 'Puja essentials', 'gram', '["gram","kg"]', 250, 30, 1),
('বেল পাতা', 'Bel Pata', 'bel-pata', 'Leaves', 'piece', '["piece","bunch"]', 108, 40, 1),
('চন্দন', 'Chandan', 'chandan', 'Puja essentials', 'gram', '["gram","packet"]', 25, 50, 1),
('আল্পনার রং', 'Alpona Color', 'alpona-color', 'Puja essentials', 'packet', '["packet"]', 1, 60, 1),
('খড়ি মাটি', 'Khori Mati', 'khori-mati', 'Puja essentials', 'packet', '["packet"]', 2, 70, 1),
('ধানের ছড়া', 'Dhaner Chora', 'dhaner-chora', 'Puja essentials', 'piece', '["piece","bunch"]', 5, 80, 1),
('ধূপ', 'Dhup', 'dhup', 'Puja essentials', 'packet', '["packet"]', 1, 90, 1),
('প্রদীপ', 'Prodeep', 'prodeep', 'Puja essentials', 'piece', '["piece","packet"]', 5, 100, 1);

INSERT IGNORE INTO puja_presets (name, slug, item_slugs, sort_order, is_active) VALUES
('Kali Puja', 'kali-puja', '["sindoor","joba-phool","ghee","dhup","prodeep"]', 10, 1),
('Durga Puja', 'durga-puja', '["ghee","bel-pata","chandan","dhup","prodeep"]', 20, 1),
('Laxmi Puja', 'laxmi-puja', '["sindoor","ghee","khori-mati","dhaner-chora","dhup","prodeep"]', 30, 1);

INSERT IGNORE INTO website_settings (setting_key, setting_value, is_public) VALUES
('store_profile', '{"name":"Rudranjali Store","currency":"INR","country":"IN","whatsapp":"918637824619"}', 1);
