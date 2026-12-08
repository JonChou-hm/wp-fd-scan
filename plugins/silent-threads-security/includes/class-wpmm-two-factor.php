<?php
if (!defined('ABSPATH')) exit;

class WPMM_Two_Factor {

    const OPTION_ENABLED = 'wpmm_2fa_enabled';
    const OPTION_SCOPE   = 'wpmm_2fa_scope'; 
    const CODE_TTL       = 10 * MINUTE_IN_SECONDS;
    const MAX_ATTEMPTS   = 5;

    public static function init() {
        add_filter('authenticate', [__CLASS__, 'maybe_intercept_login'], 30, 3);
        add_action('login_init', [__CLASS__, 'maybe_render_challenge']);
        add_action('show_user_profile', [__CLASS__, 'render_profile_section']);
        add_action('edit_user_profile', [__CLASS__, 'render_profile_section']);
        add_action('admin_post_wpmm_generate_backup_codes', [__CLASS__, 'handle_generate_backup_codes']);
        add_action('admin_post_wpmm_save_2fa_settings', [__CLASS__, 'handle_save_settings']);
    }

    const META_FORCE_2FA = 'wpmm_force_2fa_setup'; 

    public static function is_enabled_for_user($user) {
        if (!($user instanceof WP_User)) return false;

if (get_user_meta($user->ID, self::META_FORCE_2FA, true)) return true;

        if (!get_option(self::OPTION_ENABLED)) return false;

        $scope = get_option(self::OPTION_SCOPE, 'administrators');
        if ($scope === 'all') return true;

        return user_can($user, 'manage_options');
    }

public static function maybe_intercept_login($user, $username, $password) {
        if (!($user instanceof WP_User)) return $user;
        if ($password === '') return $user;
        if (!self::is_enabled_for_user($user)) return $user;

        $token = wp_generate_password(32, false);
        $code = self::generate_numeric_code();

        set_transient('wpmm_2fa_' . $token, [
            'user_id'   => $user->ID,
            'code_hash' => wp_hash_password($code),
            'attempts'  => 0,
            'created'   => time(),
        ], self::CODE_TTL);

        self::send_code_email($user, $code);

        $redirect_to = isset($_REQUEST['redirect_to']) ? esc_url_raw(wp_unslash($_REQUEST['redirect_to'])) : admin_url();

        wp_safe_redirect(add_query_arg([
            'action'      => 'wpmm_2fa',
            'token'       => $token,
            'redirect_to' => rawurlencode($redirect_to),
        ], wp_login_url()));
        exit;
    }

    public static function maybe_render_challenge() {
        if (!isset($_REQUEST['action']) || $_REQUEST['action'] !== 'wpmm_2fa') return;

        $token = isset($_REQUEST['token']) ? sanitize_text_field(wp_unslash($_REQUEST['token'])) : '';
        $pending = $token ? get_transient('wpmm_2fa_' . $token) : false;

        if (!$pending) {
            wp_die(
                sprintf(
                    'This verification session has expired or is invalid. Please <a href="%s">log in again</a>.',
                    esc_url(wp_login_url())
                ),
                'Session Expired'
            );
        }

        $notice = '';
        $mode = (isset($_REQUEST['mode']) && $_REQUEST['mode'] === 'backup') ? 'backup' : 'email';

        if ((isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : '') === 'POST') {
            if (!isset($_POST['wpmm_2fa_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['wpmm_2fa_nonce'])), 'wpmm_2fa_verify')) {
                $notice = 'Security check failed - please try again.';
            } elseif (isset($_POST['wpmm_resend']) && (int) ($pending['resends'] ?? 0) >= 3) {
                // At most 3 new codes per sign-in, so resending can't be used to get unlimited guesses.
                $notice = 'No more codes can be sent for this sign-in. Please log in again to get a new one.';
            } elseif (isset($_POST['wpmm_resend'])) {
                $user = get_user_by('id', $pending['user_id']);
                if ($user) {
                    $pending['resends'] = (int) ($pending['resends'] ?? 0) + 1;
                    $code = self::generate_numeric_code();
                    $pending['code_hash'] = wp_hash_password($code);
                    $pending['attempts'] = 0;
                    set_transient('wpmm_2fa_' . $token, $pending, self::CODE_TTL);
                    self::send_code_email($user, $code);
                }
                $notice = 'A new code has been sent to your email.';
            } elseif ($pending['attempts'] >= self::MAX_ATTEMPTS) {
                delete_transient('wpmm_2fa_' . $token);
                wp_die(
                    sprintf('Too many incorrect attempts. Please <a href="%s">log in again</a>.', esc_url(wp_login_url())),
                    'Too Many Attempts'
                );
            } else {
                $verified = false;

                if ($mode === 'email') {
                    $submitted = isset($_POST['wpmm_code']) ? sanitize_text_field(trim(wp_unslash($_POST['wpmm_code']))) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- value is cast/sanitized; PHPCS misparses the nested call.
                    $verified = ($submitted !== '') && wp_check_password($submitted, $pending['code_hash']);
                } else {
                    $submitted = isset($_POST['wpmm_backup_code']) ? sanitize_text_field(trim(wp_unslash($_POST['wpmm_backup_code']))) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- value is cast/sanitized; PHPCS misparses the nested call.
                    $verified = self::consume_backup_code($pending['user_id'], $submitted);
                }

                if ($verified) {
                    delete_transient('wpmm_2fa_' . $token);
                    $user = get_user_by('id', $pending['user_id']);
                    wp_set_auth_cookie($user->ID, true);
                    do_action('wp_login', $user->user_login, $user);

                    $redirect_to = isset($_POST['redirect_to']) ? esc_url_raw(rawurldecode(wp_unslash($_POST['redirect_to']))) : admin_url(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- value is cast/sanitized; PHPCS misparses the nested call.
                    wp_safe_redirect($redirect_to);
                    exit;
                }

                $pending['attempts']++;
                set_transient('wpmm_2fa_' . $token, $pending, self::CODE_TTL);
                $notice = ($mode === 'email') ? 'Incorrect code. Please try again.' : 'That backup code is not valid or has already been used.';
            }
        }

        self::render_challenge_form($token, $mode, $notice);
        exit;
    }

    protected static function render_challenge_form($token, $mode, $notice) {
        login_header('Verify Your Login', '', $notice ? new WP_Error('wpmm_notice', $notice) : null);

        $redirect_to = isset($_REQUEST['redirect_to']) ? esc_url_raw(wp_unslash($_REQUEST['redirect_to'])) : admin_url();
        $action_url = esc_url(add_query_arg(['action' => 'wpmm_2fa', 'token' => $token, 'mode' => $mode], wp_login_url()));
        ?>
        <form name="wpmm_2fa_form" id="wpmm_2fa_form" action="<?php echo esc_attr($action_url); ?>" method="post">
            <?php wp_nonce_field('wpmm_2fa_verify', 'wpmm_2fa_nonce'); ?>
            <input type="hidden" name="token" value="<?php echo esc_attr($token); ?>">
            <input type="hidden" name="redirect_to" value="<?php echo esc_attr($redirect_to); ?>">

            <?php if ($mode === 'email'): ?>
                <p>A 6-digit verification code has been emailed to you.</p>
                <p>
                    <label for="wpmm_code">Verification Code</label>
                    <input type="text" name="wpmm_code" id="wpmm_code" class="input" autocomplete="one-time-code" inputmode="numeric" maxlength="6" autofocus>
                </p>
                <p class="submit">
                    <button type="submit" class="button button-primary button-large">Verify &amp; Log In</button>
                    <button type="submit" name="wpmm_resend" value="1" class="button">Resend Code</button>
                </p>
                <p><a href="<?php echo esc_url(add_query_arg(['action' => 'wpmm_2fa', 'token' => $token, 'mode' => 'backup'], wp_login_url())); ?>">I don't have access to my email - use a backup code</a></p>
            <?php else: ?>
                <p>Enter one of your one-time backup codes.</p>
                <p>
                    <label for="wpmm_backup_code">Backup Code</label>
                    <input type="text" name="wpmm_backup_code" id="wpmm_backup_code" class="input" autocomplete="off" autofocus>
                </p>
                <p class="submit">
                    <button type="submit" class="button button-primary button-large">Verify &amp; Log In</button>
                </p>
                <p><a href="<?php echo esc_url(add_query_arg(['action' => 'wpmm_2fa', 'token' => $token, 'mode' => 'email'], wp_login_url())); ?>">Use the emailed code instead</a></p>
            <?php endif; ?>
        </form>
        <p id="backtowp"><a href="<?php echo esc_url(home_url('/')); ?>">&larr; Back to site</a></p>
        <?php
        login_footer();
    }

    public static function generate_numeric_code() {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    protected static function send_code_email($user, $code) {
        $subject = sprintf('[%s] Your login verification code', wp_specialchars_decode(get_bloginfo('name')));
        $message = "Your verification code is: $code\n\n"
                  . "This code expires in 10 minutes and can only be used once.\n\n"
                  . "If you did not just try to log in, you can safely ignore this email - "
                  . "your password has not been compromised just by receiving this.";
        WPMM_Email_Template::mail($user->user_email, $subject, $message);
    }

public static function generate_backup_codes($user_id, $count = 15) {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; 
        $plain = [];
        $stored = [];

        for ($i = 0; $i < $count; $i++) {
            $raw = '';
            for ($j = 0; $j < 10; $j++) {
                $raw .= $chars[random_int(0, strlen($chars) - 1)];
            }
            $code = substr($raw, 0, 5) . '-' . substr($raw, 5);
            $plain[] = $code;
            $stored[] = ['hash' => wp_hash_password($code), 'used_at' => null];
        }

        update_user_meta($user_id, 'wpmm_2fa_backup_codes', $stored);
        update_user_meta($user_id, 'wpmm_2fa_backup_codes_generated_at', current_time('mysql', true));

        return $plain; 
    }

    public static function consume_backup_code($user_id, $submitted_code) {
        if ($submitted_code === '') return false;

        $codes = get_user_meta($user_id, 'wpmm_2fa_backup_codes', true);
        if (!is_array($codes)) return false;

        foreach ($codes as $i => $entry) {
            if (!empty($entry['used_at'])) continue;
            if (wp_check_password($submitted_code, $entry['hash'])) {
                $codes[$i]['used_at'] = current_time('mysql', true);
                update_user_meta($user_id, 'wpmm_2fa_backup_codes', $codes);

                if (class_exists('WPMM_Activity_Log')) {
                    $u = get_userdata($user_id);
                    WPMM_Activity_Log::log('2fa_backup_code_used', 'user:' . $user_id, 'A backup code was used to complete login', $u ? $u->user_login : 'unknown');
                }
                return true;
            }
        }
        return false;
    }

    public static function count_unused_backup_codes($user_id) {
        $codes = get_user_meta($user_id, 'wpmm_2fa_backup_codes', true);
        if (!is_array($codes)) return 0;
        $count = 0;
        foreach ($codes as $entry) {
            if (empty($entry['used_at'])) $count++;
        }
        return $count;
    }

public static function render_profile_section($user) {
        if (!current_user_can('edit_user', $user->ID)) return;

$auto_generated_codes = null;
        if (self::is_enabled_for_user($user)) {
            $existing = get_user_meta($user->ID, 'wpmm_2fa_backup_codes', true);
            if (!is_array($existing) || count($existing) === 0) {
                $auto_generated_codes = self::generate_backup_codes($user->ID);
            }
        }
        ?>
        <h2>Two-Factor Authentication</h2>
        <table class="form-table">
            <tr>
                <th>Status for this account</th>
                <td><?php echo self::is_enabled_for_user($user) ? 'Required (site-wide setting is on)' : 'Not currently required'; ?></td>
            </tr>
            <tr>
                <th>Backup Codes</th>
                <td>
                    <?php if ($auto_generated_codes): ?>
                        <div class="notice notice-warning inline"><p><strong>Backup codes have been generated for your account - save these now, they will not be shown again:</strong></p><pre style="font-size:14px;line-height:1.6;"><?php echo esc_html(implode("\n", $auto_generated_codes)); ?></pre></div>
                    <?php endif; ?>

                    <?php
                    $remaining = self::count_unused_backup_codes($user->ID);
                    echo esc_html($remaining) . ' unused backup code' . ($remaining === 1 ? '' : 's') . ' remaining.';
                    ?>

                    <?php if (isset($_GET['wpmm_show_codes'])):
                        $show_token = sanitize_text_field(wp_unslash($_GET['wpmm_show_codes']));
                        $data = get_transient('wpmm_2fa_show_codes_' . $show_token);
                        if ($data && (int) $data['user_id'] === (int) $user->ID) {
                            delete_transient('wpmm_2fa_show_codes_' . $show_token);
                            echo '<div class="notice notice-warning inline"><p><strong>Save these backup codes now - each can be used once, and they will not be shown again:</strong></p><pre style="font-size:14px;line-height:1.6;">' . esc_html(implode("\n", $data['codes'])) . '</pre></div>';
                        }
                    endif; ?>

                    <p>
                        <a href="<?php echo esc_attr(wp_nonce_url(admin_url('admin-post.php?action=wpmm_generate_backup_codes&user_id=' . (int) $user->ID), 'wpmm_generate_backup_codes')); ?>"
                           class="button"
                           onclick="return confirm('This will invalidate all existing backup codes for this account and generate a fresh set. Continue?');">Generate New Backup Codes</a>
                    </p>
                </td>
            </tr>
        </table>
        <?php
    }

    public static function handle_generate_backup_codes() {
        check_admin_referer('wpmm_generate_backup_codes');

        $user_id = isset($_REQUEST['user_id']) ? (int) $_REQUEST['user_id'] : get_current_user_id();
        if (!current_user_can('edit_user', $user_id)) {
            wp_die('You do not have permission to do this.');
        }

        $codes = self::generate_backup_codes($user_id);

        $show_token = wp_generate_password(20, false);
        set_transient('wpmm_2fa_show_codes_' . $show_token, ['user_id' => $user_id, 'codes' => $codes], 5 * MINUTE_IN_SECONDS);

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('2fa_backup_codes_generated', 'user:' . $user_id, 'New backup codes generated (previous codes invalidated)');
        }

        $redirect = ($user_id === get_current_user_id()) ? admin_url('profile.php') : admin_url('user-edit.php?user_id=' . $user_id);
        wp_safe_redirect(add_query_arg('wpmm_show_codes', $show_token, $redirect));
        exit;
    }

public static function handle_save_settings() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_save_2fa_settings');

        $was_enabled = (bool) get_option(self::OPTION_ENABLED, false);
        update_option(self::OPTION_ENABLED, isset($_POST['enabled']) ? 1 : 0);
        $scope = (isset($_POST['scope']) && $_POST['scope'] === 'all') ? 'all' : 'administrators';
        update_option(self::OPTION_SCOPE, $scope);

if (isset($_POST['enabled'])) {
            self::ensure_backup_codes_for_all_qualifying_users();
        }

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('2fa_settings_changed', 'site', 'Two-Factor Authentication set to: ' . (isset($_POST['enabled']) ? 'ON' : 'OFF') . " ($scope)");
        }

        wp_safe_redirect(admin_url('admin.php?page=wpmm-settings-hub&tab=general&saved=1') . '#two-factor-auth');
        exit;
    }

public static function ensure_backup_codes_for_all_qualifying_users() {
        $users = get_users();
        foreach ($users as $user) {
            if (!self::is_enabled_for_user($user)) continue;
            $existing = get_user_meta($user->ID, 'wpmm_2fa_backup_codes', true);
            if (is_array($existing) && count($existing) > 0) continue;
            self::generate_backup_codes($user->ID);
        }
    }
}
