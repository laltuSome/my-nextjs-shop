<?php
declare(strict_types=1);

namespace Store\Core;

final class CacheRevalidator
{
    public static function storefront(): void
    {
        $url = getenv('NEXT_REVALIDATE_URL') ?: '';
        $secret = getenv('REVALIDATE_SECRET') ?: '';
        if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true) || strlen($secret) < 32) {
            return;
        }

        $payload = json_encode([
            'tags' => ['store-settings', 'cms-products', 'cms-categories', 'cms-pages', 'cms-posts', 'cms-tags', 'cms-content-blocks', 'cms-redirects', 'cms-puja-items', 'cms-puja-presets'],
        ], JSON_UNESCAPED_SLASHES);
        if ($payload === false) return;

        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nAuthorization: Bearer {$secret}\r\n",
            'content' => $payload,
            'timeout' => 2,
            'ignore_errors' => true,
        ]]);
        $response = @file_get_contents($url, false, $context);
        if ($response === false) error_log('[store-api] storefront cache revalidation request failed');
    }
}
