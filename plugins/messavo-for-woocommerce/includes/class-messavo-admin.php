<?php

defined('ABSPATH') || exit;

final class Messavo_WC_Admin {
    public static function boot(): void {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_enqueue_scripts', [self::class, 'assets']);
        add_action('wp_ajax_messavo_wc_create_pairing', [self::class, 'ajax_create_pairing']);
        add_action('admin_post_messavo_wc_save_settings', [self::class, 'save_settings']);
        add_action('admin_post_messavo_wc_device', [self::class, 'device_action']);
        add_action('admin_post_messavo_wc_compose', [self::class, 'compose']);
        add_action('admin_post_messavo_wc_resend', [self::class, 'resend']);
    }

    public static function menu(): void {
        add_menu_page(__('Messavo', 'messavo-for-woocommerce'), __('Messavo', 'messavo-for-woocommerce'), 'manage_options', 'messavo-wc', [self::class, 'overview'], 'dashicons-smartphone', 56);
        add_submenu_page('messavo-wc', __('Overview', 'messavo-for-woocommerce'), __('Overview', 'messavo-for-woocommerce'), 'manage_options', 'messavo-wc', [self::class, 'overview']);
        add_submenu_page('messavo-wc', __('Phones', 'messavo-for-woocommerce'), __('Phones', 'messavo-for-woocommerce'), 'manage_options', 'messavo-wc-phones', [self::class, 'connections']);
        add_submenu_page('messavo-wc', __('Notifications', 'messavo-for-woocommerce'), __('Notifications', 'messavo-for-woocommerce'), 'manage_options', 'messavo-wc-notifications', [self::class, 'notifications']);
        add_submenu_page('messavo-wc', __('Activity', 'messavo-for-woocommerce'), __('Activity', 'messavo-for-woocommerce'), 'manage_options', 'messavo-wc-activity', [self::class, 'activity']);
        add_submenu_page('messavo-wc', __('Send SMS', 'messavo-for-woocommerce'), __('Send SMS', 'messavo-for-woocommerce'), 'manage_options', 'messavo-wc-inbox', [self::class, 'inbox']);
    }

    public static function assets(string $hook): void {
        if (!str_contains($hook, 'messavo-wc')) return;
        wp_enqueue_style('messavo-wc-admin', plugins_url('../assets/admin.css', __FILE__), [], MESSAVO_WC_VERSION);
        wp_enqueue_script('messavo-wc-qrcode', plugins_url('../assets/qrcode.min.js', __FILE__), [], MESSAVO_WC_VERSION, true);
        wp_enqueue_script('messavo-wc-admin', plugins_url('../assets/admin.js', __FILE__), ['messavo-wc-qrcode'], MESSAVO_WC_VERSION, true);
        wp_localize_script('messavo-wc-admin', 'messavoAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'pairingNonce' => wp_create_nonce('messavo_wc_create_pairing'),
            'pairingError' => __('The pairing code could not be created.', 'messavo-for-woocommerce'),
        ]);
    }

    private static function guard(string $action): void {
        if (!current_user_can('manage_options')) wp_die(esc_html__('You cannot manage Messavo.', 'messavo-for-woocommerce'));
        check_admin_referer($action);
    }

    private static function redirect(string $page, string $notice = 'saved'): never {
        wp_safe_redirect(add_query_arg(['page' => $page, 'messavo_notice' => $notice], admin_url('admin.php')));
        exit;
    }

    private static function header(string $title): void {
        if (!current_user_can('manage_options')) wp_die(esc_html__('You cannot manage Messavo.', 'messavo-for-woocommerce'));
        echo '<div class="wrap messavo-wrap"><h1>' . esc_html($title) . '</h1>';
        echo '<p class="messavo-intro">' . esc_html__('Send store updates through your own Android phones. Manage each phone’s approved access in Messavo → Web connections.', 'messavo-for-woocommerce') . '</p>';
        $current = sanitize_key((string) ($_GET['page'] ?? 'messavo-wc'));
        echo '<nav class="nav-tab-wrapper messavo-nav" aria-label="' . esc_attr__('Messavo pages', 'messavo-for-woocommerce') . '">';
        foreach (['messavo-wc' => 'Overview', 'messavo-wc-phones' => 'Phones', 'messavo-wc-notifications' => 'Notifications', 'messavo-wc-inbox' => 'Send SMS', 'messavo-wc-activity' => 'Activity'] as $page => $label) echo '<a class="nav-tab' . ($current === $page ? ' nav-tab-active' : '') . '" href="' . esc_url(add_query_arg('page', $page, admin_url('admin.php'))) . '"' . ($current === $page ? ' aria-current="page"' : '') . '>' . esc_html($label) . '</a>';
        echo '</nav>';
        $notice = sanitize_key((string) ($_GET['messavo_notice'] ?? ''));
        $messages = [
            'saved' => __('Changes saved.', 'messavo-for-woocommerce'),
            'queued' => __('Message queued.', 'messavo-for-woocommerce'),
            'revoked' => __('Phone access revoked.', 'messavo-for-woocommerce'),
            'failed' => __('The requested action could not be completed.', 'messavo-for-woocommerce'),
        ];
        if (isset($messages[$notice])) echo '<div class="notice notice-' . ($notice === 'failed' ? 'error' : 'success') . ' is-dismissible"><p>' . esc_html($messages[$notice]) . '</p></div>';
        $errors = get_transient('messavo_wc_errors_' . get_current_user_id());
        if (is_array($errors)) {
            delete_transient('messavo_wc_errors_' . get_current_user_id());
            echo '<div class="notice notice-error"><p><strong>' . esc_html__('Please correct these fields. Your settings were not saved.', 'messavo-for-woocommerce') . '</strong></p><ul>';
            foreach ($errors as $error) echo '<li>' . esc_html($error) . '</li>';
            echo '</ul></div>';
        }
    }

    private static function time_label(?string $value): string {
        return $value ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), strtotime($value . ' UTC')) : __('Not yet', 'messavo-for-woocommerce');
    }

    private static function status_label(string $status): string {
        if ($status === 'automation_daily_limit') return __('This phone has used its 100 free API/plugin messages today. Sending resumes at 00:00 UTC, or after its Messavo Pro plan is activated. App and synced-browser messaging remain available.', 'messavo-for-woocommerce');
        return ['ready' => 'Queued', 'leased' => 'Sending', 'claimed' => 'Sending', 'sent' => 'Sent to carrier', 'delivered' => 'Delivered', 'failed' => 'Failed', 'outcome_unknown' => 'Outcome unknown', 'cancelled' => 'Cancelled', 'canceled' => 'Cancelled', 'missing_recipient' => 'Customer phone number is missing', 'invalid_recipient' => 'Phone number is invalid', 'suppressed_recipient' => 'Number is on the suppression list', 'sms_consent_required' => 'Customer SMS consent is required', 'not_default_sms_app' => 'Make Messavo the default SMS app on this phone', 'sms_permission_missing' => 'Messaging permission is needed on this phone', 'radio_unavailable' => 'No sending SIM is available'][$status] ?? ucwords(str_replace('_', ' ', $status));
    }

    private static function permission_labels(array $device): string {
        $names = ['sms.send' => 'Send SMS'];
        $labels = array_intersect_key($names, array_flip(Messavo_WC_Store::permissions($device)));
        return $labels ? implode(' · ', $labels) : __('No message access', 'messavo-for-woocommerce');
    }

    public static function overview(): void {
        global $wpdb;
        self::header(__('Messavo overview', 'messavo-for-woocommerce'));
        $t = Messavo_WC_Store::tables();
        $devices = $wpdb->get_results("SELECT * FROM {$t['devices']} WHERE status='active' ORDER BY priority,created_at", ARRAY_A);
        $senders = array_filter($devices, static fn(array $device): bool => Messavo_WC_Store::has_permission($device, 'sms.send'));
        $settings = class_exists('Messavo_WC_Notifications') ? Messavo_WC_Notifications::settings() : [];
        $enabled = count(array_filter($settings['types'] ?? [], static fn(array $type): bool => !empty($type['enabled'])));
        $counts = $wpdb->get_results("SELECT status,COUNT(*) total FROM {$t['jobs']} GROUP BY status", OBJECT_K);
        echo '<div class="messavo-stats">';
        foreach (['Sending phones' => count($senders), 'Enabled SMS types' => $enabled, 'Queued messages' => (int) ($counts['ready']->total ?? 0), 'Needs attention' => (int) ($counts['failed']->total ?? 0) + (int) ($counts['outcome_unknown']->total ?? 0)] as $label => $count) echo '<div class="messavo-stat"><span>' . esc_html($label) . '</span><strong>' . esc_html((string) $count) . '</strong></div>';
        echo '</div><section class="messavo-card"><h2>' . esc_html__('Set up SMS in three steps', 'messavo-for-woocommerce') . '</h2><ol class="messavo-setup">';
        foreach ([['Connect a phone', $senders ? 'A phone has approved sending access.' : 'Create a one-time code, then scan it in Messavo → Web connections.', 'messavo-wc-phones'], ['Choose the sending SIM', 'Open Phones to choose a SIM and arrange preferred and fallback phones.', 'messavo-wc-phones'], ['Choose notifications', ($enabled ? $enabled . ' SMS types configured. ' : 'Choose the updates to send and review their sample text. ') . (!empty($settings['automation_enabled']) ? 'Automation is on.' : 'Automation is off.'), 'messavo-wc-notifications']] as [$title, $description, $page]) echo '<li><a href="' . esc_url(add_query_arg('page', $page, admin_url('admin.php'))) . '"><strong>' . esc_html($title) . '</strong></a><p>' . esc_html($description) . '</p></li>';
        echo '</ol></section><section class="messavo-card"><h2>' . esc_html__('Sending and privacy', 'messavo-for-woocommerce') . '</h2><p>' . esc_html__('Phones check about every 15 minutes in the background and every 30 seconds while Messavo is open. Android can delay background checks. A fallback becomes eligible when the preferred phone cannot send or has missed three checks (45 minutes).', 'messavo-for-woocommerce') . '</p><p>' . esc_html__('A claimed SMS stays with its phone. An uncertain outcome needs your review before sending again. This WordPress connection cannot read or copy the phone’s inbox.', 'messavo-for-woocommerce') . '</p></section></div>';
    }

    public static function connections(): void {
        global $wpdb;
        self::header(__('Phones', 'messavo-for-woocommerce'));
        $t = Messavo_WC_Store::tables();
        $devices = $wpdb->get_results("SELECT * FROM {$t['devices']} ORDER BY priority, created_at", ARRAY_A);
        echo '<p>' . esc_html__('Scan a one-time code in Messavo → Web connections. The phone owner reviews this store and chooses its access.', 'messavo-for-woocommerce') . '</p>';
        echo '<p><button type="button" class="button button-primary messavo-create-pairing">' . esc_html__('Create 10-minute pairing code', 'messavo-for-woocommerce') . '</button></p>';
        echo '<section class="messavo-card messavo-pairing" hidden><h2>' . esc_html__('Scan this one-time code in Messavo', 'messavo-for-woocommerce') . '</h2><canvas class="messavo-qr" width="240" height="240"></canvas><p class="description messavo-pairing-expiry"></p><details><summary>' . esc_html__('Pairing address', 'messavo-for-woocommerce') . '</summary><code class="messavo-url"></code></details></section>';
        $active = array_values(array_filter($devices, static fn(array $d): bool => $d['status'] === 'active'));
        echo '<h2>' . esc_html__('Sending order', 'messavo-for-woocommerce') . '</h2><p>' . esc_html__('The preferred phone gets new messages first. Fallbacks are used only before a message is claimed. An offline phone’s existing claims are never moved automatically.', 'messavo-for-woocommerce') . '</p><div class="messavo-phone-grid">';
        if (!$active) echo '<section class="messavo-card"><h3>' . esc_html__('Connect your first phone', 'messavo-for-woocommerce') . '</h3><p>' . esc_html__('Create a pairing code above. Local SMS and your existing Cloud connection keep working.', 'messavo-for-woocommerce') . '</p></section>';
        foreach ($active as $index => $d) {
            $last = $d['last_seen_at'] ? strtotime($d['last_seen_at'] . ' UTC') : 0;
            $health = !$last ? 'Waiting for first check' : (time() - $last > 2700 ? 'Check overdue' : (!$d['relay_capable'] ? 'Sending paused' : 'Ready to send'));
            if ($index === 0) {
                $position_label = __('Preferred phone', 'messavo-for-woocommerce');
            } else {
                /* translators: %d: fallback phone position. */
                $position_label = sprintf(__('Fallback %d', 'messavo-for-woocommerce'), $index);
            }
            echo '<section class="messavo-card messavo-phone"><div class="messavo-phone-title"><h3>' . esc_html($d['name']) . '</h3><span class="messavo-badge">' . esc_html($health) . '</span></div><p><strong>' . esc_html($position_label) . '</strong></p><dl class="messavo-details"><dt>' . esc_html__('Approved access', 'messavo-for-woocommerce') . '</dt><dd>' . esc_html(self::permission_labels($d)) . '</dd><dt>' . esc_html__('Last contact', 'messavo-for-woocommerce') . '</dt><dd>' . esc_html(self::time_label($d['last_seen_at'])) . '</dd><dt>' . esc_html__('Battery', 'messavo-for-woocommerce') . '</dt><dd>' . ($d['battery_level'] === null ? '—' : (int) $d['battery_level'] . '%' . ($d['charging'] ? ' · Charging' : '')) . '</dd></dl>';
            if ($d['relay_issue']) echo '<p class="messavo-warning">' . esc_html(self::status_label($d['relay_issue'])) . '</p>';
            $plan = $d['automation_plan'] ?? '';
            if ($plan === 'offer') echo '<p><span class="messavo-badge">' . esc_html__('Temporary free offer', 'messavo-for-woocommerce') . '</span> ' . esc_html__('No API/plugin commercial allowance on this phone during the offer.', 'messavo-for-woocommerce') . '</p>';
            elseif ($plan === 'free') echo '<p class="description">' . esc_html__('Free plan: 100 API/plugin messages per UTC day, shared across this phone’s connections.', 'messavo-for-woocommerce') . '</p>';
            elseif ($plan === 'pro') echo '<p class="description">' . esc_html__('Pro: no API/plugin commercial daily allowance.', 'messavo-for-woocommerce') . '</p>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="messavo_wc_device"><input type="hidden" name="device_id" value="' . esc_attr($d['id']) . '">';
            wp_nonce_field('messavo_wc_device_' . $d['id']);
            echo '<p><label for="order-' . esc_attr($d['id']) . '">' . esc_html__('Sending position', 'messavo-for-woocommerce') . '</label><br><select id="order-' . esc_attr($d['id']) . '" name="position">';
            foreach ($active as $position => $_phone) echo '<option value="' . esc_attr((string) $position) . '"' . selected($position, $index, false) . '>' . esc_html($position === 0 ? 'Preferred phone' : 'Fallback ' . $position) . '</option>';
            echo '</select></p><p><label for="sim-' . esc_attr($d['id']) . '">' . esc_html__('Sending SIM', 'messavo-for-woocommerce') . '</label><br><select id="sim-' . esc_attr($d['id']) . '" name="subscription"><option value="">' . esc_html__('Phone default SIM', 'messavo-for-woocommerce') . '</option>';
            $found = false;
            foreach (Messavo_WC_Store::subscriptions($d) as $sim) {
                $value = $sim['id'] . ':' . $sim['identityFingerprint'];
                $chosen = (string) $d['preferred_subscription_id'] === (string) $sim['id'] && (string) $d['preferred_subscription_fingerprint'] === $sim['identityFingerprint'];
                $found = $found || $chosen;
                echo '<option value="' . esc_attr($value) . '"' . selected($chosen, true, false) . '>SIM ' . ((int) $sim['slotIndex'] + 1) . ' · ' . esc_html($sim['carrierName'] ?: $sim['displayName']) . '</option>';
            }
            if ($d['preferred_subscription_id'] !== null && !$found) echo '<option value="missing" selected>' . esc_html__('Selected SIM unavailable — sending paused', 'messavo-for-woocommerce') . '</option>';
            echo '</select><br><span class="description">' . esc_html__('A selected SIM must match its saved identity. Changing or removing it pauses new claims.', 'messavo-for-woocommerce') . '</span></p><div class="messavo-actions"><button class="button button-primary" name="operation" value="save">' . esc_html__('Save phone settings', 'messavo-for-woocommerce') . '</button><button class="button-link-delete" name="operation" value="revoke" onclick="return confirm(' . esc_attr(wp_json_encode(__('Revoke this phone immediately?', 'messavo-for-woocommerce'))) . ')">' . esc_html__('Revoke phone', 'messavo-for-woocommerce') . '</button></div></form></section>';
        }
        echo '</div>';
        $revoked = array_filter($devices, static fn(array $d): bool => $d['status'] !== 'active');
        if ($revoked) {
            echo '<details class="messavo-card"><summary>' . esc_html__('Disconnected phones', 'messavo-for-woocommerce') . '</summary><ul>';
            foreach ($revoked as $d) echo '<li>' . esc_html($d['name']) . ' · ' . esc_html(self::status_label($d['status'])) . '</li>';
            echo '</ul></details>';
        }
        echo '</div>';
    }

    public static function ajax_create_pairing(): never {
        if (!current_user_can('manage_options')) wp_send_json_error(['message' => __('You cannot manage Messavo.', 'messavo-for-woocommerce')], 403);
        check_ajax_referer('messavo_wc_create_pairing', 'nonce');
        $pairing = Messavo_WC_Store::create_pairing();
        if (is_wp_error($pairing)) wp_send_json_error(['message' => $pairing->get_error_message()], 500);
        wp_send_json_success($pairing);
    }

    public static function device_action(): void {
        global $wpdb;
        $id = sanitize_text_field((string) ($_POST['device_id'] ?? ''));
        self::guard('messavo_wc_device_' . $id);
        $t = Messavo_WC_Store::tables();
        $device = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['devices']} WHERE id=%s", $id), ARRAY_A);
        if (!$device) self::redirect('messavo-wc-phones', 'failed');
        if (sanitize_key((string) ($_POST['operation'] ?? '')) === 'revoke') {
            $wpdb->update($t['devices'], ['status' => 'revoked', 'relay_capable' => 0, 'revoked_at' => current_time('mysql', true), 'token_hash' => hash('sha256', random_bytes(32))], ['id' => $id]);
            Messavo_WC_Store::log('device.revoked', 'revoked', 'Administrator revoked a phone.', ['deviceId' => $id]);
            self::redirect('messavo-wc-phones', 'revoked');
        }
        $subscription = sanitize_text_field((string) ($_POST['subscription'] ?? ''));
        if ($subscription !== 'missing') {
            [$sim_id, $fingerprint] = array_pad(explode(':', $subscription, 2), 2, null);
            if (!Messavo_WC_Store::set_preferred_subscription($device, $subscription === '' ? null : (int) $sim_id, $fingerprint)) self::redirect('messavo-wc-phones', 'failed');
        }
        $ids = $wpdb->get_col("SELECT id FROM {$t['devices']} WHERE status='active' ORDER BY priority,created_at");
        $ids = array_values(array_diff($ids, [$id]));
        array_splice($ids, min(count($ids), absint($_POST['position'] ?? 0)), 0, [$id]);
        foreach ($ids as $position => $phone_id) $wpdb->update($t['devices'], ['priority' => ($position + 1) * 10], ['id' => $phone_id]);
        self::redirect('messavo-wc-phones');
    }

    public static function notifications(): void {
        self::header(__('SMS notifications', 'messavo-for-woocommerce'));
        if (class_exists('Messavo_WC_Notifications')) {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="messavo_wc_save_settings">';
            wp_nonce_field('messavo_wc_save_settings');
            Messavo_WC_Notifications::render_settings();
            submit_button(__('Save notification settings', 'messavo-for-woocommerce'));
            echo '</form>';
        } else {
            echo '<p>' . esc_html__('The notification module is unavailable.', 'messavo-for-woocommerce') . '</p>';
        }
        echo '</div>';
    }

    public static function save_settings(): void {
        self::guard('messavo_wc_save_settings');
        if (class_exists('Messavo_WC_Notifications')) {
            $errors = Messavo_WC_Notifications::save_settings(wp_unslash($_POST));
            if ($errors) {
                set_transient('messavo_wc_errors_' . get_current_user_id(), $errors, 300);
                self::redirect('messavo-wc-notifications', 'invalid');
            }
        }
        self::redirect('messavo-wc-notifications');
    }

    public static function activity(): void {
        global $wpdb;
        self::header(__('SMS activity', 'messavo-for-woocommerce'));
        $t = Messavo_WC_Store::tables();
        $status = sanitize_key((string) ($_GET['status'] ?? ''));
        $event = sanitize_key((string) ($_GET['event'] ?? ''));
        $phone = sanitize_text_field((string) ($_GET['phone'] ?? ''));
        $from = sanitize_text_field((string) ($_GET['from'] ?? ''));
        $where = ['1=1']; $params = [];
        $statuses = ['ready', 'leased', 'sent', 'delivered', 'failed', 'outcome_unknown', 'cancelled'];
        if (in_array($status, $statuses, true)) { $where[] = 'j.status=%s'; $params[] = $status; }
        if ($event !== '') { $where[] = 'j.event_key=%s'; $params[] = $event; }
        if ($phone !== '') { $where[] = 'j.device_id=%s'; $params[] = $phone; }
        $from_date = DateTimeImmutable::createFromFormat('!Y-m-d', $from, wp_timezone());
        if ($from_date && $from_date->format('Y-m-d') === $from) { $where[] = 'j.created_at >= %s'; $params[] = $from_date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'); }
        $condition = implode(' AND ', $where);
        $total = (int) $wpdb->get_var($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The condition contains only fixed clauses selected above; all values remain placeholders.
            "SELECT COUNT(*) FROM %i j WHERE $condition",
            ...array_merge([$t['jobs']], $params)
        ));
        $page = max(1, absint($_GET['activity_page'] ?? 1));
        $jobs = $wpdb->get_results($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The condition contains only fixed clauses selected above; all values remain placeholders.
            "SELECT j.*,d.name device_name FROM %i j LEFT JOIN %i d ON d.id=j.device_id WHERE $condition ORDER BY j.created_at DESC,j.id DESC LIMIT %d OFFSET %d",
            ...array_merge([$t['jobs'], $t['devices']], $params, [25, ($page - 1) * 25])
        ), ARRAY_A);
        $types = class_exists('Messavo_WC_Notifications') ? Messavo_WC_Notifications::types() : [];
        $phones = $wpdb->get_results("SELECT id,name FROM {$t['devices']} ORDER BY name", ARRAY_A);
        echo '<form method="get" class="messavo-toolbar"><input type="hidden" name="page" value="messavo-wc-activity"><label for="messavo-status">' . esc_html__('Status', 'messavo-for-woocommerce') . '</label><select id="messavo-status" name="status"><option value="">All statuses</option>';
        foreach ($statuses as $value) echo '<option value="' . esc_attr($value) . '"' . selected($status, $value, false) . '>' . esc_html(self::status_label($value)) . '</option>';
        echo '</select><label for="messavo-event" class="screen-reader-text">Notification</label><select id="messavo-event" name="event"><option value="">All notifications</option>';
        $events = $wpdb->get_col("SELECT DISTINCT event_key FROM {$t['jobs']} ORDER BY event_key");
        foreach ($events as $value) echo '<option value="' . esc_attr($value) . '"' . selected($event, $value, false) . '>' . esc_html($types[$value]['label'] ?? self::status_label($value)) . '</option>';
        echo '</select><label for="messavo-phone" class="screen-reader-text">Phone</label><select id="messavo-phone" name="phone"><option value="">All phones</option>';
        foreach ($phones as $device) echo '<option value="' . esc_attr($device['id']) . '"' . selected($phone, $device['id'], false) . '>' . esc_html($device['name']) . '</option>';
        /* translators: %d: number of SMS activity records matching the filters. */
        $message_count = sprintf(__('%d messages', 'messavo-for-woocommerce'), $total);
        echo '</select><label for="messavo-from">From</label><input id="messavo-from" type="date" name="from" value="' . esc_attr($from) . '"><button class="button">Filter</button><a href="' . esc_url(add_query_arg('page', 'messavo-wc-activity', admin_url('admin.php'))) . '">Clear</a></form><p>' . esc_html($message_count) . '</p><div class="messavo-table-scroll">';
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__('Created', 'messavo-for-woocommerce') . '</th><th>' . esc_html__('Event', 'messavo-for-woocommerce') . '</th><th>' . esc_html__('Recipient', 'messavo-for-woocommerce') . '</th><th>' . esc_html__('Phone', 'messavo-for-woocommerce') . '</th><th>' . esc_html__('Status', 'messavo-for-woocommerce') . '</th><th></th></tr></thead><tbody>';
        if (!$jobs) echo '<tr><td colspan="6">' . esc_html__('No SMS activity yet.', 'messavo-for-woocommerce') . '</td></tr>';
        foreach ($jobs as $job) {
            echo '<tr><td>' . esc_html(self::time_label($job['created_at'])) . '</td><td>' . esc_html($types[$job['event_key']]['label'] ?? self::status_label($job['event_key'])) . '</td><td>' . esc_html($job['recipient']) . '</td><td>' . esc_html($job['device_name'] ?: __('Waiting for a phone', 'messavo-for-woocommerce')) . '</td><td><span class="messavo-badge messavo-state-' . esc_attr($job['status']) . '">' . esc_html(self::status_label($job['status'])) . '</span>' . ($job['last_error'] ? '<p class="description">' . esc_html(self::status_label($job['last_error'])) . '</p>' : '') . '<details><summary>' . esc_html__('Details', 'messavo-for-woocommerce') . '</summary><dl><dt>Attempt</dt><dd>' . (int) $job['attempts'] . '</dd><dt>Last update</dt><dd>' . esc_html(self::time_label($job['updated_at'])) . '</dd><dt>SIM subscription</dt><dd>' . esc_html($job['subscription_id'] ?? 'Phone default') . '</dd><dt>Reference</dt><dd><code>' . esc_html($job['id']) . '</code></dd></dl>' . ($job['status'] === 'outcome_unknown' ? '<p>' . esc_html__('The phone may have sent this message. Check its sent history before creating another SMS.', 'messavo-for-woocommerce') . '</p>' : '') . '</details></td><td>';
            if (in_array($job['status'], ['failed', 'outcome_unknown'], true)) {
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="messavo_wc_resend"><input type="hidden" name="job_id" value="' . esc_attr($job['id']) . '">';
                wp_nonce_field('messavo_wc_resend_' . $job['id']);
                echo '<input type="hidden" name="resend_request_id" value="' . esc_attr(wp_generate_uuid4()) . '">';
                echo '<button class="button" onclick="return confirm(' . esc_attr(wp_json_encode(__('Create a new SMS? Check the phone first because the previous outcome may be unknown.', 'messavo-for-woocommerce'))) . ')">' . esc_html__('Send again', 'messavo-for-woocommerce') . '</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
        if ($total > 25) echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(paginate_links(['base' => add_query_arg('activity_page', '%#%'), 'format' => '', 'current' => $page, 'total' => (int) ceil($total / 25)])) . '</div></div>';
        $skip_page = max(1, absint($_GET['skipped_page'] ?? 1));
        $skip_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t['logs']} WHERE status='skipped'");
        $skipped = $wpdb->get_results($wpdb->prepare("SELECT event_key,message,created_at FROM {$t['logs']} WHERE status='skipped' ORDER BY created_at DESC,id DESC LIMIT 25 OFFSET %d", ($skip_page - 1) * 25), ARRAY_A);
        echo '<h2>' . esc_html__('Skipped notifications', 'messavo-for-woocommerce') . '</h2><p class="description">' . esc_html__('These events did not create a sending job. Correct the recipient or consent issue before triggering a fresh notification.', 'messavo-for-woocommerce') . '</p><div class="messavo-table-scroll"><table class="widefat striped"><thead><tr><th>Time</th><th>Notification</th><th>Reason</th></tr></thead><tbody>';
        if (!$skipped) echo '<tr><td colspan="3">' . esc_html__('No skipped notifications.', 'messavo-for-woocommerce') . '</td></tr>';
        foreach ($skipped as $row) echo '<tr><td>' . esc_html(self::time_label($row['created_at'])) . '</td><td>' . esc_html($types[$row['event_key']]['label'] ?? self::status_label($row['event_key'])) . '</td><td>' . esc_html(self::status_label($row['message'])) . '</td></tr>';
        echo '</tbody></table></div>';
        if ($skip_count > 25) echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(paginate_links(['base' => add_query_arg('skipped_page', '%#%'), 'format' => '', 'current' => $skip_page, 'total' => (int) ceil($skip_count / 25)])) . '</div></div>';
        echo '</div>';
    }

    public static function resend(): void {
        global $wpdb;
        $id = sanitize_text_field((string) ($_POST['job_id'] ?? ''));
        self::guard('messavo_wc_resend_' . $id);
        $t = Messavo_WC_Store::tables();
        $job = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['jobs']} WHERE id=%s", $id), ARRAY_A);
        if (!$job || !in_array($job['status'], ['failed', 'outcome_unknown'], true)) self::redirect('messavo-wc-activity', 'failed');
        $request_id = sanitize_text_field((string) ($_POST['resend_request_id'] ?? ''));
        if (!wp_is_uuid($request_id)) self::redirect('messavo-wc-activity', 'failed');
        $result = Messavo_WC_Store::resend_job($id, $request_id);
        self::redirect('messavo-wc-activity', is_wp_error($result) ? 'failed' : 'queued');
    }

    public static function inbox(): void {
        global $wpdb;
        self::header(__('Send SMS', 'messavo-for-woocommerce'));
        echo '<p class="description">' . esc_html__('During Messavo’s temporary free offer, API and plugin sending has no commercial daily allowance. The Phones page shows each phone’s reported plan. Standard plans apply only after pricing is enabled; carrier charges and sending safeguards always apply.', 'messavo-for-woocommerce') . '</p>';
        $t = Messavo_WC_Store::tables();
        $devices = array_filter($wpdb->get_results("SELECT * FROM {$t['devices']} WHERE status='active' ORDER BY priority", ARRAY_A), static fn(array $device): bool => Messavo_WC_Store::has_permission($device, 'sms.send'));
        echo '<section class="messavo-card"><h2>' . esc_html__('Compose a message', 'messavo-for-woocommerce') . '</h2><p>' . esc_html__('Queue a new SMS through a connected phone. This page does not read or display the phone’s inbox.', 'messavo-for-woocommerce') . '</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="messavo_wc_compose">';
        wp_nonce_field('messavo_wc_compose');
        echo '<input type="hidden" name="compose_request_id" value="' . esc_attr(wp_generate_uuid4()) . '">';
        echo '<p><label>' . esc_html__('Phone', 'messavo-for-woocommerce') . '<br><select name="device_id" required><option value="">' . esc_html__('Choose a connected phone', 'messavo-for-woocommerce') . '</option>';
        foreach ($devices as $d) echo '<option value="' . esc_attr($d['id']) . '">' . esc_html($d['name']) . '</option>';
        echo '</select></label></p><p><label>' . esc_html__('Recipient (E.164)', 'messavo-for-woocommerce') . '<br><input name="recipient" type="tel" placeholder="+15551234567" required></label></p><p><label>' . esc_html__('Message', 'messavo-for-woocommerce') . '<br><textarea name="body" rows="4" class="large-text" maxlength="5000" required></textarea></label></p>';
        submit_button(__('Queue message', 'messavo-for-woocommerce'), 'primary', 'submit', false, $devices ? [] : ['disabled' => 'disabled']);
        if (!$devices) echo '<p class="description">' . esc_html__('Connect a phone and approve Send SMS to compose.', 'messavo-for-woocommerce') . '</p>';
        echo '</form></section>';
        echo '</div>';
    }

    public static function compose(): void {
        global $wpdb;
        self::guard('messavo_wc_compose');
        $device_id = sanitize_text_field((string) ($_POST['device_id'] ?? ''));
        $t = Messavo_WC_Store::tables();
        $device = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['devices']} WHERE id=%s AND status='active'", $device_id), ARRAY_A);
        if (!$device || !Messavo_WC_Store::has_permission($device, 'sms.send')) self::redirect('messavo-wc-inbox', 'failed');
        $request_id = sanitize_text_field((string) ($_POST['compose_request_id'] ?? ''));
        if (!wp_is_uuid($request_id)) self::redirect('messavo-wc-inbox', 'failed');
        $result = Messavo_WC_Store::enqueue('manual_send', sanitize_text_field((string) ($_POST['recipient'] ?? '')), sanitize_textarea_field((string) ($_POST['body'] ?? '')), [
            'idempotency_key' => 'manual:' . $device_id . ':' . $request_id,
            'device_id' => $device_id,
        ]);
        self::redirect('messavo-wc-inbox', is_wp_error($result) ? 'failed' : 'queued');
    }
}
