<?php

namespace SoftminalCache\App\Cache;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * "Don't cache this page" on a single post or page: a small box in the editor, shown to people who
 * manage the plugin. A ticked post is built fresh on every visit (Store checks it), and the list of
 * ticked posts is shown on the Cache tab so they are never forgotten.
 */
final class PostOptOut
{
    /** Post meta key; the leading underscore keeps it out of the Custom Fields box. */
    const META = '_softminal_cache_off';

    const NONCE = 'softminal_cache_post_optout';

    /** How many ticked posts the Cache tab lists. */
    const LIST_LIMIT = 20;

    public function init(): void
    {
        add_action('add_meta_boxes', [self::class, 'addBox']);
        add_action('save_post', [self::class, 'save'], 10, 2);
    }

    public static function addBox(string $postType): void
    {
        if (!current_user_can('manage_options') || !is_post_type_viewable($postType)) {
            return;
        }
        add_meta_box('softminal-cache', 'Softminal Cache', [self::class, 'render'], $postType, 'side', 'low');
    }

    public static function render(\WP_Post $post): void
    {
        wp_nonce_field(self::NONCE, self::NONCE);
        printf(
            '<p><label><input type="checkbox" name="softminal_cache_off" value="1" %1$s> %2$s</label></p><p class="description">%3$s</p>',
            checked(self::isOff($post->ID), true, false),
            esc_html__('Don’t cache this page', 'softminal-cache'),
            esc_html__('It is built fresh on every visit. Use it for a page that shows live or personal content.', 'softminal-cache')
        );
    }

    public static function save(int $postId, \WP_Post $post): void
    {
        if (wp_is_post_revision($postId) || wp_is_post_autosave($postId) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) {
            return;
        }
        // Only from our own box (the field set is absent on quick edit, REST saves and imports).
        if (!isset($_POST[self::NONCE]) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[self::NONCE])), self::NONCE)) {
            return;
        }
        if (!current_user_can('manage_options') || !current_user_can('edit_post', $postId)) {
            return;
        }

        $off = isset($_POST['softminal_cache_off']) && sanitize_text_field(wp_unslash($_POST['softminal_cache_off'])) === '1';
        if ($off === self::isOff($postId)) {
            return;
        }
        if ($off) {
            update_post_meta($postId, self::META, '1');
        } else {
            delete_post_meta($postId, self::META);
        }
        // The stored copy (if any) goes now, whatever the post's status change does.
        $link = (string) get_permalink($post);
        if ($link !== '') {
            Purger::url($link);
        }
    }

    public static function isOff(int $postId): bool
    {
        return $postId > 0 && get_post_meta($postId, self::META, true) === '1';
    }

    /** Whether the page being built now was set to "Don't cache this page" (a post, a page, or the posts page). */
    public static function currentIsOff(): bool
    {
        if (is_singular()) {
            return self::isOff((int) get_queried_object_id());
        }
        if (is_home() && !is_front_page()) {
            return self::isOff((int) get_option('page_for_posts'));
        }

        return false;
    }

    /**
     * Ticked posts for the Cache tab, newest first.
     *
     * @return list<array{id: int, title: string, edit: string}>
     */
    public static function listed(): array
    {
        $ids = get_posts([
            'post_type'      => 'any',
            'post_status'    => 'any',
            'meta_key'       => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin screen only, a handful of rows
            'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Admin screen only, a handful of rows
            'fields'         => 'ids',
            'posts_per_page' => self::LIST_LIMIT,
            'orderby'        => 'modified',
            'no_found_rows'  => true,
        ]);
        $list = [];
        foreach ($ids as $id) {
            $id     = (int) $id;
            $title  = get_the_title($id);
            $list[] = [
                'id'    => $id,
                'title' => $title !== '' ? html_entity_decode($title, ENT_QUOTES, 'UTF-8') : '#' . $id,
                'edit'  => (string) get_edit_post_link($id, 'raw'),
            ];
        }

        return $list;
    }

    /** Uninstall: forget every tick. */
    public static function removeAll(): void
    {
        delete_post_meta_by_key(self::META);
    }
}
