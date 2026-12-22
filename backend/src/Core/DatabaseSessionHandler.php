<?php
declare(strict_types=1);

namespace Store\Core;

use PDO;
use SessionHandlerInterface;

final class DatabaseSessionHandler implements SessionHandlerInterface
{
    private PDO $db;

    public function __construct() { $this->db = Database::connection(); }
    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }

    public function read(string $id): string|false
    {
        $stmt = $this->db->prepare('SELECT session_data FROM auth_sessions WHERE session_id=? AND expires_at>NOW()');
        $stmt->execute([$id]);
        $data = $stmt->fetchColumn();
        return $data === false ? '' : (string)$data;
    }

    public function write(string $id, string $data): bool
    {
        $userId = isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null;
        $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null;
        $agent = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null;
        $ttl = max(300, (int)ini_get('session.gc_maxlifetime'));
        $stmt = $this->db->prepare('INSERT INTO auth_sessions(session_id,user_id,session_data,ip_address,user_agent,expires_at) VALUES(?,?,?,?,?,DATE_ADD(NOW(),INTERVAL ? SECOND)) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id),session_data=VALUES(session_data),ip_address=VALUES(ip_address),user_agent=VALUES(user_agent),expires_at=VALUES(expires_at)');
        return $stmt->execute([$id, $userId, $data, $ip, $agent, $ttl]);
    }

    public function destroy(string $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM auth_sessions WHERE session_id=?');
        return $stmt->execute([$id]);
    }

    public function gc(int $max_lifetime): int|false
    {
        $stmt = $this->db->prepare('DELETE FROM auth_sessions WHERE expires_at<NOW()');
        return $stmt->execute() ? $stmt->rowCount() : false;
    }
}
