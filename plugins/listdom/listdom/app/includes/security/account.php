<?php

class LSD_Security_Account extends LSD_Base
{
    public function init(): void
    {
        add_shortcode('listdom-account-security', [$this, 'render']);
        add_action('wp_ajax_lsd_account_security', [$this, 'ajax']);
        add_action('wp_ajax_nopriv_lsd_account_security', [$this, 'ajax']);
        add_action('login_form_lsd-email-change', [$this, 'confirm_email_screen']);
        add_action('manage_export-personal-data_custom_column', [$this, 'privacy_column'], 10, 2);
        add_action('manage_erase-personal-data_custom_column', [$this, 'privacy_column'], 10, 2);
        add_filter('manage_export-personal-data_columns', [$this, 'privacy_columns']);
        add_filter('manage_erase-personal-data_columns', [$this, 'privacy_columns']);
        add_action('template_redirect', [$this, 'deletion_page']);
        add_action('wp_privacy_personal_data_erased', [$this, 'complete_deletion']);
        add_filter('user_request_action_email_subject', [$this, 'deletion_subject'], 10, 3);
        add_filter('user_request_action_email_content', [$this, 'deletion_email'], 10, 2);
    }

    public static function input(string $key, ?array $source = null): string
    {
        $source = $source ?? $_POST;
        return isset($source[$key]) && is_string($source[$key]) ? wp_unslash($source[$key]) : '';
    }

    public function render($atts = []): string
    {
        if (LSD_Auth::requested($atts)) return LSD_Auth::frontend($atts);
        if (LSD_Security_Recovery::requested() && !LSD_Security_Recovery::dropdown()) return (new LSD_Security_Recovery())->frontend();

        if (!is_user_logged_in()) return (new LSD_Shortcodes_Auth())->auth(['redirect' => self::url(), 'explicit_redirect' => true]);
        (new LSD_Assets())->site(true);
        nocache_headers();
        $user = wp_get_current_user();
        $security = LSD_Security::settings();
        $instance = wp_unique_id('lsd-security-');
        $pending_email = $security['sections']['email']['enabled'] ? get_user_meta($user->ID, '_lsd_email_change', true) : [];
        $totp_enabled = LSD_Security_Totp::enabled($user->ID);
        $deadline = LSD_Security_Totp::deadline($user->ID);
        $sessions = $security['sections']['sessions']['enabled'] ? wp_get_all_sessions() : [];
        $current_session = $security['sections']['sessions']['enabled'] ? WP_Session_Tokens::get_instance($user->ID)->get(wp_get_session_token()) : null;
        ob_start();
        include lsd_template('auth/security.php');
        return ob_get_clean();
    }

    public static function url(): string
    {
        $page_id = (int) LSD_Security::settings()['page'];
        $page = $page_id ? get_post($page_id) : null;
        if (!$page || $page->post_type !== 'page' || $page->post_status !== 'publish') return '';
        return (string) get_permalink($page);
    }

    public function ajax(): void
    {
        nocache_headers();
        $user_id = get_current_user_id();
        if (!$user_id) $this->response(['success' => 0, 'code' => 'lsd_authentication_required', 'message' => __('Please sign in again.', 'listdom')]);
        if (!wp_verify_nonce(self::input('_wpnonce'), 'lsd_account_security')) $this->response(['success' => 0, 'code' => 'lsd_nonce', 'message' => __('Security nonce is missing or invalid.', 'listdom')]);
        $result = $this->perform($user_id, $_POST);
        if (is_wp_error($result))
        {
            $data = $result->get_error_data();
            $this->response(['success' => 0, 'code' => $result->get_error_code(), 'message' => $result->get_error_message(), 'retry_after' => is_array($data) ? ($data['retry_after'] ?? 0) : 0, 'countdown' => is_array($data) ? ($data['countdown'] ?? null) : null]);
        }
        $this->response(['success' => 1] + $result);
    }

    /** Internal own-account operation; AJAX derives user_id only from the session. */
    public function perform(int $user_id, array $input)
    {
        $operation = self::input('operation', $input);
        $allowed = ['password', 'email_request', 'email_resend', 'email_cancel', 'totp_begin', 'totp_confirm', 'totp_disable', 'totp_codes', 'sessions_others', 'sessions_current', 'privacy_export', 'privacy_erasure', 'privacy_delete'];
        if (!in_array($operation, $allowed, true)) return new WP_Error('lsd_security_operation', __('Invalid account security action.', 'listdom'));
        $user = get_userdata($user_id);
        if (!$user) return new WP_Error('lsd_authentication_required', __('Please sign in again.', 'listdom'));
        $settings = LSD_Security::settings();
        if (strpos($operation, 'email_') === 0 && empty($settings['sections']['email']['enabled'])) return new WP_Error('lsd_email_change_disabled', __('Email changes are disabled by the administrator.', 'listdom'));
        if (strpos($operation, 'privacy_') === 0 && $operation !== 'privacy_delete' && empty($settings['sections']['privacy']['enabled'])) return new WP_Error('lsd_privacy_disabled', __('Privacy requests are disabled by the administrator.', 'listdom'));
        if (strpos($operation, 'sessions_') === 0 && empty($settings['sections']['sessions']['enabled'])) return new WP_Error('lsd_sessions_disabled', __('Session management is disabled by the administrator.', 'listdom'));
        if (strpos($operation, 'totp_') === 0 && !LSD_Security_Totp::offered($user_id)) return new WP_Error('lsd_totp_disabled', __('Two-factor authentication is disabled by the administrator.', 'listdom'));
        if ($operation !== 'sessions_current')
        {
            $auth = LSD_Security::reauthenticate($user_id, self::input('current_password', $input), self::input('code', $input));
            if (is_wp_error($auth)) return $auth;
        }
        if ($operation === 'password')
        {
            $password = self::input('password', $input);
            $valid = LSD_Security::password($password, self::input('password_confirmation', $input));
            if (is_wp_error($valid)) return $valid;
            wp_set_password($password, $user_id);
            LSD_Security::revoke_credentials($user_id);
            wp_clear_auth_cookie();
            do_action('lsd_user_password_reset', $user_id);
            return ['message' => __('Password updated. Please sign in again.', 'listdom'), 'redirect' => wp_login_url()];
        }
        if ($operation === 'email_request') return self::request_email($user_id, self::input('email', $input));
        if ($operation === 'email_resend')
        {
            $pending = get_user_meta($user_id, '_lsd_email_change', true);
            if (!is_array($pending)) return new WP_Error('lsd_email_change_missing', __('There is no pending email change.', 'listdom'));
            return self::request_email($user_id, $pending['email']);
        }
        if ($operation === 'email_cancel')
        {
            delete_user_meta($user_id, '_lsd_email_change');
            return ['message' => __('Pending email change cancelled.', 'listdom'), 'refresh' => 1];
        }
        if (strpos($operation, 'totp_') === 0)
        {
            // Enrolled accounts already consumed the same budget during reauthentication.
            if ($operation !== 'totp_begin' && !LSD_Security_Totp::enabled($user_id))
            {
                $limit = LSD_Security_Rate::second_factor($user_id, 'account:' . $user_id);
                if (is_wp_error($limit)) return $limit;
            }
            if ($operation === 'totp_begin')
            {
                $setup = LSD_Security_Totp::begin($user_id);
                return is_wp_error($setup) ? $setup : ['message' => __('Scan the QR code or enter the setup key in your authenticator, then confirm its code.', 'listdom'), 'setup' => $setup];
            }
            if ($operation === 'totp_confirm')
            {
                $codes = LSD_Security_Totp::confirm($user_id, self::input('enrollment_code', $input));
                return is_wp_error($codes) ? $codes : ['message' => __('Authenticator enabled. Save these recovery codes; they are shown only once. Each line is a separate, single-use code; enter only one when signing in.', 'listdom'), 'codes' => $codes, 'refresh' => 1];
            }
            if (!LSD_Security_Totp::enabled($user_id)) return new WP_Error('lsd_totp_disabled', __('Two-factor authentication is not enabled.', 'listdom'));
            if ($operation === 'totp_codes') return ['message' => __('Save your replacement recovery codes. Previous codes no longer work. Each line is a separate, single-use code; enter only one when signing in.', 'listdom'), 'codes' => LSD_Security_Totp::recovery_codes($user_id)];
            if (LSD_Security_Totp::enforced($user_id)) return new WP_Error('lsd_totp_enforced', __('Your user role requires two-factor authentication.', 'listdom'));
            LSD_Security_Totp::reset($user_id);
            wp_clear_auth_cookie();
            return ['message' => __('Authenticator disabled. Please sign in again.', 'listdom'), 'redirect' => wp_login_url()];
        }
        if ($operation === 'sessions_others')
        {
            wp_destroy_other_sessions();
            LSD_Security_API::revoke($user_id);
            update_user_meta($user_id, '_lsd_security_epoch', wp_generate_password(32, false));
            return ['message' => __('Other sessions and Listdom API credentials have been revoked.', 'listdom'), 'refresh' => 1];
        }
        if ($operation === 'sessions_current')
        {
            wp_logout();
            do_action('lsd_security_logged_out', $user_id);
            return ['message' => __('You are signed out.', 'listdom'), 'redirect' => wp_login_url()];
        }
        $export = $operation === 'privacy_export';
        if ($operation !== 'privacy_delete' && empty($settings['sections']['privacy'][$export ? 'export' : 'erasure'])) return new WP_Error('lsd_privacy_disabled', __('This request type is disabled by the administrator.', 'listdom'));
        if (self::input('confirm', $input) !== '1') return new WP_Error('lsd_confirmation_required', __('Please confirm this request.', 'listdom'));
        $limit = LSD_Security_Rate::check('privacy', (string) $user_id);
        if (is_wp_error($limit)) return $limit;
        if ($operation === 'privacy_delete') return self::request_deletion($user);
        $request = wp_create_user_request($user->user_email, $export ? 'export_personal_data' : 'remove_personal_data', ['lsd_delete_account' => $operation === 'privacy_delete', 'lsd_user_id' => $user_id]);
        if (is_wp_error($request)) return $request;
        if (!function_exists('wp_send_user_request')) require_once ABSPATH . 'wp-admin/includes/user.php';
        $sent = wp_send_user_request($request);
        if (is_wp_error($sent)) return $sent;
        do_action('lsd_security_privacy_requested', $request, $user_id, $operation);
        return ['message' => __('Check your email to confirm the request. An administrator will review it; your account and business records have not been deleted.', 'listdom')];
    }

    private static function request_deletion(WP_User $user)
    {
        if (is_multisite() && (!is_user_member_of_blog($user->ID) || is_super_admin($user->ID))) return new WP_Error('lsd_deletion_role', __('This account cannot be deleted here. Contact the site administrator.', 'listdom'));

        foreach ($user->roles as $role)
            if (!LSD_Security::safe_role($role)) return new WP_Error('lsd_deletion_role', __('This account cannot be deleted here. Contact the site administrator.', 'listdom'));
        $request = wp_create_user_request($user->user_email, 'remove_personal_data', ['lsd_delete_account' => 1, 'lsd_user_id' => $user->ID]);
        if (is_wp_error($request)) return $request;

        // Core erasers may anonymize comments before the completion hook runs.
        update_post_meta($request, '_lsd_deletion_comments', get_comments(['user_id' => $user->ID, 'status' => 'any', 'fields' => 'ids', 'number' => 0]));
        if (!function_exists('wp_send_user_request')) require_once ABSPATH . 'wp-admin/includes/user.php';
        $sent = wp_send_user_request($request);
        if (is_wp_error($sent))
        {
            wp_delete_post($request, true);
            return $sent;
        }
        do_action('lsd_security_privacy_requested', $request, $user->ID, 'privacy_delete');
        return ['message' => __('Check your email to confirm account deletion. An administrator will complete the erasure request before your account and listings are removed.', 'listdom')];
    }

    public function deletion_subject(string $subject, string $sitename, array $email): string
    {
        if (empty($email['request']->request_data['lsd_delete_account'])) return $subject;
        /* translators: %s: Site name. */
        return sprintf(__('[%s] Confirm account and listing deletion', 'listdom'), $sitename);
    }

    public function deletion_email(string $content, array $email): string
    {
        if (empty($email['request']->request_data['lsd_delete_account'])) return $content;
        return str_replace('###DESCRIPTION###', __('Permanently delete your account and listings after administrator review. Records that must be retained may remain.', 'listdom'), $content);
    }

    /** A public entry point for a store listing's account-deletion URL. */
    public function deletion_page(): void
    {
        if (!isset($_GET['listdom_delete_account'])) return;
        nocache_headers();
        $message = '';
        $submitted = false;
        if ($_SERVER['REQUEST_METHOD'] === 'POST')
        {
            if (!wp_verify_nonce(self::input('_wpnonce'), 'lsd_deletion_web')) $message = __('Please reload the page and try again.', 'listdom');
            else
            {
                $email = sanitize_email(self::input('email'));
                if (!is_email($email)) $message = __('Enter a valid email address.', 'listdom');
                else
                {
                    $limit = LSD_Security_Rate::check('privacy_web', $email);
                    if (is_wp_error($limit)) $message = $limit->get_error_message();
                    else
                    {
                        $user = get_user_by('email', $email);
                        if ($user instanceof WP_User) self::request_deletion($user);
                        $submitted = true;
                        $message = __('If this address belongs to an account, check its inbox for a confirmation email. If no email arrives, contact the site administrator about any existing request.', 'listdom');
                    }
                }
            }
        }
        (new LSD_Assets())->site(true);
        include lsd_template('auth/deletion-request.php');
        exit;
    }

    /** WordPress runs every registered eraser before marking the request complete. */
    public function complete_deletion(int $request_id): void
    {
        $request = wp_get_user_request($request_id);
        if (!$request || empty($request->request_data['lsd_delete_account'])) return;
        $user_id = (int) ($request->request_data['lsd_user_id'] ?? 0);
        $user = $user_id ? get_userdata($user_id) : false;
        if (!$user || strcasecmp($user->user_email, $request->email) !== 0) return;
        if (is_multisite() && (!is_user_member_of_blog($user_id) || is_super_admin($user_id))) return;
        foreach ($user->roles as $role) if (!LSD_Security::safe_role($role)) return;
        // Retained comments still identify the user; leave their account and posts for manual review.
        if (get_comments(['user_id' => $user_id, 'status' => 'any', 'count' => true])) return;

        // Pending claims can block user deletion even when the user owns no listings.
        if (class_exists(\LSDPACCLM\Addon::class) && method_exists(\LSDPACCLM\Addon::class, 'delete_user')) (new \LSDPACCLM\Addon())->delete_user($user_id);

        // Include all review statuses, even those no longer registered by a disabled add-on.
        foreach (get_posts(['post_type' => 'listdom-review', 'post_status' => array_merge(['any'], array_keys(get_post_stati())), 'meta_key' => 'lsd_user', 'meta_value' => $user_id, 'numberposts' => -1, 'fields' => 'ids']) as $review_id)
        {
            update_post_meta($review_id, 'lsd_name', __('Anonymous', 'listdom'));
            update_post_meta($review_id, 'lsd_email', '');
            update_post_meta($review_id, 'lsd_user', 0);
        }

        $comment_ids = (array) get_post_meta($request_id, '_lsd_deletion_comments', true);
        foreach (array_unique(array_map('absint', $comment_ids)) as $comment_id)
            if ($comment_id) wp_delete_comment($comment_id, true);
        // A billing or ownership integration may veto listing deletion; preserve uploads in that case.
        foreach (get_posts(['post_type' => LSD_Base::PTYPE_LISTING, 'post_status' => array_keys(get_post_stati()), 'author' => $user_id, 'numberposts' => -1, 'fields' => 'ids']) as $listing_id)
            if (!wp_delete_post($listing_id, true)) return;
        foreach (get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'author' => $user_id, 'numberposts' => -1, 'fields' => 'ids']) as $attachment_id)
            wp_delete_attachment($attachment_id, true);
        do_action('lsd_account_deletion_cleanup', $user_id, $request_id);
        if (!function_exists('wp_delete_user')) require_once ABSPATH . 'wp-admin/includes/user.php';
        // On multisite WordPress removes only current-site membership and authored posts.
        wp_delete_user($user_id);
    }

    public static function validate_email(int $user_id, string $email)
    {
        if (empty(LSD_Security::settings()['sections']['email']['enabled'])) return new WP_Error('lsd_email_change_disabled', __('Email changes are disabled by the administrator.', 'listdom'));
        if (!is_email($email)) return new WP_Error('lsd_email_invalid', __('Enter a valid email address.', 'listdom'));
        $owner = email_exists($email);
        if ($owner && (int) $owner !== $user_id) return new WP_Error('lsd_email_conflict', __('This email address is unavailable.', 'listdom'));
        if (is_multisite() && is_email_address_unsafe($email)) return new WP_Error('lsd_email_invalid', __('This email domain is not allowed by the network.', 'listdom'));
        return true;
    }

    /** Call only after password/second-factor reauthentication in the adapter. */
    public static function request_email(int $user_id, string $email)
    {
        $email = sanitize_email($email);
        $valid = self::validate_email($user_id, $email);
        if (is_wp_error($valid)) return $valid;
        $user = get_userdata($user_id);
        if (strcasecmp($user->user_email, $email) === 0) return new WP_Error('lsd_email_unchanged', __('This is already your current email address.', 'listdom'));
        $limit = LSD_Security_Rate::check('email_change', (string) $user_id);
        if (is_wp_error($limit)) return $limit;
        $data = ['user' => $user_id, 'email' => $email, 'old_email' => $user->user_email, 'fingerprint' => LSD_Security_Challenge::fingerprint($user)];
        $token = LSD_Security_State::issue('email', $data, DAY_IN_SECONDS);
        $data['hash'] = hash('sha256', $token);
        $data['expires'] = time() + DAY_IN_SECONDS;
        $previous = get_user_meta($user_id, '_lsd_email_change', true);
        update_user_meta($user_id, '_lsd_email_change', $data);
        $url = add_query_arg(['action' => 'lsd-email-change', 'key' => $token], site_url('wp-login.php', 'login'));
        if (!LSD_Notifications_Security::email_change($user_id, 'confirmation', $user->user_email, $email, $url))
        {
            if ($previous) update_user_meta($user_id, '_lsd_email_change', $previous);
            else delete_user_meta($user_id, '_lsd_email_change', $data);
            return new WP_Error('lsd_email_delivery', __('The confirmation email could not be sent. Please try again later.', 'listdom'));
        }
        LSD_Notifications_Security::email_change($user_id, 'requested', $user->user_email, $email);
        return ['message' => __('Check your new address to confirm the change. Your current address is still active.', 'listdom'), 'refresh' => 1];
    }

    public static function confirm_email(string $token)
    {
        $data = LSD_Security_State::read('email', $token);
        $user = $data ? get_userdata($data['user']) : false;
        $pending = $user ? get_user_meta($user->ID, '_lsd_email_change', true) : [];
        if (!$user || !is_array($pending) || !hash_equals($pending['hash'] ?? '', hash('sha256', $token)) || !hash_equals($data['fingerprint'], LSD_Security_Challenge::fingerprint($user))) return new WP_Error('lsd_email_change_expired', __('This email-change link is invalid, expired, or superseded.', 'listdom'));
        $valid = self::validate_email($user->ID, $data['email']);
        if (is_wp_error($valid)) return $valid;
        // WordPress emails have no unique database index. Serialize competing claims.
        $claim = LSD_Security::reserve_email($data['email']);
        if (is_wp_error($claim)) return $claim;
        try
        {
            $valid = self::validate_email($user->ID, $data['email']);
            if (is_wp_error($valid)) return $valid;
            if (!LSD_Security_State::consume('email', $token) || !delete_user_meta($user->ID, '_lsd_email_change', $pending)) return new WP_Error('lsd_email_change_expired', __('This email-change link has already been used or cancelled.', 'listdom'));
            $saved = wp_update_user(['ID' => $user->ID, 'user_email' => $data['email']]);
            if (is_wp_error($saved)) return $saved;
            LSD_Security_API::revoke($user->ID);
            update_user_meta($user->ID, LSD_User::META_VERIFICATION_STATUS, 'verified');
            LSD_Notifications_Security::email_change($user->ID, 'completed', $data['old_email'], $data['email']);
            do_action('lsd_security_email_changed', $user->ID, $data['old_email'], $data['email']);
            return true;
        }
        finally { LSD_Security_State::delete($claim['name'], $claim['record']); }
    }

    public function confirm_email_screen(): void
    {
        nocache_headers();
        header('Referrer-Policy: no-referrer');
        $token = self::input('key', $_REQUEST);
        $enabled = !empty(LSD_Security::settings()['sections']['email']['enabled']);
        $message = $enabled ? __('Confirm your new email address. Your previous address remains active until you confirm.', 'listdom') : __('Email changes are disabled by the administrator.', 'listdom');
        $complete = false;
        if ($_SERVER['REQUEST_METHOD'] === 'POST')
        {
            check_admin_referer('lsd_email_change_' . $token);
            $result = self::confirm_email($token);
            $complete = !is_wp_error($result);
            $message = $complete ? __('Your email address has been updated.', 'listdom') : $result->get_error_message();
        }
        login_header(esc_html__('Confirm Email Change', 'listdom'));
        echo '<p role="status">' . esc_html($message) . '</p>';
        if (!$complete && $enabled)
        {
            echo '<form method="post">';
            wp_nonce_field('lsd_email_change_' . $token);
            echo '<input type="hidden" name="key" value="' . esc_attr($token) . '"><button type="submit" class="button button-primary">' . esc_html__('Confirm email address', 'listdom') . '</button></form>';
        }
        echo '<p><a href="' . esc_url(wp_login_url()) . '">' . esc_html__('Sign in', 'listdom') . '</a></p>';
        login_footer();
        exit;
    }

    public function privacy_columns(array $columns): array
    {
        $columns['lsd_account_intent'] = __('Listdom Account', 'listdom');
        return $columns;
    }

    public function privacy_column(string $column, $request): void
    {
        if ($column !== 'lsd_account_intent') return;
        if ($request && !empty($request->request_data['lsd_delete_account'])) echo esc_html__('Account deletion requested. Review ownership, subscriptions, payments, and retained records before completing erasure. Completing erasure removes a standard user and their posts from this site; accounts with retained comments or privileged roles need manual review.', 'listdom');
    }
}
