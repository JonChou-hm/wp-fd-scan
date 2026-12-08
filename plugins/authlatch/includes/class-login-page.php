<?php
/**
 * Login-page branding and widgets.
 */

declare(strict_types=1);

namespace MagicLogin;

if (! defined('ABSPATH')) {
    exit;
}

final class Login_Page
{
    private bool $forms_rendered = false;

    public function hooks(): void
    {
        add_action('login_enqueue_scripts', [$this, 'enqueue']);
        add_action('login_footer', [$this, 'render_forms_fallback'], 5);
        add_filter('login_message', [$this, 'login_message']);
        add_filter('login_headerurl', static fn (): string => home_url('/'));
        add_filter('login_headertext', static fn (): string => (string) (options()['brand_name'] ?: get_bloginfo('name')));
        add_filter('login_body_class', [$this, 'body_class']);
    }

    public function enqueue(): void
    {
        $options = options();

        wp_enqueue_style(
            'authlatch-login-login',
            MAGIC_LOGIN_URL . 'assets/css/login.css',
            [],
            MAGIC_LOGIN_VERSION
        );

        $inline_css = wp_strip_all_tags($this->inline_css($options));
        if ($inline_css !== '') {
            wp_add_inline_style('authlatch-login-login', $inline_css);
        }

        wp_enqueue_script(
            'authlatch-login-ui',
            MAGIC_LOGIN_URL . 'assets/js/login.js',
            [],
            MAGIC_LOGIN_VERSION,
            true
        );

        if (option_bool('enable_passkeys') && passkey_library_available()) {
            wp_enqueue_script(
                'authlatch-login-passkeys',
                MAGIC_LOGIN_URL . 'assets/js/passkeys.js',
                [],
                MAGIC_LOGIN_VERSION,
                true
            );
            wp_localize_script(
                'authlatch-login-passkeys',
                'MagicLoginPasskeys',
                [
                    'restUrl' => esc_url_raw(rest_url('authlatch/v1/passkeys')),
                    'nonce' => wp_create_nonce('wp_rest'),
                    'isLogin' => true,
                    'i18n' => [
                        'passkeyFailed' => __('Passkey login failed.', 'authlatch'),
                        'passkeyUnsupported' => __('This browser does not support passkeys.', 'authlatch'),
                    ],
                ]
            );
        }
    }

    public function render_passwordless_forms(): void
    {
        $options = options();
        $magic_enabled = option_bool('enable_magic_links');
        $passkey_enabled = option_bool('enable_passkeys') && passkey_library_available();
        $password_enabled = option_bool('password_login_enabled') || option_bool('allow_admin_password_login');

        if (! $magic_enabled && ! $passkey_enabled) {
            return;
        }

        $magic_label = (string) $options['magic_email_label'];
        if ($magic_label === '' || $magic_label === 'Email address') {
            $magic_label = __('Username or email address', 'authlatch');
        }

        $magic_intro = (string) $options['magic_intro'];
        if ($magic_intro === 'Enter your email address to receive a one-time login link.') {
            $magic_intro = __('Enter your username or email to receive a one-time login link.', 'authlatch');
        }

        ?>
        <div class="authlatch-login-panel" dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>" data-authlatch-login-shell>
            <div class="authlatch-login-tabs" role="tablist" aria-label="<?php echo esc_attr__('Sign-in methods', 'authlatch'); ?>">
                <?php if ($magic_enabled) : ?>
                    <button type="button" class="authlatch-login-tab is-active" role="tab" aria-selected="true" aria-controls="authlatch-login-panel-magic" id="authlatch-login-tab-magic" data-authlatch-tab="magic">
                        <?php esc_html_e('Link', 'authlatch'); ?>
                    </button>
                <?php endif; ?>
                <?php if ($passkey_enabled) : ?>
                    <button type="button" class="authlatch-login-tab<?php echo $magic_enabled ? '' : ' is-active'; ?>" role="tab" aria-selected="<?php echo $magic_enabled ? 'false' : 'true'; ?>" aria-controls="authlatch-login-panel-passkey" id="authlatch-login-tab-passkey" data-authlatch-tab="passkey">
                        <?php esc_html_e('Passkey', 'authlatch'); ?>
                    </button>
                <?php endif; ?>
                <?php if ($password_enabled) : ?>
                    <button type="button" class="authlatch-login-tab" role="tab" aria-selected="false" data-authlatch-tab="password">
                        <?php esc_html_e('Password', 'authlatch'); ?>
                    </button>
                <?php endif; ?>
            </div>

            <div class="authlatch-login-panels">
                <?php if ($magic_enabled) : ?>
                    <section class="authlatch-login-method is-active" role="tabpanel" aria-labelledby="authlatch-login-tab-magic" id="authlatch-login-panel-magic" data-authlatch-panel="magic">
                        <h2><?php echo esc_html((string) $options['magic_title']); ?></h2>
                        <p><?php echo esc_html($magic_intro); ?></p>
                        <form method="post" action="<?php echo esc_url(add_query_arg('action', 'magic_login_request', wp_login_url())); ?>" class="authlatch-login-form">
                            <?php wp_nonce_field('magic_login_request', 'magic_login_nonce'); ?>
                            <label for="authlatch-login-identifier"><?php echo esc_html($magic_label); ?></label>
                            <input type="text" name="magic_login_login" id="authlatch-login-identifier" autocomplete="username" inputmode="email" spellcheck="false" required>
                            <button type="submit" class="button button-primary authlatch-login-button"><?php echo esc_html((string) $options['magic_button_text']); ?></button>
                        </form>
                    </section>
                <?php endif; ?>

                <?php if ($passkey_enabled) : ?>
                    <section class="authlatch-login-method<?php echo $magic_enabled ? '' : ' is-active'; ?>" role="tabpanel" aria-labelledby="authlatch-login-tab-passkey" id="authlatch-login-panel-passkey" data-authlatch-panel="passkey" <?php echo $magic_enabled ? 'hidden' : ''; ?>>
                        <h2><?php esc_html_e('Passkey sign-in', 'authlatch'); ?></h2>
                        <button type="button" class="button authlatch-login-passkey-button" data-authlatch-login-passkey>
                            <?php echo esc_html((string) $options['passkey_button_text']); ?>
                        </button>
                        <p class="authlatch-login-passkey-status" data-authlatch-login-passkey-status aria-live="polite"></p>
                    </section>
                <?php endif; ?>

                <?php if ($password_enabled) : ?>
                    <section class="authlatch-login-method authlatch-login-password-method" role="tabpanel" data-authlatch-panel="password" hidden>
                        <h2><?php esc_html_e('Password sign-in', 'authlatch'); ?></h2>
                        <div class="authlatch-login-native-slot" data-authlatch-native-slot></div>
                    </section>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    public function login_message(string $message): string
    {
        $code = sanitize_key($this->input_value(INPUT_GET, 'magic_login'));

        $options = options();
        $messages = [
            'sent' => (string) $options['magic_sent_text'],
            'invalid' => __('Invalid request. Try again.', 'authlatch'),
            'rate_limited' => __('Too many attempts. Try again later.', 'authlatch'),
            'magic_login_invalid_token' => __('Invalid login link.', 'authlatch'),
            'magic_login_token_expired' => __('This login link has expired.', 'authlatch'),
            'magic_login_token_used' => __('This login link has already been used.', 'authlatch'),
            'magic_login_ip_mismatch' => __('This session is not valid from this IP address.', 'authlatch'),
            'magic_login_expired' => __('Your passwordless session has expired.', 'authlatch'),
        ];

        if (isset($messages[$code])) {
            $message = '<div class="message authlatch-login-message"><p>' . esc_html($messages[$code]) . '</p></div>' . $message;
        }

        if ($this->should_show_forms()) {
            $message .= $this->forms_html();
        }

        return $message;
    }

    public function render_forms_fallback(): void
    {
        if (! $this->should_show_forms() || $this->forms_rendered) {
            return;
        }

        echo wp_kses($this->forms_html(), $this->allowed_login_markup());
    }

    public function body_class(array $classes): array
    {
        $classes[] = 'authlatch-login-enabled';
        if (! option_bool('password_login_enabled') && ! option_bool('allow_admin_password_login')) {
            $classes[] = 'authlatch-login-password-disabled';
        }
        return $classes;
    }

    private function inline_css(array $options): string
    {
        $logo = $this->login_logo_url($options);
        $button = sanitize_hex_color((string) $options['button_color']) ?: '#0f766e';
        $button_text = sanitize_hex_color((string) $options['button_text_color']) ?: '#ffffff';
        $background = sanitize_hex_color((string) $options['background_color']) ?: '#eef7f5';

        $css = ':root{--authlatch-login-button:' . $button . ';--authlatch-login-button-text:' . $button_text . ';--authlatch-login-bg:' . $background . ';}';
        if ($logo !== '') {
            $css .= 'body.login div#login h1 a{background-image:url("' . str_replace('"', '%22', esc_url_raw($logo)) . '");background-size:contain;width:100%;}';
        } else {
            $css .= 'body.login div#login h1{display:none;}';
        }
        return $css;
    }

    private function login_logo_url(array $options): string
    {
        if (! empty($options['login_logo_url'])) {
            return esc_url_raw((string) $options['login_logo_url']);
        }

        $custom_logo_id = (int) get_theme_mod('custom_logo');
        if ($custom_logo_id <= 0) {
            return '';
        }

        $logo = wp_get_attachment_image_url($custom_logo_id, 'full');
        return is_string($logo) ? esc_url_raw($logo) : '';
    }

    private function should_show_forms(): bool
    {
        $action = sanitize_key($this->input_value(INPUT_GET, 'action'));
        if ($action === '') {
            $action = sanitize_key($this->input_value(INPUT_POST, 'action'));
        }
        $action = $action !== '' ? $action : 'login';

        return in_array($action, ['', 'login'], true);
    }

    private function forms_html(): string
    {
        if ($this->forms_rendered) {
            return '';
        }

        $this->forms_rendered = true;

        ob_start();
        $this->render_passwordless_forms();
        return wp_kses((string) ob_get_clean(), $this->allowed_login_markup());
    }

    private function input_value(int $type, string $key): string
    {
        $value = filter_input($type, $key, FILTER_UNSAFE_RAW);
        if (! is_scalar($value)) {
            return '';
        }

        return sanitize_text_field(wp_unslash((string) $value));
    }

    private function allowed_login_markup(): array
    {
        return [
            'div' => [
                'class' => true,
                'dir' => true,
                'data-authlatch-login-shell' => true,
                'role' => true,
                'aria-label' => true,
            ],
            'section' => [
                'class' => true,
                'role' => true,
                'aria-labelledby' => true,
                'id' => true,
                'data-authlatch-panel' => true,
                'hidden' => true,
            ],
            'form' => [
                'method' => true,
                'action' => true,
                'class' => true,
            ],
            'input' => [
                'type' => true,
                'name' => true,
                'id' => true,
                'value' => true,
                'autocomplete' => true,
                'inputmode' => true,
                'spellcheck' => true,
                'required' => true,
            ],
            'button' => [
                'type' => true,
                'class' => true,
                'role' => true,
                'aria-selected' => true,
                'aria-controls' => true,
                'id' => true,
                'data-authlatch-tab' => true,
                'data-authlatch-login-passkey' => true,
            ],
            'label' => [
                'for' => true,
            ],
            'h2' => [],
            'p' => [
                'class' => true,
                'data-authlatch-login-passkey-status' => true,
                'aria-live' => true,
            ],
        ];
    }
}
