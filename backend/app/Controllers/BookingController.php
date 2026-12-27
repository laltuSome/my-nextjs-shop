<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use PDO;

final class BookingController
{
    public static function create(Request $request): never
    {
        $name = trim((string)($request->body['name'] ?? ''));
        $phone = preg_replace('/[^0-9+]/', '', (string)($request->body['phone'] ?? ''));
        $items = $request->body['items'] ?? null;
        if ($name === '' || mb_strlen($name) > 160 || strlen($phone) < 10 || strlen($phone) > 16 || !is_array($items) || count($items) < 1 || count($items) > 200) {
            Response::json(['error' => 'validation_error', 'message' => 'Name, valid phone and between 1 and 200 items are required.'], 422);
        }
        $validated = [];
        foreach ($items as $item) {
            if (!is_array($item)) Response::json(['error' => 'validation_error'], 422);
            $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_FLOAT);
            $unit = trim((string)($item['unit'] ?? ''));
            $label = trim((string)($item['name'] ?? ''));
            $id = filter_var($item['id'] ?? null, FILTER_VALIDATE_INT);
            if ($label === '' || mb_strlen($label) > 220 || $quantity === false || $quantity <= 0 || $quantity > 100000 || mb_strlen($unit) > 40) {
                Response::json(['error' => 'validation_error', 'message' => 'One or more booking items are invalid.'], 422);
            }
            $validated[] = ['id' => $id ?: null, 'name' => $label, 'quantity' => $quantity, 'unit' => $unit ?: 'piece'];
        }
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $insert = $db->prepare("INSERT INTO bookings (customer_name, phone, booking_type, customer_note) VALUES (?, ?, 'puja_fardo', ?)");
            $insert->execute([$name, $phone, mb_substr((string)($request->body['note'] ?? ''), 0, 2000)]);
            $bookingId = (int)$db->lastInsertId();
            $itemInsert = $db->prepare('INSERT INTO booking_items (booking_id, puja_item_id, item_name, quantity, unit) VALUES (?, ?, ?, ?, ?)');
            foreach ($validated as $item) {
                $itemInsert->execute([$bookingId, $item['id'], $item['name'], $item['quantity'], $item['unit']]);
            }
            $db->commit();
            Response::json(['booking' => ['id' => $bookingId, 'status' => 'pending'], 'message' => 'Fard saved. Please send the prepared WhatsApp message yourself.'], 201);
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }
}
