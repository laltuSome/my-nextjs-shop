ALTER TABLE product_bookings
  MODIFY COLUMN payment_type ENUM('booking','full','free_booking') NOT NULL,
  ADD COLUMN adjusted_booking_id BIGINT UNSIGNED NULL AFTER payment_type,
  ADD INDEX idx_product_bookings_adjusted_booking (adjusted_booking_id),
  ADD CONSTRAINT fk_product_bookings_adjusted_booking
    FOREIGN KEY (adjusted_booking_id) REFERENCES product_bookings(id) ON DELETE SET NULL;

INSERT INTO media (storage_path, original_name, mime_type, file_size, title, alt_text)
SELECT '/uploads/store-payment-qr.png', 'store-payment-qr.png', 'image/png', 193637,
       'Store UPI payment QR', 'Store UPI payment QR'
WHERE NOT EXISTS (
  SELECT 1 FROM media WHERE storage_path = '/uploads/store-payment-qr.png'
);

INSERT INTO website_settings (setting_key, setting_value, is_public)
VALUES (
  'product_payments',
  JSON_OBJECT('bookingEnabled', true, 'bookingAmount', 1, 'fullPaymentEnabled', true, 'qrImage', '/uploads/store-payment-qr.png'),
  1
)
ON DUPLICATE KEY UPDATE
  setting_value = JSON_SET(setting_value, '$.bookingAmount', 1, '$.qrImage', '/uploads/store-payment-qr.png'),
  is_public = 1;
