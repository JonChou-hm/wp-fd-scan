<?php

namespace SoftminalCache\App\Ai;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Removes secrets before anything goes to an AI app or into the activity log: values under names
 * like "password", "token" or "api_key", our own tokens, Bearer headers and secret-looking query
 * parameters inside text.
 */
final class Redact
{
    const HIDDEN = '[hidden]';

    /** Names whose values are secrets. Compared without case, as whole names or name endings. */
    const SECRET_NAMES = '/(^|_|-)(pass|password|passwd|secret|token|api_?key|apikey|key|auth|authorization|nonce|salt|sig|signature|credentials?)$/i';

    /** Query parameters whose values are secrets. */
    const SECRET_PARAMS = '/([?&;](?:key|api_?key|apikey|token|access_token|refresh_token|code|code_verifier|client_secret|password|pass|secret|nonce|_wpnonce|sig|signature|auth)=)[^&#\s"\']+/i';

    /**
     * @param mixed $value
     * @return mixed
     */
    public static function value($value, int $depth = 0)
    {
        if ($depth > 12) {
            return self::HIDDEN;
        }
        if (is_string($value)) {
            return self::text($value);
        }
        if (!is_array($value)) {
            return $value;
        }
        $clean = [];
        foreach ($value as $key => $item) {
            if (is_string($key) && self::secretName($key) && (is_string($item) || is_array($item)) && $item !== '' && $item !== []) {
                $clean[$key] = self::HIDDEN;
                continue;
            }
            $clean[$key] = self::value($item, $depth + 1);
        }

        return $clean;
    }

    public static function secretName(string $name): bool
    {
        return preg_match(self::SECRET_NAMES, $name) === 1;
    }

    /** Hide secrets inside a piece of text. */
    public static function text(string $text): string
    {
        $text = (string) preg_replace('/' . Tokens::PREFIX . '[A-Za-z0-9]{16,}/', Tokens::PREFIX . self::HIDDEN, $text);
        // Sign-in codes, access and refresh tokens (OAuth\Server prefixes smcc_, smca_, smcr_).
        $text = (string) preg_replace('/\b(smc[acr]_)[a-f0-9]{16,}/', '$1' . self::HIDDEN, $text);
        $text = (string) preg_replace('/\b(Bearer|Basic)\s+[A-Za-z0-9._~+\/=-]{8,}/i', '$1 ' . self::HIDDEN, $text);

        return (string) preg_replace(self::SECRET_PARAMS, '$1' . self::HIDDEN, $text);
    }

    /**
     * A tool's input for the activity log: secrets hidden, at most $max bytes of JSON.
     *
     * @param array<string, mixed> $input
     */
    public static function forLog(array $input, int $max = 2000): string
    {
        if ($input === []) {
            return '{}';
        }
        $json = (string) wp_json_encode(self::value($input), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (strlen($json) <= $max) {
            return $json;
        }

        return mb_strcut($json, 0, $max - 3) . '...';
    }
}
