<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    private array $routes = [];

    public function add(string $method, string $pattern, callable|array $handler): void
    {
        $normalized = '/' . trim($pattern, '/');
        if ($normalized === '//') {
            $normalized = '/';
        }

        $parts = preg_split('#(\{[a-zA-Z][a-zA-Z0-9_]*\})#', $normalized, -1, PREG_SPLIT_DELIM_CAPTURE);
        $regex = '';
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            if (preg_match('#^\{([a-zA-Z][a-zA-Z0-9_]*)\}$#', $part, $m)) {
                $regex .= '(?P<' . $m[1] . '>[^/]+)';
            } else {
                $regex .= preg_quote($part, '#');
            }
        }

        $this->routes[] = [strtoupper($method), '#^' . $regex . '$#', $handler];
    }

    public function dispatch(Request $request): void
    {
        $reqMethod = strtoupper($request->method);
        $reqPath = '/' . trim($request->path, '/');
        if ($reqPath === '//') {
            $reqPath = '/';
        }

        foreach ($this->routes as [$method, $regex, $handler]) {
            if ($method !== $reqMethod || !preg_match($regex, $reqPath, $matches)) {
                continue;
            }

            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            $this->invoke($handler, $request, $params);
            return;
        }

        Response::json([
            'error' => 'not_found',
            'message' => 'Route not found.',
            'path' => $reqPath,
        ], 404);
    }

    private function invoke(callable|array $handler, Request $request, array $params): void
    {
        if (is_array($handler)) {
            [$class, $action] = $handler;
            $instance = is_object($class) ? $class : new $class();
            $instance->$action($request, $params);
            return;
        }

        $handler($request, $params);
    }
}