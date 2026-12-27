<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use PDO;

final class ProductBookingController
{
    public static function settings(Request $request): never
    {
        $settings = self::paymentSettings(Database::connection());
        Response::json([
            'settings' => [
                'bookingEnabled' => $settings['bookingEnabled'],
                'bookingAmount' => $settings['bookingAmount'],
                'fullPaymentEnabled' => $settings['fullPaymentEnabled'],
                'qrImage' => $settings['qrImage'],
            ],
        ]);
    }

    public static function create(Request $request): never
    {
        $productId = filter_var($request->body['productId'] ?? null, FILTER_VALIDATE_INT);
        $rawVariationId = $request->body['variationId'] ?? '';
        $variationId = $rawVariationId === null || $rawVariationId === '' ? null : filter_var($rawVariationId, FILTER_VALIDATE_INT);
        $paymentType = (string)($request->body['paymentType'] ?? '');
        $name = trim((string)($request->body['name'] ?? ''));
        $phone = preg_replace('/[^0-9+]/', '', (string)($request->body['phone'] ?? ''));
        if ($productId === false || $productId < 1 || ($variationId !== null && ($variationId === false || $variationId < 1))
            || !in_array($paymentType, ['booking', 'full'], true)
            || $name === '' || mb_strlen($name) > 160 || strlen($phone) < 10 || strlen($phone) > 16) {
            Response::json(['error' => 'validation_error', 'message' => 'Enter your name and valid phone, then choose a product option and payment amount.'], 422);
        }

        $db = Database::connection();
        $db->beginTransaction();
        try {
            $settings = self::paymentSettings($db, true);
            if ($paymentType === 'full' && !$settings['fullPaymentEnabled']) {
                $db->rollBack();
                Response::json(['error' => 'full_payment_disabled', 'message' => 'Full product payment is currently disabled.'], 409);
            }
            if ($paymentType === 'booking' && $settings['bookingEnabled'] && $settings['qrImage'] === '') {
                $db->rollBack();
                Response::json(['error' => 'payments_unavailable', 'message' => 'The store payment QR has not been configured yet. Please contact the store.'], 409);
            }

            $productQuery = $db->prepare("SELECT id, name, slug, sku, price, sale_price, stock, color, material, size FROM products WHERE id = ? AND status = 'published' LIMIT 1 FOR UPDATE");
            $productQuery->execute([$productId]);
            $product = $productQuery->fetch();
            if (!$product) {
                $db->rollBack();
                Response::json(['error' => 'not_found', 'message' => 'Product not found.'], 404);
            }

            $variantCount = $db->prepare('SELECT COUNT(*) FROM product_variations WHERE product_id = ? AND is_active = 1');
            $variantCount->execute([$productId]);
            if ((int)$variantCount->fetchColumn() > 0 && $variationId === null) {
                $db->rollBack();
                Response::json(['error' => 'variation_required', 'message' => 'Choose an available product variation.'], 422);
            }

            $variation = null;
            if ($variationId !== null) {
                $variationQuery = $db->prepare('SELECT id, sku, color, material, size, price, sale_price, stock FROM product_variations WHERE id = ? AND product_id = ? AND is_active = 1 LIMIT 1 FOR UPDATE');
                $variationQuery->execute([$variationId, $productId]);
                $variation = $variationQuery->fetch();
                if (!$variation) {
                    $db->rollBack();
                    Response::json(['error' => 'invalid_variation', 'message' => 'That product variation is no longer available. Refresh and choose again.'], 409);
                }
            }

            $regularPrice = (float)($variation['price'] ?? $product['price']);
            $salePrice = $variation['sale_price'] ?? $product['sale_price'];
            $unitPrice = $salePrice !== null && (float)$salePrice > 0 && (float)$salePrice < $regularPrice
                ? (float)$salePrice
                : $regularPrice;
            $variationFields = [
                'color' => $variation['color'] ?? $product['color'],
                'material' => $variation['material'] ?? $product['material'],
                'size' => $variation['size'] ?? $product['size'],
            ];
            foreach (['color', 'material', 'size'] as $field) {
                if ($variationFields[$field] === null) $variationFields[$field] = $product[$field];
            }
            $adjustedBookingId = null;
            $depositApplied = 0.0;
            if ($paymentType === 'full') {
                $depositQuery = $db->prepare(
                    "SELECT deposit.id, deposit.amount_due
                     FROM product_bookings AS deposit
                     WHERE deposit.phone = ?
                       AND deposit.product_id = ?
                       AND deposit.variation_id <=> ?
                       AND deposit.payment_type = 'booking'
                       AND deposit.payment_status = 'confirmed'
                       AND deposit.amount_due > 0
                       AND deposit.adjusted_booking_id IS NULL
                       AND NOT EXISTS (
                           SELECT 1 FROM product_bookings AS applied
                           WHERE applied.adjusted_booking_id = deposit.id
                             AND applied.payment_status <> 'cancelled'
                       )
                     ORDER BY deposit.id
                     LIMIT 1
                     FOR UPDATE"
                );
                $depositQuery->execute([$phone, $productId, $variation['id'] ?? null]);
                $deposit = $depositQuery->fetch();
                if ($deposit) {
                    $adjustedBookingId = (int)$deposit['id'];
                    $depositApplied = min((float)$deposit['amount_due'], $unitPrice);
                }
            }

            $storedPaymentType = $paymentType;
            if ($paymentType === 'booking' && !$settings['bookingEnabled']) {
                $storedPaymentType = 'free_booking';
                $amountDue = 0.0;
            } elseif ($paymentType === 'booking') {
                $amountDue = $settings['bookingAmount'];
            } else {
                $amountDue = max(0, round($unitPrice - $depositApplied, 2));
            }

            $availableStock = (int)($variation['stock'] ?? $product['stock']);
            if ($availableStock < 1 && $adjustedBookingId === null) {
                $db->rollBack();
                Response::json(['error' => 'out_of_stock', 'message' => 'This product variation is out of stock.'], 409);
            }

            if ($amountDue > $unitPrice) {
                $db->rollBack();
                Response::json(['error' => 'booking_amount_too_high', 'message' => 'The configured booking amount exceeds this variation price. Please choose full payment or contact the store.'], 409);
            }
            if ($storedPaymentType === 'booking' && $amountDue >= $unitPrice) {
                $db->rollBack();
                Response::json(['error' => 'booking_amount_not_applicable', 'message' => 'The configured booking amount is the same as this product price. Please use full payment.'], 409);
            }
            if ($amountDue > 0 && $settings['qrImage'] === '') {
                $db->rollBack();
                Response::json(['error' => 'payments_unavailable', 'message' => 'The store payment QR has not been configured yet. Please contact the store.'], 409);
            }

            $status = $amountDue === 0.0 ? 'confirmed' : 'awaiting_payment';
            if ($storedPaymentType === 'free_booking' || ($storedPaymentType === 'full' && $amountDue === 0.0 && $adjustedBookingId === null)) {
                if ($variation !== null) {
                    $reserve = $db->prepare('UPDATE product_variations SET stock = stock - 1 WHERE id = ? AND product_id = ? AND is_active = 1 AND stock > 0');
                    $reserve->execute([$variation['id'], $productId]);
                } else {
                    $reserve = $db->prepare('UPDATE products SET stock = stock - 1 WHERE id = ? AND stock > 0');
                    $reserve->execute([$productId]);
                }
                if ($reserve->rowCount() !== 1) {
                    $db->rollBack();
                    Response::json(['error' => 'out_of_stock', 'message' => 'This product variation is out of stock.'], 409);
                }
            }

            $insert = $db->prepare('INSERT INTO product_bookings (product_id, variation_id, product_name, product_slug, sku_snapshot, color, material, size, unit_price, payment_type, adjusted_booking_id, amount_due, qr_image_url, customer_name, phone, payment_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $insert->execute([
                $productId,
                $variation['id'] ?? null,
                $product['name'],
                $product['slug'],
                $variation['sku'] ?? $product['sku'],
                $variationFields['color'],
                $variationFields['material'],
                $variationFields['size'],
                $unitPrice,
                $storedPaymentType,
                $adjustedBookingId,
                $amountDue,
                $settings['qrImage'],
                $name,
                $phone,
                $status,
            ]);
            $bookingId = (int)$db->lastInsertId();
            $db->commit();
            Response::json([
                'booking' => [
                    'id' => $bookingId,
                    'status' => $status,
                    'amountDue' => $amountDue,
                    'unitPrice' => $unitPrice,
                    'depositApplied' => $depositApplied,
                    'paymentType' => $storedPaymentType,
                    'qrImage' => $settings['qrImage'],
                ],
                'message' => $storedPaymentType === 'free_booking'
                    ? 'Your free booking is confirmed and one unit has been reserved.'
                    : ($amountDue === 0.0
                        ? ($depositApplied > 0
                            ? 'Your confirmed booking deposit covers the current product price; no further payment is due.'
                            : 'Your product booking is confirmed; no payment is due.')
                        : 'Scan the store QR, pay the exact amount shown, then submit your transaction reference. The store will confirm after manual verification.'),
            ], 201);
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }

    public static function submitPayment(Request $request, array $params): never
    {
        $bookingId = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
        $reference = trim((string)($request->body['reference'] ?? ''));
        if ($bookingId === false || $bookingId < 1 || !preg_match('/^[A-Za-z0-9][A-Za-z0-9 _-]{5,99}$/', $reference)) {
            Response::json(['error' => 'validation_error', 'message' => 'Enter a valid payment transaction reference (6–100 letters or numbers).'], 422);
        }
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $query = $db->prepare('SELECT payment_status FROM product_bookings WHERE id = ? LIMIT 1 FOR UPDATE');
            $query->execute([$bookingId]);
            $status = $query->fetchColumn();
            if ($status === false) {
                $db->rollBack();
                Response::json(['error' => 'not_found', 'message' => 'Booking not found.'], 404);
            }
            if (!in_array($status, ['awaiting_payment', 'rejected'], true)) {
                $db->rollBack();
                Response::json(['error' => 'invalid_booking_state', 'message' => 'This booking is not accepting another payment reference.'], 409);
            }
            $duplicate = $db->prepare('SELECT id FROM product_bookings WHERE payment_reference = ? AND id <> ? LIMIT 1');
            $duplicate->execute([$reference, $bookingId]);
            if ($duplicate->fetchColumn()) {
                $db->rollBack();
                Response::json(['error' => 'duplicate_reference', 'message' => 'This payment reference has already been submitted.'], 409);
            }
            $update = $db->prepare("UPDATE product_bookings SET payment_reference = ?, payment_status = 'awaiting_review' WHERE id = ?");
            $update->execute([$reference, $bookingId]);
            $db->commit();
            Response::json([
                'booking' => ['id' => $bookingId, 'status' => 'awaiting_review'],
                'message' => 'Payment reference received. Your booking is not confirmed until the store verifies the payment.',
            ]);
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }

    private static function paymentSettings(PDO $db, bool $lock = false): array
    {
        $query = $db->prepare('SELECT setting_value FROM website_settings WHERE setting_key = ? LIMIT 1' . ($lock ? ' FOR UPDATE' : ''));
        $query->execute(['product_payments']);
        $saved = json_decode((string)($query->fetchColumn() ?: '{}'), true);
        $saved = is_array($saved) ? $saved : [];
        $bookingAmount = filter_var($saved['bookingAmount'] ?? 1, FILTER_VALIDATE_FLOAT);
        if ($bookingAmount === false || $bookingAmount <= 0 || $bookingAmount > 100000) $bookingAmount = 1.0;
        $qrImage = CmsAdminController::safeUrlValue($saved['qrImage'] ?? '', 1000) ?: '';
        if ($qrImage !== '' && !preg_match('#^https?://#i', $qrImage)) {
            $base = rtrim((string)(getenv('APP_URL') ?: ''), '/');
            $qrImage = $base === '' ? Response::url($qrImage) : $base . '/' . ltrim($qrImage, '/');
        }
        return [
            'bookingEnabled' => (bool)($saved['bookingEnabled'] ?? true),
            'bookingAmount' => round((float)$bookingAmount, 2),
            'fullPaymentEnabled' => (bool)($saved['fullPaymentEnabled'] ?? true),
            'qrImage' => $qrImage,
        ];
    }
}
