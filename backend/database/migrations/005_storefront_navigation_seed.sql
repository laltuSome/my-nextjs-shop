INSERT IGNORE INTO categories (name, slug, description, image_url, sort_order, is_active) VALUES
  ('Dresses', 'dresses', 'Handcrafted Laddu Gopal dresses and poshaks.', '/images/categories/dresses.jpg', 10, 1),
  ('Accessories', 'accessories', 'Accessories and shringar for Laddu Gopal.', '/images/categories/accessories.jpg', 20, 1),
  ('Singhasan', 'singhasan', 'Decorative singhasan and seating.', '/images/categories/singhasan.jpg', 30, 1),
  ('Festival', 'festival', 'Special collections for festivals and occasions.', '/images/categories/festival.jpg', 40, 1);

INSERT IGNORE INTO menus (name, location, is_active) VALUES ('Main navigation', 'header', 1);

INSERT INTO menu_items (menu_id, parent_id, label, url, sort_order, is_active)
SELECT m.id, NULL, defaults.label, defaults.url, defaults.sort_order, 1
FROM menus m
CROSS JOIN (
  SELECT 'Home' AS label, '/' AS url, 0 AS sort_order
  UNION ALL SELECT 'Products', '/products', 1
  UNION ALL SELECT 'Puja Fardo', '/puja-fardo', 90
  UNION ALL
  SELECT c.name, CONCAT('/category/', c.slug), 10 + c.sort_order
  FROM categories c
  WHERE c.is_active = 1
) defaults
WHERE m.location = 'header'
  AND NOT EXISTS (SELECT 1 FROM menu_items existing WHERE existing.menu_id = m.id);
