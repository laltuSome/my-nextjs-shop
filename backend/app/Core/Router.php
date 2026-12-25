<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler): void
    {
        $quoted = preg_quote($pattern, '#');
        $regex = preg_replace_callback('/\\\{([a-zA-Z][a-zA-Z0-9_]*)\\\}/', static fn(array $m) => '(?P<' . $m[1] . '>[^/]+)', $quoted);
        $this->routes[] = [strtoupper($method), '#^' . $regex . '$#', $handler];
    }

    public function dispatch(Request $request): void
    {
        foreach ($this->routes as [$method, $regex, $handler]) {
            if ($method !== $request->method || !preg_match($regex, $request->path, $matches)) continue;
            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            $handler($request, $params);
            return;
        }
        Response::json(['error' => 'not_found', 'message' => 'Route not found.'], 404);
    }
}
