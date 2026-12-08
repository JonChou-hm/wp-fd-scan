<?php
/**
 * Quick-Start Onboarding Setup Wizard for Shotgun Golf Pro
 *
 * Provides a 5-step interactive onboarding experience for tournament organizers,
 * guiding them through event details, pricing presets, Stripe configuration,
 * tablet kiosk security, and demo data initialization.
 *
 * @package Shotgun_Pro
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_Charity_Golf_Wizard {

    public static function init(): void {
        add_action('admin_menu', [__CLASS__, 'register_wizard_page']);
        add_action('admin_init', [__CLASS__, 'handle_wizard_actions']);
    }

    /**
     * Register hidden submenu for Setup Wizard
     */
    public static function register_wizard_page(): void {
        add_submenu_page(
            'shotgun-golf-pro',
            __('Shotgun Golf Pro Setup Wizard', 'shotgun-golf-pro'),
            __('Quick-Start Wizard', 'shotgun-golf-pro'),
            'manage_options',
            'shotgun-golf-pro-wizard',
            [__CLASS__, 'render_wizard_page']
        );
    }

    /**
     * Handle POST submissions between wizard steps
     */
    public static function handle_wizard_actions(): void {
        if (!isset($_POST['shotgun_wizard_step'])) {
            return;
        }

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized access', 'shotgun-golf-pro'));
        }

        check_admin_referer('shotgun_pro_wizard_nonce');

        $step = absint(wp_unslash($_POST['shotgun_wizard_step'] ?? 0));
        $event_id = !empty($_POST['event_id']) ? absint(wp_unslash($_POST['event_id'])) : WP_Charity_Golf_CPT::get_active_event_id();
        $settings = get_option('shotgun_pro_golf_settings', []);

        // Ensure we have a tournament post
        if (!$event_id) {
            $event_id = wp_insert_post([
                'post_title'   => !empty($_POST['event_title']) ? sanitize_text_field(wp_unslash($_POST['event_title'])) : __('Annual Charity Golf Tournament', 'shotgun-golf-pro'),
                'post_type'    => 'golf_event',
                'post_status'  => 'publish',
            ]);
        }

        switch ($step) {
            case 1:
                // Step 1: Event Basics
                $title    = !empty($_POST['event_title']) ? sanitize_text_field(wp_unslash($_POST['event_title'])) : get_the_title($event_id);
                $date     = !empty($_POST['event_date']) ? sanitize_text_field(wp_unslash($_POST['event_date'])) : '2027-04-10';
                $time     = !empty($_POST['event_time']) ? sanitize_text_field(wp_unslash($_POST['event_time'])) : '09:00';
                $course   = !empty($_POST['course_name']) ? sanitize_text_field(wp_unslash($_POST['course_name'])) : 'Fairway Greens Golf Course';
                $address  = !empty($_POST['course_address']) ? sanitize_text_field(wp_unslash($_POST['course_address'])) : '1234 Fairway Greens Rd, Anytown, US 12345';
                $cap      = !empty($_POST['player_cap']) ? absint(wp_unslash($_POST['player_cap'])) : 144;

                wp_update_post([
                    'ID'         => $event_id,
                    'post_title' => $title,
                ]);

                update_post_meta($event_id, '_golf_event_date', $date);
                update_post_meta($event_id, '_golf_event_time', $time);
                update_post_meta($event_id, '_golf_course_name', $course);
                update_post_meta($event_id, '_golf_course_address', $address);
                update_post_meta($event_id, '_golf_player_cap', $cap);
                update_post_meta($event_id, '_golf_event_status', 'upcoming');

                wp_safe_redirect(admin_url('admin.php?page=shotgun-golf-pro-wizard&step=2&event_id=' . $event_id));
                exit;

            case 2:
                // Step 2: Pricing Presets
                $preset = !empty($_POST['pricing_preset']) ? sanitize_text_field(wp_unslash($_POST['pricing_preset'])) : 'classic';
                self::apply_pricing_preset($event_id, $preset);

                wp_safe_redirect(admin_url('admin.php?page=shotgun-golf-pro-wizard&step=3&event_id=' . $event_id));
                exit;

            case 3:
                // Step 3: Payments & Gateways (Streamlined Primary Method)
                $settings['test_mode'] = !empty($_POST['test_mode']) ? 1 : 0;
                $settings['currency']  = !empty($_POST['currency']) ? sanitize_text_field(wp_unslash($_POST['currency'])) : 'USD';

                $primary_method = !empty($_POST['primary_payment_method']) ? sanitize_key(wp_unslash($_POST['primary_payment_method'])) : 'stripe';

                // Stripe Credentials & ACH
                if ($primary_method === 'stripe' || !empty($_POST['stripe_test_pk']) || !empty($_POST['stripe_live_pk'])) {
                    $settings['stripe_test_pk']    = !empty($_POST['stripe_test_pk']) ? sanitize_text_field(wp_unslash($_POST['stripe_test_pk'])) : ($settings['stripe_test_pk'] ?? '');
                    $settings['stripe_test_sk']    = !empty($_POST['stripe_test_sk']) ? sanitize_text_field(wp_unslash($_POST['stripe_test_sk'])) : ($settings['stripe_test_sk'] ?? '');
                    $settings['stripe_live_pk']    = !empty($_POST['stripe_live_pk']) ? sanitize_text_field(wp_unslash($_POST['stripe_live_pk'])) : ($settings['stripe_live_pk'] ?? '');
                    $settings['stripe_live_sk']    = !empty($_POST['stripe_live_sk']) ? sanitize_text_field(wp_unslash($_POST['stripe_live_sk'])) : ($settings['stripe_live_sk'] ?? '');
                    $settings['enable_stripe_ach'] = !empty($_POST['enable_stripe_ach']) ? 1 : 1;
                }

                // PayPal Credentials
                if ($primary_method === 'paypal' || !empty($_POST['enable_paypal'])) {
                    $settings['enable_paypal']            = ($primary_method === 'paypal' || !empty($_POST['enable_paypal'])) ? 1 : 0;
                    $settings['paypal_sandbox_client_id'] = !empty($_POST['paypal_sandbox_client_id']) ? sanitize_text_field(wp_unslash($_POST['paypal_sandbox_client_id'])) : ($settings['paypal_sandbox_client_id'] ?? '');
                    $settings['paypal_sandbox_secret']    = !empty($_POST['paypal_sandbox_secret']) ? sanitize_text_field(wp_unslash($_POST['paypal_sandbox_secret'])) : ($settings['paypal_sandbox_secret'] ?? '');
                    $settings['paypal_live_client_id']    = !empty($_POST['paypal_live_client_id']) ? sanitize_text_field(wp_unslash($_POST['paypal_live_client_id'])) : ($settings['paypal_live_client_id'] ?? '');
                    $settings['paypal_live_secret']       = !empty($_POST['paypal_live_secret']) ? sanitize_text_field(wp_unslash($_POST['paypal_live_secret'])) : ($settings['paypal_live_secret'] ?? '');
                }

                // Pay by Check / Offline Settings
                if ($primary_method === 'check' || !empty($_POST['enable_check_payments'])) {
                    $settings['enable_check_payments'] = 1;
                    if (isset($_POST['check_payable_to'])) {
                        $settings['check_payable_to'] = sanitize_text_field(wp_unslash($_POST['check_payable_to']));
                    }
                    if (isset($_POST['check_mailing_address'])) {
                        $settings['check_mailing_address'] = sanitize_textarea_field(wp_unslash($_POST['check_mailing_address']));
                    }
                }

                // Donor Covers Processing Fee (Offset)
                $settings['enable_fee_offset']  = !empty($_POST['enable_fee_offset']) ? 1 : 0;
                $settings['fee_offset_percent'] = max(0.1, min(15.0, floatval($_POST['fee_offset_percent'] ?? 3.0)));

                $settings['givelify_url']   = !empty($_POST['givelify_url']) ? esc_url_raw(wp_unslash($_POST['givelify_url'])) : '';

                update_option('shotgun_pro_golf_settings', $settings);

                wp_safe_redirect(admin_url('admin.php?page=shotgun-golf-pro-wizard&step=4&event_id=' . $event_id));
                exit;

            case 4:
                // Step 4: Operations & Tablet Security
                $submitted_pin = sanitize_text_field(wp_unslash($_POST['staff_pin'] ?? ''));
                // Enforce custom PIN (must be 4-8 digits, not default 1234 or trivial 0000/1111)
                if (empty($submitted_pin) || in_array($submitted_pin, ['1234', '0000', '1111', '12345678'], true) || strlen($submitted_pin) < 4 || !ctype_digit($submitted_pin)) {
                    wp_safe_redirect(admin_url('admin.php?page=shotgun-golf-pro-wizard&step=4&event_id=' . $event_id . '&error=invalid_pin'));
                    exit;
                }

                $settings['staff_pin']          = $submitted_pin;
                $settings['kiosk_display_mode'] = !empty($_POST['kiosk_display_mode']) ? sanitize_text_field(wp_unslash($_POST['kiosk_display_mode'])) : 'standard';

                update_option('shotgun_pro_golf_settings', $settings);

                wp_safe_redirect(admin_url('admin.php?page=shotgun-golf-pro-wizard&step=5&event_id=' . $event_id));
                exit;

            case 5:
                // Step 5: Final Launch & Demo Seeding
                $should_seed = !empty($_POST['seed_demo_data']);
                if ($should_seed) {
                    WP_Charity_Golf_Seeder::seed_event($event_id);
                }

                // Ensure frontend pages exist
                WP_Charity_Golf_CPT::get_public_page_id();
                WP_Charity_Golf_CPT::get_kiosk_page_id();

                update_option('shotgun_pro_wizard_completed', 1);

                wp_safe_redirect(admin_url('admin.php?page=shotgun-golf-pro-wizard&step=complete&event_id=' . $event_id));
                exit;
        }
    }

    /**
     * Apply curated pricing preset packages to tournament
     */
    public static function apply_pricing_preset(int $event_id, string $preset): void {
        switch ($preset) {
            case 'high_end':
                $packages = [
                    'presenting' => [
                        'id' => 'presenting', 'name' => 'Presenting Sponsor', 'price' => 10000.00,
                        'foursomes' => 4, 'players' => 16, 'mulligans' => 32, 'raffle_tickets' => 32,
                        'badge' => 'Premier', 'description' => '4 Foursomes, Prominent Title Logo on Banners, VIP Cart Staging, and Opening Address.',
                        'features' => ['4 Foursomes Included (16 Players)', 'Premier Banner & Website Placement', '32 Mulligans Included', '32 Raffle Tickets', 'VIP Clubhouse Cart Staging'],
                        'is_sponsor' => true,
                    ],
                    'eagle' => [
                        'id' => 'eagle', 'name' => 'Eagle Sponsor', 'price' => 5000.00,
                        'foursomes' => 2, 'players' => 8, 'mulligans' => 16, 'raffle_tickets' => 16,
                        'badge' => 'Executive', 'description' => '2 Foursomes, Clubhouse Banner Logo, and Hole Sponsor Tee Sign.',
                        'features' => ['2 Foursomes Included (8 Players)', 'Clubhouse Banner & Website Logo', '16 Mulligans Included', 'Hole Sponsor Tee Sign'],
                        'is_sponsor' => true,
                    ],
                    'birdie' => [
                        'id' => 'birdie', 'name' => 'Birdie Sponsor', 'price' => 2500.00,
                        'foursomes' => 1, 'players' => 4, 'mulligans' => 8, 'raffle_tickets' => 8,
                        'badge' => 'Featured', 'description' => '1 Foursome, Tee Signage, and Website Directory Listing.',
                        'features' => ['1 Foursome Included (4 Players)', 'Tee Box Signage', 'Website Sponsor Recognition', '8 Mulligans Included'],
                        'is_sponsor' => true,
                    ],
                    'foursome' => [
                        'id' => 'foursome', 'name' => 'Team Foursome', 'price' => 1200.00,
                        'foursomes' => 1, 'players' => 4, 'mulligans' => 4, 'raffle_tickets' => 4,
                        'badge' => 'Team', 'description' => 'Complete 4-player team with cart, breakfast, and post-round banquet.',
                        'features' => ['4 Player Green Fees & Carts', 'Range Balls & Gift Bags', 'Luncheon & Awards Ceremony Included'],
                        'is_sponsor' => false,
                    ],
                    'individual' => [
                        'id' => 'individual', 'name' => 'Individual Golfer', 'price' => 300.00,
                        'foursomes' => 0, 'players' => 1, 'mulligans' => 1, 'raffle_tickets' => 1,
                        'badge' => 'Single', 'description' => 'Single player entry paired with a foursome on tournament morning.',
                        'features' => ['1 Player Entry & Shared Cart', 'Gift Bag & Practice Range', 'Luncheon & Awards Included'],
                        'is_sponsor' => false,
                    ],
                ];
                break;

            case 'booster':
                $packages = [
                    'corporate' => [
                        'id' => 'corporate', 'name' => 'Corporate Partner', 'price' => 1500.00,
                        'foursomes' => 2, 'players' => 8, 'mulligans' => 16, 'raffle_tickets' => 8,
                        'badge' => 'Partner', 'description' => '2 Foursomes, Tee Signage, and Website Sponsor Banner.',
                        'features' => ['2 Foursomes Included (8 Players)', 'Tee Box Sign & Logo on Banner', '16 Mulligans Included', 'Website Sponsor Recognition'],
                        'is_sponsor' => true,
                    ],
                    'hole_sponsor' => [
                        'id' => 'hole_sponsor', 'name' => 'Hole Sponsor + Team', 'price' => 600.00,
                        'foursomes' => 1, 'players' => 4, 'mulligans' => 8, 'raffle_tickets' => 4,
                        'badge' => 'Popular', 'description' => '1 Foursome plus Dedicated 18x24 Tee Box Sign.',
                        'features' => ['1 Foursome Included (4 Players)', '1 Dedicated Hole Sponsor Tee Sign', '8 Mulligans Included'],
                        'is_sponsor' => true,
                    ],
                    'foursome' => [
                        'id' => 'foursome', 'name' => 'Team Foursome', 'price' => 400.00,
                        'foursomes' => 1, 'players' => 4, 'mulligans' => 0, 'raffle_tickets' => 0,
                        'badge' => 'Team', 'description' => '4-player team entry with carts and luncheon.',
                        'features' => ['4 Player Entries & Carts', 'Putting Green & Range Balls', 'Awards Lunch Included'],
                        'is_sponsor' => false,
                    ],
                    'individual' => [
                        'id' => 'individual', 'name' => 'Individual Golfer', 'price' => 100.00,
                        'foursomes' => 0, 'players' => 1, 'mulligans' => 0, 'raffle_tickets' => 0,
                        'badge' => 'Single', 'description' => 'Single player ticket paired with a friendly team.',
                        'features' => ['1 Player Entry & Cart', 'Range Balls & Lunch Included'],
                        'is_sponsor' => false,
                    ],
                ];
                break;

            case 'classic':
            default:
                $packages = WP_Charity_Golf_CPT::get_default_packages();
                break;
        }

        update_post_meta($event_id, '_golf_custom_packages', $packages);
    }

    /**
     * Render the Quick-Start Onboarding Wizard view
     */
    public static function render_wizard_page(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only wizard navigation parameter.
        $step     = isset($_GET['step']) ? sanitize_text_field(wp_unslash($_GET['step'])) : '1';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only wizard navigation parameter.
        $event_id = !empty($_GET['event_id']) ? absint(wp_unslash($_GET['event_id'])) : WP_Charity_Golf_CPT::get_active_event_id();
        $settings = get_option('shotgun_pro_golf_settings', []);

        $title    = $event_id ? get_the_title($event_id) : 'Annual Charity Golf Tournament';
        $date     = $event_id ? get_post_meta($event_id, '_golf_event_date', true) : '2027-04-10';
        $time     = $event_id ? (get_post_meta($event_id, '_golf_event_time', true) ?: '09:00') : '09:00';
        
        $course_meta  = $event_id ? get_post_meta($event_id, '_golf_course_name', true) : '';
        $address_meta = $event_id ? get_post_meta($event_id, '_golf_course_address', true) : '';
        $course   = (!empty($course_meta) && $course_meta !== 'Bowden Golf Course') ? $course_meta : 'Fairway Greens Golf Course';
        $address  = (!empty($address_meta) && strpos($address_meta, 'Millerfield') === false) ? $address_meta : '1234 Fairway Greens Rd, Anytown, US 12345';
        $cap      = $event_id ? (get_post_meta($event_id, '_golf_player_cap', true) ?: 144) : 144;

        $is_complete = ($step === 'complete');
        $step_num    = is_numeric($step) ? (int) $step : ($is_complete ? 6 : 1);
        $public_url  = WP_Charity_Golf_CPT::get_public_tournament_url($event_id);
        $kiosk_url   = WP_Charity_Golf_CPT::get_frontend_dashboard_url(true);
        $admin_url   = admin_url('admin.php?page=shotgun-golf-pro');
        $pin         = WP_Charity_Golf_Admin::get_staff_pin();
        wp_enqueue_style('shotgun-golf-pro-wizard', SHOTGUN_PRO_GOLF_URL . 'assets/css/wizard.css', ['shotgun-pro-admin'], SHOTGUN_PRO_GOLF_VERSION);
        ?>
        <div class="shotgun-wizard-wrap">
            <header class="shotgun-wizard-header">
                <div style="width:48px; height:48px; background:#123e25; color:#c99738; border-radius:50%; display:flex; align-items:center; justify-content:center; margin:0 auto 12px; box-shadow:0 4px 12px rgba(18,62,37,0.2);">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M14.4 6L14 4H5v17h2v-7h5.6l.4 2h7V6z"/></svg>
                </div>
                <h1><?php esc_html_e('Tournament Setup Wizard', 'shotgun-golf-pro'); ?></h1>
                <p><?php esc_html_e('Configure your charity golf tournament in 3 minutes.', 'shotgun-golf-pro'); ?></p>
            </header>

            <nav class="shotgun-stepper">
                <a href="<?php echo esc_url(admin_url('admin.php?page=shotgun-golf-pro-wizard&step=1' . ($event_id ? '&event_id=' . $event_id : ''))); ?>" class="shotgun-step-tab <?php echo ($step === '1') ? 'active' : ($step_num > 1 ? 'completed' : ''); ?>"><?php esc_html_e('1. Basics', 'shotgun-golf-pro'); ?></a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=shotgun-golf-pro-wizard&step=2' . ($event_id ? '&event_id=' . $event_id : ''))); ?>" class="shotgun-step-tab <?php echo ($step === '2') ? 'active' : ($step_num > 2 ? 'completed' : ''); ?>"><?php esc_html_e('2. Pricing', 'shotgun-golf-pro'); ?></a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=shotgun-golf-pro-wizard&step=3' . ($event_id ? '&event_id=' . $event_id : ''))); ?>" class="shotgun-step-tab <?php echo ($step === '3') ? 'active' : ($step_num > 3 ? 'completed' : ''); ?>"><?php esc_html_e('3. Payments', 'shotgun-golf-pro'); ?></a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=shotgun-golf-pro-wizard&step=4' . ($event_id ? '&event_id=' . $event_id : ''))); ?>" class="shotgun-step-tab <?php echo ($step === '4') ? 'active' : ($step_num > 4 ? 'completed' : ''); ?>"><?php esc_html_e('4. Tablet Kiosk', 'shotgun-golf-pro'); ?></a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=shotgun-golf-pro-wizard&step=5' . ($event_id ? '&event_id=' . $event_id : ''))); ?>" class="shotgun-step-tab <?php echo ($step === '5') ? 'active' : ($is_complete ? 'completed active' : ''); ?>"><?php esc_html_e('5. Launch', 'shotgun-golf-pro'); ?></a>
            </nav>

            <div class="shotgun-wizard-body">
                <?php if ($step === '1'): ?>
                    <!-- STEP 1: EVENT BASICS -->
                    <form method="post" action="<?php echo esc_url(admin_url('admin.php?page=shotgun-golf-pro-wizard')); ?>">
                        <?php wp_nonce_field('shotgun_pro_wizard_nonce'); ?>
                        <input type="hidden" name="shotgun_wizard_step" value="1">
                        <input type="hidden" name="event_id" value="<?php echo esc_attr($event_id); ?>">

                        <div class="shotgun-wizard-field">
                            <label><?php esc_html_e('Tournament Event Name', 'shotgun-golf-pro'); ?></label>
                            <input type="text" name="event_title" value="<?php echo esc_attr($title); ?>" required placeholder="e.g. 5th Annual Diamonds On Our Minds Charity Golf Tournament">
                        </div>

                        <div style="display:flex; gap:16px;">
                            <div class="shotgun-wizard-field" style="flex:1;">
                                <label><?php esc_html_e('Tournament Date', 'shotgun-golf-pro'); ?></label>
                                <input type="date" name="event_date" value="<?php echo esc_attr($date); ?>" required>
                            </div>
                            <div class="shotgun-wizard-field" style="flex:1;">
                                <label><?php esc_html_e('Shotgun Start Time', 'shotgun-golf-pro'); ?></label>
                                <input type="time" name="event_time" value="<?php echo esc_attr($time); ?>" required>
                            </div>
                        </div>

                        <div class="shotgun-wizard-field">
                            <label><?php esc_html_e('Host Golf Course / Country Club', 'shotgun-golf-pro'); ?></label>
                            <input type="text" name="course_name" value="<?php echo esc_attr($course); ?>" required placeholder="e.g. Fairway Greens Golf Course">
                        </div>

                        <div class="shotgun-wizard-field">
                            <label><?php esc_html_e('Physical Course Address', 'shotgun-golf-pro'); ?></label>
                            <input type="text" name="course_address" value="<?php echo esc_attr($address); ?>" required placeholder="e.g. 1234 Fairway Greens Rd, Anytown, US 12345">
                        </div>

                        <div class="shotgun-wizard-field">
                            <label><?php esc_html_e('Maximum Player Capacity (Field Cap)', 'shotgun-golf-pro'); ?></label>
                            <input type="number" name="player_cap" value="<?php echo esc_attr($cap); ?>" min="36" max="288" step="4">
                            <p class="description" style="margin-top:4px; font-size:12px; color:#64748b;"><?php esc_html_e('144 golfers equals a full 18-hole shotgun field (36 foursomes, 2 teams per hole).', 'shotgun-golf-pro'); ?></p>
                        </div>

                        <div class="shotgun-wizard-footer">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=shotgun-golf-pro')); ?>" class="shotgun-btn shotgun-btn-secondary"><?php esc_html_e('Skip Wizard', 'shotgun-golf-pro'); ?></a>
                            <button type="submit" class="shotgun-btn shotgun-btn-primary"><?php esc_html_e('Continue to Pricing Presets →', 'shotgun-golf-pro'); ?></button>
                        </div>
                    </form>

                <?php elseif ($step === '2'): ?>
                    <!-- STEP 2: PRICING PRESETS -->
                    <form method="post" action="<?php echo esc_url(admin_url('admin.php?page=shotgun-golf-pro-wizard')); ?>">
                        <?php wp_nonce_field('shotgun_pro_wizard_nonce'); ?>
                        <input type="hidden" name="shotgun_wizard_step" value="2">
                        <input type="hidden" name="event_id" value="<?php echo esc_attr($event_id); ?>">

                        <h3 style="margin-top:0; color:#0f172a;"><?php esc_html_e('Choose Your Sponsorship & Pricing Template', 'shotgun-golf-pro'); ?></h3>
                        <p style="color:#64748b; font-size:13px; margin-bottom:20px;"><?php esc_html_e('Select a proven fundraising tier structure. You can customize individual prices, benefits, and mulligan perks anytime.', 'shotgun-golf-pro'); ?></p>

                        <label class="shotgun-preset-card">
                            <input type="radio" name="pricing_preset" value="classic" checked>
                            <div>
                                <div class="shotgun-preset-title"><?php esc_html_e('Standard Charity Scramble (Recommended)', 'shotgun-golf-pro'); ?></div>
                                <div class="shotgun-preset-desc"><?php esc_html_e('Title ($3,000 / 4 Foursomes), Gold ($750 / 1 Foursome), Silver ($600 / 1 Foursome), Bronze ($500 / 1 Foursome), Team Foursome ($400), Single Golfer ($100). Includes mulligans & raffle perks.', 'shotgun-golf-pro'); ?></div>
                            </div>
                        </label>

                        <label class="shotgun-preset-card">
                            <input type="radio" name="pricing_preset" value="high_end">
                            <div>
                                <div class="shotgun-preset-title"><?php esc_html_e('High-End Corporate Invitational', 'shotgun-golf-pro'); ?></div>
                                <div class="shotgun-preset-desc"><?php esc_html_e('Presenting ($10,000 / 4 Foursomes), Eagle ($5,000 / 2 Foursomes), Birdie ($2,500 / 1 Foursome), Foursome ($1,200), Individual ($300). Geared toward hospital foundations and corporate donor clubs.', 'shotgun-golf-pro'); ?></div>
                            </div>
                        </label>

                        <label class="shotgun-preset-card">
                            <input type="radio" name="pricing_preset" value="booster">
                            <div>
                                <div class="shotgun-preset-title"><?php esc_html_e('Booster Club & Alumni Chapter Outing', 'shotgun-golf-pro'); ?></div>
                                <div class="shotgun-preset-desc"><?php esc_html_e('Corporate Partner ($1,500 / 2 Foursomes), Hole Sponsor ($600 / 1 Foursome), Team Foursome ($400), Individual ($100). Ideal for high schools, athletic boosters, and civic clubs.', 'shotgun-golf-pro'); ?></div>
                            </div>
                        </label>

                        <div class="shotgun-wizard-footer">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=shotgun-golf-pro-wizard&step=1&event_id=' . $event_id)); ?>" class="shotgun-btn shotgun-btn-secondary">← Back</a>
                            <button type="submit" class="shotgun-btn shotgun-btn-primary"><?php esc_html_e('Continue to Payments →', 'shotgun-golf-pro'); ?></button>
                        </div>
                    </form>

                <?php elseif ($step === '3'): ?>
                    <!-- STEP 3: PAYMENT GATEWAYS (STREAMLINED PRIMARY METHOD) -->
                    <form method="post" action="<?php echo esc_url(admin_url('admin.php?page=shotgun-golf-pro-wizard')); ?>">
                        <?php wp_nonce_field('shotgun_pro_wizard_nonce'); ?>
                        <input type="hidden" name="shotgun_wizard_step" value="3">
                        <input type="hidden" name="event_id" value="<?php echo esc_attr($event_id); ?>">

                        <?php 
                        $can_online = class_exists('Shotgun_Pro_Gate') ? Shotgun_Pro_Gate::can_accept_online_payments() : true; 
                        $current_primary = 'stripe';
                        if (!empty($settings['enable_paypal']) && empty($settings['stripe_test_pk']) && empty($settings['stripe_live_pk'])) {
                            $current_primary = 'paypal';
                        } elseif (!empty($settings['enable_check_payments']) && empty($settings['stripe_test_pk']) && empty($settings['paypal_sandbox_client_id'])) {
                            $current_primary = 'check';
                        }
                        ?>

                        <h3 style="margin-top:0; color:#0f172a;"><?php esc_html_e('Payment Gateways & Participant Checkout', 'shotgun-golf-pro'); ?></h3>
                        <p style="color:#64748b; font-size:13px; margin-bottom:16px;"><?php esc_html_e('Choose how golfers and corporate sponsors will pay for tournament packages, mulligans, and raffle tickets.', 'shotgun-golf-pro'); ?></p>

                        <!-- Pro Tip Callout -->
                        <div style="background:#f0fdf4; border:1px solid #bbf7d0; border-left:4px solid #166534; border-radius:8px; padding:12px 16px; margin-bottom:20px; display:flex; align-items:flex-start; gap:10px;">
                            <span class="dashicons dashicons-info" style="color:#166534; font-size:20px; line-height:1.2; margin-top:2px;"></span>
                            <div style="font-size:13px; color:#166534; line-height:1.45;">
                                <strong><?php esc_html_e('Pro Tip: Pick one primary payment method to get started quickly.', 'shotgun-golf-pro'); ?></strong><br>
                                <?php esc_html_e('You can easily enable multiple gateways simultaneously (e.g. Credit Card, PayPal, and Pay by Check all together), configure Stripe ACH bank transfers, and connect webhooks at any time in <strong>Shotgun Golf Pro &gt; Settings</strong>.', 'shotgun-golf-pro'); ?>
                            </div>
                        </div>

                        <!-- Global Currency & Sandbox -->
                        <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:16px 20px; margin-bottom:20px;">
                            <div style="display:flex; gap:20px; flex-wrap:wrap; align-items:center;">
                                <div style="flex:1; min-width:220px;">
                                    <label style="font-weight:700; font-size:13px; color:#1e293b; display:block; margin-bottom:4px;"><?php esc_html_e('Tournament Currency', 'shotgun-golf-pro'); ?></label>
                                    <select name="currency" style="width:100%; padding:8px 12px; border:1px solid #cbd5e1; border-radius:6px; background:#fff;">
                                        <option value="USD" <?php selected(($settings['currency'] ?? 'USD'), 'USD'); ?>>USD - US Dollar ($)</option>
                                        <option value="CAD" <?php selected(($settings['currency'] ?? 'USD'), 'CAD'); ?>>CAD - Canadian Dollar ($)</option>
                                        <option value="GBP" <?php selected(($settings['currency'] ?? 'USD'), 'GBP'); ?>>GBP - British Pound (£)</option>
                                        <option value="EUR" <?php selected(($settings['currency'] ?? 'USD'), 'EUR'); ?>>EUR - Euro (€)</option>
                                        <option value="AUD" <?php selected(($settings['currency'] ?? 'USD'), 'AUD'); ?>>AUD - Australian Dollar ($)</option>
                                    </select>
                                </div>
                                <div style="flex:1; min-width:240px; padding-top:14px;">
                                    <label style="display:flex; align-items:center; gap:8px; cursor:pointer;">
                                        <input type="checkbox" name="test_mode" value="1" <?php checked(!empty($settings['test_mode'])); ?>>
                                        <span style="font-weight:700; font-size:13px; color:#1e293b;"><?php esc_html_e('Enable Test / Sandbox Mode', 'shotgun-golf-pro'); ?></span>
                                    </label>
                                    <p style="margin:4px 0 0 24px; font-size:11px; color:#64748b;"><?php esc_html_e('Simulates transactions without charging real bank accounts.', 'shotgun-golf-pro'); ?></p>
                                </div>
                            </div>
                        </div>

                        <!-- Primary Payment Gateway Selector Cards -->
                        <label style="font-weight:700; font-size:14px; color:#0f172a; display:block; margin-bottom:10px;"><?php esc_html_e('Select Primary Payment Method:', 'shotgun-golf-pro'); ?></label>
                        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:12px; margin-bottom:20px;">
                            <!-- Stripe Card -->
                            <label class="sg-gateway-choice" style="border:2px solid #123e25; background:#f8fafc; border-radius:10px; padding:14px 16px; cursor:pointer; display:flex; flex-direction:column; gap:6px; transition:all 0.2s ease;">
                                <div style="display:flex; align-items:center; justify-content:space-between;">
                                    <div style="display:flex; align-items:center; gap:8px;">
                                        <input type="radio" name="primary_payment_method" value="stripe" <?php checked($current_primary, 'stripe'); ?> onchange="sgSwitchWizardGateway('stripe')">
                                        <strong style="color:#0f172a; font-size:14px;"><?php esc_html_e('Credit Card (Stripe)', 'shotgun-golf-pro'); ?></strong>
                                    </div>
                                    <span style="background:#e0e7ff; color:#4338ca; font-size:10px; font-weight:800; padding:2px 6px; border-radius:4px;"><?php esc_html_e('RECOMMENDED', 'shotgun-golf-pro'); ?></span>
                                </div>
                                <span style="font-size:12px; color:#64748b; margin-left:24px; line-height:1.4;">
                                    <?php esc_html_e('Visa, Mastercard, AMEX, Discover, Apple Pay, and Google Pay.', 'shotgun-golf-pro'); ?>
                                </span>
                            </label>

                            <!-- PayPal Card -->
                            <label class="sg-gateway-choice" style="border:1px solid #cbd5e1; background:#ffffff; border-radius:10px; padding:14px 16px; cursor:pointer; display:flex; flex-direction:column; gap:6px; transition:all 0.2s ease;">
                                <div style="display:flex; align-items:center; justify-content:space-between;">
                                    <div style="display:flex; align-items:center; gap:8px;">
                                        <input type="radio" name="primary_payment_method" value="paypal" <?php checked($current_primary, 'paypal'); ?> onchange="sgSwitchWizardGateway('paypal')">
                                        <strong style="color:#0f172a; font-size:14px;"><?php esc_html_e('PayPal', 'shotgun-golf-pro'); ?></strong>
                                    </div>
                                    <span style="background:#e0f2fe; color:#0369a1; font-size:10px; font-weight:800; padding:2px 6px; border-radius:4px;">SMART BUTTONS</span>
                                </div>
                                <span style="font-size:12px; color:#64748b; margin-left:24px; line-height:1.4;">
                                    <?php esc_html_e('PayPal digital wallet, Pay Later financing, and fast checkout.', 'shotgun-golf-pro'); ?>
                                </span>
                            </label>

                            <!-- Check / Offline Card -->
                            <label class="sg-gateway-choice" style="border:1px solid #cbd5e1; background:#ffffff; border-radius:10px; padding:14px 16px; cursor:pointer; display:flex; flex-direction:column; gap:6px; transition:all 0.2s ease;">
                                <div style="display:flex; align-items:center; justify-content:space-between;">
                                    <div style="display:flex; align-items:center; gap:8px;">
                                        <input type="radio" name="primary_payment_method" value="check" <?php checked($current_primary, 'check'); ?> onchange="sgSwitchWizardGateway('check')">
                                        <strong style="color:#0f172a; font-size:14px;"><?php esc_html_e('Pay by Check / Offline', 'shotgun-golf-pro'); ?></strong>
                                    </div>
                                    <span style="background:#dcfce7; color:#166534; font-size:10px; font-weight:800; padding:2px 6px; border-radius:4px;">INCLUDED</span>
                                </div>
                                <span style="font-size:12px; color:#64748b; margin-left:24px; line-height:1.4;">
                                    <?php esc_html_e('Reserve player spots online and remit physical check or cash on tournament day.', 'shotgun-golf-pro'); ?>
                                </span>
                            </label>

                            <!-- Skip Card -->
                            <label class="sg-gateway-choice" style="border:1px solid #cbd5e1; background:#ffffff; border-radius:10px; padding:14px 16px; cursor:pointer; display:flex; flex-direction:column; gap:6px; transition:all 0.2s ease;">
                                <div style="display:flex; align-items:center; justify-content:space-between;">
                                    <div style="display:flex; align-items:center; gap:8px;">
                                        <input type="radio" name="primary_payment_method" value="skip" <?php checked($current_primary, 'skip'); ?> onchange="sgSwitchWizardGateway('skip')">
                                        <strong style="color:#0f172a; font-size:14px;"><?php esc_html_e('Skip for Now', 'shotgun-golf-pro'); ?></strong>
                                    </div>
                                    <span style="background:#f1f5f9; color:#475569; font-size:10px; font-weight:800; padding:2px 6px; border-radius:4px;">LATER</span>
                                </div>
                                <span style="font-size:12px; color:#64748b; margin-left:24px; line-height:1.4;">
                                    <?php esc_html_e('Complete tournament setup first; enter gateway API keys later under Settings.', 'shotgun-golf-pro'); ?>
                                </span>
                            </label>
                        </div>

                        <!-- 1. Stripe Credentials Panel -->
                        <div id="sgWizardPanel-stripe" class="sg-method-panel" style="background:#ffffff; border:1px solid #e2e8f0; border-radius:10px; padding:18px 20px; margin-bottom:20px; <?php echo ($current_primary !== 'stripe') ? 'display:none;' : ''; ?>">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                                <h4 style="margin:0; font-size:15px; color:#0f172a; display:flex; align-items:center; gap:8px;">
                                    <span class="dashicons dashicons-credit-card" style="color:#6366f1;"></span>
                                    <?php esc_html_e('Stripe API Credentials', 'shotgun-golf-pro'); ?>
                                </h4>
                                <span style="background:#e0e7ff; color:#4338ca; font-size:10px; font-weight:700; padding:2px 8px; border-radius:4px;">DIRECT DEPOSITS</span>
                            </div>
                            <p style="font-size:12px; color:#64748b; margin-top:0; margin-bottom:14px;">
                                <?php esc_html_e('Enter your Stripe API keys from your Stripe Dashboard (Developers &gt; API Keys). You can leave Live keys blank during sandbox testing.', 'shotgun-golf-pro'); ?>
                            </p>

                            <div style="display:flex; gap:16px;">
                                <div class="shotgun-wizard-field" style="flex:1; margin-bottom:12px;">
                                    <label><?php esc_html_e('Stripe Test Publishable Key', 'shotgun-golf-pro'); ?></label>
                                    <input type="text" name="stripe_test_pk" value="<?php echo esc_attr($settings['stripe_test_pk'] ?? ''); ?>" placeholder="pk_test_...">
                                </div>
                                <div class="shotgun-wizard-field" style="flex:1; margin-bottom:12px;">
                                    <label><?php esc_html_e('Stripe Test Secret Key', 'shotgun-golf-pro'); ?></label>
                                    <input type="password" name="stripe_test_sk" value="<?php echo esc_attr($settings['stripe_test_sk'] ?? ''); ?>" placeholder="sk_test_...">
                                </div>
                            </div>

                            <div style="display:flex; gap:16px; margin-bottom:12px;">
                                <div class="shotgun-wizard-field" style="flex:1; margin-bottom:0;">
                                    <label><?php esc_html_e('Stripe Live Publishable Key (Optional for now)', 'shotgun-golf-pro'); ?></label>
                                    <input type="text" name="stripe_live_pk" value="<?php echo esc_attr($settings['stripe_live_pk'] ?? ''); ?>" placeholder="pk_live_...">
                                </div>
                                <div class="shotgun-wizard-field" style="flex:1; margin-bottom:0;">
                                    <label><?php esc_html_e('Stripe Live Secret Key (Optional for now)', 'shotgun-golf-pro'); ?></label>
                                    <input type="password" name="stripe_live_sk" value="<?php echo esc_attr($settings['stripe_live_sk'] ?? ''); ?>" placeholder="sk_live_...">
                                </div>
                            </div>

                            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:10px 14px; margin-top:10px;">
                                <label style="display:flex; align-items:center; gap:8px; cursor:pointer;">
                                    <input type="checkbox" name="enable_stripe_ach" value="1" <?php checked(!isset($settings['enable_stripe_ach']) || !empty($settings['enable_stripe_ach'])); ?>>
                                    <span style="font-size:13px; font-weight:600; color:#1e293b;"><?php esc_html_e('Enable Stripe Direct Bank Transfer (ACH) with $5.00 capped fee for corporate sponsors', 'shotgun-golf-pro'); ?></span>
                                </label>
                            </div>
                        </div>

                        <!-- 2. PayPal Credentials Panel -->
                        <div id="sgWizardPanel-paypal" class="sg-method-panel" style="background:#ffffff; border:1px solid #e2e8f0; border-radius:10px; padding:18px 20px; margin-bottom:20px; <?php echo ($current_primary !== 'paypal') ? 'display:none;' : ''; ?>">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                                <h4 style="margin:0; font-size:15px; color:#0f172a; display:flex; align-items:center; gap:8px;">
                                    <span class="dashicons dashicons-money-alt" style="color:#0070ba;"></span>
                                    <?php esc_html_e('PayPal REST v2 Credentials', 'shotgun-golf-pro'); ?>
                                </h4>
                                <span style="background:#e0f2fe; color:#0369a1; font-size:10px; font-weight:700; padding:2px 8px; border-radius:4px;">PAYPAL REST API</span>
                            </div>
                            <p style="font-size:12px; color:#64748b; margin-top:0; margin-bottom:14px;">
                                <?php esc_html_e('Generate an App in your PayPal Developer Dashboard (Apps &amp; Credentials) to obtain your Client ID and Secret.', 'shotgun-golf-pro'); ?>
                            </p>

                            <input type="hidden" name="enable_paypal" value="1">

                            <div style="display:flex; gap:16px;">
                                <div class="shotgun-wizard-field" style="flex:1; margin-bottom:12px;">
                                    <label><?php esc_html_e('PayPal Sandbox Client ID', 'shotgun-golf-pro'); ?></label>
                                    <input type="text" name="paypal_sandbox_client_id" value="<?php echo esc_attr($settings['paypal_sandbox_client_id'] ?? ''); ?>" placeholder="Sandbox Client ID">
                                </div>
                                <div class="shotgun-wizard-field" style="flex:1; margin-bottom:12px;">
                                    <label><?php esc_html_e('PayPal Sandbox Secret', 'shotgun-golf-pro'); ?></label>
                                    <input type="password" name="paypal_sandbox_secret" value="<?php echo esc_attr($settings['paypal_sandbox_secret'] ?? ''); ?>" placeholder="Sandbox Secret">
                                </div>
                            </div>

                            <div style="display:flex; gap:16px;">
                                <div class="shotgun-wizard-field" style="flex:1; margin-bottom:0;">
                                    <label><?php esc_html_e('PayPal Live Client ID (Optional for now)', 'shotgun-golf-pro'); ?></label>
                                    <input type="text" name="paypal_live_client_id" value="<?php echo esc_attr($settings['paypal_live_client_id'] ?? ''); ?>" placeholder="Live Client ID">
                                </div>
                                <div class="shotgun-wizard-field" style="flex:1; margin-bottom:0;">
                                    <label><?php esc_html_e('PayPal Live Secret (Optional for now)', 'shotgun-golf-pro'); ?></label>
                                    <input type="password" name="paypal_live_secret" value="<?php echo esc_attr($settings['paypal_live_secret'] ?? ''); ?>" placeholder="Live Secret">
                                </div>
                            </div>
                        </div>

                        <!-- 3. Pay by Check Panel -->
                        <div id="sgWizardPanel-check" class="sg-method-panel" style="background:#ffffff; border:1px solid #e2e8f0; border-radius:10px; padding:18px 20px; margin-bottom:20px; <?php echo ($current_primary !== 'check') ? 'display:none;' : ''; ?>">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                                <h4 style="margin:0; font-size:15px; color:#0f172a; display:flex; align-items:center; gap:8px;">
                                    <span class="dashicons dashicons-email-alt" style="color:#166534;"></span>
                                    <?php esc_html_e('Pay by Check & Remittance Instructions', 'shotgun-golf-pro'); ?>
                                </h4>
                                <span style="background:#dcfce7; color:#166534; font-size:10px; font-weight:700; padding:2px 8px; border-radius:4px;">OFFLINE RSVP</span>
                            </div>
                            <p style="font-size:12px; color:#64748b; margin-top:0; margin-bottom:14px;">
                                <?php esc_html_e('Participants will reserve their foursome slots online and receive check remittance instructions on their confirmation receipt.', 'shotgun-golf-pro'); ?>
                            </p>

                            <input type="hidden" name="enable_check_payments" value="1">

                            <div style="display:flex; gap:16px;">
                                <div class="shotgun-wizard-field" style="flex:1; margin-bottom:0;">
                                    <label><?php esc_html_e('Make Check Payable To', 'shotgun-golf-pro'); ?></label>
                                    <input type="text" name="check_payable_to" value="<?php echo esc_attr($settings['check_payable_to'] ?? get_bloginfo('name')); ?>" placeholder="e.g. Acme Charity Foundation">
                                </div>
                                <div class="shotgun-wizard-field" style="flex:1; margin-bottom:0;">
                                    <label><?php esc_html_e('Check Mailing Address', 'shotgun-golf-pro'); ?></label>
                                    <input type="text" name="check_mailing_address" value="<?php echo esc_attr($settings['check_mailing_address'] ?? ''); ?>" placeholder="e.g. 123 Charity Way, Suite 400, Atlanta, GA">
                                </div>
                            </div>
                        </div>

                        <!-- 4. Skip Panel -->
                        <div id="sgWizardPanel-skip" class="sg-method-panel" style="background:#f8fafc; border:1px dashed #cbd5e1; border-radius:10px; padding:18px 20px; margin-bottom:20px; <?php echo ($current_primary !== 'skip') ? 'display:none;' : ''; ?>">
                            <p style="margin:0; font-size:13px; color:#475569;">
                                <strong><?php esc_html_e('No payment gateway configured yet.', 'shotgun-golf-pro'); ?></strong> <?php esc_html_e('You will be able to test registrations in Sandbox Test Mode or connect your live Stripe / PayPal accounts later under <strong>Shotgun Golf Pro &gt; Settings</strong>.', 'shotgun-golf-pro'); ?>
                            </p>
                        </div>

                        <!-- Donor Covers Processing Fee (Offset) Card -->
                        <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:10px; padding:18px 20px; margin-bottom:20px; box-shadow:0 1px 3px rgba(0,0,0,0.02);">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                                <h4 style="margin:0; font-size:15px; color:#0f172a; display:flex; align-items:center; gap:8px;">
                                    <span class="dashicons dashicons-heart" style="color:#e11d48;"></span>
                                    <?php esc_html_e('Donor Covers Processing Fee (Offset)', 'shotgun-golf-pro'); ?>
                                </h4>
                                <span style="background:#ffe4e6; color:#9f1239; font-size:10px; font-weight:800; padding:2px 8px; border-radius:4px;"><?php esc_html_e('MAXIMIZE REVENUE', 'shotgun-golf-pro'); ?></span>
                            </div>
                            <p style="font-size:12px; color:#64748b; margin-top:0; margin-bottom:12px;">
                                <?php esc_html_e('Gives golfers and sponsors the option to voluntarily add a 3% fee offset at checkout so 100% of their package price goes to your cause. Over 80% of charity golf participants check this box.', 'shotgun-golf-pro'); ?>
                            </p>

                            <div style="display:flex; align-items:center; gap:16px; flex-wrap:wrap;">
                                <label style="display:flex; align-items:center; gap:8px; cursor:pointer;">
                                    <input type="checkbox" name="enable_fee_offset" value="1" <?php checked(!isset($settings['enable_fee_offset']) || !empty($settings['enable_fee_offset'])); ?>>
                                    <span style="font-weight:700; font-size:13px; color:#1e293b;"><?php esc_html_e('Enable "Donor Covers Processing Fee" (Recommended)', 'shotgun-golf-pro'); ?></span>
                                </label>
                                <div style="display:flex; align-items:center; gap:6px; font-size:13px; color:#475569;">
                                    <span>Offset Rate:</span>
                                    <input type="number" step="0.1" min="0.5" max="10.0" name="fee_offset_percent" value="<?php echo esc_attr($settings['fee_offset_percent'] ?? 3.0); ?>" style="width:70px; padding:4px 8px; border:1px solid #cbd5e1; border-radius:6px;"> %
                                </div>
                            </div>
                        </div>

                        <!-- Secondary Givelify URL (Optional) -->
                        <div class="shotgun-wizard-field" style="margin-bottom:20px;">
                            <label><?php esc_html_e('Secondary Givelify Donation Link (Optional)', 'shotgun-golf-pro'); ?></label>
                            <input type="url" name="givelify_url" value="<?php echo esc_attr($settings['givelify_url'] ?? ''); ?>" placeholder="https://www.givelify.com/...">
                        </div>

                        <div class="shotgun-wizard-footer">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=shotgun-golf-pro-wizard&step=2&event_id=' . $event_id)); ?>" class="shotgun-btn shotgun-btn-secondary">← Back</a>
                            <button type="submit" class="shotgun-btn shotgun-btn-primary"><?php esc_html_e('Continue to Tablet Kiosk →', 'shotgun-golf-pro'); ?></button>
                        </div>
                    </form>

                <?php elseif ($step === '4'): ?>
                    <!-- STEP 4: TABLET KIOSK & OPERATIONS -->
                    <form method="post" action="<?php echo esc_url(admin_url('admin.php?page=shotgun-golf-pro-wizard')); ?>">
                        <?php wp_nonce_field('shotgun_pro_wizard_nonce'); ?>
                        <input type="hidden" name="shotgun_wizard_step" value="4">
                        <input type="hidden" name="event_id" value="<?php echo esc_attr($event_id); ?>">

                        <h3 style="margin-top:0; color:#0f172a;"><?php esc_html_e('Volunteer Tablet Kiosk Security & Display', 'shotgun-golf-pro'); ?></h3>
                        <p style="color:#64748b; font-size:13px; margin-bottom:20px;"><?php esc_html_e('Configure the event-day terminal volunteers will use on iPads/tablets at the registration table.', 'shotgun-golf-pro'); ?></p>

                        <?php
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only error notice parameter.
                        if (isset($_GET['error']) && sanitize_key(wp_unslash($_GET['error'])) === 'invalid_pin'):
                        ?>
                            <div style="background:#fef2f2; border:1px solid #fecaca; color:#b91c1c; padding:12px 16px; border-radius:8px; margin-bottom:20px; font-size:13px; font-weight:600; display:flex; align-items:center; gap:8px;">
                                <span class="dashicons dashicons-warning" style="color:#b91c1c;"></span>
                                <span><?php esc_html_e('Please enter a custom, non-default PIN code (at least 4 digits, not 1234 or 0000) to protect your volunteer tablet.', 'shotgun-golf-pro'); ?></span>
                            </div>
                        <?php endif; ?>

                        <div class="shotgun-wizard-field">
                            <label><?php esc_html_e('Committee Volunteer Passcode (PIN Code) *', 'shotgun-golf-pro'); ?></label>
                            <?php 
                            $current_pin = (!empty($settings['staff_pin']) && !in_array($settings['staff_pin'], ['1234', '1911'], true)) ? $settings['staff_pin'] : '';
                            ?>
                            <input type="text" name="staff_pin" value="<?php echo esc_attr($current_pin); ?>" maxlength="8" required pattern="[0-9]{4,8}" inputmode="numeric" style="font-family:monospace; font-size:20px; letter-spacing:4px; width:160px;" placeholder="e.g. 7492">
                            <p class="description" style="margin-top:6px; font-size:12px; color:#64748b;"><?php esc_html_e('Required: Enter a 4-to-8 digit PIN code. Volunteers enter this on tablets to unlock golfer check-in. Trivial defaults like 1234 or 0000 are not permitted.', 'shotgun-golf-pro'); ?></p>
                        </div>

                        <div class="shotgun-wizard-field" style="margin-top:24px;">
                            <label><?php esc_html_e('Kiosk Display Mode for Tablets', 'shotgun-golf-pro'); ?></label>
                            <label class="shotgun-preset-card">
                                <input type="radio" name="kiosk_display_mode" value="standalone" <?php checked(($settings['kiosk_display_mode'] ?? 'standard'), 'standalone'); ?>>
                                <div>
                                    <div class="shotgun-preset-title"><?php esc_html_e('Dedicated Tablet Canvas (Recommended)', 'shotgun-golf-pro'); ?></div>
                                    <div class="shotgun-preset-desc"><?php esc_html_e('Edge-to-edge web app mode that strips theme menus, headers, and footers for a clean, distraction-free iPad check-in terminal.', 'shotgun-golf-pro'); ?></div>
                                </div>
                            </label>

                            <label class="shotgun-preset-card">
                                <input type="radio" name="kiosk_display_mode" value="standard" <?php checked(($settings['kiosk_display_mode'] ?? 'standard'), 'standard'); ?>>
                                <div>
                                    <div class="shotgun-preset-title"><?php esc_html_e('Standard Theme Mode', 'shotgun-golf-pro'); ?></div>
                                    <div class="shotgun-preset-desc"><?php esc_html_e('Renders embedded inside your standard WordPress theme header and footer.', 'shotgun-golf-pro'); ?></div>
                                </div>
                            </label>
                        </div>

                        <div class="shotgun-wizard-footer">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=shotgun-golf-pro-wizard&step=3&event_id=' . $event_id)); ?>" class="shotgun-btn shotgun-btn-secondary">← Back</a>
                            <button type="submit" class="shotgun-btn shotgun-btn-primary"><?php esc_html_e('Continue to Launch & Demo Data →', 'shotgun-golf-pro'); ?></button>
                        </div>
                    </form>

                <?php elseif ($step === '5'): ?>
                    <!-- STEP 5: FINAL LAUNCH & DEMO SEEDING -->
                    <form method="post" action="<?php echo esc_url(admin_url('admin.php?page=shotgun-golf-pro-wizard')); ?>">
                        <?php wp_nonce_field('shotgun_pro_wizard_nonce'); ?>
                        <input type="hidden" name="shotgun_wizard_step" value="5">
                        <input type="hidden" name="event_id" value="<?php echo esc_attr($event_id); ?>">

                        <h3 style="margin-top:0; color:#0f172a;"><?php esc_html_e('Review & Launch Tournament', 'shotgun-golf-pro'); ?></h3>
                        <p style="color:#64748b; font-size:13px; margin-bottom:20px;"><?php esc_html_e('Shotgun Golf Pro will now finalize your tournament pages and prepare your operations kiosk.', 'shotgun-golf-pro'); ?></p>

                        <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:18px 20px; margin-bottom:24px;">
                            <div style="font-size:14px; margin-bottom:10px; display:flex; align-items:center; gap:8px;">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" style="color:#123e25;"><path d="M14.4 6L14 4H5v17h2v-7h5.6l.4 2h7V6z"/></svg>
                                <span><strong><?php esc_html_e('Tournament:', 'shotgun-golf-pro'); ?></strong> <?php echo esc_html($title); ?></span>
                            </div>
                            <div style="font-size:14px; margin-bottom:10px; display:flex; align-items:center; gap:8px;">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color:#123e25;"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                <span><strong><?php esc_html_e('Date & Time:', 'shotgun-golf-pro'); ?></strong> <?php echo esc_html(gmdate('F j, Y', strtotime($date))); ?> at <?php echo esc_html($time); ?></span>
                            </div>
                            <div style="font-size:14px; margin-bottom:10px; display:flex; align-items:center; gap:8px;">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color:#123e25;"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                <span><strong><?php esc_html_e('Course:', 'shotgun-golf-pro'); ?></strong> <?php echo esc_html($course); ?> (Cap: <?php echo esc_html($cap); ?> golfers)</span>
                            </div>
                            <div style="font-size:14px; display:flex; align-items:center; gap:8px;">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color:#123e25;"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                <span><strong><?php esc_html_e('Volunteer PIN:', 'shotgun-golf-pro'); ?></strong> <code><?php echo esc_html(!empty($settings['staff_pin']) ? $settings['staff_pin'] : WP_Charity_Golf_Admin::get_staff_pin()); ?></code></span>
                            </div>
                        </div>

                        <div class="shotgun-wizard-field" style="background:#fffbeb; border:1px solid #fde68a; border-radius:10px; padding:16px 20px;">
                            <label style="cursor:pointer; display:flex; align-items:flex-start; gap:10px; color:#92400e;">
                                <input type="checkbox" name="seed_demo_data" value="1" checked style="margin-top:3px;">
                                <div>
                                    <strong style="font-size:14px;"><?php esc_html_e('Seed Demo Tournament Field (Recommended for Testing)', 'shotgun-golf-pro'); ?></strong>
                                    <div style="font-size:12px; color:#78350f; margin-top:2px; font-weight:normal;">
                                        <?php esc_html_e('Populates 36 realistic foursomes, 144 named golfers, sponsor logos, and holes 1A–18B so you can test live check-in and manifests immediately. (Can be cleared in 1 click).', 'shotgun-golf-pro'); ?>
                                    </div>
                                </div>
                            </label>
                        </div>

                        <div class="shotgun-wizard-footer">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=shotgun-golf-pro-wizard&step=4&event_id=' . $event_id)); ?>" class="shotgun-btn shotgun-btn-secondary">← Back</a>
                            <button type="submit" class="shotgun-btn shotgun-btn-primary" style="background:#166534; font-size:15px; padding:12px 28px;">
                                <?php esc_html_e('Complete Setup & Launch Tournament', 'shotgun-golf-pro'); ?>
                            </button>
                        </div>
                    </form>

                <?php elseif ($step === 'complete'): ?>
                    <!-- CELEBRATION / SUCCESS SCREEN -->
                    <div class="shotgun-complete-wrap">
                        <div class="shotgun-emblem-badge" style="width:56px; height:56px; background:#123e25; border-radius:50%; display:flex; align-items:center; justify-content:center; margin:0 auto 16px; box-shadow:0 6px 18px rgba(18,62,37,0.25);">
                            <svg width="32" height="32" viewBox="0 0 24 24" fill="currentColor" style="color:#c99738;"><path d="M19 5h-2V3H7v2H5c-1.1 0-2 .9-2 2v1c0 2.55 1.92 4.63 4.39 4.94A5.01 5.01 0 0 0 11 15.9V19H7v2h10v-2h-4v-3.1c1.91-.4 3.39-1.93 3.61-3.96C19.08 11.63 21 9.55 21 7V5c0-1.1-.9-2-2-2zM5 8V7h2v3.82C5.84 10.4 5 9.3 5 8zm14 0c0 1.3-.84 2.4-2 2.82V7h2v1z"/></svg>
                        </div>
                        
                        <div style="display:inline-flex; align-items:center; gap:6px; background:#dcfce7; color:#166534; font-size:12px; font-weight:700; padding:4px 14px; border-radius:999px; margin-bottom:12px; border:1px solid #bbf7d0;">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                            <span><?php esc_html_e('Setup Complete & Ready for Golfers', 'shotgun-golf-pro'); ?></span>
                        </div>

                        <h2 style="font-size:28px; font-weight:800; color:#0f172a; margin:0 0 8px; letter-spacing:-0.5px;">
                            <?php esc_html_e('You’re Ready to Tee Off!', 'shotgun-golf-pro'); ?>
                        </h2>
                        <p style="color:#64748b; font-size:15px; max-width:620px; margin:0 auto 24px; line-height:1.5;">
                            <?php esc_html_e('Shotgun Golf Pro has successfully provisioned your tournament public portal, configured your morning check-in tablet terminal, and armed your live operations engine.', 'shotgun-golf-pro'); ?>
                        </p>

                        <!-- TOURNAMENT SUMMARY CARD -->
                        <div class="shotgun-summary-grid">
                            <div>
                                <div style="font-size:11px; font-weight:700; text-transform:uppercase; color:#64748b; letter-spacing:0.5px;"><?php esc_html_e('Tournament', 'shotgun-golf-pro'); ?></div>
                                <div style="font-size:15px; font-weight:800; color:#0f172a; margin-top:4px;"><?php echo esc_html($title); ?></div>
                                <div style="font-size:12px; color:#166534; font-weight:600; margin-top:2px;"><?php echo esc_html($cap); ?> Golfer Field Cap</div>
                            </div>
                            <div>
                                <div style="font-size:11px; font-weight:700; text-transform:uppercase; color:#64748b; letter-spacing:0.5px;"><?php esc_html_e('Host Venue', 'shotgun-golf-pro'); ?></div>
                                <div style="font-size:15px; font-weight:800; color:#0f172a; margin-top:4px;"><?php echo esc_html($course); ?></div>
                                <div style="font-size:12px; color:#64748b; margin-top:2px;"><?php echo esc_html($address); ?></div>
                            </div>
                            <div>
                                <div style="font-size:11px; font-weight:700; text-transform:uppercase; color:#64748b; letter-spacing:0.5px;"><?php esc_html_e('Shotgun Tee-Off', 'shotgun-golf-pro'); ?></div>
                                <div style="font-size:15px; font-weight:800; color:#0f172a; margin-top:4px;"><?php echo esc_html(gmdate('F j, Y', strtotime($date))); ?></div>
                                <div style="font-size:12px; color:#64748b; margin-top:2px;"><?php echo esc_html($time); ?> Shotgun Start</div>
                            </div>
                            <div>
                                <div style="font-size:11px; font-weight:700; text-transform:uppercase; color:#64748b; letter-spacing:0.5px;"><?php esc_html_e('Volunteer PIN', 'shotgun-golf-pro'); ?></div>
                                <div style="display:flex; align-items:center; gap:8px; margin-top:4px;">
                                    <code style="background:#ffffff; border:1px solid #cbd5e1; padding:3px 10px; border-radius:6px; font-size:16px; font-weight:800; color:#123e25; letter-spacing:2px;"><?php echo esc_html($pin); ?></code>
                                    <button type="button" onclick="shotgunCopy('<?php echo esc_js($pin); ?>', this);" style="background:#e2e8f0; border:none; border-radius:6px; padding:4px 10px; font-size:11px; font-weight:700; cursor:pointer; color:#334155;"><?php esc_html_e('Copy', 'shotgun-golf-pro'); ?></button>
                                </div>
                                <div style="font-size:11px; color:#64748b; margin-top:2px;"><?php esc_html_e('Check-in tablet passcode', 'shotgun-golf-pro'); ?></div>
                            </div>
                        </div>

                        <!-- 3 ACTION DESTINATION CARDS -->
                        <div class="shotgun-dest-grid">
                            <!-- Card 1: Public Registration -->
                            <div class="shotgun-dest-card">
                                <div>
                                    <div class="shotgun-dest-icon" style="background:#f1f5f9; color:#0f172a;">
                                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                                    </div>
                                    <h4 style="margin:0 0 6px; font-size:16px; font-weight:800; color:#0f172a;"><?php esc_html_e('Public Tournament Page', 'shotgun-golf-pro'); ?></h4>
                                    <p style="margin:0 0 16px; font-size:12px; color:#64748b; line-height:1.5;">
                                        <?php esc_html_e('Direct golfers and corporate sponsors here to purchase tiered foursomes, single player slots, and sponsorships.', 'shotgun-golf-pro'); ?>
                                    </p>
                                </div>
                                <div>
                                    <a href="<?php echo esc_url($public_url); ?>" target="_blank" class="shotgun-btn shotgun-btn-primary" style="width:100%; justify-content:center; box-sizing:border-box; background:#0f172a; white-space:nowrap;">
                                        <span><?php esc_html_e('View Public Page', 'shotgun-golf-pro'); ?> &rarr;</span>
                                    </a>
                                    <button type="button" class="shotgun-copy-btn" onclick="shotgunCopy('<?php echo esc_js($public_url); ?>', this);">
                                        <?php esc_html_e('Copy Public URL', 'shotgun-golf-pro'); ?>
                                    </button>
                                </div>
                            </div>

                            <!-- Card 2: Volunteer Tablet Kiosk -->
                            <div class="shotgun-dest-card featured">
                                <div>
                                    <div class="shotgun-dest-icon" style="background:#fef3c7; color:#92400e;">
                                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="2" width="16" height="20" rx="2" ry="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
                                    </div>
                                    <h4 style="margin:0 0 6px; font-size:16px; font-weight:800; color:#0f172a;"><?php esc_html_e('Volunteer Tablet Kiosk', 'shotgun-golf-pro'); ?></h4>
                                    <p style="margin:0 0 16px; font-size:12px; color:#64748b; line-height:1.5;">
                                        <?php
                                        /* translators: %s: committee volunteer PIN code */
                                        printf(esc_html__('Edge-to-edge iPad terminal for registration desk volunteers. Features QR camera scanning, hole assignments, and PIN gate (<code>%s</code>).', 'shotgun-golf-pro'), esc_html($pin));
                                        ?>
                                    </p>
                                </div>
                                <div>
                                    <a href="<?php echo esc_url($kiosk_url); ?>" target="_blank" class="shotgun-btn" style="width:100%; justify-content:center; box-sizing:border-box; background:#c99738; color:#0f172a; font-weight:800; white-space:nowrap;">
                                        <span><?php esc_html_e('Open Tablet Kiosk', 'shotgun-golf-pro'); ?></span>
                                    </a>
                                    <button type="button" class="shotgun-copy-btn" style="background:#fefce8; border-color:#fef08a; color:#854d0e;" onclick="shotgunCopy('<?php echo esc_js($kiosk_url); ?>', this);">
                                        <?php esc_html_e('Copy Kiosk URL', 'shotgun-golf-pro'); ?>
                                    </button>
                                </div>
                            </div>

                            <!-- Card 3: Command Center -->
                            <div class="shotgun-dest-card">
                                <div>
                                    <div class="shotgun-dest-icon" style="background:#f0fdf4; color:#166534;">
                                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
                                    </div>
                                    <h4 style="margin:0 0 6px; font-size:16px; font-weight:800; color:#0f172a;"><?php esc_html_e('Operations Command Center', 'shotgun-golf-pro'); ?></h4>
                                    <p style="margin:0 0 16px; font-size:12px; color:#64748b; line-height:1.5;">
                                        <?php esc_html_e('Access clubhouse cart manifests, tee-signage printing rosters, IRS 501(c)(3) deduction reports, and live scoring podium.', 'shotgun-golf-pro'); ?>
                                    </p>
                                </div>
                                <div>
                                    <a href="<?php echo esc_url($admin_url); ?>" class="shotgun-btn shotgun-btn-primary" style="width:100%; justify-content:center; box-sizing:border-box; background:#123e25; white-space:nowrap;">
                                        <span><?php esc_html_e('Go to Command Center', 'shotgun-golf-pro'); ?> &rarr;</span>
                                    </a>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=golf-settings')); ?>" style="display:block; text-align:center; margin-top:8px; padding:8px; font-size:11px; font-weight:700; color:#64748b; text-decoration:none;">
                                        <?php esc_html_e('Configure Stripe & Gateways', 'shotgun-golf-pro'); ?>
                                    </a>
                                </div>
                            </div>
                        </div>

                        <!-- ORGANIZER QUICK TIPS BANNER -->
                        <div class="shotgun-tips-card">
                            <div style="font-size:13px; font-weight:800; color:#0f172a; margin-bottom:8px; display:flex; align-items:center; gap:8px;">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" style="color:#c99738;"><path d="M9 21c0 .55.45 1 1 1h4c.55 0 1-.45 1-1v-1H9v1zm3-19C8.14 2 5 5.14 5 9c0 2.38 1.19 4.47 3 5.74V17c0 .55.45 1 1 1h6c.55 0 1-.45 1-1v-2.26c1.81-1.27 3-3.36 3-5.74 0-3.86-3.14-7-7-7z"/></svg>
                                <span><?php esc_html_e('Pro-Tips for Tournament Directors:', 'shotgun-golf-pro'); ?></span>
                            </div>
                            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:12px; font-size:12px; color:#475569; line-height:1.5;">
                                <div>
                                    <strong style="color:#1e293b;">1. Bookmark Kiosk on iPads:</strong> <?php esc_html_e('Open the Kiosk link on registration desk tablets and tap "Add to Home Screen" for fullscreen mode.', 'shotgun-golf-pro'); ?>
                                </div>
                                <div>
                                    <strong style="color:#1e293b;">2. Share Committee PIN:</strong> <?php
                                    /* translators: %s: committee volunteer PIN code */
                                    printf(esc_html__('Give passcode <code>%s</code> to morning check-in volunteers so they can unlock the terminal without admin accounts.', 'shotgun-golf-pro'), esc_html($pin));
                                    ?>
                                </div>
                                <div>
                                    <strong style="color:#1e293b;">3. Export Pro Shop Manifest:</strong> <?php esc_html_e('On tournament morning, print the clubhouse cart assignment manifest and tee box signage sheets in 1 click.', 'shotgun-golf-pro'); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
}
