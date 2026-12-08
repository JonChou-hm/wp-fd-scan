<?php
/**
 * Magic-link token persistence.
 */

declare(strict_types=1);

namespace MagicLogin;

if (! defined('ABSPATH')) {
    exit;
}

final class Token_Store
{
    public function create(
        int $user_id,
        int $expiry_minutes,
        int $created_by = 0,
        string $ip_hash = '',
        string $redirect_to = '',
        array $deny_menus = [],
        int $auto_logout_minutes = 0
    ): array {
        global $wpdb;

        $tokens_table = table('tokens');
        $selector = random_hex(16);
        $validator = random_hex(32);
        $now = now_ts();
        $expires_at = $now + ($expiry_minutes * MINUTE_IN_SECONDS);
        $auto_logout_at = $auto_logout_minutes > 0 ? db_datetime($now + ($auto_logout_minutes * MINUTE_IN_SECONDS)) : null;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- AuthLatch stores one-time tokens in a custom table.
        $wpdb->insert(
            $tokens_table,
            [
                'selector' => $selector,
                'token_hash' => hmac($validator),
                'user_id' => $user_id,
                'created_by' => $created_by,
                'created_at' => db_datetime($now),
                'expires_at' => db_datetime($expires_at),
                'ip_hash' => $ip_hash ?: null,
                'redirect_to' => $redirect_to,
                'deny_menus' => wp_json_encode(clean_key_list($deny_menus)),
                'auto_logout_at' => $auto_logout_at,
                'meta' => wp_json_encode([]),
            ],
            ['%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s']
        );

        if (! $wpdb->insert_id) {
            return [
                'error' => new \WP_Error('magic_login_token_create_failed', __('Could not create login token.', 'authlatch')),
            ];
        }

        $url = add_query_arg(
            [
                'action' => 'magic_login',
                'selector' => $selector,
                'validator' => $validator,
            ],
            wp_login_url()
        );

        audit('token_created', $user_id, ['token_id' => (int) $wpdb->insert_id, 'created_by' => $created_by]);

        return [
            'id' => (int) $wpdb->insert_id,
            'selector' => $selector,
            'validator' => $validator,
            'url' => $url,
            'expires_at' => db_datetime($expires_at),
        ];
    }

    public function consume(string $selector, string $validator)
    {
        global $wpdb;

        $tokens_table = table('tokens');
        $selector = strtolower(sanitize_text_field(wp_unslash($selector)));
        $validator = strtolower(sanitize_text_field(wp_unslash($validator)));

        if (! preg_match('/^[a-f0-9]{32}$/', $selector) || ! preg_match('/^[a-f0-9]{64}$/', $validator)) {
            return new \WP_Error('magic_login_invalid_token', __('Invalid login link.', 'authlatch'));
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom token table lookup.
        $row = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM %i WHERE selector = %s LIMIT 1', $tokens_table, $selector)
        );

        if (! $row) {
            audit('token_missing');
            return new \WP_Error('magic_login_invalid_token', __('Invalid login link.', 'authlatch'));
        }

        if (! empty($row->used_at)) {
            audit('token_reused', (int) $row->user_id, ['token_id' => (int) $row->id]);
            return new \WP_Error('magic_login_token_used', __('This login link has already been used.', 'authlatch'));
        }

        if (strtotime((string) $row->expires_at) < now_ts()) {
            audit('token_expired', (int) $row->user_id, ['token_id' => (int) $row->id]);
            return new \WP_Error('magic_login_token_expired', __('This login link has expired.', 'authlatch'));
        }

        if (! hash_equals((string) $row->token_hash, hmac($validator))) {
            audit('token_mismatch', (int) $row->user_id, ['token_id' => (int) $row->id]);
            return new \WP_Error('magic_login_invalid_token', __('Invalid login link.', 'authlatch'));
        }

        if (! empty($row->ip_hash) && ! hash_equals((string) $row->ip_hash, ip_hash())) {
            audit('token_ip_mismatch', (int) $row->user_id, ['token_id' => (int) $row->id]);
            return new \WP_Error('magic_login_ip_mismatch', __('This login link is not valid from this IP address.', 'authlatch'));
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- AuthLatch atomically consumes custom-table tokens.
        $updated = $wpdb->update(
            $tokens_table,
            ['used_at' => db_datetime()],
            ['id' => (int) $row->id, 'used_at' => null],
            ['%s'],
            ['%d', '%s']
        );

        if ($updated !== 1) {
            audit('token_race_blocked', (int) $row->user_id, ['token_id' => (int) $row->id]);
            return new \WP_Error('magic_login_token_used', __('This login link has already been used.', 'authlatch'));
        }

        audit('token_consumed', (int) $row->user_id, ['token_id' => (int) $row->id]);
        return $row;
    }

    public function cleanup(): void
    {
        global $wpdb;

        $tokens_table = table('tokens');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom token table cleanup.
        $wpdb->query(
            $wpdb->prepare(
                'DELETE FROM %i WHERE expires_at < %s OR (used_at IS NOT NULL AND used_at < %s)',
                $tokens_table,
                db_datetime(now_ts() - DAY_IN_SECONDS),
                db_datetime(now_ts() - DAY_IN_SECONDS)
            )
        );
    }
}
