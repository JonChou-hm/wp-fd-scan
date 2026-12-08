<?php
/**
 * "Manage My Foursome" Captain Magic Link & Self-Service Portal
 *
 * Allows team captains and sponsors to manage their 4-player roster,
 * player handicaps, and apparel sizes securely via a tokenized magic link
 * without requiring a WordPress user account. Includes an automated
 * 48-hour pre-tournament roster freeze.
 *
 * @package WP_Charity_Golf
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_Charity_Golf_Foursome_Portal {

    public static function init(): void {
        // Query vars & URL rewriting
        add_filter('query_vars', [__CLASS__, 'register_query_vars']);
        add_action('template_redirect', [__CLASS__, 'handle_template_redirect']);

        // Shortcodes
        add_shortcode('shotgun_pro_manage_foursome', [__CLASS__, 'render_shortcode']);
        add_shortcode('golf_manage_foursome', [__CLASS__, 'render_shortcode']);

        // AJAX Handlers (Logged in and guest captains)
        add_action('wp_ajax_golf_save_foursome_roster', [__CLASS__, 'ajax_save_roster']);
        add_action('wp_ajax_nopriv_golf_save_foursome_roster', [__CLASS__, 'ajax_save_roster']);

        // Fast QR check-in AJAX endpoint
        add_action('wp_ajax_golf_qr_checkin', [__CLASS__, 'ajax_qr_checkin']);
        add_action('wp_ajax_nopriv_golf_qr_checkin', [__CLASS__, 'ajax_qr_checkin']);
    }

    /**
     * Register query variables for the magic link endpoint
     */
    public static function register_query_vars(array $vars): array {
        $vars[] = 'shotgun_action';
        $vars[] = 'token';
        return $vars;
    }

    /**
     * Get or generate a secure 32-character edit token for a registration
     */
    public static function get_edit_token(int $reg_id, bool $create_if_missing = true): string {
        $token = get_post_meta($reg_id, '_golf_edit_token', true);
        if (empty($token) && $create_if_missing) {
            try {
                $token = bin2hex(random_bytes(16));
            } catch (\Exception $e) {
                $token = wp_generate_password(32, false, false);
            }
            update_post_meta($reg_id, '_golf_edit_token', $token);
        }
        return $token ?: '';
    }

    /**
     * Build the full Captain Magic Link URL
     */
    public static function get_magic_link(int $reg_id): string {
        if (!class_exists('Shotgun_Pro_Gate') || !Shotgun_Pro_Gate::can_use_foursome_portal()) {
            return '';
        }
        $token = self::get_edit_token($reg_id);
        if (empty($token)) {
            return '';
        }
        return add_query_arg([
            'shotgun_action' => 'manage_foursome',
            'token'          => $token,
        ], home_url('/'));
    }

    /**
     * Find a golf_registration post by its unique edit token
     */
    public static function get_registration_by_token(string $token): ?WP_Post {
        $token = sanitize_text_field(trim($token));
        if (empty($token) || strlen($token) < 16) {
            return null;
        }

        $query = new WP_Query([
            'post_type'      => 'golf_registration',
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            'meta_query'     => [
                [
                    'key'     => '_golf_edit_token',
                    'value'   => $token,
                    'compare' => '=',
                ],
            ],
        ]);

        if ($query->have_posts()) {
            return $query->posts[0];
        }

        return null;
    }

    /**
     * Determine if roster editing is locked (based on event registration & roster deadline)
     */
    public static function is_roster_locked(int $event_id): bool {
        $deadline = WP_Charity_Golf_CPT::get_roster_deadline($event_id);
        return !empty($deadline['is_passed']);
    }

    /**
     * Get the human-readable cutoff deadline
     */
    public static function get_lock_deadline_display(int $event_id): string {
        $deadline = WP_Charity_Golf_CPT::get_roster_deadline($event_id);
        return $deadline['formatted'] ?? __('72 hours prior to tournament tee-off', 'shotgun-golf-pro');
    }

    /**
     * Polo shirt sizing options
     */
    public static function get_shirt_sizes(): array {
        return [
            "Men's S"   => "Men's S",
            "Men's M"   => "Men's M",
            "Men's L"   => "Men's L",
            "Men's XL"  => "Men's XL",
            "Men's 2XL" => "Men's 2XL",
            "Men's 3XL" => "Men's 3XL",
            "Women's XS"=> "Women's XS",
            "Women's S" => "Women's S",
            "Women's M" => "Women's M",
            "Women's L" => "Women's L",
            "Women's XL"=> "Women's XL",
            "Women's 2XL"=> "Women's 2XL",
        ];
    }

    /**
     * Dietary restriction options
     */
    public static function get_dietary_options(): array {
        return [
            'standard'    => __("Standard / No Restriction", 'shotgun-golf-pro'),
            'vegetarian'  => __("Vegetarian", 'shotgun-golf-pro'),
            'vegan'       => __("Vegan", 'shotgun-golf-pro'),
            'gluten_free' => __("Gluten-Free", 'shotgun-golf-pro'),
            'other'       => __("Allergies / Other Restrictions", 'shotgun-golf-pro'),
        ];
    }

    /**
     * Intercept URL when shotgun_action=manage_foursome is present
     */
    public static function handle_template_redirect(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public captain portal route.
        $action = get_query_var('shotgun_action') ?: (isset($_GET['shotgun_action']) ? sanitize_key(wp_unslash($_GET['shotgun_action'])) : '');
        if ($action !== 'manage_foursome') {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public captain portal token route.
        $token = get_query_var('token') ?: (isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '');
        self::render_standalone_portal($token);
        exit;
    }

    /**
     * Enqueue portal CSS and JS assets
     */
    public static function enqueue_portal_assets(): void {
        wp_enqueue_style('shotgun-golf-pro-fonts', SHOTGUN_PRO_GOLF_URL . 'assets/css/fonts.css', [], SHOTGUN_PRO_GOLF_VERSION);
        wp_enqueue_style('shotgun-golf-pro-foursome-portal', SHOTGUN_PRO_GOLF_URL . 'assets/css/foursome-portal.css', ['shotgun-golf-pro-fonts'], SHOTGUN_PRO_GOLF_VERSION);
        wp_enqueue_script('shotgun-golf-pro-foursome-portal', SHOTGUN_PRO_GOLF_URL . 'assets/js/foursome-portal.js', [], SHOTGUN_PRO_GOLF_VERSION, true);
        wp_localize_script('shotgun-golf-pro-foursome-portal', 'shotgunFoursomePortal', [
            'ajax_url'      => admin_url('admin-ajax.php'),
            'success_msg'   => __('Roster updated successfully!', 'shotgun-golf-pro'),
            'error_msg'     => __('Failed to save roster.', 'shotgun-golf-pro'),
            'network_error' => __('A network error occurred while saving your roster.', 'shotgun-golf-pro'),
        ]);
    }

    /**
     * Render the shortcode version inside standard theme pages
     */
    public static function render_shortcode(): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public portal shortcode token view.
        $token = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';
        self::enqueue_portal_assets();
        ob_start();
        self::render_portal_content($token, false);
        return ob_get_clean();
    }

    /**
     * Render the standalone branded HTML page for the captain
     */
    public static function render_standalone_portal(string $token): void {
        status_header(200);
        header('Content-Type: text/html; charset=utf-8');
        self::enqueue_portal_assets();
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title><?php esc_html_e('Manage My Foursome & Golfer Pass | Shotgun Golf Pro', 'shotgun-golf-pro'); ?></title>
            <?php wp_head(); ?>
        </head>
        <body>
            <div class="sg-portal-wrap">
                <?php self::render_portal_content($token, true); ?>
            </div>
            <?php wp_footer(); ?>
        </body>
        </html>
        <?php
    }

    /**
     * Render the core portal HTML content
     */
    public static function render_portal_content(string $token, bool $is_standalone = false): void {
        if (!class_exists('Shotgun_Pro_Gate') || !Shotgun_Pro_Gate::can_use_foursome_portal()) {
            echo wp_kses_post(Shotgun_Pro_Gate::render_upgrade_card(
                __('Captain "Manage My Foursome" Portal Requires Shotgun Golf Pro', 'shotgun-golf-pro'),
                __('Empower team captains and corporate sponsors to manage their 4-player roster, handicaps, and polo shirt sizes via passwordless magic links in Shotgun Golf Pro.', 'shotgun-golf-pro'),
                __('PRO FEATURE', 'shotgun-golf-pro')
            ));
            return;
        }
        $reg = self::get_registration_by_token($token);

        if (!$reg) {
            ?>
            <div class="sg-card" style="text-align:center; padding: 48px 24px;">
                <div style="width:56px; height:56px; background:#123e25; color:#ffffff; border-radius:50%; display:flex; align-items:center; justify-content:center; margin:0 auto 16px;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                </div>
                <h2 style="color: #0f172a; margin-top: 0;"><?php esc_html_e('Invalid or Expired Magic Link', 'shotgun-golf-pro'); ?></h2>
                <p style="color: #64748b; max-width: 480px; margin: 0 auto 24px;">
                    <?php esc_html_e('We could not find a tournament registration matching this security token. Please check your confirmation email for the official link, or contact the tournament committee.', 'shotgun-golf-pro'); ?>
                </p>
                <a href="<?php echo esc_url(home_url('/')); ?>" class="sg-btn sg-btn-primary"><?php esc_html_e('Return to Home Page', 'shotgun-golf-pro'); ?></a>
            </div>
            <?php
            return;
        }

        $reg_id      = $reg->ID;
        $event_id    = (int) get_post_meta($reg_id, '_golf_event_id', true) ?: WP_Charity_Golf_CPT::get_active_event_id();
        $pkg_id      = get_post_meta($reg_id, '_golf_package_id', true);
        $packages    = WP_Charity_Golf_CPT::get_event_packages($event_id);
        $pkg_info    = $packages[$pkg_id] ?? ['name' => ucfirst($pkg_id), 'players' => 4];
        $purchaser   = get_post_meta($reg_id, '_golf_purchaser_name', true);
        $company     = get_post_meta($reg_id, '_golf_purchaser_company', true);
        $email       = get_post_meta($reg_id, '_golf_purchaser_email', true);
        $hole        = get_post_meta($reg_id, '_golf_starting_hole', true) ?: 'TBD';
        $mulligans   = WP_Charity_Golf_CPT::get_registration_mulligans($reg_id);
        $raffles     = WP_Charity_Golf_CPT::get_registration_raffles($reg_id);
        $checked_in  = (bool) get_post_meta($reg_id, '_golf_checked_in', true);
        $roster      = get_post_meta($reg_id, '_golf_roster_data', true) ?: [];
        $team_name   = !empty($roster['team_name']) ? $roster['team_name'] : ($company ?: ($purchaser . ' Foursome'));
        $players     = !empty($roster['players']) && is_array($roster['players']) ? $roster['players'] : [];
        $amount_paid = (float) get_post_meta($reg_id, '_golf_amount_paid', true);

        // Tournament event details
        $event_title = get_the_title($event_id) ?: __('Annual Charity Golf Tournament', 'shotgun-golf-pro');
        $course      = get_post_meta($event_id, '_golf_course_name', true) ?: 'Golf Course';
        $address     = get_post_meta($event_id, '_golf_course_address', true) ?: '';
        $date        = get_post_meta($event_id, '_golf_event_date', true);
        $time        = get_post_meta($event_id, '_golf_event_time', true) ?: '09:00';
        $formatted_date = $date ? gmdate('l, F j, Y', strtotime($date)) : 'Date TBD';

        $is_locked    = self::is_roster_locked($event_id);
        $lock_display = self::get_lock_deadline_display($event_id);

        // QR Code Payload
        $token_prefix = substr($token, 0, 8);
        $qr_payload   = sprintf('SHOTGUN:REG:%d:%s', $reg_id, $token_prefix);

        // Total player slots to display (at least 4 for foursomes or package definition)
        $slot_count = max(1, !empty($pkg_info['players']) ? (int)$pkg_info['players'] : 4);
        $shirt_sizes = self::get_shirt_sizes();
        $dietary_options = self::get_dietary_options();
        $apparel_config  = WP_Charity_Golf_CPT::get_event_apparel_config($event_id);
        $dietary_config  = WP_Charity_Golf_CPT::get_event_dietary_config($event_id);

        // 501(c)(3) calculation
        $settings     = get_option('shotgun_pro_golf_settings', []);
        $org_name     = WP_Charity_Golf_CPT::get_organization_name($event_id);
        $org_logo     = WP_Charity_Golf_CPT::get_organization_logo($event_id);
        $ein          = !empty($settings['tax_ein']) ? $settings['tax_ein'] : '';
        $fmv_per_golf = isset($settings['tax_fmv_per_golfer']) ? (float)$settings['tax_fmv_per_golfer'] : 100.00;
        $total_fmv    = $slot_count * $fmv_per_golf;
        $tax_deduct   = max(0.00, $amount_paid - $total_fmv);
        ?>

        <!-- Header -->
        <header class="sg-portal-header">
            <?php
            $portal_cobrand_html = WP_Charity_Golf_CPT::render_cobrand_lockup($event_id, 'portal');
            if (!empty($portal_cobrand_html)):
                echo $portal_cobrand_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            else: ?>
                <div class="sg-portal-crest">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M14.4 6L14 4H5v17h2v-7h5.6l.4 2h7V6z"/></svg>
                </div>
            <?php endif; ?>
            <span class="sg-portal-badge"><?php esc_html_e('Captain Roster Portal', 'shotgun-golf-pro'); ?></span>
            <h1 class="sg-portal-title"><?php echo esc_html($event_title); ?></h1>
            <p class="sg-portal-sub">
                <?php echo esc_html($formatted_date); ?> &bull; <?php echo esc_html($course); ?>
            </p>
        </header>

        <!-- Golfer FastPass & Morning Check-In QR -->
        <div class="sg-fastpass-banner">
            <div class="sg-fastpass-info">
                <span style="background: rgba(201, 151, 56, 0.25); color: #ffd700; border: 1px solid rgba(201, 151, 56, 0.5); font-size: 11px; font-weight: 700; padding: 3px 10px; border-radius: 4px; text-transform: uppercase;">
                    <?php echo esc_html(strtoupper($pkg_info['name'])); ?>
                </span>
                <h3 style="margin-top: 8px;"><?php echo esc_html($team_name); ?></h3>
                <div style="font-size: 14px; color: #cbd5e1;">
                    <strong><?php esc_html_e('Team Captain:', 'shotgun-golf-pro'); ?></strong> <?php echo esc_html($purchaser); ?> (<?php echo esc_html($email); ?>)
                </div>

                <div class="sg-fastpass-meta">
                    <span style="display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" style="color:#ffd700;"><path d="M14.4 6L14 4H5v17h2v-7h5.6l.4 2h7V6z"/></svg>
                        <strong><?php esc_html_e('Starting Hole:', 'shotgun-golf-pro'); ?></strong> 
                        <mark style="background:#ffd700; color:#0d2818; padding:2px 8px; border-radius:4px; font-weight:700;"><?php echo esc_html($hole); ?></mark>
                    </span>
                    <span style="display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" style="color:#cbd5e1;"><circle cx="12" cy="4" r="2"/><path d="M15.89 8.11C15.5 7.72 14.83 7 13.53 7h-2.54c-1.1 0-2 .9-2 2v4c0 .55.45 1 1 1s1-.45 1-1v-3.5h1.23l-1.8 7.19-2.82 2.82c-.39.39-.39 1.02 0 1.41.39.39 1.02.39 1.41 0l3.07-3.07 1.87-4.68.85 2.12c.18.45.54.79.99.93l3.65 1.15c.53.17 1.09-.13 1.25-.66.17-.53-.13-1.09-.66-1.25l-3.08-.97-1.42-3.55 1.77-1.77c.39-.39.39-1.02 0-1.41z"/></svg>
                        <strong><?php esc_html_e('Check-In Status:', 'shotgun-golf-pro'); ?></strong> 
                        <?php if ($checked_in): ?>
                            <span style="color:#4ade80; font-weight:700; display:inline-flex; align-items:center; gap:4px;">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                                <?php esc_html_e('CHECKED IN', 'shotgun-golf-pro'); ?>
                            </span>
                        <?php else: ?>
                            <span style="color:#fde047; font-weight:600; display:inline-flex; align-items:center; gap:4px;">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                <?php esc_html_e('Awaiting Tournament Morning', 'shotgun-golf-pro'); ?>
                            </span>
                        <?php endif; ?>
                    </span>
                    <span style="display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" style="color:#cbd5e1;"><path d="M22 10V6c0-1.11-.9-2-2-2H4c-1.1 0-1.99.89-1.99 2v4c1.1 0 1.99.9 1.99 2s-.89 2-2 2v4c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2v-4c-1.1 0-2-.9-2-2s.9-2 2-2zm-9 7.5h-2v-2h2v2zm0-4.5h-2v-2h2v2zm0-4.5h-2v-2h2v2z"/></svg>
                        <strong><?php esc_html_e('Add-Ons:', 'shotgun-golf-pro'); ?></strong> <?php echo (int) $mulligans; ?> <?php esc_html_e('Mulligans', 'shotgun-golf-pro'); ?> &bull; <?php echo (int) $raffles; ?> <?php esc_html_e('Raffles', 'shotgun-golf-pro'); ?>
                    </span>
                </div>
            </div>

            <!-- Digital QR Pass -->
            <div class="sg-fastpass-qr-box">
                <div id="sgQrCanvasWrap" data-qr="<?php echo esc_attr($qr_payload); ?>">
                    <!-- Inline High-Contrast QR Code SVG/Canvas -->
                </div>
                <div class="sg-fastpass-code">PASS #<?php echo esc_html($reg_id); ?></div>
                <div style="font-size: 10px; color: #64748b; margin-top: 2px;"><?php esc_html_e('Scan at Check-In Desk', 'shotgun-golf-pro'); ?></div>
            </div>
        </div>

        <!-- 1-Click Add to Calendar Card -->
        <?php if (class_exists('WP_Charity_Golf_Calendar')): ?>
            <?php
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output rendered and safely escaped inside calendar card renderer.
            echo WP_Charity_Golf_Calendar::render_web_calendar_card((int) $event_id, (int) $reg_id);
            ?>
        <?php endif; ?>

        <!-- 48-Hour Lock Notice -->
        <?php if ($is_locked): ?>
            <div class="sg-alert sg-alert-locked">
                <span style="display:flex; align-items:center; color:#991b1b;"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg></span>
                <div>
                    <strong><?php esc_html_e('Roster Finalized & Locked:', 'shotgun-golf-pro'); ?></strong>
                    <?php esc_html_e('The 48-hour tournament cutoff has passed. Golfer rosters are currently frozen so clubhouse staff can stage golf carts and print bag tags. If you require an emergency player substitution, please see the check-in desk upon arrival.', 'shotgun-golf-pro'); ?>
                </div>
            </div>
        <?php else: ?>
            <div class="sg-alert sg-alert-info">
                <span style="display:flex; align-items:center; color:#166534;"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg></span>
                <div>
                    <strong><?php esc_html_e('Self-Service Editing Open:', 'shotgun-golf-pro'); ?></strong>
                    <?php
                    $editable_items = [__('player names', 'shotgun-golf-pro'), __('emails', 'shotgun-golf-pro'), __('handicaps', 'shotgun-golf-pro')];
                    if ($apparel_config['mode'] !== 'none') {
                        $editable_items[] = __('polo shirt sizes', 'shotgun-golf-pro');
                    }
                    if ($dietary_config['enabled']) {
                        $editable_items[] = __('dietary needs', 'shotgun-golf-pro');
                    }
                    $editable_str = implode(', ', $editable_items);
                    /* translators: 1: editable fields list, 2: deadline date and time string */
                    printf(wp_kses_post(__('You may update %1$s anytime before <strong>%2$s</strong>.', 'shotgun-golf-pro')), esc_html($editable_str), esc_html($lock_display));
                    ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Roster Editor Form -->
        <div class="sg-card">
            <form id="sgFoursomeRosterForm">
                <input type="hidden" name="action" value="golf_save_foursome_roster">
                <input type="hidden" name="token" value="<?php echo esc_attr($token); ?>">
                <input type="hidden" name="reg_id" value="<?php echo esc_attr($reg_id); ?>">
                <?php wp_nonce_field('golf_foursome_portal_nonce', 'portal_nonce'); ?>

                <div style="margin-bottom: 24px;">
                    <label style="display:block; font-size:13px; font-weight:700; color:#1e293b; margin-bottom:6px; text-transform:uppercase; letter-spacing:0.5px;">
                        <?php esc_html_e('Team or Foursome Name', 'shotgun-golf-pro'); ?>
                    </label>
                    <input type="text" name="team_name" value="<?php echo esc_attr($team_name); ?>" class="sg-input" style="font-size:16px; font-weight:600;" <?php disabled($is_locked); ?> placeholder="e.g. Apex Financial Foursome">
                    <p style="font-size:12px; color:#64748b; margin:4px 0 0;"><?php esc_html_e('This name appears on the tournament cart signs, pairing sheets, and live leaderboard.', 'shotgun-golf-pro'); ?></p>
                </div>

                <h3 style="margin: 0 0 16px; font-size: 18px; color: #123e25; border-bottom: 2px solid #e2e8f0; padding-bottom: 8px; display:flex; align-items:center; gap:8px;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5c-1.66 0-3 1.34-3 3s1.34 3 3 3zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5C6.34 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5c0-2.33-4.67-3.5-7-3.5zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z"/></svg>
                    <span><?php esc_html_e('Player Roster', 'shotgun-golf-pro'); ?> (<?php echo (int) $slot_count; ?> <?php esc_html_e('Slots', 'shotgun-golf-pro'); ?>)</span>
                </h3>

                <div class="sg-grid-2">
                    <?php for ($i = 0; $i < $slot_count; $i++): 
                        $p_data = $players[$i] ?? [];
                        $p_name = $p_data['name'] ?? ($i === 0 ? $purchaser : '');
                        $p_email= $p_data['email'] ?? ($i === 0 ? $email : '');
                        $p_hcp  = $p_data['handicap'] ?? '';
                        $p_shirt= $p_data['shirt'] ?? "Men's L";
                        $p_diet = $p_data['dietary'] ?? 'standard';
                        $p_notes= $p_data['notes'] ?? '';
                    ?>
                        <div class="sg-player-card">
                            <div class="sg-player-card-header">
                                <span class="sg-player-num">
                                    <span style="background:#123e25; color:#ffffff; width:22px; height:22px; border-radius:50%; display:inline-flex; align-items:center; justify-content:center; font-size:11px;"><?php echo (int) ($i + 1); ?></span>
                                    <?php
                                    /* translators: %d: golfer number */
                                    printf(esc_html__('Golfer #%d', 'shotgun-golf-pro'), (int) ($i + 1));
                                    ?>
                                </span>
                                <?php if ($i === 0): ?>
                                    <span class="sg-player-badge" style="background:#e0f2fe; color:#0369a1;"><?php esc_html_e('Captain / Purchaser', 'shotgun-golf-pro'); ?></span>
                                <?php else: ?>
                                    <span class="sg-player-badge"><?php esc_html_e('Team Player', 'shotgun-golf-pro'); ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="sg-form-group">
                                <label><?php esc_html_e('Full Name', 'shotgun-golf-pro'); ?></label>
                                <input type="text" name="players[<?php echo (int) $i; ?>][name]" value="<?php echo esc_attr($p_name); ?>" class="sg-input" placeholder="Player Full Name" <?php disabled($is_locked); ?>>
                            </div>

                            <div class="sg-form-group">
                                <label><?php esc_html_e('Email Address (For Bag Tag & Tee Times)', 'shotgun-golf-pro'); ?></label>
                                <input type="email" name="players[<?php echo (int) $i; ?>][email]" value="<?php echo esc_attr($p_email); ?>" class="sg-input" placeholder="player@example.com" <?php disabled($is_locked); ?>>
                            </div>

                            <div style="display:grid; grid-template-columns: <?php echo ($apparel_config['mode'] !== 'none') ? '1fr 1fr' : '1fr'; ?>; gap: 10px; margin-bottom: 12px;">
                                <div class="sg-form-group" style="margin-bottom:0;">
                                    <label><?php esc_html_e('Handicap / Avg Score', 'shotgun-golf-pro'); ?></label>
                                    <input type="text" name="players[<?php echo (int) $i; ?>][handicap]" value="<?php echo esc_attr($p_hcp); ?>" class="sg-input" placeholder="e.g. 12 or 88" <?php disabled($is_locked); ?>>
                                </div>
                                <?php if ($apparel_config['mode'] === 'included'): ?>
                                    <div class="sg-form-group" style="margin-bottom:0;">
                                        <label><?php esc_html_e('Polo Shirt Size', 'shotgun-golf-pro'); ?></label>
                                        <select name="players[<?php echo (int) $i; ?>][shirt]" class="sg-select" <?php disabled($is_locked); ?>>
                                            <?php foreach ($shirt_sizes as $s_val => $s_label): ?>
                                                <option value="<?php echo esc_attr($s_val); ?>" <?php selected($p_shirt, $s_val); ?>><?php echo esc_html($s_label); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                <?php elseif ($apparel_config['mode'] === 'addon'): 
                                    $has_bought = !empty($p_data['buy_shirt']) || (!empty($p_data['shirt']) && $p_data['shirt'] !== 'none');
                                ?>
                                    <div class="sg-form-group" style="margin-bottom:0;">
                                        <label><?php esc_html_e('Tournament Polo', 'shotgun-golf-pro'); ?> <?php if ($has_bought): ?><span style="color:#166534; font-size:11px; font-weight:700;">(Add-On)</span><?php endif; ?></label>
                                        <?php if ($has_bought): ?>
                                            <select name="players[<?php echo (int) $i; ?>][shirt]" class="sg-select" <?php disabled($is_locked); ?>>
                                                <?php foreach ($shirt_sizes as $s_val => $s_label): ?>
                                                    <option value="<?php echo esc_attr($s_val); ?>" <?php selected($p_shirt, $s_val); ?>><?php echo esc_html($s_label); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        <?php else: ?>
                                            <div style="font-size:13px; color:#64748b; padding:8px 0;"><em><?php esc_html_e('Not purchased during checkout', 'shotgun-golf-pro'); ?></em></div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div style="display:grid; grid-template-columns: <?php echo $dietary_config['enabled'] ? '1fr 1fr' : '1fr'; ?>; gap: 10px;">
                                <?php if ($dietary_config['enabled']): ?>
                                    <div class="sg-form-group" style="margin-bottom:0;">
                                        <label><?php esc_html_e('Dietary Needs', 'shotgun-golf-pro'); ?></label>
                                        <select name="players[<?php echo (int) $i; ?>][dietary]" class="sg-select" <?php disabled($is_locked); ?>>
                                            <?php foreach ($dietary_options as $d_val => $d_label): ?>
                                                <option value="<?php echo esc_attr($d_val); ?>" <?php selected($p_diet, $d_val); ?>><?php echo esc_html($d_label); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                <?php endif; ?>
                                <div class="sg-form-group" style="margin-bottom:0;">
                                    <label><?php esc_html_e('Special Requests / Notes', 'shotgun-golf-pro'); ?></label>
                                    <input type="text" name="players[<?php echo (int) $i; ?>][notes]" value="<?php echo esc_attr($p_notes); ?>" class="sg-input" placeholder="e.g. Shellfish allergy, left-handed" <?php disabled($is_locked); ?>>
                                </div>
                            </div>
                        </div>
                    <?php endfor; ?>
                </div>

                <!-- Actions Bar -->
                <div class="sg-actions-bar">
                    <div>
                        <?php if (!$is_locked): ?>
                            <button type="submit" class="sg-btn sg-btn-primary" id="btnSaveRoster">
                                <span class="btn-text" style="display:inline-flex; align-items:center; gap:6px;">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                                    <span><?php esc_html_e('Save Roster Details', 'shotgun-golf-pro'); ?></span>
                                </span>
                                <span class="btn-spinner" style="display:none; align-items:center; gap:6px;">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                    <span><?php esc_html_e('Saving Changes...', 'shotgun-golf-pro'); ?></span>
                                </span>
                            </button>
                        <?php else: ?>
                            <button type="button" class="sg-btn sg-btn-secondary" style="display:inline-flex; align-items:center; gap:6px;" disabled>
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                <span><?php esc_html_e('Roster Locked for Print', 'shotgun-golf-pro'); ?></span>
                            </button>
                        <?php endif; ?>
                    </div>
                    <div style="display:flex; gap:10px;">
                        <button type="button" class="sg-btn sg-btn-secondary" style="display:inline-flex; align-items:center; gap:6px;" onclick="window.print();">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                            <span><?php esc_html_e('Print FastPass', 'shotgun-golf-pro'); ?></span>
                        </button>
                        <button type="button" class="sg-btn sg-btn-secondary" id="btnCopyMagicLink" style="display:inline-flex; align-items:center; gap:6px;" data-link="<?php echo esc_url(self::get_magic_link($reg_id)); ?>">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                            <span><?php esc_html_e('Copy Magic Link', 'shotgun-golf-pro'); ?></span>
                        </button>
                    </div>
                </div>
            </form>

            <!-- 501(c)(3) Charitable Tax Substantiation Box -->
            <div class="sg-receipt-box">
                <h4 style="display:flex; align-items:center; gap:6px;">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                    <span><?php esc_html_e('Official 501(c)(3) Charitable Tax Substantiation', 'shotgun-golf-pro'); ?></span>
                </h4>
                <p style="margin: 0 0 6px;">
                    <strong><?php echo esc_html($org_name); ?></strong> 
                    <?php if ($ein): ?>&bull; <strong><?php esc_html_e('Federal EIN:', 'shotgun-golf-pro'); ?></strong> <code><?php echo esc_html($ein); ?></code><?php endif; ?>
                </p>
                <div style="display:flex; flex-wrap:wrap; gap:16px; margin: 8px 0; font-size:12px;">
                    <div><strong><?php esc_html_e('Total Registration Paid:', 'shotgun-golf-pro'); ?></strong> $<?php echo number_format($amount_paid, 2); ?></div>
                    <div><strong><?php esc_html_e('Fair Market Value (Goods/Lunch):', 'shotgun-golf-pro'); ?></strong> $<?php echo number_format($total_fmv, 2); ?> (<?php echo (int) $slot_count; ?> &times; $<?php echo number_format($fmv_per_golf, 2); ?>)</div>
                    <div><strong><?php esc_html_e('Eligible Tax-Deductible Contribution:', 'shotgun-golf-pro'); ?></strong> <mark style="background:#dcfce7; color:#166534; font-weight:700; padding:1px 6px; border-radius:3px;">$<?php echo number_format($tax_deduct, 2); ?></mark></div>
                </div>
                <p style="font-size: 11px; color: #78716c; margin: 6px 0 0; line-height: 1.4;">
                    <?php esc_html_e('In accordance with IRS Section 170(f)(8), no goods or services were provided in exchange for this contribution other than the recreational golf amenities and banquet meal specified above. Please retain this receipt for your personal tax records.', 'shotgun-golf-pro'); ?>
                </p>
                <?php if (class_exists('WP_Charity_Golf_PDF_Receipt') && Shotgun_Pro_Gate::can_use_pdf_receipts() && !empty($reg_id)): ?>
                <div style="margin-top:12px; padding-top:10px; border-top:1px dashed #d6d3d1;">
                    <a href="<?php echo esc_url(WP_Charity_Golf_PDF_Receipt::get_pdf_download_url($reg_id, $token)); ?>" target="_blank" class="sg-btn" style="display:inline-flex; align-items:center; gap:6px; background:#123e25; color:#ffffff; font-size:12px; font-weight:700; padding:6px 14px; text-decoration:none; border-radius:4px; box-shadow:0 1px 2px rgba(0,0,0,0.06);">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                        <span><?php esc_html_e('Download Official PDF Tax Receipt', 'shotgun-golf-pro'); ?></span>
                    </a>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Toast Feedback -->
        <div id="sgToast" class="sg-toast">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
            <span id="sgToastMsg"><?php esc_html_e('Roster changes saved successfully!', 'shotgun-golf-pro'); ?></span>
        </div>
        <?php
    }

    /**
     * AJAX Endpoint: Save Roster Updates from Captain
     */
    public static function ajax_save_roster(): void {
        check_ajax_referer('golf_foursome_portal_nonce', 'portal_nonce');
        if (!class_exists('Shotgun_Pro_Gate') || !Shotgun_Pro_Gate::can_use_foursome_portal()) {
            wp_send_json_error(['message' => __('Captain portal requires Shotgun Golf Pro.', 'shotgun-golf-pro')], 403);
        }

        $token  = isset($_POST['token']) ? sanitize_text_field(wp_unslash($_POST['token'])) : '';
        $reg_id = isset($_POST['reg_id']) ? absint(wp_unslash($_POST['reg_id'])) : 0;
        $reg    = self::get_registration_by_token($token);

        if (!$reg || $reg->ID !== $reg_id) {
            wp_send_json_error(['message' => __('Invalid security token or registration record.', 'shotgun-golf-pro')], 403);
        }

        $event_id = (int) get_post_meta($reg_id, '_golf_event_id', true) ?: WP_Charity_Golf_CPT::get_active_event_id();
        if (self::is_roster_locked($event_id)) {
            wp_send_json_error(['message' => __('Rosters are finalized and locked for clubhouse print. Please visit the check-in desk for assistance.', 'shotgun-golf-pro')], 400);
        }

        $team_name   = isset($_POST['team_name']) ? sanitize_text_field(wp_unslash($_POST['team_name'])) : '';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Elements sanitized individually in foreach loop below.
        $raw_players = isset($_POST['players']) && is_array($_POST['players']) ? wp_unslash($_POST['players']) : [];
        $players     = [];
        $valid_shirts = self::get_shirt_sizes();
        $valid_diets  = self::get_dietary_options();

        $pkg_id = get_post_meta($reg_id, '_golf_package_id', true);
        $packages = WP_Charity_Golf_CPT::get_event_packages($event_id);
        $max_players = isset($packages[$pkg_id]['players']) ? (int)$packages[$pkg_id]['players'] : 4;
        $apparel_config = WP_Charity_Golf_CPT::get_event_apparel_config($event_id);
        $dietary_config = WP_Charity_Golf_CPT::get_event_dietary_config($event_id);

        // Retrieve existing roster to preserve buy_shirt flags
        $existing_roster  = get_post_meta($reg_id, '_golf_roster_data', true) ?: [];
        $existing_players = $existing_roster['players'] ?? [];

        if (is_array($raw_players)) {
            $idx = 0;
            foreach ($raw_players as $p) {
                $p_name = sanitize_text_field($p['name'] ?? '');
                if (!empty($p_name)) {
                    $orig_p = $existing_players[$idx] ?? [];
                    $has_bought_shirt = !empty($orig_p['buy_shirt']);
                    $raw_shirt = sanitize_text_field($p['shirt'] ?? ($apparel_config['mode'] === 'addon' && !$has_bought_shirt ? '' : "Men's L"));
                    $raw_diet  = sanitize_text_field($p['dietary'] ?? 'standard');
                    $players[] = [
                        'name'      => $p_name,
                        'email'     => sanitize_email($p['email'] ?? ''),
                        'handicap'  => sanitize_text_field($p['handicap'] ?? ''),
                        'shirt'     => ($apparel_config['mode'] === 'none') ? '' : (isset($valid_shirts[$raw_shirt]) ? $raw_shirt : ($apparel_config['mode'] === 'addon' && !$has_bought_shirt ? '' : "Men's L")),
                        'buy_shirt' => $has_bought_shirt ? 1 : 0,
                        'dietary'   => $dietary_config['enabled'] ? (isset($valid_diets[$raw_diet]) ? $raw_diet : 'standard') : 'standard',
                        'notes'     => sanitize_text_field($p['notes'] ?? ''),
                    ];
                    $idx++;
                }
            }
        }

        if ($max_players > 0 && count($players) > $max_players) {
            $players = array_slice($players, 0, $max_players);
        }

        $roster_data = [
            'team_name' => $team_name,
            'players'   => $players,
        ];

        update_post_meta($reg_id, '_golf_roster_data', $roster_data);
        WP_Charity_Golf_CPT::invalidate_event_stats_cache($event_id);

        wp_send_json_success([
            'message' => __('Roster and apparel sizes updated successfully!', 'shotgun-golf-pro'),
            'team_name' => $team_name,
            'player_count' => count($players),
        ]);
    }

    /**
     * AJAX Endpoint: Instant Check-In from Tablet QR Scanner
     */
    public static function ajax_qr_checkin(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce retrieved below for immediate verification.
        $raw_nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : (isset($_SERVER['HTTP_X_WP_NONCE']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_X_WP_NONCE'])) : '');
        $nonce     = $raw_nonce;
        if (!wp_verify_nonce($nonce, 'wp_golf_kiosk_nonce') && !current_user_can('edit_posts')) {
            wp_send_json_error(['message' => __('Security check failed. Please refresh the page.', 'shotgun-golf-pro')], 403);
        }

        // Enforce staff authorization for kiosk check-in operations
        if (!WP_Charity_Golf_Admin::is_staff_authorized()) {
            wp_send_json_error(['message' => __('Unauthorized kiosk session. Please enter staff passcode.', 'shotgun-golf-pro')], 403);
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
        $raw_code = isset($_POST['qr_data']) ? sanitize_text_field(wp_unslash($_POST['qr_data'])) : '';
        if (empty($raw_code)) {
            wp_send_json_error(['message' => __('No QR payload received.', 'shotgun-golf-pro')], 400);
        }

        // Expected format: SHOTGUN:REG:{reg_id}:{token_prefix} or direct reg_id number
        $reg_id = 0;
        if (preg_match('/SHOTGUN:REG:(\d+):([a-zA-Z0-9]+)/i', $raw_code, $matches)) {
            $reg_id = absint($matches[1]);
            $token_prefix = $matches[2];
            $saved_token = get_post_meta($reg_id, '_golf_edit_token', true);
            if (!empty($saved_token) && strpos($saved_token, $token_prefix) !== 0) {
                wp_send_json_error(['message' => __('Invalid QR token verification.', 'shotgun-golf-pro')], 403);
            }
        } elseif (is_numeric($raw_code)) {
            $reg_id = absint($raw_code);
        }

        if (!$reg_id || get_post_type($reg_id) !== 'golf_registration') {
            wp_send_json_error(['message' => __('Registration record not found.', 'shotgun-golf-pro')], 404);
        }

        // Mark as checked in
        update_post_meta($reg_id, '_golf_checked_in', 1);

        $event_id    = (int) get_post_meta($reg_id, '_golf_event_id', true) ?: WP_Charity_Golf_CPT::get_active_event_id();
        WP_Charity_Golf_CPT::invalidate_event_stats_cache($event_id);
        $stats       = WP_Charity_Golf_CPT::get_event_stats($event_id, true);
        $roster      = get_post_meta($reg_id, '_golf_roster_data', true) ?: [];
        $purchaser   = get_post_meta($reg_id, '_golf_purchaser_name', true);
        $company     = get_post_meta($reg_id, '_golf_purchaser_company', true);
        $team_name   = !empty($roster['team_name']) ? $roster['team_name'] : ($company ?: ($purchaser . ' Team'));
        $hole        = get_post_meta($reg_id, '_golf_starting_hole', true) ?: 'TBD';
        $mulligans   = WP_Charity_Golf_CPT::get_registration_mulligans($reg_id);
        $raffles     = WP_Charity_Golf_CPT::get_registration_raffles($reg_id);
        $pkg_id      = strtoupper(get_post_meta($reg_id, '_golf_package_id', true));

        wp_send_json_success([
            'message'        => sprintf(
                /* translators: 1: team or purchaser name, 2: starting hole */
                esc_html__('Checked in: %1$s (Hole %2$s)', 'shotgun-golf-pro'),
                $team_name,
                $hole
            ),
            'reg_id'         => $reg_id,
            'team_name'      => $team_name,
            'purchaser'      => $purchaser,
            'starting_hole'  => $hole,
            'mulligans'      => $mulligans,
            'raffle_tickets' => $raffles,
            'package'        => $pkg_id,
            'checked_in'     => true,
            'stats'          => $stats,
        ]);
    }
}
