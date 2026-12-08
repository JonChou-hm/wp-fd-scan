<?php
/**
 * Admin Screens, Dashboards, and Operational Tools
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_Charity_Golf_Admin {

    public static function init(): void {
        add_action('admin_menu', [__CLASS__, 'register_admin_menus']);
        add_action('admin_menu', [__CLASS__, 'reorder_admin_submenu'], 999);
        add_action('admin_head', [__CLASS__, 'output_admin_menu_styles']);
        add_action('admin_init', [__CLASS__, 'register_settings']);

        // Staff Check-in & Hole Assignment (Admin & Frontend Kiosk)
        add_action('wp_ajax_golf_toggle_checkin', [__CLASS__, 'ajax_toggle_checkin']);
        add_action('wp_ajax_nopriv_golf_toggle_checkin', [__CLASS__, 'ajax_toggle_checkin']);
        add_action('wp_ajax_golf_toggle_payment_status', [__CLASS__, 'ajax_toggle_payment_status']);
        add_action('wp_ajax_nopriv_golf_toggle_payment_status', [__CLASS__, 'ajax_toggle_payment_status']);
        add_action('wp_ajax_golf_resend_tax_receipt', [__CLASS__, 'ajax_resend_tax_receipt']);
        add_action('wp_ajax_golf_save_hole', [__CLASS__, 'ajax_save_hole']);
        add_action('wp_ajax_nopriv_golf_save_hole', [__CLASS__, 'ajax_save_hole']);

        // Frontend Staff Passcode Authentication & Offline Kiosk Sync
        add_action('wp_ajax_golf_staff_login', [__CLASS__, 'ajax_staff_login']);
        add_action('wp_ajax_nopriv_golf_staff_login', [__CLASS__, 'ajax_staff_login']);
        add_action('wp_ajax_golf_staff_logout', [__CLASS__, 'ajax_staff_logout']);
        add_action('wp_ajax_nopriv_golf_staff_logout', [__CLASS__, 'ajax_staff_logout']);
        add_action('wp_ajax_golf_kiosk_batch_sync', [__CLASS__, 'ajax_kiosk_batch_sync']);
        add_action('wp_ajax_nopriv_golf_kiosk_batch_sync', [__CLASS__, 'ajax_kiosk_batch_sync']);
        add_action('wp_ajax_golf_admin_reset_pin', [__CLASS__, 'ajax_reset_staff_pin']);

        // Frontend Scores & Awards Save
        add_action('wp_ajax_golf_save_awards', [__CLASS__, 'ajax_save_awards']);
        add_action('wp_ajax_nopriv_golf_save_awards', [__CLASS__, 'ajax_save_awards']);

        // System Health & Diagnostics
        add_action('wp_ajax_golf_run_diagnostics', [__CLASS__, 'ajax_run_diagnostics']);

        // Standby Waitlist Queue Operations
        add_action('wp_ajax_golf_promote_waitlist', [__CLASS__, 'ajax_promote_waitlist']);
        add_action('wp_ajax_golf_convert_waitlist', [__CLASS__, 'ajax_convert_waitlist']);
        add_action('wp_ajax_golf_delete_waitlist', [__CLASS__, 'ajax_delete_waitlist']);

        // Solo Golfer & House Foursome Pairing Engine
        add_action('wp_ajax_golf_group_solo_golfers', [__CLASS__, 'ajax_group_solo_golfers']);
        add_action('wp_ajax_golf_ungroup_solo_golfers', [__CLASS__, 'ajax_ungroup_solo_golfers']);

        // Roster Reminders & FastPass Dispatch AJAX endpoints
        add_action('wp_ajax_golf_send_roster_reminders', [__CLASS__, 'ajax_send_roster_reminders']);
        add_action('wp_ajax_golf_dispatch_fastpasses', [__CLASS__, 'ajax_dispatch_fastpasses']);
        add_action('wp_ajax_golf_dispatch_post_event_summary', [__CLASS__, 'ajax_dispatch_post_event_summary']);

        // Email Templates Preview & Live Test Dispatcher
        add_action('wp_ajax_golf_send_test_email', [__CLASS__, 'ajax_send_test_email']);
        add_action('wp_ajax_golf_preview_email_template', [__CLASS__, 'ajax_preview_email_template']);

        // Admin Notices
        add_action('admin_notices', [__CLASS__, 'display_activation_notice']);
    }

    public static function register_admin_menus(): void {
        // Backward-compatibility redirect for legacy slugs
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin menu page slug check.
        if (is_admin() && isset($_GET['page'])) {
            $current_page = sanitize_text_field(wp_unslash($_GET['page']));
            if ($current_page === 'shotgun-pro' || $current_page === 'shotgun-pro-golf') {
                wp_safe_redirect(admin_url('admin.php?page=shotgun-golf-pro'));
                exit;
            }
            if ($current_page === 'shotgun-pro-wizard') {
                $redirect_url = admin_url('admin.php?page=shotgun-golf-pro-wizard');
                if (isset($_GET['step'])) {
                    $redirect_url = add_query_arg('step', absint($_GET['step']), $redirect_url);
                }
                if (isset($_GET['event_id'])) {
                    $redirect_url = add_query_arg('event_id', absint($_GET['event_id']), $redirect_url);
                }
                wp_safe_redirect($redirect_url);
                exit;
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        add_menu_page(
            __('Shotgun Golf Pro', 'shotgun-golf-pro'),
            __('Shotgun Golf Pro', 'shotgun-golf-pro'),
            'manage_options',
            'shotgun-golf-pro',
            [__CLASS__, 'render_dashboard_page'],
            'dashicons-flag',
            26
        );

        add_submenu_page(
            'shotgun-golf-pro',
            __('Dashboard', 'shotgun-golf-pro'),
            __('Dashboard', 'shotgun-golf-pro'),
            'manage_options',
            'shotgun-golf-pro',
            [__CLASS__, 'render_dashboard_page']
        );

        add_submenu_page(
            'shotgun-golf-pro',
            __('Tournament Details', 'shotgun-golf-pro'),
            __('Tournament Details', 'shotgun-golf-pro'),
            'manage_options',
            'golf-edit-tournament',
            [__CLASS__, 'render_edit_tournament_page']
        );

        add_submenu_page(
            'shotgun-golf-pro',
            __('Packages & Pricing', 'shotgun-golf-pro'),
            __('Packages & Pricing', 'shotgun-golf-pro'),
            'manage_options',
            'golf-packages',
            [__CLASS__, 'render_packages_page']
        );

        add_submenu_page(
            'shotgun-golf-pro',
            __('Roster & Check-In', 'shotgun-golf-pro'),
            __('Roster & Check-In', 'shotgun-golf-pro'),
            'manage_options',
            'golf-roster-checkin',
            [__CLASS__, 'render_roster_checkin_page']
        );

        add_submenu_page(
            'shotgun-golf-pro',
            __('Scores & Awards', 'shotgun-golf-pro'),
            __('Scores & Awards', 'shotgun-golf-pro'),
            'manage_options',
            'golf-scores-awards',
            [__CLASS__, 'render_scores_awards_page']
        );

        add_submenu_page(
            'shotgun-golf-pro',
            __('Reports & Exports', 'shotgun-golf-pro'),
            __('Reports & Exports', 'shotgun-golf-pro'),
            'manage_options',
            'golf-reports-exports',
            [__CLASS__, 'render_reports_exports_page']
        );

        add_submenu_page(
            'shotgun-golf-pro',
            __('Settings', 'shotgun-golf-pro'),
            __('Settings', 'shotgun-golf-pro'),
            'manage_options',
            'golf-settings',
            [__CLASS__, 'render_settings_page']
        );
    }

    /**
     * Reorder Shotgun Golf Pro admin submenu items according to tournament organizer lifecycle.
     * Hooks into admin_menu at priority 999 so all CPTs, wizard, and core submenus are registered.
     */
    public static function reorder_admin_submenu(): void {
        global $submenu;

        $menu_key = !empty($submenu['shotgun-golf-pro']) ? 'shotgun-golf-pro' : (!empty($submenu['shotgun-pro']) ? 'shotgun-pro' : null);
        if (!$menu_key || !is_array($submenu[$menu_key])) {
            return;
        }

        // Determine if any golf tournaments exist
        $has_events = false;
        $event_counts = wp_count_posts('golf_event');
        if (!empty($event_counts)) {
            foreach ((array) $event_counts as $status => $count) {
                if ($status !== 'trash' && (int) $count > 0) {
                    $has_events = true;
                    break;
                }
            }
        }

        // Desired slug order & lifecycle group dividers
        if ($has_events) {
            $desired_order = [
                'shotgun-golf-pro',                     // 1. Dashboard
                'shotgun-pro',                          // 1b. Legacy Dashboard fallback
                'edit.php?post_type=golf_event',        // 2. All Tournaments (Divider)
                'golf-edit-tournament',                 // 3. Tournament Details
                'golf-packages',                        // 4. Packages & Pricing
                'edit.php?post_type=golf_registration', // 5. Registrations (Divider)
                'edit.php?post_type=golf_sponsor',      // 6. Sponsors
                'golf-roster-checkin',                  // 7. Roster & Check-In (Divider)
                'golf-scores-awards',                   // 8. Scores & Awards
                'golf-reports-exports',                 // 9. Reports & Exports (Divider)
                'golf-settings',                        // 10. Settings
                'shotgun-golf-pro-wizard',              // 11. Quick-Start Wizard (Divider)
                'shotgun-pro-wizard',                   // 11b. Legacy Wizard fallback
            ];
            $divider_slugs = [
                'edit.php?post_type=golf_event',
                'edit.php?post_type=golf_registration',
                'golf-roster-checkin',
                'golf-reports-exports',
                'shotgun-golf-pro-wizard',
                'shotgun-pro-wizard',
            ];
        } else {
            $desired_order = [
                'shotgun-golf-pro',                     // 1. Dashboard
                'shotgun-pro',                          // 1b. Legacy Dashboard fallback
                'shotgun-golf-pro-wizard',              // 2. Quick-Start Wizard (prominent for new users)
                'shotgun-pro-wizard',                   // 2b. Legacy Wizard fallback
                'edit.php?post_type=golf_event',        // 3. All Tournaments (Divider)
                'golf-edit-tournament',                 // 4. Tournament Details
                'golf-packages',                        // 5. Packages & Pricing
                'edit.php?post_type=golf_registration', // 6. Registrations (Divider)
                'edit.php?post_type=golf_sponsor',      // 7. Sponsors
                'golf-roster-checkin',                  // 8. Roster & Check-In (Divider)
                'golf-scores-awards',                   // 9. Scores & Awards
                'golf-reports-exports',                 // 10. Reports & Exports (Divider)
                'golf-settings',                        // 11. Settings
            ];
            $divider_slugs = [
                'edit.php?post_type=golf_event',
                'edit.php?post_type=golf_registration',
                'golf-roster-checkin',
                'golf-reports-exports',
            ];
        }

        // Map existing submenu items by slug ($item[2])
        $indexed_items = [];
        $unmatched = [];
        foreach ($submenu[$menu_key] as $item) {
            $slug = $item[2] ?? '';
            if ($slug !== '') {
                $indexed_items[$slug] = $item;
            } else {
                $unmatched[] = $item;
            }
        }

        // Enforce order, labels, and divider CSS classes
        $sorted_submenu = [];
        foreach ($desired_order as $slug) {
            if (!isset($indexed_items[$slug])) {
                continue;
            }

            $item = $indexed_items[$slug];

            // Explicitly synchronize approved labels
            if ($slug === 'edit.php?post_type=golf_event') {
                $item[0] = __('All Tournaments', 'shotgun-golf-pro');
            } elseif ($slug === 'edit.php?post_type=golf_registration') {
                $item[0] = __('Registrations', 'shotgun-golf-pro');
            }

            // Apply divider class if this item starts a lifecycle group
            if (in_array($slug, $divider_slugs, true)) {
                $classes = isset($item[4]) ? trim($item[4]) : '';
                if (strpos($classes, 'sgp-menu-divider') === false) {
                    $item[4] = trim($classes . ' sgp-menu-divider');
                }
            }

            $sorted_submenu[] = $item;
            unset($indexed_items[$slug]);
        }

        // Append any unexpected or third-party items so nothing is lost
        foreach ($indexed_items as $remaining_item) {
            $sorted_submenu[] = $remaining_item;
        }
        foreach ($unmatched as $remaining_item) {
            $sorted_submenu[] = $remaining_item;
        }

        $submenu[$menu_key] = $sorted_submenu;
        if ($menu_key !== 'shotgun-golf-pro') {
            $submenu['shotgun-golf-pro'] = $sorted_submenu;
        }
    }

    /**
     * Render global admin CSS rules for Shotgun Golf Pro menu dividers.
     */
    public static function output_admin_menu_styles(): void {
        ?>
        <style id="sgp-admin-menu-styles">
            #adminmenu .toplevel_page_shotgun-golf-pro .wp-submenu li.sgp-menu-divider,
            #adminmenu .toplevel_page_shotgun-pro .wp-submenu li.sgp-menu-divider {
                border-top: 1px solid rgba(255, 255, 255, 0.12);
                margin-top: 4px;
                padding-top: 4px;
            }
            .admin-color-light #adminmenu .toplevel_page_shotgun-golf-pro .wp-submenu li.sgp-menu-divider,
            .admin-color-light #adminmenu .toplevel_page_shotgun-pro .wp-submenu li.sgp-menu-divider {
                border-top-color: rgba(0, 0, 0, 0.12);
            }
        </style>
        <?php
    }

    public static function register_settings(): void {
        register_setting('shotgun_pro_golf_settings_group', 'shotgun_pro_golf_settings', [
            'sanitize_callback' => [__CLASS__, 'sanitize_settings'],
        ]);
    }

    public static function sanitize_settings(array $input): array {
        $sanitized = [];
        $sanitized['test_mode']                 = !empty($input['test_mode']) ? 1 : 0;
        $sanitized['currency']                  = sanitize_text_field($input['currency'] ?? 'USD');
        $sanitized['stripe_test_pk']            = sanitize_text_field($input['stripe_test_pk'] ?? '');
        $sanitized['stripe_test_sk']            = sanitize_text_field($input['stripe_test_sk'] ?? '');
        $sanitized['stripe_live_pk']            = sanitize_text_field($input['stripe_live_pk'] ?? '');
        $sanitized['stripe_live_sk']            = sanitize_text_field($input['stripe_live_sk'] ?? '');
        $sanitized['stripe_webhook_secret']     = sanitize_text_field($input['stripe_webhook_secret'] ?? '');
        $sanitized['load_stripe_js']            = !empty($input['load_stripe_js']) ? 1 : 0;
        $sanitized['freemius_opt_out']          = !empty($input['freemius_opt_out']) ? 1 : 0;

        // PayPal Settings
        $sanitized['enable_paypal']             = !empty($input['enable_paypal']) ? 1 : 0;
        $sanitized['paypal_sandbox_mode']       = !empty($input['paypal_sandbox_mode']) ? 1 : 0;
        $sanitized['paypal_sandbox_client_id']  = sanitize_text_field($input['paypal_sandbox_client_id'] ?? '');
        $sanitized['paypal_sandbox_secret']     = sanitize_text_field($input['paypal_sandbox_secret'] ?? '');
        $sanitized['paypal_live_client_id']     = sanitize_text_field($input['paypal_live_client_id'] ?? '');
        $sanitized['paypal_live_secret']        = sanitize_text_field($input['paypal_live_secret'] ?? '');

        // Offline / Check Payments
        $sanitized['enable_check_payments']     = !empty($input['enable_check_payments']) ? 1 : 0;
        $sanitized['check_payable_to']          = sanitize_text_field($input['check_payable_to'] ?? '');
        $sanitized['check_mailing_address']     = sanitize_textarea_field($input['check_mailing_address'] ?? '');
        $sanitized['check_due_notes']           = sanitize_text_field($input['check_due_notes'] ?? '');

        // Stripe ACH Settings
        $sanitized['enable_stripe_ach']         = !empty($input['enable_stripe_ach']) ? 1 : 0;

        // Donor Covers Processing Fee Offset Settings
        $sanitized['enable_fee_offset']         = !empty($input['enable_fee_offset']) ? 1 : 0;
        $sanitized['fee_offset_percent']        = max(0.1, min(15.0, floatval($input['fee_offset_percent'] ?? 3.0)));

        $sanitized['givelify_url']              = esc_url_raw($input['givelify_url'] ?? '');
        $pin_val = sanitize_text_field($input['staff_pin'] ?? '');
        if ($pin_val === '1234') {
            add_settings_error(
                'shotgun_pro_golf_settings',
                'staff_pin_default',
                __('Security Warning: "1234" is a factory default passcode. Please set a custom, non-trivial PIN code to protect your volunteer tablet.', 'shotgun-golf-pro'),
                'warning'
            );
        }
        $sanitized['staff_pin']                 = $pin_val;
        $sanitized['kiosk_display_mode']        = sanitize_text_field($input['kiosk_display_mode'] ?? 'standard');
        $sanitized['public_page_id']            = absint($input['public_page_id'] ?? 0);
        $sanitized['kiosk_page_id']             = absint($input['kiosk_page_id'] ?? 0);
        $sanitized['tax_org_name']              = sanitize_text_field($input['tax_org_name'] ?? '');
        $sanitized['email_logo_url']            = esc_url_raw($input['email_logo_url'] ?? '');
        $sanitized['tax_ein']                   = sanitize_text_field($input['tax_ein'] ?? '');
        $sanitized['tax_fmv_per_golfer']        = floatval($input['tax_fmv_per_golfer'] ?? 100.00);
        $sanitized['tax_disclosure_notes']      = sanitize_textarea_field($input['tax_disclosure_notes'] ?? '');
        $sanitized['tax_signature_url']         = esc_url_raw($input['tax_signature_url'] ?? '');
        $sanitized['tax_signer_title']          = sanitize_text_field($input['tax_signer_title'] ?? '');
        $sanitized['attach_pdf_receipt']        = !empty($input['attach_pdf_receipt']) ? 1 : 0;

        // Committee Email Notifications
        $sanitized['notification_emails']           = sanitize_textarea_field($input['notification_emails'] ?? '');
        $sanitized['notify_on_sponsorship']         = !empty($input['notify_on_sponsorship']) ? 1 : 0;
        $sanitized['notify_on_player_registration'] = !empty($input['notify_on_player_registration']) ? 1 : 0;
        $sanitized['notify_on_waitlist']            = !empty($input['notify_on_waitlist']) ? 1 : 0;
        return $sanitized;
    }

    /**
     * Dedicated Tournament Details Page
     */
    public static function render_edit_tournament_page(): void {
        self::render_dashboard_page(true);
    }

    /**
     * Render Tournament Executive Dashboard
     */
    public static function render_dashboard_page(bool $focus_edit = false): void {
        $active_id = isset($_GET['event_id']) ? absint(wp_unslash($_GET['event_id'])) : WP_Charity_Golf_CPT::get_active_event_id();

        // Handle saving tournament details
        if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'golf_save_tournament_details' && check_admin_referer('golf_save_event_nonce')) {
            $save_id = absint(wp_unslash($_POST['event_id'] ?? 0));
            if ($save_id && current_user_can('edit_post', $save_id)) {
                if (!empty($_POST['event_title'])) {
                    wp_update_post([
                        'ID'         => $save_id,
                        'post_title' => sanitize_text_field(wp_unslash($_POST['event_title'])),
                    ]);
                }
                update_post_meta($save_id, '_golf_event_status', sanitize_text_field(wp_unslash($_POST['event_status'] ?? 'upcoming')));
                update_post_meta($save_id, '_golf_event_date', sanitize_text_field(wp_unslash($_POST['event_date'] ?? '')));
                update_post_meta($save_id, '_golf_event_time', sanitize_text_field(wp_unslash($_POST['event_time'] ?? '09:00')));
                update_post_meta($save_id, '_golf_roster_deadline', sanitize_text_field(wp_unslash($_POST['roster_deadline'] ?? '')));
                update_post_meta($save_id, '_golf_close_reg_at_deadline', !empty($_POST['close_reg_at_deadline']) ? '1' : '0');
                update_post_meta($save_id, '_golf_player_cap', absint(wp_unslash($_POST['player_cap'] ?? 144)));
                update_post_meta($save_id, '_golf_course_name', sanitize_text_field(wp_unslash($_POST['course_name'] ?? '')));
                update_post_meta($save_id, '_golf_course_address', sanitize_textarea_field(wp_unslash($_POST['course_address'] ?? '')));
                update_post_meta($save_id, '_golf_course_phone', sanitize_text_field(wp_unslash($_POST['course_phone'] ?? '')));
                update_post_meta($save_id, '_golf_map_embed_url', esc_url_raw(wp_unslash($_POST['map_embed_url'] ?? '')));
                update_post_meta($save_id, '_golf_givelify_url', esc_url_raw(wp_unslash($_POST['givelify_url'] ?? '')));
                if (isset($_POST['org_logo_url'])) {
                    $clean_logo = esc_url_raw(wp_unslash($_POST['org_logo_url']));
                    update_post_meta($save_id, '_golf_org_logo_url', $clean_logo);
                    if (!empty($clean_logo)) {
                        $cur_settings = get_option('shotgun_pro_golf_settings', []);
                        if (empty($cur_settings['email_logo_url'])) {
                            $cur_settings['email_logo_url'] = $clean_logo;
                            update_option('shotgun_pro_golf_settings', $cur_settings);
                        }
                    }
                }
                if (isset($_POST['hero_bg_url'])) {
                    update_post_meta($save_id, '_golf_hero_bg_url', esc_url_raw(wp_unslash($_POST['hero_bg_url'])));
                }
                if (isset($_POST['hero_overlay_opacity'])) {
                    $hero_opacity = max(40, min(85, absint(wp_unslash($_POST['hero_overlay_opacity']))));
                    update_post_meta($save_id, '_golf_hero_overlay_opacity', $hero_opacity);
                }
                update_post_meta($save_id, '_golf_enable_title_cobrand', !empty($_POST['enable_title_cobrand']) ? 1 : 0);
                if (isset($_POST['title_sponsor_name_override'])) {
                    update_post_meta($save_id, '_golf_title_sponsor_name_override', sanitize_text_field(wp_unslash($_POST['title_sponsor_name_override'])));
                }
                if (isset($_POST['title_sponsor_logo_override'])) {
                    update_post_meta($save_id, '_golf_title_sponsor_logo_override', esc_url_raw(wp_unslash($_POST['title_sponsor_logo_override'])));
                }

                if (isset($_POST['event_schedule_raw'])) {
                    $raw_schedule   = sanitize_textarea_field(wp_unslash($_POST['event_schedule_raw']));
                    $lines          = explode("\n", str_replace("\r", "", $raw_schedule));
                    $schedule_items = [];
                    foreach ($lines as $line) {
                        $line = trim($line);
                        if (empty($line)) continue;
                        $parts = explode('|', $line);
                        $t_time  = trim($parts[0] ?? '');
                        $t_title = trim($parts[1] ?? '');
                        $t_desc  = trim($parts[2] ?? '');
                        if ($t_time && $t_title) {
                            $schedule_items[] = [
                                'time'  => sanitize_text_field($t_time),
                                'title' => sanitize_text_field($t_title),
                                'desc'  => sanitize_text_field($t_desc),
                            ];
                        }
                    }
                    update_post_meta($save_id, '_golf_event_schedule', $schedule_items);
                }

                echo '<div class="notice notice-success is-dismissible" style="margin-top:15px;"><p><strong>' . esc_html__('Success:', 'shotgun-golf-pro') . '</strong> ' . esc_html__('Tournament details and venue information updated successfully!', 'shotgun-golf-pro') . '</p></div>';
            }
        }

        $stats     = WP_Charity_Golf_CPT::get_event_stats($active_id);
        $event     = $active_id ? get_post($active_id) : null;
        $status    = $active_id ? (get_post_meta($active_id, '_golf_event_status', true) ?: 'upcoming') : 'upcoming';
        $course    = $active_id ? get_post_meta($active_id, '_golf_course_name', true) : '';
        $date      = $active_id ? get_post_meta($active_id, '_golf_event_date', true) : '';
        $time      = $active_id ? (get_post_meta($active_id, '_golf_event_time', true) ?: '09:00') : '09:00';
        $roster_deadline       = $active_id ? get_post_meta($active_id, '_golf_roster_deadline', true) : '';
        $close_reg_at_deadline = $active_id ? get_post_meta($active_id, '_golf_close_reg_at_deadline', true) : '';
        $enforce_close_deadline = ($close_reg_at_deadline === '' || $close_reg_at_deadline === '1' || $close_reg_at_deadline === 1 || $close_reg_at_deadline === true);
        $address   = $active_id ? get_post_meta($active_id, '_golf_course_address', true) : '';
        $phone     = $active_id ? get_post_meta($active_id, '_golf_course_phone', true) : '';
        $map_url      = $active_id ? get_post_meta($active_id, '_golf_map_embed_url', true) : '';
        $givelify     = $active_id ? get_post_meta($active_id, '_golf_givelify_url', true) : '';
        $org_logo_url = $active_id ? WP_Charity_Golf_CPT::get_organization_logo($active_id) : '';
        $hero_bg_cfg  = $active_id ? WP_Charity_Golf_CPT::get_hero_background_config($active_id) : ['bg_url' => '', 'opacity' => 75];
        $hero_bg_url  = $hero_bg_cfg['bg_url'];
        $hero_opacity = $hero_bg_cfg['opacity'];
        $cobrand_on   = $active_id ? !empty(get_post_meta($active_id, '_golf_enable_title_cobrand', true)) : false;
        $cobrand_name = $active_id ? (string) get_post_meta($active_id, '_golf_title_sponsor_name_override', true) : '';
        $cobrand_logo = $active_id ? (string) get_post_meta($active_id, '_golf_title_sponsor_logo_override', true) : '';
        $public_url   = WP_Charity_Golf_CPT::get_public_tournament_url($active_id);
        $current_pin = self::get_staff_pin();

        $schedule_items = $active_id ? WP_Charity_Golf_CPT::get_event_schedule($active_id) : WP_Charity_Golf_CPT::get_default_schedule();
        $schedule_lines = [];
        foreach ($schedule_items as $item) {
            $schedule_lines[] = $item['time'] . ' | ' . $item['title'] . (!empty($item['desc']) ? ' | ' . $item['desc'] : '');
        }
        $schedule_raw = implode("\n", $schedule_lines);
        ?>
        <div class="wrap wp-golf-admin-wrap">
            <h1 class="wp-heading-inline"><span class="dashicons dashicons-flag"></span> <?php esc_html_e('Tournament Command Center', 'shotgun-golf-pro'); ?></h1>
            <p class="description" style="margin:4px 0 12px; font-size:13px; color:#475569; font-weight:500;">
                <?php esc_html_e('From registration to the 18th hole. Turnkey tournament management & operations.', 'shotgun-golf-pro'); ?>
            </p>
            <hr class="wp-header-end">

            <?php if (!empty($_GET['seeded'])): ?>
                <div class="notice notice-success is-dismissible" style="border-left-color: #123e25; margin-top: 15px;">
                    <p style="font-size: 14px;"><strong><span class="dashicons dashicons-yes-alt" style="color:#123e25; margin-top:2px;"></span> <?php esc_html_e('Demo Tournament Field Seeded Successfully', 'shotgun-golf-pro'); ?></strong></p>
                    <p style="margin: 4px 0;"><?php
                    echo wp_kses_post(sprintf(
                        /* translators: 1: player count, 2: foursome count, 3: sponsor count, 4: revenue amount */
                        __('Generated <strong>%1$d players</strong> across <strong>%2$d foursomes</strong>, <strong>%3$d corporate sponsors</strong> with <strong>$%4$s</strong> in contributions, shotgun starting holes, and leaderboard scores. 16 golfer spots left open (holes 17A-18B) for live checkout testing!', 'shotgun-golf-pro'),
                        absint($_GET['players'] ?? 128),
                        absint($_GET['teams'] ?? 32),
                        absint($_GET['sponsors'] ?? 12),
                        number_format(floatval($_GET['revenue'] ?? 16200), 2)
                    )); ?></p>
                </div>
            <?php elseif (!empty($_GET['cleared'])): ?>
                <div class="notice notice-warning is-dismissible" style="margin-top: 15px;">
                    <p style="font-size: 14px;"><strong><span class="dashicons dashicons-warning" style="color:#b45309; margin-top:2px;"></span> <?php esc_html_e('Event Registrations & Sponsors Cleared:', 'shotgun-golf-pro'); ?></strong> <?php
                    echo esc_html(sprintf(
                        /* translators: 1: registration records count, 2: sponsor posts count */
                        __('%1$d registration records and %2$d sponsor posts wiped. Leaderboard scores reset. Ready for live donor transactions.', 'shotgun-golf-pro'),
                        absint($_GET['count'] ?? 0),
                        absint($_GET['sponsors_cleared'] ?? 0)
                    )); ?></p>
                </div>
            <?php endif; ?>

            <?php if (!$active_id): ?>
                <div class="notice notice-warning inline" style="margin-top:20px;">
                    <p><?php esc_html_e('No active golf tournament found! Please create your tournament under Tournaments > Add New.', 'shotgun-golf-pro'); ?> 
                       <a href="<?php echo esc_url(admin_url('post-new.php?post_type=golf_event')); ?>" class="button button-primary"><?php esc_html_e('Create Tournament', 'shotgun-golf-pro'); ?></a>
                    </p>
                </div>
            <?php else: ?>
                <div class="wp-golf-header-card wp-golf-dashboard-header">
                    <!-- Top Row: Event Identity & Primary Live Actions -->
                    <div class="wp-golf-header-top">
                        <div class="wp-golf-title-meta">
                            <div class="wp-golf-title-badge-row">
                                <h2 class="wp-golf-event-title"><?php echo esc_html($event->post_title); ?></h2>
                                <span class="wp-golf-status-badge status-<?php echo esc_attr(strtolower($status)); ?>">
                                    <span class="status-dot"></span>
                                    <?php echo esc_html(strtoupper($status)); ?>
                                </span>
                            </div>
                            <p class="wp-golf-meta-p">
                                <span class="wp-golf-meta-item">
                                    <span class="dashicons dashicons-calendar-alt"></span>
                                    <strong><?php esc_html_e('Date:', 'shotgun-golf-pro'); ?></strong> <?php echo esc_html($date ? gmdate('l, F j, Y', strtotime($date)) : 'TBD'); ?>
                                </span>
                                <span class="wp-golf-meta-sep">•</span>
                                <span class="wp-golf-meta-item">
                                    <span class="dashicons dashicons-location"></span>
                                    <strong><?php esc_html_e('Venue:', 'shotgun-golf-pro'); ?></strong> <?php echo esc_html($course ?: 'TBD'); ?>
                                </span>
                            </p>
                        </div>
                        <div class="wp-golf-header-primary-actions">
                            <a href="<?php echo esc_url(WP_Charity_Golf_CPT::get_frontend_dashboard_url()); ?>" target="_blank" class="button button-primary wp-golf-btn-kiosk">
                                <span class="dashicons dashicons-tablet"></span>
                                <?php esc_html_e('Launch Frontend Kiosk', 'shotgun-golf-pro'); ?>
                            </a>
                            <a href="<?php echo esc_url($public_url); ?>" target="_blank" class="button button-secondary">
                                <span class="dashicons dashicons-external"></span>
                                <?php esc_html_e('Public Tournament Page', 'shotgun-golf-pro'); ?>
                            </a>
                        </div>
                    </div>

                    <!-- Bottom Row: Volunteer Kiosk Security & Operational Shortcuts -->
                    <div class="wp-golf-header-bottom">
                        <div class="wp-golf-kiosk-pin-badge">
                            <span class="dashicons dashicons-lock pin-lock-icon"></span>
                            <span class="pin-label"><?php esc_html_e('Volunteer Kiosk PIN:', 'shotgun-golf-pro'); ?></span>
                            <code id="adminKioskPinValue" data-pin="<?php echo esc_attr($current_pin); ?>">••••</code>
                            <button type="button" class="button button-small" id="btnToggleKioskPin" title="<?php esc_attr_e('Show / Hide PIN', 'shotgun-golf-pro'); ?>">
                                <span class="dashicons dashicons-visibility"></span>
                            </button>
                            <button type="button" class="button button-small" id="btnCopyKioskPin" title="<?php esc_attr_e('Copy PIN to clipboard', 'shotgun-golf-pro'); ?>">
                                <span class="dashicons dashicons-admin-page"></span>
                            </button>
                            <button type="button" class="button button-small btn-reset-pin" id="btnResetKioskPin" title="<?php esc_attr_e('Reset or change PIN', 'shotgun-golf-pro'); ?>">
                                <span class="dashicons dashicons-update"></span> <?php esc_html_e('Reset', 'shotgun-golf-pro'); ?>
                            </button>
                            <span id="kioskPinCopyFeedback" style="display:none;" class="pin-copy-feedback">✓ <?php esc_html_e('Copied!', 'shotgun-golf-pro'); ?></span>
                        </div>
                        <div class="wp-golf-header-secondary-actions">
                            <a href="#edit-tournament" class="button button-secondary">
                                <span class="dashicons dashicons-edit"></span>
                                <?php esc_html_e('Edit Event Details', 'shotgun-golf-pro'); ?>
                            </a>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=golf-packages')); ?>" class="button button-secondary">
                                <span class="dashicons dashicons-tag"></span>
                                <?php esc_html_e('Packages & Pricing', 'shotgun-golf-pro'); ?>
                            </a>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=shotgun-golf-pro-wizard&event_id=' . $active_id)); ?>" class="button button-secondary">
                                <span class="dashicons dashicons-welcome-learn-more"></span>
                                <?php esc_html_e('Setup Wizard', 'shotgun-golf-pro'); ?>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- KPI Cards -->
                <div class="wp-golf-kpi-grid">
                    <div class="wp-golf-kpi-card <?php echo $stats['is_sold_out'] ? 'kpi-sold-out' : ''; ?>">
                        <div class="kpi-icon"><span class="dashicons dashicons-groups"></span></div>
                        <div class="kpi-content">
                            <h3><?php echo esc_html($stats['total_players']); ?> / <?php echo esc_html($stats['player_cap']); ?></h3>
                            <p><?php esc_html_e('Players Registered', 'shotgun-golf-pro'); ?> (<?php echo esc_html($stats['total_foursomes']); ?> Foursomes)</p>
                            <div class="kpi-bar-wrap">
                                <?php $pct = min(100, round(($stats['total_players'] / max(1, $stats['player_cap'])) * 100)); ?>
                                <div class="kpi-bar" style="width: <?php echo esc_attr($pct); ?>%;"></div>
                            </div>
                            <span class="kpi-subtext"><?php echo esc_html($stats['available_slots']); ?> slots remaining</span>
                        </div>
                    </div>

                    <div class="wp-golf-kpi-card kpi-success">
                        <div class="kpi-icon"><span class="dashicons dashicons-money-alt"></span></div>
                        <div class="kpi-content">
                            <h3>$<?php echo esc_html(number_format($stats['total_revenue'], 2)); ?></h3>
                            <p><?php esc_html_e('Gross Revenue Raised', 'shotgun-golf-pro'); ?></p>
                            <span class="kpi-subtext"><?php esc_html_e('Registrations, Sponsorships & Perks', 'shotgun-golf-pro'); ?></span>
                        </div>
                    </div>

                    <div class="wp-golf-kpi-card kpi-purple">
                        <div class="kpi-icon"><span class="dashicons dashicons-star-filled"></span></div>
                        <div class="kpi-content">
                            <h3><?php echo esc_html($stats['total_sponsors']); ?></h3>
                            <p><?php esc_html_e('Corporate Sponsors', 'shotgun-golf-pro'); ?></p>
                            <span class="kpi-subtext"><?php esc_html_e('Title, Gold, Silver, Bronze', 'shotgun-golf-pro'); ?></span>
                        </div>
                    </div>

                    <div class="wp-golf-kpi-card kpi-blue">
                        <div class="kpi-icon"><span class="dashicons dashicons-yes-alt"></span></div>
                        <div class="kpi-content">
                            <h3><?php echo esc_html($stats['checked_in']); ?> / <?php echo esc_html($stats['total_players']); ?></h3>
                            <p><?php esc_html_e('Tournament Day Check-Ins', 'shotgun-golf-pro'); ?></p>
                            <span class="kpi-subtext"><a href="<?php echo esc_url(admin_url('admin.php?page=golf-roster-checkin')); ?>"><?php esc_html_e('Open Check-In Desk →', 'shotgun-golf-pro'); ?></a></span>
                        </div>
                    </div>
                </div>

                <!-- Tournament Details & Venue Editor Form -->
                <div class="wp-golf-card" id="edit-tournament" style="margin-bottom: 25px; border-left: 4px solid #c99738;">
                    <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #eee; padding-bottom:12px; margin-bottom:16px;">
                        <h2 style="margin:0; color:#123e25;"><span class="dashicons dashicons-edit"></span> <?php esc_html_e('Tournament Details & Venue Settings', 'shotgun-golf-pro'); ?></h2>
                        <span class="description"><?php esc_html_e('Shortcode:', 'shotgun-golf-pro'); ?> <code>[golf_tournament_page id="<?php echo esc_attr($active_id); ?>"]</code></span>
                    </div>
                    <p class="description" style="margin-bottom:20px;"><?php esc_html_e('Edit your event title, date, shotgun start time, golfer cap, host course, address, and Google Maps embed below. All changes update the website immediately.', 'shotgun-golf-pro'); ?></p>

                    <form method="post" action="">
                        <?php wp_nonce_field('golf_save_event_nonce'); ?>
                        <input type="hidden" name="action" value="golf_save_tournament_details">
                        <input type="hidden" name="event_id" value="<?php echo esc_attr($active_id); ?>">

                        <table class="form-table">
                            <tr>
                                <th scope="row"><label for="event_title"><strong><?php esc_html_e('Tournament Title', 'shotgun-golf-pro'); ?></strong></label></th>
                                <td>
                                    <input type="text" name="event_title" id="event_title" value="<?php echo esc_attr($event->post_title); ?>" class="large-text" required>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="event_status"><strong><?php esc_html_e('Event Status', 'shotgun-golf-pro'); ?></strong></label></th>
                                <td>
                                    <select name="event_status" id="event_status">
                                        <option value="upcoming" <?php selected($status, 'upcoming'); ?>><?php esc_html_e('Upcoming (Registration Open)', 'shotgun-golf-pro'); ?></option>
                                        <option value="closed" <?php selected($status, 'closed'); ?>><?php esc_html_e('Registration Closed (Waitlist / Event Day)', 'shotgun-golf-pro'); ?></option>
                                        <option value="completed" <?php selected($status, 'completed'); ?>><?php esc_html_e('Completed (Show Awards & Champions)', 'shotgun-golf-pro'); ?></option>
                                    </select>
                                    <p class="description"><?php esc_html_e('When set to Completed, the page automatically features the tournament champions podium and contest awards.', 'shotgun-golf-pro'); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="event_date"><strong><?php esc_html_e('Date & Shotgun Start Time', 'shotgun-golf-pro'); ?></strong></label></th>
                                <td>
                                    <input type="date" name="event_date" id="event_date" value="<?php echo esc_attr($date); ?>" required>
                                    <input type="time" name="event_time" id="event_time" value="<?php echo esc_attr($time); ?>">
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="roster_deadline"><strong><?php esc_html_e('Registration &amp; Roster Deadline', 'shotgun-golf-pro'); ?></strong></label></th>
                                <td>
                                    <input type="datetime-local" name="roster_deadline" id="roster_deadline" value="<?php echo esc_attr($roster_deadline); ?>" class="regular-text">
                                    <p class="description"><?php esc_html_e('Optional custom cut-off deadline for player registration and roster changes. If left blank, automatically defaults to 72 hours before the tournament start.', 'shotgun-golf-pro'); ?></p>
                                    <div style="margin-top:8px;">
                                        <label style="font-weight:600; color:#123e25; display:inline-flex; align-items:center; gap:6px; cursor:pointer;">
                                            <input type="checkbox" name="close_reg_at_deadline" value="1" <?php checked($enforce_close_deadline, true); ?>>
                                            <?php esc_html_e('Automatically close online registration when this deadline passes', 'shotgun-golf-pro'); ?>
                                        </label>
                                    </div>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="player_cap"><strong><?php esc_html_e('Maximum Golfer Capacity', 'shotgun-golf-pro'); ?></strong></label></th>
                                <td>
                                    <input type="number" name="player_cap" id="player_cap" value="<?php echo esc_attr($stats['player_cap']); ?>" min="1" max="288" style="width:100px;">
                                    <span class="description"><?php esc_html_e('Standard shotgun start allows up to 144 golfers (36 foursomes).', 'shotgun-golf-pro'); ?></span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="course_name"><strong><?php esc_html_e('Golf Course / Host Venue', 'shotgun-golf-pro'); ?></strong></label></th>
                                <td>
                                    <input type="text" name="course_name" id="course_name" value="<?php echo esc_attr($course); ?>" class="regular-text" placeholder="e.g. Chapel Hills Golf Course">
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="course_address"><strong><?php esc_html_e('Course Address', 'shotgun-golf-pro'); ?></strong></label></th>
                                <td>
                                    <textarea name="course_address" id="course_address" rows="2" class="large-text"><?php echo esc_textarea($address); ?></textarea>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="course_phone"><strong><?php esc_html_e('Clubhouse Phone', 'shotgun-golf-pro'); ?></strong></label></th>
                                <td>
                                    <input type="text" name="course_phone" id="course_phone" value="<?php echo esc_attr($phone); ?>" class="regular-text" placeholder="(770) 949-0030">
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="map_embed_url"><strong><?php esc_html_e('Google Maps Embed URL', 'shotgun-golf-pro'); ?></strong></label></th>
                                <td>
                                    <input type="url" name="map_embed_url" id="map_embed_url" value="<?php echo esc_attr($map_url); ?>" class="large-text" placeholder="https://maps.google.com/maps?...">
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="org_logo_url"><strong><?php esc_html_e('Organization / Tournament Logo', 'shotgun-golf-pro'); ?></strong></label></th>
                                <td>
                                    <div class="sgp-logo-uploader-wrap" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                                        <input type="url" name="org_logo_url" id="org_logo_url" value="<?php echo esc_url($org_logo_url); ?>" class="regular-text sgp-logo-url-input" placeholder="https://example.org/wp-content/uploads/logo.png">
                                        <button type="button" class="button button-secondary sgp-btn-upload-logo" onclick="if(window.sgpOpenLogoUploader) window.sgpOpenLogoUploader(this);">
                                            <span class="dashicons dashicons-format-image" style="margin-top:3px;"></span> <?php esc_html_e('Upload / Select Logo', 'shotgun-golf-pro'); ?>
                                        </button>
                                        <button type="button" class="button sgp-btn-clear-logo" onclick="if(window.sgpClearLogoUploader) window.sgpClearLogoUploader(this);" style="<?php echo empty($org_logo_url) ? 'display:none;' : ''; ?>">
                                            <?php esc_html_e('Remove', 'shotgun-golf-pro'); ?>
                                        </button>
                                        <div class="sgp-logo-preview-box" style="<?php echo empty($org_logo_url) ? 'display:none;' : 'display:inline-flex;'; ?> align-items:center; justify-content:center; background:#0f172a; padding:8px 14px; border-radius:6px; border:1px solid #cbd5e1;">
                                            <img src="<?php echo esc_url($org_logo_url); ?>" alt="" style="max-height:52px; max-width:220px; width:auto; height:auto; display:block;">
                                        </div>
                                    </div>
                                    <p class="description">
                                        <?php esc_html_e('Displayed prominently on the Tournament Hero, Checkout Modal, Volunteer Kiosk, Captain Portal, and Official Emails.', 'shotgun-golf-pro'); ?><br>
                                        <strong><?php esc_html_e('Recommended:', 'shotgun-golf-pro'); ?></strong> <?php esc_html_e('400 × 100 px (horizontal lockup) or 300 × 300 px (square crest). Transparent PNG or SVG works best on dark hero banners. You can crop PNG/JPG images directly after selecting.', 'shotgun-golf-pro'); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="hero_bg_url"><strong><?php esc_html_e('Hero Background Course Image', 'shotgun-golf-pro'); ?></strong></label></th>
                                <td>
                                    <div class="sgp-logo-uploader-wrap" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                                        <input type="url" name="hero_bg_url" id="hero_bg_url" value="<?php echo esc_url($hero_bg_url); ?>" class="regular-text sgp-logo-url-input" placeholder="https://example.org/wp-content/uploads/course-18th-hole.jpg">
                                        <button type="button" class="button button-secondary sgp-btn-upload-logo" onclick="if(window.sgpOpenLogoUploader) window.sgpOpenLogoUploader(this);">
                                            <span class="dashicons dashicons-format-image" style="margin-top:3px;"></span> <?php esc_html_e('Upload / Select Photo', 'shotgun-golf-pro'); ?>
                                        </button>
                                        <button type="button" class="button sgp-btn-clear-logo" onclick="if(window.sgpClearLogoUploader) window.sgpClearLogoUploader(this);" style="<?php echo empty($hero_bg_url) ? 'display:none;' : ''; ?>">
                                            <?php esc_html_e('Remove', 'shotgun-golf-pro'); ?>
                                        </button>
                                        <div class="sgp-logo-preview-box" style="<?php echo empty($hero_bg_url) ? 'display:none;' : 'display:inline-flex;'; ?> align-items:center; justify-content:center; background:#0f172a; padding:4px; border-radius:6px; border:1px solid #cbd5e1;">
                                            <img src="<?php echo esc_url($hero_bg_url); ?>" alt="" style="max-height:52px; max-width:160px; width:auto; height:auto; display:block; object-fit:cover; border-radius:4px;">
                                        </div>
                                    </div>
                                    <p class="description">
                                        <?php esc_html_e('Optional aerial or 18th-hole photo for the Tournament Hero banner. Falls back to the default Masters Pine background when blank.', 'shotgun-golf-pro'); ?><br>
                                        <strong><?php esc_html_e('Recommended:', 'shotgun-golf-pro'); ?></strong> <?php esc_html_e('1920 × 800 px landscape JPG or WebP.', 'shotgun-golf-pro'); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="hero_overlay_opacity"><strong><?php esc_html_e('Hero Contrast Overlay Opacity', 'shotgun-golf-pro'); ?></strong></label></th>
                                <td>
                                    <div style="display:flex; align-items:center; gap:12px;">
                                        <input type="range" name="hero_overlay_opacity" id="hero_overlay_opacity" min="40" max="85" step="5" value="<?php echo esc_attr($hero_opacity); ?>" oninput="document.getElementById('sgp_cc_hero_opacity_val').textContent = this.value + '%';" style="width:220px;">
                                        <strong id="sgp_cc_hero_opacity_val" style="min-width:44px; font-family:monospace;"><?php echo esc_html($hero_opacity); ?>%</strong>
                                    </div>
                                    <p class="description"><?php esc_html_e('Dark Masters Pine / Slate gradient scrim (40%–85%) ensuring white &amp; gold hero typography and countdown timers always pass WCAG AA contrast.', 'shotgun-golf-pro'); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="enable_title_cobrand"><strong><?php esc_html_e('Title Sponsor Co-Branding', 'shotgun-golf-pro'); ?></strong></label></th>
                                <td>
                                    <?php if (class_exists('Shotgun_Pro_Gate') && !Shotgun_Pro_Gate::is_premium_active()) : ?>
                                        <label style="opacity:0.65;">
                                            <input type="checkbox" disabled>
                                            <strong><?php esc_html_e('Display Title Sponsor Co-Branding Lockup ("Presented by...")', 'shotgun-golf-pro'); ?></strong>
                                            <span style="display:inline-block; background:#c99738; color:#0d2818; font-size:10px; font-weight:800; padding:2px 6px; border-radius:3px; margin-left:6px;">PRO</span>
                                        </label>
                                        <p class="description"><a href="<?php echo esc_url(Shotgun_Pro_Gate::get_upgrade_url()); ?>" style="font-weight:700; color:#123e25;"><?php esc_html_e('Upgrade to Shotgun Golf Pro to unlock Title Sponsor Co-Branding across Hero, Kiosk, TV Leaderboard & FastPass →', 'shotgun-golf-pro'); ?></a></p>
                                    <?php else : ?>
                                        <label>
                                            <input type="checkbox" name="enable_title_cobrand" id="enable_title_cobrand" value="1" <?php checked($cobrand_on, true); ?>>
                                            <strong><?php esc_html_e('Display Title Sponsor Co-Branding Lockup ("Presented by...")', 'shotgun-golf-pro'); ?></strong>
                                        </label>
                                        <p class="description"><?php esc_html_e('Automatically pairs your Organization Logo with your active Title Tier Sponsor across the Hero, Kiosk Header, TV Leaderboard, FastPass QR Ticket, and Confirmation Emails.', 'shotgun-golf-pro'); ?></p>
                                        <div style="margin-top:10px; display:flex; flex-direction:column; gap:8px; max-width:540px;">
                                            <input type="text" name="title_sponsor_name_override" value="<?php echo esc_attr($cobrand_name); ?>" class="regular-text" placeholder="<?php esc_attr_e('Optional Manual Title Sponsor Name Override', 'shotgun-golf-pro'); ?>">
                                            <div class="sgp-logo-uploader-wrap" style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                                                <input type="url" name="title_sponsor_logo_override" value="<?php echo esc_url($cobrand_logo); ?>" class="regular-text sgp-logo-url-input" placeholder="<?php esc_attr_e('Optional Manual Title Sponsor Logo URL Override', 'shotgun-golf-pro'); ?>">
                                                <button type="button" class="button button-secondary sgp-btn-upload-logo" onclick="if(window.sgpOpenLogoUploader) window.sgpOpenLogoUploader(this);">
                                                    <?php esc_html_e('Select Logo', 'shotgun-golf-pro'); ?>
                                                </button>
                                                <button type="button" class="button sgp-btn-clear-logo" onclick="if(window.sgpClearLogoUploader) window.sgpClearLogoUploader(this);" style="<?php echo empty($cobrand_logo) ? 'display:none;' : ''; ?>">
                                                    <?php esc_html_e('Remove', 'shotgun-golf-pro'); ?>
                                                </button>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="givelify_url"><strong><?php esc_html_e('Direct Givelify URL (Optional)', 'shotgun-golf-pro'); ?></strong></label></th>
                                <td>
                                    <input type="url" name="givelify_url" id="givelify_url" value="<?php echo esc_attr($givelify); ?>" class="large-text" placeholder="https://www.givelify.com/...">
                                    <p class="description"><?php esc_html_e('Optional external link for donors giving directly without registering for golf.', 'shotgun-golf-pro'); ?></p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="event_schedule_raw"><strong><?php esc_html_e('Tournament Day Schedule', 'shotgun-golf-pro'); ?></strong></label></th>
                                <td>
                                    <textarea name="event_schedule_raw" id="event_schedule_raw" rows="6" class="large-text" style="font-family:monospace; font-size:13px; line-height:1.5;"><?php echo esc_textarea($schedule_raw); ?></textarea>
                                    <p class="description"><?php esc_html_e('Format: <code>Time | Title | Description (Optional)</code> — one entry per line.', 'shotgun-golf-pro'); ?><br>
                                    <?php esc_html_e('Example: <code>9:00 AM | Golfer Registration | Check-in desk and driving range open.</code>', 'shotgun-golf-pro'); ?></p>
                                </td>
                            </tr>
                        </table>

                        <p class="submit" style="margin-top:20px;">
                            <button type="submit" class="button button-primary button-large">
                                <span class="dashicons dashicons-saved" style="margin-top:3px;"></span> <?php esc_html_e('Save Tournament Details', 'shotgun-golf-pro'); ?>
                            </button>
                            <a href="<?php echo esc_url($public_url); ?>" target="_blank" class="button button-secondary button-large" style="margin-left:8px;">
                                <span class="dashicons dashicons-external" style="margin-top:3px;"></span> <?php esc_html_e('View Public Page', 'shotgun-golf-pro'); ?>
                            </a>
                        </p>
                    </form>
                </div>

                <!-- Fast Actions & Setup Checklist -->
                <div class="wp-golf-dashboard-columns">
                    <div class="wp-golf-card">
                        <h3><?php esc_html_e('Quick Operations', 'shotgun-golf-pro'); ?></h3>
                        <p><?php esc_html_e('Essential tools for committee leads and pro shop coordination:', 'shotgun-golf-pro'); ?></p>
                        <ul class="wp-golf-action-list">
                            <li>
                                <a href="<?php echo esc_url(WP_Charity_Golf_Exports::get_export_url('pro_shop', $active_id)); ?>" class="button button-primary">
                                    <span class="dashicons dashicons-download"></span> <?php esc_html_e('Download Pro Shop Cart Manifest (CSV)', 'shotgun-golf-pro'); ?>
                                </a>
                            </li>
                            <li>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=golf-packages')); ?>" class="button button-secondary">
                                    <span class="dashicons dashicons-tag"></span> <?php esc_html_e('Edit Packages & Sponsorship Tiers', 'shotgun-golf-pro'); ?>
                                </a>
                            </li>
                            <li>
                                <a href="<?php echo esc_url(WP_Charity_Golf_Exports::get_export_url('signage', $active_id)); ?>" class="button button-secondary">
                                    <span class="dashicons dashicons-format-image"></span> <?php esc_html_e('Download Tee Sign & Logo List (CSV)', 'shotgun-golf-pro'); ?>
                                </a>
                            </li>
                            <li>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=golf-roster-checkin')); ?>" class="button button-secondary">
                                    <span class="dashicons dashicons-tablet"></span> <?php esc_html_e('Launch Morning Mobile Check-In Terminal', 'shotgun-golf-pro'); ?>
                                </a>
                            </li>
                        </ul>
                    </div>

                    <div class="wp-golf-card">
                        <div style="display:flex; justify-content:space-between; align-items:center;">
                            <h3 style="margin:0;"><?php esc_html_e('Multi-Year Event Manager', 'shotgun-golf-pro'); ?></h3>
                            <?php if (!class_exists('Shotgun_Pro_Gate') || !Shotgun_Pro_Gate::can_use_cloner()) : ?>
                                <span class="wp-golf-badge" style="background:#0f172a; color:#f59e0b; font-size:10px; padding:2px 7px; border-radius:4px; font-weight:700; letter-spacing:0.5px;">PRO</span>
                            <?php endif; ?>
                        </div>
                        <p style="margin-top:8px;"><?php esc_html_e('Ready for next season? Spin up next year’s tournament while archiving current records.', 'shotgun-golf-pro'); ?></p>
                        <?php if (class_exists('Shotgun_Pro_Gate') && Shotgun_Pro_Gate::can_use_cloner()) : ?>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                <?php wp_nonce_field('golf_duplicate_event_nonce'); ?>
                                <input type="hidden" name="action" value="golf_duplicate_event">
                                <input type="hidden" name="source_event_id" value="<?php echo esc_attr($active_id); ?>">
                                <p>
                                    <label for="new_year"><strong><?php esc_html_e('Target Year:', 'shotgun-golf-pro'); ?></strong></label>
                                    <input type="number" id="new_year" name="new_year" value="<?php echo esc_attr((int) gmdate('Y') + 1); ?>" style="width:100px;">
                                    <button type="submit" class="button button-secondary"><span class="dashicons dashicons-images-alt2"></span> <?php esc_html_e('Clone Tournament for Next Year', 'shotgun-golf-pro'); ?></button>
                                </p>
                            </form>
                        <?php else : ?>
                            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:6px; padding:12px; margin-top:10px;">
                                <p style="margin:0 0 10px 0; color:#475569; font-size:13px;"><?php esc_html_e('Save hours of setup every year. Instantly duplicate tournament packages, sponsor tiers, course information, and schedules into next season with 1-click in Shotgun Golf Pro.', 'shotgun-golf-pro'); ?></p>
                                <a href="<?php echo esc_url(Shotgun_Pro_Gate::get_upgrade_url()); ?>" class="button button-primary" style="background:#0f172a; border-color:#0f172a;">
                                    <span class="dashicons dashicons-lock" style="font-size:14px; line-height:26px;"></span> <?php esc_html_e('Unlock 1-Click Cloner in Pro', 'shotgun-golf-pro'); ?>
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- PIN Reset / Generation Modal Dialog -->
            <div id="shotgunPinResetModal" class="wp-golf-modal-overlay" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(15,23,42,0.6); z-index:100000; align-items:center; justify-content:center;">
                <div class="wp-golf-modal-card" style="background:#fff; border-radius:10px; max-width:440px; width:90%; padding:24px; box-shadow:0 20px 25px -5px rgba(0,0,0,0.2);">
                    <h3 style="margin:0 0 8px; font-size:18px; color:#123e25; display:flex; align-items:center; gap:8px;">
                        <span class="dashicons dashicons-shield"></span> <?php esc_html_e('Reset Volunteer Kiosk PIN', 'shotgun-golf-pro'); ?>
                    </h3>
                    <p style="color:#64748b; font-size:13px; line-height:1.5; margin:0 0 16px;">
                        <?php esc_html_e('Set a new passcode used by volunteers to unlock tournament kiosks. <strong>This will immediately lock all active volunteer terminals</strong> and require the new passcode.', 'shotgun-golf-pro'); ?>
                    </p>
                    <div style="margin-bottom:16px;">
                        <label for="modalNewPinInput" style="display:block; font-weight:600; font-size:13px; margin-bottom:6px; color:#334155;"><?php esc_html_e('New 4–8 Digit Passcode:', 'shotgun-golf-pro'); ?></label>
                        <div style="display:flex; gap:8px; align-items:center;">
                            <input type="text" id="modalNewPinInput" maxlength="8" style="font-family:monospace; font-size:18px; letter-spacing:3px; width:140px; text-align:center;" placeholder="e.g. 7492">
                            <button type="button" class="button" id="btnModalRandomPin"><span class="dashicons dashicons-randomize" style="margin-top:3px;"></span> <?php esc_html_e('Generate Random', 'shotgun-golf-pro'); ?></button>
                        </div>
                        <p class="description" style="margin-top:6px; font-size:12px;"><?php esc_html_e('Accept the auto-generated PIN or type a custom numeric code.', 'shotgun-golf-pro'); ?></p>
                    </div>
                    <div id="modalPinError" style="display:none; color:#dc2626; font-size:13px; margin-bottom:12px; font-weight:500;"></div>
                    <div style="display:flex; justify-content:flex-end; gap:8px;">
                        <button type="button" class="button" id="btnModalCancelPin"><?php esc_html_e('Cancel', 'shotgun-golf-pro'); ?></button>
                        <button type="button" class="button button-primary" id="btnModalConfirmPin" style="background:#123e25; border-color:#0d2c1a;"><?php esc_html_e('Confirm & Update PIN', 'shotgun-golf-pro'); ?></button>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Dedicated Packages & Sponsorship Tiers Editor Screen
     */
    public static function render_packages_page(): void {
        $active_id  = isset($_GET['event_id']) ? absint($_GET['event_id']) : WP_Charity_Golf_CPT::get_active_event_id();
        $public_url = WP_Charity_Golf_CPT::get_public_tournament_url($active_id);
        $event      = $active_id ? get_post($active_id) : null;

        // 1. Handle Reset to Factory Defaults
        if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'golf_reset_packages' && check_admin_referer('golf_save_packages_nonce')) {
            if ($active_id && current_user_can('edit_post', $active_id)) {
                delete_post_meta($active_id, '_golf_custom_packages');
                delete_post_meta($active_id, '_golf_custom_addons');
                echo '<div class="notice notice-info is-dismissible" style="margin-top:15px;"><p><strong>' . esc_html__('Reset Complete:', 'shotgun-golf-pro') . '</strong> ' . esc_html__('All packages, sponsorship tiers, and tournament add-ons have been reset to factory defaults.', 'shotgun-golf-pro') . '</p></div>';
            }
        }

        // 2. Handle Saving Packages & Custom Add-Ons
        if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'golf_save_packages' && check_admin_referer('golf_save_packages_nonce')) {
            if ($active_id && current_user_can('edit_post', $active_id)) {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Elements sanitized individually in loop below.
                $raw_packages   = isset($_POST['packages']) && is_array($_POST['packages']) ? wp_unslash($_POST['packages']) : [];
                $saved_packages = [];

                if (is_array($raw_packages)) {
                    foreach ($raw_packages as $item) {
                        $name = sanitize_text_field($item['name'] ?? '');
                        if (empty($name)) continue;

                        $id = sanitize_key($item['id'] ?? '');
                        if (empty($id)) {
                            $id = sanitize_title($name);
                        }

                        $price          = floatval($item['price'] ?? 0);
                        $foursomes      = absint($item['foursomes'] ?? 0);
                        $players        = absint($item['players'] ?? 0);
                        $mulligans      = absint($item['mulligans'] ?? 0);
                        $raffle_tickets = absint($item['raffle_tickets'] ?? 0);
                        $badge          = sanitize_text_field($item['badge'] ?? '');
                        $desc           = sanitize_textarea_field($item['description'] ?? '');
                        $is_sponsor     = !empty($item['is_sponsor']) ? true : false;
                        $max_qty        = absint($item['max_qty'] ?? 0);

                        // Features list (one bullet per line)
                        $features = [];
                        if (!empty($item['features_raw'])) {
                            $lines = explode("\n", str_replace("\r", "", $item['features_raw']));
                            foreach ($lines as $line) {
                                $line = trim($line);
                                if (!empty($line)) {
                                    $features[] = sanitize_text_field($line);
                                }
                            }
                        }

                        $saved_packages[$id] = [
                            'id'             => $id,
                            'name'           => $name,
                            'price'          => $price,
                            'foursomes'      => $foursomes,
                            'players'        => $players,
                            'mulligans'      => $mulligans,
                            'raffle_tickets' => $raffle_tickets,
                            'badge'          => $badge,
                            'description'    => $desc,
                            'features'       => $features,
                            'is_sponsor'     => $is_sponsor,
                            'max_qty'        => $max_qty,
                        ];
                    }
                }

                // Save Custom Add-Ons & Perks
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Elements sanitized individually in loop below.
                $raw_addons   = isset($_POST['addons']) && is_array($_POST['addons']) ? wp_unslash($_POST['addons']) : [];
                $saved_addons = [];
                if (is_array($raw_addons)) {
                    foreach ($raw_addons as $a_item) {
                        $a_title = sanitize_text_field($a_item['title'] ?? '');
                        if (empty($a_title)) {
                            continue;
                        }
                        $a_id = sanitize_key($a_item['id'] ?? '');
                        if (empty($a_id)) {
                            $a_id = 'addon_' . sanitize_key( str_replace( '-', '_', sanitize_title( $a_title ) ) );
                        }
                        $a_type   = in_array($a_item['type'] ?? 'counter', ['counter', 'checkbox'], true) ? $a_item['type'] : 'counter';
                        $a_tracks = in_array($a_item['tracks'] ?? 'custom', ['custom', 'mulligans', 'raffles'], true) ? $a_item['tracks'] : 'custom';

                        $saved_addons[] = [
                            'id'             => $a_id,
                            'title'          => $a_title,
                            'description'    => sanitize_text_field($a_item['description'] ?? ''),
                            'price'          => max(0.00, floatval($a_item['price'] ?? 0)),
                            'type'           => $a_type,
                            'max_qty'        => max(1, absint($a_item['max_qty'] ?? 16)),
                            'tracks'         => $a_tracks,
                            'units_credited' => max(1, absint($a_item['units_credited'] ?? 1)),
                            'enabled'        => !empty($a_item['enabled']),
                        ];
                    }
                }
                update_post_meta($active_id, '_golf_custom_addons', $saved_addons);

                if (!empty($saved_packages)) {
                    update_post_meta($active_id, '_golf_custom_packages', $saved_packages);
                    echo '<div class="notice notice-success is-dismissible" style="margin-top:15px;"><p><strong>' . esc_html__('Success:', 'shotgun-golf-pro') . '</strong> ' . esc_html__('Tournament packages, sponsorship tiers, and custom add-ons updated successfully! Changes are live on the website immediately.', 'shotgun-golf-pro') . '</p></div>';
                } else {
                    echo '<div class="notice notice-error is-dismissible" style="margin-top:15px;"><p>' . esc_html__('Error: Could not save an empty package set.', 'shotgun-golf-pro') . '</p></div>';
                }
            }
        }

        $packages      = WP_Charity_Golf_CPT::get_event_packages($active_id);
        $addons        = WP_Charity_Golf_CPT::get_event_addons($active_id);
        $is_customized = !empty(get_post_meta($active_id, '_golf_custom_packages', true));
        ?>
        <div class="wrap wp-golf-admin-wrap">
            <h1 class="wp-heading-inline"><span class="dashicons dashicons-tag"></span> <?php esc_html_e('Packages & Sponsorship Tiers Editor', 'shotgun-golf-pro'); ?></h1>
            <hr class="wp-header-end">

            <?php if (!$active_id): ?>
                <div class="notice notice-warning inline" style="margin-top:20px;">
                    <p><?php esc_html_e('No active golf tournament found! Please create a tournament first.', 'shotgun-golf-pro'); ?> 
                       <a href="<?php echo esc_url(admin_url('post-new.php?post_type=golf_event')); ?>" class="button button-primary"><?php esc_html_e('Create Tournament', 'shotgun-golf-pro'); ?></a>
                    </p>
                </div>
            <?php else: ?>
                <div class="wp-golf-header-card">
                    <div class="wp-golf-event-info">
                        <h2><?php echo esc_html($event->post_title); ?></h2>
                        <p class="wp-golf-meta-p">
                            <strong><?php esc_html_e('Pricing Status:', 'shotgun-golf-pro'); ?></strong> 
                            <?php if ($is_customized): ?>
                                <span class="badge" style="background:#123e25; color:#ffd700;"><?php esc_html_e('CUSTOM TOURNAMENT PRICING ACTIVE', 'shotgun-golf-pro'); ?></span>
                            <?php else: ?>
                                <span class="badge" style="background:#64748b; color:#fff;"><?php esc_html_e('DEFAULT STANDARD TIERS ACTIVE', 'shotgun-golf-pro'); ?></span>
                            <?php endif; ?>
                            &nbsp;|&nbsp;
                            <strong><?php esc_html_e('Total Packages:', 'shotgun-golf-pro'); ?></strong> <?php echo count($packages); ?>
                        </p>
                    </div>
                    <div class="wp-golf-header-actions">
                        <a href="<?php echo esc_url($public_url); ?>" target="_blank" class="button button-primary"><span class="dashicons dashicons-external" style="margin-top:4px;"></span> <?php esc_html_e('View Public Page', 'shotgun-golf-pro'); ?></a>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=shotgun-pro')); ?>" class="button button-secondary"><span class="dashicons dashicons-arrow-left-alt" style="margin-top:4px;"></span> <?php esc_html_e('Operations Center', 'shotgun-golf-pro'); ?></a>
                    </div>
                </div>

                <p class="description" style="font-size:14px; margin-bottom:20px;">
                    <?php esc_html_e('Customize tier names, prices, included foursomes, golfers, mulligans, raffle tickets, and feature bullet points. Corporate sponsorship tiers automatically prompt for company name, website link, and vector sponsor logo during checkout.', 'shotgun-golf-pro'); ?>
                </p>

                <!-- Packages Form -->
                <form method="post" action="" id="golfPackagesForm">
                    <?php wp_nonce_field('golf_save_packages_nonce'); ?>
                    <input type="hidden" name="action" value="golf_save_packages">
                    <input type="hidden" name="event_id" value="<?php echo esc_attr($active_id); ?>">

                    <div class="wp-golf-pkg-list" id="golfPkgList">
                        <?php 
                        $pkg_index = 0;
                        foreach ($packages as $pkg_id => $pkg): 
                            $features_str = !empty($pkg['features']) && is_array($pkg['features']) ? implode("\n", $pkg['features']) : '';
                            $is_spon = !empty($pkg['is_sponsor']);
                        ?>
                            <div class="wp-golf-pkg-card <?php echo $is_spon ? 'is-sponsor-tier' : ''; ?>" data-index="<?php echo (int) $pkg_index; ?>">
                                <div class="wp-golf-pkg-header">
                                    <div class="wp-golf-pkg-title-area">
                                        <span class="dashicons <?php echo $is_spon ? 'dashicons-star-filled' : 'dashicons-groups'; ?>" style="color:<?php echo $is_spon ? '#c99738' : '#123e25'; ?>; font-size:22px;"></span>
                                        <h3><?php echo esc_html($pkg['name']); ?></h3>
                                        <span class="badge" style="background:#f1f5f9; color:#334155; font-size:12px; font-weight:600;">$<?php echo number_format($pkg['price'], 2); ?></span>
                                        <?php if ($is_spon): ?>
                                            <span class="badge badge-title" style="font-size:10px;"><?php esc_html_e('Corporate Sponsor', 'shotgun-golf-pro'); ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-foursome" style="font-size:10px;"><?php esc_html_e('Player Entry', 'shotgun-golf-pro'); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div style="display:flex; align-items:center; gap:6px;">
                                        <button type="button" class="button button-small" onclick="if(window.sgpMoveCard) window.sgpMoveCard(this, 'up');" title="<?php esc_attr_e('Move Tier Up', 'shotgun-golf-pro'); ?>" style="min-height:28px; padding:0 8px; line-height:26px;">
                                            <span class="dashicons dashicons-arrow-up-alt2" style="font-size:15px; width:15px; height:15px; vertical-align:middle;"></span>
                                        </button>
                                        <button type="button" class="button button-small" onclick="if(window.sgpMoveCard) window.sgpMoveCard(this, 'down');" title="<?php esc_attr_e('Move Tier Down', 'shotgun-golf-pro'); ?>" style="min-height:28px; padding:0 8px; line-height:26px;">
                                            <span class="dashicons dashicons-arrow-down-alt2" style="font-size:15px; width:15px; height:15px; vertical-align:middle;"></span>
                                        </button>
                                        <button type="button" class="wp-golf-del-btn" onclick="if(confirm('<?php esc_html_e('Remove this package tier?', 'shotgun-golf-pro'); ?>')) { this.closest('.wp-golf-pkg-card').remove(); if(window.sgpReindexBuilderLists) window.sgpReindexBuilderLists(); }">
                                            <span class="dashicons dashicons-trash" style="font-size:14px; margin-top:2px;"></span> <?php esc_html_e('Delete Tier', 'shotgun-golf-pro'); ?>
                                        </button>
                                    </div>
                                </div>

                                <div class="wp-golf-pkg-grid-fields">
                                    <div class="wp-golf-field-box">
                                        <label><?php esc_html_e('Package Key / Slug', 'shotgun-golf-pro'); ?></label>
                                        <input type="text" name="packages[<?php echo (int) $pkg_index; ?>][id]" value="<?php echo esc_attr($pkg_id); ?>" required>
                                    </div>

                                    <div class="wp-golf-field-box" style="grid-column: span 2;">
                                        <label><?php esc_html_e('Display Title', 'shotgun-golf-pro'); ?></label>
                                        <input type="text" name="packages[<?php echo (int) $pkg_index; ?>][name]" value="<?php echo esc_attr($pkg['name']); ?>" required>
                                    </div>

                                    <div class="wp-golf-field-box">
                                        <label><?php esc_html_e('Price ($ USD)', 'shotgun-golf-pro'); ?></label>
                                        <input type="number" step="0.01" name="packages[<?php echo (int) $pkg_index; ?>][price]" value="<?php echo esc_attr($pkg['price']); ?>" required>
                                    </div>

                                    <div class="wp-golf-field-box">
                                        <label><?php esc_html_e('Promotional Badge', 'shotgun-golf-pro'); ?></label>
                                        <input type="text" name="packages[<?php echo (int) $pkg_index; ?>][badge]" value="<?php echo esc_attr($pkg['badge'] ?? ''); ?>" placeholder="e.g. Premier, VIP, Popular">
                                    </div>

                                    <div class="wp-golf-field-box">
                                        <label><?php esc_html_e('Included Foursomes', 'shotgun-golf-pro'); ?></label>
                                        <input type="number" min="0" name="packages[<?php echo (int) $pkg_index; ?>][foursomes]" value="<?php echo esc_attr($pkg['foursomes'] ?? 0); ?>">
                                    </div>

                                    <div class="wp-golf-field-box">
                                        <label><?php esc_html_e('Included Golfers', 'shotgun-golf-pro'); ?></label>
                                        <input type="number" min="0" name="packages[<?php echo (int) $pkg_index; ?>][players]" value="<?php echo esc_attr($pkg['players'] ?? 0); ?>">
                                    </div>

                                    <div class="wp-golf-field-box">
                                        <label><?php esc_html_e('Included Mulligans', 'shotgun-golf-pro'); ?></label>
                                        <input type="number" min="0" name="packages[<?php echo (int) $pkg_index; ?>][mulligans]" value="<?php echo esc_attr($pkg['mulligans'] ?? 0); ?>">
                                    </div>

                                    <div class="wp-golf-field-box">
                                        <label><?php esc_html_e('Included Raffle Tickets', 'shotgun-golf-pro'); ?></label>
                                        <input type="number" min="0" name="packages[<?php echo (int) $pkg_index; ?>][raffle_tickets]" value="<?php echo esc_attr($pkg['raffle_tickets'] ?? 0); ?>">
                                    </div>

                                    <div class="wp-golf-field-box">
                                        <label><?php esc_html_e('Tier Spot Limit (0 = Unlimited)', 'shotgun-golf-pro'); ?></label>
                                        <input type="number" min="0" max="500" name="packages[<?php echo (int) $pkg_index; ?>][max_qty]" value="<?php echo esc_attr($pkg['max_qty'] ?? 0); ?>" title="<?php esc_attr_e('Set a limit (e.g. 1 or 2 for Title Sponsor, 18 for Hole Sponsors) or 0 for unlimited', 'shotgun-golf-pro'); ?>">
                                    </div>

                                    <div class="wp-golf-field-box wp-golf-field-full">
                                        <label style="display:flex; align-items:center; gap:8px; cursor:pointer; text-transform:none; font-size:14px; font-weight:600; color:#123e25;">
                                            <input type="checkbox" name="packages[<?php echo (int) $pkg_index; ?>][is_sponsor]" value="1" <?php checked($is_spon); ?>>
                                            <strong><?php esc_html_e('Corporate Sponsorship Tier', 'shotgun-golf-pro'); ?></strong> — <?php esc_html_e('Requires Company Name, Website URL, and Vector Logo upload at checkout. Also displays sponsor in the website partners showcase.', 'shotgun-golf-pro'); ?>
                                        </label>
                                    </div>

                                    <div class="wp-golf-field-box wp-golf-field-full">
                                        <label><?php esc_html_e('Short Summary Description (Card Subtitle)', 'shotgun-golf-pro'); ?></label>
                                        <textarea name="packages[<?php echo (int) $pkg_index; ?>][description]" rows="2"><?php echo esc_textarea($pkg['description'] ?? ''); ?></textarea>
                                    </div>

                                    <div class="wp-golf-field-box wp-golf-field-full">
                                        <label><?php esc_html_e('Feature Inclusions (One bullet per line — shown with checkmarks)', 'shotgun-golf-pro'); ?></label>
                                        <textarea name="packages[<?php echo (int) $pkg_index; ?>][features_raw]" rows="4" style="font-family:monospace;"><?php echo esc_textarea($features_str); ?></textarea>
                                    </div>
                                </div>
                            </div>
                        <?php 
                            $pkg_index++;
                        endforeach; 
                        ?>
                    </div>

                    <!-- Add New Tier Button -->
                    <div style="margin-bottom:32px;">
                        <button type="button" class="button button-secondary" id="btnAddPackageTier">
                            <span class="dashicons dashicons-plus-alt" style="margin-top:3px;"></span> <?php esc_html_e('Add New Custom Package Tier', 'shotgun-golf-pro'); ?>
                        </button>
                    </div>

                    <!-- Custom Add-Ons, Contests & Perks Builder -->
                    <div id="golfAddonsSection" style="background:#ffffff; border:1px solid #cbd5e1; border-top:4px solid #123e25; border-radius:10px; padding:20px 24px; margin-bottom:24px; box-shadow:0 2px 6px rgba(15,23,42,0.04);">
                        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:14px; padding-bottom:12px; border-bottom:1px solid #e2e8f0;">
                            <div>
                                <h2 style="margin:0; font-size:18px; color:#0f172a; display:flex; align-items:center; gap:8px;">
                                    <span class="dashicons dashicons-tickets-alt" style="color:#c99738;"></span>
                                    <?php esc_html_e('Tournament Add-Ons, Contests & Perks Builder', 'shotgun-golf-pro'); ?>
                                </h2>
                                <p class="description" style="margin:4px 0 0;">
                                    <?php esc_html_e('Configure standalone Perks & Add-Ons offered during checkout (e.g. Mulligans, 50/50 Raffles, Putting Contests, Mega Raffles, T-Shirts, or Extra Banquet Dinner Tickets).', 'shotgun-golf-pro'); ?>
                                </p>
                            </div>
                            <button type="button" class="button button-secondary" id="btnAddCustomAddon" onclick="if(window.sgpAddCustomAddon) window.sgpAddCustomAddon();">
                                <span class="dashicons dashicons-plus-alt" style="margin-top:3px;"></span> <?php esc_html_e('Add Custom Add-On / Contest', 'shotgun-golf-pro'); ?>
                            </button>
                        </div>

                        <div id="golfAddonsList" class="wp-golf-pkg-list">
                            <?php
                            $addon_index = 0;
                            foreach ($addons as $addon) :
                                $a_id      = $addon['id'] ?? ('addon_' . $addon_index);
                                $a_title   = $addon['title'] ?? '';
                                $a_desc    = $addon['description'] ?? '';
                                $a_price   = floatval($addon['price'] ?? 10.00);
                                $a_type    = ($addon['type'] ?? 'counter') === 'checkbox' ? 'checkbox' : 'counter';
                                $a_max     = absint($addon['max_qty'] ?? 16);
                                $a_tracks  = $addon['tracks'] ?? 'custom';
                                $a_units   = max(1, absint($addon['units_credited'] ?? 1));
                                $a_enabled = !isset($addon['enabled']) || !empty($addon['enabled']);
                                ?>
                                <div class="wp-golf-pkg-card wp-golf-addon-card" data-addon-index="<?php echo (int) $addon_index; ?>" style="margin-bottom:14px; padding:16px;">
                                    <div class="wp-golf-pkg-header" style="margin-bottom:12px; padding-bottom:10px;">
                                        <div class="wp-golf-pkg-title-area">
                                            <span class="dashicons dashicons-plus-alt2" style="color:#123e25; font-size:20px;"></span>
                                            <h3 style="margin:0; font-size:15px;"><?php echo esc_html($a_title); ?></h3>
                                            <span class="badge" style="background:#fef3c7; color:#78350f; border:1px solid #c99738; font-size:12px; font-weight:700;">$<?php echo esc_html(number_format($a_price, 2)); ?></span>
                                            <label style="margin-left:10px; font-size:12px; font-weight:600; color:#123e25; display:inline-flex; align-items:center; gap:5px; cursor:pointer;">
                                                <input type="checkbox" name="addons[<?php echo (int) $addon_index; ?>][enabled]" value="1" <?php checked($a_enabled, true); ?>>
                                                <?php esc_html_e('Active in Checkout', 'shotgun-golf-pro'); ?>
                                            </label>
                                        </div>
                                        <div style="display:flex; align-items:center; gap:6px;">
                                            <button type="button" class="button button-small" onclick="if(window.sgpMoveCard) window.sgpMoveCard(this, 'up');" title="<?php esc_attr_e('Move Add-On Up', 'shotgun-golf-pro'); ?>" style="min-height:28px; padding:0 8px; line-height:26px;">
                                                <span class="dashicons dashicons-arrow-up-alt2" style="font-size:15px; width:15px; height:15px; vertical-align:middle;"></span>
                                            </button>
                                            <button type="button" class="button button-small" onclick="if(window.sgpMoveCard) window.sgpMoveCard(this, 'down');" title="<?php esc_attr_e('Move Add-On Down', 'shotgun-golf-pro'); ?>" style="min-height:28px; padding:0 8px; line-height:26px;">
                                                <span class="dashicons dashicons-arrow-down-alt2" style="font-size:15px; width:15px; height:15px; vertical-align:middle;"></span>
                                            </button>
                                            <button type="button" class="wp-golf-del-btn" onclick="if(confirm('<?php esc_attr_e('Remove this add-on offering?', 'shotgun-golf-pro'); ?>')) { this.closest('.wp-golf-addon-card').remove(); if(window.sgpReindexBuilderLists) window.sgpReindexBuilderLists(); }">
                                                <span class="dashicons dashicons-trash" style="font-size:14px; margin-top:2px;"></span> <?php esc_html_e('Remove', 'shotgun-golf-pro'); ?>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="wp-golf-pkg-grid-fields">
                                        <div class="wp-golf-field-box">
                                            <label><?php esc_html_e('Add-On ID / Slug', 'shotgun-golf-pro'); ?></label>
                                            <input type="text" name="addons[<?php echo (int) $addon_index; ?>][id]" value="<?php echo esc_attr($a_id); ?>" required>
                                        </div>

                                        <div class="wp-golf-field-box" style="grid-column: span 2;">
                                            <label><?php esc_html_e('Display Title', 'shotgun-golf-pro'); ?></label>
                                            <input type="text" name="addons[<?php echo (int) $addon_index; ?>][title]" value="<?php echo esc_attr($a_title); ?>" placeholder="<?php esc_attr_e('e.g. Putting Contest Entry or Commemorative T-Shirt', 'shotgun-golf-pro'); ?>" required>
                                        </div>

                                        <div class="wp-golf-field-box">
                                            <label><?php esc_html_e('Price ($ USD)', 'shotgun-golf-pro'); ?></label>
                                            <input type="number" step="0.01" min="0" name="addons[<?php echo (int) $addon_index; ?>][price]" value="<?php echo esc_attr(number_format($a_price, 2, '.', '')); ?>" required>
                                        </div>

                                        <div class="wp-golf-field-box">
                                            <label><?php esc_html_e('Selector Style', 'shotgun-golf-pro'); ?></label>
                                            <select name="addons[<?php echo (int) $addon_index; ?>][type]">
                                                <option value="counter" <?php selected($a_type, 'counter'); ?>><?php esc_html_e('Quantity Counter (- / +)', 'shotgun-golf-pro'); ?></option>
                                                <option value="checkbox" <?php selected($a_type, 'checkbox'); ?>><?php esc_html_e('Single Opt-In Checkbox', 'shotgun-golf-pro'); ?></option>
                                            </select>
                                        </div>

                                        <div class="wp-golf-field-box">
                                            <label><?php esc_html_e('Max Quantity Limit', 'shotgun-golf-pro'); ?></label>
                                            <input type="number" min="1" max="200" name="addons[<?php echo (int) $addon_index; ?>][max_qty]" value="<?php echo esc_attr($a_max); ?>">
                                        </div>

                                        <div class="wp-golf-field-box">
                                            <label><?php esc_html_e('Check-In Ledger Credit', 'shotgun-golf-pro'); ?></label>
                                            <select name="addons[<?php echo (int) $addon_index; ?>][tracks]">
                                                <option value="custom" <?php selected($a_tracks, 'custom'); ?>><?php esc_html_e('Custom Item / Contest / Merch', 'shotgun-golf-pro'); ?></option>
                                                <option value="mulligans" <?php selected($a_tracks, 'mulligans'); ?>><?php esc_html_e('Credits Mulligan Count', 'shotgun-golf-pro'); ?></option>
                                                <option value="raffles" <?php selected($a_tracks, 'raffles'); ?>><?php esc_html_e('Credits Raffle Ticket Count', 'shotgun-golf-pro'); ?></option>
                                            </select>
                                        </div>

                                        <div class="wp-golf-field-box">
                                            <label><?php esc_html_e('Units Credited per Item', 'shotgun-golf-pro'); ?></label>
                                            <input type="number" min="1" max="100" name="addons[<?php echo (int) $addon_index; ?>][units_credited]" value="<?php echo esc_attr($a_units); ?>" title="<?php esc_attr_e('e.g. 5 if 1 pack = 5 raffle tickets', 'shotgun-golf-pro'); ?>">
                                        </div>

                                        <div class="wp-golf-field-box wp-golf-field-full">
                                            <label><?php esc_html_e('Subtitle / Description (Displayed below title in checkout modal)', 'shotgun-golf-pro'); ?></label>
                                            <input type="text" name="addons[<?php echo (int) $addon_index; ?>][description]" value="<?php echo esc_attr($a_desc); ?>" placeholder="<?php esc_attr_e('e.g. $25 entry fee. Winner takes home $1,000 cash prize!', 'shotgun-golf-pro'); ?>">
                                        </div>
                                    </div>
                                </div>
                                <?php
                                $addon_index++;
                            endforeach;
                            ?>
                        </div>
                        <script>
                        window.sgpReindexBuilderLists = function () {
                            var pkgList = document.getElementById('golfPkgList');
                            if (pkgList) {
                                var pkgCards = pkgList.querySelectorAll('.wp-golf-pkg-card');
                                pkgCards.forEach(function (card, idx) {
                                    card.setAttribute('data-index', idx);
                                    card.querySelectorAll('input, select, textarea').forEach(function (el) {
                                        var nm = el.getAttribute('name');
                                        if (nm && nm.indexOf('packages[') === 0) {
                                            el.setAttribute('name', nm.replace(/^packages\[\d+\]/, 'packages[' + idx + ']'));
                                        }
                                    });
                                });
                            }
                            var addonsList = document.getElementById('golfAddonsList');
                            if (addonsList) {
                                var addonCards = addonsList.querySelectorAll('.wp-golf-addon-card');
                                addonCards.forEach(function (card, idx) {
                                    card.setAttribute('data-addon-index', idx);
                                    card.querySelectorAll('input, select, textarea').forEach(function (el) {
                                        var nm = el.getAttribute('name');
                                        if (nm && nm.indexOf('addons[') === 0) {
                                            el.setAttribute('name', nm.replace(/^addons\[\d+\]/, 'addons[' + idx + ']'));
                                        }
                                    });
                                });
                            }
                        };

                        window.sgpMoveCard = function (btn, dir) {
                            var card = btn.closest('.wp-golf-pkg-card');
                            if (!card || !card.parentNode) return;
                            var parent = card.parentNode;
                            if (dir === 'up' && card.previousElementSibling) {
                                parent.insertBefore(card, card.previousElementSibling);
                            } else if (dir === 'down' && card.nextElementSibling) {
                                parent.insertBefore(card.nextElementSibling, card);
                            } else {
                                return;
                            }
                            window.sgpReindexBuilderLists();
                            card.style.transition = 'box-shadow 0.25s ease, border-color 0.25s ease';
                            card.style.borderColor = '#c99738';
                            card.style.boxShadow = '0 0 0 3px rgba(201,151,56,0.22)';
                            setTimeout(function () {
                                card.style.borderColor = '';
                                card.style.boxShadow = '';
                            }, 500);
                        };

                        window.sgpAddCustomAddon = function () {
                            var addonsList = document.getElementById('golfAddonsList');
                            if (!addonsList) return;
                            var existingCards = addonsList.querySelectorAll('.wp-golf-addon-card');
                            var maxIdx = 0;
                            existingCards.forEach(function (el) {
                                var idx = parseInt(el.getAttribute('data-addon-index') || '0', 10);
                                if (idx >= maxIdx) maxIdx = idx + 1;
                            });
                            var nextAddonIndex = Math.max(existingCards.length + 1, maxIdx);
                            var newAddonKey = 'addon_' + Date.now().toString(36);
                            var card = document.createElement('div');
                            card.className = 'wp-golf-pkg-card wp-golf-addon-card';
                            card.setAttribute('data-addon-index', nextAddonIndex);
                            card.style.marginBottom = '14px';
                            card.style.padding = '16px';
                            card.innerHTML = '' +
                                '<div class="wp-golf-pkg-header" style="margin-bottom:12px; padding-bottom:10px;">' +
                                    '<div class="wp-golf-pkg-title-area">' +
                                        '<span class="dashicons dashicons-plus-alt2" style="color:#123e25; font-size:20px;"></span>' +
                                        '<h3 style="margin:0; font-size:15px;">New Custom Add-On</h3>' +
                                        '<span class="badge" style="background:#fef3c7; color:#78350f; border:1px solid #c99738; font-size:12px; font-weight:700;">$25.00</span>' +
                                        '<label style="margin-left:10px; font-size:12px; font-weight:600; color:#123e25; display:inline-flex; align-items:center; gap:5px; cursor:pointer;">' +
                                            '<input type="checkbox" name="addons[' + nextAddonIndex + '][enabled]" value="1" checked>' +
                                            'Active in Checkout' +
                                        '</label>' +
                                    '</div>' +
                                    '<div style="display:flex; align-items:center; gap:6px;">' +
                                        '<button type="button" class="button button-small" onclick="if(window.sgpMoveCard) window.sgpMoveCard(this, \'up\');" title="Move Add-On Up" style="min-height:28px; padding:0 8px; line-height:26px;">' +
                                            '<span class="dashicons dashicons-arrow-up-alt2" style="font-size:15px; width:15px; height:15px; vertical-align:middle;"></span>' +
                                        '</button>' +
                                        '<button type="button" class="button button-small" onclick="if(window.sgpMoveCard) window.sgpMoveCard(this, \'down\');" title="Move Add-On Down" style="min-height:28px; padding:0 8px; line-height:26px;">' +
                                            '<span class="dashicons dashicons-arrow-down-alt2" style="font-size:15px; width:15px; height:15px; vertical-align:middle;"></span>' +
                                        '</button>' +
                                        '<button type="button" class="wp-golf-del-btn" onclick="this.closest(\'.wp-golf-addon-card\').remove(); if(window.sgpReindexBuilderLists) window.sgpReindexBuilderLists();">' +
                                            '<span class="dashicons dashicons-trash" style="font-size:14px; margin-top:2px;"></span> Remove' +
                                        '</button>' +
                                    '</div>' +
                                '</div>' +
                                '<div class="wp-golf-pkg-grid-fields">' +
                                    '<div class="wp-golf-field-box">' +
                                        '<label>Add-On ID / Slug</label>' +
                                        '<input type="text" name="addons[' + nextAddonIndex + '][id]" value="' + newAddonKey + '" required>' +
                                    '</div>' +
                                    '<div class="wp-golf-field-box" style="grid-column: span 2;">' +
                                        '<label>Display Title</label>' +
                                        '<input type="text" name="addons[' + nextAddonIndex + '][title]" value="Putting Contest Entry" required>' +
                                    '</div>' +
                                    '<div class="wp-golf-field-box">' +
                                        '<label>Price ($ USD)</label>' +
                                        '<input type="number" step="0.01" min="0" name="addons[' + nextAddonIndex + '][price]" value="25.00" required>' +
                                    '</div>' +
                                    '<div class="wp-golf-field-box">' +
                                        '<label>Selector Style</label>' +
                                        '<select name="addons[' + nextAddonIndex + '][type]">' +
                                            '<option value="counter" selected>Quantity Counter (- / +)</option>' +
                                            '<option value="checkbox">Single Opt-In Checkbox</option>' +
                                        '</select>' +
                                    '</div>' +
                                    '<div class="wp-golf-field-box">' +
                                        '<label>Max Quantity Limit</label>' +
                                        '<input type="number" min="1" max="200" name="addons[' + nextAddonIndex + '][max_qty]" value="10">' +
                                    '</div>' +
                                    '<div class="wp-golf-field-box">' +
                                        '<label>Check-In Ledger Credit</label>' +
                                        '<select name="addons[' + nextAddonIndex + '][tracks]">' +
                                            '<option value="custom" selected>Custom Item / Contest / Merch</option>' +
                                            '<option value="mulligans">Credits Mulligan Count</option>' +
                                            '<option value="raffles">Credits Raffle Ticket Count</option>' +
                                        '</select>' +
                                    '</div>' +
                                    '<div class="wp-golf-field-box">' +
                                        '<label>Units Credited per Item</label>' +
                                        '<input type="number" min="1" max="100" name="addons[' + nextAddonIndex + '][units_credited]" value="1">' +
                                    '</div>' +
                                    '<div class="wp-golf-field-box wp-golf-field-full">' +
                                        '<label>Subtitle / Description (Displayed below title in checkout modal)</label>' +
                                        '<input type="text" name="addons[' + nextAddonIndex + '][description]" value="$25 entry fee per golfer. Winner takes home the prize pot!">' +
                                    '</div>' +
                                '</div>';
                            addonsList.appendChild(card);
                            window.sgpReindexBuilderLists();
                            card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                        };
                        </script>
                    </div>

                    <!-- Bottom Actions Bar -->
                    <div class="wp-golf-btn-bar">
                        <div>
                            <button type="submit" class="button button-primary button-large">
                                <span class="dashicons dashicons-saved" style="margin-top:3px;"></span> <?php esc_html_e('Save Packages & Pricing', 'shotgun-golf-pro'); ?>
                            </button>
                            <a href="<?php echo esc_url($public_url); ?>" target="_blank" class="button button-secondary button-large" style="margin-left:10px;">
                                <span class="dashicons dashicons-external" style="margin-top:3px;"></span> <?php esc_html_e('View Public Page', 'shotgun-golf-pro'); ?>
                            </a>
                        </div>
                        <div>
                            <button type="submit" name="action" value="golf_reset_packages" class="button button-link-delete" onclick="return confirm('<?php esc_html_e('Are you sure you want to revert all packages to factory defaults (Title $3,000, Gold $750, Silver $600, Bronze $500, Team $400, Individual $100)? Any custom edits will be replaced.', 'shotgun-golf-pro'); ?>');">
                                <?php esc_html_e('Reset to Factory Defaults', 'shotgun-golf-pro'); ?>
                            </button>
                        </div>
                    </div>
                </form>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Render Morning Check-In & Roster Screen
     */
    public static function render_roster_checkin_page(): void {
        $active_id    = WP_Charity_Golf_CPT::get_active_event_id();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin tab parameter.
        $current_tab  = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'teams';
        $packages     = WP_Charity_Golf_CPT::get_event_packages($active_id);
        $all_regs     = get_posts([
            'post_type'      => 'golf_registration',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            'meta_query'     => [
                [
                    'key'     => '_golf_event_id',
                    'value'   => $active_id,
                    'compare' => '=',
                ],
            ],
            'orderby'        => 'date',
            'order'          => 'ASC',
        ]);

        $active_teams = [];
        $waitlist_regs = [];
        foreach ($all_regs as $r) {
            if ((bool) get_post_meta($r->ID, '_golf_is_waitlist', true)) {
                $waitlist_regs[] = $r;
            } else {
                $active_teams[] = $r;
            }
        }
        $unpaired_regs = WP_Charity_Golf_CPT::get_unpaired_registrations($active_id);
        ?>
        <div class="wrap wp-golf-admin-wrap">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:12px;">
                <h1 style="margin:0;"><span class="dashicons dashicons-clipboard"></span> <?php esc_html_e('Tournament Roster & Check-In Desk', 'shotgun-golf-pro'); ?></h1>
                <a href="<?php echo esc_url(WP_Charity_Golf_CPT::get_frontend_dashboard_url()); ?>" target="_blank" class="button button-primary" style="background:#123e25; border-color:#0d2c1a;"><span class="dashicons dashicons-tablet" style="margin-top:4px;"></span> <?php esc_html_e('Launch Frontend Operations Kiosk', 'shotgun-golf-pro'); ?></a>
            </div>
            <p><?php esc_html_e('Manage tournament attendees, pair solo golfers into house foursomes, and process the official standby waitlist queue.', 'shotgun-golf-pro'); ?></p>

            <!-- Navigation Tabs -->
            <h2 class="nav-tab-wrapper" style="margin-bottom:18px;">
                <a href="<?php echo esc_url(admin_url('admin.php?page=golf-roster-checkin&tab=teams')); ?>" class="nav-tab <?php echo $current_tab === 'teams' ? 'nav-tab-active' : ''; ?>">
                    <span class="dashicons dashicons-groups" style="margin-top:3px;"></span> <?php esc_html_e('Active Teams & Golfers', 'shotgun-golf-pro'); ?> (<?php echo count($active_teams); ?>)
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=golf-roster-checkin&tab=unpaired')); ?>" class="nav-tab <?php echo $current_tab === 'unpaired' ? 'nav-tab-active' : ''; ?>">
                    <span class="dashicons dashicons-randomize" style="margin-top:3px;"></span> <?php esc_html_e('Solo & Unpaired Pairing Engine', 'shotgun-golf-pro'); ?> (<?php echo count($unpaired_regs); ?>)
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=golf-roster-checkin&tab=waitlist')); ?>" class="nav-tab <?php echo $current_tab === 'waitlist' ? 'nav-tab-active' : ''; ?>">
                    <span class="dashicons dashicons-clock" style="margin-top:3px;"></span> <?php esc_html_e('Standby Waitlist Queue', 'shotgun-golf-pro'); ?> (<?php echo count($waitlist_regs); ?>)
                </a>
            </h2>

            <?php if ($current_tab === 'teams'): ?>
                <!-- TAB 1: ALL ACTIVE TEAMS -->
                <?php 
                $incomplete_rosters = WP_Charity_Golf_CPT::get_incomplete_rosters($active_id);
                $roster_deadline    = WP_Charity_Golf_CPT::get_roster_deadline($active_id);
                if (!empty($incomplete_rosters)): 
                ?>
                    <div class="notice notice-warning" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; padding:14px 18px; margin:16px 0 20px; border-left:4px solid #f59e0b; background:#fffbeb; border-radius:6px; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
                        <div>
                            <strong style="color:#92400e; font-size:14px; display:flex; align-items:center; gap:6px;">
                                <span class="dashicons dashicons-warning" style="color:#d97706;"></span>
                                <?php
                                /* translators: %d: count of incomplete rosters */
                                echo esc_html(sprintf(__('%d Active Teams Have Incomplete Rosters (Players Still TBD)', 'shotgun-golf-pro'), count($incomplete_rosters))); ?>
                            </strong>
                            <p style="margin:4px 0 0; font-size:12px; color:#78350f;">
                                <?php
                                $deadline_type_str = $roster_deadline['is_custom'] ? esc_html__('Custom organizer cut-off', 'shotgun-golf-pro') : esc_html__('Default 72h prior to tee-off', 'shotgun-golf-pro');
                                echo wp_kses_post(sprintf(
                                    /* translators: 1: deadline date/time string, 2: deadline type note */
                                    __('Roster submission cut-off deadline: <strong>%1$s</strong> (%2$s). Remind captains to submit playing partner names and polo shirt sizes before rosters freeze for print.', 'shotgun-golf-pro'),
                                    esc_html($roster_deadline['formatted']),
                                    $deadline_type_str
                                )); ?>
                            </p>
                        </div>
                        <div style="display:flex; gap:8px;">
                            <button type="button" id="btnSendAllRosterReminders" class="button button-primary" style="background:#b45309; border-color:#92400e; font-weight:600;">
                                <span class="dashicons dashicons-email-alt" style="margin-top:3px;"></span>
                                <?php
                                /* translators: %d: number of incomplete rosters */
                                echo esc_html(sprintf(__('Send Roster Reminders to All (%d)', 'shotgun-golf-pro'), count($incomplete_rosters))); ?>
                            </button>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="wp-golf-filter-bar" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                    <div style="display:flex; align-items:center; gap:12px;">
                        <input type="text" id="rosterSearch" placeholder="<?php esc_html_e('Search by player, team, or sponsor name...', 'shotgun-golf-pro'); ?>" class="regular-text" style="width:320px;">
                        <span class="wp-golf-filter-stats">Showing <?php echo count($active_teams); ?> Active Registrations</span>
                    </div>
                    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                        <button type="button" id="btnOpenTeeSheetBlastModal" class="button button-primary" style="background:#123e25; border-color:#0d2818;">
                            <span class="dashicons dashicons-email-alt" style="margin-top:3px;"></span>
                            <?php esc_html_e('Preview & Dispatch Tee Sheet Blast', 'shotgun-golf-pro'); ?>
                        </button>
                        <button type="button" id="btnSendAllFastpasses" class="button button-secondary">
                            <span class="dashicons dashicons-smartphone" style="margin-top:3px;"></span>
                            <?php esc_html_e('Dispatch FastPass QR Tickets to All Players', 'shotgun-golf-pro'); ?>
                        </button>
                    </div>
                </div>

                <table class="wp-list-table widefat fixed striped" id="rosterTable">
                    <thead>
                        <tr>
                            <th style="width: 50px;"><?php esc_html_e('Status', 'shotgun-golf-pro'); ?></th>
                            <th style="width: 130px;"><?php esc_html_e('Package', 'shotgun-golf-pro'); ?></th>
                            <th style="width: 180px;"><?php esc_html_e('Team / Sponsor', 'shotgun-golf-pro'); ?></th>
                            <th><?php esc_html_e('Golfers & Details (Handicap / Shirt)', 'shotgun-golf-pro'); ?></th>
                            <th style="width: 140px;"><?php esc_html_e('Payment', 'shotgun-golf-pro'); ?></th>
                            <th style="width: 75px;"><?php esc_html_e('Mulligans', 'shotgun-golf-pro'); ?></th>
                            <th style="width: 75px;"><?php esc_html_e('Hole #', 'shotgun-golf-pro'); ?></th>
                            <th style="width: 120px;"><?php esc_html_e('Action', 'shotgun-golf-pro'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($active_teams)): ?>
                            <tr><td colspan="8"><?php esc_html_e('No confirmed registrations recorded yet.', 'shotgun-golf-pro'); ?></td></tr>
                        <?php else: ?>
                            <?php foreach ($active_teams as $reg): 
                                $reg_id      = $reg->ID;
                                $pkg_id      = get_post_meta($reg_id, '_golf_package_id', true);
                                $company     = get_post_meta($reg_id, '_golf_purchaser_company', true);
                                $purchaser   = get_post_meta($reg_id, '_golf_purchaser_name', true);
                                $roster      = get_post_meta($reg_id, '_golf_roster_data', true);
                                $mulligans   = WP_Charity_Golf_CPT::get_registration_mulligans($reg_id);
                                $hole        = get_post_meta($reg_id, '_golf_starting_hole', true);
                                $checked_in  = (bool) get_post_meta($reg_id, '_golf_checked_in', true);
                                $pay_status  = get_post_meta($reg_id, '_golf_payment_status', true);
                                $pay_method  = get_post_meta($reg_id, '_golf_payment_method', true) ?: 'check';
                                $amount      = get_post_meta($reg_id, '_golf_total_amount', true);
                                $is_paid     = in_array($pay_status, ['completed', 'paid', 'succeeded'], true);
                                $group_id    = get_post_meta($reg_id, '_golf_foursome_group_id', true);
                                $group_name  = get_post_meta($reg_id, '_golf_foursome_group_name', true);
                                $cart_assign = get_post_meta($reg_id, '_golf_cart_assignment', true);
                                ?>
                                <tr class="roster-row <?php echo $checked_in ? 'row-checked-in' : ''; ?>" data-id="<?php echo esc_attr($reg_id); ?>">
                                    <td>
                                        <span class="dashicons <?php echo $checked_in ? 'dashicons-yes-alt text-success' : 'dashicons-marker text-muted'; ?>"></span>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?php echo esc_attr($pkg_id); ?>"><?php echo esc_html(strtoupper($pkg_id)); ?></span>
                                    </td>
                                    <td>
                                        <strong><?php echo esc_html(!empty($group_name) ? $group_name : (!empty($roster['team_name']) ? $roster['team_name'] : ($company ?: $purchaser))); ?></strong>
                                        <?php if (!empty($group_name)): ?>
                                            <div><span class="badge" style="background:#1e3a8a; color:#fff; font-size:10px; padding:1px 6px;"><?php esc_html_e('House Foursome', 'shotgun-golf-pro'); ?><?php echo $cart_assign ? ' (' . esc_html($cart_assign) . ')' : ''; ?></span></div>
                                        <?php elseif ($company && $purchaser): ?>
                                            <div class="text-muted" style="font-size:12px;">Cap: <?php echo esc_html($purchaser); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($roster['players']) && is_array($roster['players'])): ?>
                                            <ul class="player-sublist">
                                                 <?php foreach ($roster['players'] as $p): ?>
                                                    <li>
                                                        <strong><?php echo esc_html($p['name'] ?: 'TBD'); ?></strong> 
                                                        <?php if (!empty($p['handicap'])): ?><span class="tag-handicap">HCP: <?php echo esc_html($p['handicap']); ?></span><?php endif; ?>
                                                        <?php if (!empty($p['shirt'])): ?><span class="tag-shirt"><?php echo esc_html($p['shirt']); ?></span><?php endif; ?>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php else: ?>
                                            <em class="text-muted"><?php esc_html_e('Player roster pending submission', 'shotgun-golf-pro'); ?></em>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-payment-cell">
                                        <?php 
                                        $check_num    = get_post_meta($reg_id, '_golf_check_number', true);
                                        $receipt_sent = get_post_meta($reg_id, '_golf_receipt_sent_at', true);
                                        ?>
                                        <?php if ($pay_method === 'check'): ?>
                                            <div style="display:flex; flex-direction:column; gap:4px;">
                                                <?php if ($is_paid): ?>
                                                    <?php
                                                    /* translators: %s: check number */
                                                    $check_text = $check_num ? sprintf(__('Check #%s Paid', 'shotgun-golf-pro'), esc_html($check_num)) : esc_html__('Check Paid', 'shotgun-golf-pro');
                                                    ?>
                                                    <span class="badge badge-payment-status" style="background:#dcfce7; color:#166534; font-weight:600; padding:3px 6px; border-radius:4px; font-size:11px; display:inline-block;">✓ <?php echo esc_html($check_text); ?> ($<?php echo esc_html(number_format((float)$amount, 2)); ?>)</span>
                                                    <div style="display:flex; gap:6px; align-items:center;">
                                                        <button type="button" class="button button-small btn-toggle-payment" data-id="<?php echo esc_attr($reg_id); ?>" data-paid="1" style="font-size:10px; padding:0 4px; height:20px; line-height:18px;">
                                                            <?php esc_html_e('Mark Unpaid', 'shotgun-golf-pro'); ?>
                                                        </button>
                                                        <a href="javascript:void(0);" class="btn-resend-tax-receipt" data-id="<?php echo esc_attr($reg_id); ?>" style="font-size:10px; color:#166534; text-decoration:underline;" title="<?php esc_attr_e('Email official 501(c)(3) tax receipt & roster link to purchaser', 'shotgun-golf-pro'); ?>">
                                                            ✉ <?php esc_html_e('Receipt', 'shotgun-golf-pro'); ?>
                                                        </a>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="badge badge-payment-status" style="background:#fef3c7; color:#92400e; font-weight:700; padding:3px 6px; border-radius:4px; font-size:11px; display:inline-block;">⏳ <?php esc_html_e('Check Due', 'shotgun-golf-pro'); ?> ($<?php echo esc_html(number_format((float)$amount, 2)); ?>)</span>
                                                    <button type="button" class="button button-small button-primary btn-toggle-payment" data-id="<?php echo esc_attr($reg_id); ?>" data-paid="0" style="font-size:10px; padding:0 6px; height:22px; line-height:20px; background:#166534; border-color:#166534;">
                                                        <?php esc_html_e('Received Check', 'shotgun-golf-pro'); ?>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        <?php elseif ($pay_method === 'paypal'): ?>
                                            <div style="display:flex; flex-direction:column; gap:4px;">
                                                <span class="badge" style="background:#e0f2fe; color:#0369a1; font-weight:600; padding:3px 6px; border-radius:4px; font-size:11px; display:inline-block;">
                                                    PayPal ($<?php echo esc_html(number_format((float)$amount, 2)); ?>)
                                                </span>
                                                <a href="javascript:void(0);" class="btn-resend-tax-receipt" data-id="<?php echo esc_attr($reg_id); ?>" style="font-size:10px; color:#0369a1; text-decoration:underline;" title="<?php esc_attr_e('Email official 501(c)(3) tax receipt to purchaser', 'shotgun-golf-pro'); ?>">
                                                    ✉ <?php esc_html_e('Resend Tax Receipt', 'shotgun-golf-pro'); ?>
                                                </a>
                                            </div>
                                        <?php else: ?>
                                            <div style="display:flex; flex-direction:column; gap:4px;">
                                                <span class="badge" style="background:#dcfce7; color:#166534; font-weight:600; padding:3px 6px; border-radius:4px; font-size:11px; display:inline-block;">
                                                    Stripe ($<?php echo esc_html(number_format((float)$amount, 2)); ?>)
                                                </span>
                                                <a href="javascript:void(0);" class="btn-resend-tax-receipt" data-id="<?php echo esc_attr($reg_id); ?>" style="font-size:10px; color:#166534; text-decoration:underline;" title="<?php esc_attr_e('Email official 501(c)(3) tax receipt to purchaser', 'shotgun-golf-pro'); ?>">
                                                    ✉ <?php esc_html_e('Resend Tax Receipt', 'shotgun-golf-pro'); ?>
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong><?php echo esc_html((int)$mulligans); ?></strong>
                                    </td>
                                    <td>
                                        <?php $tee_sent_at = get_post_meta($reg_id, '_golf_tee_sheet_sent_at', true); ?>
                                        <input type="text" class="starting-hole-input" value="<?php echo esc_attr($hole); ?>" placeholder="1A" style="width:60px;" data-id="<?php echo esc_attr($reg_id); ?>">
                                        <span class="sgp-tee-sheet-status" data-id="<?php echo esc_attr($reg_id); ?>" style="display:block; margin-top:4px; font-size:10px; font-weight:<?php echo $tee_sent_at ? '700' : '500'; ?>; color:<?php echo $tee_sent_at ? '#15803d' : '#64748b'; ?>;" title="<?php echo $tee_sent_at ? esc_attr($tee_sent_at) : ''; ?>">
                                            <?php
                                            if ($tee_sent_at) {
                                                echo '&#10003; ' . esc_html__('Tee Sheet Sent', 'shotgun-golf-pro') . ' (' . esc_html(date_i18n('M j', strtotime($tee_sent_at))) . ')';
                                            } else {
                                                esc_html_e('Not Sent', 'shotgun-golf-pro');
                                            }
                                            ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div style="display:flex; flex-direction:column; gap:4px;">
                                            <button type="button" class="button btn-toggle-checkin <?php echo $checked_in ? 'button-secondary' : 'button-primary'; ?>" data-id="<?php echo esc_attr($reg_id); ?>" data-checked="<?php echo $checked_in ? '1' : '0'; ?>">
                                                <?php echo $checked_in ? esc_html__('Checked In', 'shotgun-golf-pro') : esc_html__('Check In', 'shotgun-golf-pro'); ?>
                                            </button>
                                            <?php 
                                            $is_team_incomplete = false;
                                            if (!empty($incomplete_rosters)) {
                                                foreach ($incomplete_rosters as $inc) {
                                                    if ($inc['reg_id'] === $reg_id) {
                                                        $is_team_incomplete = true;
                                                        break;
                                                    }
                                                }
                                            }
                                            ?>
                                            <?php if ($is_team_incomplete): ?>
                                                <button type="button" class="button button-small btn-send-single-roster-reminder" data-id="<?php echo esc_attr($reg_id); ?>" style="font-size:10px; color:#b45309; border-color:#fde68a; background:#fffbeb;" title="<?php esc_attr_e('Send Roster Completion Reminder to Team Captain', 'shotgun-golf-pro'); ?>">
                                                    <span class="dashicons dashicons-email-alt" style="font-size:11px; margin-top:2px; vertical-align:middle;"></span> <?php esc_html_e('Remind Roster', 'shotgun-golf-pro'); ?>
                                                </button>
                                            <?php endif; ?>
                                            <button type="button" class="button button-small btn-send-single-fastpass" data-id="<?php echo esc_attr($reg_id); ?>" style="font-size:10px;" title="<?php esc_attr_e('Send Mobile FastPass QR Tickets to all players on this team', 'shotgun-golf-pro'); ?>">
                                                <span class="dashicons dashicons-smartphone" style="font-size:11px; margin-top:2px; vertical-align:middle;"></span> <?php esc_html_e('Send FastPass', 'shotgun-golf-pro'); ?>
                                            </button>
                                            <?php $m_link = WP_Charity_Golf_Foursome_Portal::get_magic_link($reg_id); ?>
                                            <a href="<?php echo esc_url($m_link); ?>" target="_blank" class="button button-small" style="font-size:10px; text-align:center;" title="<?php esc_attr_e('View or copy Captain Self-Service Roster Portal', 'shotgun-golf-pro'); ?>">
                                                <span class="dashicons dashicons-external" style="font-size:11px; margin-top:2px; vertical-align:middle;"></span> <?php esc_html_e('Magic Link', 'shotgun-golf-pro'); ?>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>

                <?php
                $preview_rows   = [];
                $assigned_holes = 0;
                $emailable_cnt  = 0;
                foreach ($active_teams as $t_reg) {
                    $t_id       = (int) $t_reg->ID;
                    $t_company  = get_post_meta($t_id, '_golf_purchaser_company', true);
                    $t_purch    = get_post_meta($t_id, '_golf_purchaser_name', true);
                    $t_p_email  = sanitize_email((string) get_post_meta($t_id, '_golf_purchaser_email', true));
                    $t_roster   = get_post_meta($t_id, '_golf_roster_data', true);
                    $t_group    = get_post_meta($t_id, '_golf_foursome_group_name', true);
                    $t_hole     = trim((string) get_post_meta($t_id, '_golf_starting_hole', true));
                    $t_cart     = trim((string) get_post_meta($t_id, '_golf_cart_assignment', true));
                    $t_sent_at  = get_post_meta($t_id, '_golf_tee_sheet_sent_at', true);
                    $t_players  = (is_array($t_roster) && !empty($t_roster['players']) && is_array($t_roster['players'])) ? $t_roster['players'] : [];

                    if ($t_hole !== '') {
                        $assigned_holes++;
                    }
                    $valid_p_emails = 0;
                    foreach ($t_players as $p_idx => $p_row) {
                        $pe = sanitize_email((string) ($p_row['email'] ?? ''));
                        if (empty($pe) && $p_idx === 0) {
                            $pe = $t_p_email;
                        }
                        if (!empty($pe) && is_email($pe)) {
                            $valid_p_emails++;
                        }
                    }
                    if (empty($t_players) && !empty($t_p_email) && is_email($t_p_email)) {
                        $valid_p_emails = 1;
                    }
                    $emailable_cnt += $valid_p_emails;

                    $t_label = !empty($t_group) ? $t_group : (!empty($t_roster['team_name']) ? $t_roster['team_name'] : ($t_company ?: $t_purch));
                    $t_cart_label = $t_cart !== '' ? $t_cart : (count($t_players) > 2 ? __('Cart A & Cart B', 'shotgun-golf-pro') : __('Cart A', 'shotgun-golf-pro'));
                    $preview_rows[] = [
                        'id'         => $t_id,
                        'team'       => $t_label ?: ('#' . $t_id),
                        'hole'       => $t_hole,
                        'cart'       => $t_cart_label,
                        'emails'     => $valid_p_emails,
                        'sent_at'    => $t_sent_at,
                    ];
                }
                ?>
                <!-- Tee Sheet Dispatch Preview Modal (Issue #11) -->
                <div id="sgpTeeSheetPreviewModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.65); z-index:100000; align-items:center; justify-content:center; padding:20px;">
                    <div style="background:#ffffff; border-radius:10px; max-width:860px; width:100%; max-height:85vh; display:flex; flex-direction:column; box-shadow:0 20px 50px rgba(0,0,0,0.28); overflow:hidden;">
                        <div style="background:#123e25; color:#ffffff; padding:16px 22px; display:flex; justify-content:space-between; align-items:center; border-bottom:3px solid #c99738;">
                            <div>
                                <h2 style="margin:0; font-size:17px; color:#ffffff;"><?php esc_html_e('Starting Hole & Morning Tee Sheet Dispatch Preview', 'shotgun-golf-pro'); ?></h2>
                                <p style="margin:3px 0 0; font-size:12px; color:#dcfce7;">
                                    <?php esc_html_e('Includes Starting Hole, Cart Assignment & Partner, Morning Schedule, QR FastPass & 1-Click Live Mobile Scorecard Link.', 'shotgun-golf-pro'); ?>
                                </p>
                            </div>
                            <button type="button" class="sgp-close-tee-sheet-modal" style="background:transparent; border:0; color:#ffffff; font-size:22px; line-height:1; cursor:pointer; padding:4px 8px;" aria-label="<?php esc_attr_e('Close', 'shotgun-golf-pro'); ?>">&times;</button>
                        </div>
                        <div style="padding:14px 22px; background:#f8fafc; border-bottom:1px solid #e2e8f0; display:flex; gap:18px; flex-wrap:wrap; font-size:13px;">
                            <span><strong><?php echo esc_html(count($preview_rows)); ?></strong> <?php esc_html_e('Active Teams', 'shotgun-golf-pro'); ?></span>
                            <span><strong><?php echo esc_html($assigned_holes); ?></strong> / <?php echo esc_html(count($preview_rows)); ?> <?php esc_html_e('Starting Holes Assigned', 'shotgun-golf-pro'); ?></span>
                            <span><strong><?php echo esc_html($emailable_cnt); ?></strong> <?php esc_html_e('Players With Emails On File', 'shotgun-golf-pro'); ?></span>
                        </div>
                        <div style="padding:16px 22px; overflow-y:auto; flex:1;">
                            <table class="wp-list-table widefat fixed striped">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e('Team / Captain', 'shotgun-golf-pro'); ?></th>
                                        <th style="width:110px;"><?php esc_html_e('Starting Hole', 'shotgun-golf-pro'); ?></th>
                                        <th style="width:150px;"><?php esc_html_e('Cart Staging', 'shotgun-golf-pro'); ?></th>
                                        <th style="width:90px;"><?php esc_html_e('Emails', 'shotgun-golf-pro'); ?></th>
                                        <th style="width:130px;"><?php esc_html_e('Delivery Status', 'shotgun-golf-pro'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($preview_rows)): ?>
                                        <tr><td colspan="5"><?php esc_html_e('No confirmed teams ready for dispatch.', 'shotgun-golf-pro'); ?></td></tr>
                                    <?php else: ?>
                                        <?php foreach ($preview_rows as $pr): ?>
                                            <tr>
                                                <td><strong><?php echo esc_html($pr['team']); ?></strong></td>
                                                <td>
                                                    <?php if ($pr['hole'] !== ''): ?>
                                                        <span style="display:inline-block; background:#dcfce7; color:#166534; font-weight:700; padding:2px 8px; border-radius:4px; font-size:12px;"><?php echo esc_html($pr['hole']); ?></span>
                                                    <?php else: ?>
                                                        <span style="color:#b45309; font-size:11px;"><?php esc_html_e('At Check-In', 'shotgun-golf-pro'); ?></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo esc_html($pr['cart']); ?></td>
                                                <td><?php echo esc_html($pr['emails']); ?></td>
                                                <td>
                                                    <?php if (!empty($pr['sent_at'])): ?>
                                                        <span style="color:#15803d; font-weight:700; font-size:11px;">&#10003; <?php echo esc_html(date_i18n('M j, g:ia', strtotime($pr['sent_at']))); ?></span>
                                                    <?php else: ?>
                                                        <span style="color:#64748b; font-size:11px;"><?php esc_html_e('Not Sent', 'shotgun-golf-pro'); ?></span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <div style="padding:14px 22px; background:#f8fafc; border-top:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                            <button type="button" class="button sgp-close-tee-sheet-modal"><?php esc_html_e('Cancel', 'shotgun-golf-pro'); ?></button>
                            <button type="button" id="btnConfirmTeeSheetBlast" class="button button-primary" style="background:#123e25; border-color:#0d2818;">
                                <span class="dashicons dashicons-yes-alt" style="margin-top:3px;"></span>
                                <?php esc_html_e('Send Tee Sheet & Live Scorecard Blast Now', 'shotgun-golf-pro'); ?>
                            </button>
                        </div>
                    </div>
                </div>

            <?php elseif ($current_tab === 'unpaired'): ?>
                <!-- TAB 2: SOLO GOLFER & INCOMPLETE TEAM PAIRING ENGINE -->
                <div style="background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px; padding:16px 20px; margin-bottom:20px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
                        <div>
                            <h3 style="margin:0 0 4px; color:#123e25;"><span class="dashicons dashicons-groups"></span> <?php esc_html_e('House Foursome Grouping Drawer', 'shotgun-golf-pro'); ?></h3>
                            <p style="margin:0; font-size:13px; color:#475569;">
                                <?php esc_html_e('Select 2 to 4 solo golfers or incomplete twosomes below, enter a House Team Name and Hole, then click "Group into House Foursome". Cart A/B staging is assigned automatically.', 'shotgun-golf-pro'); ?>
                            </p>
                        </div>
                        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                            <input type="text" id="houseTeamNameInput" value="House Team #1" placeholder="<?php esc_attr_e('House Team Name', 'shotgun-golf-pro'); ?>" style="height:34px; padding:0 10px; width:160px; font-weight:600;">
                            <input type="text" id="houseStartingHoleInput" placeholder="Hole (e.g. 14A)" style="height:34px; padding:0 10px; width:110px;">
                            <button type="button" class="button button-primary" id="btnGroupSelectedGolfers" style="background:#123e25; border-color:#0d2818; height:34px;">
                                <span class="dashicons dashicons-plus-alt2" style="margin-top:4px;"></span> <?php esc_html_e('Group Selected Golfers', 'shotgun-golf-pro'); ?> (<span id="selectedGolfersCount">0</span>)
                            </button>
                        </div>
                    </div>
                </div>

                <table class="wp-list-table widefat fixed striped" id="unpairedTable">
                    <thead>
                        <tr>
                            <th style="width: 32px;"><input type="checkbox" id="selectAllUnpaired"></th>
                            <th style="width: 130px;"><?php esc_html_e('Package', 'shotgun-golf-pro'); ?></th>
                            <th style="width: 170px;"><?php esc_html_e('Purchaser / Golfer', 'shotgun-golf-pro'); ?></th>
                            <th><?php esc_html_e('Roster & Contact Info', 'shotgun-golf-pro'); ?></th>
                            <th style="width: 200px;"><?php esc_html_e('Pairing & Cart Assignment', 'shotgun-golf-pro'); ?></th>
                            <th style="width: 80px;"><?php esc_html_e('Hole #', 'shotgun-golf-pro'); ?></th>
                            <th style="width: 100px;"><?php esc_html_e('Actions', 'shotgun-golf-pro'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($unpaired_regs)): ?>
                            <tr><td colspan="7"><?php esc_html_e('No unpaired solo golfers or incomplete teams found.', 'shotgun-golf-pro'); ?></td></tr>
                        <?php else: ?>
                            <?php foreach ($unpaired_regs as $reg): 
                                $reg_id      = $reg->ID;
                                $pkg_id      = get_post_meta($reg_id, '_golf_package_id', true);
                                $purchaser   = get_post_meta($reg_id, '_golf_purchaser_name', true);
                                $email       = get_post_meta($reg_id, '_golf_purchaser_email', true);
                                $phone       = get_post_meta($reg_id, '_golf_purchaser_phone', true);
                                $company     = get_post_meta($reg_id, '_golf_purchaser_company', true);
                                $roster      = get_post_meta($reg_id, '_golf_roster_data', true);
                                $players     = !empty($roster['players']) && is_array($roster['players']) ? $roster['players'] : [];
                                $group_id    = get_post_meta($reg_id, '_golf_foursome_group_id', true);
                                $group_name  = get_post_meta($reg_id, '_golf_foursome_group_name', true);
                                $cart_assign = get_post_meta($reg_id, '_golf_cart_assignment', true);
                                $hole        = get_post_meta($reg_id, '_golf_starting_hole', true);
                                $is_grouped  = !empty($group_id);
                                ?>
                                <tr class="unpaired-row <?php echo $is_grouped ? 'row-grouped' : ''; ?>" data-id="<?php echo esc_attr($reg_id); ?>">
                                    <td>
                                        <input type="checkbox" class="unpaired-cb" value="<?php echo esc_attr($reg_id); ?>" <?php echo $is_grouped ? 'disabled' : ''; ?>>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?php echo esc_attr($pkg_id); ?>"><?php echo esc_html(strtoupper($pkg_id)); ?></span>
                                    </td>
                                    <td>
                                        <strong><?php echo esc_html($purchaser); ?></strong>
                                        <?php if ($company): ?><div class="text-muted" style="font-size:12px;"><?php echo esc_html($company); ?></div><?php endif; ?>
                                        <div style="font-size:11px; color:#64748b;"><?php echo esc_html($phone); ?></div>
                                    </td>
                                    <td>
                                        <?php if (!empty($players)): ?>
                                            <ul class="player-sublist" style="margin:0;">
                                                <?php foreach ($players as $p): ?>
                                                    <li>
                                                        <strong><?php echo esc_html($p['name'] ?: $purchaser); ?></strong>
                                                        <?php if (!empty($p['handicap'])): ?><span class="tag-handicap">HCP: <?php echo esc_html($p['handicap']); ?></span><?php endif; ?>
                                                        <?php if (!empty($p['shirt'])): ?><span class="tag-shirt"><?php echo esc_html($p['shirt']); ?></span><?php endif; ?>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php else: ?>
                                            <span><?php echo esc_html($purchaser); ?> (1 Player)</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($is_grouped): ?>
                                            <div style="background:#eff6ff; border:1px solid #bfdbfe; border-radius:6px; padding:6px 10px;">
                                                <strong style="color:#1e40af; font-size:13px; display:block;"><?php echo esc_html($group_name); ?></strong>
                                                <span style="font-size:11px; color:#2563eb; font-weight:600; text-transform:uppercase;"><?php echo esc_html($cart_assign ?: 'Cart Unassigned'); ?></span>
                                            </div>
                                        <?php else: ?>
                                            <span class="badge" style="background:#f1f5f9; color:#64748b; font-weight:600;"><?php esc_html_e('Unassigned Solo / Incomplete', 'shotgun-golf-pro'); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <input type="text" class="starting-hole-input" value="<?php echo esc_attr($hole); ?>" placeholder="14A" style="width:60px;" data-id="<?php echo esc_attr($reg_id); ?>">
                                    </td>
                                    <td>
                                        <?php if ($is_grouped): ?>
                                            <button type="button" class="button button-small btn-ungroup-solo" data-id="<?php echo esc_attr($reg_id); ?>" style="color:#b91c1c;">
                                                <?php esc_html_e('Ungroup', 'shotgun-golf-pro'); ?>
                                            </button>
                                        <?php else: ?>
                                            <span class="text-muted" style="font-size:11px;">Ready to Pair</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>

            <?php elseif ($current_tab === 'waitlist'): ?>
                <!-- TAB 3: STANDBY WAITLIST QUEUE -->
                <div style="background:#fffbeb; border:1px solid #fef3c7; border-left:4px solid #f59e0b; padding:14px 18px; border-radius:6px; margin-bottom:18px;">
                    <strong style="color:#92400e; font-size:14px; display:block; margin-bottom:4px;"><?php esc_html_e('Official Standby Priority Queue', 'shotgun-golf-pro'); ?></strong>
                    <p style="margin:0; font-size:13px; color:#78350f; line-height:1.4;">
                        <?php esc_html_e('When tournament cap is reached, new registrations enter this queue in order of receipt. Click "Promote & Send Checkout Link" to issue a time-locked 48-hour reservation hold to the applicant, or convert them directly.', 'shotgun-golf-pro'); ?>
                    </p>
                </div>

                <table class="wp-list-table widefat fixed striped" id="waitlistTable">
                    <thead>
                        <tr>
                            <th style="width: 70px;"><?php esc_html_e('Priority', 'shotgun-golf-pro'); ?></th>
                            <th style="width: 140px;"><?php esc_html_e('Date Requested', 'shotgun-golf-pro'); ?></th>
                            <th style="width: 160px;"><?php esc_html_e('Applicant / Org', 'shotgun-golf-pro'); ?></th>
                            <th style="width: 180px;"><?php esc_html_e('Contact Info', 'shotgun-golf-pro'); ?></th>
                            <th style="width: 140px;"><?php esc_html_e('Requested Tier', 'shotgun-golf-pro'); ?></th>
                            <th style="width: 130px;"><?php esc_html_e('Waitlist Status', 'shotgun-golf-pro'); ?></th>
                            <th><?php esc_html_e('Special Notes', 'shotgun-golf-pro'); ?></th>
                            <th style="width: 180px;"><?php esc_html_e('Actions', 'shotgun-golf-pro'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($waitlist_regs)): ?>
                            <tr><td colspan="8"><?php esc_html_e('No applicants on the standby waitlist.', 'shotgun-golf-pro'); ?></td></tr>
                        <?php else: ?>
                            <?php 
                            $priority = 1;
                            foreach ($waitlist_regs as $reg): 
                                $reg_id    = $reg->ID;
                                $name      = get_post_meta($reg_id, '_golf_purchaser_name', true);
                                $email     = get_post_meta($reg_id, '_golf_purchaser_email', true);
                                $phone     = get_post_meta($reg_id, '_golf_purchaser_phone', true);
                                $company   = get_post_meta($reg_id, '_golf_purchaser_company', true);
                                $pkg_id    = get_post_meta($reg_id, '_golf_package_id', true);
                                $pkg_name  = isset($packages[$pkg_id]) ? $packages[$pkg_id]['name'] : ($pkg_id ? ucfirst($pkg_id) : 'Standard');
                                $slots     = (int) get_post_meta($reg_id, '_golf_player_slots', true) ?: 1;
                                $status    = get_post_meta($reg_id, '_golf_waitlist_status', true) ?: 'standby';
                                $notes     = get_post_meta($reg_id, '_golf_waitlist_notes', true);
                                $invited_at= (int) get_post_meta($reg_id, '_golf_waitlist_invited_at', true);
                                ?>
                                <tr class="waitlist-row" data-id="<?php echo esc_attr($reg_id); ?>">
                                    <td>
                                        <span class="badge" style="background:#0f172a; color:#fff; font-size:12px; font-weight:800; padding:3px 8px; border-radius:12px;">#<?php echo (int) $priority++; ?></span>
                                    </td>
                                    <td style="font-size:12px; color:#475569;">
                                        <?php echo get_the_date('M j, Y g:ia', $reg_id); ?>
                                    </td>
                                    <td>
                                        <strong><?php echo esc_html($name); ?></strong>
                                        <?php if ($company): ?><div style="font-size:12px; color:#64748b;"><?php echo esc_html($company); ?></div><?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="font-size:12px;"><a href="mailto:<?php echo esc_attr($email); ?>"><?php echo esc_html($email); ?></a></div>
                                        <div style="font-size:12px; color:#64748b;"><?php echo esc_html($phone); ?></div>
                                    </td>
                                    <td>
                                        <strong><?php echo esc_html($pkg_name); ?></strong>
                                        <div style="font-size:12px; color:#64748b;"><?php echo esc_html($slots); ?> Golfer<?php echo $slots > 1 ? 's' : ''; ?></div>
                                    </td>
                                    <td>
                                        <?php if ($status === 'invited'): ?>
                                            <span class="badge" style="background:#dbeafe; color:#1e40af; font-weight:700; padding:3px 8px; border-radius:4px; font-size:11px;">
                                                ✉ Invited (Hold Active)
                                            </span>
                                            <?php if ($invited_at): ?>
                                                <div style="font-size:10px; color:#64748b; margin-top:2px;">Sent: <?php echo esc_html(gmdate('M j, g:ia', $invited_at)); ?></div>
                                            <?php endif; ?>
                                        <?php elseif ($status === 'converted'): ?>
                                            <span class="badge" style="background:#dcfce7; color:#166534; font-weight:700; padding:3px 8px; border-radius:4px; font-size:11px;">
                                                ✓ Converted to Active
                                            </span>
                                        <?php else: ?>
                                            <span class="badge" style="background:#fef3c7; color:#92400e; font-weight:700; padding:3px 8px; border-radius:4px; font-size:11px;">
                                                ⏳ Standby Queue
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-size:12px; color:#475569;">
                                        <?php echo esc_html($notes ?: '—'); ?>
                                    </td>
                                    <td>
                                        <div style="display:flex; flex-direction:column; gap:4px;">
                                            <button type="button" class="button button-small button-primary btn-promote-waitlist" data-id="<?php echo esc_attr($reg_id); ?>" style="font-size:11px; background:#123e25; border-color:#0d2818;">
                                                <?php echo $status === 'invited' ? esc_html__('Resend Invite Link', 'shotgun-golf-pro') : esc_html__('Promote & Invite', 'shotgun-golf-pro'); ?>
                                            </button>
                                            <button type="button" class="button button-small btn-convert-waitlist" data-id="<?php echo esc_attr($reg_id); ?>" style="font-size:11px;">
                                                <?php esc_html_e('Convert to Active', 'shotgun-golf-pro'); ?>
                                            </button>
                                            <button type="button" class="button button-small btn-delete-waitlist" data-id="<?php echo esc_attr($reg_id); ?>" style="font-size:11px; color:#b91c1c;">
                                                <?php esc_html_e('Remove', 'shotgun-golf-pro'); ?>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Render Scores & Awards Screen
     */
    public static function render_scores_awards_page(): void {
        $active_id = WP_Charity_Golf_CPT::get_active_event_id();
        if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && check_admin_referer('golf_save_awards_nonce')) {
            $awards = [
                'champ_team'        => sanitize_text_field(wp_unslash($_POST['champ_team'] ?? '')),
                'champ_score'       => sanitize_text_field(wp_unslash($_POST['champ_score'] ?? '')),
                'second_team'       => sanitize_text_field(wp_unslash($_POST['second_team'] ?? '')),
                'second_score'      => sanitize_text_field(wp_unslash($_POST['second_score'] ?? '')),
                'third_team'        => sanitize_text_field(wp_unslash($_POST['third_team'] ?? '')),
                'third_score'       => sanitize_text_field(wp_unslash($_POST['third_score'] ?? '')),
                'longest_drive'     => sanitize_text_field(wp_unslash($_POST['longest_drive'] ?? '')),
                'closest_pin'       => sanitize_text_field(wp_unslash($_POST['closest_pin'] ?? '')),
                'scorecard_url'     => esc_url_raw(wp_unslash($_POST['scorecard_url'] ?? '')),
                'photo_gallery_url' => esc_url_raw(wp_unslash($_POST['photo_gallery_url'] ?? '')),
                'impact_note'       => sanitize_text_field(wp_unslash($_POST['impact_note'] ?? '')),
            ];
            update_post_meta($active_id, '_golf_awards_data', $awards);
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Tournament awards and scores updated successfully!', 'shotgun-golf-pro') . '</p></div>';
        }

        $awards = get_post_meta($active_id, '_golf_awards_data', true) ?: [];
        ?>
        <div class="wrap wp-golf-admin-wrap">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:12px;">
                <h1 style="margin:0;"><span class="dashicons dashicons-awards"></span> <?php esc_html_e('Post-Tournament Scores & Awards', 'shotgun-golf-pro'); ?></h1>
                <a href="<?php echo esc_url(WP_Charity_Golf_CPT::get_frontend_dashboard_url()); ?>#scoresTab" target="_blank" class="button button-primary" style="background:#123e25; border-color:#0d2c1a;"><span class="dashicons dashicons-tablet" style="margin-top:4px;"></span> <?php esc_html_e('Launch Frontend Scoring Desk', 'shotgun-golf-pro'); ?></a>
            </div>
            <p><?php esc_html_e('Enter official tournament champions and contest winners. These are automatically featured on the public website once the event completes.', 'shotgun-golf-pro'); ?></p>

            <form method="post" action="">
                <?php wp_nonce_field('golf_save_awards_nonce'); ?>
                <table class="form-table">
                    <tr>
                        <th colspan="2"><h2><span class="dashicons dashicons-awards" style="color:#c99738;"></span> <?php esc_html_e('Tournament Champions (1st Place)', 'shotgun-golf-pro'); ?></h2></th>
                    </tr>
                    <tr>
                        <th><label for="champ_team"><?php esc_html_e('Winning Team / Captain', 'shotgun-golf-pro'); ?></label></th>
                        <td><input type="text" name="champ_team" id="champ_team" value="<?php echo esc_attr($awards['champ_team'] ?? ''); ?>" class="regular-text" placeholder="e.g. Pinnacle Health Foursome"></td>
                    </tr>
                    <tr>
                        <th><label for="champ_score"><?php esc_html_e('Winning Score', 'shotgun-golf-pro'); ?></label></th>
                        <td><input type="text" name="champ_score" id="champ_score" value="<?php echo esc_attr($awards['champ_score'] ?? ''); ?>" class="small-text" placeholder="e.g. 54 (-18)"></td>
                    </tr>

                    <tr>
                        <th colspan="2"><h2><span class="dashicons dashicons-awards" style="color:#64748b;"></span> <?php esc_html_e('Runners Up (2nd Place)', 'shotgun-golf-pro'); ?></h2></th>
                    </tr>
                    <tr>
                        <th><label for="second_team"><?php esc_html_e('Team / Captain', 'shotgun-golf-pro'); ?></label></th>
                        <td><input type="text" name="second_team" id="second_team" value="<?php echo esc_attr($awards['second_team'] ?? ''); ?>" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th><label for="second_score"><?php esc_html_e('Score', 'shotgun-golf-pro'); ?></label></th>
                        <td><input type="text" name="second_score" id="second_score" value="<?php echo esc_attr($awards['second_score'] ?? ''); ?>" class="small-text"></td>
                    </tr>

                    <tr>
                        <th colspan="2"><h2><span class="dashicons dashicons-awards" style="color:#b45309;"></span> <?php esc_html_e('3rd Place Team', 'shotgun-golf-pro'); ?></h2></th>
                    </tr>
                    <tr>
                        <th><label for="third_team"><?php esc_html_e('Team / Captain', 'shotgun-golf-pro'); ?></label></th>
                        <td><input type="text" name="third_team" id="third_team" value="<?php echo esc_attr($awards['third_team'] ?? ''); ?>" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th><label for="third_score"><?php esc_html_e('Score', 'shotgun-golf-pro'); ?></label></th>
                        <td><input type="text" name="third_score" id="third_score" value="<?php echo esc_attr($awards['third_score'] ?? ''); ?>" class="small-text"></td>
                    </tr>

                    <tr>
                        <th colspan="2"><h2><span class="dashicons dashicons-flag" style="color:#123e25;"></span> <?php esc_html_e('Contest Winners', 'shotgun-golf-pro'); ?></h2></th>
                    </tr>
                    <tr>
                        <th><label for="longest_drive"><?php esc_html_e('Longest Drive Winner', 'shotgun-golf-pro'); ?></label></th>
                        <td><input type="text" name="longest_drive" id="longest_drive" value="<?php echo esc_attr($awards['longest_drive'] ?? ''); ?>" class="regular-text" placeholder="Golfer Name (Hole #9)"></td>
                    </tr>
                    <tr>
                        <th><label for="closest_pin"><?php esc_html_e('Closest to the Pin Winner', 'shotgun-golf-pro'); ?></label></th>
                        <td><input type="text" name="closest_pin" id="closest_pin" value="<?php echo esc_attr($awards['closest_pin'] ?? ''); ?>" class="regular-text" placeholder="Golfer Name (Hole #14 - 3ft 2in)"></td>
                    </tr>
                    <tr>
                        <th><label for="scorecard_url"><?php esc_html_e('Official Scorecard Link / PDF', 'shotgun-golf-pro'); ?></label></th>
                        <td><input type="url" name="scorecard_url" id="scorecard_url" value="<?php echo esc_attr($awards['scorecard_url'] ?? ''); ?>" class="large-text" placeholder="https://.../scorecard.pdf"></td>
                    </tr>
                    <tr>
                        <th><label for="photo_gallery_url"><?php esc_html_e('Tournament Photo Gallery URL', 'shotgun-golf-pro'); ?></label></th>
                        <td>
                            <input type="url" name="photo_gallery_url" id="photo_gallery_url" value="<?php echo esc_attr($awards['photo_gallery_url'] ?? ''); ?>" class="large-text" placeholder="https://.../photos">
                            <p class="description"><?php esc_html_e('Optional link included as a featured CTA button inside the post-tournament Thank You & Leaderboard Summary email.', 'shotgun-golf-pro'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="impact_note"><?php esc_html_e('Charitable Impact Highlight', 'shotgun-golf-pro'); ?></label></th>
                        <td>
                            <input type="text" name="impact_note" id="impact_note" value="<?php echo esc_attr($awards['impact_note'] ?? ''); ?>" class="large-text" placeholder="<?php esc_attr_e('e.g. Funding 12 college scholarships for local students.', 'shotgun-golf-pro'); ?>">
                            <p class="description"><?php esc_html_e('One-sentence stewardship message displayed beneath the fundraising total in the post-tournament email.', 'shotgun-golf-pro'); ?></p>
                        </td>
                    </tr>
                </table>

                <?php submit_button(__('Save Tournament Awards & Scores', 'shotgun-golf-pro'), 'primary'); ?>
            </form>

            <?php
            $stats          = WP_Charity_Golf_CPT::get_event_stats($active_id);
            $gross_raised   = floatval($stats['total_raised'] ?? 0);
            $last_sent_post = get_post_meta($active_id, '_golf_post_event_summary_sent_at', true);
            ?>
            <div style="margin-top:28px; background:#ffffff; border:1px solid #cbd5e1; border-left:4px solid #123e25; border-radius:8px; padding:20px 24px; max-width:920px;">
                <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:16px;">
                    <div style="flex:1; min-width:260px;">
                        <h2 style="margin:0 0 6px; color:#123e25; font-size:17px;">
                            <span class="dashicons dashicons-email-alt2" style="color:#c99738;"></span>
                            <?php esc_html_e('Post-Tournament Thank You & Final Leaderboard Summary', 'shotgun-golf-pro'); ?>
                        </h2>
                        <p style="margin:0 0 12px; color:#475569; font-size:13px; line-height:1.5;">
                            <?php esc_html_e('Send a branded stewardship email to every golfer, captain, and corporate sponsor featuring total funds raised, certified podium & contest winners, live leaderboard link, photo gallery, and corporate sponsor recognition.', 'shotgun-golf-pro'); ?>
                        </p>
                        <div style="display:flex; gap:18px; flex-wrap:wrap; font-size:13px; color:#0f172a;">
                            <span><strong><?php esc_html_e('Funds Raised:', 'shotgun-golf-pro'); ?></strong> $<?php echo esc_html(number_format($gross_raised, 0)); ?></span>
                            <span>
                                <strong><?php esc_html_e('Champion:', 'shotgun-golf-pro'); ?></strong>
                                <?php echo !empty($awards['champ_team']) ? esc_html($awards['champ_team']) : esc_html__('Auto-pulled from Live Leaderboard', 'shotgun-golf-pro'); ?>
                            </span>
                            <span>
                                <strong><?php esc_html_e('Last Dispatched:', 'shotgun-golf-pro'); ?></strong>
                                <span id="sgpPostEventSentAt">
                                    <?php echo $last_sent_post ? esc_html(date_i18n('M j, Y g:ia', strtotime($last_sent_post))) : esc_html__('Not sent yet', 'shotgun-golf-pro'); ?>
                                </span>
                            </span>
                        </div>
                    </div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=shotgun-pro-settings#email-templates')); ?>" class="button button-secondary">
                            <span class="dashicons dashicons-visibility" style="margin-top:3px;"></span>
                            <?php esc_html_e('Preview Email Template', 'shotgun-golf-pro'); ?>
                        </a>
                        <button type="button" id="btnDispatchPostEventSummary" class="button button-primary" data-event-id="<?php echo esc_attr($active_id); ?>" style="background:#123e25; border-color:#0d2818;">
                            <span class="dashicons dashicons-megaphone" style="margin-top:3px;"></span>
                            <?php esc_html_e('Dispatch Thank You & Final Leaderboard Summary', 'shotgun-golf-pro'); ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render Reports & Exports Screen
     */
    public static function render_reports_exports_page(): void {
        $active_id    = WP_Charity_Golf_CPT::get_active_event_id();
        $can_manifest = Shotgun_Pro_Gate::can_use_advanced_manifests();
        $upgrade_url  = Shotgun_Pro_Gate::get_upgrade_url();
        ?>
        <div class="wrap wp-golf-admin-wrap">
            <h1><span class="dashicons dashicons-media-spreadsheet"></span> <?php esc_html_e('Reports & Clubhouse Manifests', 'shotgun-golf-pro'); ?></h1>
            <p><?php esc_html_e('Export ready-to-print spreadsheets for golf course personnel, signage printers, and financial auditing.', 'shotgun-golf-pro'); ?></p>

            <?php if (!$can_manifest): ?>
                <?php
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo Shotgun_Pro_Gate::render_upgrade_card(
                    esc_html__('Clubhouse Manifest Exports Require Shotgun Golf Pro', 'shotgun-golf-pro'),
                    esc_html__('Upgrade to Shotgun Golf Pro to export Pro Shop cart staging manifests, hole sponsor sign printing lists with vector logos, and full 501(c)(3) Quid Pro Quo tax audits.', 'shotgun-golf-pro'),
                    esc_html__('PRO FEATURE', 'shotgun-golf-pro')
                ); ?>
            <?php endif; ?>

            <div class="wp-golf-kpi-grid" style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); margin-top:20px; gap:20px;">
                <!-- Standard Attendee CSV (Free & Pro) -->
                <div class="wp-golf-card" style="border-top:3px solid #123e25;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                        <h3 style="margin:0;"><span class="dashicons dashicons-id-alt" style="color:#123e25;"></span> <?php esc_html_e('Attendee & Golfer Roster', 'shotgun-golf-pro'); ?></h3>
                        <span style="background:#e2e8f0; color:#334155; font-size:10px; font-weight:800; padding:2px 8px; border-radius:4px; text-transform:uppercase;">Included</span>
                    </div>
                    <p><?php esc_html_e('Complete roster of all registered participants, purchasers, handicaps, and payment statuses.', 'shotgun-golf-pro'); ?></p>
                    <p><strong><?php esc_html_e('Includes:', 'shotgun-golf-pro'); ?></strong> Registration ID, Golfer Name, Email, Phone, Company, Handicap, Shirt Size, Payment Status.</p>
                    <a href="<?php echo esc_url(WP_Charity_Golf_Exports::get_export_url('attendees', $active_id)); ?>" class="button button-secondary" style="font-weight:600;">
                        <span class="dashicons dashicons-download"></span> <?php esc_html_e('Download Attendee CSV', 'shotgun-golf-pro'); ?>
                    </a>
                </div>

                <!-- Pro Shop Cart Manifest (Pro Only) -->
                <div class="wp-golf-card" style="border-top:3px solid #c99738;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                        <h3 style="margin:0;"><span class="dashicons dashicons-groups" style="color:#123e25;"></span> <?php esc_html_e('Pro Shop Cart Manifest', 'shotgun-golf-pro'); ?></h3>
                        <?php if (!$can_manifest): ?>
                            <span style="background:#c99738; color:#0d2818; font-size:10px; font-weight:800; padding:2px 8px; border-radius:4px; text-transform:uppercase;">Pro Only</span>
                        <?php endif; ?>
                    </div>
                    <p><?php esc_html_e('Formatted for the golf pro to stage carts, assign shotgun holes, and organize player bag drops.', 'shotgun-golf-pro'); ?></p>
                    <p><strong><?php esc_html_e('Includes:', 'shotgun-golf-pro'); ?></strong> Starting Hole, Team Name, Player 1-4 Names, Handicaps, Polo Shirt Sizes.</p>
                    <?php if ($can_manifest): ?>
                        <a href="<?php echo esc_url(WP_Charity_Golf_Exports::get_export_url('pro_shop', $active_id)); ?>" class="button button-primary" style="background:#123e25; border-color:#0d2818;">
                            <span class="dashicons dashicons-download"></span> <?php esc_html_e('Download Pro Shop CSV', 'shotgun-golf-pro'); ?>
                        </a>
                    <?php else: ?>
                        <a href="<?php echo esc_url($upgrade_url); ?>" class="button button-secondary" style="color:#b45309; font-weight:700;">
                            <span class="dashicons dashicons-lock"></span> <?php esc_html_e('Unlock with Pro', 'shotgun-golf-pro'); ?>
                        </a>
                    <?php endif; ?>
                </div>

                <!-- Tee Sign & Banner Manifest (Pro Only) -->
                <div class="wp-golf-card" style="border-top:3px solid #c99738;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                        <h3 style="margin:0;"><span class="dashicons dashicons-tag" style="color:#123e25;"></span> <?php esc_html_e('Tee Sign & Banner Manifest', 'shotgun-golf-pro'); ?></h3>
                        <?php if (!$can_manifest): ?>
                            <span style="background:#c99738; color:#0d2818; font-size:10px; font-weight:800; padding:2px 8px; border-radius:4px; text-transform:uppercase;">Pro Only</span>
                        <?php endif; ?>
                    </div>
                    <p><?php esc_html_e('Prepared directly for your sign company or local print vendor.', 'shotgun-golf-pro'); ?></p>
                    <p><strong><?php esc_html_e('Includes:', 'shotgun-golf-pro'); ?></strong> Sponsor Tier, Company Name, Hole Sign Wording, Logo Download URLs.</p>
                    <?php if ($can_manifest): ?>
                        <a href="<?php echo esc_url(WP_Charity_Golf_Exports::get_export_url('signage', $active_id)); ?>" class="button button-secondary">
                            <span class="dashicons dashicons-format-image"></span> <?php esc_html_e('Download Signage CSV', 'shotgun-golf-pro'); ?>
                        </a>
                    <?php else: ?>
                        <a href="<?php echo esc_url($upgrade_url); ?>" class="button button-secondary" style="color:#b45309; font-weight:700;">
                            <span class="dashicons dashicons-lock"></span> <?php esc_html_e('Unlock with Pro', 'shotgun-golf-pro'); ?>
                        </a>
                    <?php endif; ?>
                </div>

                <!-- Treasurer Financial Audit (Pro Only) -->
                <div class="wp-golf-card" style="border-top:3px solid #c99738;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                        <h3 style="margin:0;"><span class="dashicons dashicons-chart-pie" style="color:#123e25;"></span> <?php esc_html_e('Treasurer Financial Audit', 'shotgun-golf-pro'); ?></h3>
                        <?php if (!$can_manifest): ?>
                            <span style="background:#c99738; color:#0d2818; font-size:10px; font-weight:800; padding:2px 8px; border-radius:4px; text-transform:uppercase;">Pro Only</span>
                        <?php endif; ?>
                    </div>
                    <p><?php esc_html_e('Reconciliation report for the foundation board and 501(c)(3) tax records.', 'shotgun-golf-pro'); ?></p>
                    <p><strong><?php esc_html_e('Includes:', 'shotgun-golf-pro'); ?></strong> Transaction Date, Order ID, Purchaser, Package, Gross Amount, Stripe/PayPal ID, FMV.</p>
                    <?php if ($can_manifest): ?>
                        <a href="<?php echo esc_url(WP_Charity_Golf_Exports::get_export_url('financial', $active_id)); ?>" class="button button-secondary">
                            <span class="dashicons dashicons-media-spreadsheet"></span> <?php esc_html_e('Download Financial CSV', 'shotgun-golf-pro'); ?>
                        </a>
                    <?php else: ?>
                        <a href="<?php echo esc_url($upgrade_url); ?>" class="button button-secondary" style="color:#b45309; font-weight:700;">
                            <span class="dashicons dashicons-lock"></span> <?php esc_html_e('Unlock with Pro', 'shotgun-golf-pro'); ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render Settings Screen
     */
    /**
     * AJAX: Render email template preview HTML
     */
    public static function ajax_preview_email_template(): void {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'wp_golf_admin_nonce')) {
            wp_send_json_error(['message' => __('Security verification failed.', 'shotgun-golf-pro')], 403);
        }
        if (!self::is_staff_authorized()) {
            wp_send_json_error(['message' => __('Unauthorized.', 'shotgun-golf-pro')], 403);
        }

        $template_key = sanitize_key(wp_unslash($_POST['template_key'] ?? 'registration_confirmation'));
        $event_id     = absint(wp_unslash($_POST['event_id'] ?? 0)) ?: WP_Charity_Golf_CPT::get_active_event_id();

        if (!class_exists('WP_Charity_Golf_Email')) {
            wp_send_json_error(['message' => __('Email engine unavailable.', 'shotgun-golf-pro')], 500);
        }

        $preview = WP_Charity_Golf_Email::render_template_preview($template_key, $event_id);
        $defs    = WP_Charity_Golf_Email::get_template_definitions();
        $preview['recipient'] = $defs[$template_key]['recipient'] ?? '';

        wp_send_json_success($preview);
    }

    /**
     * AJAX: Dispatch test email
     */
    public static function ajax_send_test_email(): void {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'wp_golf_admin_nonce')) {
            wp_send_json_error(['message' => __('Security verification failed.', 'shotgun-golf-pro')], 403);
        }
        if (!self::is_staff_authorized()) {
            wp_send_json_error(['message' => __('Unauthorized.', 'shotgun-golf-pro')], 403);
        }

        $template_key = sanitize_key(wp_unslash($_POST['template_key'] ?? 'registration_confirmation'));
        $recipient    = sanitize_email(wp_unslash($_POST['recipient'] ?? ''));
        $event_id     = absint(wp_unslash($_POST['event_id'] ?? 0)) ?: WP_Charity_Golf_CPT::get_active_event_id();

        if (empty($recipient) || !is_email($recipient)) {
            wp_send_json_error(['message' => __('Please enter a valid recipient email address.', 'shotgun-golf-pro')], 400);
        }

        if (!class_exists('WP_Charity_Golf_Email')) {
            wp_send_json_error(['message' => __('Email engine unavailable.', 'shotgun-golf-pro')], 500);
        }

        $sent = WP_Charity_Golf_Email::send_test_email($template_key, $recipient, $event_id);
        $defs = WP_Charity_Golf_Email::get_template_definitions();
        $name = $defs[$template_key]['name'] ?? $template_key;

        if ($sent) {
            wp_send_json_success([
                /* translators: 1: template name, 2: recipient email */
                'message' => sprintf(__('Test email for "%1$s" dispatched to %2$s.', 'shotgun-golf-pro'), $name, $recipient),
            ]);
        } else {
            wp_send_json_error(['message' => __('Failed to dispatch test email via wp_mail().', 'shotgun-golf-pro')], 500);
        }
    }

    public static function render_settings_page(): void {
        $settings = get_option('shotgun_pro_golf_settings', []);
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $current_tab = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : 'general';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        ?>
        <div class="wrap wp-golf-admin-wrap">
            <h1><span class="dashicons dashicons-admin-settings"></span> <?php esc_html_e('Golf Tournament Settings', 'shotgun-golf-pro'); ?></h1>

            <h2 class="nav-tab-wrapper" style="margin-bottom:20px;">
                <a href="<?php echo esc_url(admin_url('admin.php?page=golf-settings&tab=general')); ?>" class="nav-tab <?php echo $current_tab === 'general' ? 'nav-tab-active' : ''; ?>">
                    <span class="dashicons dashicons-admin-generic" style="margin-top:3px;"></span> <?php esc_html_e('General & Financial Settings', 'shotgun-golf-pro'); ?>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=golf-settings&tab=emails')); ?>" class="nav-tab <?php echo $current_tab === 'emails' ? 'nav-tab-active' : ''; ?>">
                    <span class="dashicons dashicons-email-alt" style="margin-top:3px;"></span> <?php esc_html_e('Email Templates & Testing', 'shotgun-golf-pro'); ?>
                </a>
            </h2>

            <?php if ($current_tab === 'emails'): ?>
                <div class="sg-email-templates-console" style="margin-top:15px;">
                    <!-- Control Bar Card -->
                    <div style="background:#ffffff; border:1px solid #cbd5e1; border-radius:10px; padding:20px 24px; box-shadow:0 1px 3px rgba(0,0,0,0.05); margin-bottom:20px;">
                        <div style="display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:16px;">
                            <div style="flex:1; min-width:300px;">
                                <label for="golfEmailTemplateSelect" style="display:block; font-weight:700; font-size:13px; color:#1e293b; margin-bottom:6px;">
                                    <?php esc_html_e('Select Email Template to Preview:', 'shotgun-golf-pro'); ?>
                                </label>
                                <select id="golfEmailTemplateSelect" style="width:100%; max-width:480px; font-size:14px; padding:6px 10px; border-radius:6px; border:1px solid #cbd5e1;">
                                    <optgroup label="<?php esc_attr_e('Donor & Golfer Communications', 'shotgun-golf-pro'); ?>">
                                        <option value="registration_confirmation"><?php esc_html_e('Registration Confirmation & 501(c)(3) Tax Receipt', 'shotgun-golf-pro'); ?></option>
                                        <option value="check_cleared_receipt"><?php esc_html_e('Payment Cleared & Official 501(c)(3) Receipt', 'shotgun-golf-pro'); ?></option>
                                        <option value="golfer_fastpass"><?php esc_html_e('Tournament Morning FastPass & Starting Hole Ticket', 'shotgun-golf-pro'); ?></option>
                                        <option value="post_event_summary"><?php esc_html_e('Post-Tournament Thank You & Final Leaderboard Summary', 'shotgun-golf-pro'); ?></option>
                                    </optgroup>
                                    <optgroup label="<?php esc_attr_e('Team Captain Tools', 'shotgun-golf-pro'); ?>">
                                        <option value="captain_roster_reminder"><?php esc_html_e('Team Captain Roster & Polo Cut-Off Reminder', 'shotgun-golf-pro'); ?></option>
                                    </optgroup>
                                    <optgroup label="<?php esc_attr_e('Standby Waitlist Queue', 'shotgun-golf-pro'); ?>">
                                        <option value="waitlist_confirmation"><?php esc_html_e('Standby Priority Waitlist Queue Confirmation', 'shotgun-golf-pro'); ?></option>
                                        <option value="waitlist_promotion"><?php esc_html_e('Waitlist Spot Release & 48-Hour Checkout Invite', 'shotgun-golf-pro'); ?></option>
                                    </optgroup>
                                    <optgroup label="<?php esc_attr_e('Committee & Organizer Alerts', 'shotgun-golf-pro'); ?>">
                                        <option value="organizer_registration_alert"><?php esc_html_e('Committee Alert: New Registration / Sponsor', 'shotgun-golf-pro'); ?></option>
                                        <option value="organizer_waitlist_alert"><?php esc_html_e('Committee Alert: New Standby Queue Entry', 'shotgun-golf-pro'); ?></option>
                                    </optgroup>
                                </select>
                            </div>

                            <!-- Device Viewport Toggle -->
                            <div style="display:flex; align-items:center; gap:8px;">
                                <span style="font-size:12px; font-weight:700; color:#64748b; text-transform:uppercase; margin-right:4px;">
                                    <?php esc_html_e('Device View:', 'shotgun-golf-pro'); ?>
                                </span>
                                <button type="button" class="button btn-email-viewport active" data-width="600" style="font-weight:600;">
                                    <span class="dashicons dashicons-desktop" style="margin-top:3px;"></span> <?php esc_html_e('Desktop (600px)', 'shotgun-golf-pro'); ?>
                                </button>
                                <button type="button" class="button btn-email-viewport" data-width="380" style="font-weight:600;">
                                    <span class="dashicons dashicons-smartphone" style="margin-top:3px;"></span> <?php esc_html_e('Mobile (380px)', 'shotgun-golf-pro'); ?>
                                </button>
                            </div>
                        </div>

                        <!-- Live Test Dispatcher Row -->
                        <div style="margin-top:18px; padding-top:16px; border-top:1px solid #f1f5f9; display:flex; align-items:center; flex-wrap:wrap; gap:12px;">
                            <div style="font-weight:700; font-size:13px; color:#1e293b;">
                                <span class="dashicons dashicons-email-alt" style="color:#c99738; margin-top:2px;"></span>
                                <?php esc_html_e('Live Test Dispatch:', 'shotgun-golf-pro'); ?>
                            </div>
                            <input type="email" id="golfTestEmailRecipient" value="<?php echo esc_attr(wp_get_current_user()->user_email); ?>" class="regular-text" style="width:260px;" placeholder="admin@example.com">
                            <button type="button" id="btnGolfSendTestEmail" class="button button-primary" style="background:#123e25; border-color:#0d2818; font-weight:700; padding:4px 16px;">
                                <?php esc_html_e('Send Test to Me', 'shotgun-golf-pro'); ?>
                            </button>
                            <?php if (class_exists('WP_Charity_Golf_PDF_Receipt') && Shotgun_Pro_Gate::can_use_pdf_receipts()) : ?>
                                <a href="<?php echo esc_url(admin_url('admin-ajax.php?action=golf_download_sample_tax_receipt_pdf')); ?>" class="button button-secondary" target="_blank" style="font-weight:600;">
                                    <span class="dashicons dashicons-pdf" style="margin-top:3px; color:#b91c1c;"></span> <?php esc_html_e('Download Sample PDF Receipt', 'shotgun-golf-pro'); ?>
                                </a>
                            <?php else : ?>
                                <a href="<?php echo esc_url(Shotgun_Pro_Gate::get_upgrade_url()); ?>" class="button button-secondary" style="font-weight:600;">
                                    <span class="dashicons dashicons-lock" style="margin-top:3px; color:#c99738;"></span> <?php esc_html_e('Upgrade to Pro for PDF Tax Receipts', 'shotgun-golf-pro'); ?>
                                </a>
                            <?php endif; ?>
                            <span id="golfTestEmailSpinner" class="spinner" style="float:none; margin:0 4px;"></span>
                            <span id="golfTestEmailNotice" style="font-size:13px; font-weight:600;"></span>
                        </div>
                    </div>

                    <!-- Template Metadata Card -->
                    <div id="golfTemplateMetaCard" style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:14px 18px; margin-bottom:20px; font-size:13px; color:#475569;">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                            <div>
                                <strong><?php esc_html_e('Subject Line:', 'shotgun-golf-pro'); ?></strong> <span id="golfPreviewSubject" style="color:#0f172a; font-weight:600;"></span>
                            </div>
                            <div>
                                <span id="golfPreviewRecipientBadge" style="display:inline-block; background:#eff6ff; color:#1e40af; border:1px solid #bfdbfe; font-size:11px; font-weight:700; text-transform:uppercase; padding:2px 10px; border-radius:12px;"></span>
                            </div>
                        </div>
                        <div id="golfPreviewDesc" style="font-size:12px; color:#64748b;"></div>
                    </div>

                    <!-- Responsive Iframe Frame -->
                    <div id="golfEmailPreviewWrapper" style="background:#e2e8f0; padding:24px 12px; border-radius:12px; border:1px solid #cbd5e1; text-align:center;">
                        <iframe id="golfEmailPreviewFrame" style="width:600px; height:850px; background:#f4f6f8; border:1px solid #cbd5e1; border-radius:8px; box-shadow:0 8px 24px rgba(15,23,42,0.12); margin:0 auto; display:block; transition:width 0.25s ease;" frameborder="0"></iframe>
                    </div>
                </div>

                <script>
                jQuery(function($) {
                    var adminNonce = <?php echo wp_json_encode(wp_create_nonce('wp_golf_admin_nonce')); ?>;
                    var ajaxUrl = <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>;
                    var activeEventId = <?php echo (int) WP_Charity_Golf_CPT::get_active_event_id(); ?>;

                    function loadTemplatePreview(templateKey) {
                        $('#golfPreviewSubject').text('Loading preview...');
                        $('#golfPreviewDesc').text('');
                        
                        $.post(ajaxUrl, {
                            action: 'golf_preview_email_template',
                            nonce: adminNonce,
                            template_key: templateKey,
                            event_id: activeEventId
                        }, function(res) {
                            if (res && res.success && res.data) {
                                $('#golfPreviewSubject').text(res.data.subject || '');
                                $('#golfPreviewDesc').text(res.data.description || '');
                                $('#golfPreviewRecipientBadge').text(res.data.recipient || 'Recipient');
                                
                                var frame = document.getElementById('golfEmailPreviewFrame');
                                if (frame) {
                                    frame.srcdoc = res.data.html || '';
                                }
                            } else {
                                $('#golfPreviewSubject').text('Error loading preview');
                            }
                        }).fail(function() {
                            $('#golfPreviewSubject').text('Network error loading preview');
                        });
                    }

                    // Initial load
                    loadTemplatePreview($('#golfEmailTemplateSelect').val());

                    // Switch template
                    $('#golfEmailTemplateSelect').on('change', function() {
                        loadTemplatePreview($(this).val());
                    });

                    // Viewport toggle
                    $('.btn-email-viewport').on('click', function() {
                        $('.btn-email-viewport').removeClass('active button-primary');
                        $(this).addClass('active button-primary');
                        var width = $(this).data('width');
                        $('#golfEmailPreviewFrame').css('width', width + 'px');
                    });

                    // Send Test Email
                    $('#btnGolfSendTestEmail').on('click', function() {
                        var $btn = $(this);
                        var recipient = $('#golfTestEmailRecipient').val().trim();
                        var templateKey = $('#golfEmailTemplateSelect').val();
                        var $notice = $('#golfTestEmailNotice');
                        var $spinner = $('#golfTestEmailSpinner');

                        if (!recipient) {
                            $notice.css('color', '#b91c1c').text('<?php echo esc_js(__('Please enter an email address.', 'shotgun-golf-pro')); ?>');
                            return;
                        }

                        $btn.prop('disabled', true);
                        $spinner.addClass('is-active');
                        $notice.css('color', '#475569').text('<?php echo esc_js(__('Dispatching test email...', 'shotgun-golf-pro')); ?>');

                        $.post(ajaxUrl, {
                            action: 'golf_send_test_email',
                            nonce: adminNonce,
                            template_key: templateKey,
                            recipient: recipient,
                            event_id: activeEventId
                        }, function(res) {
                            $btn.prop('disabled', false);
                            $spinner.removeClass('is-active');
                            if (res && res.success) {
                                $notice.css('color', '#15803d').text('✓ ' + (res.data.message || 'Test email dispatched!'));
                            } else {
                                $notice.css('color', '#b91c1c').text('✕ ' + (res.data.message || 'Failed to dispatch email.'));
                            }
                        }).fail(function() {
                            $btn.prop('disabled', false);
                            $spinner.removeClass('is-active');
                            $notice.css('color', '#b91c1c').text('✕ <?php echo esc_js(__('Server error occurred.', 'shotgun-golf-pro')); ?>');
                        });
                    });
                });
                </script>
            <?php else: ?>

            <?php
            $can_online = Shotgun_Pro_Gate::can_accept_online_payments();
            if (!$can_online) {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo Shotgun_Pro_Gate::render_upgrade_card(
                    esc_html__('Unlock Online Payments: Stripe & PayPal', 'shotgun-golf-pro'),
                    esc_html__('Enable instant credit card, Apple Pay, Google Pay, and PayPal payments for foursomes and corporate sponsors directly into your organization bank accounts. Eliminate 5%-10% platform cuts taken by third-party tournament vendors.', 'shotgun-golf-pro'),
                    esc_html__('PRO FEATURE', 'shotgun-golf-pro')
                );
            }
            ?>

            <form method="post" action="options.php">
                <?php
                settings_fields('shotgun_pro_golf_settings_group');
                ?>
                <table class="form-table">
                    <tr>
                        <th colspan="2" style="padding-top:14px; border-bottom:1px solid #cbd5e1;">
                            <h3 style="margin:0; font-size:16px; color:#123e25; display:flex; align-items:center; gap:8px;">
                                <span class="dashicons dashicons-money-alt" style="color:#c99738;"></span>
                                <?php esc_html_e('Payment Gateways & Processing', 'shotgun-golf-pro'); ?>
                                <?php if (!$can_online): ?>
                                    <span style="background:#c99738; color:#0d2818; font-size:10px; font-weight:800; padding:2px 8px; border-radius:4px; text-transform:uppercase;">Pro Only</span>
                                <?php endif; ?>
                            </h3>
                        </th>
                    </tr>

                    <tr>
                        <th scope="row"><?php esc_html_e('Payment Currency', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <select name="shotgun_pro_golf_settings[currency]" class="regular-text">
                                <?php
                                $cur = strtoupper($settings['currency'] ?? 'USD');
                                foreach (['USD' => 'USD ($)', 'CAD' => 'CAD ($)', 'GBP' => 'GBP (£)', 'EUR' => 'EUR (€)', 'AUD' => 'AUD ($)'] as $c_code => $c_label) {
                                    printf('<option value="%s" %s>%s</option>', esc_attr($c_code), selected($cur, $c_code, false), esc_html($c_label));
                                }
                                ?>
                            </select>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row"><?php esc_html_e('Test Mode (Sandbox)', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="shotgun_pro_golf_settings[test_mode]" value="1" <?php checked(!empty($settings['test_mode'])); ?>>
                                <?php esc_html_e('Enable Sandbox Test Mode (Simulate transactions without charging real accounts)', 'shotgun-golf-pro'); ?>
                            </label>
                        </td>
                    </tr>

                    <!-- Stripe Configuration -->
                    <tr>
                        <th colspan="2" style="background:#f8fafc; padding:10px 14px; font-weight:700; color:#1e293b;">
                            <?php esc_html_e('Stripe Credit Card Settings', 'shotgun-golf-pro'); ?>
                        </th>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Stripe Test Publishable Key', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <input type="text" name="shotgun_pro_golf_settings[stripe_test_pk]" value="<?php echo esc_attr($settings['stripe_test_pk'] ?? ''); ?>" class="large-text" placeholder="pk_test_..." <?php disabled(!$can_online); ?>>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Stripe Test Secret Key', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <input type="password" name="shotgun_pro_golf_settings[stripe_test_sk]" value="<?php echo esc_attr($settings['stripe_test_sk'] ?? ''); ?>" class="large-text" placeholder="sk_test_..." <?php disabled(!$can_online); ?>>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Stripe Live Publishable Key', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <input type="text" name="shotgun_pro_golf_settings[stripe_live_pk]" value="<?php echo esc_attr($settings['stripe_live_pk'] ?? ''); ?>" class="large-text" placeholder="pk_live_..." <?php disabled(!$can_online); ?>>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Stripe Live Secret Key', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <input type="password" name="shotgun_pro_golf_settings[stripe_live_sk]" value="<?php echo esc_attr($settings['stripe_live_sk'] ?? ''); ?>" class="large-text" placeholder="sk_live_..." <?php disabled(!$can_online); ?>>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Stripe Webhook Secret', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <input type="password" name="shotgun_pro_golf_settings[stripe_webhook_secret]" value="<?php echo esc_attr($settings['stripe_webhook_secret'] ?? ''); ?>" class="large-text" placeholder="whsec_..." <?php disabled(!$can_online); ?>>
                            <p class="description"><?php
                                echo wp_kses_post(sprintf(
                                    /* translators: %s: webhook URL */
                                    __('Configure in Stripe Dashboard with webhook endpoint: <code>%s</code>', 'shotgun-golf-pro'),
                                    esc_url(rest_url('golf/v1/stripe-webhook'))
                                )); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Direct Bank Transfer (Stripe ACH)', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="shotgun_pro_golf_settings[enable_stripe_ach]" value="1" <?php checked(!isset($settings['enable_stripe_ach']) || !empty($settings['enable_stripe_ach'])); ?> <?php disabled(!$can_online); ?>>
                                <strong><?php esc_html_e('Enable US Direct Bank Transfer (ACH via Stripe)', 'shotgun-golf-pro'); ?></strong>
                            </label>
                            <p class="description" style="margin-top:4px;">
                                <?php esc_html_e('Accepts US bank accounts with Stripe\'s flat 0.8% capped at $5.00 maximum fee. Highly recommended for corporate sponsor tiers ($2,500 – $10,000) to avoid 3% card interchange fees.', 'shotgun-golf-pro'); ?>
                            </p>
                        </td>
                    </tr>

                    <!-- PayPal Configuration -->
                    <tr>
                        <th colspan="2" style="background:#f8fafc; padding:10px 14px; font-weight:700; color:#1e293b;">
                            <?php esc_html_e('PayPal Smart Buttons Settings', 'shotgun-golf-pro'); ?>
                        </th>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Enable PayPal', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="shotgun_pro_golf_settings[enable_paypal]" value="1" <?php checked(!empty($settings['enable_paypal'])); ?> <?php disabled(!$can_online); ?>>
                                <?php esc_html_e('Enable PayPal checkout in registration modal (Supports PayPal digital wallet and Pay Later)', 'shotgun-golf-pro'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('PayPal Sandbox Client ID', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <input type="text" name="shotgun_pro_golf_settings[paypal_sandbox_client_id]" value="<?php echo esc_attr($settings['paypal_sandbox_client_id'] ?? ''); ?>" class="large-text" placeholder="Sandbox Client ID" <?php disabled(!$can_online); ?>>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('PayPal Sandbox Secret', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <input type="password" name="shotgun_pro_golf_settings[paypal_sandbox_secret]" value="<?php echo esc_attr($settings['paypal_sandbox_secret'] ?? ''); ?>" class="large-text" placeholder="Sandbox Secret" <?php disabled(!$can_online); ?>>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('PayPal Live Client ID', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <input type="text" name="shotgun_pro_golf_settings[paypal_live_client_id]" value="<?php echo esc_attr($settings['paypal_live_client_id'] ?? ''); ?>" class="large-text" placeholder="Live Client ID" <?php disabled(!$can_online); ?>>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('PayPal Live Secret', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <input type="password" name="shotgun_pro_golf_settings[paypal_live_secret]" value="<?php echo esc_attr($settings['paypal_live_secret'] ?? ''); ?>" class="large-text" placeholder="Live Secret" <?php disabled(!$can_online); ?>>
                        </td>
                    </tr>

                    <!-- Offline / Pay by Check Settings -->
                    <tr>
                        <th colspan="2" style="padding-top:24px; border-top:1px solid #cbd5e1;">
                            <h3 style="margin:0; font-size:16px; color:#123e25; display:flex; align-items:center; gap:8px;">
                                <span class="dashicons dashicons-email-alt" style="color:#c99738;"></span>
                                <?php esc_html_e('Pay by Check & Offline RSVP Instructions', 'shotgun-golf-pro'); ?>
                            </h3>
                            <p class="description" style="margin-top:4px;">
                                <?php esc_html_e('Allows participants to reserve registration spots and remit payment by physical check or at the registration desk on tournament morning.', 'shotgun-golf-pro'); ?>
                            </p>
                        </th>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Enable Pay by Check Option', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="shotgun_pro_golf_settings[enable_check_payments]" value="1" <?php checked(!empty($settings['enable_check_payments']) || !$can_online); ?>>
                                <?php esc_html_e('Offer "Pay by Check / Cash at Registration Desk" during participant checkout', 'shotgun-golf-pro'); ?>
                            </label>
                            <?php if (!$can_online): ?>
                                <p class="description" style="color:#0d2818; font-weight:600;"><?php esc_html_e('(Always active in Free Starter mode).', 'shotgun-golf-pro'); ?></p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Make Check Payable To', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <input type="text" name="shotgun_pro_golf_settings[check_payable_to]" value="<?php echo esc_attr($settings['check_payable_to'] ?? get_bloginfo('name')); ?>" class="large-text" placeholder="e.g. Acme Charity Foundation">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Check Mailing Address', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <textarea name="shotgun_pro_golf_settings[check_mailing_address]" rows="3" class="large-text" placeholder="123 Charity Way&#10;Suite 400&#10;Atlanta, GA 30303"><?php echo esc_textarea($settings['check_mailing_address'] ?? ''); ?></textarea>
                            <p class="description"><?php esc_html_e('Full postal address printed on registration confirmations and participant receipts.', 'shotgun-golf-pro'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Check Due Date / Memo Notes', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <input type="text" name="shotgun_pro_golf_settings[check_due_notes]" value="<?php echo esc_attr($settings['check_due_notes'] ?? 'Please mail check within 14 days of registration or bring to morning check-in desk.'); ?>" class="large-text">
                        </td>
                    </tr>

                    <!-- Donor Covers Processing Fee (Offset) Settings -->
                    <tr>
                        <th colspan="2" style="padding-top:24px; border-top:1px solid #cbd5e1;">
                            <h3 style="margin:0; font-size:16px; color:#123e25; display:flex; align-items:center; gap:8px;">
                                <span class="dashicons dashicons-heart" style="color:#e11d48;"></span>
                                <?php esc_html_e('Donor Covers Processing Fee (Offset)', 'shotgun-golf-pro'); ?>
                            </h3>
                            <p class="description" style="margin-top:4px;">
                                <?php esc_html_e('Give participants and sponsors the option to add an offset fee (typically 3%) at checkout so 100% of their package payment goes directly toward your tournament cause. Over 80% of charity golf participants gladly check this box.', 'shotgun-golf-pro'); ?>
                            </p>
                        </th>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Enable Donor Fee Offset', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="shotgun_pro_golf_settings[enable_fee_offset]" value="1" <?php checked(!isset($settings['enable_fee_offset']) || !empty($settings['enable_fee_offset'])); ?>>
                                <strong><?php esc_html_e('Display "Add 3% to cover processing fees" checkbox during participant checkout', 'shotgun-golf-pro'); ?></strong>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Fee Offset Percentage (%)', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <input type="number" step="0.1" min="0.5" max="10.0" name="shotgun_pro_golf_settings[fee_offset_percent]" value="<?php echo esc_attr($settings['fee_offset_percent'] ?? 3.0); ?>" class="small-text" style="width:80px;"> %
                            <p class="description"><?php esc_html_e('Percentage added to subtotal when donor opts in (standard credit card processing fee is 2.9% to 3.0%). Recorded cleanly in financial audits as a fee offset.', 'shotgun-golf-pro'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Secondary Givelify Donation URL', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <input type="url" name="shotgun_pro_golf_settings[givelify_url]" value="<?php echo esc_attr($settings['givelify_url'] ?? ''); ?>" class="large-text" placeholder="https://www.givelify.com/...">
                            <p class="description"><?php esc_html_e('Optional external donation link for supporters making direct donations without registering for golf.', 'shotgun-golf-pro'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Frontend Staff Passcode / PIN', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <div style="display:flex; align-items:center; gap:8px;">
                                <input type="password" id="settingsStaffPinInput" name="shotgun_pro_golf_settings[staff_pin]" value="<?php echo esc_attr($settings['staff_pin'] ?? WP_Charity_Golf_Admin::get_staff_pin()); ?>" class="regular-text" style="font-family:monospace; font-size:16px; letter-spacing:2px; width:130px;" placeholder="e.g. 7492" maxlength="12">
                                <button type="button" class="button" id="btnToggleSettingsPin" title="<?php esc_attr_e('Show / Hide PIN', 'shotgun-golf-pro'); ?>">
                                    <span class="dashicons dashicons-visibility" style="margin-top:3px;"></span>
                                </button>
                                <button type="button" class="button" id="btnGenerateSettingsPin" title="<?php esc_attr_e('Generate Random 4-Digit PIN', 'shotgun-golf-pro'); ?>">
                                    <span class="dashicons dashicons-randomize" style="margin-top:3px;"></span> <?php esc_html_e('Generate Random', 'shotgun-golf-pro'); ?>
                                </button>
                            </div>
                            <p class="description">
                                <?php
                                echo wp_kses_post(sprintf(
                                    /* translators: 1: dashboard kiosk link url, 2: dashboard kiosk link text */
                                    __('Passcode used by committee volunteers to unlock the Frontend Check-In & Scoring Kiosk at <a href="%1$s" target="_blank"><code>%2$s</code></a> without requiring a WordPress administrator account.', 'shotgun-golf-pro'),
                                    esc_url(WP_Charity_Golf_CPT::get_frontend_dashboard_url()),
                                    esc_html(WP_Charity_Golf_CPT::get_frontend_dashboard_url())
                                )); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Operations Kiosk Display Mode', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <fieldset>
                                <label style="display:block; margin-bottom:8px;">
                                    <input type="radio" name="shotgun_pro_golf_settings[kiosk_display_mode]" value="standard" <?php checked(($settings['kiosk_display_mode'] ?? 'standard'), 'standard'); ?>>
                                    <strong><?php esc_html_e('Standard Theme Mode', 'shotgun-golf-pro'); ?></strong> &mdash; 
                                    <span class="description"><?php esc_html_e('Renders inside your active theme with the standard header, navigation, and footer. (Great for desktop testing & page builders).', 'shotgun-golf-pro'); ?></span>
                                </label>
                                <label style="display:block;">
                                    <input type="radio" name="shotgun_pro_golf_settings[kiosk_display_mode]" value="standalone" <?php checked(($settings['kiosk_display_mode'] ?? 'standard'), 'standalone'); ?>>
                                    <strong><?php esc_html_e('Dedicated Tablet Canvas (App Mode)', 'shotgun-golf-pro'); ?></strong> &mdash; 
                                    <span class="description"><?php esc_html_e('Edge-to-edge fullscreen app layout that strips theme header/footer for distraction-free check-in on iPads & tablets. (Recommended for tournament day).', 'shotgun-golf-pro'); ?></span>
                                </label>
                            </fieldset>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Public Tournament Page', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <?php
                            wp_dropdown_pages([
                                'name'              => 'shotgun_pro_golf_settings[public_page_id]',
                                'selected'          => (int) ($settings['public_page_id'] ?? WP_Charity_Golf_CPT::get_public_page_id()),
                                'show_option_none'  => esc_html__('-- Auto Detect [golf_tournament_page] --', 'shotgun-golf-pro'),
                                'option_none_value' => '0',
                                'class'             => 'regular-text',
                            ]);
                            ?>
                            <p class="description"><?php esc_html_e('Select the WordPress page where the public tournament and registration shortcode is published.', 'shotgun-golf-pro'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Operations Kiosk Page', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <?php
                            wp_dropdown_pages([
                                'name'              => 'shotgun_pro_golf_settings[kiosk_page_id]',
                                'selected'          => (int) ($settings['kiosk_page_id'] ?? WP_Charity_Golf_CPT::get_kiosk_page_id()),
                                'show_option_none'  => esc_html__('-- Auto Detect [golf_tournament_dashboard] --', 'shotgun-golf-pro'),
                                'option_none_value' => '0',
                                'class'             => 'regular-text',
                            ]);
                            ?>
                            <p class="description"><?php esc_html_e('Select the WordPress page used by committee volunteers for check-in and live scoring.', 'shotgun-golf-pro'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th colspan="2" style="padding-top:28px; border-top:1px solid #cbd5e1;">
                            <h3 style="margin:0; font-size:16px; color:#123e25; display:flex; align-items:center; gap:8px;">
                                <span class="dashicons dashicons-email-alt" style="color:#c99738;"></span>
                                <?php esc_html_e('Organizer &amp; Committee Email Notifications', 'shotgun-golf-pro'); ?>
                            </h3>
                            <p class="description" style="margin-top:4px;">
                                <?php esc_html_e('Configure tournament directors and committee members who receive instant notification alerts when sponsors, players, or waitlist requests register.', 'shotgun-golf-pro'); ?>
                            </p>
                        </th>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Committee Notification Emails', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <textarea name="shotgun_pro_golf_settings[notification_emails]" rows="3" class="large-text code" placeholder="director@charity.org, committee@charity.org, sponsors@charity.org"><?php echo esc_textarea($settings['notification_emails'] ?? ''); ?></textarea>
                            <p class="description">
                                <?php
                                echo wp_kses_post(sprintf(
                                    /* translators: %s: administrator email */
                                    __('Enter one or more committee email addresses separated by commas or line breaks. If left blank, alerts default to the WordPress administrator email (<code>%s</code>). Note: Individual tournaments can override these addresses in their Golf Event settings.', 'shotgun-golf-pro'),
                                    esc_html(get_option('admin_email'))
                                )); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Notification Triggers', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <fieldset style="display:flex; flex-direction:column; gap:8px;">
                                <label>
                                    <input type="checkbox" name="shotgun_pro_golf_settings[notify_on_sponsorship]" value="1" <?php checked(!isset($settings['notify_on_sponsorship']) || !empty($settings['notify_on_sponsorship'])); ?>>
                                    <strong><?php esc_html_e('Corporate Sponsorships', 'shotgun-golf-pro'); ?></strong> &mdash; <span class="description"><?php esc_html_e('Alert committee when high-value sponsors register, including direct links to download vector logos.', 'shotgun-golf-pro'); ?></span>
                                </label>
                                <label>
                                    <input type="checkbox" name="shotgun_pro_golf_settings[notify_on_player_registration]" value="1" <?php checked(!isset($settings['notify_on_player_registration']) || !empty($settings['notify_on_player_registration'])); ?>>
                                    <strong><?php esc_html_e('Player &amp; Team Registrations', 'shotgun-golf-pro'); ?></strong> &mdash; <span class="description"><?php esc_html_e('Alert committee when individual golfers and foursome captains register.', 'shotgun-golf-pro'); ?></span>
                                </label>
                                <label>
                                    <input type="checkbox" name="shotgun_pro_golf_settings[notify_on_waitlist]" value="1" <?php checked(!isset($settings['notify_on_waitlist']) || !empty($settings['notify_on_waitlist'])); ?>>
                                    <strong><?php esc_html_e('Standby Waitlist Requests', 'shotgun-golf-pro'); ?></strong> &mdash; <span class="description"><?php esc_html_e('Alert committee immediately when a sold-out tournament receives a new standby waitlist entry.', 'shotgun-golf-pro'); ?></span>
                                </label>
                            </fieldset>
                        </td>
                    </tr>
                    <tr>
                        <th colspan="2" style="padding-top:28px; border-top:1px solid #cbd5e1;">
                            <h3 style="margin:0; font-size:16px; color:#123e25; display:flex; align-items:center; gap:8px;">
                                <span class="dashicons dashicons-text-page" style="color:#c99738;"></span>
                                <?php esc_html_e('501(c)(3) Charitable Tax Substantiation & Compliance', 'shotgun-golf-pro'); ?>
                            </h3>
                            <p class="description" style="margin-top:4px;">
                                <?php esc_html_e('Configure your nonprofit entity and IRS-compliant written disclosure rules for player receipts, financial auditing, and donor records.', 'shotgun-golf-pro'); ?>
                            </p>
                        </th>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Organization Legal Name', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <input type="text" name="shotgun_pro_golf_settings[tax_org_name]" value="<?php echo esc_attr($settings['tax_org_name'] ?? get_bloginfo('name')); ?>" class="large-text" placeholder="e.g. Kappa Alpha Psi Foundation of Douglasville, Inc.">
                            <p class="description"><?php esc_html_e('Legal name of the 501(c)(3) nonprofit or foundation as registered with the IRS.', 'shotgun-golf-pro'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Organization Logo (Hero, Kiosk, Modal &amp; Emails)', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <?php $global_logo_url = $settings['email_logo_url'] ?? ''; ?>
                            <div class="sgp-logo-uploader-wrap" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                                <input type="url" name="shotgun_pro_golf_settings[email_logo_url]" id="settings_email_logo_url" value="<?php echo esc_url($global_logo_url); ?>" class="regular-text sgp-logo-url-input" placeholder="https://example.org/wp-content/uploads/logo.png">
                                <button type="button" class="button button-secondary sgp-btn-upload-logo" onclick="if(window.sgpOpenLogoUploader) window.sgpOpenLogoUploader(this);">
                                    <span class="dashicons dashicons-format-image" style="margin-top:3px;"></span> <?php esc_html_e('Upload / Select Logo', 'shotgun-golf-pro'); ?>
                                </button>
                                <button type="button" class="button sgp-btn-clear-logo" onclick="if(window.sgpClearLogoUploader) window.sgpClearLogoUploader(this);" style="<?php echo empty($global_logo_url) ? 'display:none;' : ''; ?>">
                                    <?php esc_html_e('Remove', 'shotgun-golf-pro'); ?>
                                </button>
                                <div class="sgp-logo-preview-box" style="<?php echo empty($global_logo_url) ? 'display:none;' : 'display:inline-flex;'; ?> align-items:center; justify-content:center; background:#0f172a; padding:6px 12px; border-radius:6px; border:1px solid #cbd5e1;">
                                    <img src="<?php echo esc_url($global_logo_url); ?>" alt="" style="max-height:42px; max-width:160px; width:auto; height:auto; display:block;">
                                </div>
                            </div>
                            <p class="description"><?php esc_html_e('Default organization crest/logo displayed on the Tournament Hero, Checkout Modal, Volunteer Kiosk, Captain Portal, and Official Emails.', 'shotgun-golf-pro'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Federal Tax ID (EIN)', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <input type="text" name="shotgun_pro_golf_settings[tax_ein]" value="<?php echo esc_attr($settings['tax_ein'] ?? ''); ?>" class="regular-text" placeholder="XX-XXXXXXX" style="font-family:monospace; width:180px;">
                            <p class="description"><?php esc_html_e('Federal Employer Identification Number displayed on official tax deductible donation receipts.', 'shotgun-golf-pro'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Fair Market Value (FMV) per Golfer', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <div style="display:flex; align-items:center; gap:6px;">
                                <span style="font-weight:700;">$</span>
                                <input type="number" step="0.01" name="shotgun_pro_golf_settings[tax_fmv_per_golfer]" value="<?php echo esc_attr($settings['tax_fmv_per_golfer'] ?? '100.00'); ?>" class="regular-text" style="width:120px;">
                                <span class="description"><?php esc_html_e('USD per golfer slot', 'shotgun-golf-pro'); ?></span>
                            </div>
                            <p class="description"><?php esc_html_e('Good faith estimate of goods & services provided to each player (green fee, golf cart, awards banquet meal, and tournament gift bag). Under IRS guidelines, the tax-deductible contribution is the total registration price minus (golfers &times; FMV).', 'shotgun-golf-pro'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('IRS Written Disclosure Statement', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <textarea name="shotgun_pro_golf_settings[tax_disclosure_notes]" rows="3" class="large-text"><?php echo esc_textarea($settings['tax_disclosure_notes'] ?? __('In accordance with IRS Section 170(f)(8), no goods or services were provided in exchange for this contribution other than those specified above. Retain this receipt for your income tax records.', 'shotgun-golf-pro')); ?></textarea>
                            <p class="description"><?php esc_html_e('Required statutory disclosure printed on all golfer receipts and captain portals.', 'shotgun-golf-pro'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Authorized Treasurer / Executive Director Signature Image', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <?php $tax_sig_url = $settings['tax_signature_url'] ?? ''; ?>
                            <div class="sgp-logo-uploader-wrap" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                                <input type="url" name="shotgun_pro_golf_settings[tax_signature_url]" id="settings_tax_signature_url" value="<?php echo esc_url($tax_sig_url); ?>" class="regular-text sgp-logo-url-input" placeholder="https://example.org/wp-content/uploads/signature.png">
                                <button type="button" class="button button-secondary sgp-btn-upload-logo" onclick="if(window.sgpOpenLogoUploader) window.sgpOpenLogoUploader(this);">
                                    <span class="dashicons dashicons-format-image" style="margin-top:3px;"></span> <?php esc_html_e('Upload / Select Signature', 'shotgun-golf-pro'); ?>
                                </button>
                                <button type="button" class="button sgp-btn-clear-logo" onclick="if(window.sgpClearLogoUploader) window.sgpClearLogoUploader(this);" style="<?php echo empty($tax_sig_url) ? 'display:none;' : ''; ?>">
                                    <?php esc_html_e('Remove', 'shotgun-golf-pro'); ?>
                                </button>
                                <div class="sgp-logo-preview-box" style="<?php echo empty($tax_sig_url) ? 'display:none;' : 'display:inline-flex;'; ?> align-items:center; justify-content:center; background:#ffffff; padding:6px 12px; border-radius:6px; border:1px solid #cbd5e1;">
                                    <img src="<?php echo esc_url($tax_sig_url); ?>" alt="" style="max-height:42px; max-width:180px; width:auto; height:auto; display:block;">
                                </div>
                            </div>
                            <p class="description"><?php esc_html_e('Optional PNG or JPEG signature image embedded above the signature line on official 501(c)(3) PDF tax receipts. Recommended: 300 × 80 px transparent PNG or white-background JPEG.', 'shotgun-golf-pro'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Authorized Signer Name &amp; Title', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <input type="text" name="shotgun_pro_golf_settings[tax_signer_title]" value="<?php echo esc_attr($settings['tax_signer_title'] ?? ''); ?>" class="regular-text" placeholder="<?php esc_attr_e('e.g. Robert Vance, Foundation Treasurer', 'shotgun-golf-pro'); ?>">
                            <p class="description"><?php esc_html_e('Displayed below the organization name in the Authorized Charity Representative block on PDF tax receipts.', 'shotgun-golf-pro'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('PDF Tax Receipt Attachments', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <?php if (Shotgun_Pro_Gate::can_use_pdf_receipts()) : ?>
                                <label>
                                    <input type="checkbox" name="shotgun_pro_golf_settings[attach_pdf_receipt]" value="1" <?php checked(!isset($settings['attach_pdf_receipt']) || !empty($settings['attach_pdf_receipt'])); ?>>
                                    <strong><?php esc_html_e('Automatically attach official PDF tax receipt to emails', 'shotgun-golf-pro'); ?></strong>
                                </label>
                            <?php else : ?>
                                <label style="opacity:0.65;">
                                    <input type="checkbox" disabled>
                                    <strong><?php esc_html_e('Automatically attach official PDF tax receipt to emails', 'shotgun-golf-pro'); ?></strong>
                                    <span style="display:inline-block; background:#c99738; color:#0d2818; font-size:10px; font-weight:800; padding:2px 6px; border-radius:3px; margin-left:6px;">PRO</span>
                                </label>
                                <p style="margin:6px 0 0;"><a href="<?php echo esc_url(Shotgun_Pro_Gate::get_upgrade_url()); ?>" style="font-weight:700; color:#123e25;"><?php esc_html_e('Upgrade to Shotgun Golf Pro to unlock automated IRS 501(c)(3) PDF tax receipt attachments &rarr;', 'shotgun-golf-pro'); ?></a></p>
                            <?php endif; ?>
                            <p class="description"><?php esc_html_e('Compiles a standalone, IRS § 170(f)(8) & § 6115 compliant PDF receipt and attaches it to registration confirmations and payment cleared notices. Donors can also download this PDF anytime from their Captain Portal.', 'shotgun-golf-pro'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th colspan="2" style="padding-top:28px; border-top:1px solid #cbd5e1;">
                            <h3 style="margin:0; font-size:16px; color:#123e25; display:flex; align-items:center; gap:8px;">
                                <span class="dashicons dashicons-shield" style="color:#c99738;"></span>
                                <?php esc_html_e('Privacy, Telemetry &amp; Security Options', 'shotgun-golf-pro'); ?>
                            </h3>
                            <p class="description" style="margin-top:4px;">
                                <?php esc_html_e('Configure external integrations, diagnostic communications, and privacy compliance preferences.', 'shotgun-golf-pro'); ?>
                            </p>
                        </th>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Freemius Opt-Out', 'shotgun-golf-pro'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="shotgun_pro_golf_settings[freemius_opt_out]" value="1" <?php checked(!empty($settings['freemius_opt_out'])); ?>>
                                <strong><?php esc_html_e('Disable Freemius SDK and external telemetry', 'shotgun-golf-pro'); ?></strong>
                            </label>
                            <p class="description"><?php esc_html_e('When checked, the Freemius SDK will not initialize and all telemetry/licensing calls to external servers are completely bypassed.', 'shotgun-golf-pro'); ?></p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(__('Save Tournament Settings', 'shotgun-golf-pro'), 'primary'); ?>
            </form>

            <hr style="margin: 35px 0 25px; border-color: #cbd5e1;">

            <!-- Pre-Flight System Health & Diagnostics Card -->
            <div class="card" style="max-width: 100%; padding: 24px 28px; border-left: 4px solid #c99738; background: #ffffff; box-shadow: 0 2px 6px rgba(0,0,0,0.05); border-radius: 6px; margin-bottom: 25px;" id="golfHealthCard">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 14px;">
                    <h2 style="margin: 0; display: flex; align-items: center; gap: 10px; font-size: 18px; color: #0f172a;">
                        <span class="dashicons dashicons-heart" style="color: #c99738; font-size: 24px; width: 24px; height: 24px;"></span>
                        <?php esc_html_e('Pre-Flight System Health & Diagnostics', 'shotgun-golf-pro'); ?>
                    </h2>
                    <button type="button" class="button button-secondary" id="btnRunDiagnostics" onclick="runGolfLiveDiagnostics();">
                        <span class="dashicons dashicons-update" style="margin-top: 3px;" id="diagSpinIcon"></span> <span id="diagBtnText"><?php esc_html_e('Run Live Diagnostics Now', 'shotgun-golf-pro'); ?></span>
                    </button>
                </div>
                <p style="color: #475569; font-size: 14px; line-height: 1.5; margin: 0 0 20px;">
                    <?php esc_html_e('Automated pre-tournament checklist verifying payment gateways, webhooks, SSL encryption, server permissions, and operational pages.', 'shotgun-golf-pro'); ?>
                </p>

                <div id="golfDiagnosticsList" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(310px, 1fr)); gap: 14px;">
                    <?php 
                    $checks = self::run_system_health_checks();
                    foreach ($checks as $chk): 
                        $status_color = $chk['status'] === 'pass' ? '#166534' : ($chk['status'] === 'warning' ? '#b45309' : '#b91c1c');
                        $status_bg    = $chk['status'] === 'pass' ? '#f0fdf4' : ($chk['status'] === 'warning' ? '#fffbeb' : '#fef2f2');
                        $status_border= $chk['status'] === 'pass' ? '#bbf7d0' : ($chk['status'] === 'warning' ? '#fde68a' : '#fecaca');
                        $badge_bg     = $chk['status'] === 'pass' ? '#166534' : ($chk['status'] === 'warning' ? '#d97706' : '#dc2626');
                    ?>
                        <div class="diag-card" style="background: <?php echo esc_attr($status_bg); ?>; border: 1px solid <?php echo esc_attr($status_border); ?>; border-radius: 8px; padding: 14px 16px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                                <strong style="font-size: 14px; color: #0f172a;"><?php echo esc_html($chk['label']); ?></strong>
                                <span class="badge" style="background: <?php echo esc_attr($badge_bg); ?>; color: #fff; font-size: 10px; padding: 2px 7px; border-radius: 4px; text-transform: uppercase;">
                                    <?php echo esc_html($chk['status']); ?>
                                </span>
                            </div>
                            <p style="margin: 0; font-size: 12px; color: <?php echo esc_attr($status_color); ?>; line-height: 1.4;">
                                <?php echo esc_html($chk['message']); ?>
                            </p>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Demo Field & Onboarding Wizard Evaluation Card -->
            <div class="card" style="max-width: 100%; padding: 24px 28px; border-left: 4px solid #123e25; background: #ffffff; box-shadow: 0 2px 6px rgba(0,0,0,0.05); border-radius: 6px;">
                <h2 style="margin-top: 0; display: flex; align-items: center; gap: 10px; font-size: 18px; color: #0f172a;">
                    <span class="dashicons dashicons-admin-tools" style="color: #123e25; font-size: 24px; width: 24px; height: 24px;"></span>
                    <?php esc_html_e('Quick-Start Wizard & Demo Field Evaluation Tools', 'shotgun-golf-pro'); ?>
                </h2>
                <p style="color: #475569; font-size: 14px; line-height: 1.6; max-width: 820px; margin-bottom: 20px;">
                    <?php esc_html_e('Designed for committee reviews, staging demos, and marketplace evaluations. Use the 5-step Quick-Start Wizard to rapidly configure an outing, or instantly populate an authentic 144-player field with $18.6k in contributions to test tablet check-ins, hole assignments, and post-event scoring.', 'shotgun-golf-pro'); ?>
                </p>

                <div style="display: flex; flex-wrap: wrap; gap: 14px; align-items: center;">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=shotgun-golf-pro-wizard')); ?>" class="button button-primary" style="background: #123e25; border-color: #0b2617; font-weight: 600; padding: 6px 16px; height: auto; font-size: 14px;">
                        <span class="dashicons dashicons-controls-play" style="margin-top: 3px;"></span> <?php esc_html_e('Launch 5-Step Setup Wizard', 'shotgun-golf-pro'); ?>
                    </a>

                    <?php
                    $active_event_id = WP_Charity_Golf_CPT::get_active_event_id();
                    $has_existing_paid = !empty(get_posts([
                        'post_type'      => 'golf_registration',
                        'post_status'    => 'publish',
                        'posts_per_page' => 1,
                        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                        'meta_query'     => [
                            ['key' => '_golf_event_id', 'value' => $active_event_id],
                            ['key' => '_golf_payment_status', 'value' => 'paid'],
                        ],
                    ]));
                    ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display: inline-block;">
                        <input type="hidden" name="action" value="shotgun_seed_demo">
                        <?php wp_nonce_field('shotgun_seed_demo_nonce'); ?>
                        <input type="hidden" name="event_id" value="<?php echo esc_attr($active_event_id); ?>">
                        <button type="submit" class="button button-secondary" style="font-weight: 600; padding: 6px 16px; height: auto; font-size: 14px;">
                            <span class="dashicons dashicons-database-import" style="margin-top: 3px;"></span> <?php esc_html_e('Seed 144-Player Demo Field ($18.6k)', 'shotgun-golf-pro'); ?>
                        </button>
                        <?php if ($has_existing_paid): ?>
                            <label style="display:block; margin-top:8px; font-size:12px; color:#b32d2e; font-weight:600;">
                                <input type="checkbox" name="confirm_overwrite" value="1">
                                <?php esc_html_e('Confirm overwrite of live paid registrations', 'shotgun-golf-pro'); ?>
                            </label>
                        <?php endif; ?>
                    </form>

                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display: inline-block;" onsubmit="return confirm('<?php echo esc_js(__('Are you sure you want to clear all registrations and scores for this tournament? This cannot be undone.', 'shotgun-golf-pro')); ?>');">
                        <input type="hidden" name="action" value="shotgun_clear_demo">
                        <?php wp_nonce_field('shotgun_clear_demo_nonce'); ?>
                        <input type="hidden" name="event_id" value="<?php echo esc_attr($active_event_id); ?>">
                        <button type="submit" class="button button-link-delete" style="color: #b32d2e; font-weight: 600; text-decoration: underline; padding: 6px 14px; cursor: pointer; border: none; background: none; font-size: 13px;">
                            <?php esc_html_e('Clear Registrations (Reset for Live Event)', 'shotgun-golf-pro'); ?>
                        </button>
                    </form>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Display activation onboarding notice & error banners
     */
    public static function display_activation_notice(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice query parameter.
        if (isset($_GET['error']) && sanitize_key(wp_unslash($_GET['error'])) === 'seed_has_existing_registrations') {
            ?>
            <div class="notice notice-error is-dismissible">
                <p><strong><span class="dashicons dashicons-warning" style="color:#b45309; margin-top:2px;"></span> <?php esc_html_e('Seeding Blocked:', 'shotgun-golf-pro'); ?></strong> <?php esc_html_e('This tournament already contains live paid registrations. To protect actual donor records, demo data cannot be seeded over real participants without checking "Confirm overwrite of live paid registrations".', 'shotgun-golf-pro'); ?></p>
            </div>
            <?php
        }

        if (get_transient('shotgun_pro_golf_activation_notice')) {
            delete_transient('shotgun_pro_golf_activation_notice');
            $public_url = WP_Charity_Golf_CPT::get_public_tournament_url();
            $kiosk_url  = WP_Charity_Golf_CPT::get_frontend_dashboard_url();
            $wizard_url = admin_url('admin.php?page=shotgun-golf-pro-wizard');
            ?>
            <div class="notice notice-success is-dismissible" style="border-left-color: #123e25;">
                <p style="font-size:15px; margin-bottom:6px;"><strong><span class="dashicons dashicons-yes-alt" style="color:#123e25; margin-top:2px;"></span> <?php esc_html_e('Tournament Engine Active & Configured', 'shotgun-golf-pro'); ?></strong></p>
                <p style="margin-bottom:10px;"><?php esc_html_e('From registration to the 18th hole. Turnkey charity golf outings, tiered sponsorships & event-day tablet check-in.', 'shotgun-golf-pro'); ?></p>
                <p>
                    <a href="<?php echo esc_url($wizard_url); ?>" class="button button-primary" style="background:#123e25; border-color:#0b2617; margin-right:8px;"><?php esc_html_e('Quick-Start Wizard', 'shotgun-golf-pro'); ?></a>
                    <a href="<?php echo esc_url($public_url); ?>" target="_blank" class="button button-secondary" style="margin-right:8px;"><?php esc_html_e('View Tournament Page ↗', 'shotgun-golf-pro'); ?></a>
                    <a href="<?php echo esc_url($kiosk_url); ?>" target="_blank" class="button button-secondary"><?php esc_html_e('Launch Volunteer Kiosk ↗', 'shotgun-golf-pro'); ?></a>
                </p>
            </div>
            <?php
        }

        // Warning banner if kiosk PIN is still set to factory default '1234'
        $settings = get_option('shotgun_pro_golf_settings', []);
        if (current_user_can('manage_options') && !empty($settings['staff_pin']) && $settings['staff_pin'] === '1234') {
            $settings_url = admin_url('admin.php?page=shotgun-golf-pro&tab=settings');
            ?>
            <div class="notice notice-warning is-dismissible" style="border-left-color: #f59e0b;">
                <p style="font-size:14px; margin-bottom:4px;">
                    <strong><span class="dashicons dashicons-shield-alt" style="color:#d97706; margin-top:2px;"></span> <?php esc_html_e('Security Notice: Volunteer Tablet Passcode is set to default (1234)', 'shotgun-golf-pro'); ?></strong>
                </p>
                <p style="margin-bottom:8px;"><?php esc_html_e('Your operations kiosk terminal is currently using the factory default passcode "1234". To prevent unauthorized check-in access on event day, please set a custom 4-to-8 digit PIN code.', 'shotgun-golf-pro'); ?></p>
                <p><a href="<?php echo esc_url($settings_url); ?>" class="button button-secondary"><?php esc_html_e('Change Volunteer Passcode in Settings →', 'shotgun-golf-pro'); ?></a></p>
            </div>
            <?php
        }
    }

    /**
     * Get staff passcode configured in settings
     * If unset, generates and persists an unpredictable random 4-digit PIN (avoids factory 1234)
     */
    public static function get_staff_pin(): string {
        $settings = get_option('shotgun_pro_golf_settings', []);
        if (!empty($settings['staff_pin'])) {
            return (string) $settings['staff_pin'];
        }
        $random_pin = (string) wp_rand(2000, 9999);
        $settings['staff_pin'] = $random_pin;
        update_option('shotgun_pro_golf_settings', $settings);
        return $random_pin;
    }

    /**
     * Generate secure HMAC token for staff cookie
     * Bound to a rotating server-side random secret token to prevent deterministic offline replay
     */
    public static function get_staff_auth_token(): string {
        $pin = self::get_staff_pin();
        $secret = get_option('shotgun_staff_secret_token');
        if (empty($secret)) {
            $secret = wp_generate_password(32, true, true);
            update_option('shotgun_staff_secret_token', $secret);
        }
        return hash_hmac('sha256', 'golf_staff_' . $pin . '_' . $secret, wp_salt('auth'));
    }

    /**
     * Check if current user is authorized as staff (via WP role or valid PIN cookie)
     */
    public static function is_staff_authorized(): bool {
        $cookie_path   = defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/';
        $cookie_domain = defined('COOKIE_DOMAIN') && COOKIE_DOMAIN ? COOKIE_DOMAIN : '';

        // If URL explicitly requests locking (?lock=1 or ?action=lock), engage lock
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only kiosk terminal locking action.
        if (isset($_GET['lock']) || (isset($_GET['action']) && sanitize_key(wp_unslash($_GET['action'])) === 'lock')) {
            setcookie('golf_staff_auth', '', time() - 3600, $cookie_path, $cookie_domain, is_ssl(), true);
            setcookie('golf_kiosk_locked', '1', time() + (24 * 3600), $cookie_path, $cookie_domain, is_ssl(), false);
            $_COOKIE['golf_kiosk_locked'] = '1';
            unset($_COOKIE['golf_staff_auth']);
            return false;
        }

        // If kiosk has been explicitly locked by staff/admin, enforce PIN authentication
        if (!empty($_COOKIE['golf_kiosk_locked'])) {
            if (!empty($_COOKIE['golf_staff_auth'])) {
                $cookie_token = sanitize_text_field(wp_unslash($_COOKIE['golf_staff_auth']));
                $expected     = self::get_staff_auth_token();
                if (hash_equals($expected, $cookie_token)) {
                    // Valid unlock token present: clear the locked flag
                    setcookie('golf_kiosk_locked', '', time() - 3600, $cookie_path, $cookie_domain, is_ssl(), false);
                    unset($_COOKIE['golf_kiosk_locked']);
                    return true;
                }
            }
            return false;
        }

        if (current_user_can('edit_posts')) {
            return true;
        }

        if (!empty($_COOKIE['golf_staff_auth'])) {
            $cookie_token = sanitize_text_field(wp_unslash($_COOKIE['golf_staff_auth']));
            $expected     = self::get_staff_auth_token();
            if (hash_equals($expected, $cookie_token)) {
                return true;
            }
        }
        return false;
    }

    /**
     * AJAX: Staff PIN Login for Frontend Kiosk
     * Features IP rate-limiting (5 fails -> 15 min lockout) and security audit logging
     */
    public static function ajax_staff_login(): void {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'wp_golf_kiosk_nonce') && !wp_verify_nonce($nonce, 'wp_golf_admin_nonce')) {
            wp_send_json_error(['message' => __('Security check failed. Please refresh the page.', 'shotgun-golf-pro')]);
        }

        // IP-based Rate Limiting & Lockout against PIN brute-force (5 attempts / 15 mins)
        $raw_ip            = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
        $ip                = filter_var($raw_ip, FILTER_VALIDATE_IP) ? $raw_ip : '127.0.0.1';
        $transient_key     = 'shotgun_pin_fails_' . md5($ip);
        $lockout_transient = 'shotgun_pin_lockout_' . md5($ip);

        if (get_transient($lockout_transient)) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log(sprintf('[Shotgun Golf Pro Security] Rejected passcode attempt from locked-out IP %s.', $ip));
            }
            wp_send_json_error([
                'message' => __('Terminal temporarily locked out due to excessive failed passcode attempts. Please wait 15 minutes before retrying or sign in with an administrator account.', 'shotgun-golf-pro'),
                'locked'  => true,
            ], 429);
        }

        $attempts = (int) get_transient($transient_key);
        $pin      = trim(sanitize_text_field(wp_unslash($_POST['pin'] ?? '')));
        $expected = trim(self::get_staff_pin());

        if (!empty($expected) && hash_equals($expected, $pin)) {
            delete_transient($transient_key);
            delete_transient($lockout_transient);

            $token         = self::get_staff_auth_token();
            $expire        = time() + (24 * 3600); // 24 hours
            $cookie_path   = defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/';
            $cookie_domain = defined('COOKIE_DOMAIN') && COOKIE_DOMAIN ? COOKIE_DOMAIN : '';
            $is_ssl        = is_ssl();

            // Set authorized auth token
            setcookie('golf_staff_auth', $token, $expire, $cookie_path, $cookie_domain, $is_ssl, true);
            $_COOKIE['golf_staff_auth'] = $token;

            // Clear the explicit locked flag
            setcookie('golf_kiosk_locked', '', time() - 3600, $cookie_path, $cookie_domain, $is_ssl, false);
            unset($_COOKIE['golf_kiosk_locked']);

            wp_send_json_success(['message' => __('Passcode verified. Welcome to Operations Kiosk!', 'shotgun-golf-pro')]);
        } else {
            $new_attempts = $attempts + 1;
            set_transient($transient_key, $new_attempts, 15 * MINUTE_IN_SECONDS);
            $remaining = max(0, 5 - $new_attempts);

            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log(sprintf('[Shotgun Golf Pro Security] Failed kiosk passcode attempt from IP %s. Attempt %d of 5.', $ip, $new_attempts));
            }

            if ($new_attempts >= 5) {
                set_transient($lockout_transient, 1, 15 * MINUTE_IN_SECONDS);
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                    error_log(sprintf('[Shotgun Golf Pro Security] Kiosk terminal locked out for IP %s after 5 consecutive failures.', $ip));
                }
                wp_send_json_error([
                    'message' => __('Too many incorrect passcode attempts. Terminal locked for 15 minutes for security. Please try again later or sign in with an administrator account.', 'shotgun-golf-pro'),
                    'locked'  => true,
                ], 429);
            }

            $error_msg = sprintf(
                /* translators: %d: remaining passcode attempts */
                _n(
                    'Incorrect passcode. %d attempt remaining before temporary lockout.',
                    'Incorrect passcode. %d attempts remaining before temporary lockout.',
                    $remaining,
                    'shotgun-golf-pro'
                ),
                $remaining
            );

            wp_send_json_error([
                'message'   => $error_msg,
                'remaining' => $remaining,
            ]);
        }
    }

    /**
     * AJAX: Staff PIN Logout / Terminal Lock
     * Rotates staff secret token to immediately invalidate all distributed active sessions
     */
    public static function ajax_staff_logout(): void {
        $cookie_path   = defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/';
        $cookie_domain = defined('COOKIE_DOMAIN') && COOKIE_DOMAIN ? COOKIE_DOMAIN : '';
        $is_ssl        = is_ssl();

        // Rotate server secret token to revoke all existing cookies
        delete_option('shotgun_staff_secret_token');

        // Clear auth token
        setcookie('golf_staff_auth', '', time() - 3600, $cookie_path, $cookie_domain, $is_ssl, true);
        unset($_COOKIE['golf_staff_auth']);

        // Set explicit locked flag (expires in 24 hours)
        setcookie('golf_kiosk_locked', '1', time() + (24 * 3600), $cookie_path, $cookie_domain, $is_ssl, false);
        $_COOKIE['golf_kiosk_locked'] = '1';

        wp_send_json_success(['message' => __('Kiosk locked successfully', 'shotgun-golf-pro')]);
    }

    /**
     * AJAX: Offline Kiosk Mode Batch Check-in Queue Sync
     * Processes check-ins queued while terminal was offline; updates records and invalidates stats cache
     */
    public static function ajax_kiosk_batch_sync(): void {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'wp_golf_admin_nonce') && !wp_verify_nonce($nonce, 'wp_golf_kiosk_nonce')) {
            wp_send_json_error(['message' => __('Security check failed', 'shotgun-golf-pro')], 403);
        }
        if (!self::is_staff_authorized()) {
            wp_send_json_error(['message' => __('Unauthorized', 'shotgun-golf-pro')], 403);
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Processed and validated as JSON payload in loop below.
        $queue_raw = isset($_POST['queue']) ? wp_unslash($_POST['queue']) : '[]';
        $queue     = is_array($queue_raw) ? $queue_raw : json_decode((string) $queue_raw, true);

        if (!is_array($queue) || empty($queue)) {
            wp_send_json_success(['synced_count' => 0, 'message' => __('Queue is empty', 'shotgun-golf-pro')]);
        }

        $synced_count = 0;
        $affected_events = [];

        foreach ($queue as $item) {
            if (!is_array($item)) {
                continue;
            }
            $reg_id    = absint($item['reg_id'] ?? 0);
            $checked   = !empty($item['checked']) ? 1 : 0;
            $client_ts = sanitize_text_field((string) ($item['timestamp'] ?? ''));

            if ($reg_id > 0 && get_post_type($reg_id) === 'golf_registration') {
                update_post_meta($reg_id, '_golf_checked_in', $checked);
                update_post_meta($reg_id, '_golf_checked_in_synced_at', current_time('mysql'));
                if ($client_ts) {
                    update_post_meta($reg_id, '_golf_checked_in_offline_ts', $client_ts);
                }
                $event_id = (int) get_post_meta($reg_id, '_golf_event_id', true) ?: WP_Charity_Golf_CPT::get_active_event_id();
                $affected_events[$event_id] = true;
                $synced_count++;
            }
        }

        foreach (array_keys($affected_events) as $eid) {
            WP_Charity_Golf_CPT::invalidate_event_stats_cache($eid);
        }

        $active_eid = WP_Charity_Golf_CPT::get_active_event_id();
        $stats      = WP_Charity_Golf_CPT::get_event_dashboard_stats($active_eid);

        wp_send_json_success([
            'synced_count' => $synced_count,
            'stats'        => [
                'checked_in'    => $stats['checked_in'],
                'total_players' => $stats['total_players'],
            ],
            'message'      => sprintf(
                /* translators: %d: number of synced check-ins */
                _n('Successfully synced %d offline check-in.', 'Successfully synced %d offline check-ins.', $synced_count, 'shotgun-golf-pro'),
                $synced_count
            ),
        ]);
    }

    /**
     * AJAX: Reset / Regenerate Staff PIN (Administrators only)
     * Rotates shotgun_staff_secret_token to revoke all existing sessions
     */
    public static function ajax_reset_staff_pin(): void {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'wp_golf_admin_nonce') && !wp_verify_nonce($nonce, 'wp_golf_kiosk_nonce')) {
            wp_send_json_error(['message' => __('Security verification failed. Please refresh the page.', 'shotgun-golf-pro')], 403);
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Unauthorized. Only administrators can reset the kiosk passcode.', 'shotgun-golf-pro')], 403);
        }

        $custom_pin = sanitize_text_field(wp_unslash($_POST['pin'] ?? ''));
        $is_random  = !empty($_POST['random']) || empty($custom_pin);

        if ($is_random) {
            $new_pin = (string) wp_rand(2000, 9999);
        } else {
            if (!preg_match('/^[0-9]{4,8}$/', $custom_pin)) {
                wp_send_json_error(['message' => __('PIN must be between 4 and 8 numeric digits.', 'shotgun-golf-pro')]);
            }
            if (in_array($custom_pin, ['1234', '0000', '1111', '12345678'], true)) {
                wp_send_json_error(['message' => __('Trivial passcodes (like 1234 or 0000) are not permitted.', 'shotgun-golf-pro')]);
            }
            $new_pin = $custom_pin;
        }

        $settings = get_option('shotgun_pro_golf_settings', []);
        $settings['staff_pin'] = $new_pin;
        update_option('shotgun_pro_golf_settings', $settings);

        // Rotate server secret token to immediately revoke distributed active sessions
        $new_secret = wp_generate_password(32, true, true);
        update_option('shotgun_staff_secret_token', $new_secret);

        // Security audit log
        $current_user = wp_get_current_user();
        $server_ip    = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        if (defined('WP_DEBUG') && WP_DEBUG) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log(sprintf(
                '[Shotgun Golf Pro Security] Staff PIN reset by administrator "%s" (ID: %d) from IP %s. Session secret rotated.',
                $current_user->user_login ?? 'unknown',
                $current_user->ID ?? 0,
                $server_ip
            ));
        }

        wp_send_json_success([
            'pin'     => $new_pin,
            'message' => __('Passcode updated successfully. Active volunteer sessions have been rotated.', 'shotgun-golf-pro'),
        ]);
    }

    /**
     * AJAX: Toggle Check-in status
     */
    public static function ajax_toggle_checkin(): void {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'wp_golf_admin_nonce') && !wp_verify_nonce($nonce, 'wp_golf_kiosk_nonce')) {
            wp_send_json_error(['message' => 'Security check failed'], 403);
        }
        if (!self::is_staff_authorized()) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
        }
        $reg_id  = absint(wp_unslash($_POST['reg_id'] ?? 0));
        $checked = !empty($_POST['checked']) ? 1 : 0;
        update_post_meta($reg_id, '_golf_checked_in', $checked);
        $event_id = (int) get_post_meta($reg_id, '_golf_event_id', true) ?: WP_Charity_Golf_CPT::get_active_event_id();
        WP_Charity_Golf_CPT::invalidate_event_stats_cache($event_id);
        wp_send_json_success(['reg_id' => $reg_id, 'checked_in' => $checked]);
    }

    /**
     * AJAX: Toggle Payment Status (e.g. Check Received)
     */
    public static function ajax_toggle_payment_status(): void {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'wp_golf_admin_nonce') && !wp_verify_nonce($nonce, 'wp_golf_kiosk_nonce') && !wp_verify_nonce($nonce, 'golf_admin_nonce')) {
            wp_send_json_error(['message' => 'Security check failed'], 403);
        }
        if (!self::is_staff_authorized()) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
        }
        $reg_id = absint(wp_unslash($_POST['reg_id'] ?? 0));
        if (!$reg_id) {
            wp_send_json_error(['message' => 'Invalid registration ID'], 400);
        }

        $check_number = isset($_POST['check_number']) ? sanitize_text_field(wp_unslash($_POST['check_number'])) : '';
        $admin_notes  = isset($_POST['admin_notes']) ? sanitize_text_field(wp_unslash($_POST['admin_notes'])) : '';

        $current_status = get_post_meta($reg_id, '_golf_payment_status', true);
        $is_currently_paid = in_array($current_status, ['completed', 'paid', 'succeeded'], true);
        $new_status = $is_currently_paid ? 'pending_check' : 'paid';

        update_post_meta($reg_id, '_golf_payment_status', $new_status);
        $receipt_res = [];

        if ($new_status === 'paid') {
            update_post_meta($reg_id, '_golf_payment_received_at', current_time('mysql'));
            if (!empty($check_number)) {
                update_post_meta($reg_id, '_golf_check_number', $check_number);
            }
            // Automatically dispatch official 501(c)(3) tax receipt and roster access link
            if (class_exists('WP_Charity_Golf_API')) {
                $receipt_res = WP_Charity_Golf_API::send_offline_payment_cleared_receipt($reg_id, $check_number, $admin_notes);
            }
        } else {
            delete_post_meta($reg_id, '_golf_payment_received_at');
        }

        $amount = (float) get_post_meta($reg_id, '_golf_total_amount', true) ?: (float) get_post_meta($reg_id, '_golf_amount_paid', true);
        $event_id = (int) get_post_meta($reg_id, '_golf_event_id', true) ?: WP_Charity_Golf_CPT::get_active_event_id();
        WP_Charity_Golf_CPT::invalidate_event_stats_cache($event_id);

        $saved_check = get_post_meta($reg_id, '_golf_check_number', true);

        wp_send_json_success([
            'reg_id'         => $reg_id,
            'payment_status' => $new_status,
            'is_paid'        => ($new_status === 'paid'),
            'amount_fmt'     => number_format($amount, 2),
            'check_number'   => $saved_check,
            'receipt_sent'   => !empty($receipt_res['success']),
            'recipient'      => $receipt_res['recipient'] ?? '',
            'message'        => !empty($receipt_res['message']) ? $receipt_res['message'] : ''
        ]);
    }

    /**
     * AJAX: Resend 501(c)(3) Tax Receipt & Roster Link Email
     */
    public static function ajax_resend_tax_receipt(): void {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'wp_golf_admin_nonce') && !wp_verify_nonce($nonce, 'golf_admin_nonce')) {
            wp_send_json_error(['message' => 'Security check failed'], 403);
        }
        if (!self::is_staff_authorized()) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
        }
        $reg_id = absint(wp_unslash($_POST['reg_id'] ?? 0));
        if (!$reg_id) {
            wp_send_json_error(['message' => 'Invalid registration ID'], 400);
        }

        if (!class_exists('WP_Charity_Golf_API')) {
            wp_send_json_error(['message' => 'API class unavailable'], 500);
        }

        $res = WP_Charity_Golf_API::send_offline_payment_cleared_receipt($reg_id, '', '', true);
        if (!empty($res['success'])) {
            wp_send_json_success($res);
        } else {
            wp_send_json_error($res);
        }
    }

    /**
     * AJAX: Save Starting Hole
     */
    public static function ajax_save_hole(): void {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'wp_golf_admin_nonce') && !wp_verify_nonce($nonce, 'wp_golf_kiosk_nonce')) {
            wp_send_json_error(['message' => 'Security check failed'], 403);
        }
        if (!self::is_staff_authorized()) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
        }
        $reg_id = absint(wp_unslash($_POST['reg_id'] ?? 0));
        $hole   = sanitize_text_field(wp_unslash($_POST['hole'] ?? ''));
        update_post_meta($reg_id, '_golf_starting_hole', $hole);
        $event_id = (int) get_post_meta($reg_id, '_golf_event_id', true) ?: WP_Charity_Golf_CPT::get_active_event_id();
        WP_Charity_Golf_CPT::invalidate_event_stats_cache($event_id);
        wp_send_json_success(['reg_id' => $reg_id, 'hole' => $hole]);
    }

    /**
     * AJAX: Save Scores & Awards from Frontend Kiosk
     */
    public static function ajax_save_awards(): void {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'wp_golf_admin_nonce') && !wp_verify_nonce($nonce, 'wp_golf_kiosk_nonce')) {
            wp_send_json_error(['message' => 'Security check failed'], 403);
        }
        if (!self::is_staff_authorized()) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
        }
        $event_id = absint(wp_unslash($_POST['event_id'] ?? WP_Charity_Golf_CPT::get_active_event_id()));
        if (!$event_id) {
            wp_send_json_error(['message' => 'Invalid event ID'], 400);
        }

        $awards = [
            'champ_team'        => sanitize_text_field(wp_unslash($_POST['champ_team'] ?? '')),
            'champ_score'       => sanitize_text_field(wp_unslash($_POST['champ_score'] ?? '')),
            'second_team'       => sanitize_text_field(wp_unslash($_POST['second_team'] ?? '')),
            'second_score'      => sanitize_text_field(wp_unslash($_POST['second_score'] ?? '')),
            'third_team'        => sanitize_text_field(wp_unslash($_POST['third_team'] ?? '')),
            'third_score'       => sanitize_text_field(wp_unslash($_POST['third_score'] ?? '')),
            'longest_drive'     => sanitize_text_field(wp_unslash($_POST['longest_drive'] ?? '')),
            'closest_pin'       => sanitize_text_field(wp_unslash($_POST['closest_pin'] ?? '')),
            'scorecard_url'     => esc_url_raw(wp_unslash($_POST['scorecard_url'] ?? '')),
            'photo_gallery_url' => esc_url_raw(wp_unslash($_POST['photo_gallery_url'] ?? '')),
            'impact_note'       => sanitize_text_field(wp_unslash($_POST['impact_note'] ?? '')),
        ];
        update_post_meta($event_id, '_golf_awards_data', $awards);
        WP_Charity_Golf_CPT::invalidate_event_stats_cache($event_id);

        if (!empty($_POST['event_status'])) {
            $status = sanitize_text_field(wp_unslash($_POST['event_status']));
            if (in_array($status, ['upcoming', 'closed', 'completed'], true)) {
                update_post_meta($event_id, '_golf_event_status', $status);
            }
        }

        wp_send_json_success([
            'message' => __('Scores & Awards updated and published successfully!', 'shotgun-golf-pro'),
            'awards'  => $awards,
            'status'  => get_post_meta($event_id, '_golf_event_status', true),
        ]);
    }

    /**
     * AJAX Endpoint: Run System Health Diagnostics
     */
    public static function ajax_run_diagnostics(): void {
        check_ajax_referer('wp_golf_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
        }
        $checks = self::run_system_health_checks();
        wp_send_json_success(['checks' => $checks]);
    }

    /**
     * Comprehensive System Health & Diagnostics Engine
     */
    public static function run_system_health_checks(): array {
        $settings = get_option('shotgun_pro_golf_settings', []);
        $checks = [];

        // 1. Stripe API Connection Test
        $is_test = !empty($settings['test_mode']);
        $secret_key = $is_test ? ($settings['stripe_test_sk'] ?? '') : ($settings['stripe_live_sk'] ?? '');

        if (empty($secret_key)) {
            $checks['stripe'] = [
                'status'  => 'warning',
                'label'   => __('Stripe Payment Processor', 'shotgun-golf-pro'),
                'message' => __('No secret API key configured. Plugin is operating in simulated sandbox mode.', 'shotgun-golf-pro'),
            ];
        } else {
            $start_time = microtime(true);
            $response = wp_remote_get('https://api.stripe.com/v1/balance', [
                'headers' => ['Authorization' => 'Bearer ' . $secret_key],
                'timeout' => 8,
            ]);
            $latency = round((microtime(true) - $start_time) * 1000);

            if (is_wp_error($response)) {
                $checks['stripe'] = [
                    'status'  => 'fail',
                    'label'   => __('Stripe Payment Processor', 'shotgun-golf-pro'),
                    /* translators: %s: error message */
                    'message' => sprintf(__('Connection failed: %s', 'shotgun-golf-pro'), $response->get_error_message()),
                ];
            } else {
                $code = wp_remote_retrieve_response_code($response);
                if ($code === 200) {
                    $checks['stripe'] = [
                        'status'  => 'pass',
                        'label'   => __('Stripe Payment Processor', 'shotgun-golf-pro'),
                        /* translators: 1: mode name, 2: latency in milliseconds */
                        'message' => sprintf(__('Authenticated with Stripe API (%1$s, %2$dms latency).', 'shotgun-golf-pro'), $is_test ? 'Test Mode' : 'Live Mode', $latency),
                    ];
                } else {
                    $body = json_decode(wp_remote_retrieve_body($response), true);
                    $err_msg = $body['error']['message'] ?? ('HTTP ' . $code);
                    $checks['stripe'] = [
                        'status'  => 'fail',
                        'label'   => __('Stripe Payment Processor', 'shotgun-golf-pro'),
                        /* translators: 1: status code, 2: error message */
                        'message' => sprintf(__('Stripe rejected key (%1$s): %2$s', 'shotgun-golf-pro'), $code, $err_msg),
                    ];
                }
            }
        }

        // 2. Stripe Webhook Reachability
        $wh_secret = $settings['stripe_webhook_secret'] ?? '';
        if (empty($wh_secret)) {
            $checks['webhook'] = [
                'status'  => 'warning',
                'label'   => __('Stripe Webhook Listener', 'shotgun-golf-pro'),
                'message' => __('Webhook secret not configured. Set whsec_... for instant background settlement.', 'shotgun-golf-pro'),
            ];
        } else {
            $checks['webhook'] = [
                'status'  => 'pass',
                'label'   => __('Stripe Webhook Listener', 'shotgun-golf-pro'),
                /* translators: %s: webhook rest URL */
                'message' => sprintf(__('Active listener endpoint: %s', 'shotgun-golf-pro'), esc_url(rest_url('golf/v1/stripe-webhook'))),
            ];
        }

        // 3. SSL / HTTPS Security
        $is_ssl = is_ssl() || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        $checks['ssl'] = [
            'status'  => $is_ssl ? 'pass' : 'warning',
            'label'   => __('SSL / HTTPS Security', 'shotgun-golf-pro'),
            'message' => $is_ssl 
                ? __('Active and secure. Camera QR scanning and Stripe payment encryption fully enabled.', 'shotgun-golf-pro')
                : __('HTTPS is not detected. Note: Tablet camera QR scanning requires HTTPS on iOS/Android devices.', 'shotgun-golf-pro'),
        ];

        // 4. Permalinks & REST API
        $permalinks = get_option('permalink_structure');
        $checks['permalinks'] = [
            'status'  => !empty($permalinks) ? 'pass' : 'fail',
            'label'   => __('REST API & Permalinks', 'shotgun-golf-pro'),
            'message' => !empty($permalinks)
                /* translators: %s: permalink structure */
                ? sprintf(__('Pretty permalinks enabled ("%s"). REST endpoints operational.', 'shotgun-golf-pro'), esc_html($permalinks))
                : __('Plain permalinks detected. Please enable Post name permalinks in Settings &rarr; Permalinks.', 'shotgun-golf-pro'),
        ];

        // 5. Uploads Directory Writable
        $upload_dir = wp_upload_dir();
        $is_writable = wp_is_writable($upload_dir['basedir']);
        $checks['uploads'] = [
            'status'  => $is_writable ? 'pass' : 'fail',
            'label'   => __('Media Uploads Directory', 'shotgun-golf-pro'),
            'message' => $is_writable
                /* translators: %s: uploads directory URL */
                ? sprintf(__('Uploads folder is writable: %s', 'shotgun-golf-pro'), esc_html($upload_dir['baseurl']))
                : __('Uploads folder is not writable. High-res vector logo uploads may fail.', 'shotgun-golf-pro'),
        ];

        // 6. Core Pages Assigned
        $public_id = (int) ($settings['public_page_id'] ?? WP_Charity_Golf_CPT::get_public_page_id());
        $kiosk_id  = (int) ($settings['kiosk_page_id'] ?? WP_Charity_Golf_CPT::get_kiosk_page_id());
        $public_ok = $public_id && get_post_status($public_id) === 'publish';
        $kiosk_ok  = $kiosk_id && get_post_status($kiosk_id) === 'publish';

        $checks['pages'] = [
            'status'  => ($public_ok && $kiosk_ok) ? 'pass' : 'warning',
            'label'   => __('Core Tournament Pages', 'shotgun-golf-pro'),
            'message' => ($public_ok && $kiosk_ok)
                /* translators: 1: public page ID, 2: kiosk page ID */
                ? sprintf(__('Public Page (#%1$d) and Operations Kiosk (#%2$d) published and mapped.', 'shotgun-golf-pro'), $public_id, $kiosk_id)
                : __('One or more core tournament pages are missing or unassigned.', 'shotgun-golf-pro'),
        ];

        // 7. Organizer & Committee Notifications
        $org_emails = WP_Charity_Golf_CPT::get_organizer_notification_emails();
        $is_custom_emails = !empty($settings['notification_emails']);
        $checks['organizer_emails'] = [
            'status'  => $is_custom_emails ? 'pass' : 'warning',
            'label'   => __('Committee Email Alerts', 'shotgun-golf-pro'),
            'message' => $is_custom_emails
                /* translators: 1: count of recipients, 2: comma separated emails */
                ? sprintf(__('Alerts configured for %1$d committee recipient(s): %2$s', 'shotgun-golf-pro'), count($org_emails), esc_html(implode(', ', $org_emails)))
                /* translators: %s: administrator email */
                : sprintf(__('No dedicated committee email list configured. Alerts currently route to WordPress site admin (%s).', 'shotgun-golf-pro'), esc_html(get_option('admin_email'))),
        ];

        return $checks;
    }

    /**
     * AJAX: Promote Standby Waitlist Entry & Send 48h Invitation
     */
    public static function ajax_promote_waitlist(): void {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'wp_golf_admin_nonce')) {
            wp_send_json_error(['message' => 'Security check failed'], 403);
        }
        if (!self::is_staff_authorized()) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
        }

        $reg_id = absint(wp_unslash($_POST['reg_id'] ?? 0));
        if (!$reg_id || get_post_type($reg_id) !== 'golf_registration') {
            wp_send_json_error(['message' => 'Invalid registration ID'], 400);
        }

        $event_id    = (int) get_post_meta($reg_id, '_golf_event_id', true) ?: WP_Charity_Golf_CPT::get_active_event_id();
        $token       = wp_generate_password(24, false);
        $name        = get_post_meta($reg_id, '_golf_purchaser_name', true);
        $email       = get_post_meta($reg_id, '_golf_purchaser_email', true);
        $pkg_id      = get_post_meta($reg_id, '_golf_package_id', true);
        $packages    = WP_Charity_Golf_CPT::get_event_packages($event_id);
        $pkg_name    = isset($packages[$pkg_id]) ? $packages[$pkg_id]['name'] : ($pkg_id ? ucfirst($pkg_id) : 'Tournament Package');
        $slots       = (int) get_post_meta($reg_id, '_golf_player_slots', true) ?: 1;

        update_post_meta($reg_id, '_golf_waitlist_token', $token);
        update_post_meta($reg_id, '_golf_waitlist_status', 'invited');
        update_post_meta($reg_id, '_golf_waitlist_invited_at', current_time('timestamp'));

        $public_url   = WP_Charity_Golf_CPT::get_public_tournament_url($event_id);
        $checkout_url = add_query_arg([
            'promote_token' => $token,
            'waitlist_id'   => $reg_id,
        ], $public_url);

        self::send_waitlist_promotion_email($reg_id, $event_id, $name, $email, $pkg_name, $slots, $checkout_url);

        wp_send_json_success([
            /* translators: %s: recipient email address */
            'message'      => sprintf(__('Checkout invitation sent to %s. Spot held for 48 hours.', 'shotgun-golf-pro'), $email),
            'checkout_url' => $checkout_url,
            'reg_id'       => $reg_id,
            'invited_at'   => gmdate('M j, g:ia', current_time('timestamp')),
        ]);
    }

    /**
     * Send waitlist checkout promotion email
     */
    private static function send_waitlist_promotion_email(int $reg_id, int $event_id, string $name, string $email, string $pkg_name, int $slots, string $checkout_url): void {
        $event_title = get_the_title($event_id) ?: __('Charity Golf Tournament', 'shotgun-golf-pro');
        $colors      = WP_Charity_Golf_CPT::get_event_colors($event_id);
        $primary     = esc_attr($colors['primary'] ?? '#123e25');
        $accent      = esc_attr($colors['accent'] ?? '#c99738');

        $subject = sprintf(
            /* translators: %s: tournament title */
            esc_html__('Spot Opened Up! Complete Registration for %s', 'shotgun-golf-pro'),
            $event_title
        );

        $btn = WP_Charity_Golf_Email::button(
            __('Claim Your Spot & Complete Checkout →', 'shotgun-golf-pro'),
            $checkout_url,
            [
                'color'        => $primary,
                'border_color' => $accent,
                'text_color'   => '#ffffff',
                'align'        => 'center',
            ]
        );

        $hold_warning = "
        <div style='font-size:13px; font-weight:800; color:#92400e; text-transform:uppercase; letter-spacing:0.5px;'>⏰ " . __('48-Hour Reservation Hold', 'shotgun-golf-pro') . "</div>
        <div style='font-size:15px; font-weight:700; color:#78350f; margin:4px 0 6px;'>" . sprintf(
            /* translators: %s: expiration timestamp */
            esc_html__('Hold Expires: %s', 'shotgun-golf-pro'),
            date_i18n('l, F j, Y 	 g:i A', strtotime('+48 hours'))
        ) . "</div>
        <div style='font-size:12px; color:#92400e; line-height:1.4;'>" . __('If checkout is not completed within 48 hours, your hold will release automatically to the next golfer in queue.', 'shotgun-golf-pro') . "</div>";
        $hold_card = WP_Charity_Golf_Email::callout($hold_warning, 'warning');

        $status_badge = WP_Charity_Golf_Email::badge(__('Hold Active • 48 Hours', 'shotgun-golf-pro'), 'warning');

        $content_html = "
            <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='margin-bottom:20px; border-bottom:1px solid #f1f5f9; padding-bottom:14px;'>
                <tr>
                    <td align='left' valign='middle'>
                        <div style='font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.5px;'>" . __('Waitlist Promotion Notice', 'shotgun-golf-pro') . "</div>
                        <div style='font-size:18px; font-weight:800; color:#0f172a;'>" . __('Priority Spot Released!', 'shotgun-golf-pro') . "</div>
                    </td>
                    <td align='right' valign='middle'>{$status_badge}</td>
                </tr>
            </table>

            <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 14px;'>Dear <strong>" . esc_html($name) . "</strong>,</p>
            <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 18px;'>
                " . sprintf(
                    /* translators: 1: package name, 2: event title */
                    esc_html__('Great news! A spot has just opened up for your %1$s in the %2$s. Because you were on our priority standby list, we have reserved this spot for you.', 'shotgun-golf-pro'),
                    '<strong>' . esc_html($pkg_name) . '</strong>',
                    '<strong>' . esc_html($event_title) . '</strong>'
                ) . "
            </p>

            <div style='background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:16px; margin:20px 0;'>
                <div style='font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; margin-bottom:4px;'>" . __('Reserved Package Tier:', 'shotgun-golf-pro') . "</div>
                <div style='font-size:16px; color:#0f172a; font-weight:700;'>" . esc_html($pkg_name) . " (" . intval($slots) . " " . __('Golfer(s)', 'shotgun-golf-pro') . ")</div>
            </div>

            {$hold_card}
            {$btn}

            <p style='font-size:12px; color:#64748b; margin:20px 0 0; text-align:center;'>
                " . __('Direct checkout link:', 'shotgun-golf-pro') . " <a href='" . esc_url($checkout_url) . "' style='color:#2563eb; word-break:break-all;'>" . esc_html($checkout_url) . "</a>
            </p>";

        $preheader = sprintf(
            /* translators: %s: tournament title */
            __('A spot has opened up for %s — your 48-hour reservation hold is active', 'shotgun-golf-pro'),
            $event_title
        );

        $body = WP_Charity_Golf_Email::render([
            'event_id'      => $event_id,
            'preheader'     => $preheader,
            'title'         => $event_title,
            'content_html'  => $content_html,
            'primary_color' => $primary,
            'accent_color'  => $accent,
        ]);

        WP_Charity_Golf_Email::send($email, $subject, $body);
    }

    /**
     * AJAX: Convert Waitlist Entry to Active Registration
     */
    public static function ajax_convert_waitlist(): void {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'wp_golf_admin_nonce')) {
            wp_send_json_error(['message' => 'Security check failed'], 403);
        }
        if (!self::is_staff_authorized()) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
        }

        $reg_id = absint(wp_unslash($_POST['reg_id'] ?? 0));
        if (!$reg_id) {
            wp_send_json_error(['message' => 'Invalid registration ID'], 400);
        }

        update_post_meta($reg_id, '_golf_is_waitlist', 0);
        update_post_meta($reg_id, '_golf_waitlist_status', 'converted');
        update_post_meta($reg_id, '_golf_payment_status', 'completed');
        update_post_meta($reg_id, '_golf_payment_method', 'manual_admin');
        update_post_meta($reg_id, '_golf_payment_received_at', current_time('mysql'));

        $event_id = (int) get_post_meta($reg_id, '_golf_event_id', true) ?: WP_Charity_Golf_CPT::get_active_event_id();
        WP_Charity_Golf_CPT::invalidate_event_stats_cache($event_id);

        wp_send_json_success(['message' => __('Waitlist entry successfully converted to active registration!', 'shotgun-golf-pro')]);
    }

    /**
     * AJAX: Delete / Remove Waitlist Entry
     */
    public static function ajax_delete_waitlist(): void {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'wp_golf_admin_nonce')) {
            wp_send_json_error(['message' => 'Security check failed'], 403);
        }
        if (!self::is_staff_authorized()) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
        }

        $reg_id = absint(wp_unslash($_POST['reg_id'] ?? 0));
        if (!$reg_id) {
            wp_send_json_error(['message' => 'Invalid registration ID'], 400);
        }

        $event_id = (int) get_post_meta($reg_id, '_golf_event_id', true) ?: WP_Charity_Golf_CPT::get_active_event_id();
        wp_delete_post($reg_id, true);
        WP_Charity_Golf_CPT::invalidate_event_stats_cache($event_id);

        wp_send_json_success(['message' => __('Waitlist entry removed.', 'shotgun-golf-pro')]);
    }

    /**
     * AJAX: Group Selected Solo/Incomplete Golfers into a House Foursome
     */
    public static function ajax_group_solo_golfers(): void {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'wp_golf_admin_nonce')) {
            wp_send_json_error(['message' => 'Security check failed'], 403);
        }
        if (!self::is_staff_authorized()) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via array_map('absint') immediately below.
        $raw_reg_ids = isset($_POST['reg_ids']) && is_array($_POST['reg_ids']) ? (array) wp_unslash($_POST['reg_ids']) : [];
        $reg_ids    = array_map('absint', $raw_reg_ids);
        $group_name = sanitize_text_field(wp_unslash($_POST['group_name'] ?? 'House Team #1'));
        $hole       = sanitize_text_field(wp_unslash($_POST['hole'] ?? ''));

        if (empty($reg_ids) || count($reg_ids) < 2) {
            wp_send_json_error(['message' => __('Please select at least 2 golfers or twosomes to group into a House Foursome.', 'shotgun-golf-pro')], 400);
        }

        $group_id = 'house_team_' . wp_generate_password(8, false);
        $cart_slots = ['Cart A', 'Cart A', 'Cart B', 'Cart B'];
        $slot_index = 0;

        foreach ($reg_ids as $r_id) {
            $cart_assign = $cart_slots[min($slot_index, 3)];
            update_post_meta($r_id, '_golf_foursome_group_id', $group_id);
            update_post_meta($r_id, '_golf_foursome_group_name', $group_name);
            update_post_meta($r_id, '_golf_cart_assignment', $cart_assign);
            if (!empty($hole)) {
                update_post_meta($r_id, '_golf_starting_hole', $hole);
            }
            $slot_index++;
        }

        $event_id = (int) get_post_meta($reg_ids[0], '_golf_event_id', true) ?: WP_Charity_Golf_CPT::get_active_event_id();
        WP_Charity_Golf_CPT::invalidate_event_stats_cache($event_id);

        wp_send_json_success([
            /* translators: 1: count of golfers, 2: group name */
            'message'    => sprintf(__('Successfully grouped %1$d golfers into "%2$s"!', 'shotgun-golf-pro'), count($reg_ids), $group_name),
            'group_id'   => $group_id,
            'group_name' => $group_name,
        ]);
    }

    /**
     * AJAX: Ungroup Solo Golfer from House Foursome
     */
    public static function ajax_ungroup_solo_golfers(): void {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'wp_golf_admin_nonce')) {
            wp_send_json_error(['message' => 'Security check failed'], 403);
        }
        if (!self::is_staff_authorized()) {
            wp_send_json_error(['message' => 'Unauthorized'], 403);
        }

        $reg_id = absint(wp_unslash($_POST['reg_id'] ?? 0));
        if (!$reg_id) {
            wp_send_json_error(['message' => 'Invalid registration ID'], 400);
        }

        delete_post_meta($reg_id, '_golf_foursome_group_id');
        delete_post_meta($reg_id, '_golf_foursome_group_name');
        delete_post_meta($reg_id, '_golf_cart_assignment');

        $event_id = (int) get_post_meta($reg_id, '_golf_event_id', true) ?: WP_Charity_Golf_CPT::get_active_event_id();
        WP_Charity_Golf_CPT::invalidate_event_stats_cache($event_id);

        wp_send_json_success(['message' => __('Golfer unpaired successfully.', 'shotgun-golf-pro')]);
    }

    /**
     * AJAX: Send Roster Completion Reminders (Bulk or Single Team)
     */
    public static function ajax_send_roster_reminders(): void {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'wp_golf_admin_nonce')) {
            wp_send_json_error(['message' => __('Security verification failed', 'shotgun-golf-pro')], 403);
        }
        if (!self::is_staff_authorized()) {
            wp_send_json_error(['message' => __('Unauthorized', 'shotgun-golf-pro')], 403);
        }

        $reg_id = absint(wp_unslash($_POST['reg_id'] ?? 0));
        $event_id = absint(wp_unslash($_POST['event_id'] ?? WP_Charity_Golf_CPT::get_active_event_id()));

        if ($reg_id > 0) {
            // Single team reminder
            $success = WP_Charity_Golf_API::send_captain_roster_reminder($reg_id);
            if ($success) {
                wp_send_json_success([
                    'message' => __('Roster completion reminder dispatched to team captain successfully!', 'shotgun-golf-pro'),
                    'reg_id'  => $reg_id,
                ]);
            } else {
                wp_send_json_error(['message' => __('Failed to send reminder. Please verify purchaser has a valid email.', 'shotgun-golf-pro')], 400);
            }
        }

        // Bulk reminders to all incomplete teams
        $incomplete = WP_Charity_Golf_CPT::get_incomplete_rosters($event_id);
        if (empty($incomplete)) {
            wp_send_json_success([
                'message' => __('All team rosters are currently 100% complete! No reminders needed.', 'shotgun-golf-pro'),
                'sent'    => 0,
            ]);
        }

        $sent_count = 0;
        foreach ($incomplete as $team) {
            if (WP_Charity_Golf_API::send_captain_roster_reminder($team['reg_id'])) {
                $sent_count++;
            }
        }

        wp_send_json_success([
            /* translators: %d: number of team captains */
            'message' => sprintf(__('Dispatched roster completion reminders to %d team captain(s)!', 'shotgun-golf-pro'), $sent_count),
            'sent'    => $sent_count,
        ]);
    }

    /**
     * AJAX: Dispatch Mobile FastPass QR Tickets (Bulk or Single Team)
     */
    public static function ajax_dispatch_fastpasses(): void {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'wp_golf_admin_nonce')) {
            wp_send_json_error(['message' => __('Security verification failed', 'shotgun-golf-pro')], 403);
        }
        if (!self::is_staff_authorized()) {
            wp_send_json_error(['message' => __('Unauthorized', 'shotgun-golf-pro')], 403);
        }

        $reg_id = absint(wp_unslash($_POST['reg_id'] ?? 0));
        $event_id = absint(wp_unslash($_POST['event_id'] ?? WP_Charity_Golf_CPT::get_active_event_id()));

        if ($reg_id > 0) {
            // Single team dispatch
            $res = WP_Charity_Golf_API::send_golfer_fastpass_email($reg_id);
            if ($res['success']) {
                wp_send_json_success([
                    /* translators: %d: number of golfers */
                    'message' => sprintf(__('Dispatched FastPass & Tee Sheet to %d golfer(s) on this team!', 'shotgun-golf-pro'), $res['sent']),
                    'sent'    => $res['sent'],
                    'sent_at' => $res['sent_at'] ?? '',
                ]);
            } else {
                wp_send_json_error(['message' => $res['message'] ?: __('Could not dispatch FastPass tickets. Ensure players have email addresses on file.', 'shotgun-golf-pro')], 400);
            }
        }

        // Bulk dispatch to all active confirmed registrations
        $all_regs = get_posts([
            'post_type'      => 'golf_registration',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            'meta_query'     => [
                [
                    'key'     => '_golf_event_id',
                    'value'   => $event_id,
                    'compare' => '=',
                ],
            ],
        ]);

        $total_sent  = 0;
        $sent_reg_ids = [];
        foreach ($all_regs as $reg) {
            if ((bool) get_post_meta($reg->ID, '_golf_is_waitlist', true)) {
                continue;
            }
            $res = WP_Charity_Golf_API::send_golfer_fastpass_email($reg->ID);
            if (!empty($res['sent'])) {
                $total_sent += $res['sent'];
                $sent_reg_ids[] = (int) $reg->ID;
            }
        }

        wp_send_json_success([
            /* translators: %d: number of fastpass tickets */
            'message'      => sprintf(__('Successfully dispatched %d Mobile FastPass & Tee Sheet emails across all tournament players!', 'shotgun-golf-pro'), $total_sent),
            'sent'         => $total_sent,
            'sent_reg_ids' => $sent_reg_ids,
            'sent_at'      => date_i18n('M j', current_time('timestamp')),
        ]);
    }

    /**
     * AJAX: Dispatch Post-Tournament Thank You & Final Leaderboard Summary (Issue #12)
     */
    public static function ajax_dispatch_post_event_summary(): void {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'wp_golf_admin_nonce')) {
            wp_send_json_error(['message' => __('Security verification failed', 'shotgun-golf-pro')], 403);
        }
        if (!self::is_staff_authorized()) {
            wp_send_json_error(['message' => __('Unauthorized', 'shotgun-golf-pro')], 403);
        }

        $event_id = absint(wp_unslash($_POST['event_id'] ?? WP_Charity_Golf_CPT::get_active_event_id()));
        $res      = WP_Charity_Golf_API::send_post_event_summary_email($event_id);

        if (!empty($res['success'])) {
            wp_send_json_success($res);
        } else {
            wp_send_json_error(['message' => $res['message'] ?? __('Failed to dispatch post-tournament summary.', 'shotgun-golf-pro')], 400);
        }
    }
}
