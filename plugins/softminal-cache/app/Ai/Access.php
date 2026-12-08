<?php

namespace SoftminalCache\App\Ai;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * AI access on or off. Stored in its own option (with the tokens, see Tokens), outside Config, so Undo,
 * profiles, exports and imports never touch it, and an AI app can never switch it or raise its own level.
 *
 * `define('SOFTMINAL_CACHE_AI_DISABLED', true);` in wp-config.php turns it off whatever is stored, and
 * hides the card.
 *
 * @phpstan-type Token array{id: string, name: string, level: string, hash: string, created: int, last_used: int, user_id: int, expires: int}
 * @phpstan-type Data array{enabled: bool, tokens: list<Token>, notify?: bool}
 */
final class Access
{
    const OPTION = 'softminal_cache_ai';

    /**
     * When each connection token was last used: token id => time. Its own option, because it is written
     * while apps are working. A write to OPTION from that path could put back a token the owner revoked
     * at the same moment, or switch AI access back on.
     */
    const USED_OPTION = 'softminal_cache_ai_used';

    /** True when wp-config.php switches AI access off. */
    public static function killed(): bool
    {
        return defined('SOFTMINAL_CACHE_AI_DISABLED') && (bool) constant('SOFTMINAL_CACHE_AI_DISABLED');
    }

    /** True when AI apps may connect. Off by default. */
    public static function enabled(): bool
    {
        return !self::killed() && self::data()['enabled'];
    }

    public static function setEnabled(bool $on): void
    {
        $data            = self::data();
        $data['enabled'] = $on;
        self::put($data);
    }

    /** "Email me when an AI app asks" (approval requests). On unless the owner switched it off. */
    public static function notify(): bool
    {
        $stored = get_option(self::OPTION, []);

        return !is_array($stored) || !array_key_exists('notify', $stored) || !empty($stored['notify']);
    }

    public static function setNotify(bool $on): void
    {
        $data           = self::data();
        $data['notify'] = $on;
        self::put($data);
    }

    /**
     * The stored option, cleaned.
     *
     * @return Data
     */
    public static function data(): array
    {
        $stored = get_option(self::OPTION, []);
        $stored = is_array($stored) ? $stored : [];
        $tokens = [];
        foreach (isset($stored['tokens']) && is_array($stored['tokens']) ? $stored['tokens'] : [] as $token) {
            if (!is_array($token) || !isset($token['id'], $token['hash']) || !is_string($token['id']) || !is_string($token['hash'])) {
                continue;
            }
            $tokens[] = [
                'id'        => $token['id'],
                'name'      => isset($token['name']) ? (string) $token['name'] : '',
                'level'     => isset($token['level']) && $token['level'] === Tokens::CHANGE ? Tokens::CHANGE : Tokens::READ,
                'hash'      => $token['hash'],
                'created'   => (int) ($token['created'] ?? 0),
                'last_used' => (int) ($token['last_used'] ?? 0),
                'user_id'   => (int) ($token['user_id'] ?? 0),
                'expires'   => (int) ($token['expires'] ?? 0),
            ];
        }

        return ['enabled' => !empty($stored['enabled']), 'tokens' => $tokens, 'notify' => !array_key_exists('notify', $stored) || !empty($stored['notify'])];
    }

    /**
     * @param Data $data
     */
    public static function put(array $data): void
    {
        // Never autoloaded: only the MCP endpoint and the Tools card read it.
        update_option(self::OPTION, $data, false);
    }
}
