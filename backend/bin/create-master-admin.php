<?php
declare(strict_types=1);

use App\Core\Database;

require dirname(__DIR__) . '/app/Core/bootstrap.php';
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This utility must run from the command line.\n");
    exit(1);
}
$email = filter_var($argv[1] ?? '', FILTER_VALIDATE_EMAIL);
$name = trim((string)($argv[2] ?? ''));
if (!$email || $name === '') {
    fwrite(STDERR, "Usage: php backend/bin/create-master-admin.php <email> <display-name>\n");
    exit(1);
}
fwrite(STDOUT, 'New password: ');
if (function_exists('shell_exec')) shell_exec('stty -echo');
$password = trim((string)fgets(STDIN));
if (function_exists('shell_exec')) shell_exec('stty echo');
fwrite(STDOUT, "\n");
if (strlen($password) < 12) {
    fwrite(STDERR, "Use a password with at least 12 characters.\n");
    exit(1);
}
$db = Database::connection();
$stmt = $db->prepare("INSERT INTO admins (name, email, password_hash, role) VALUES (?, ?, ?, 'master_admin')");
$stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
fwrite(STDOUT, "Master admin created.\n");
