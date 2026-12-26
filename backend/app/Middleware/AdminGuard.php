<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;

final class AdminGuard
{
    public static function requireRole(array $roles = []): array
    {
        $admin = $_SESSION['admin'] ?? null;
        if (!$admin || empty($admin['id']) || empty($admin['is_active'])) {
            Response::json(['error' => 'unauthorized'], 401);
        }
        if ($roles && !in_array($admin['role'], $roles, true)) {
            Response::json(['error' => 'forbidden'], 403);
        }
        return $admin;
    }

    public static function verifyCsrf(Request $request): void
    {
        $submitted = $request->header('X-CSRF-Token') ?? ($request->body['_csrf'] ?? '');
        $expected = $_SESSION['csrf_token'] ?? '';
        if ($expected === '' || !is_string($submitted) || !hash_equals($expected, $submitted)) {
            Response::json(['error' => 'csrf_failed'], 419);
        }
    }
}
