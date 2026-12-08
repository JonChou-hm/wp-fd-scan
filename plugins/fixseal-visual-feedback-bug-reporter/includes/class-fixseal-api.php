<?php
/**
 * FixSeal REST API & Submission Handler
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class FixSeal_API {

    public function __construct() {
        add_action( 'rest_api_init', [ $this, 'register_routes' ] );
    }

    public function register_routes() {
        register_rest_route( 'fixseal/v1', '/submit', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'handle_submission' ],
            'permission_callback' => '__return_true',
            'args'                => [
                'description' => [
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_textarea_field',
                ],
                'submitter_name' => [
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'submitter_email' => [
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_email',
                    'validate_callback' => 'is_email',
                ],
            ],
        ] );

        register_rest_route( 'fixseal/v1', '/check-alerts', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'handle_check_alerts' ],
            'permission_callback' => function() {
                return current_user_can( 'manage_options' );
            },
        ] );

        register_rest_route( 'fixseal/v1', '/dismiss-alert', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'handle_dismiss_alert' ],
            'permission_callback' => function() {
                return current_user_can( 'manage_options' );
            },
        ] );

        register_rest_route( 'fixseal/v1', '/status', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'get_public_status' ],
            'permission_callback' => function() {
                return current_user_can( 'manage_options' );
            },
        ] );
    }

    public function get_public_status(): WP_REST_Response {
        $snapshot = get_option( 'fixseal_last_snapshot', [] );
        $settings = get_option( 'fixseal_settings', [] );

        if ( empty( $settings['monitoring_opt_in'] ) || '1' !== $settings['monitoring_opt_in'] ) {
            return new WP_REST_Response( [ 'monitoring' => false ], 200 );
        }

        $check_map = [];
        if ( ! empty( $snapshot['checks'] ) && is_array( $snapshot['checks'] ) ) {
            foreach ( $snapshot['checks'] as $check ) {
                $check_map[ $check['check'] ] = $check['status'];
            }
        }

        $overall = $snapshot['overall_status'] ?? 'unknown';
        $label   = match ( $overall ) {
            'ok'       => 'All systems healthy',
            'warning'  => 'Minor issue detected',
            'critical' => 'Issue under review',
            default    => 'Monitoring active',
        };

        return new WP_REST_Response( [
            'monitoring'   => true,
            'status'       => $overall,
            'status_label' => $label,
            'last_checked' => $snapshot['timestamp'] ?? null,
            'checks'       => [
                'ssl'     => $check_map['ssl']     ?? 'unknown',
                'forms'   => $check_map['forms']   ?? 'unknown',
                'speed'   => $check_map['speed']   ?? 'unknown',
                'updates' => $check_map['updates'] ?? 'unknown',
            ],
        ], 200 );
    }

    public function handle_check_alerts() {
        $monitor = new FixSeal_Monitor();
        return $monitor->rest_check_alerts();
    }

    public function handle_dismiss_alert( WP_REST_Request $request ) {
        $monitor = new FixSeal_Monitor();
        return $monitor->rest_dismiss_alert();
    }

    public function handle_submission( WP_REST_Request $request ) {
        $opts = get_option( 'fixseal_settings', [] );

        // ─── Enforce access control matching the frontend show_to setting ──
        $show_to = $opts['show_to'] ?? 'everyone';
        if ( 'loggedin' === $show_to && ! is_user_logged_in() ) {
            return new WP_Error( 'forbidden', 'Submissions are restricted to logged-in users.', [ 'status' => 403 ] );
        }
        if ( 'roles' === $show_to ) {
            $allowed_roles = array_map( 'sanitize_key', explode( ',', $opts['allowed_roles'] ?? '' ) );
            $user          = wp_get_current_user();
            if ( ! array_intersect( $allowed_roles, (array) $user->roles ) ) {
                return new WP_Error( 'forbidden', 'You do not have permission to submit feedback.', [ 'status' => 403 ] );
            }
        }

        // ─── Collect client IP ─────────────────────────────────────────────
        $ip = '';
        foreach ( [ 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR' ] as $key ) {
            if ( ! empty( $_SERVER[ $key ] ) ) {
                $ip = sanitize_text_field( strtok( wp_unslash( $_SERVER[ $key ] ), ',' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                break;
            }
        }

        // ─── Rate limiting (configurable in Settings) ─────────────────────
        $rl_max    = max( 1, (int) ( $opts['rate_limit_max']    ?? 5  ) );
        $rl_window = max( 1, (int) ( $opts['rate_limit_window'] ?? 10 ) );
        if ( $ip ) {
            $rl_key   = 'fixseal_rl_' . md5( $ip );
            $rl_count = (int) get_transient( $rl_key );
            if ( $rl_count >= $rl_max ) {
                return new WP_Error( 'rate_limit', 'Too many requests. Please wait before submitting again.', [ 'status' => 429 ] );
            }
            set_transient( $rl_key, $rl_count + 1, $rl_window * MINUTE_IN_SECONDS );
        }

        // ─── Sanitize inputs ───────────────────────────────────────────────
        $description     = sanitize_textarea_field( $request->get_param( 'description' ) ?? '' );
        $submitter_name  = sanitize_text_field( $request->get_param( 'submitter_name' )  ?? '' );
        $submitter_email = sanitize_email( $request->get_param( 'submitter_email' )      ?? '' );
        $page_url        = esc_url_raw( $request->get_param( 'page_url' )                ?? '' );
        $page_title      = sanitize_text_field( $request->get_param( 'page_title' )      ?? '' );

        // Allowlist request_type and issue_type
        $allowed_request_types = [ 'fix', 'improve', 'add', 'security' ];
        $allowed_issue_types   = [ 'bug', 'visual', 'missing', 'other', 'fix', 'improve', 'add', 'security' ];
        $request_type = sanitize_key( $request->get_param( 'request_type' ) ?? 'fix' );
        $request_type = in_array( $request_type, $allowed_request_types, true ) ? $request_type : 'fix';
        $issue_type   = sanitize_key( $request->get_param( 'issue_type' )   ?? $request_type );
        $issue_type   = in_array( $issue_type, $allowed_issue_types, true ) ? $issue_type : $request_type;
        $urgency      = sanitize_key( $request->get_param( 'urgency' ) ?? 'medium' );
        $urgency      = in_array( $urgency, [ 'low', 'medium', 'high' ], true ) ? $urgency : 'medium';

        $raw_selection = $request->get_param( 'selection' );
        $raw_meta      = $request->get_param( 'meta' );
        $screenshot    = $request->get_param( 'screenshot' ); // base64 data URL

        // Sanitize structured inputs
        $selection = $this->sanitize_selection( $raw_selection );
        $meta      = $this->sanitize_meta_array( is_array( $raw_meta ) ? $raw_meta : [] );

        // Cap description length
        $description = mb_substr( $description, 0, 5000 );
        $page_title  = mb_substr( $page_title, 0, 500 );

        // Validate required fields
        if ( empty( $description ) || empty( $submitter_name ) || empty( $submitter_email ) ) {
            return new WP_Error( 'missing_fields', 'Required fields are missing.', [ 'status' => 422 ] );
        }

        // Validate email more strictly
        if ( ! is_email( $submitter_email ) ) {
            return new WP_Error( 'invalid_email', 'Invalid email address.', [ 'status' => 422 ] );
        }

        // Cap screenshot size (~2 MB base64 ≈ 1.5 MB image)
        if ( ! empty( $screenshot ) && strlen( $screenshot ) > 2 * 1024 * 1024 ) {
            $screenshot = ''; // silently drop oversized screenshot
        }

        // Map issue type labels (user-facing types from the new form)
        $type_labels = [
            'bug'      => 'Something is broken',
            'visual'   => 'Visual / display issue',
            'missing'  => "Can't find something",
            'other'    => 'Other feedback',
            // Legacy backend types
            'fix'      => 'Fix request',
            'improve'  => 'Improvement request',
            'add'      => 'New feature request',
            'security' => 'Security concern',
        ];
        $type_label = $type_labels[ $issue_type ] ?? $type_labels[ $request_type ] ?? 'Report';

        $urgency_labels = [
            'low'    => 'Whenever',
            'medium' => 'This week',
            'high'   => 'URGENT — NOW',
        ];
        $urgency_label = $urgency_labels[ $urgency ] ?? 'Normal';

        // ─── Save as custom post ───────────────────────────────────────────
        $post_title = sprintf(
            '[%s] %s — %s',
            strtoupper( $request_type ),
            $submitter_name,
            wp_date( 'Y-m-d H:i' )
        );

        $post_id = wp_insert_post( [
            'post_type'   => 'fixseal_lead',
            'post_title'  => $post_title,
            'post_content' => wp_kses_post( $description ),
            'post_status' => 'private',
        ], true );

        if ( is_wp_error( $post_id ) ) {
            return new WP_Error( 'save_failed', 'Could not save request.', [ 'status' => 500 ] );
        }

        // Save meta (all values already sanitized above)
        $meta_fields = [
            '_sd_page_url'        => $page_url,
            '_sd_page_title'      => $page_title,
            '_sd_request_type'    => $issue_type ?: $request_type,
            '_sd_urgency'         => $urgency,
            '_sd_submitter_name'  => $submitter_name,
            '_sd_submitter_email' => $submitter_email,
            '_sd_selection'       => wp_json_encode( $selection ),
            '_sd_meta'            => wp_json_encode( $meta ),
            '_sd_ip_address'      => $ip,
            '_sd_read'            => '0',
        ];

        foreach ( $meta_fields as $key => $value ) {
            update_post_meta( $post_id, $key, $value );
        }

        // ─── Save screenshot as WordPress media attachment ─────────────────
        $screenshot_url = '';
        if ( ! empty( $screenshot ) && strncmp( $screenshot, 'data:image/', 11 ) === 0 ) {
            $attach_id = $this->save_screenshot( $screenshot, $post_id );
            if ( $attach_id ) {
                update_post_meta( $post_id, '_sd_screenshot_id', $attach_id );
                $screenshot_url = wp_get_attachment_url( $attach_id );
                update_post_meta( $post_id, '_sd_screenshot_url', $screenshot_url );
            }
        }

        // ─── Save uploaded attachment ──────────────────────────────────────
        $attachment_url  = '';
        $attachment_mime = '';
        $raw_attachment  = $request->get_param( 'attachment' );
        if ( ! empty( $raw_attachment ) && is_string( $raw_attachment )
            && strncmp( $raw_attachment, 'data:', 5 ) === 0
            && strlen( $raw_attachment ) <= 13 * 1024 * 1024 // ~10 MB file
        ) {
            $upload_id = $this->save_uploaded_file( $raw_attachment, $post_id );
            if ( $upload_id ) {
                update_post_meta( $post_id, '_sd_attachment_id',   $upload_id );
                $attachment_url  = wp_get_attachment_url( $upload_id );
                $attachment_mime = get_post_mime_type( $upload_id );
                update_post_meta( $post_id, '_sd_attachment_url',  $attachment_url );
                update_post_meta( $post_id, '_sd_attachment_mime', $attachment_mime );
            }
        }

        do_action( 'fixseal_after_submission_saved', $post_id, $request, $opts );

        // ─── Send notification email ───────────────────────────────────────
        $notify_email = $opts['notification_email'] ?? get_option( 'admin_email' );
        if ( ! empty( $notify_email ) ) {
            $this->send_notification( [
                'notify_email'    => $notify_email,
                'submitter_name'  => $submitter_name,
                'submitter_email' => $submitter_email,
                'page_url'        => $page_url,
                'page_title'      => $page_title,
                'type_label'      => $type_label,
                'urgency_label'   => $urgency_label,
                'description'     => $description,
                'selection'       => $selection,
                'meta'            => $meta,
                'screenshot'      => $screenshot_url,
                'attachment_url'  => $attachment_url,
                'attachment_mime' => $attachment_mime,
                'post_id'         => $post_id,
                'ip_address'      => $ip,
            ] );
        }

        // ─── Send confirmation email to submitter ──────────────────────────
        if ( ! empty( $submitter_email ) && is_email( $submitter_email ) ) {
            $this->send_confirmation( [
                'submitter_name'  => $submitter_name,
                'submitter_email' => $submitter_email,
                'page_url'        => $page_url,
                'page_title'      => $page_title,
                'type_label'      => $type_label,
                'description'     => $description,
                'reply_to'        => $notify_email ?: get_option( 'admin_email' ),
            ], $opts );
        }

        return rest_ensure_response( [
            'success' => true,
            'message' => 'Request received.',
            'id'      => $post_id,
        ] );
    }

    // ─── AI summary ───────────────────────────────────────────────────────────
    // ─── Input sanitization helpers ───────────────────────────────────────────
    private function sanitize_meta_array( array $data ) {
        $clean = [];
        foreach ( $data as $key => $val ) {
            $k = sanitize_key( $key );
            if ( ! $k ) continue;
            if ( is_string( $val ) ) {
                $clean[ $k ] = sanitize_text_field( mb_substr( $val, 0, 500 ) );
            } elseif ( is_int( $val ) || is_float( $val ) ) {
                $clean[ $k ] = $val + 0;
            } elseif ( is_bool( $val ) ) {
                $clean[ $k ] = (bool) $val;
            } elseif ( is_array( $val ) ) {
                $clean[ $k ] = $this->sanitize_meta_array( $val );
            }
        }
        return $clean;
    }

    private function sanitize_selection( $selection ) {
        if ( ! is_array( $selection ) ) return null;
        $numeric = [ 'x', 'y', 'width', 'height', 'viewport_width', 'viewport_height' ];
        $text    = [ 'element_tag', 'element_class', 'element_id' ];
        $clean   = [];
        foreach ( $numeric as $k ) {
            if ( isset( $selection[ $k ] ) ) {
                $clean[ $k ] = (float) $selection[ $k ];
            }
        }
        foreach ( $text as $k ) {
            if ( isset( $selection[ $k ] ) ) {
                $clean[ $k ] = sanitize_text_field( mb_substr( (string) $selection[ $k ], 0, 200 ) );
            }
        }
        return $clean ?: null;
    }

    // ─── Email notification ───────────────────────────────────────────────────
    private function send_notification( $data ) {
        $site_name   = get_bloginfo( 'name' );
        $description = mb_substr( $data['description'] ?? '', 0, 100 );
        $subject     = sprintf(
            'Ticket #%d — Company: %s — %s',
            (int) ( $data['post_id'] ?? 0 ),
            $site_name,
            $description
        );

        $sel = $data['selection'];
        $sel_text = '';
        if ( is_array( $sel ) && ! empty( $sel['width'] ) ) {
            $sel_text = sprintf(
                'Selection: x=%d y=%d %dpx × %dpx',
                intval( $sel['x'] ?? 0 ),
                intval( $sel['y'] ?? 0 ),
                intval( $sel['width'] ?? 0 ),
                intval( $sel['height'] ?? 0 )
            );
            if ( ! empty( $sel['element_tag'] ) ) {
                $sel_text .= sprintf(
                    ' (element: &lt;%s%s%s&gt;)',
                    strtolower( esc_html( $sel['element_tag'] ) ),
                    ! empty( $sel['element_id'] )    ? ' id="'    . esc_html( $sel['element_id'] )    . '"' : '',
                    ! empty( $sel['element_class'] ) ? ' class="' . esc_html( $sel['element_class'] ) . '"' : ''
                );
            }
        }

        $meta = is_array( $data['meta'] ) ? $data['meta'] : [];

        $body = $this->build_email_html( [
            'type_label'      => $data['type_label'],
            'submitter_name'  => $data['submitter_name'],
            'submitter_email' => $data['submitter_email'],
            'page_url'        => $data['page_url'],
            'page_title'      => $data['page_title'],
            'description'     => $data['description'],
            'sel_text'        => $sel_text,
            'screenshot'      => $data['screenshot'] ?? '',
            'attachment_url'  => $data['attachment_url'] ?? '',
            'attachment_mime' => $data['attachment_mime'] ?? '',
            'admin_link'      => admin_url( 'edit.php?post_type=fixseal_lead' ),
            'ip_address'      => $data['ip_address'] ?? '',
            // Device & browser
            'browser_name'    => $meta['browser_name']      ?? '',
            'browser'         => mb_substr( $meta['browser'] ?? '', 0, 120 ),
            'device_type'     => $meta['device_type']       ?? '',
            'viewport'        => $meta['viewport']          ?? '',
            'screen_res'      => $meta['screen_resolution'] ?? '',
            'dpr'             => $meta['device_pixel_ratio'] ?? '',
            'language'        => $meta['language']          ?? '',
            'timezone'        => $meta['timezone']          ?? '',
            'connection'      => $meta['connection_type']   ?? '',
            // Site tech
            'wp_version'      => $meta['wordpress_version'] ?? '',
            'active_theme'    => $meta['active_theme']      ?? '',
            'php_version'     => $meta['php_version']       ?? '',
            'timestamp'       => $meta['timestamp']         ?? '',
        ] );

        $reply_to = $data['submitter_name'] . ' <' . $data['submitter_email'] . '>';
        $cc       = $data['submitter_name'] . ' <' . $data['submitter_email'] . '>';
        FixSeal_Mailer::send( $data['notify_email'], $subject, $body, $reply_to, $cc );
    }

    // ─── Confirmation email to submitter ─────────────────────────────────────
    private function send_confirmation( array $data, array $opts ) {
        $agency_name = ! empty( $opts['developer_name'] ) ? $opts['developer_name'] : get_bloginfo( 'name' );
        $seal_emoji  = ! empty( $opts['seal_emoji'] ) ? $opts['seal_emoji'] : '🦭';
        $first_name  = preg_replace( '/\s.*/', '', trim( $data['submitter_name'] ) ) ?: 'there';
        $type_label  = $data['type_label'];
        $page_title  = $data['page_title'] ?: $data['page_url'];
        $preview     = wp_trim_words( $data['description'], 25, '...' );
        $subject     = '[' . $agency_name . '] We received your request — reply within 24 hours';

        $html  = '<!DOCTYPE html><html><body style="margin:0;padding:0;background:#f1f5f9;">';
        $html .= '<div style="max-width:560px;margin:40px auto;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',sans-serif;">';

        // Header bar
        $html .= '<div style="background:#0f0f0f;border-radius:12px 12px 0 0;padding:24px 28px;display:flex;align-items:center;">';
        $html .= '<span style="font-size:22px;line-height:1;margin-right:10px;">' . esc_html( $seal_emoji ) . '</span>';
        $html .= '<span style="color:#fff;font-size:15px;font-weight:600;">' . esc_html( $agency_name ) . '</span>';
        $html .= '</div>';

        // Body
        $html .= '<div style="background:#fff;padding:32px 28px;">';
        $html .= '<p style="margin:0 0 20px;font-size:22px;font-weight:700;color:#0f0f0f;line-height:1.3;">We\'ve got your request, ' . esc_html( $first_name ) . ' ✓</p>';
        $html .= '<p style="margin:0 0 20px;font-size:15px;color:#374151;line-height:1.7;">Your <strong>' . esc_html( $type_label ) . '</strong> request for <em>' . esc_html( $page_title ) . '</em> has been received and is in our queue. Our team will review it and get back to you <strong>within 24 hours</strong>.</p>';

        // Request summary box
        $html .= '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:18px 20px;margin-bottom:24px;">';
        $html .= '<p style="margin:0 0 6px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:#94a3b8;">Your request</p>';
        $html .= '<p style="margin:0;font-size:14px;color:#475569;line-height:1.6;font-style:italic;">&ldquo;' . esc_html( $preview ) . '&rdquo;</p>';
        $html .= '</div>';

        // What happens next
        $html .= '<p style="margin:0 0 10px;font-size:13px;font-weight:700;color:#0f0f0f;text-transform:uppercase;letter-spacing:.5px;">What happens next</p>';
        $html .= '<table style="width:100%;border-collapse:collapse;margin-bottom:24px;">';
        $html .= '<tr><td style="padding:8px 0;border-bottom:1px solid #f1f5f9;vertical-align:top;width:28px;font-size:16px;">📋</td><td style="padding:8px 0 8px 8px;border-bottom:1px solid #f1f5f9;font-size:13px;color:#475569;">We review your request and diagnose the issue</td></tr>';
        $html .= '<tr><td style="padding:8px 0;border-bottom:1px solid #f1f5f9;vertical-align:top;font-size:16px;">💬</td><td style="padding:8px 0 8px 8px;border-bottom:1px solid #f1f5f9;font-size:13px;color:#475569;">You\'ll hear from us within <strong>24 hours</strong> with a plan</td></tr>';
        $html .= '<tr><td style="padding:8px 0;vertical-align:top;font-size:16px;">🛠</td><td style="padding:8px 0 8px 8px;font-size:13px;color:#475569;">We fix it and notify you the moment it\'s live</td></tr>';
        $html .= '</table>';

        $html .= '<p style="margin:0;font-size:13px;color:#94a3b8;">Questions? Just reply to this email.</p>';
        $html .= '</div>';

        $show_badge = ! empty( $opts['show_fixseal_badge'] ) && '1' === $opts['show_fixseal_badge'];

        // Footer attribution is shown only after explicit admin opt-in.
        $html .= '<div style="background:#f8fafc;border-radius:0 0 12px 12px;padding:16px 28px;font-size:12px;color:#94a3b8;border-top:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">';
        $html .= '<span>' . esc_html( $agency_name ) . '</span>';
        if ( $show_badge ) {
            $html .= '<span>Powered by <a href="https://fixseal.dmitru.com" style="color:#94a3b8;text-decoration:none;" target="_blank" rel="noopener">FixSeal</a></span>';
        }
        $html .= '</div>';

        $html .= '</div></body></html>';

        FixSeal_Mailer::send( $data['submitter_email'], $subject, $html, $data['reply_to'] );
    }

    // ─── Save screenshot data URL as a WP media attachment ────────────────────
    private function save_screenshot( $data_url, $post_id ) {
        if ( ! preg_match( '/^data:(image\/[\w+]+);base64,(.+)$/s', $data_url, $m ) ) {
            return false;
        }

        $mime = $m[1];
        $data = base64_decode( $m[2] );
        if ( ! $data ) return false;

        // Verify the decoded bytes are actually an image (prevents malware uploads)
        $info = @getimagesizefromstring( $data );
        if ( ! $info || empty( $info['mime'] ) ) {
            return false;
        }

        $allowed_mimes = [ 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ];
        $real_mime = $info['mime'];
        if ( ! in_array( $real_mime, $allowed_mimes, true ) ) {
            return false;
        }
        $mime = $real_mime; // use the verified MIME, not the client-declared one

        $ext_map = [ 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp' ];
        $ext = $ext_map[ $mime ] ?? 'jpg';

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $upload = wp_upload_bits( 'fixseal-' . $post_id . '.' . $ext, null, $data );
        if ( ! empty( $upload['error'] ) ) return false;

        $attach_id = wp_insert_attachment( [
            'post_mime_type' => $mime,
            'post_title'     => 'FixSeal Screenshot',
            'post_content'   => '',
            'post_status'    => 'inherit',
            'post_parent'    => $post_id,
        ], $upload['file'], $post_id );

        if ( is_wp_error( $attach_id ) ) return false;

        wp_update_attachment_metadata( $attach_id, wp_generate_attachment_metadata( $attach_id, $upload['file'] ) );

        return $attach_id;
    }

    // ─── Save any uploaded file (image / video / PDF) as WP media attachment ──
    private function save_uploaded_file( string $data_url, int $post_id ): int {
        if ( ! preg_match( '/^data:([\w\/\-\+]+);base64,(.+)$/s', $data_url, $m ) ) {
            return 0;
        }

        $declared_mime = $m[1];
        $raw_data      = base64_decode( $m[2] );
        if ( ! $raw_data || strlen( $raw_data ) < 8 ) {
            return 0;
        }

        $allowed = [
            'image/jpeg'      => 'jpg',
            'image/png'       => 'png',
            'image/gif'       => 'gif',
            'image/webp'      => 'webp',
            'application/pdf' => 'pdf',
            'video/mp4'       => 'mp4',
            'video/webm'      => 'webm',
            'video/quicktime' => 'mov',
        ];

        if ( ! isset( $allowed[ $declared_mime ] ) ) {
            return 0;
        }

        // Verify image content matches declared type
        if ( strncmp( $declared_mime, 'image/', 6 ) === 0 ) {
            $info = @getimagesizefromstring( $raw_data ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            if ( ! $info || empty( $info['mime'] ) || $info['mime'] !== $declared_mime ) {
                return 0;
            }
        }

        // Verify PDF magic bytes
        if ( 'application/pdf' === $declared_mime && substr( $raw_data, 0, 4 ) !== '%PDF' ) {
            return 0;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $ext    = $allowed[ $declared_mime ];
        $upload = wp_upload_bits( 'fixseal-upload-' . $post_id . '.' . $ext, null, $raw_data );
        if ( ! empty( $upload['error'] ) ) {
            return 0;
        }

        $attach_id = wp_insert_attachment( [
            'post_mime_type' => $declared_mime,
            'post_title'     => 'FixSeal Upload',
            'post_content'   => '',
            'post_status'    => 'inherit',
            'post_parent'    => $post_id,
        ], $upload['file'], $post_id );

        if ( is_wp_error( $attach_id ) ) {
            return 0;
        }

        if ( strncmp( $declared_mime, 'image/', 6 ) === 0 ) {
            wp_update_attachment_metadata( $attach_id, wp_generate_attachment_metadata( $attach_id, $upload['file'] ) );
        }

        return $attach_id;
    }

    private function build_email_html( array $d ) {
        $opts       = get_option( 'fixseal_settings', [] );
        $seal_emoji = ! empty( $opts['seal_emoji'] ) ? $opts['seal_emoji'] : '🦭';
        $screenshot_block = ! empty( $d['screenshot'] ) ? '
            <tr><td style="padding:0 32px 24px">
              <p style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:#6b7280;margin:0 0 8px">Screenshot</p>
              <img src="' . esc_url( $d['screenshot'] ) . '" alt="Screenshot" style="max-width:100%;border-radius:8px;border:1px solid #e5e7eb;display:block">
            </td></tr>' : '';

        $attachment_block = '';
        if ( ! empty( $d['attachment_url'] ) ) {
            $att_url  = esc_url( $d['attachment_url'] );
            $att_mime = $d['attachment_mime'] ?? '';
            $att_name = esc_html( basename( $d['attachment_url'] ) );
            if ( strncmp( $att_mime, 'image/', 6 ) === 0 ) {
                $attachment_block = '
            <tr><td style="padding:0 32px 24px">
              <p style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:#6b7280;margin:0 0 8px">Attached File</p>
              <a href="' . $att_url . '" target="_blank"><img src="' . $att_url . '" alt="Attached file" style="max-width:100%;border-radius:8px;border:1px solid #e5e7eb;display:block"></a>
            </td></tr>';
            } else {
                $icon = strncmp( $att_mime, 'video/', 6 ) === 0 ? '🎬' : '📄';
                $attachment_block = '
            <tr><td style="padding:0 32px 24px">
              <p style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:#6b7280;margin:0 0 8px">Attached File</p>
              <a href="' . $att_url . '" target="_blank" style="font-size:13px;color:#0070cc;text-decoration:none">' . $icon . ' ' . $att_name . '</a>
            </td></tr>';
            }
        }

        $sel_block = ! empty( $d['sel_text'] ) ? '
            <tr><td style="padding:0 32px 16px">
              <p style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:#6b7280;margin:0 0 4px">Highlighted Area</p>
              <span style="font-size:12px;color:#374151;font-family:monospace">' . $d['sel_text'] . '</span>
            </td></tr>' : '';

        // Device & browser row
        $device_parts = array_filter( [
            $d['browser_name'] ?: '',
            $d['device_type']  ?: '',
            $d['viewport']     ? 'Viewport: ' . $d['viewport'] : '',
            $d['screen_res']   ? 'Screen: ' . $d['screen_res'] : '',
            $d['language']     ?: '',
            $d['timezone']     ?: '',
            $d['connection']   ? 'Net: ' . $d['connection'] : '',
            $d['ip_address']   ? 'IP: ' . $d['ip_address']  : '',
        ] );
        $device_line = implode( ' &middot; ', array_map( 'esc_html', $device_parts ) );
        $tech_line = implode( ' &middot; ', array_filter( [
            $d['wp_version'] ? 'WP ' . esc_html( $d['wp_version'] ) : '',
            $d['php_version'] ? 'PHP ' . esc_html( $d['php_version'] ) : '',
            $d['active_theme'] ? 'Theme: ' . esc_html( $d['active_theme'] ) : '',
        ] ) );
        $email_footer = '';
        if ( ! empty( $opts['show_fixseal_badge'] ) && '1' === $opts['show_fixseal_badge'] ) {
            $email_footer = '
  <tr><td style="background:#f8fafc;border-top:1px solid #e5e7eb;padding:14px 32px;text-align:center">
    <span style="font-size:11px;color:#9ca3af">Sent by FixSeal &middot; <a href="https://dmitru.com" style="color:#9ca3af">dmitru.com</a></span>
  </td></tr>';
        }

        return '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="margin:0;padding:0;background:#f3f4f6;font-family:system-ui,sans-serif">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;padding:40px 20px">
<tr><td align="center">
<table width="600" cellpadding="0" cellspacing="0" style="background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,0.08)">

  <tr><td style="background:#0f0f0f;padding:22px 32px">
    <span style="font-size:22px;line-height:1;margin-right:10px">' . esc_html( $seal_emoji ) . '</span>
    <span style="color:#fff;font-size:15px;font-weight:700">New Issue Report</span>
  </td></tr>

  <tr><td style="background:#f8fafc;border-bottom:1px solid #e5e7eb;padding:14px 32px">
    <span style="font-size:12px;color:#6b7280">Type: </span>
    <strong style="font-size:13px;color:#111827">' . esc_html( $d['type_label'] ) . '</strong>
  </td></tr>

  ' . $screenshot_block . '
  ' . $attachment_block . '

  <tr><td style="padding:24px 32px 0">
    <p style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:#6b7280;margin:0 0 8px">What happened</p>
    <div style="font-size:15px;color:#111827;line-height:1.7;white-space:pre-wrap">' . esc_html( $d['description'] ) . '</div>
  </td></tr>

  <tr><td style="padding:20px 32px 0">
    <p style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:#6b7280;margin:0 0 4px">Page</p>
    <a href="' . esc_url( $d['page_url'] ) . '" style="font-size:13px;color:#0070cc">' . esc_html( $d['page_url'] ) . '</a>
    ' . ( $d['page_title'] ? '<br><span style="font-size:12px;color:#6b7280">' . esc_html( $d['page_title'] ) . '</span>' : '' ) . '
  </td></tr>

  ' . $sel_block . '

  <tr><td style="padding:20px 32px">
    <p style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:#6b7280;margin:0 0 6px">From</p>
    <strong style="font-size:14px;color:#111827">' . esc_html( $d['submitter_name'] ) . '</strong><br>
    <a href="mailto:' . esc_attr( $d['submitter_email'] ) . '" style="font-size:13px;color:#0070cc">' . esc_html( $d['submitter_email'] ) . '</a>
  </td></tr>

  <tr><td style="padding:0 32px 24px">
    <div style="background:#f9fafb;border-radius:8px;padding:12px 16px;font-size:11px;color:#9ca3af;font-family:monospace;line-height:2">
      ' . ( $device_line ? $device_line . '<br>' : '' ) . '
      ' . esc_html( $d['browser'] ) . '<br>
      ' . ( $tech_line ? $tech_line . '<br>' : '' ) . '
      ' . esc_html( $d['timestamp'] ) . '
    </div>
  </td></tr>

  <tr><td style="padding:0 32px 32px">
    <a href="' . esc_url( $d['admin_link'] ) . '"
       style="display:inline-block;background:#0f0f0f;color:#fff;padding:12px 24px;border-radius:8px;font-size:14px;font-weight:700;text-decoration:none">
      View in WordPress →
    </a>
  </td></tr>

  ' . $email_footer . '

</table></td></tr></table>
</body></html>';
    }
}
