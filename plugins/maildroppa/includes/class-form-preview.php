<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

final class Form_Preview
{
    private Settings $settings;

    public function __construct(Settings $settings)
    {
        $this->settings = $settings;
    }

    public static function active(): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified before rendering by prepare().
        return isset($_GET['maildroppa_preview']) && current_user_can('manage_options');
    }

    public static function base_url(): string
    {
        return add_query_arg(['maildroppa_preview' => 'hosted', '_wpnonce' => wp_create_nonce('maildroppa_form_preview')], home_url('/'));
    }

    public function register(): void
    {
        add_action('template_redirect', [$this, 'prepare']);
    }

    public function prepare(): void
    {
        if (! isset($_GET['maildroppa_preview'])) { return; }
        if (! current_user_can('manage_options') || ! isset($_GET['_wpnonce'])
            || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'maildroppa_form_preview')) {
            wp_die(esc_html__('You cannot preview this form.', 'maildroppa'), '', ['response' => 403]);
        }
        $type = sanitize_key(wp_unslash($_GET['maildroppa_preview']));
        if (! in_array($type, ['hosted', 'theme', 'draft'], true)) {
            wp_die(esc_html__('Invalid preview type.', 'maildroppa'), '', ['response' => 400]);
        }
        nocache_headers();
        header('Referrer-Policy: same-origin');
        if (! defined('DONOTCACHEPAGE')) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Cache plugins require this exact constant name to exclude private previews.
            define('DONOTCACHEPAGE', true);
        }
        wp_enqueue_style('maildroppa-wordpress-signup', MAILDROPPA_PLUGIN_URL . 'assets/css/frontend.css', [], MAILDROPPA_VERSION);
        wp_enqueue_script('maildroppa-wordpress-signup', MAILDROPPA_PLUGIN_URL . 'assets/js/frontend-signup.js', ['wp-i18n'], MAILDROPPA_VERSION, true);
        Translations::register_script('maildroppa-wordpress-signup', 'assets/js/frontend-signup.js');
        $dependencies = ['wp-api-fetch', 'maildroppa-wordpress-signup'];
        if ($type === 'hosted') {
            $dependencies[] = 'maildroppa-preview-runtime';
            wp_enqueue_style('maildroppa-preview-runtime', $this->settings->get_public_form_base_url() . '/index.css', [], MAILDROPPA_VERSION);
            wp_enqueue_script('maildroppa-preview-runtime', $this->settings->get_public_form_base_url() . '/md-form-preview.js', [], MAILDROPPA_VERSION, true);
        }
        wp_enqueue_script('maildroppa-form-preview', MAILDROPPA_PLUGIN_URL . 'assets/js/form-preview.js', $dependencies, MAILDROPPA_VERSION, true);
        Translations::register_script('maildroppa-form-preview', 'assets/js/form-preview.js');
        wp_localize_script('maildroppa-form-preview', 'maildroppaFormPreview', [
            'type' => $type, 'id' => isset($_GET['id']) ? sanitize_text_field(wp_unslash($_GET['id'])) : '',
            'nonce' => wp_create_nonce('wp_rest'), 'apiBaseUrl' => $this->settings->get_api_base_url(),
            'restBase' => rest_url('maildroppa/v1'),
            'message' => __('This is a preview — nothing was sent.', 'maildroppa'),
        ]);
        add_action('wp_footer', [$this, 'render'], 5);
    }

    public function render(): void
    {
        ?>
        <section id="maildroppa-preview-panel" style="position:relative;z-index:99999;background:white;color:#1d2327;padding:24px;margin:24px auto;max-width:800px;border:2px solid #2271b1">
            <p><?php echo esc_html__('Form preview — only you can see this. Nothing is published or sent.', 'maildroppa'); ?> <a href="<?php echo esc_url(home_url('/')); ?>"><?php echo esc_html__('Close preview', 'maildroppa'); ?></a></p>
            <p id="maildroppa-preview-result" role="status"></p>
            <div id="maildroppa-preview-form"></div>
        </section>
        <?php
    }
}
