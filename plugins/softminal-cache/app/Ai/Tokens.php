<?php

namespace SoftminalCache\App\Ai;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Connection tokens for AI apps: one per app, each with a name and a level ("read" or "change").
 *
 * A token is 256 random bits with a recognisable prefix (`smc_`), shown once when it is made. Only a
 * keyed hash is stored (HMAC-SHA256 with a key made from this site's AUTH_KEY and AUTH_SALT), so a
 * database dump does not give anyone a working token. Checks compare in constant time.
 *
 * @phpstan-import-type Token from Access
 * @phpstan-type Shown array{id: string, name: string, level: string, created: int, last_used: int, user_id: int, user: string, expires: int, expired: bool}
 */
final class Tokens
{
    const PREFIX = 'smc_';
    const READ   = 'read';
    const CHANGE = 'change';
    const LEVELS = [self::READ, self::CHANGE];

    /** Expiry choices in days; 0 = never. */
    const EXPIRY_DAYS = [0, 7, 30, 90, 365];

    /** More apps than this is a sign something is wrong. */
    const MAX = 20;

    /** "Last used" is written at most this often, so busy apps do not write the option on every call. */
    const TOUCH_EVERY = 60;

    /**
     * Make a token. The plain token is returned once and never stored.
     *
     * @return array{token: string, item: Shown}|null Null when there are too many tokens.
     */
    public static function create(string $name, string $level, int $userId, int $days = 0): ?array
    {
        $data = Access::data();
        if (count($data['tokens']) >= self::MAX) {
            return null;
        }

        $plain = self::PREFIX . bin2hex(random_bytes(32));
        $now   = time();
        $token = [
            'id'        => bin2hex(random_bytes(6)),
            'name'      => self::cleanName($name),
            'level'     => $level === self::CHANGE ? self::CHANGE : self::READ,
            'hash'      => self::hash($plain),
            'created'   => $now,
            'last_used' => 0,
            'user_id'   => $userId,
            'expires'   => in_array($days, self::EXPIRY_DAYS, true) && $days > 0 ? $now + $days * DAY_IN_SECONDS : 0,
        ];
        $data['tokens'][] = $token;
        Access::put($data);

        return ['token' => $plain, 'item' => self::shown($token)];
    }

    /** A name for the list: printable text, at most 60 characters. */
    public static function cleanName(string $name): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $name));

        return $name === '' ? __('AI app', 'softminal-cache') : mb_substr($name, 0, 60);
    }

    /** The keyed hash that is stored for a token. */
    public static function hash(string $plain): string
    {
        return hash_hmac('sha256', $plain, self::key());
    }

    /** True when the text has the shape of one of our tokens (so it can be hidden in logs). */
    public static function looksLike(string $text): bool
    {
        return preg_match('/^' . self::PREFIX . '[a-f0-9]{64}$/', $text) === 1;
    }

    /**
     * The stored token a plain token belongs to, when it is still valid (not revoked, not expired).
     *
     * @return Token|null
     */
    public static function verify(string $plain): ?array
    {
        if (!self::looksLike($plain)) {
            return null;
        }
        $hash  = self::hash($plain);
        $found = null;
        // Every stored hash is compared, so the time taken does not say which one matched.
        foreach (Access::data()['tokens'] as $token) {
            if (hash_equals($token['hash'], $hash)) {
                $found = $token;
            }
        }
        if ($found === null || ($found['expires'] > 0 && $found['expires'] <= time())) {
            return null;
        }

        return $found;
    }

    /** Revoke one token; the app is refused from its next call. */
    public static function revoke(string $id): bool
    {
        $data  = Access::data();
        $count = count($data['tokens']);
        $data['tokens'] = array_values(array_filter($data['tokens'], static fn(array $token): bool => $token['id'] !== $id));
        if (count($data['tokens']) === $count) {
            return false;
        }
        Access::put($data);

        return true;
    }

    /**
     * Record that a token was used (at most once a minute). Never writes Access::OPTION: see USED_OPTION.
     * Times of tokens that are gone are dropped here, so the list cannot grow.
     */
    public static function touch(string $id): void
    {
        $used = self::usedTimes();
        if (($used[$id] ?? 0) >= time() - self::TOUCH_EVERY) {
            return;
        }
        $live = array_column(Access::data()['tokens'], 'id');
        if (!in_array($id, $live, true)) {
            return;
        }
        $used[$id] = time();
        update_option(Access::USED_OPTION, array_intersect_key($used, array_flip($live)), false);
    }

    /** @return array<string, int> Token id => time. */
    private static function usedTimes(): array
    {
        $stored = get_option(Access::USED_OPTION, []);

        return is_array($stored) ? array_map('intval', $stored) : [];
    }

    /**
     * Every token for the screen, without hashes.
     *
     * @return list<Shown>
     */
    public static function all(): array
    {
        $used = self::usedTimes();
        $list = [];
        foreach (Access::data()['tokens'] as $token) {
            // A token last used under 1.2.0 has its time in the token itself.
            $token['last_used'] = max($token['last_used'], $used[$token['id']] ?? 0);
            $list[]             = self::shown($token);
        }

        return $list;
    }

    /**
     * @param Token $token
     * @return Shown
     */
    private static function shown(array $token): array
    {
        $user = $token['user_id'] > 0 ? get_userdata($token['user_id']) : false;

        return [
            'id'        => $token['id'],
            'name'      => $token['name'],
            'level'     => $token['level'],
            'created'   => $token['created'],
            'last_used' => $token['last_used'],
            'user_id'   => $token['user_id'],
            'user'      => $user instanceof \WP_User ? (string) $user->display_name : '',
            'expires'   => $token['expires'],
            'expired'   => $token['expires'] > 0 && $token['expires'] <= time(),
        ];
    }

    private static function key(): string
    {
        // The same salts the object cache and Edge secrets use; changing them makes every token stop working.
        $salts = defined('AUTH_KEY') && defined('AUTH_SALT') ? (string) constant('AUTH_KEY') . (string) constant('AUTH_SALT') : wp_salt('auth');

        return hash('sha256', $salts . '|softminal-cache ai token', true);
    }
}
