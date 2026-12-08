<?php
/**
 * Self-service account security page.
 */

declare(strict_types=1);

namespace MagicLogin;

if (! defined('ABSPATH')) {
    exit;
}

final class Account
{
    public const PAGE_SLUG = 'authlatch-login';

    private string $hook_suffix = '';

    public function __construct(
        private Token_Store $tokens,
        private Email $email,
        private Passkeys $passkeys
    ) {
    }

    public function hooks(): void
    {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue']);
        add_action('admin_post_authlatch_send_self_magic_link', [$this, 'send_magic_link']);
    }

    public function menu(): void
    {
        $user = wp_get_current_user();
        if (! $user instanceof \WP_User || (! user_can_access_account_page($user) && ! current_user_can(CAPABILITY))) {
            return;
        }

        $this->hook_suffix = add_menu_page(
            __('AuthLatch', 'authlatch'),
            __('AuthLatch', 'authlatch'),
            'read',
            self::PAGE_SLUG,
            [$this, 'render'],
            MAGIC_LOGIN_URL . 'assets/brand/mark-admin.svg',
            58
        );
    }

    public function enqueue(string $hook): void
    {
        if ($hook !== $this->hook_suffix) {
            return;
        }

        wp_enqueue_style('authlatch-login-admin', MAGIC_LOGIN_URL . 'assets/css/admin.css', [], MAGIC_LOGIN_VERSION);

        if (option_bool('enable_passkeys') && passkey_library_available()) {
            wp_enqueue_script('authlatch-login-passkeys', MAGIC_LOGIN_URL . 'assets/js/passkeys.js', [], MAGIC_LOGIN_VERSION, true);
            wp_localize_script(
                'authlatch-login-passkeys',
                'MagicLoginPasskeys',
                [
                    'restUrl' => esc_url_raw(rest_url('authlatch/v1/passkeys')),
                    'nonce' => wp_create_nonce('wp_rest'),
                    'isLogin' => false,
                    'i18n' => [
                        'passkeyFailed' => __('Passkey action failed.', 'authlatch'),
                        'passkeyUnsupported' => __('This browser does not support passkeys.', 'authlatch'),
                        'passkeyAdded' => __('Passkey added.', 'authlatch'),
                        'passkeyRevoked' => __('Passkey revoked.', 'authlatch'),
                    ],
                ]
            );
        }
    }

    public function render(): void
    {
        if (! current_user_can('read')) {
            wp_die(esc_html__('Forbidden.', 'authlatch'), '', ['response' => 403]);
        }

        $user = wp_get_current_user();
        if (! $user instanceof \WP_User || $user->ID <= 0) {
            wp_die(esc_html__('Authentication required.', 'authlatch'), '', ['response' => 401]);
        }
        if (! user_can_access_account_page($user)) {
            if (current_user_can(CAPABILITY)) {
                wp_safe_redirect(add_query_arg(['page' => 'authlatch-login-settings'], admin_url('admin.php')));
                exit;
            }

            wp_die(esc_html__('This account is not allowed to use AuthLatch self-service.', 'authlatch'), '', ['response' => 403]);
        }

        $result = $this->consume_result();
        ?>
        <div class="wrap authlatch-login-admin authlatch-login-account">
            <div class="authlatch-login-brandbar">
                <img src="<?php echo esc_url(MAGIC_LOGIN_URL . 'assets/brand/authlatch-mark.svg'); ?>" alt="" width="54" height="54">
                <div>
                    <h1><?php esc_html_e('AuthLatch', 'authlatch'); ?></h1>
                    <p><?php esc_html_e('Manage passwordless access for your account.', 'authlatch'); ?></p>
                </div>
            </div>

            <?php if (! empty($result['error'])) : ?>
                <div class="notice notice-error"><p><?php echo esc_html((string) $result['error']); ?></p></div>
            <?php elseif (! empty($result['success'])) : ?>
                <div class="notice notice-success"><p><?php echo esc_html((string) $result['success']); ?></p></div>
            <?php endif; ?>

            <div class="authlatch-login-account-grid">
                <?php $this->render_magic_link_card($user); ?>
                <?php $this->passkeys->render_account_manager($user); ?>
            </div>
        </div>
        <?php
    }

    public function send_magic_link(): void
    {
        if (! current_user_can('read')) {
            wp_die(esc_html__('Forbidden.', 'authlatch'), '', ['response' => 403]);
        }

        check_admin_referer('authlatch_send_self_magic_link');

        $user = wp_get_current_user();
        if (! $user instanceof \WP_User || $user->ID <= 0 || ! is_email($user->user_email)) {
            $this->store_result(['error' => __('Could not send a login link for this account.', 'authlatch')]);
            $this->redirect();
        }

        if (! user_can_access_account_page($user)) {
            wp_die(esc_html__('This account is not allowed to use AuthLatch self-service.', 'authlatch'), '', ['response' => 403]);
        }

        if (! option_bool('enable_magic_links')) {
            $this->store_result(['error' => __('Magic links are disabled.', 'authlatch')]);
            $this->redirect();
        }

        if (! rate_limit('self-magic|' . (int) $user->ID . '|' . current_ip(), 3, 15 * MINUTE_IN_SECONDS)) {
            $this->store_result(['error' => __('Too many requests. Try again later.', 'authlatch')]);
            $this->redirect();
        }

        $options = options();
        $token = $this->tokens->create(
            (int) $user->ID,
            (int) $options['default_link_expiry_minutes'],
            (int) $user->ID,
            '',
            admin_url(),
            [],
            (int) $options['default_auto_logout_minutes']
        );

        if (! empty($token['error']) && is_wp_error($token['error'])) {
            $this->store_result(['error' => $token['error']->get_error_message()]);
            $this->redirect();
        }

        $sent = $this->email->send_magic_link($user, (string) $token['url'], (string) $token['expires_at']);
        audit($sent ? 'self_magic_link_sent' : 'self_magic_link_failed', (int) $user->ID);

        if ($sent) {
            /* translators: %s: email address. */
            $result = ['success' => sprintf(__('Login link sent to %s.', 'authlatch'), $user->user_email)];
        } else {
            $result = ['error' => __('Email delivery failed. Contact the site administrator.', 'authlatch')];
        }

        $this->store_result($result);
        $this->redirect();
    }

    private function render_magic_link_card(\WP_User $user): void
    {
        ?>
        <section class="authlatch-login-card">
            <h2><?php esc_html_e('Magic Login', 'authlatch'); ?></h2>
            <?php if (! option_bool('enable_magic_links')) : ?>
                <p><?php esc_html_e('Magic links are disabled for this site.', 'authlatch'); ?></p>
            <?php else : ?>
                <p>
                    <?php
                    printf(
                        /* translators: %s: email address. */
                        esc_html__('Send a one-time login link to %s.', 'authlatch'),
                        esc_html($user->user_email)
                    );
                    ?>
                </p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="authlatch_send_self_magic_link">
                    <?php wp_nonce_field('authlatch_send_self_magic_link'); ?>
                    <button type="submit" class="button button-primary"><?php esc_html_e('Send login link', 'authlatch'); ?></button>
                </form>
            <?php endif; ?>
        </section>
        <?php
    }

    private function store_result(array $result): void
    {
        set_transient('authlatch_account_result_' . get_current_user_id(), $result, 5 * MINUTE_IN_SECONDS);
    }

    private function consume_result(): array
    {
        $key = 'authlatch_account_result_' . get_current_user_id();
        $result = get_transient($key);
        delete_transient($key);
        return is_array($result) ? $result : [];
    }

    private function redirect(): void
    {
        wp_safe_redirect(add_query_arg(['page' => self::PAGE_SLUG], admin_url('admin.php')));
        exit;
    }
}
