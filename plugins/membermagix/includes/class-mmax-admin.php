<?php
/**
 * MMAX Admin Module
 *
 * Owns the admin menu, tabbed settings shell, enqueue logic, and Dashboard tab.
 * Modules register their tabs via the 'mmax_admin_tabs' filter.
 *
 * @package MemberMagix
 */

declare(strict_types=1);

namespace MemberMagix\Module;

if (!defined('ABSPATH')) {
    exit;
}

class MMAX_Admin {
    /**
     * Initialize: menu registration, enqueue, tab routing.
     */
    public static function init(): void {
        add_action('admin_menu', [__CLASS__, 'register_menu'], 5);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_scripts']);
        add_action('wp_ajax_mmax_review_prompt_action', [__CLASS__, 'ajax_review_prompt_action']);
    }

    /**
     * Register the top-level menu and remove the duplicate Settings submenu.
     */
    public static function register_menu(): void {
        add_menu_page(
            __('MemberMagix', 'membermagix'),
            __('MemberMagix', 'membermagix'),
            'manage_options',
            'mmax-settings',
            [__CLASS__, 'render_tabbed_settings_page'],
            'dashicons-groups',
            30
        );

        // WordPress auto-creates a submenu item matching the parent slug.
        // Remove it so there's no duplicate "MemberMagix" or "Settings" entry.
        remove_submenu_page('mmax-settings', 'mmax-settings');
    }

    /**
     * Enqueue admin CSS and JS on MMAX pages.
     */
    public static function enqueue_scripts(string $hook): void {
        // Load admin CSS on MMAX pages and overlay editor
        $mmax_pages = [
            'toplevel_page_mmax-settings',
            'membermagix_page_mmax-member-management',
            'post.php',
            'post-new.php',
        ];

        if (in_array($hook, $mmax_pages, true) || strpos($hook, 'mmax') !== false) {
            wp_enqueue_style(
                'mmax-admin',
                MMAX_PLUGIN_URL . 'assets/css/admin.css',
                [],
                MMAX_VERSION
            );

            // Shared admin script handle for inline scripts (meta box toggle, test email, SMTP notice).
            wp_register_script('mmax-admin-js', '', [], MMAX_VERSION, true);
            wp_enqueue_script('mmax-admin-js');
        }

        // Review prompt JS (lightweight, runs on any MMAX admin page with the prompt)
        if ($hook === 'toplevel_page_mmax-settings') {
            wp_enqueue_script(
                'mmax-review-prompt',
                MMAX_PLUGIN_URL . 'assets/js/mmax-review-prompt.js',
                [],
                MMAX_VERSION,
                true
            );
        }

        // Color picker for Style tab
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin page tab parameter, no form action.
        if ($hook === 'toplevel_page_mmax-settings' && sanitize_key(wp_unslash($_GET['tab'] ?? '')) === 'style') {
            wp_enqueue_style('wp-color-picker');
            wp_enqueue_script('wp-color-picker');
            wp_add_inline_script('wp-color-picker', "
                jQuery(document).ready(function($){
                    $('.mmax-color-picker').wpColorPicker();
                });
            ");
        }
    }

    /**
     * Collect tabs from modules via filter, sort by priority, render the shell.
     */
    public static function render_tabbed_settings_page(): void {
        if (!current_user_can('manage_options')) {
            return;
        }

        // Dashboard tab is always first — owned by MMAX_Admin
        $tabs = [
            'dashboard' => [
                'label'    => __('Dashboard', 'membermagix'),
                'callback' => [__CLASS__, 'render_tab_dashboard'],
                'priority' => 10,
            ],
        ];

        /**
         * Filter the admin tabs.
         *
         * Each module adds its tab(s) with keys: label, callback, priority.
         * Optional: 'condition' (bool) — if false, tab is not shown.
         *
         * @param array $tabs Registered tabs keyed by slug.
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- mmax_ is our prefix
        $tabs = apply_filters('mmax_admin_tabs', $tabs);

        // Remove tabs whose condition is explicitly false
        $tabs = array_filter($tabs, function ($tab) {
            return !isset($tab['condition']) || $tab['condition'];
        });

        // Sort by priority
        uasort($tabs, function ($a, $b) {
            return ($a['priority'] ?? 50) <=> ($b['priority'] ?? 50);
        });

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin page tab parameter, no form action.
        $current_tab = sanitize_key(wp_unslash($_GET['tab'] ?? 'dashboard'));
        if (!isset($tabs[$current_tab])) {
            $current_tab = 'dashboard';
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('MemberMagix Settings', 'membermagix'); ?></h1>
            <nav class="nav-tab-wrapper">
                <?php foreach ($tabs as $slug => $tab): ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=mmax-settings&tab=' . $slug)); ?>"
                       class="nav-tab <?php echo $current_tab === $slug ? 'nav-tab-active' : ''; ?>">
                        <?php echo esc_html($tab['label']); ?>
                    </a>
                <?php endforeach; ?>
            </nav>
            <div style="margin-top: 20px;">
                <?php
                if (isset($tabs[$current_tab]['callback']) && is_callable($tabs[$current_tab]['callback'])) {
                    call_user_func($tabs[$current_tab]['callback']);
                }
                ?>
            </div>
        </div>
        <?php
    }

    /**
     * Render the Dashboard tab content.
     */
    public static function render_tab_dashboard(): void {
        $tier = __('Free', 'membermagix');
        ?>
        <div class="mmax-dashboard">
            <!-- Hero banner -->
            <div class="mmax-dashboard-hero">
                <div class="mmax-dashboard-hero-icon">
                    <span class="dashicons dashicons-groups"></span>
                </div>
                <div class="mmax-dashboard-hero-text">
                    <h2><?php esc_html_e('MemberMagix', 'membermagix'); ?></h2>
                    <p class="mmax-dashboard-hero-meta">
                        <?php
                        /* translators: %s: plugin version number */
                        printf(esc_html__('Version %s', 'membermagix'), esc_html(MMAX_VERSION));
                        ?>
                        <span class="mmax-tier-badge"><?php echo esc_html($tier); ?></span>
                    </p>
                </div>
            </div>

            <div class="mmax-dashboard-tagline">
                <h3 class="mmax-dashboard-tagline-headline"><?php esc_html_e('Your content. Your community. Yours to keep.', 'membermagix'); ?></h3>
                <p><?php esc_html_e('Everything you need to grow your audience. Free — no limits on posts, pages, or members.', 'membermagix'); ?></p>
            </div>

            <!-- Getting Started -->
            <div class="mmax-dashboard-section-title"><?php esc_html_e('Get Started', 'membermagix'); ?></div>
            <ol class="mmax-steps-list">
                <li>
                    <div class="mmax-step-number">1</div>
                    <div class="mmax-step-body">
                        <h4><?php esc_html_e('Protect a post', 'membermagix'); ?></h4>
                        <p><?php echo wp_kses(
                            __('Edit any post, scroll to the <strong>Content Protection</strong> meta box, and enable protection. Add <code>[mmax_cutoff]</code> where you want the teaser to end — everything below it is hidden and never delivered to non-members.', 'membermagix'),
                            ['strong' => [], 'code' => []]
                        ); ?></p>
                    </div>
                </li>
                <li>
                    <div class="mmax-step-number">2</div>
                    <div class="mmax-step-body">
                        <h4><?php esc_html_e('Check email delivery', 'membermagix'); ?></h4>
                        <p><?php esc_html_e('MemberMagix sends magic links via email. Install an SMTP plugin (e.g. FluentSMTP) for reliable delivery.', 'membermagix'); ?></p>
                    </div>
                </li>
                <li>
                    <div class="mmax-step-number">3</div>
                    <div class="mmax-step-body">
                        <h4><?php esc_html_e('Start building your community', 'membermagix'); ?></h4>
                        <p><?php esc_html_e('Publish your post — visitors see the teaser, sign up with a magic link, and get instant access. No passwords needed.', 'membermagix'); ?></p>
                    </div>
                </li>
            </ol>

            <!-- Review prompt banner -->
            <?php self::render_review_prompt('dashboard'); ?>

            <!-- Quick links -->
            <div class="mmax-dashboard-section-title"><?php esc_html_e('Quick Links', 'membermagix'); ?></div>
            <div class="mmax-quick-links">
                <div class="mmax-quick-links-list">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=mmax-settings&tab=general')); ?>" class="button"><?php esc_html_e('Settings', 'membermagix'); ?></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=mmax-member-management')); ?>" class="button"><?php esc_html_e('Members', 'membermagix'); ?></a>
                    <a href="https://membermagix.com" class="button" target="_blank"><?php esc_html_e('Website', 'membermagix'); ?></a>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Check if the current user is eligible to see the review prompt.
     *
     * Conditions: 7+ days since install, not dismissed, not snoozed (or snooze expired), not already reviewed.
     *
     * @return bool
     */
    public static function is_review_prompt_eligible(): bool {
        $installed_at = (int) get_option('mmax_installed_at', 0);
        if ($installed_at === 0 || (time() - $installed_at) < 7 * DAY_IN_SECONDS) {
            return false;
        }

        $user_id = get_current_user_id();

        if (get_user_meta($user_id, 'mmax_review_left', true)) {
            return false;
        }

        if (get_user_meta($user_id, 'mmax_review_prompt_dismissed', true)) {
            return false;
        }

        $snoozed = (int) get_user_meta($user_id, 'mmax_review_prompt_snoozed', true);
        if ($snoozed > 0 && (time() - $snoozed) < 90 * DAY_IN_SECONDS) {
            return false;
        }

        return true;
    }

    /**
     * AJAX handler for review prompt actions.
     */
    public static function ajax_review_prompt_action(): void {
        check_ajax_referer('mmax_review_prompt', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Unauthorized', 'membermagix')]);
        }

        $action = sanitize_key(wp_unslash($_POST['prompt_action'] ?? ''));
        $user_id = get_current_user_id();

        switch ($action) {
            case 'dismiss':
                update_user_meta($user_id, 'mmax_review_prompt_dismissed', true);
                break;
            case 'snooze':
                update_user_meta($user_id, 'mmax_review_prompt_snoozed', time());
                break;
            case 'left_review':
                update_user_meta($user_id, 'mmax_review_left', true);
                break;
            case 'not_happy':
                update_user_meta($user_id, 'mmax_review_prompt_dismissed', true);
                break;
            default:
                wp_send_json_error(['message' => __('Invalid action', 'membermagix')]);
        }

        wp_send_json_success();
    }

    /**
     * Render the two-step review prompt.
     *
     * @param string $context 'upgrade' or 'dashboard'.
     */
    public static function render_review_prompt(string $context = 'upgrade'): void {
        if (!self::is_review_prompt_eligible()) {
            return;
        }

        $nonce = wp_create_nonce('mmax_review_prompt');
        $is_dashboard = $context === 'dashboard';
        ?>
        <div class="mmax-review-prompt<?php echo $is_dashboard ? ' mmax-review-prompt-banner' : ''; ?>" data-nonce="<?php echo esc_attr($nonce); ?>">
            <!-- Step 1: Sentiment question -->
            <div class="mmax-review-step mmax-review-step-1">
                <?php if ($is_dashboard): ?>
                    <div class="mmax-review-banner-content">
                        <span class="mmax-review-icon">&hearts;</span>
                        <span><?php esc_html_e('Enjoying MemberMagix? Leave a review and help other site owners discover it!', 'membermagix'); ?></span>
                        <button type="button" class="button button-small mmax-review-action" data-step="happy"><?php esc_html_e('Leave a Review', 'membermagix'); ?></button>
                        <button type="button" class="mmax-review-dismiss-x mmax-review-action" data-step="dismiss" aria-label="<?php esc_attr_e('Dismiss', 'membermagix'); ?>">&times;</button>
                    </div>
                <?php else: ?>
                    <span class="mmax-review-icon">&hearts;</span>
                    <h4><?php esc_html_e('Enjoying MemberMagix?', 'membermagix'); ?></h4>
                    <p><?php esc_html_e("We'd love to know how things are going.", 'membermagix'); ?></p>
                    <div class="mmax-review-actions">
                        <button type="button" class="button button-primary mmax-review-action" data-step="happy"><?php esc_html_e("Yes, I'm enjoying it!", 'membermagix'); ?></button>
                        <button type="button" class="mmax-review-link mmax-review-action" data-step="unhappy"><?php esc_html_e('Not really', 'membermagix'); ?></button>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Step 2a: Happy → review request -->
            <div class="mmax-review-step mmax-review-step-2a" style="display: none;">
                <span class="mmax-review-icon">&starf;</span>
                <h4><?php esc_html_e("That's wonderful to hear!", 'membermagix'); ?></h4>
                <p><?php esc_html_e('Would you mind leaving us a quick review on WordPress.org? It helps other site owners discover MemberMagix.', 'membermagix'); ?></p>
                <div class="mmax-review-actions">
                    <a href="https://wordpress.org/support/plugin/membermagix/reviews/#new-post" target="_blank" rel="noopener noreferrer" class="button button-primary mmax-review-action" data-step="leave_review"><?php esc_html_e('Leave a Review', 'membermagix'); ?> &rarr;</a>
                    <button type="button" class="mmax-review-link mmax-review-action" data-step="snooze"><?php esc_html_e('Maybe later', 'membermagix'); ?></button>
                </div>
            </div>

            <!-- Step 2b: Unhappy → feedback -->
            <div class="mmax-review-step mmax-review-step-2b" style="display: none;">
                <h4><?php esc_html_e("We're sorry to hear that.", 'membermagix'); ?></h4>
                <p><?php esc_html_e("We'd love to make things better. Would you tell us what's not working?", 'membermagix'); ?></p>
                <div class="mmax-review-actions">
                    <a href="mailto:support@membermagix.com?subject=MemberMagix%20Feedback" class="button button-primary mmax-review-action" data-step="send_feedback"><?php esc_html_e('Send Feedback', 'membermagix'); ?> &rarr;</a>
                    <button type="button" class="mmax-review-link mmax-review-action" data-step="dismiss"><?php esc_html_e('Dismiss', 'membermagix'); ?></button>
                </div>
            </div>

            <!-- Step 3: Thank you -->
            <div class="mmax-review-step mmax-review-step-thanks" style="display: none;">
                <span class="mmax-review-icon">&hearts;</span>
                <h4><?php esc_html_e('Thank you! Your support means the world.', 'membermagix'); ?></h4>
            </div>
        </div>
        <?php
    }
}
