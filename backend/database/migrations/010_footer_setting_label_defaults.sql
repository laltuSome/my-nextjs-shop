ALTER TABLE footer_settings
  MODIFY business_hours_label VARCHAR(100) NULL DEFAULT 'Business Hours',
  MODIFY maps_label VARCHAR(100) NULL DEFAULT 'View store location';

UPDATE footer_settings
SET business_hours_label = COALESCE(business_hours_label, 'Business Hours'),
    maps_label = COALESCE(maps_label, 'View store location')
WHERE id = 1;
