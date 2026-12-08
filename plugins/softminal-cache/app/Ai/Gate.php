<?php

namespace SoftminalCache\App\Ai;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Who may call the MCP endpoint. Only a token in `Authorization: Bearer <token>` (or the fallback
 * header `X-Softminal-Token`) logs an app in, never cookies: a connection token (Tokens) or an access
 * token from the sign-in (OAuth\Server), so another site cannot make a visitor's
 * browser call it. The call then runs as the admin who made the token, with the admin screen's
 * capability check.
 *
 * Limits: plain http is refused (except on local sites), an address that sends wrong tokens again
 * and again is locked out for a while, and each token has a cap on calls per minute.
 *
 * @phpstan-import-type Token from Access
 * @phpstan-type Refusal array{status: int, code: int, message: string, retry?: int, invalid?: bool}
 */
final class Gate
{
    /** Wrong tokens from one address before it is locked out. */
    const MAX_FAILS = 10;

    /** How long a lockout (and the count towards it) lasts. */
    const LOCK_SECONDS = 15 * 60;

    /** Calls per minute per token. */
    const PER_MINUTE = 60;

    const FAILS_KEY = 'softminal_cache_ai_fails_';
    const RATE_KEY  = 'softminal_cache_ai_rate_';

    /** The capability the admin screen requires. */
    const CAPABILITY = 'manage_options';

    /**
     * The token the app sent: `Authorization: Bearer …` (also as Apache/FastCGI pass it on), or `X-Softminal-Token`.
     *
     * @param array<string, string> $headers Request headers, names in lower case with underscores (as WP_REST_Request has them).
     * @param array<string, mixed>  $server  $_SERVER.
     */
    public static function tokenFrom(array $headers, array $server): string
    {
        $candidates = [
            $headers['authorization'] ?? '',
            $server['HTTP_AUTHORIZATION'] ?? '',
            $server['REDIRECT_HTTP_AUTHORIZATION'] ?? '',
        ];
        foreach ($candidates as $value) {
            if (is_string($value) && preg_match('/^\s*Bearer\s+(\S+)\s*$/i', $value, $match) === 1) {
                return $match[1];
            }
        }
        $fallback = $headers['x_softminal_token'] ?? ($server['HTTP_X_SOFTMINAL_TOKEN'] ?? '');

        return is_string($fallback) ? trim($fallback) : '';
    }

    /** Plain http is fine only on this computer and local development sites. */
    public static function secureEnough(bool $ssl, string $host): bool
    {
        if ($ssl) {
            return true;
        }
        $host = strtolower((string) preg_replace('/:\d+$/', '', trim($host, '[]')));
        if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            return true;
        }

        return preg_match('/\.(test|local|localhost)$/', $host) === 1;
    }

    /**
     * A browser page on another site must not reach the endpoint (DNS rebinding): an Origin header, when
     * there is one, has to be this site's own. Desktop and command-line apps send none.
     */
    public static function originAllowed(string $origin, string $homeUrl): bool
    {
        if ($origin === '') {
            return true;
        }
        $home = wp_parse_url($homeUrl);
        $from = wp_parse_url($origin);
        if (!is_array($home) || !is_array($from)) {
            return false;
        }

        return strtolower((string) ($home['host'] ?? '')) === strtolower((string) ($from['host'] ?? ''));
    }

    /** True while an address is locked out after too many wrong tokens. */
    public static function lockedOut(string $ip): bool
    {
        return (int) get_transient(self::FAILS_KEY . self::ipKey($ip)) >= self::MAX_FAILS;
    }

    /** Count one wrong token (or code, or refresh token) from an address. */
    public static function failed(string $ip): void
    {
        $key = self::FAILS_KEY . self::ipKey($ip);
        set_transient($key, (int) get_transient($key) + 1, self::LOCK_SECONDS);
    }

    /**
     * The key an address is counted under. Requests without a usable address are counted together
     * under "unknown", never under an empty key shared with nothing else; valid tokens pass anyway.
     */
    public static function ipKey(string $ip): string
    {
        return filter_var($ip, FILTER_VALIDATE_IP) !== false ? md5($ip) : 'unknown';
    }

    /**
     * One more request in a fixed window for this address; false when it is over $max.
     */
    public static function hit(string $bucket, string $ip, int $max, int $window): bool
    {
        $key   = self::RATE_KEY . $bucket . '_' . self::ipKey($ip) . '_' . (int) floor(time() / $window);
        $count = (int) get_transient($key);
        if ($count >= $max) {
            return false;
        }
        set_transient($key, $count + 1, $window * 2);

        return true;
    }

    /**
     * Check the token (a connection token or a sign-in access token) and its owner.
     *
     * A valid token always passes, even from a locked-out address: others sharing the address (an
     * office, a phone network, a proxy) cannot lock out a working app with wrong tokens. Only a wrong
     * token is refused with 429 while its address is locked out.
     *
     * @return Token|Refusal The token, or why the call is refused.
     */
    public static function authenticate(string $plain, string $ip): array
    {
        if ($plain === '') {
            return ['status' => 401, 'code' => -32001, 'message' => 'Connect with this site\'s address in your AI app and click Allow, or send a connection token as "Authorization: Bearer <token>". The site owner sets this up in Softminal Cache → AI.'];
        }

        $token = OAuth\Server::looksLikeAccess($plain) ? OAuth\Server::instance()->verifyAccess($plain) : Tokens::verify($plain);
        if ($token === null) {
            if (self::lockedOut($ip)) {
                return ['status' => 429, 'code' => -32001, 'message' => 'Too many wrong tokens from this address. Try again in 15 minutes.', 'retry' => self::LOCK_SECONDS];
            }
            self::failed($ip);

            return ['status' => 401, 'code' => -32001, 'message' => 'This token is not valid. It may have been revoked or have expired.', 'invalid' => true];
        }

        // The token works only while the admin who made it still exists and may use the admin screen.
        $user = get_userdata($token['user_id']);
        if (!$user instanceof \WP_User || !user_can($user, self::CAPABILITY)) {
            return ['status' => 403, 'code' => -32001, 'message' => 'The administrator who made this token can no longer manage Softminal Cache.'];
        }

        return $token;
    }

    /** Record that a token or a sign-in connection was used (at most once a minute). */
    public static function touch(string $id): void
    {
        if (OAuth\Server::isConnectionId($id)) {
            OAuth\Server::instance()->touch($id);

            return;
        }
        Tokens::touch($id);
    }

    /** One more call for this token; false when it is over the per-minute cap. */
    public static function withinRate(string $tokenId): bool
    {
        $key   = self::RATE_KEY . $tokenId . '_' . (int) floor(time() / 60);
        $count = (int) get_transient($key);
        if ($count >= self::PER_MINUTE) {
            return false;
        }
        set_transient($key, $count + 1, 120);

        return true;
    }

    /**
     * True for a refusal (not a token).
     *
     * @param array<string, mixed> $result
     * @phpstan-assert-if-true Refusal $result
     */
    public static function refused(array $result): bool
    {
        return isset($result['status']);
    }
}
