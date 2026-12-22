<?php
declare(strict_types=1);

use Store\Core\Database;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root=dirname(__DIR__); $envFile=dirname($root).'/.env';
if (is_file($envFile)) foreach (file($envFile,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
    $line=trim($line); if ($line===''||str_starts_with($line,'#')||!str_contains($line,'=')) continue;
    [$key,$value]=explode('=',$line,2); $key=trim($key); $value=trim(trim($value),"\"'");
    if (preg_match('/^[A-Z][A-Z0-9_]*$/',$key)&&getenv($key)===false) putenv("{$key}={$value}");
}
require_once $root.'/src/Core/Database.php';
$name=trim((string)getenv('ADMIN_NAME')); $email=strtolower(trim((string)getenv('ADMIN_EMAIL'))); $password=(string)getenv('ADMIN_PASSWORD');
if ($name===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)<14) { fwrite(STDERR,"Set ADMIN_NAME, a valid ADMIN_EMAIL, and ADMIN_PASSWORD (at least 14 characters) in .env.\n"); exit(1); }
$db=Database::connection();
$q=$db->prepare('INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,\'owner\')');
try { $q->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT)]); fwrite(STDOUT,"Owner account created for {$email}. Remove ADMIN_PASSWORD from .env now.\n"); }
catch (PDOException $e) { if ((string)$e->getCode()==='23000') { fwrite(STDERR,"An account with that email already exists; no account was changed.\n"); exit(2); } throw $e; }
