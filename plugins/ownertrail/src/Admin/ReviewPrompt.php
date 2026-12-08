<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Cron\Scheduler;
use OwnerTrail\Integrity\Runner;

/**
 * One request for a review (1.3.6), within the plugin directory's rules.
 *
 * Shown only on OwnerTrail's own screens (Notices::render(), which they all
 * call), only to an administrator, only once OwnerTrail has been on the site
 * for two weeks and has finished at least one full check - so the person asked
 * has seen it work. One line, no stars, nothing offered for it. Leave a
 * review or Dismiss, and it never comes back on this site.
 */
final class ReviewPrompt
{
    const SINCE_OPTION = 'ownertrail_review_since';
    const STATE_OPTION = 'ownertrail_review_prompt';
    const ACTION = 'ownertrail_review_prompt';
    const AFTER = 1209600; // 14 days
    const REVIEW_URL = 'https://wordpress.org/support/plugin/ownertrail/reviews/#new-post';

    public static function register(): void
    {
        add_action('admin_post_' . self::ACTION, array(self::class, 'handle'));
    }

    /** Pure: whether to ask now. */
    public static function due(string $state, int $since, int $lastCheck, int $now): bool
    {
        return $state === '' && $since > 0 && $now - $since >= self::AFTER && $lastCheck > 0;
    }

    public static function html(int $now): string
    {
        if (!current_user_can('manage_options')) {
            return '';
        }
        $since = (int) get_option(self::SINCE_OPTION, 0);
        if ($since === 0) {
            // The clock starts the first time an administrator opens OwnerTrail.
            update_option(self::SINCE_OPTION, $now, false);

            return '';
        }
        $lastCheck = max((int) get_option(Runner::LAST_OPTION, 0), (int) get_option(Scheduler::LAST_FULL_SCAN_OPTION, 0));
        if (!self::due((string) get_option(self::STATE_OPTION, ''), $since, $lastCheck, $now)) {
            return '';
        }
        $link = static function (string $do): string {
            return wp_nonce_url(add_query_arg(array('action' => self::ACTION, 'do' => $do), admin_url('admin-post.php')), self::ACTION);
        };

        return sprintf(
            '<div class="notice notice-info inline ownertrail-review-prompt"><p>%1$s <a href="%2$s" target="_blank" rel="noopener">%3$s</a> &middot; <a href="%4$s">%5$s</a></p></div>',
            esc_html__('OwnerTrail has been checking this site for two weeks. If it has been useful, a short review on WordPress.org helps other site owners find it.', 'ownertrail'),
            esc_url($link('review')),
            esc_html__('Leave a review', 'ownertrail'),
            esc_url($link('dismiss')),
            esc_html__('Dismiss', 'ownertrail')
        );
    }

    /** Capability first, then nonce; either answer is final. */
    public static function handle(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'ownertrail'), '', array('response' => 403));
        }
        check_admin_referer(self::ACTION);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked above.
        $do = RequestGuard::enumValue(isset($_GET['do']) ? sanitize_key(wp_unslash($_GET['do'])) : '', array('review', 'dismiss'), 'dismiss');
        update_option(self::STATE_OPTION, $do === 'review' ? 'reviewed' : 'dismissed', false);

        if ($do === 'review') {
            add_filter('allowed_redirect_hosts', static function ($hosts) {
                return array_merge((array) $hosts, array('wordpress.org'));
            });
            wp_safe_redirect(self::REVIEW_URL);
            exit;
        }
        $back = wp_get_referer();
        wp_safe_redirect($back ? $back : admin_url('admin.php?page=ownertrail'));
        exit;
    }
}
