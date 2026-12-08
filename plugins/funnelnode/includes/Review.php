<?php
declare(strict_types=1);

namespace FunnelNode;

defined('ABSPATH') || exit;

final class Review
{
    public const FIRST_LEAD_OPTION = 'funnelnode_first_lead_at';

    private const ACTION    = 'funnelnode_review';
    private const USER_META = 'funnelnode_review';
    private const DELAY     = 7 * DAY_IN_SECONDS;
    private const SNOOZE    = 14 * DAY_IN_SECONDS;
    private const REVIEW_URL = 'https://wordpress.org/support/plugin/funnelnode/reviews/#new-post';

    public function register(): void
    {
        add_action('admin_notices', [$this, 'render_notice']);
        add_action('admin_post_' . self::ACTION, [$this, 'handle_choice']);
    }

    public static function remember_first_lead(): void
    {
        if (! get_option(self::FIRST_LEAD_OPTION)) {
            update_option(self::FIRST_LEAD_OPTION, time(), false);
        }
    }

    public function render_notice(): void
    {
        if (! $this->should_show()) {
            return;
        }

        $url = static fn (string $choice): string => wp_nonce_url(
            admin_url('admin-post.php?action=' . self::ACTION . '&choice=' . $choice),
            self::ACTION
        );

        echo '<div class="notice notice-info wpfb-review" style="border-left-color:#5b5bd6;">';
        echo '<p><strong>' . esc_html__('Enjoying FunnelNode?', 'funnelnode') . '</strong> ';
        echo esc_html__('You have been collecting leads with FunnelNode for a while now. If it helps you, would you leave a short review on WordPress.org? It helps others find the plugin — thank you!', 'funnelnode');
        echo '</p><p>';
        echo '<a class="button button-primary" href="' . esc_url($url('review')) . '" target="_blank" rel="noopener">'
            . esc_html__('Leave a review', 'funnelnode') . '</a> ';
        echo '<a class="button" href="' . esc_url($url('later')) . '">' . esc_html__('Maybe later', 'funnelnode') . '</a> ';
        echo '<a class="button-link" style="margin-left:6px;" href="' . esc_url($url('done')) . '">'
            . esc_html__('I already did', 'funnelnode') . '</a>';
        echo '</p></div>';
    }

    public function handle_choice(): void
    {
        check_admin_referer(self::ACTION);
        if (! current_user_can(Plugin::capability())) {
            wp_die(esc_html__('Sorry, you are not allowed to do that.', 'funnelnode'), '', ['response' => 403]);
        }

        $choice  = sanitize_key(wp_unslash((string) ($_GET['choice'] ?? '')));
        $user_id = get_current_user_id();

        if ('later' === $choice) {
            update_user_meta($user_id, self::USER_META, (string) (time() + self::SNOOZE));
        } else {
            update_user_meta($user_id, self::USER_META, 'done');
        }

        if ('review' === $choice) {
            // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- fixed wordpress.org URL.
            wp_redirect(self::REVIEW_URL);
            exit;
        }

        wp_safe_redirect(wp_get_referer() ?: admin_url('admin.php?page=' . Admin::MENU_SLUG));
        exit;
    }

    private function should_show(): bool
    {
        if (! current_user_can(Plugin::capability())) {
            return false;
        }

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (! $screen || ! str_contains((string) $screen->id, 'funnelnode')) {
            return false;
        }

        $first = (int) get_option(self::FIRST_LEAD_OPTION);
        if (! $first || time() < $first + self::DELAY) {
            return false;
        }

        $state = (string) get_user_meta(get_current_user_id(), self::USER_META, true);
        if ('done' === $state) {
            return false;
        }

        return ! ($state !== '' && time() < (int) $state);
    }
}
