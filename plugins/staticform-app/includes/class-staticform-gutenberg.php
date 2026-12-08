<?php
/**
 * Gutenberg block registration
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class StaticForm_Gutenberg {

    public function __construct() {
        add_action( 'init', [ $this, 'register_block' ] );
        add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_block_editor_assets' ] );
    }

    public function register_block() {
        wp_register_style(
            'staticform-public',
            STATICFORM_PLUGIN_URL . 'public/css/staticform-public.css',
            [],
            STATICFORM_VERSION
        );

        register_block_type( 'staticform/form-embed', [
            'api_version'         => 3,
            'render_callback'     => [ $this, 'render_block' ],
            'editor_style_handles'=> [ 'staticform-public' ],
            'attributes'          => [
                'formId'         => [ 'type' => 'string',  'default' => '' ],
                'formName'       => [ 'type' => 'string',  'default' => '' ],
                'fields'         => [ 'type' => 'array',   'default' => [], 'items' => [ 'type' => 'object' ] ],
                'submitLabel'    => [ 'type' => 'string',  'default' => 'Submit' ],
                'accentColor'     => [ 'type' => 'string',  'default' => '' ],
                'borderRadius'    => [ 'type' => 'string',  'default' => '' ],
                'buttonTextColor' => [ 'type' => 'string',  'default' => '' ],
                'fieldSpacing'    => [ 'type' => 'string',  'default' => '' ],
                'buttonFullWidth' => [ 'type' => 'boolean', 'default' => false ],
                'buttonAlign'     => [ 'type' => 'string',  'default' => 'left' ],
                'textColor'       => [ 'type' => 'string',  'default' => '' ],
                'labelColor'      => [ 'type' => 'string',  'default' => '' ],
                'helpColor'       => [ 'type' => 'string',  'default' => '' ],
                'inputBgColor'    => [ 'type' => 'string',  'default' => '' ],
                'borderColor'     => [ 'type' => 'string',  'default' => '' ],
                'errorColor'      => [ 'type' => 'string',  'default' => '' ],
                'buttonBorderRadius'  => [ 'type' => 'string',  'default' => '' ],
                'submitLoadingText'   => [ 'type' => 'string',  'default' => '' ],
                'successStyle'      => [ 'type' => 'string',  'default' => 'button' ],
                'successMessage'    => [ 'type' => 'string',  'default' => 'Thank you! Your message has been sent.' ],
                'successButtonText' => [ 'type' => 'string',  'default' => '✓' ],
                'successDuration'   => [ 'type' => 'number',  'default' => 3 ],
                'captchaSiteKey'    => [ 'type' => 'string',  'default' => '' ],
            ],
        ] );
    }

    public function enqueue_block_editor_assets() {
        wp_enqueue_style( 'staticform-sensitive', STATICFORM_PLUGIN_URL . 'admin/css/staticform-sensitive.css', [], STATICFORM_VERSION );
        wp_enqueue_script(
            'staticform-field-utils',
            STATICFORM_PLUGIN_URL . 'admin/js/staticform-field-utils.js',
            [],
            STATICFORM_VERSION,
            false
        );

        wp_enqueue_script(
            'staticform-block-editor',
            STATICFORM_PLUGIN_URL . 'blocks/form-embed/block.js',
            [ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-api-fetch', 'staticform-field-utils' ],
            STATICFORM_VERSION,
            false
        );

        $auth = new StaticForm_API_Key_Auth();
        wp_localize_script( 'staticform-block-editor', 'staticformData', [
            'isAuthenticated' => $auth->is_authenticated(),
            'settingsUrl'     => admin_url( 'admin.php?page=staticform-settings' ),
        ] );
    }

    public function render_block( $attributes ) {
        $form_id      = $attributes['formId']      ?? '';
        $fields       = $attributes['fields']      ?? [];
        $submit_label = $attributes['submitLabel'] ?? 'Submit';

        if ( empty( $form_id ) ) {
            return '';
        }

        $options = [
            'accentColor'     => $attributes['accentColor']     ?? '',
            'borderRadius'    => $attributes['borderRadius']    ?? '',
            'buttonTextColor' => $attributes['buttonTextColor'] ?? '',
            'fieldSpacing'    => $attributes['fieldSpacing']    ?? '',
            'buttonWidth'     => $attributes['buttonWidth']     ?? '',
            'buttonAlign'     => $attributes['buttonAlign']     ?? 'left',
            'textColor'       => $attributes['textColor']       ?? '',
            'labelColor'      => $attributes['labelColor']      ?? '',
            'helpColor'       => $attributes['helpColor']       ?? '',
            'inputBgColor'    => $attributes['inputBgColor']    ?? '',
            'borderColor'     => $attributes['borderColor']     ?? '',
            'errorColor'      => $attributes['errorColor']      ?? '',
            'buttonBorderRadius'  => $attributes['buttonBorderRadius']  ?? '',
            'submitLoadingText'   => $attributes['submitLoadingText']   ?? '',
            'successStyle'      => $attributes['successStyle']      ?? 'button',
            'successMessage'    => $attributes['successMessage']    ?? 'Thank you! Your message has been sent.',
            'successButtonText' => $attributes['successButtonText'] ?? '✓',
            'successDuration'   => $attributes['successDuration']   ?? 3,
            'captchaSiteKey'    => $attributes['captchaSiteKey']    ?? '',
        ];

        $public = new StaticForm_Public();

        if ( ! empty( $fields ) ) {
            try {
                $api  = new StaticForm_API();
                $form = $api->get_form_cached( $form_id );
                if ( ! is_wp_error( $form ) ) {
                    $options['captchaType']    = StaticForm_Public::normalize_captcha_type_static( $form['captchaType'] ?? 0 );
                    $options['captchaKeyType'] = $form['captchaKeyType'] ?? '';
                }
            } catch ( \Throwable $e ) {
                // API unreachable; captchaType stays at default 0
            }
            return $public->render_from_attributes( $form_id, $fields, $submit_label, $options );
        }

        return $public->render_form_embed( $form_id, $submit_label, $options );
    }
}
