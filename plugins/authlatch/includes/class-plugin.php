<?php
/**
 * Plugin composition root.
 */

declare(strict_types=1);

namespace MagicLogin;

if (! defined('ABSPATH')) {
    exit;
}

final class Plugin
{
    private static ?self $instance = null;

    private Token_Store $tokens;
    private Email $email;
    private SMTP $smtp;
    private Session_Guard $sessions;
    private Magic_Link $magic_links;
    private Login_Page $login_page;
    private Passkeys $passkeys;
    private Account $account;
    private Admin $admin;

    private function __construct()
    {
        $this->tokens = new Token_Store();
        $this->email = new Email();
        $this->smtp = new SMTP();
        $this->sessions = new Session_Guard();
        $this->magic_links = new Magic_Link($this->tokens, $this->email, $this->sessions);
        $this->login_page = new Login_Page();
        $this->passkeys = new Passkeys($this->sessions);
        $this->account = new Account($this->tokens, $this->email, $this->passkeys);
        $this->admin = new Admin($this->tokens);
    }

    public static function instance(): self
    {
        if (! self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function boot(): void
    {
        $this->sessions->hooks();
        $this->smtp->hooks();
        $this->magic_links->hooks();
        $this->login_page->hooks();
        $this->passkeys->hooks();
        $this->account->hooks();
        $this->admin->hooks();

        add_action('magic_login_cleanup', [$this->tokens, 'cleanup']);
        add_filter('plugin_action_links_' . plugin_basename(MAGIC_LOGIN_FILE), [$this, 'plugin_action_links']);
    }

    public function plugin_action_links(array $links): array
    {
        $settings = '<a href="' . esc_url(add_query_arg(['page' => 'authlatch-login-settings'], admin_url('admin.php'))) . '">' . esc_html__('Settings', 'authlatch') . '</a>';
        array_unshift($links, $settings);

        return $links;
    }
}
