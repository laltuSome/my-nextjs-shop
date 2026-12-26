<?php
declare(strict_types=1);

namespace App\Core;

final class Response
{
    public static function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    public static function html(string $html, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        echo $html;
        exit;
    }

    public static function basePath(): string
    {
        $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
        $basePath = preg_replace('#/index\\.php$#i', '', $scriptName) ?: '';

        return rtrim($basePath, '/');
    }

    public static function url(string $path): string
    {
        if (preg_match('#^(?:https?:)?//#i', $path)) {
            return $path;
        }

        $suffixPosition = strcspn($path, '?#');
        $pathOnly = substr($path, 0, $suffixPosition);
        $suffix = substr($path, $suffixPosition);
        $normalizedPath = '/' . ltrim($pathOnly, '/');
        $basePath = self::basePath();

        if ($basePath !== '' && $normalizedPath !== $basePath && !str_starts_with($normalizedPath, $basePath . '/')) {
            $normalizedPath = $basePath . $normalizedPath;
        }

        return $normalizedPath . $suffix;
    }

    public static function redirect(string $path, int $status = 303): never
    {
        header('Location: ' . self::url($path), true, $status);
        exit;
    }
}
