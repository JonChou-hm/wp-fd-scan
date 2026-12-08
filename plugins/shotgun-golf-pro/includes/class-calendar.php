<?php
/**
 * Automated iCal & Google Calendar (.ics) Dispatch
 *
 * Generates RFC 5545 compliant calendar invites, dynamic 1-click web links
 * for Google Calendar, Outlook, and Apple Calendar, and provides downloadable .ics
 * files and email attachments.
 *
 * @package WP_Charity_Golf
 */

if (!defined('ABSPATH')) {
    exit;
}

class WP_Charity_Golf_Calendar {

    public static function init(): void {
        // Query vars & URL rewriting
        add_filter('query_vars', [__CLASS__, 'register_query_vars']);
        add_action('template_redirect', [__CLASS__, 'handle_template_redirect']);

        // AJAX handlers for logged-in and guest users
        add_action('wp_ajax_golf_download_ics', [__CLASS__, 'ajax_download_ics']);
        add_action('wp_ajax_nopriv_golf_download_ics', [__CLASS__, 'ajax_download_ics']);

        // REST API route
        add_action('rest_api_init', [__CLASS__, 'register_rest_routes']);
    }

    /**
     * Register query variables for the calendar endpoint
     */
    public static function register_query_vars(array $vars): array {
        $vars[] = 'sgp_action';
        $vars[] = 'event_id';
        $vars[] = 'reg_id';
        return $vars;
    }

    /**
     * Verify if the current request is authorized to receive personalized registration details in .ics
     */
    private static function is_reg_authorized(int $reg_id, string $token = ''): bool {
        if ($reg_id <= 0) {
            return false;
        }
        if (current_user_can('edit_posts')) {
            return true;
        }
        if (class_exists('WP_Charity_Golf_Admin') && WP_Charity_Golf_Admin::is_staff_authorized()) {
            return true;
        }
        $saved_token = get_post_meta($reg_id, '_golf_edit_token', true);
        if (!empty($token) && !empty($saved_token) && hash_equals($saved_token, $token)) {
            return true;
        }
        $score_token = get_post_meta($reg_id, '_golf_score_token', true);
        if (!empty($token) && !empty($score_token) && hash_equals($score_token, $token)) {
            return true;
        }
        return false;
    }

    /**
     * Handle template redirect for direct .ics calendar download
     */
    public static function handle_template_redirect(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public calendar download link from email/site.
        $action = get_query_var('sgp_action') ?: (isset($_GET['sgp_action']) ? sanitize_key(wp_unslash($_GET['sgp_action'])) : '');
        if ($action !== 'calendar_ics' && $action !== 'download_ics') {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public calendar download link.
        $event_id = (int) (get_query_var('event_id') ?: (isset($_GET['event_id']) ? absint(wp_unslash($_GET['event_id'])) : 0));
        if (!$event_id) {
            $event_id = WP_Charity_Golf_CPT::get_active_event_id();
        }

        if (!$event_id || get_post_type($event_id) !== 'golf_event') {
            wp_die(esc_html__('Invalid or missing tournament event ID.', 'shotgun-golf-pro'), 404);
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public calendar download token check.
        $reg_id = (int) (get_query_var('reg_id') ?: (isset($_GET['reg_id']) ? absint(wp_unslash($_GET['reg_id'])) : 0));
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public calendar download token check.
        $token  = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';
        if (!self::is_reg_authorized($reg_id, $token)) {
            $reg_id = 0;
        }
        self::serve_ics_download($event_id, $reg_id);
    }

    /**
     * AJAX endpoint for downloading .ics file
     */
    public static function ajax_download_ics(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public AJAX calendar download link.
        $event_id = isset($_GET['event_id']) ? absint(wp_unslash($_GET['event_id'])) : WP_Charity_Golf_CPT::get_active_event_id();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public AJAX calendar download link.
        $reg_id   = isset($_GET['reg_id']) ? absint(wp_unslash($_GET['reg_id'])) : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public AJAX calendar download link.
        $token    = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';

        if (!$event_id || get_post_type($event_id) !== 'golf_event') {
            wp_die(esc_html__('Invalid or missing tournament event ID.', 'shotgun-golf-pro'), 404);
        }

        if (!self::is_reg_authorized($reg_id, $token)) {
            $reg_id = 0;
        }

        self::serve_ics_download($event_id, $reg_id);
    }

    /**
     * Register REST API route for calendar .ics
     */
    public static function register_rest_routes(): void {
        register_rest_route('golf/v1', '/event/(?P<id>\d+)/ics', [
            'methods'             => 'GET',
            'permission_callback' => '__return_true',
            'callback'            => function (WP_REST_Request $request) {
                $event_id = (int) $request->get_param('id');
                $reg_id   = (int) $request->get_param('reg_id');
                $token    = sanitize_text_field(wp_unslash($request->get_param('token') ?? ''));

                if (!$event_id || get_post_type($event_id) !== 'golf_event') {
                    return new WP_Error('invalid_event', __('Invalid tournament event.', 'shotgun-golf-pro'), ['status' => 404]);
                }

                if (!self::is_reg_authorized($reg_id, $token)) {
                    $reg_id = 0;
                }

                $ics = self::generate_ics_content($event_id, $reg_id);
                $response = new WP_REST_Response($ics, 200);
                $response->header('Content-Type', 'text/calendar; charset=utf-8');
                $slug = sanitize_title(get_the_title($event_id)) ?: 'tournament';
                $response->header('Content-Disposition', 'attachment; filename="' . $slug . '-invite.ics"');
                return $response;
            },
        ]);
    }

    /**
     * Stream .ics download headers and output
     */
    public static function serve_ics_download(int $event_id, int $reg_id = 0): void {
        $ics  = self::generate_ics_content($event_id, $reg_id);
        $slug = sanitize_title(get_the_title($event_id)) ?: 'tournament';

        if (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $slug . '-invite.ics"');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('Content-Length: ' . strlen($ics));
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Direct output of raw text/calendar iCalendar feed.
        echo $ics;
        exit;
    }

    /**
     * Calculate event date, start/end timestamps, and timezone data
     */
    public static function get_event_datetime_range(int $event_id): array {
        $date_str = get_post_meta($event_id, '_golf_event_date', true);
        if (empty($date_str)) {
            $date_str = gmdate('Y-m-d', strtotime('+30 days'));
        }

        $time_str = get_post_meta($event_id, '_golf_event_time', true) ?: '09:00';
        $schedule = WP_Charity_Golf_CPT::get_event_schedule($event_id);

        // Check if schedule starts earlier (e.g. 8:00 AM registration)
        $start_time_parsed = $time_str;
        if (!empty($schedule) && is_array($schedule)) {
            $first_item = reset($schedule);
            if (!empty($first_item['time'])) {
                $parsed_first = strtotime($first_item['time']);
                if ($parsed_first !== false) {
                    $start_time_parsed = gmdate('H:i', $parsed_first);
                }
            }
        }

        $tz = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('America/New_York');

        try {
            $start_dt = new DateTimeImmutable($date_str . ' ' . $start_time_parsed . ':00', $tz);
        } catch (Exception $e) {
            $start_dt = new DateTimeImmutable($date_str . ' 09:00:00', $tz);
        }

        // Determine event duration: Default 6 hours 30 minutes, or calculate from last schedule item
        $end_time_minutes = 390; // 6.5 hours
        if (!empty($schedule) && count($schedule) > 1) {
            $last_item = end($schedule);
            if (!empty($last_item['time'])) {
                $last_ts = strtotime($last_item['time']);
                $first_ts = strtotime($start_time_parsed);
                if ($last_ts !== false && $first_ts !== false && $last_ts > $first_ts) {
                    // Add 90 minutes after last schedule item for awards/social wrap-up
                    $diff_minutes = round(($last_ts - $first_ts) / 60) + 90;
                    if ($diff_minutes >= 180 && $diff_minutes <= 720) {
                        $end_time_minutes = $diff_minutes;
                    }
                }
            }
        }

        $end_dt = $start_dt->modify('+' . $end_time_minutes . ' minutes');

        // UTC conversions for RFC 5545
        $utc_tz    = new DateTimeZone('UTC');
        $start_utc = $start_dt->setTimezone($utc_tz);
        $end_utc   = $end_dt->setTimezone($utc_tz);

        return [
            'start_dt'        => $start_dt,
            'end_dt'          => $end_dt,
            'start_utc'       => $start_utc,
            'end_utc'         => $end_utc,
            'dtstart_ics'     => $start_utc->format('Ymd\THis\Z'),
            'dtend_ics'       => $end_utc->format('Ymd\THis\Z'),
            'start_iso'       => $start_dt->format('c'),
            'end_iso'         => $end_dt->format('c'),
            'date_formatted'  => $start_dt->format('l, F j, Y'),
            'time_formatted'  => $start_dt->format('g:i A') . ' - ' . $end_dt->format('g:i A T'),
            'schedule'        => $schedule,
        ];
    }

    /**
     * Generate RFC 5545 compliant .ics calendar content
     */
    public static function generate_ics_content(int $event_id, int $reg_id = 0): string {
        $event_title = get_the_title($event_id) ?: __('Charity Golf Tournament', 'shotgun-golf-pro');
        $course      = get_post_meta($event_id, '_golf_course_name', true) ?: __('Championship Golf Course', 'shotgun-golf-pro');
        $address     = get_post_meta($event_id, '_golf_course_address', true) ?: '';
        $phone       = get_post_meta($event_id, '_golf_course_phone', true) ?: '';
        $site_name   = get_bloginfo('name');
        $home_url    = home_url('/');
        $host        = wp_parse_url($home_url, PHP_URL_HOST) ?: 'shotgungolfpro.com';

        $dt_info = self::get_event_datetime_range($event_id);
        $now_utc = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Ymd\THis\Z');

        // Location line
        $location_parts = array_filter([$course, $address, $phone]);
        $location_str   = implode(', ', $location_parts);

        // Build description
        $desc_lines   = [];
        $desc_lines[] = $event_title;
        /* translators: %s: host site name */
        $desc_lines[] = sprintf(__('Hosted by: %s', 'shotgun-golf-pro'), $site_name);
        $desc_lines[] = '';

        if (!empty($dt_info['schedule']) && is_array($dt_info['schedule'])) {
            $desc_lines[] = __('--- TOURNAMENT SCHEDULE ---', 'shotgun-golf-pro');
            foreach ($dt_info['schedule'] as $item) {
                $time  = !empty($item['time']) ? $item['time'] : '';
                $title = !empty($item['title']) ? $item['title'] : '';
                $desc  = !empty($item['desc']) ? (' - ' . $item['desc']) : '';
                $desc_lines[] = sprintf('%s: %s%s', $time, $title, $desc);
            }
            $desc_lines[] = '';
        }

        // If personalized with registration data
        if ($reg_id > 0) {
            $team_name = get_post_meta($reg_id, '_golf_purchaser_company', true) ?: get_post_meta($reg_id, '_golf_purchaser_name', true);
            $hole      = get_post_meta($reg_id, '_golf_starting_hole', true);
            $token     = get_post_meta($reg_id, '_golf_edit_token', true);

            $desc_lines[] = __('--- YOUR REGISTRATION DETAILS ---', 'shotgun-golf-pro');
            /* translators: %d: registration ID */
            $desc_lines[] = sprintf(__('Order Reference: #%d', 'shotgun-golf-pro'), $reg_id);
            if ($team_name) {
                /* translators: %s: team or company name */
                $desc_lines[] = sprintf(__('Team/Company: %s', 'shotgun-golf-pro'), $team_name);
            }
            if (!empty($hole)) {
                /* translators: %s: starting hole assignment */
                $desc_lines[] = sprintf(__('Starting Hole: %s', 'shotgun-golf-pro'), $hole);
            }

            if (!empty($token) && class_exists('WP_Charity_Golf_Foursome_Portal')) {
                $magic_link = WP_Charity_Golf_Foursome_Portal::get_magic_link($reg_id);
                /* translators: %s: magic link URL */
                $desc_lines[] = sprintf(__('Manage Roster & Mobile FastPass: %s', 'shotgun-golf-pro'), $magic_link);
            }
            $desc_lines[] = '';
        }

        /* translators: %s: golf course name */
        $desc_lines[] = sprintf(__('Clubhouse Venue: %s', 'shotgun-golf-pro'), $course);
        if ($address) {
            /* translators: %s: course address */
            $desc_lines[] = sprintf(__('Address: %s', 'shotgun-golf-pro'), $address);
        }
        /* translators: %s: event website URL */
        $desc_lines[] = sprintf(__('Official Website: %s', 'shotgun-golf-pro'), get_permalink($event_id) ?: $home_url);

        $description_plain = implode("\n", $desc_lines);

        // Unique UID per event & registration
        $uid = sprintf('shotgun-golf-pro-%d-%d-%s@%s', $event_id, $reg_id, substr(md5($event_title . $dt_info['dtstart_ics']), 0, 10), $host);

        // Escape text values per RFC 5545
        $summary_escaped  = self::escape_text($event_title);
        $location_escaped = self::escape_text($location_str);
        $desc_escaped     = self::escape_text($description_plain);
        $url_escaped      = esc_url_raw(get_permalink($event_id) ?: $home_url);

        // Assemble RFC 5545 lines
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Blasted Coders//Shotgun Golf Pro//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            self::fold_line('X-WR-CALNAME:' . $summary_escaped),
            'X-WR-TIMEZONE:' . (wp_timezone_string() ?: 'UTC'),
            'BEGIN:VEVENT',
            'UID:' . $uid,
            'DTSTAMP:' . $now_utc,
            'DTSTART:' . $dt_info['dtstart_ics'],
            'DTEND:' . $dt_info['dtend_ics'],
            self::fold_line('SUMMARY:' . $summary_escaped),
            self::fold_line('DESCRIPTION:' . $desc_escaped),
            self::fold_line('LOCATION:' . $location_escaped),
            self::fold_line('URL:' . $url_escaped),
            'STATUS:CONFIRMED',
            'SEQUENCE:0',
            'TRANSP:OPAQUE',
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode("\r\n", $lines) . "\r\n";
    }

    /**
     * Escape special RFC 5545 characters
     */
    private static function escape_text(string $text): string {
        // Escape backslashes, semicolons, and commas first
        $text = str_replace(['\\', ';', ','], ['\\\\', '\;', '\,'], $text);
        // Then convert newlines into literal \n per RFC 5545
        $text = str_replace(["\r\n", "\r", "\n"], "\\n", $text);
        return $text;
    }

    /**
     * Fold lines longer than 75 octets per RFC 5545 specification
     */
    private static function fold_line(string $line): string {
        if (strlen($line) <= 75) {
            return $line;
        }

        $folded = '';
        while (strlen($line) > 75) {
            $folded .= substr($line, 0, 75) . "\r\n ";
            $line = substr($line, 75);
        }
        $folded .= $line;
        return $folded;
    }

    /**
     * Generate or retrieve a cached file path to the .ics invite
     * (used for wp_mail attachments)
     */
    public static function get_ics_file_path(int $event_id, int $reg_id = 0): string {
        $upload_dir = wp_upload_dir();
        $cal_dir    = trailingslashit($upload_dir['basedir']) . 'shotgun-golf-pro-calendar';

        if (!file_exists($cal_dir)) {
            wp_mkdir_p($cal_dir);
            // Protect directory from PHP execution
            @file_put_contents($cal_dir . '/index.php', '<?php // Silence is golden');
            @file_put_contents($cal_dir . '/.htaccess', "Options -Indexes\n<Files *.php>\nOrder Deny,Allow\nDeny from all\n</Files>");
        }

        $slug      = sanitize_title(get_the_title($event_id)) ?: 'tournament';
        $file_name = sprintf('%s-invite-e%d-r%d.ics', $slug, $event_id, $reg_id);
        $file_path = $cal_dir . '/' . $file_name;

        // Generate content and write file
        $content = self::generate_ics_content($event_id, $reg_id);
        $written = @file_put_contents($file_path, $content);

        return ($written !== false) ? $file_path : '';
    }

    /**
     * Generate 1-click web URLs for calendar providers
     */
    public static function get_calendar_links(int $event_id, int $reg_id = 0): array {
        $event_title = get_the_title($event_id) ?: __('Charity Golf Tournament', 'shotgun-golf-pro');
        $course      = get_post_meta($event_id, '_golf_course_name', true) ?: '';
        $address     = get_post_meta($event_id, '_golf_course_address', true) ?: '';
        $location    = implode(', ', array_filter([$course, $address]));

        $dt_info = self::get_event_datetime_range($event_id);

        // Simple plain-text description for URL queries
        /* translators: %s: course location string */
        $details = $event_title . "\n" . sprintf(__('Venue: %s', 'shotgun-golf-pro'), $location);
        if ($reg_id > 0 && class_exists('WP_Charity_Golf_Foursome_Portal')) {
            $magic_link = WP_Charity_Golf_Foursome_Portal::get_magic_link($reg_id);
            /* translators: %s: portal magic link URL */
            $details .= "\n" . sprintf(__('Captain Roster Portal & FastPass: %s', 'shotgun-golf-pro'), $magic_link);
        }

        // 1. Google Calendar URL
        $google_url = 'https://calendar.google.com/calendar/render?action=TEMPLATE'
            . '&text=' . rawurlencode($event_title)
            . '&dates=' . $dt_info['dtstart_ics'] . '/' . $dt_info['dtend_ics']
            . '&details=' . rawurlencode($details)
            . '&location=' . rawurlencode($location);

        // 2. Outlook.com Web URL
        $outlook_url = 'https://outlook.live.com/calendar/0/deeplink/compose?path=%2Fcalendar%2Faction%2Fcompose&rru=addevent'
            . '&subject=' . rawurlencode($event_title)
            . '&startdt=' . rawurlencode($dt_info['start_iso'])
            . '&enddt=' . rawurlencode($dt_info['end_iso'])
            . '&body=' . rawurlencode($details)
            . '&location=' . rawurlencode($location);

        // 3. Office 365 URL
        $office_url = 'https://outlook.office.com/calendar/0/deeplink/compose?path=%2Fcalendar%2Faction%2Fcompose&rru=addevent'
            . '&subject=' . rawurlencode($event_title)
            . '&startdt=' . rawurlencode($dt_info['start_iso'])
            . '&enddt=' . rawurlencode($dt_info['end_iso'])
            . '&body=' . rawurlencode($details)
            . '&location=' . rawurlencode($location);

        // 4. Downloadable .ics File URL (Apple Calendar / Universal)
        $ics_download = add_query_arg([
            'sgp_action' => 'calendar_ics',
            'event_id'   => $event_id,
            'reg_id'     => $reg_id,
        ], home_url('/'));

        return [
            'google'       => $google_url,
            'outlook'      => $outlook_url,
            'office365'    => $office_url,
            'apple'        => $ics_download,
            'ics_download' => $ics_download,
            'date_str'     => $dt_info['date_formatted'],
            'time_str'     => $dt_info['time_formatted'],
            'location'     => $location,
        ];
    }

    /**
     * Render branded HTML calendar invite block for transactional confirmation emails
     */
    public static function render_email_calendar_block(
        int $event_id,
        int $reg_id = 0,
        string $primary = '#123e25',
        string $accent = '#c99738'
    ): string {
        $links   = self::get_calendar_links($event_id, $reg_id);
        $primary = sanitize_hex_color($primary) ?: '#123e25';
        $accent  = sanitize_hex_color($accent) ?: '#c99738';

        return "
        <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' class='no-print' style='background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; margin:24px 0;'>
            <tr>
                <td style='padding:20px;' class='mobile-p-16'>
                    <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='margin-bottom:10px;'>
                        <tr>
                            <td width='26' valign='middle' style='font-size:18px; line-height:1;'>📅</td>
                            <td valign='middle' style='padding-left:8px;'>
                                <h4 style='margin:0; font-size:14px; color:{$primary}; font-weight:700; text-transform:uppercase; letter-spacing:0.5px;'>
                                    " . __('Add Tournament to Your Calendar', 'shotgun-golf-pro') . "
                                </h4>
                            </td>
                        </tr>
                    </table>
                    <p style='margin:0 0 14px; font-size:13px; color:#475569; line-height:1.4;'>
                        <strong>" . esc_html($links['date_str']) . "</strong> &bull; " . esc_html($links['time_str']) . "<br>
                        <span style='color:#64748b; font-size:12px;'>" . esc_html($links['location']) . "</span>
                    </p>
                    <table role='presentation' cellpadding='0' cellspacing='0' border='0' style='width:100%; border-collapse:collapse;'>
                        <tr>
                            <td class='mobile-stack mobile-stack-pad' style='padding:4px 4px 4px 0;' width='33%'>
                                <a href='" . esc_url($links['google']) . "' target='_blank' style='display:block; background:#ffffff; border:1px solid #cbd5e1; border-radius:6px; padding:9px 10px; text-align:center; text-decoration:none; color:#1e293b; font-size:12px; font-weight:700;'>
                                    Google Calendar
                                </a>
                            </td>
                            <td class='mobile-stack mobile-stack-pad' style='padding:4px;' width='33%'>
                                <a href='" . esc_url($links['apple']) . "' target='_blank' style='display:block; background:#ffffff; border:1px solid #cbd5e1; border-radius:6px; padding:9px 10px; text-align:center; text-decoration:none; color:#1e293b; font-size:12px; font-weight:700;'>
                                    Apple / iCal (.ics)
                                </a>
                            </td>
                            <td class='mobile-stack' style='padding:4px 0 4px 4px;' width='33%'>
                                <a href='" . esc_url($links['outlook']) . "' target='_blank' style='display:block; background:#ffffff; border:1px solid #cbd5e1; border-radius:6px; padding:9px 10px; text-align:center; text-decoration:none; color:#1e293b; font-size:12px; font-weight:700;'>
                                    Outlook / Office 365
                                </a>
                            </td>
                        </tr>
                    </table>
                    <div style='margin-top:12px; font-size:11px; color:#94a3b8; text-align:center;'>
                        <em>" . __('Attached invite.ics is also enclosed with this email for 1-click calendar acceptance.', 'shotgun-golf-pro') . "</em>
                    </div>
                </td>
            </tr>
        </table>";
    }

    /**
     * Render frontend web card with calendar buttons (for modals and portal)
     */
    public static function render_web_calendar_card(int $event_id, int $reg_id = 0): string {
        $links = self::get_calendar_links($event_id, $reg_id);

        ob_start();
        ?>
        <div class="sg-calendar-card" style="background:#ffffff; border:1px solid #e2e8f0; border-radius:10px; padding:18px 20px; margin:18px 0; text-align:left; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
            <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:10px;">
                <div style="display:flex; align-items:center; gap:8px;">
                    <span class="sg-icon" style="width:20px; height:20px; color:#166534;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    </span>
                    <strong style="color:#0f172a; font-size:15px;"><?php esc_html_e('Add Tournament to Calendar', 'shotgun-golf-pro'); ?></strong>
                </div>
                <span style="font-size:12px; color:#64748b; font-weight:600;"><?php echo esc_html($links['date_str']); ?></span>
            </div>
            <p style="margin:0 0 12px; font-size:13px; color:#475569; line-height:1.4;">
                <?php echo esc_html($links['time_str']); ?> &bull; <span><?php echo esc_html($links['location']); ?></span>
            </p>
            <div style="display:flex; flex-wrap:wrap; gap:8px;">
                <a href="<?php echo esc_url($links['google']); ?>" target="_blank" rel="noopener noreferrer" class="golf-btn golf-btn-secondary" style="font-size:12px; padding:6px 14px; text-decoration:none;">
                    <?php esc_html_e('+ Google Calendar', 'shotgun-golf-pro'); ?>
                </a>
                <a href="<?php echo esc_url($links['apple']); ?>" class="golf-btn golf-btn-secondary" style="font-size:12px; padding:6px 14px; text-decoration:none;" download>
                    <?php esc_html_e('+ Apple Calendar / .ics', 'shotgun-golf-pro'); ?>
                </a>
                <a href="<?php echo esc_url($links['outlook']); ?>" target="_blank" rel="noopener noreferrer" class="golf-btn golf-btn-secondary" style="font-size:12px; padding:6px 14px; text-decoration:none;">
                    <?php esc_html_e('+ Outlook / 365', 'shotgun-golf-pro'); ?>
                </a>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}
