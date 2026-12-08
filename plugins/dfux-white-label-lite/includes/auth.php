<?php
if (!defined('ABSPATH')) exit;

class DFUXWHLA_Auth {
    public static function init() {
        add_shortcode('dfuxwhla_login_form', [__CLASS__, 'shortcode_login_form']);
        add_shortcode('dfuxwhla_register_form', [__CLASS__, 'shortcode_register_form']);
        add_shortcode('dfuxwhla_logout_link', [__CLASS__, 'shortcode_logout_link']);

        add_filter('login_redirect', [__CLASS__, 'login_redirect'], 10, 3);
        add_filter('logout_redirect', [__CLASS__, 'logout_redirect'], 10, 3);
        add_action('init', [__CLASS__, 'handle_df_logout_endpoint']);
        add_action('init', [__CLASS__, 'handle_registration']);
        add_action('init', [__CLASS__, 'handle_password_reset']);

        add_action('wp_login', [__CLASS__, 'on_wp_login'], 10, 2);
        add_action('wp_logout', [__CLASS__, 'on_wp_logout'], 10, 1);
        add_action('wp_login_failed', [__CLASS__, 'on_login_failed'], 10, 1);
        
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_auth_scripts']);
        
        // Redirect wp-login.php GET requests to custom login page
        add_action('login_init', [__CLASS__, 'maybe_force_custom_login'], 1);
        
        // OAuth and Custom Login URL features are Pro-only (available in separate Pro plugin)
    }

    public static function on_wp_login($user_login, $user) {
        DFUXWHLA_Logging::auth_log('login_success', (int)$user->ID, ['user_login'=>$user_login]);
    }
    public static function on_wp_logout($user_id=0) {
        // Logout handler
        
        DFUXWHLA_Logging::auth_log('logout', (int)$user_id, []);
    }
    public static function on_login_failed($user_login) {
        DFUXWHLA_Logging::auth_log('login_failed', 0, ['user_login'=>$user_login]);
    }

    public static function enqueue_auth_scripts() {
        if (!is_user_logged_in()) {
            wp_enqueue_script('dfuxwhla-auth', DFUXWHLA_URL . 'assets/auth.js', ['jquery'], DFUXWHLA_Suite::VERSION, true);
            // Add inline styles
            wp_register_style('dfuxwhla-auth-styles', false, [], DFUXWHLA_Suite::VERSION);
            wp_enqueue_style('dfuxwhla-auth-styles');
            wp_add_inline_style('dfuxwhla-auth-styles', self::get_auth_styles());
        }
    }

    public static function get_auth_styles() {
        return '
        .dfuxwhla-auth-container {
            max-width: 480px;
            margin: 2.5rem auto;
            background: #ffffff;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(83, 84, 96, 0.15), 0 8px 20px rgba(83, 84, 96, 0.1);
            overflow: hidden;
            border: 1px solid rgba(83, 84, 96, 0.08);
            animation: dfuxwhlaFadeIn 0.5s ease-out;
        }
        @keyframes dfuxwhlaFadeIn {
            from {
                opacity: 0;
                transform: translateY(-20px) scale(0.98);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }
        .dfuxwhla-auth-tabs {
            display: flex;
            border-bottom: 2px solid rgba(83, 84, 96, 0.1);
            background: linear-gradient(180deg, #f8f9fa 0%, #ffffff 100%);
            position: relative;
        }
        .dfuxwhla-auth-tab {
            flex: 1;
            padding: 1.25rem 2rem;
            background: transparent;
            border: none;
            cursor: pointer;
            font-size: 15px;
            font-weight: 600;
            color: #535460;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            letter-spacing: 0.01em;
        }
        .dfuxwhla-auth-tab:hover {
            color: #5584AC;
            background: rgba(85, 132, 172, 0.05);
        }
        .dfuxwhla-auth-tab.active {
            color: #5584AC;
            background: #ffffff;
        }
        .dfuxwhla-auth-tab.active::after {
            content: "";
            position: absolute;
            bottom: -2px;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, #FFC605 0%, #5584AC 100%);
            border-radius: 3px 3px 0 0;
        }
        .dfuxwhla-auth-panel {
            display: none;
            padding: 2.5rem;
            animation: dfuxwhlaSlideIn 0.4s ease-out;
            background: #ffffff;
        }
        @keyframes dfuxwhlaSlideIn {
            from {
                opacity: 0;
                transform: translateX(15px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }
        .dfuxwhla-auth-panel.active {
            display: block;
        }
        .dfuxwhla-auth-form-group {
            margin-bottom: 1.75rem;
        }
        .dfuxwhla-auth-form-group label {
            display: block;
            margin-bottom: 0.75rem;
            font-weight: 600;
            color: #535460;
            font-size: 14px;
            letter-spacing: 0.01em;
        }
        .dfuxwhla-auth-form-group input {
            width: 100%;
            padding: 1.2rem 1rem;
            border: 2px solid rgba(83, 84, 96, 0.15);
            border-radius: 12px;
            font-size: 15px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-sizing: border-box;
            line-height: 1.5;
            background: #ffffff;
            color: #535460;
        }
        .dfuxwhla-auth-form-group input:hover {
            border-color: rgba(85, 132, 172, 0.3);
        }
        .dfuxwhla-auth-form-group input:focus {
            outline: none;
            border-color: #5584AC;
            box-shadow: 0 0 0 4px rgba(85, 132, 172, 0.1), 0 4px 12px rgba(85, 132, 172, 0.15);
            background: #ffffff;
        }
        .dfuxwhla-auth-form-group input::placeholder {
            color: rgba(83, 84, 96, 0.5);
        }
        .dfuxwhla-auth-remember {
            display: flex;
            align-items: center;
            margin-bottom: 1.75rem;
            gap: 0.75rem;
        }
        .dfuxwhla-auth-remember input[type="checkbox"] {
            width: 20px;
            height: 20px;
            margin: 0;
            cursor: pointer;
            accent-color: #5584AC;
        }
        .dfuxwhla-auth-remember label {
            margin: 0;
            font-weight: 500;
            color: #535460;
            cursor: pointer;
            font-size: 14px;
        }
        .dfuxwhla-auth-submit {
            width: 100%;
            padding: 1.5rem;
            background: linear-gradient(135deg, #FFC605 0%, #ffd633 100%);
            color: #535460;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-align: center;
            letter-spacing: 0.02em;
            box-shadow: 0 6px 20px rgba(255, 198, 5, 0.3), 0 2px 8px rgba(255, 198, 5, 0.2);
            position: relative;
            overflow: hidden;
        }
        .dfuxwhla-auth-submit::before {
            content: "";
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.3), transparent);
            transition: left 0.6s;
        }
        .dfuxwhla-auth-submit:hover {
            background: linear-gradient(135deg, #ffd633 0%, #FFC605 100%);
            box-shadow: 0 8px 24px rgba(255, 198, 5, 0.4), 0 4px 12px rgba(255, 198, 5, 0.3);
            transform: translateY(-2px);
        }
        .dfuxwhla-auth-submit:hover::before {
            left: 100%;
        }
        .dfuxwhla-auth-submit:active {
            transform: translateY(0);
            box-shadow: 0 4px 12px rgba(255, 198, 5, 0.3);
        }
        .dfuxwhla-auth-submit:disabled {
            background: rgba(83, 84, 96, 0.3);
            color: rgba(83, 84, 96, 0.6);
            cursor: not-allowed;
            box-shadow: none;
            transform: none;
        }
        .dfuxwhla-auth-submit:disabled::before {
            display: none;
        }
        .dfuxwhla-auth-links {
            margin-top: 1.75rem;
            text-align: center;
        }
        .dfuxwhla-auth-links a {
            color: #5584AC;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.3s;
            position: relative;
        }
        .dfuxwhla-auth-links a::after {
            content: "";
            position: absolute;
            bottom: -3px;
            left: 0;
            width: 0;
            height: 2px;
            background: linear-gradient(90deg, #FFC605 0%, #5584AC 100%);
            transition: width 0.3s;
        }
        .dfuxwhla-auth-links a:hover {
            color: #FFC605;
        }
        .dfuxwhla-auth-links a:hover::after {
            width: 100%;
        }
        .dfuxwhla-social-login-divider {
            margin: 2rem 0;
            text-align: center;
            position: relative;
        }
        .dfuxwhla-social-login-divider::before {
            content: "";
            position: absolute;
            top: 50%;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(83, 84, 96, 0.2), transparent);
        }
        .dfuxwhla-social-login-divider span {
            position: relative;
            background: #ffffff;
            padding: 0 1.25rem;
            color: #535460;
            font-size: 13px;
            font-weight: 500;
        }
        .dfuxwhla-social-login-buttons {
            display: flex;
            gap: 1rem;
            margin-bottom: 1.25rem;
        }
        .dfuxwhla-social-btn {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0.875rem 1.25rem;
            border: 2px solid rgba(83, 84, 96, 0.15);
            border-radius: 12px;
            background: #ffffff;
            color: #535460;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
        }
        .dfuxwhla-social-btn:hover {
            background: rgba(85, 132, 172, 0.05);
            border-color: #5584AC;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(85, 132, 172, 0.15);
        }
        .dfuxwhla-social-btn:active {
            transform: translateY(0);
        }
        .dfuxwhla-google-btn {
            border-color: rgba(83, 84, 96, 0.2);
        }
        .dfuxwhla-google-btn:hover {
            background: rgba(255, 198, 5, 0.05);
            border-color: #FFC605;
            box-shadow: 0 4px 12px rgba(255, 198, 5, 0.15);
        }
        .dfuxwhla-facebook-btn {
            background: #1877F2;
            border-color: #1877F2;
            color: #ffffff;
        }
        .dfuxwhla-facebook-btn:hover {
            background: #166fe5;
            border-color: #166fe5;
            box-shadow: 0 4px 12px rgba(24, 119, 242, 0.3);
        }
        .dfuxwhla-facebook-btn svg {
            fill: #ffffff;
        }
        .dfuxwhla-auth-message {
            padding: 1.25rem 1.5rem;
            margin-bottom: 1.5rem;
            border-radius: 12px;
            font-size: 14px;
            line-height: 1.6;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            animation: dfuxwhlaMessageSlide 0.4s ease-out;
            font-weight: 500;
        }
        @keyframes dfuxwhlaMessageSlide {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .dfuxwhla-auth-message.success {
            background: linear-gradient(135deg, rgba(255, 198, 5, 0.15) 0%, rgba(255, 198, 5, 0.05) 100%);
            color: #535460;
            border: 2px solid rgba(255, 198, 5, 0.3);
            box-shadow: 0 4px 12px rgba(255, 198, 5, 0.1);
        }
        .dfuxwhla-auth-message.error {
            background: linear-gradient(135deg, rgba(239, 68, 68, 0.1) 0%, rgba(239, 68, 68, 0.05) 100%);
            color: #991b1b;
            border: 2px solid rgba(239, 68, 68, 0.3);
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.1);
        }
        .dfuxwhla-auth-loggedin {
            text-align: center;
            padding: 2.5rem 2rem;
            background: linear-gradient(135deg, rgba(85, 132, 172, 0.1) 0%, rgba(255, 198, 5, 0.05) 100%);
            border: 2px solid rgba(85, 132, 172, 0.2);
            border-radius: 16px;
            color: #535460;
            box-shadow: 0 8px 20px rgba(85, 132, 172, 0.1);
        }
        .dfuxwhla-auth-loggedin p {
            margin: 0.75rem 0;
            font-weight: 500;
        }
        @media (max-width: 480px) {
            .dfuxwhla-auth-container {
                margin: 1rem;
                border-radius: 16px;
            }
            .dfuxwhla-auth-panel {
                padding: 2rem 1.5rem;
            }
            .dfuxwhla-auth-tab {
                padding: 1rem 1.5rem;
                font-size: 14px;
            }
        }
        ';
    }

    public static function logout_url($redirect_to='') : string {
        $url = add_query_arg('dfuxwhla_logout', '1', home_url('/'));
        if ($redirect_to) $url = add_query_arg('redirect_to', rawurlencode(esc_url_raw($redirect_to)), $url);
        return $url;
    }

    public static function login_url() : string {
        $s = DFUXWHLA_Helpers::get_settings();
        $pid = (int)($s['login_page_id'] ?? 0);
        if ($pid) {
            $p = get_permalink($pid);
            if ($p) return $p;
        }
        return wp_login_url();
    }

    public static function shortcode_login_form($atts=[]) {
        // Parse shortcode attributes
        $atts = shortcode_atts([
            'force_show' => 'false', // Set to 'true' to force show form even when logged in (for testing)
        ], $atts);
        
        // If user is logged in and force_show is not true, show logged in message
        if (is_user_logged_in() && $atts['force_show'] !== 'true') {
            $user = wp_get_current_user();
            $logout_url = self::logout_url('');
            // translators: %s: User's display name
            $logged_in_message = sprintf(esc_html__('You are logged in as %s.', 'dfux-white-label-lite'), esc_html($user->display_name));
            return '<div class="dfuxwhla-auth-loggedin">
                <p>'.$logged_in_message.'</p>
                <p><a href="'.esc_url($logout_url).'" class="dfuxwhla-auth-submit" style="display:inline-block;text-decoration:none;margin-top:1rem;">'.esc_html__('Logout', 'dfux-white-label-lite').'</a></p>
            </div>';
        }

        $s = DFUXWHLA_Helpers::get_settings();
        $redirect_to = '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET request, read-only
        if (!empty($_GET['redirect_to'])) $redirect_to = esc_url_raw(wp_unslash($_GET['redirect_to']));
        if (!$redirect_to) $redirect_to = $s['after_login_default_url'] ?? home_url('/');

        // Get messages from URL parameters
        $message = '';
        $message_type = '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET request, read-only
        if (isset($_GET['dfuxwhla_message'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET request, read-only
            $msg = sanitize_text_field(wp_unslash($_GET['dfuxwhla_message']));
            if ($msg === 'registration_success') {
                $message = __('Registration successful! Please log in with your credentials.', 'dfux-white-label-lite');
                $message_type = 'success';
            } elseif ($msg === 'password_reset_sent') {
                $message = __('Password reset link has been sent to your email.', 'dfux-white-label-lite');
                $message_type = 'success';
            } elseif ($msg === 'password_reset_success') {
                $message = __('Your password has been reset successfully. You can now log in.', 'dfux-white-label-lite');
                $message_type = 'success';
            } elseif ($msg === 'login_failed') {
                $message = __('Invalid username or password.', 'dfux-white-label-lite');
                $message_type = 'error';
            } elseif ($msg === 'session_expired') {
                $message = __('Your session has expired. Please log in again.', 'dfux-white-label-lite');
                $message_type = 'error';
            }
        }
        
        // Check for error messages
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET request, read-only
        if (isset($_GET['dfuxwhla_error'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET request, read-only
            $message = urldecode(sanitize_text_field(wp_unslash($_GET['dfuxwhla_error'])));
            $message_type = 'error';
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET request, read-only
        $current_tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'login';
        if (!in_array($current_tab, ['login', 'register', 'forgot'], true)) {
            $current_tab = 'login';
        }

        ob_start();
        ?>
        <div class="dfuxwhla-auth-container">
            <?php if ($message): ?>
                <div class="dfuxwhla-auth-message <?php echo esc_attr($message_type); ?>">
                    <?php echo esc_html($message); ?>
                </div>
            <?php endif; ?>

            <div class="dfuxwhla-auth-tabs">
                <button class="dfuxwhla-auth-tab <?php echo $current_tab === 'login' ? 'active' : ''; ?>" data-tab="login">
                    <?php esc_html_e('Login', 'dfux-white-label-lite'); ?>
                </button>
                <button class="dfuxwhla-auth-tab <?php echo $current_tab === 'register' ? 'active' : ''; ?>" data-tab="register">
                    <?php esc_html_e('Register', 'dfux-white-label-lite'); ?>
                </button>
            </div>
            
            <?php if ($current_tab === 'forgot'): ?>
                <div style="padding: 1rem 2rem; background: linear-gradient(180deg, #f8f9fa 0%, #ffffff 100%); border-bottom: 2px solid rgba(83, 84, 96, 0.1);">
                    <button class="dfuxwhla-auth-tab" style="background: transparent; border: none; padding: 0.5rem 0; color: #5584AC; cursor: pointer; font-weight: 600; transition: color 0.3s;" onmouseover="this.style.color='#FFC605'" onmouseout="this.style.color='#5584AC'" onclick="window.location.href='<?php echo esc_js(remove_query_arg('tab')); ?>'">
                        ← <?php esc_html_e('Back to Login', 'dfux-white-label-lite'); ?>
                    </button>
                </div>
            <?php endif; ?>

            <!-- Login Panel -->
            <div class="dfuxwhla-auth-panel <?php echo $current_tab === 'login' ? 'active' : ''; ?>" id="dfuxwhla-login-panel">
                <form method="post" action="<?php echo esc_url(site_url('wp-login.php', 'login_post')); ?>" class="dfuxwhla-auth-form">
                    <?php // Always post to wp-login.php for proper WordPress authentication
                          // login_url filter only affects GET requests and URLs
                          // login_redirect filter handles post-login redirects
                    ?>
                    <?php wp_nonce_field('dfuxwhla_login_action', 'dfuxwhla_login_nonce'); ?>
                    <input type="hidden" name="dfuxwhla_action" value="login">
                    <input type="hidden" name="redirect_to" value="<?php echo esc_url($redirect_to); ?>">

                    <div class="dfuxwhla-auth-form-group">
                        <label for="dfuxwhla-login-username"><?php esc_html_e('Email or Username', 'dfux-white-label-lite'); ?></label>
                        <input type="text" id="dfuxwhla-login-username" name="log" required autocomplete="username">
                    </div>

                    <div class="dfuxwhla-auth-form-group">
                        <label for="dfuxwhla-login-password"><?php esc_html_e('Password', 'dfux-white-label-lite'); ?></label>
                        <input type="password" id="dfuxwhla-login-password" name="pwd" required autocomplete="current-password">
                    </div>

                    <div class="dfuxwhla-auth-remember">
                        <input type="checkbox" id="dfuxwhla-rememberme" name="rememberme" value="forever">
                        <label for="dfuxwhla-rememberme"><?php esc_html_e('Remember me', 'dfux-white-label-lite'); ?></label>
                    </div>

                    <button type="submit" class="dfuxwhla-auth-submit"><?php esc_html_e('Log In', 'dfux-white-label-lite'); ?></button>

                    <div class="dfuxwhla-auth-links">
                        <a href="#" class="dfuxwhla-forgot-link" data-tab="forgot"><?php esc_html_e('Forgot Password?', 'dfux-white-label-lite'); ?></a>
                    </div>
                </form>
            </div>

            <!-- Register Panel -->
            <div class="dfuxwhla-auth-panel <?php echo $current_tab === 'register' ? 'active' : ''; ?>" id="dfuxwhla-register-panel">
                <form method="post" action="" class="dfuxwhla-auth-form">
                    <?php wp_nonce_field('dfuxwhla_register_action', 'dfuxwhla_register_nonce'); ?>
                    <input type="hidden" name="dfuxwhla_action" value="register">
                    <input type="hidden" name="redirect_to" value="<?php echo esc_url($redirect_to); ?>">

                    <div class="dfuxwhla-auth-form-group">
                        <label for="dfuxwhla-register-username"><?php esc_html_e('Username', 'dfux-white-label-lite'); ?> <span style="color:#ef4444">*</span></label>
                        <input type="text" id="dfuxwhla-register-username" name="user_login" required autocomplete="username" pattern="[a-zA-Z0-9_-]+" title="<?php esc_attr_e('Only letters, numbers, underscores, and hyphens allowed', 'dfux-white-label-lite'); ?>">
                    </div>

                    <div class="dfuxwhla-auth-form-group">
                        <label for="dfuxwhla-register-email"><?php esc_html_e('Email', 'dfux-white-label-lite'); ?> <span style="color:#ef4444">*</span></label>
                        <input type="email" id="dfuxwhla-register-email" name="user_email" required autocomplete="email">
                    </div>

                    <div class="dfuxwhla-auth-form-group">
                        <label for="dfuxwhla-register-password"><?php esc_html_e('Password', 'dfux-white-label-lite'); ?> <span style="color:#ef4444">*</span></label>
                        <input type="password" id="dfuxwhla-register-password" name="user_pass" required autocomplete="new-password" minlength="6">
                        <small style="color:#6b7280;font-size:12px;display:block;margin-top:0.25rem;"><?php esc_html_e('Minimum 6 characters', 'dfux-white-label-lite'); ?></small>
                    </div>

                    <div class="dfuxwhla-auth-form-group">
                        <label for="dfuxwhla-register-password-confirm"><?php esc_html_e('Confirm Password', 'dfux-white-label-lite'); ?> <span style="color:#ef4444">*</span></label>
                        <input type="password" id="dfuxwhla-register-password-confirm" name="user_pass_confirm" required autocomplete="new-password">
                    </div>

                    <button type="submit" class="dfuxwhla-auth-submit"><?php esc_html_e('Register', 'dfux-white-label-lite'); ?></button>

                    <div class="dfuxwhla-auth-links">
                        <a href="#" class="dfuxwhla-login-link" data-tab="login"><?php esc_html_e('Already have an account? Log in', 'dfux-white-label-lite'); ?></a>
                    </div>
                </form>
            </div>

            <!-- Forgot Password Panel -->
            <div class="dfuxwhla-auth-panel <?php echo $current_tab === 'forgot' ? 'active' : ''; ?>" id="dfuxwhla-forgot-panel">
                <form method="post" action="<?php echo esc_url(home_url('/')); ?>" class="dfuxwhla-auth-form">
                    <?php wp_nonce_field('dfuxwhla_forgot_action', 'dfuxwhla_forgot_nonce'); ?>
                    <input type="hidden" name="dfuxwhla_action" value="forgot_password">

                    <div class="dfuxwhla-auth-form-group">
                        <label for="dfuxwhla-forgot-email"><?php esc_html_e('Email or Username', 'dfux-white-label-lite'); ?></label>
                        <input type="text" id="dfuxwhla-forgot-email" name="user_login" required autocomplete="username">
                        <small style="color:#6b7280;font-size:12px;display:block;margin-top:0.25rem;"><?php esc_html_e('Enter your email or username to receive a password reset link', 'dfux-white-label-lite'); ?></small>
                    </div>

                    <button type="submit" class="dfuxwhla-auth-submit"><?php esc_html_e('Reset Password', 'dfux-white-label-lite'); ?></button>

                    <div class="dfuxwhla-auth-links">
                        <a href="#" class="dfuxwhla-login-link" data-tab="login"><?php esc_html_e('Back to Login', 'dfux-white-label-lite'); ?></a>
                    </div>
                </form>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function shortcode_register_form($atts=[]) {
        // Registration is now part of the main login form
        return self::shortcode_login_form($atts);
    }

    public static function shortcode_logout_link($atts=[]) {
        if (!is_user_logged_in()) return '';
        $atts = shortcode_atts([
            'label' => __('Logout', 'dfux-white-label-lite'),
            'redirect' => '',
        ], $atts);
        $redirect = $atts['redirect'] ? esc_url_raw($atts['redirect']) : '';
        $url = self::logout_url($redirect);
        return '<a class="dfuxwhla-logout-link" href="'.esc_url($url).'">'.esc_html($atts['label']).'</a>';
    }

    public static function handle_df_logout_endpoint() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET request, read-only
        $logout_param = isset($_GET['dfuxwhla_logout']) ? sanitize_text_field(wp_unslash($_GET['dfuxwhla_logout'])) : '';
        if ($logout_param === '1') {
            $redirect = '';
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET request, read-only
            if (!empty($_GET['redirect_to'])) $redirect = esc_url_raw(wp_unslash($_GET['redirect_to']));
            $user_id = get_current_user_id();
            wp_logout();
            $s = DFUXWHLA_Helpers::get_settings();
            $fallback = !empty($s['after_logout_default_url']) ? $s['after_logout_default_url'] : home_url('/');
            $final = DFUXWHLA_Helpers::role_redirect_url('logout', $fallback);
            if ($redirect) $final = $redirect;

            DFUXWHLA_Logging::auth_log('logout_redirect', (int)$user_id, ['to'=>$final]);
            wp_safe_redirect($final);
            exit;
        }
    }

    private static function is_wp_admin_url($url) : bool {
        if (!$url) return false;
        $host = wp_parse_url(home_url(), PHP_URL_HOST);
        $u_host = wp_parse_url($url, PHP_URL_HOST);
        if ($u_host && $host && strtolower($u_host) !== strtolower($host)) return false;
        $path = wp_parse_url($url, PHP_URL_PATH);
        return $path && strpos($path, '/wp-admin') !== false;
    }

    public static function login_redirect($redirect_to, $requested_redirect_to, $user) {
        if (is_wp_error($user) || !$user) return $redirect_to;

        // IMPORTANT FIX: admins should always be able to reach wp-admin without reauth loops.
        if (user_can($user, 'manage_options')) {
            // If requested redirect is a wp-admin URL, honor it.
            if (!empty($requested_redirect_to) && self::is_wp_admin_url($requested_redirect_to)) {
                return esc_url_raw($requested_redirect_to);
            }
            // Else default to wp-admin dashboard.
            return admin_url();
        }

        $s = DFUXWHLA_Helpers::get_settings();
        // Honor explicit redirect_to for non-admins too (e.g., coming from protected page)
        if (!empty($requested_redirect_to)) return esc_url_raw($requested_redirect_to);

        $roles = is_object($user) ? (array) $user->roles : [];
        
        // First, check dashboard role page mappings (priority)
        $dashboard_map = $s['dashboard_role_page_ids'] ?? [];
        if (!is_array($dashboard_map)) $dashboard_map = [];
        foreach ($roles as $r) {
            if (!empty($dashboard_map[$r])) {
                $pid = (int)$dashboard_map[$r];
                if ($pid > 0) {
                    // Verify page exists and is published
                    $page = get_post($pid);
                    if ($page && $page->post_status === 'publish' && in_array($page->post_type, ['page', 'post'], true)) {
                        $dashboard_url = get_permalink($pid);
                        if ($dashboard_url) {
                            return esc_url_raw($dashboard_url);
                        }
                    }
                }
            }
        }
        
        // Fallback to after_login_role_urls if no dashboard mapping found
        foreach ($roles as $r) {
            if (!empty($s['after_login_role_urls'][$r])) return esc_url_raw($s['after_login_role_urls'][$r]);
        }
        
        // Final fallback to default URL
        return !empty($s['after_login_default_url']) ? esc_url_raw($s['after_login_default_url']) : $redirect_to;
    }

    public static function logout_redirect($redirect_to, $requested_redirect_to, $user) {
        if (!empty($requested_redirect_to)) return $requested_redirect_to;
        $s = DFUXWHLA_Helpers::get_settings();
        $fallback = !empty($s['after_logout_default_url']) ? $s['after_logout_default_url'] : home_url('/');
        if ($user && is_object($user) && !empty($user->roles)) {
            foreach ((array)$user->roles as $r) {
                if (!empty($s['after_logout_role_urls'][$r])) return esc_url_raw($s['after_logout_role_urls'][$r]);
            }
        }
        return esc_url_raw($fallback);
    }

    public static function maybe_force_custom_login() {
        $s = DFUXWHLA_Helpers::get_settings();
        if (empty($s['force_custom_login_for_wp_login_get'])) return;

        $is_wp_login = isset($GLOBALS['pagenow']) && $GLOBALS['pagenow'] === 'wp-login.php';
        if (!$is_wp_login) return;

        // Never redirect POST - prevents breaking authentication.
        $request_method = isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : 'GET';
        if ($request_method === 'POST') return;

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET request, read-only
        $action = isset($_REQUEST['action']) ? sanitize_key($_REQUEST['action']) : 'login';
        $allowed = ['logout','lostpassword','retrievepassword','resetpass','rp','postpass'];
        if (in_array($action, $allowed, true)) return;

        if (is_user_logged_in()) return;

        $login_page_id = (int) ($s['login_page_id'] ?? 0);
        if (!$login_page_id) return;

        $url = get_permalink($login_page_id);
        if (!$url) return;

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET request, read-only
        $redirect_to = isset($_GET['redirect_to']) ? esc_url_raw(wp_unslash($_GET['redirect_to'])) : '';
        if ($redirect_to) $url = add_query_arg('redirect_to', rawurlencode($redirect_to), $url);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET request, read-only
        if (!empty($_GET['reauth'])) $url = add_query_arg('reauth', '1', $url);

        DFUXWHLA_Logging::auth_log('wp_login_redirect', 0, ['to'=>$url, 'action'=>$action]);
        wp_safe_redirect($url);
        exit;
    }

    public static function handle_registration() {
        if (!isset($_POST['dfuxwhla_action']) || $_POST['dfuxwhla_action'] !== 'register') return;
        if (!isset($_POST['dfuxwhla_register_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['dfuxwhla_register_nonce'])), 'dfuxwhla_register_action')) {
            wp_die(esc_html__('Security check failed. Please try again.', 'dfux-white-label-lite'));
        }

        // Check if site registration is enabled
        if (!get_option('users_can_register')) {
            $redirect = add_query_arg(['tab' => 'register', 'dfuxwhla_error' => urlencode(__('User registration is currently disabled.', 'dfux-white-label-lite'))], wp_get_referer() ?: home_url('/'));
            wp_safe_redirect($redirect);
            exit;
        }

        $username = sanitize_user(wp_unslash($_POST['user_login'] ?? ''));
        $email = sanitize_email(wp_unslash($_POST['user_email'] ?? ''));
        $password = sanitize_text_field(wp_unslash($_POST['user_pass'] ?? ''));
        $password_confirm = sanitize_text_field(wp_unslash($_POST['user_pass_confirm'] ?? ''));
        $redirect_to = esc_url_raw(wp_unslash($_POST['redirect_to'] ?? home_url('/')));

        $errors = [];

        if (empty($username)) {
            $errors[] = __('Username is required.', 'dfux-white-label-lite');
        } elseif (username_exists($username)) {
            $errors[] = __('This username is already taken.', 'dfux-white-label-lite');
        } elseif (!validate_username($username)) {
            $errors[] = __('Invalid username format.', 'dfux-white-label-lite');
        }

        if (empty($email)) {
            $errors[] = __('Email is required.', 'dfux-white-label-lite');
        } elseif (!is_email($email)) {
            $errors[] = __('Invalid email address.', 'dfux-white-label-lite');
        } elseif (email_exists($email)) {
            $errors[] = __('This email is already registered.', 'dfux-white-label-lite');
        }

        if (empty($password)) {
            $errors[] = __('Password is required.', 'dfux-white-label-lite');
        } elseif (strlen($password) < 6) {
            $errors[] = __('Password must be at least 6 characters.', 'dfux-white-label-lite');
        } elseif ($password !== $password_confirm) {
            $errors[] = __('Passwords do not match.', 'dfux-white-label-lite');
        }

        if (!empty($errors)) {
            $error_msg = implode(' ', $errors);
            $redirect = add_query_arg(['tab' => 'register', 'dfuxwhla_error' => urlencode($error_msg)], wp_get_referer() ?: home_url('/'));
            wp_safe_redirect($redirect);
            exit;
        }

        // Create user with role set during creation (not after)
        // Use wp_insert_user() to set role immediately, avoiding reliance on default_role
        $user_data = [
            'user_login' => $username,
            'user_email' => $email,
            'user_pass' => $password,
            'role' => 'subscriber', // Set role during creation
        ];
        
        $user_id = wp_insert_user($user_data);
        
        if (is_wp_error($user_id)) {
            $redirect = add_query_arg(['tab' => 'register', 'dfuxwhla_error' => urlencode($user_id->get_error_message())], wp_get_referer() ?: home_url('/'));
            wp_safe_redirect($redirect);
            exit;
        }

        // Log registration
        DFUXWHLA_Logging::auth_log('registration_success', $user_id, ['username' => $username, 'email' => $email]);

        // Redirect to login page with success message instead of auto-login
        // This ensures proper authentication flow and respects WordPress security practices
        $login_page_id = DFUXWHLA_Helpers::get_settings()['login_page_id'] ?? 0;
        if ($login_page_id) {
            $login_url = get_permalink($login_page_id);
            if ($login_url) {
                $redirect = add_query_arg(['tab' => 'login', 'dfuxwhla_message' => 'registration_success'], $login_url);
                wp_safe_redirect($redirect);
                exit;
            }
        }
        
        // Fallback: redirect to home with success message
        $redirect = add_query_arg('dfuxwhla_message', 'registration_success', $redirect_to);
        wp_safe_redirect($redirect);
        exit;
    }

    public static function handle_password_reset() {
        if (!isset($_POST['dfuxwhla_action']) || $_POST['dfuxwhla_action'] !== 'forgot_password') return;
        if (!isset($_POST['dfuxwhla_forgot_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['dfuxwhla_forgot_nonce'])), 'dfuxwhla_forgot_action')) {
            wp_die(esc_html__('Security check failed. Please try again.', 'dfux-white-label-lite'));
        }

        $user_login = sanitize_text_field(wp_unslash($_POST['user_login'] ?? ''));
        
        if (empty($user_login)) {
            $redirect = add_query_arg(['tab' => 'forgot', 'dfuxwhla_error' => urlencode(__('Please enter your email or username.', 'dfux-white-label-lite'))], wp_get_referer() ?: home_url('/'));
            wp_safe_redirect($redirect);
            exit;
        }

        // Retrieve password using WordPress function
        $user_data = get_user_by('login', $user_login);
        if (!$user_data && is_email($user_login)) {
            $user_data = get_user_by('email', $user_login);
        }

        if (!$user_data) {
            // Don't reveal if user exists for security
            $redirect = add_query_arg(['tab' => 'forgot', 'dfuxwhla_message' => 'password_reset_sent'], wp_get_referer() ?: home_url('/'));
            wp_safe_redirect($redirect);
            exit;
        }

        // Generate reset key
        $key = get_password_reset_key($user_data);
        
        if (is_wp_error($key)) {
            $redirect = add_query_arg(['tab' => 'forgot', 'dfuxwhla_error' => urlencode(__('Unable to generate reset key. Please try again later.', 'dfux-white-label-lite'))], wp_get_referer() ?: home_url('/'));
            wp_safe_redirect($redirect);
            exit;
        }

        // Send password reset email
        $reset_url = network_site_url("wp-login.php?action=rp&key=$key&login=" . rawurlencode($user_data->user_login), 'login');
        
        $message = __('Someone requested a password reset for the following account:', 'dfux-white-label-lite') . "\r\n\r\n";
        $message .= network_home_url('/') . "\r\n\r\n";
        // translators: %s: Username
        $message .= sprintf(__('Username: %s', 'dfux-white-label-lite'), $user_data->user_login) . "\r\n\r\n";
        $message .= __('If this was a mistake, ignore this email and nothing will happen.', 'dfux-white-label-lite') . "\r\n\r\n";
        $message .= __('To reset your password, visit the following address:', 'dfux-white-label-lite') . "\r\n\r\n";
        $message .= $reset_url . "\r\n";

        $subject = __('Password Reset', 'dfux-white-label-lite') . ' - ' . get_bloginfo('name');
        
        wp_mail($user_data->user_email, $subject, $message);

        DFUXWHLA_Logging::auth_log('password_reset_requested', $user_data->ID, ['email' => $user_data->user_email]);

        $redirect = add_query_arg(['tab' => 'forgot', 'dfuxwhla_message' => 'password_reset_sent'], wp_get_referer() ?: home_url('/'));
        wp_safe_redirect($redirect);
        exit;
    }

    // Pro features removed: Custom Login URL, OAuth/Social Login
    // These features are available in the separate Pro plugin version
    // The following methods have been removed:
    // - intercept_custom_login_url()
    // - serve_custom_login_page()
    // - filter_login_url()
    // - filter_register_url()
    // - filter_lostpassword_url()
    // - initiate_oauth()
    // - handle_google_oauth_callback()
    // - handle_facebook_oauth_callback()
    // - create_or_login_oauth_user()
    // - oauth_error_redirect()
}
