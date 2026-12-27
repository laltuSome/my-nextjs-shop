<?php
declare(strict_types=1);

use App\Core\Database;

require dirname(__DIR__) . '/app/Core/bootstrap.php';
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This utility must run from the command line.\n");
    exit(1);
}

$email = filter_var($argv[1] ?? '', FILTER_VALIDATE_EMAIL);
if (!$email) {
    fwrite(STDERR, "Usage: php backend/bin/reset-admin-password.php <email>\n");
    exit(1);
}

$input = fgets(STDIN);
if ($input === false) {
    fwrite(STDERR, "Provide the new password through standard input.\n");
    exit(1);
}
$password = rtrim($input, "\r\n");
if (strlen($password) < 12) {
    fwrite(STDERR, "Use a password with at least 12 characters.\n");
    exit(1);
}

$db = Database::connection();
$lookup = $db->prepare('SELECT id FROM admins WHERE email = ? AND is_active = 1 LIMIT 1');
$lookup->execute([$email]);
$adminId = $lookup->fetchColumn();
if ($adminId === false) {
    fwrite(STDERR, "No active admin account found for that email.\n");
    exit(1);
}

$update = $db->prepare('UPDATE admins SET password_hash = ? WHERE id = ?');
$update->execute([password_hash($password, PASSWORD_DEFAULT), $adminId]);
fwrite(STDOUT, "Admin password reset successfully.\n");
