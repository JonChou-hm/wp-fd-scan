<?php
/**
 * ManscaleAI Authors — random post author from admin-configured pool.
 */

if (! defined('ABSPATH')) {
    exit;
}

class ManscaleAI_Authors
{
    public const OPTION_POOL = 'manscaleai_author_pool';

    public static function init(): void
    {
        add_action('deleted_user', array(__CLASS__, 'on_user_deleted'), 10, 1);
    }

    /**
     * @param  int  $id  User ID being deleted.
     */
    public static function on_user_deleted($id): void
    {
        $id = (int) $id;
        if ($id <= 0) {
            return;
        }

        $pool = get_option(self::OPTION_POOL, array());
        if (! is_array($pool)) {
            return;
        }

        $pool = array_values(array_filter(array_map('intval', $pool), fn ($uid) => $uid !== $id));

        if ($pool === array()) {
            delete_option(self::OPTION_POOL);
        } else {
            update_option(self::OPTION_POOL, $pool, false);
        }
    }

    /**
     * @return int[] User IDs that may publish posts and exist.
     */
    public static function get_publish_capable_user_ids(): array
    {
        $raw_ids = get_users(array(
            'fields' => 'ID',
            'number' => 5000,
        ));

        if (! is_array($raw_ids)) {
            return array();
        }

        $ids = array();
        foreach ($raw_ids as $uid) {
            $uid = (int) $uid;
            if ($uid > 0 && user_can($uid, 'publish_posts')) {
                $ids[] = $uid;
            }
        }

        return $ids;
    }

    /**
     * Sanitize stored pool against current publish_posts users.
     *
     * @param  int[]  $pool
     * @return int[]
     */
    public static function sanitize_pool(array $pool): array
    {
        $allowed = array_flip(self::get_publish_capable_user_ids());
        $out = array();
        foreach ($pool as $uid) {
            $uid = (int) $uid;
            if ($uid > 0 && isset($allowed[$uid])) {
                $out[] = $uid;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * First user with manage_options (Administrator), or 0.
     */
    public static function fallback_admin_author_id(): int
    {
        $raw_ids = get_users(array(
            'fields' => 'ID',
            'orderby' => 'ID',
            'order' => 'ASC',
            'number' => 500,
        ));

        if (! is_array($raw_ids)) {
            return 0;
        }

        foreach ($raw_ids as $uid) {
            $uid = (int) $uid;
            if ($uid > 0 && user_can($uid, 'manage_options')) {
                return $uid;
            }
        }

        return 0;
    }

    /**
     * Pick a random author for a new post. Uses configured pool or falls back to first admin.
     */
    public static function pick_random_author_id(): int
    {
        $pool = get_option(self::OPTION_POOL, array());
        if (! is_array($pool)) {
            $pool = array();
        }

        $pool = self::sanitize_pool($pool);

        if ($pool === array()) {
            return self::fallback_admin_author_id();
        }

        return (int) $pool[ array_rand($pool) ];
    }
}
