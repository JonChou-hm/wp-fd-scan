<?php
/**
 * Elementor widget: StaticForm Form
 *
 * Registered only when Elementor >= 3.5 is active.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class StaticForm_Elementor_Widget extends \Elementor\Widget_Base {

    // ── Identity ─────────────────────────────────────────────────────

    public function get_name()        { return 'staticform_form'; }
    public function get_title()       { return esc_html__( 'StaticForm Form', 'staticform-app' ); }
    public function get_icon()        { return 'eicon-form-horizontal'; }
    public function get_categories()  { return [ 'general' ]; }
    public function get_keywords()    { return [ 'form', 'contact', 'staticform' ]; }

    public function __construct( $data = [], $args = null ) {
        parent::__construct( $data, $args );
        add_action( 'elementor/editor/after_enqueue_scripts', [ $this, 'enqueue_sync_script' ] );
    }

    public function enqueue_sync_script() {
        wp_enqueue_style( 'staticform-sensitive', STATICFORM_PLUGIN_URL . 'admin/css/staticform-sensitive.css', [], STATICFORM_VERSION );
        if ( wp_script_is( 'staticform-elementor-sync', 'enqueued' ) ) {
            return;
        }
        wp_enqueue_script(
            'staticform-elementor-sync',
            STATICFORM_PLUGIN_URL . 'admin/js/staticform-elementor-sync.js',
            [ 'jquery' ],
            STATICFORM_VERSION,
            true
        );
        wp_localize_script( 'staticform-elementor-sync', 'staticformSyncData', [
            'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
            'syncNonce' => wp_create_nonce( 'staticform_sync' ),
            'label'     => __( 'Sync form', 'staticform-app' ),
            'syncing'   => __( 'Syncing...', 'staticform-app' ),
        ] );
    }

    // ── Controls ─────────────────────────────────────────────────────

    protected function register_controls() {

        $cm = \Elementor\Controls_Manager::class;

        // ── Form ─────────────────────────────────────────────────────

        $this->start_controls_section( 'section_form', [
            'label' => esc_html__( 'Form', 'staticform-app' ),
            'tab'   => $cm::TAB_CONTENT,
        ] );

        if ( ! staticform_is_authenticated() ) {
            $this->add_control( 'not_connected_notice', [
                'type' => $cm::RAW_HTML,
                'raw'  => '<p style="color:#cc1818;font-size:12px;margin:0">'
                    . sprintf(
                        /* translators: %s is an HTML link to the StaticForm Settings admin page */
                        esc_html__( 'StaticForm is not connected. Add your API key in %s.', 'staticform-app' ),
                        '<a href="' . esc_url( admin_url( 'admin.php?page=staticform-settings' ) ) . '" target="_blank">'
                            . esc_html__( 'Settings', 'staticform-app' ) . '</a>'
                    ) . '</p>',
            ] );
        }

        $this->add_control( 'form_id', [
            'label'       => esc_html__( 'Select form', 'staticform-app' ),
            'type'        => $cm::SELECT,
            'options'     => $this->get_form_options(),
            'label_block' => true,
        ] );

        $this->add_control( 'dashboard_link', [
            'type'      => $cm::RAW_HTML,
            'raw'       => '<a href="https://app.staticform.app" target="_blank" style="font-size:12px">'
                . esc_html__( 'Open StaticForm dashboard', 'staticform-app' ) . ' &#8599;</a>',
            'condition' => [ 'form_id!' => ['', '0'] ],
        ] );

        $this->add_control( 'sync_form_btn', [
            'type'      => $cm::RAW_HTML,
            'raw'       => '<button type="button" class="elementor-button elementor-button-default sf-elementor-sync-btn" style="width:100%;margin-top:4px">'
                . esc_html__( 'Sync form', 'staticform-app' )
                . '</button>',
            'condition' => [ 'form_id!' => [ '', '0' ] ],
        ] );

        $this->end_controls_section();

        // ── Fields ───────────────────────────────────────────────────

        $this->start_controls_section( 'section_fields', [
            'label' => esc_html__( 'Fields', 'staticform-app' ),
            'tab'   => $cm::TAB_CONTENT,
        ] );

        // get_settings() crashes when Elementor loads the widget type config
        // without an instance (no saved data). Fall back to empty string safely.
        try {
            $form_id = (string) $this->get_settings( 'form_id' );
        } catch ( \Throwable $e ) {
            $form_id = '';
        }
        $api_fields = $form_id ? $this->get_cached_form_fields( $form_id ) : [];

        if ( ! $form_id ) {
            $this->add_control( 'fields_no_form', [
                'type' => $cm::RAW_HTML,
                'raw'  => '<p style="font-size:12px;color:#6b7280;margin:0">'
                    . esc_html__( 'Select a form above to configure its fields.', 'staticform-app' ) . '</p>',
            ] );
        } elseif ( empty( $api_fields ) ) {
            $this->add_control( 'fields_empty', [
                'type' => $cm::RAW_HTML,
                'raw'  => '<p style="font-size:12px;color:#6b7280;margin:0">'
                    . esc_html__( 'No fields found for this form.', 'staticform-app' ) . '</p>',
            ] );
        } else {
            foreach ( $api_fields as $field ) {
                $this->register_field_controls( $cm, $field );
            }
        }

        $this->end_controls_section();

        // ── Form settings ─────────────────────────────────────────────

        $this->start_controls_section( 'section_form_settings', [
            'label' => esc_html__( 'Form settings', 'staticform-app' ),
            'tab'   => $cm::TAB_CONTENT,
        ] );

        $this->add_control( 'submit_label', [
            'label'       => esc_html__( 'Submit button text', 'staticform-app' ),
            'type'        => $cm::TEXT,
            'default'     => esc_html__( 'Submit', 'staticform-app' ),
            'label_block' => true,
        ] );

        $this->add_control( 'submit_loading_text', [
            'label'       => esc_html__( 'Button loading text', 'staticform-app' ),
            'description' => esc_html__( 'Shown while submitting. Leave empty to keep button text unchanged.', 'staticform-app' ),
            'type'        => $cm::TEXT,
            'placeholder' => 'Sending…',
            'label_block' => true,
        ] );

        $this->end_controls_section();

        // ── Captcha ───────────────────────────────────────────────────

        $this->start_controls_section( 'section_captcha', [
            'label' => esc_html__( 'Captcha', 'staticform-app' ),
            'tab'   => $cm::TAB_CONTENT,
        ] );

        $this->add_control( 'captcha_info', [
            'type' => $cm::RAW_HTML,
            'raw'  => '<p style="font-size:12px;color:#6b7280;margin:0 0 8px">'
                . esc_html__( 'The captcha provider is configured in your StaticForm form. Sync the form to refresh the widget.', 'staticform-app' )
                . '</p>',
        ] );

        $this->add_control( 'captcha_site_key', [
            'label'       => esc_html__( 'Site key', 'staticform-app' ),
            'description' => esc_html__( 'Enter the site key for your captcha provider. Leave blank to hide captcha.', 'staticform-app' ),
            'type'        => $cm::TEXT,
            'label_block' => true,
        ] );

        $this->end_controls_section();

        // ── After submission ──────────────────────────────────────────

        $this->start_controls_section( 'section_submission', [
            'label' => esc_html__( 'After submission', 'staticform-app' ),
            'tab'   => $cm::TAB_CONTENT,
        ] );

        $this->add_control( 'success_style', [
            'label'       => esc_html__( 'Success behaviour', 'staticform-app' ),
            'type'        => $cm::SELECT,
            'default'     => 'button',
            'label_block' => true,
            'options'     => [
                'replace' => esc_html__( 'Replace form with message', 'staticform-app' ),
                'banner'  => esc_html__( 'Show banner above form', 'staticform-app' ),
                'button'  => esc_html__( 'Animate submit button', 'staticform-app' ),
            ],
        ] );

        $this->add_control( 'success_message', [
            'label'     => esc_html__( 'Success message', 'staticform-app' ),
            'type'      => $cm::TEXTAREA,
            'default'   => esc_html__( 'Thank you! Your message has been sent.', 'staticform-app' ),
            'rows'      => 3,
            'condition' => [ 'success_style!' => 'button' ],
        ] );

        $this->add_control( 'success_button_text', [
            'label'       => esc_html__( 'Button success text', 'staticform-app' ),
            'type'        => $cm::TEXT,
            'default'     => '✓',
            'label_block' => true,
            'condition'   => [ 'success_style' => 'button' ],
        ] );

        $this->add_control( 'success_duration', [
            'label'     => esc_html__( 'Auto-hide after (seconds)', 'staticform-app' ),
            'type'      => $cm::NUMBER,
            'default'   => 3,
            'min'       => 0,
            'condition' => [ 'success_style!' => 'replace' ],
        ] );

        $this->end_controls_section();

        // ── Style: Colors ─────────────────────────────────────────────

        $this->start_controls_section( 'section_style_colors', [
            'label' => esc_html__( 'Colors', 'staticform-app' ),
            'tab'   => $cm::TAB_STYLE,
        ] );

        $this->add_control( 'accent_color', [
            'label'   => esc_html__( 'Button colour', 'staticform-app' ),
            'type'    => $cm::COLOR,
            'default' => '',
        ] );

        $this->add_control( 'button_text_color', [
            'label'   => esc_html__( 'Button text colour', 'staticform-app' ),
            'type'    => $cm::COLOR,
            'default' => '',
        ] );

        $this->add_control( 'text_color', [
            'label'   => esc_html__( 'Text colour', 'staticform-app' ),
            'type'    => $cm::COLOR,
            'default' => '',
        ] );

        $this->add_control( 'label_color', [
            'label'   => esc_html__( 'Label colour', 'staticform-app' ),
            'type'    => $cm::COLOR,
            'default' => '',
        ] );

        $this->add_control( 'help_color', [
            'label'   => esc_html__( 'Help text colour', 'staticform-app' ),
            'type'    => $cm::COLOR,
            'default' => '',
        ] );

        $this->add_control( 'input_bg_color', [
            'label'   => esc_html__( 'Input background colour', 'staticform-app' ),
            'type'    => $cm::COLOR,
            'default' => '',
        ] );

        $this->add_control( 'border_color', [
            'label'   => esc_html__( 'Input border colour', 'staticform-app' ),
            'type'    => $cm::COLOR,
            'default' => '',
        ] );

        $this->add_control( 'error_color', [
            'label'   => esc_html__( 'Error colour', 'staticform-app' ),
            'type'    => $cm::COLOR,
            'default' => '',
        ] );

        $this->end_controls_section();

        // ── Style: Layout ─────────────────────────────────────────────

        $this->start_controls_section( 'section_style_layout', [
            'label' => esc_html__( 'Layout', 'staticform-app' ),
            'tab'   => $cm::TAB_STYLE,
        ] );

        $this->add_control( 'border_radius', [
            'label'   => esc_html__( 'Border radius: inputs', 'staticform-app' ),
            'type'    => $cm::SELECT,
            'default' => '',
            'options' => [
                ''       => esc_html__( 'Default (6px)', 'staticform-app' ),
                '0px'    => esc_html__( 'None (sharp corners)', 'staticform-app' ),
                '4px'    => esc_html__( 'Small (4px)', 'staticform-app' ),
                '8px'    => esc_html__( 'Large (8px)', 'staticform-app' ),
                '12px'   => esc_html__( 'Extra large (12px)', 'staticform-app' ),
                '9999px' => esc_html__( 'Pill / fully rounded', 'staticform-app' ),
            ],
        ] );

        $this->add_control( 'button_border_radius', [
            'label'   => esc_html__( 'Border radius: button', 'staticform-app' ),
            'type'    => $cm::SELECT,
            'default' => '',
            'options' => [
                ''       => esc_html__( 'Same as inputs', 'staticform-app' ),
                '0px'    => esc_html__( 'None (sharp corners)', 'staticform-app' ),
                '4px'    => esc_html__( 'Small (4px)', 'staticform-app' ),
                '6px'    => esc_html__( 'Default (6px)', 'staticform-app' ),
                '8px'    => esc_html__( 'Large (8px)', 'staticform-app' ),
                '12px'   => esc_html__( 'Extra large (12px)', 'staticform-app' ),
                '9999px' => esc_html__( 'Pill / fully rounded', 'staticform-app' ),
            ],
        ] );

        $this->add_control( 'field_spacing', [
            'label'   => esc_html__( 'Space between fields', 'staticform-app' ),
            'type'    => $cm::SELECT,
            'default' => '',
            'options' => [
                ''     => esc_html__( 'Default (20px)', 'staticform-app' ),
                '12px' => esc_html__( 'Compact (12px)', 'staticform-app' ),
                '16px' => esc_html__( 'Small (16px)', 'staticform-app' ),
                '28px' => esc_html__( 'Large (28px)', 'staticform-app' ),
                '36px' => esc_html__( 'Extra large (36px)', 'staticform-app' ),
            ],
        ] );

        $this->end_controls_section();

        // ── Style: Button ─────────────────────────────────────────────

        $this->start_controls_section( 'section_style_button', [
            'label' => esc_html__( 'Submit button', 'staticform-app' ),
            'tab'   => $cm::TAB_STYLE,
        ] );

        $this->add_control( 'button_width', [
            'label'   => esc_html__( 'Width', 'staticform-app' ),
            'type'    => $cm::SELECT,
            'default' => '',
            'options' => [
                ''      => esc_html__( 'Auto (shrink to content)', 'staticform-app' ),
                'full'  => esc_html__( 'Full width', 'staticform-app' ),
                '25%'   => '25%',
                '33%'   => '33%',
                '50%'   => '50%',
                '75%'   => '75%',
                '100px' => '100px',
                '150px' => '150px',
                '200px' => '200px',
                '250px' => '250px',
                '300px' => '300px',
            ],
        ] );

        $this->add_control( 'button_align', [
            'label'     => esc_html__( 'Alignment', 'staticform-app' ),
            'type'      => $cm::CHOOSE,
            'default'   => 'left',
            'options'   => [
                'left'   => [ 'title' => esc_html__( 'Left', 'staticform-app' ),   'icon' => 'eicon-text-align-left' ],
                'center' => [ 'title' => esc_html__( 'Center', 'staticform-app' ), 'icon' => 'eicon-text-align-center' ],
                'right'  => [ 'title' => esc_html__( 'Right', 'staticform-app' ),  'icon' => 'eicon-text-align-right' ],
            ],
            'condition' => [ 'button_width!' => 'full' ],
        ] );

        $this->end_controls_section();
    }

    private function register_field_controls( $cm, array $field ) {
        $key     = sanitize_key( $field['name'] );
        $ui_type = $field['uiType'];
        $title   = ucwords( str_replace( '_', ' ', $field['name'] ) );

        $this->add_control( "field_{$key}_heading", [
            'type'      => $cm::HEADING,
            'label'     => $title,
            'separator' => 'before',
        ] );

        $this->add_control( "field_{$key}_sensitive", [
            'type' => $cm::RAW_HTML,
            'raw' => '<p class="sf-sensitive-notice">'
                . '<span class="sf-sensitive-icon" role="img" aria-label="' . esc_attr__( 'Sensitive field', 'staticform-app' ) . '" title="'
                . esc_attr__( 'StaticForm encrypts submitted values and masks ordinary reads.', 'staticform-app' ) . '">&#9888;</span> '
                . esc_html__( 'StaticForm encrypts submitted values and masks ordinary reads. Manage protection and permission to share originals in StaticForm.', 'staticform-app' )
                . ' <a href="https://app.staticform.app" target="_blank" rel="noopener noreferrer">'
                . esc_html__( 'Manage protection in StaticForm', 'staticform-app' ) . '</a></p>',
            'condition' => [ "field_{$key}_is_sensitive" => 'yes' ],
        ] );
        $this->add_control( "field_{$key}_is_sensitive", [
            'type' => $cm::HIDDEN,
            'default' => ! empty( $field['sensitive'] ) ? 'yes' : '',
        ] );

        $this->add_control( "field_{$key}_label", [
            'label'       => esc_html__( 'Label', 'staticform-app' ),
            'type'        => $cm::TEXT,
            'default'     => $field['label'],
            'label_block' => true,
        ] );

        $has_placeholder = ! in_array( $ui_type, [ 'checkbox', 'file', 'date', 'datetime' ], true );
        if ( $has_placeholder ) {
            $this->add_control( "field_{$key}_placeholder", [
                'label'       => esc_html__( 'Placeholder', 'staticform-app' ),
                'type'        => $cm::TEXT,
                'label_block' => true,
            ] );
        }

        $this->add_control( "field_{$key}_help_text", [
            'label'       => esc_html__( 'Help text', 'staticform-app' ),
            'type'        => $cm::TEXT,
            'label_block' => true,
        ] );

        $this->add_control( "field_{$key}_required", [
            'label'        => esc_html__( 'Required', 'staticform-app' ),
            'type'         => $cm::SWITCHER,
            'label_on'     => esc_html__( 'Yes', 'staticform-app' ),
            'label_off'    => esc_html__( 'No', 'staticform-app' ),
            'return_value' => 'yes',
            'default'      => $field['required'] ? 'yes' : '',
        ] );

        if ( $ui_type === 'select' ) {
            $this->add_control( "field_{$key}_options", [
                'label'       => esc_html__( 'Options (one per line)', 'staticform-app' ),
                'type'        => $cm::TEXTAREA,
                'default'     => $field['options'],
                'rows'        => 5,
                'label_block' => true,
            ] );
        }

        if ( $ui_type === 'number' ) {
            $this->add_control( "field_{$key}_min_val", [
                'label'   => esc_html__( 'Minimum', 'staticform-app' ),
                'type'    => $cm::TEXT,
                'default' => $field['minVal'],
            ] );
            $this->add_control( "field_{$key}_max_val", [
                'label'   => esc_html__( 'Maximum', 'staticform-app' ),
                'type'    => $cm::TEXT,
                'default' => $field['maxVal'],
            ] );
            $this->add_control( "field_{$key}_step", [
                'label'       => esc_html__( 'Step', 'staticform-app' ),
                'description' => esc_html__( 'e.g. 1 for integers, 0.01 for two decimal places', 'staticform-app' ),
                'type'        => $cm::TEXT,
                'default'     => $field['step'],
            ] );
        }

        if ( in_array( $ui_type, [ 'text', 'email', 'textarea' ], true ) ) {
            $this->add_control( "field_{$key}_min_length", [
                'label'   => esc_html__( 'Min length', 'staticform-app' ),
                'type'    => $cm::TEXT,
                'default' => $field['minLength'],
            ] );
            $this->add_control( "field_{$key}_max_length", [
                'label'   => esc_html__( 'Max length', 'staticform-app' ),
                'type'    => $cm::TEXT,
                'default' => $field['maxLength'],
            ] );
        }

        if ( $ui_type === 'file' ) {
            $this->add_control( "field_{$key}_multiple", [
                'label'        => esc_html__( 'Allow multiple files', 'staticform-app' ),
                'type'         => $cm::SWITCHER,
                'label_on'     => esc_html__( 'Yes', 'staticform-app' ),
                'label_off'    => esc_html__( 'No', 'staticform-app' ),
                'return_value' => 'yes',
                'default'      => $field['multiple'] ? 'yes' : '',
            ] );
            $this->add_control( "field_{$key}_accept", [
                'label'       => esc_html__( 'Accepted types', 'staticform-app' ),
                'type'        => $cm::TEXT,
                'placeholder' => 'e.g. image/*, .pdf, .docx',
                'default'     => $field['accept'],
                'label_block' => true,
            ] );
        }
    }

    // ── Render ───────────────────────────────────────────────────────

    protected function render() {
        $s       = $this->get_settings_for_display();
        $form_id = sanitize_text_field( $s['form_id'] ?? '' );

        if ( empty( $form_id ) ) {
            if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
                echo '<div class="sf-empty-state"><p>' . esc_html__( 'Select a form in the widget panel.', 'staticform-app' ) . '</p></div>';
            }
            return;
        }

        if ( ! staticform_is_authenticated() ) {
            if ( \Elementor\Plugin::$instance->editor->is_edit_mode() || current_user_can( 'manage_options' ) ) {
                echo '<p class="sf-form-error">' . esc_html__( 'StaticForm: not connected. Add your API key in Settings.', 'staticform-app' ) . '</p>';
            }
            return;
        }

        $api  = new StaticForm_API();
        $form = $api->get_form_cached( $form_id );

        if ( is_wp_error( $form ) ) {
            if ( \Elementor\Plugin::$instance->editor->is_edit_mode() || current_user_can( 'manage_options' ) ) {
                echo '<p class="sf-form-error">' . esc_html__( 'StaticForm error: ', 'staticform-app' ) . esc_html( $form->get_error_message() ) . '</p>';
            }
            return;
        }

        $fields = self::api_fields_to_block_fields( $form['fields'] ?? [] );

        // Apply per-field control overrides.
        $fields = array_values( array_filter( array_map( function ( $f ) use ( $s ) {
            $p = 'field_' . sanitize_key( $f['name'] ) . '_';

            if ( ( $s[ "{$p}hide" ] ?? '' ) === 'yes' ) {
                return null;
            }
            if ( $s[ "{$p}label" ]      ?? '' ) $f['label']     = $s[ "{$p}label" ];
            if ( $s[ "{$p}placeholder" ]?? '' ) $f['placeholder']= $s[ "{$p}placeholder" ];
            if ( $s[ "{$p}help_text" ]  ?? '' ) $f['helpText']  = $s[ "{$p}help_text" ];
            if ( ( $s[ "{$p}required" ] ?? '' ) === 'yes' ) $f['required'] = true;
            if ( $s[ "{$p}options" ]    ?? '' ) $f['options']   = $s[ "{$p}options" ];
            if ( $s[ "{$p}min_val" ]    ?? '' ) $f['minVal']    = $s[ "{$p}min_val" ];
            if ( $s[ "{$p}max_val" ]    ?? '' ) $f['maxVal']    = $s[ "{$p}max_val" ];
            if ( $s[ "{$p}step" ]       ?? '' ) $f['step']      = $s[ "{$p}step" ];
            if ( $s[ "{$p}min_length" ] ?? '' ) $f['minLength'] = $s[ "{$p}min_length" ];
            if ( $s[ "{$p}max_length" ] ?? '' ) $f['maxLength'] = $s[ "{$p}max_length" ];
            if ( ( $s[ "{$p}multiple" ] ?? '' ) === 'yes' ) $f['multiple'] = true;
            if ( $s[ "{$p}accept" ]     ?? '' ) $f['accept']    = $s[ "{$p}accept" ];

            return $f;
        }, $fields ) ) );

        $options = [
            'accentColor'        => sanitize_hex_color( $s['accent_color']        ?? '' ),
            'buttonTextColor'    => sanitize_hex_color( $s['button_text_color']   ?? '' ),
            'textColor'          => sanitize_hex_color( $s['text_color']          ?? '' ),
            'labelColor'         => sanitize_hex_color( $s['label_color']         ?? '' ),
            'helpColor'          => sanitize_hex_color( $s['help_color']          ?? '' ),
            'inputBgColor'       => sanitize_hex_color( $s['input_bg_color']      ?? '' ),
            'borderColor'        => sanitize_hex_color( $s['border_color']        ?? '' ),
            'errorColor'         => sanitize_hex_color( $s['error_color']         ?? '' ),
            'borderRadius'       => $s['border_radius']        ?? '',
            'buttonBorderRadius' => $s['button_border_radius'] ?? '',
            'fieldSpacing'       => $s['field_spacing']        ?? '',
            'buttonWidth'        => $s['button_width']         ?? '',
            'buttonAlign'        => $s['button_align']         ?? 'left',
            'successStyle'       => $s['success_style']        ?? 'button',
            'successMessage'     => $s['success_message']      ?? 'Thank you! Your message has been sent.',
            'successButtonText'  => $s['success_button_text']  ?? '✓',
            'successDuration'    => (int) ( $s['success_duration'] ?? 3 ),
            'submitLoadingText'  => $s['submit_loading_text']  ?? '',
            'captchaType'        => StaticForm_Public::normalize_captcha_type_static( $form['captchaType'] ?? 0 ),
            'captchaKeyType'     => $form['captchaKeyType'] ?? '',
            'captchaSiteKey'     => sanitize_text_field( $s['captcha_site_key'] ?? '' ),
        ];

        $public = new StaticForm_Public();

        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $public->render_from_attributes(
            $form_id,
            $fields,
            sanitize_text_field( $s['submit_label'] ?? 'Submit' ),
            $options
        );
        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    // ── Helpers ──────────────────────────────────────────────────────

    private function get_cached_form_fields( $form_id ) {
        $cache_key = StaticForm_API::elementor_fields_cache_key( $form_id );
        $cached    = get_transient( $cache_key );

        if ( false !== $cached && is_array( $cached ) ) {
            return $cached;
        }

        try {
            $api  = new StaticForm_API();
            $form = $api->get_form( $form_id );
        } catch ( \Exception $e ) {
            return [];
        }

        if ( is_wp_error( $form ) || empty( $form['fields'] ) ) {
            return [];
        }

        $fields = self::api_fields_to_block_fields( $form['fields'] );
        set_transient( $cache_key, $fields, 5 * MINUTE_IN_SECONDS );

        return $fields;
    }

    private function get_form_options() {
        $placeholder = [ '' => esc_html__( '— Select a form —', 'staticform-app' ) ];

        if ( ! staticform_is_authenticated() ) {
            return $placeholder;
        }

        $cache_key = 'staticform_elementor_forms_' . StaticForm_API_Key_Auth::cache_scope();
        $cached    = get_transient( $cache_key );

        if ( false !== $cached && is_array( $cached ) ) {
            return $placeholder + $cached;
        }

        try {
            $api   = new StaticForm_API();
            $forms = $api->list_forms();
        } catch ( \Exception $e ) {
            return $placeholder;
        }

        if ( is_wp_error( $forms ) || ! is_array( $forms ) ) {
            return $placeholder;
        }

        $items   = $forms['data'] ?? ( isset( $forms[0] ) ? $forms : [] );
        $options = [];
        foreach ( $items as $f ) {
            $id   = $f['id']   ?? '';
            $name = $f['name'] ?? $id;
            if ( $id ) {
                $options[ $id ] = $name;
            }
        }

        set_transient( $cache_key, $options, 5 * MINUTE_IN_SECONDS );

        return $placeholder + $options;
    }

    public static function api_fields_to_block_fields( array $raw_fields ) {
        return StaticForm_API::api_fields_to_block_fields( $raw_fields );
    }
}
