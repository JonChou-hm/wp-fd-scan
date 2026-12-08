<?php
/**
 * DominoPost SEO Images (Autobute Engine)
 *
 * Automatically optimizes Image Title, Alt Text, Caption, and Description
 * on upload and via bulk update based on cleaned filenames.
 *
 * @package DominoPost
 */

if (!defined('ABSPATH') && !defined('DOMINOPOST_CLI_TEST')) {
    define('DOMINOPOST_CLI_TEST', true);
}

class DominoPost_SEO_Images {

    /**
     * Module settings cache.
     *
     * @var array
     */
    protected static $settings = null;

    /**
     * Default settings.
     *
     * @return array
     */
    public static function get_default_settings() {
        return [
            'enabled'                 => '1',
            'set_title'               => '1',
            'set_alt_text'            => '1',
            'set_caption'             => '1',
            'set_description'         => '0',
            'remove_trailing_numbers' => '1',
            'remove_numbers'          => '0',
            'remove_full_stops'       => '0',
            'remove_brackets'         => '1',
            'capitalize'              => '1',
            'custom_characters'       => '',
            'fallback_template'       => '%title%',
        ];
    }

    /**
     * Get current settings.
     *
     * @return array
     */
    public static function get_settings() {
        if (null !== self::$settings) {
            return self::$settings;
        }

        if (function_exists('get_option')) {
            $opts = get_option('dominopost_seo_options', []);
            $img_opts = isset($opts['image_seo']) && is_array($opts['image_seo']) ? $opts['image_seo'] : [];
            self::$settings = array_merge(self::get_default_settings(), $img_opts);
        } else {
            self::$settings = self::get_default_settings();
        }

        return self::$settings;
    }

    /**
     * Initialize WordPress hooks.
     */
    public static function init() {
        $settings = self::get_settings();
        if (empty($settings['enabled']) || '1' !== (string) $settings['enabled']) {
            return;
        }

        add_action('add_attachment', [__CLASS__, 'on_add_attachment']);
        add_filter('wp_get_attachment_image_attributes', [__CLASS__, 'filter_image_attributes'], 10, 3);
    }

    /**
     * Clean a raw filename into high-quality attribute text.
     *
     * @param string     $filename Raw filename (with or without extension).
     * @param array|null $settings Custom settings or null to use current.
     * @return string Cleaned text.
     */
    public static function clean_filename($filename, $settings = null) {
        if (null === $settings) {
            $settings = self::get_settings();
        }

        $clean = pathinfo($filename, PATHINFO_FILENAME);

        // 1. Remove trailing numbers (e.g. "-1", "_1")
        if (!empty($settings['remove_trailing_numbers'])) {
            $clean = preg_replace('/[-\s_]\d+$/u', '', $clean);
        }

        // 2. Hyphens and underscores to spaces
        $clean = str_replace(['-', '_'], ' ', $clean);

        // 3. Remove brackets
        if (!empty($settings['remove_brackets'])) {
            $clean = str_replace(['(', ')', '[', ']', '{', '}'], '', $clean);
        }

        // 4. Remove all numbers
        if (!empty($settings['remove_numbers'])) {
            $clean = preg_replace('/\d+/u', '', $clean);
        }

        // 5. Remove full stops
        if (!empty($settings['remove_full_stops'])) {
            $clean = str_replace('.', '', $clean);
        }

        // 6. Remove custom characters (replace with space to avoid merging words)
        if (!empty($settings['custom_characters'])) {
            $chars = str_split($settings['custom_characters']);
            $clean = str_replace($chars, ' ', $clean);
        }

        // 7. Collapse multiple spaces
        $clean = trim(preg_replace('/\s+/u', ' ', $clean));

        // 8. Capitalization
        if (!empty($settings['capitalize'])) {
            if (function_exists('mb_convert_case')) {
                $clean = mb_convert_case($clean, MB_CASE_TITLE, 'UTF-8');
            } else {
                $clean = ucwords(strtolower($clean));
            }
        }

        return $clean;
    }

    /**
     * Flush cached image status.
     */
    public static function flush_status_cache() {
        if (function_exists('delete_transient')) {
            delete_transient('dominopost_image_seo_status');
        }
    }

    /**
     * Automatically update an attachment upon upload.
     *
     * @param int $attachment_id Attachment post ID.
     */
    public static function on_add_attachment($attachment_id) {
        if (!function_exists('wp_attachment_is_image') || !wp_attachment_is_image($attachment_id)) {
            return;
        }

        self::flush_status_cache();
        self::set_image_attributes($attachment_id);
    }

    /**
     * Apply cleaned filename attributes to an attachment.
     *
     * @param int        $attachment_id Attachment post ID.
     * @param array|null $settings      Settings or null.
     * @return array Updated fields summary.
     */
    public static function set_image_attributes($attachment_id, $settings = null) {
        if (null === $settings) {
            $settings = self::get_settings();
        }

        if (!function_exists('get_attached_file')) {
            return [];
        }

        $file = get_attached_file($attachment_id);
        if (!$file) {
            return [];
        }

        $cleaned = self::clean_filename(basename($file), $settings);
        if ('' === $cleaned) {
            return [];
        }

        $post_update = ['ID' => $attachment_id];
        $updated = ['cleaned' => $cleaned];

        // Title
        if (!empty($settings['set_title'])) {
            $post_update['post_title'] = $cleaned;
            $updated['title'] = $cleaned;
        }

        // Caption
        if (!empty($settings['set_caption'])) {
            $post_update['post_excerpt'] = $cleaned;
            $updated['caption'] = $cleaned;
        }

        // Description
        if (!empty($settings['set_description'])) {
            $post_update['post_content'] = $cleaned;
            $updated['description'] = $cleaned;
        }

        if (count($post_update) > 1 && function_exists('wp_update_post')) {
            wp_update_post($post_update);
        }

        // Alt Text
        if (!empty($settings['set_alt_text']) && function_exists('update_post_meta')) {
            update_post_meta($attachment_id, '_wp_attachment_image_alt', $cleaned);
            $updated['alt'] = $cleaned;
        }

        return $updated;
    }

    /**
     * Filter front-end image attributes to ensure no image is missing ALT text.
     *
     * @param array        $attr       Attributes array.
     * @param WP_Post      $attachment Attachment object.
     * @param string|array $size       Image size.
     * @return array Modified attributes.
     */
    public static function filter_image_attributes($attr, $attachment, $size) {
        if (is_admin()) {
            return $attr;
        }

        if (empty($attr['alt'])) {
            $settings = self::get_settings();
            if (!empty($settings['fallback_template']) && function_exists('get_the_title')) {
                $post_title = get_the_title();
                $attr['alt'] = !empty($post_title) ? esc_attr($post_title) : esc_attr(self::clean_filename($attachment->post_title));
            }
        }

        return $attr;
    }

    /**
     * Get count of total vs unoptimized images in Media Library.
     * Cached via transient for 10 minutes to ensure instant page loads.
     *
     * @param bool $force_refresh Whether to bypass transient cache.
     * @return array ['total' => int, 'unoptimized' => int]
     */
    public static function get_status($force_refresh = false) {
        if (!function_exists('wp_count_posts')) {
            return ['total' => 0, 'unoptimized' => 0];
        }

        if (!$force_refresh && function_exists('get_transient')) {
            $cached = get_transient('dominopost_image_seo_status');
            if (false !== $cached && is_array($cached)) {
                return $cached;
            }
        }

        $counts = wp_count_posts('attachment');
        $total = isset($counts->inherit) ? (int) $counts->inherit : 0;

        global $wpdb;
        $unoptimized = 0;
        if ($wpdb && $total > 0) {
            // Count attachments missing or empty _wp_attachment_image_alt
            $sql = "SELECT COUNT(p.ID) FROM {$wpdb->posts} p
                    LEFT JOIN {$wpdb->postmeta} pm ON (p.ID = pm.post_id AND pm.meta_key = '_wp_attachment_image_alt')
                    WHERE p.post_type = 'attachment'
                    AND p.post_mime_type LIKE 'image/%'
                    AND (pm.meta_value IS NULL OR pm.meta_value = '')";
            $unoptimized = (int) $wpdb->get_var($sql);
        }

        $result = [
            'total'       => $total,
            'unoptimized' => $unoptimized,
        ];

        if (function_exists('set_transient')) {
            set_transient('dominopost_image_seo_status', $result, 10 * MINUTE_IN_SECONDS);
        }

        return $result;
    }

    /**
     * Run bulk update in chunks.
     *
     * @param int  $limit Max items to update per batch.
     * @param bool $test_mode True to update only 1 image and return preview.
     * @return array Results.
     */
    public static function run_bulk_update($limit = 10, $test_mode = false) {
        if (!function_exists('get_posts')) {
            return ['updated' => 0, 'remaining' => 0];
        }

        $args = [
            'post_type'      => 'attachment',
            'post_mime_type' => 'image',
            'post_status'    => 'inherit',
            'posts_per_page' => $test_mode ? 1 : $limit,
            'meta_query'     => [
                'relation' => 'OR',
                [
                    'key'     => '_wp_attachment_image_alt',
                    'value'   => '',
                    'compare' => '=',
                ],
                [
                    'key'     => '_wp_attachment_image_alt',
                    'compare' => 'NOT EXISTS',
                ],
            ],
            'fields'         => 'ids',
        ];

        $query = new WP_Query($args);
        $ids = $query->posts;

        $updated_items = [];
        foreach ($ids as $id) {
            $res = self::set_image_attributes($id);
            $updated_items[] = array_merge(['id' => $id], $res);
        }

        self::flush_status_cache();
        $status = self::get_status(true);

        return [
            'updated'   => count($updated_items),
            'items'     => $updated_items,
            'remaining' => $status['unoptimized'],
            'done'      => 0 === $status['unoptimized'],
        ];
    }
}
