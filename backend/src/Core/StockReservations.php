<?php
declare(strict_types=1);

namespace Store\Core;

use PDO;
use RuntimeException;

final class StockReservations
{
    public static function release(PDO $db, int $orderId): bool
    {
        $query = $db->prepare('SELECT items,stock_released_at FROM orders WHERE id=? FOR UPDATE');
        $query->execute([$orderId]);
        $order = $query->fetch();
        if (!$order) return false;
        if ($order['stock_released_at'] !== null) return false;

        $items = Database::decode($order['items'], null);
        if (!is_array($items) || !array_is_list($items)) throw new RuntimeException('Order inventory data is invalid');
        foreach ($items as $item) {
            if (!is_array($item)) throw new RuntimeException('Order inventory item is invalid');
            $productId = filter_var($item['productId'] ?? null, FILTER_VALIDATE_INT);
            $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT);
            $variantId = $item['variantId'] ?? null;
            if ($productId === false || $productId < 1 || $quantity === false || $quantity < 1 || ($variantId !== null && (filter_var($variantId, FILTER_VALIDATE_INT) === false || (int)$variantId < 1))) {
                throw new RuntimeException('Order inventory item is invalid');
            }
            if ($variantId !== null) {
                $update = $db->prepare('UPDATE product_variants SET stock=stock+? WHERE id=? AND product_id=?');
                $update->execute([$quantity, (int)$variantId, $productId]);
            } else {
                $update = $db->prepare('UPDATE products SET stock=stock+? WHERE id=?');
                $update->execute([$quantity, $productId]);
            }
            if ($update->rowCount() !== 1) throw new RuntimeException('Reserved inventory item no longer exists');
        }
        $db->prepare('UPDATE orders SET stock_released_at=NOW() WHERE id=? AND stock_released_at IS NULL')->execute([$orderId]);
        return true;
    }

    public static function expire(PDO $db, int $batchSize = 100): int
    {
        $batchSize = max(1, min(500, $batchSize));
        $ids = $db->query("SELECT id FROM orders WHERE stock_released_at IS NULL AND (order_status='cancelled' OR (payment_method='upi' AND payment_status IN ('unpaid','rejected') AND expires_at IS NOT NULL AND expires_at<=NOW())) ORDER BY expires_at LIMIT {$batchSize}")->fetchAll(PDO::FETCH_COLUMN);
        $expired = 0;
        foreach ($ids as $id) {
            $db->beginTransaction();
            try {
                $query = $db->prepare("SELECT order_status FROM orders WHERE id=? AND (order_status='cancelled' OR (payment_method='upi' AND payment_status IN ('unpaid','rejected') AND expires_at IS NOT NULL AND expires_at<=NOW())) FOR UPDATE");
                $query->execute([(int)$id]);
                $orderStatus = $query->fetchColumn();
                if ($orderStatus !== false) {
                    self::release($db, (int)$id);
                    if ($orderStatus !== 'cancelled') $db->prepare("UPDATE orders SET order_status='cancelled' WHERE id=?")->execute([(int)$id]);
                    $expired++;
                }
                $db->commit();
            } catch (\Throwable $error) {
                if ($db->inTransaction()) $db->rollBack();
                throw $error;
            }
        }
        return $expired;
    }
}
