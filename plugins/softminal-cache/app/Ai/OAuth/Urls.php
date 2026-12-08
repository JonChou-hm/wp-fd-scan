<?php

namespace SoftminalCache\App\Ai\OAuth;

use SoftminalCache\App\Ai\Access;
use SoftminalCache\App\Ai\Gate;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Every address the "paste the address only" sign-in uses (decisions.md 2026-11-02, step 3).
 *
 * - The resource (RFC 8707 / RFC 9728) is the MCP endpoint itself: https://site/wp-json/softminal-cache/v1/mcp.
 * - The issuer is https://site/wp-json/softminal-cache/v1/oauth. It has a path, so clients find its
 *   metadata at /.well-known/oauth-authorization-server/wp-json/softminal-cache/v1/oauth (RFC 8414 path
 *   insertion, answered by WellKnown inside WordPress) or, when the host keeps /.well-known for itself,
 *   at …/v1/oauth/.well-known/openid-configuration (the OpenID path-appending form, a REST route).
 * - Sign-in needs pretty permalinks: with ?rest_route= addresses the issuer would carry a query, which
 *   RFC 8414 does not allow.
 */
final class Urls
{
    const ADMIN_PAGE = 'softminal-cache-connect';

    /** The canonical MCP endpoint, the resource every OAuth token is for. */
    public static function resource(): string
    {
        return self::rest('mcp');
    }

    public static function issuer(): string
    {
        return self::rest('oauth');
    }

    /** The protected resource metadata as a REST route: the address the 401 points to (always reachable). */
    public static function resourceMetadata(): string
    {
        return self::rest('oauth/protected-resource');
    }

    public static function authorize(): string
    {
        return self::rest('oauth/authorize');
    }

    public static function token(): string
    {
        return self::rest('oauth/token');
    }

    public static function register(): string
    {
        return self::rest('oauth/register');
    }

    public static function revoke(): string
    {
        return self::rest('oauth/revoke');
    }

    /** The consent page in wp-admin (the REST authorize route sends the browser here). */
    public static function consent(): string
    {
        return admin_url('admin.php?page=' . self::ADMIN_PAGE);
    }

    /** True when sign-in can be offered: pretty permalinks, so every address above is a plain path. */
    public static function available(): bool
    {
        return strpos(self::resource(), '?') === false;
    }

    /**
     * Why the sign-in endpoints are closed, or '' when they are open: the kill switch, plain http
     * (except local sites), or addresses that are not plain paths.
     */
    public static function closed(): string
    {
        if (Access::killed()) {
            return 'AI access is turned off in wp-config.php (SOFTMINAL_CACHE_AI_DISABLED).';
        }
        if (!Gate::secureEnough(is_ssl(), (string) wp_parse_url(home_url('/'), PHP_URL_HOST))) {
            return 'AI access needs https.';
        }
        if (!self::available()) {
            return 'Sign-in needs pretty permalinks (Settings → Permalinks).';
        }

        return '';
    }

    /**
     * Paths (from the host root) that WellKnown answers inside WordPress, mapped to the document.
     *
     * @return array<string, string> path => "resource" | "server"
     */
    public static function wellKnownPaths(): array
    {
        $resource = self::path(self::resource());
        $issuer   = self::path(self::issuer());

        return [
            '/.well-known/oauth-protected-resource' . $resource => 'resource',
            '/.well-known/oauth-protected-resource'             => 'resource',
            '/.well-known/oauth-authorization-server' . $issuer => 'server',
            '/.well-known/openid-configuration' . $issuer       => 'server',
        ];
    }

    /** Lower-case scheme and host, no trailing slash, no fragment: how a resource indicator is compared. */
    public static function canonical(string $url): string
    {
        $parts = wp_parse_url(trim($url));
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host']) || isset($parts['fragment']) || isset($parts['query'])) {
            return '';
        }
        $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        $path = rtrim((string) ($parts['path'] ?? ''), '/');

        return strtolower((string) $parts['scheme']) . '://' . strtolower((string) $parts['host']) . $port . $path;
    }

    /**
     * True for an address only this computer or this network can open: localhost, .test/.local/.localhost/
     * .internal names, and private or reserved IP addresses. Claude and ChatGPT reach a site over the
     * internet, so sign-in cannot work there.
     */
    public static function isLocalHost(string $host): bool
    {
        $host = strtolower(trim($host, '[]'));
        if ($host === '' || $host === 'localhost' || (strpos($host, '.') === false && filter_var($host, FILTER_VALIDATE_IP) === false)) {
            return true;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
        }

        return preg_match('/\.(test|local|localhost|internal|lan|home|example|invalid)$/', $host) === 1;
    }

    private static function rest(string $route): string
    {
        return untrailingslashit(rest_url(SOFTMINAL_CACHE_API_NAMESPACE . '/' . $route));
    }

    private static function path(string $url): string
    {
        return rtrim((string) wp_parse_url($url, PHP_URL_PATH), '/');
    }
}
