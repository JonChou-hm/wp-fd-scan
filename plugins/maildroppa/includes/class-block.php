<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

final class Block
{
    private Shortcode $shortcode;

    public function __construct(
        Shortcode $shortcode,
        Hosted_Signup_Forms $hostedSignupForms,
        WordPress_Signup_Forms $wordpressSignupForms
    )
    {
        unset($hostedSignupForms, $wordpressSignupForms);

        $this->shortcode = $shortcode;
    }

    public function register(): void
    {
        add_action('init', [$this, 'register_block']);
        add_action('enqueue_block_editor_assets', [$this, 'enqueue_editor_assets']);
    }

    public function register_block(): void
    {
        wp_register_script(
            'maildroppa-signup-block-editor',
            MAILDROPPA_PLUGIN_URL . 'assets/js/block.js',
            ['wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-api-fetch', 'wp-i18n'],
            MAILDROPPA_VERSION . '.' . filemtime(MAILDROPPA_PLUGIN_DIR . 'assets/js/block.js'),
            true
        );
        Translations::register_script('maildroppa-signup-block-editor', 'assets/js/block.js');

        wp_register_style(
            'maildroppa-signup-block-editor',
            MAILDROPPA_PLUGIN_URL . 'assets/css/block-editor.css',
            [],
            MAILDROPPA_VERSION . '.' . filemtime(MAILDROPPA_PLUGIN_DIR . 'assets/css/block-editor.css')
        );

        register_block_type(MAILDROPPA_PLUGIN_DIR . 'blocks/signup-form', [
            'render_callback' => [$this, 'render_hosted_block'],
        ]);

        register_block_type(MAILDROPPA_PLUGIN_DIR . 'blocks/wordpress-signup-form', [
            'render_callback' => [$this, 'render_wordpress_block'],
        ]);
    }

    public function enqueue_editor_assets(): void
    {
        wp_localize_script('maildroppa-signup-block-editor', 'maildroppaBlockConfig', [
            'restRouteBase'        => '/maildroppa/v1',
            'formPreviewUrl' => current_user_can('manage_options') ? Form_Preview::base_url() : '',
            'appBaseUrl'           => (new Settings())->get_app_base_url(),
            // The theme-styled form editor is an administrator page; other editors only pick existing forms.
            'wordpressFormEditUrl' => current_user_can('manage_options') ? admin_url('admin.php?page=maildroppa-wordpress-form') : '',
        ]);
    }

    /**
     * @param array<string,mixed>|mixed $attributes
     * @param mixed $block
     */
    public function render_hosted_block($attributes = [], string $content = '', $block = null): string
    {
        if (! is_array($attributes)) {
            $attributes = [];
        }

        $formId = '';

        if (isset($attributes['formId']) && is_string($attributes['formId'])) {
            $formId = $attributes['formId'];
        }

        return $this->shortcode->render_form_container($formId, Hosted_Signup_Form_Placement::BLOCK);
    }

    /**
     * @param array<string,mixed>|mixed $attributes
     * @param mixed $block
     */
    public function render_wordpress_block($attributes = [], string $content = '', $block = null): string
    {
        if (! is_array($attributes)) {
            $attributes = [];
        }

        $formKey = '';

        if (isset($attributes['formKey']) && is_string($attributes['formKey'])) {
            $formKey = $attributes['formKey'];
        }

        return $this->shortcode->render_shortcode([
            'key' => $formKey,
        ]);
    }
}
