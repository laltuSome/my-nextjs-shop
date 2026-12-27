<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly array $body,
        public readonly array $headers,
        public readonly array $files,
    ) {}

    public static function capture(): self
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
        if ($scriptDir !== '' && $scriptDir !== '/' && ($uri === $scriptDir || str_starts_with($uri, $scriptDir . '/'))) {
            $uri = substr($uri, strlen($scriptDir)) ?: '/';
        }

        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        $body = str_contains($contentType, 'application/json')
            ? (json_decode(file_get_contents('php://input') ?: '{}', true) ?: [])
            : $_POST;
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        return new self(strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'), rtrim($uri, '/') ?: '/', $_GET, $body, $headers, $_FILES);
    }

    public function header(string $name): ?string
    {
        foreach ($this->headers as $key => $value) {
            if (strcasecmp((string)$key, $name) === 0) return (string)$value;
        }
        return null;
    }
}
