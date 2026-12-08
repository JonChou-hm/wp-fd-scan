<?php

namespace SoftminalCache\App\Ai\OAuth;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Answers the root /.well-known/ addresses OAuth clients try (RFC 9728 and RFC 8414 path insertion),
 * inside WordPress, before any template work. This works where the web server sends unknown paths to
 * index.php (WordPress's usual Nginx and Apache rules). Some hosts keep /.well-known/ for themselves;
 * then clients still find everything through the REST addresses (the 401 header points to
 * …/oauth/protected-resource, and …/oauth/.well-known/openid-configuration is the path-appending form).
 */
final class WellKnown
{
    public function init(): void
    {
        add_action('parse_request', [self::class, 'maybeServe'], 0);
    }

    public static function maybeServe(): void
    {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared with our fixed paths
        $uri  = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
        $what = self::match((string) wp_parse_url($uri, PHP_URL_PATH));
        if ($what === null || Urls::closed() !== '') {
            return;
        }
        $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper(sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD']))) : 'GET';
        if (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }

        status_header(200);
        // Public documents: any web page may read them (browser-based clients such as MCP Inspector).
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, MCP-Protocol-Version');
        if ($method === 'OPTIONS') {
            exit;
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: public, max-age=300');
        header('X-Robots-Tag: noindex');
        $doc = $what === 'resource' ? Metadata::protectedResource() : Metadata::authorizationServer(strpos((string) wp_parse_url($uri, PHP_URL_PATH), '/.well-known/openid-configuration') === 0);
        if ($method === 'GET') {
            echo wp_json_encode($doc, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        }
        exit;
    }

    /** "resource", "server" or null for a request path. */
    public static function match(string $path): ?string
    {
        $path = rtrim($path, '/');

        return Urls::wellKnownPaths()[$path] ?? null;
    }
}
