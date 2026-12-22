<?php
declare(strict_types=1);

namespace Store\Core;

final class Http
{
    public static function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    public static function body(): array
    {
        $raw = file_get_contents('php://input');
        if (strlen($raw) > 1_048_576) self::json(['error' => 'Request body too large'], 413);
        $data = json_decode($raw ?: '{}', true);
        if (!is_array($data)) self::json(['error' => 'Expected a JSON object'], 400);
        return $data;
    }

    public static function requireMethod(string ...$methods): void
    {
        if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', $methods, true)) {
            header('Allow: ' . implode(', ', $methods));
            self::json(['error' => 'Method not allowed'], 405);
        }
    }

    public static function requiredString(array $data, string $key, int $max, bool $required = true): ?string
    {
        $value = $data[$key] ?? null;
        if ($value === null && !$required) return null;
        if (!is_string($value) || ($required && trim($value) === '') || mb_strlen($value) > $max) {
            self::json(['error' => "Invalid {$key}"], 422);
        }
        return trim($value);
    }
}
