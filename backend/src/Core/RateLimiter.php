<?php
declare(strict_types=1);

namespace Store\Core;

final class RateLimiter
{
    public static function enforce(string $scope, int $limit, int $windowSeconds): void
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $key = hash('sha256', $scope . '|' . $ip);
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $insert = $db->prepare('INSERT INTO rate_limits(rate_key,hits,expires_at) VALUES(?,1,DATE_ADD(NOW(), INTERVAL ? SECOND)) ON DUPLICATE KEY UPDATE hits=IF(expires_at < NOW(),1,hits+1), expires_at=IF(expires_at < NOW(),DATE_ADD(NOW(), INTERVAL ? SECOND),expires_at)');
            $insert->execute([$key, $windowSeconds, $windowSeconds]);
            $read = $db->prepare('SELECT hits FROM rate_limits WHERE rate_key=? FOR UPDATE');
            $read->execute([$key]);
            $hits = (int)$read->fetchColumn();
            $db->commit();
            if ($hits > $limit) Http::json(['error' => 'Too many requests. Please try again later.'], 429);
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }
}
