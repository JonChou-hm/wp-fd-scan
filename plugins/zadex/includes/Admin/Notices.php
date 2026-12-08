<?php
namespace Zadex\Admin;

defined('ABSPATH') || exit;

/**
 * One-shot ("flash") notices for Zadex's own admin screens.
 *
 * A form handler (admin-post.php) queues a message for the current user and the screen it redirects to; that
 * screen prints it once. Nothing travels in the query string, so no request argument ever decides what is
 * shown, and the message never appears on any other admin screen (it is rendered only by the page that owns
 * `$screen`, never through `admin_notices`).
 */
final class Notices
{
    private const PREFIX = 'zadex_notices_';
    private const TTL = 300;
    private const TYPES = ['success', 'error', 'warning', 'info'];

    /** Queues a notice for the current user on the given Zadex screen (its page slug). */
    public static function add(string $screen, string $message, string $type = 'success', string $test_id = ''): void
    {
        $user = (int) get_current_user_id();
        if ($user <= 0) {
            return;
        }
        $queue = get_transient(self::PREFIX . $user);
        $queue = is_array($queue) ? $queue : [];
        $queue[] = [
            'screen'  => sanitize_key($screen),
            'type'    => in_array($type, self::TYPES, true) ? $type : 'info',
            'message' => wp_strip_all_tags($message),
            'id'      => sanitize_key($test_id),
        ];
        set_transient(self::PREFIX . $user, array_slice($queue, -10), self::TTL);
    }

    /** Takes (and forgets) the current user's queued notices for `$screen`. */
    public static function take(string $screen): array
    {
        $user = (int) get_current_user_id();
        if ($user <= 0) {
            return [];
        }
        $queue = get_transient(self::PREFIX . $user);
        if (!is_array($queue) || !$queue) {
            return [];
        }
        $screen = sanitize_key($screen);
        $mine = [];
        $rest = [];
        foreach ($queue as $notice) {
            if (is_array($notice) && ($notice['screen'] ?? '') === $screen) {
                $mine[] = $notice;
            } else {
                $rest[] = $notice;
            }
        }
        if ($mine) {
            if ($rest) {
                set_transient(self::PREFIX . $user, $rest, self::TTL);
            } else {
                delete_transient(self::PREFIX . $user);
            }
        }
        return $mine;
    }

    /** Prints (once) the current user's queued notices for `$screen`. Called from inside that screen's markup. */
    public static function render(string $screen): void
    {
        foreach (self::take($screen) as $notice) {
            $type = in_array($notice['type'] ?? '', self::TYPES, true) ? $notice['type'] : 'info';
            $id = (string) ($notice['id'] ?? '');
            printf(
                '<div class="notice notice-%1$s is-dismissible"%2$s><p>%3$s</p></div>',
                esc_attr($type),
                $id !== '' ? ' data-testid="' . esc_attr($id) . '"' : '',
                esc_html((string) ($notice['message'] ?? ''))
            );
        }
    }
}
