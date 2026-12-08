<?php
/**
 * Security Scanner — Chinese/Japanese (CJK) SEO spam detection.
 *
 * Detects the classic "Japanese keyword hack" / "Chinese SEO spam" where an
 * attacker injects CJK characters into post titles, meta descriptions, or
 * content to hijack search rankings. Runs a daily scan, shows an admin notice,
 * and can e-mail the site admin when suspicious content is found.
 *
 * @package RuxoSEO\Security
 */

namespace RuxoSEO\Security;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Security_Scanner class.
 */
class Security_Scanner
{
    /**
     * Option key that stores the latest scan results.
     */
    const RESULTS_OPTION = 'ruxoseo_security_scan_results';

    /**
     * Constructor — register hooks.
     */
    public function __construct()
    {
        add_action('ruxoseo_daily_security_scan', [$this, 'run_scan']);
        // Defer event scheduling to 'init'. wp_schedule_event() resolves cron
        // schedules, which can invoke translated schedule labels; running it in
        // the constructor (on plugins_loaded, before 'init') caused
        // _load_textdomain_just_in_time notices on WordPress 6.7+.
        add_action('init', [$this, 'maybe_schedule_scan']);

        add_action('admin_notices', [$this, 'maybe_show_notice']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_notice_script']);
        add_action('wp_ajax_ruxoseo_run_security_scan', [$this, 'ajax_run_scan']);
        add_action('wp_ajax_ruxoseo_dismiss_security_notice', [$this, 'ajax_dismiss_notice']);
    }

    /**
     * Ensure the daily security scan event is scheduled.
     *
     * Runs on 'init' so schedule resolution never happens before the text
     * domain is loaded.
     *
     * @return void
     */
    public function maybe_schedule_scan()
    {
        if (!wp_next_scheduled('ruxoseo_daily_security_scan')) {
            wp_schedule_event(time() + 2 * HOUR_IN_SECONDS, 'daily', 'ruxoseo_daily_security_scan');
        }
    }

    /**
     * Detect whether a string contains CJK (Chinese/Japanese/Korean) characters.
     *
     * Covers the main Unicode ranges used in these attacks: CJK Unified
     * Ideographs, Hiragana, Katakana, and Hangul.
     *
     * @param string $text
     * @return bool
     */
    public static function contains_cjk($text)
    {
        if ($text === '' || $text === null) {
            return false;
        }
        // \x{4e00}-\x{9fff} = CJK ideographs, \x{3040}-\x{30ff} = kana,
        // \x{ac00}-\x{d7af} = Hangul, \x{3400}-\x{4dbf} = CJK ext A.
        return (bool) preg_match('/[\x{4e00}-\x{9fff}\x{3400}-\x{4dbf}\x{3040}-\x{30ff}\x{ac00}-\x{d7af}]/u', $text);
    }

    /**
     * Run a full scan of published content for CJK spam.
     *
     * @return array Scan results: ['scanned' => int, 'flagged' => array, 'time' => int]
     */
    public function run_scan()
    {
        // Site's own language may legitimately be CJK — skip the scan then.
        $locale = get_locale();
        if (preg_match('/^(zh|ja|ko)/', $locale)) {
            update_option(self::RESULTS_OPTION, ['scanned' => 0, 'flagged' => [], 'time' => time(), 'skipped' => 'cjk_locale'], false);
            return ['scanned' => 0, 'flagged' => [], 'time' => time()];
        }

        $flagged = [];

        $query = new \WP_Query([
            'post_type'      => ['post', 'page', 'product'],
            'post_status'    => 'publish',
            'posts_per_page' => 500,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ]);

        $scanned = 0;
        foreach ($query->posts as $post_id) {
            $scanned++;

            // Check the fields an SEO hack typically targets.
            $checks = [
                'title'        => get_the_title($post_id),
                'seo_title'    => get_post_meta($post_id, '_ruxoseo_title', true),
                'seo_desc'     => get_post_meta($post_id, '_ruxoseo_desc', true),
                'yoast_title'  => get_post_meta($post_id, '_yoast_wpseo_title', true),
                'yoast_desc'   => get_post_meta($post_id, '_yoast_wpseo_metadesc', true),
                'rankmath_desc' => get_post_meta($post_id, 'rank_math_description', true),
            ];

            $hit_fields = [];
            foreach ($checks as $field => $value) {
                if (is_string($value) && self::contains_cjk($value)) {
                    $hit_fields[] = $field;
                }
            }

            if (!empty($hit_fields)) {
                $flagged[] = [
                    'id'     => $post_id,
                    'title'  => get_the_title($post_id),
                    'edit'   => get_edit_post_link($post_id, 'raw'),
                    'fields' => $hit_fields,
                ];
            }
        }

        $results = [
            'scanned' => $scanned,
            'flagged' => $flagged,
            'time'    => time(),
        ];
        update_option(self::RESULTS_OPTION, $results, false);

        // Notify the admin by e-mail if this is a new detection.
        if (!empty($flagged)) {
            $this->maybe_email_admin($flagged);
        }

        return $results;
    }

    /**
     * E-mail the site admin about detected spam (throttled to once per day).
     *
     * @param array $flagged
     * @return void
     */
    private function maybe_email_admin($flagged)
    {
        if (get_option('ruxoseo_security_email_alerts', '1') !== '1') {
            return;
        }

        $last_sent = get_transient('ruxoseo_security_email_sent');
        if ($last_sent) {
            return; // Already notified in the last 24h.
        }

        $count = count($flagged);
        $admin_email = get_option('admin_email');
        $site = get_bloginfo('name');

        $subject = sprintf(
            /* translators: %s = site name */
            __('[%s] Security alert: possible SEO spam detected', 'ruxoseo'),
            $site
        );

        $body = sprintf(
            /* translators: %d = number of affected items */
            _n(
                'Ruxo SEO detected Chinese/Japanese characters in %d item on your site. This can be a sign of an SEO spam hack.',
                'Ruxo SEO detected Chinese/Japanese characters in %d items on your site. This can be a sign of an SEO spam hack.',
                $count,
                'ruxoseo'
            ),
            $count
        );
        $body .= "\n\n";
        foreach (array_slice($flagged, 0, 20) as $item) {
            $body .= sprintf("- %s (ID %d): %s\n", $item['title'], $item['id'], implode(', ', $item['fields']));
        }
        $body .= "\n" . __('Review these items in your dashboard: Ruxo SEO → Dashboard.', 'ruxoseo');

        wp_mail($admin_email, $subject, $body);
        set_transient('ruxoseo_security_email_sent', time(), DAY_IN_SECONDS);
    }

    /**
     * Show an admin notice if the last scan flagged anything.
     *
     * @return void
     */
    public function maybe_show_notice()
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        if (get_transient('ruxoseo_security_notice_dismissed')) {
            return;
        }

        $results = get_option(self::RESULTS_OPTION, []);
        if (empty($results['flagged'])) {
            return;
        }

        $count = count($results['flagged']);
        $dashboard_url = admin_url('admin.php?page=ruxoseo-dashboard');
        ?>
        <div class="notice notice-error is-dismissible" id="ruxoseo-security-notice">
            <p>
                <strong>⚠️ <?php echo esc_html__('Ruxo SEO — Security Alert', 'ruxoseo'); ?></strong><br>
                <?php
                printf(
                    /* translators: %d = number of affected items */
                    esc_html(_n(
                        'Detected Chinese/Japanese characters in %d item. This may indicate an SEO spam hack.',
                        'Detected Chinese/Japanese characters in %d items. This may indicate an SEO spam hack.',
                        $count,
                        'ruxoseo'
                    )),
                    absint($count)
                );
                ?>
                <a href="<?php echo esc_url($dashboard_url); ?>"><?php echo esc_html__('Review now', 'ruxoseo'); ?></a>
            </p>
        </div>
        <?php
    }

    /**
     * AJAX: run a manual scan.
     *
     * @return void
     */
    public function ajax_run_scan()
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions.');
        }
        check_ajax_referer('ruxoseo_security', 'nonce');

        $results = $this->run_scan();
        wp_send_json_success([
            'scanned' => $results['scanned'],
            'flagged' => count($results['flagged']),
            'items'   => $results['flagged'],
        ]);
    }

    /**
     * Enqueue the small notice-dismiss script (only when the notice may show).
     *
     * @return void
     */
    public function enqueue_notice_script()
    {
        $js = RUXOSEO_DIR . 'assets/js/admin-security-notice.js';
        wp_enqueue_script(
            'ruxoseo-security-notice',
            RUXOSEO_URL . 'assets/js/admin-security-notice.js',
            ['jquery'],
            file_exists($js) ? filemtime($js) : RUXOSEO_VERSION,
            true
        );
        wp_localize_script('ruxoseo-security-notice', 'ruxoseoSecurityNotice', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('ruxoseo_security'),
        ]);
    }

    /**
     * AJAX: dismiss the admin notice for 7 days.
     *
     * @return void
     */
    public function ajax_dismiss_notice()
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions.');
        }
        check_ajax_referer('ruxoseo_security', 'nonce');

        set_transient('ruxoseo_security_notice_dismissed', 1, 7 * DAY_IN_SECONDS);
        wp_send_json_success();
    }

    /**
     * Get the latest scan results (for the dashboard widget).
     *
     * @return array
     */
    public static function get_results()
    {
        return get_option(self::RESULTS_OPTION, ['scanned' => 0, 'flagged' => [], 'time' => 0]);
    }
}
