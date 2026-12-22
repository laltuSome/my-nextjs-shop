<?php
declare(strict_types=1);

namespace Store\Core;

final class Auth
{
    private static bool $userResolved = false;
    private static ?array $resolvedUser = null;

    public static function start(): void
    {
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || getenv('APP_ENV') === 'production';
        session_name('rudranjali_admin');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => getenv('APP_ENV') === 'production' ? 'None' : 'Lax',
        ]);
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_set_save_handler(new DatabaseSessionHandler(), true);
            session_start();
        }
    }

    public static function user(): ?array
    {
        if (self::$userResolved) return self::$resolvedUser;
        self::$userResolved = true;
        $sessionUser = $_SESSION['user'] ?? null;
        if (!is_array($sessionUser) || !isset($sessionUser['id'])) return null;
        $stmt = Database::connection()->prepare('SELECT id,name,email,role,is_active FROM users WHERE id=? LIMIT 1');
        $stmt->execute([(int)$sessionUser['id']]);
        $user = $stmt->fetch();
        if (!$user || !(int)$user['is_active']) {
            unset($_SESSION['user']);
            self::$resolvedUser = null;
            return null;
        }
        self::$resolvedUser = [
            'id' => (int)$user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role'],
        ];
        $_SESSION['user'] = self::$resolvedUser;
        return self::$resolvedUser;
    }

    public static function requireUser(): array
    {
        $user = self::user();
        if (!$user) Http::json(['error' => 'Authentication required'], 401);
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            $expected = $_SESSION['csrf'] ?? '';
            $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
            if (!is_string($expected) || $expected === '' || !is_string($token) || $token === '' || !hash_equals($expected, $token)) {
                Http::json(['error' => 'Invalid CSRF token'], 403);
            }
        }
        return $user;
    }

    public static function requireRole(array $roles): array
    {
        $user = self::requireUser();
        if (!in_array($user['role'], $roles, true)) Http::json(['error' => 'Insufficient permissions'], 403);
        return $user;
    }

    public static function csrf(): string
    {
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
        return $_SESSION['csrf'];
    }

    public static function login(string $email, string $password): array
    {
        $stmt = Database::connection()->prepare('SELECT id,name,email,password_hash,role,is_active FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([mb_strtolower(trim($email))]);
        $user = $stmt->fetch();
        if (!$user || !(int)$user['is_active'] || !password_verify($password, $user['password_hash'])) {
            password_verify($password, '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/IG.e');
            Http::json(['error' => 'Invalid email or password'], 401);
        }
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => (int)$user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role'],
        ];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        self::$userResolved = true;
        self::$resolvedUser = $_SESSION['user'];
        return self::$resolvedUser;
    }

    public static function revokeOtherSessions(int $userId): int
    {
        $stmt = Database::connection()->prepare('DELETE FROM auth_sessions WHERE user_id=? AND session_id<>?');
        $stmt->execute([$userId, session_id()]);
        return $stmt->rowCount();
    }
}
