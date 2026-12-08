<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class IntentWay_Admin {

    const OPTION_KEY = 'intentway_settings';

    public function register_hooks() {
        add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
    }

    public function enqueue_assets( $hook ) {
        if ( 'settings_page_intentway' !== $hook ) {
            return;
        }

        wp_enqueue_style(
            'intentway-admin',
            INTENTWAY_URL . 'assets/css/admin.css',
            array(),
            INTENTWAY_VERSION
        );

        wp_enqueue_script(
            'intentway-admin',
            INTENTWAY_URL . 'assets/js/admin.js',
            array(),
            INTENTWAY_VERSION,
            true
        );
    }

    public function add_settings_page() {
        add_options_page(
            __( 'IntentWay', 'intentway' ),
            __( 'IntentWay', 'intentway' ),
            'manage_options',
            'intentway',
            array( $this, 'render_settings_page' )
        );
    }

    public function register_settings() {
        register_setting(
            'intentway_group',
            self::OPTION_KEY,
            array(
                'type'              => 'array',
                'sanitize_callback' => array( $this, 'sanitize_settings' ),
                'default'           => $this->defaults(),
            )
        );
    }

    public function defaults() {
        return array(
            'enabled'          => 1,
            'phone'            => '',
            'button_text'      => __( 'Contact us', 'intentway' ),
            'default_message'  => __( 'Hello! I would like more information.', 'intentway' ),
            'show_origin'      => 1,
            'popup_enabled'    => 1,
            'popup_title'      => __( 'How can we help?', 'intentway' ),
            'popup_subtitle'   => __( 'Choose an option to continue:', 'intentway' ),
            'option_1_label'   => __( 'Request a quote', 'intentway' ),
            'option_1_message' => __( 'Hello! I would like to request a quote.', 'intentway' ),
            'option_2_label'   => __( 'I have questions', 'intentway' ),
            'option_2_message' => __( 'Hello! I have questions and would like more information.', 'intentway' ),
            'position'         => 'right',
            'show_desktop'     => 1,
            'show_mobile'      => 1,
            'new_tab'          => 1,
            'button_color'     => '#25D366',
            'text_color'       => '#ffffff',
            'icon_color'       => '#ffffff',
            'border_radius'    => 999,
            'shadow'           => 1,
            'animation'        => 'none',
        );
    }

    private function limit_text( $value, $max_length ) {
        $value = sanitize_text_field( $value );

        if ( function_exists( 'mb_substr' ) ) {
            return mb_substr( $value, 0, $max_length );
        }

        return substr( $value, 0, $max_length );
    }

    private function limit_textarea( $value, $max_length ) {
        $value = sanitize_textarea_field( $value );

        if ( function_exists( 'mb_substr' ) ) {
            return mb_substr( $value, 0, $max_length );
        }

        return substr( $value, 0, $max_length );
    }

    public function sanitize_settings( $input ) {
        $defaults = $this->defaults();
        $input = is_array( $input ) ? $input : array();
        $output = array();

        $output['enabled']          = empty( $input['enabled'] ) ? 0 : 1;
        $output['phone']            = isset( $input['phone'] ) ? substr( preg_replace( '/\D+/', '', (string) $input['phone'] ), 0, 15 ) : '';
        $output['button_text']      = isset( $input['button_text'] ) ? $this->limit_text( $input['button_text'], 80 ) : $defaults['button_text'];
        $output['default_message']  = isset( $input['default_message'] ) ? $this->limit_textarea( $input['default_message'], 2000 ) : $defaults['default_message'];
        $output['show_origin']      = empty( $input['show_origin'] ) ? 0 : 1;
        $output['popup_enabled']    = empty( $input['popup_enabled'] ) ? 0 : 1;
        $output['popup_title']      = isset( $input['popup_title'] ) ? $this->limit_text( $input['popup_title'], 100 ) : $defaults['popup_title'];
        $output['popup_subtitle']   = isset( $input['popup_subtitle'] ) ? $this->limit_text( $input['popup_subtitle'], 160 ) : $defaults['popup_subtitle'];
        $output['option_1_label']   = isset( $input['option_1_label'] ) ? $this->limit_text( $input['option_1_label'], 100 ) : $defaults['option_1_label'];
        $output['option_1_message'] = isset( $input['option_1_message'] ) ? $this->limit_textarea( $input['option_1_message'], 2000 ) : $defaults['option_1_message'];
        $output['option_2_label']   = isset( $input['option_2_label'] ) ? $this->limit_text( $input['option_2_label'], 100 ) : $defaults['option_2_label'];
        $output['option_2_message'] = isset( $input['option_2_message'] ) ? $this->limit_textarea( $input['option_2_message'], 2000 ) : $defaults['option_2_message'];
        $output['position']         = ( isset( $input['position'] ) && in_array( $input['position'], array( 'left', 'center', 'right' ), true ) ) ? $input['position'] : 'right';
        $output['show_desktop']     = empty( $input['show_desktop'] ) ? 0 : 1;
        $output['show_mobile']      = empty( $input['show_mobile'] ) ? 0 : 1;
        $output['new_tab']          = empty( $input['new_tab'] ) ? 0 : 1;
        $output['button_color']     = isset( $input['button_color'] ) ? sanitize_hex_color( $input['button_color'] ) : $defaults['button_color'];
        $output['text_color']       = isset( $input['text_color'] ) ? sanitize_hex_color( $input['text_color'] ) : $defaults['text_color'];
        $output['icon_color']       = isset( $input['icon_color'] ) ? sanitize_hex_color( $input['icon_color'] ) : $defaults['icon_color'];
        $output['border_radius']    = isset( $input['border_radius'] ) ? max( 0, min( 999, absint( $input['border_radius'] ) ) ) : $defaults['border_radius'];
        $output['shadow']           = empty( $input['shadow'] ) ? 0 : 1;
        $output['animation']        = ( isset( $input['animation'] ) && in_array( $input['animation'], array( 'none', 'pulse', 'bounce' ), true ) ) ? $input['animation'] : 'none';

        if ( empty( $output['button_color'] ) ) {
            $output['button_color'] = $defaults['button_color'];
        }
        if ( empty( $output['text_color'] ) ) {
            $output['text_color'] = $defaults['text_color'];
        }
        if ( empty( $output['icon_color'] ) ) {
            $output['icon_color'] = $defaults['icon_color'];
        }

        return $output;
    }

    private function get_settings() {
        return wp_parse_args( get_option( self::OPTION_KEY, array() ), $this->defaults() );
    }

    private function checkbox( $name, $checked, $label ) {
        printf(
            '<label class="iw-switch-row"><span>%4$s</span><span class="iw-switch"><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s><i></i></span></label>',
            esc_attr( self::OPTION_KEY ),
            esc_attr( $name ),
            checked( 1, $checked, false ),
            esc_html( $label )
        );
    }

    private function field_name( $key ) {
        return self::OPTION_KEY . '[' . $key . ']';
    }


    private function logo_markup() {
        return '
        <span class="iw-logo-mark" aria-hidden="true">
            <svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                <defs>
                    <linearGradient id="iwg1" x1="8" y1="52" x2="56" y2="12" gradientUnits="userSpaceOnUse">
                        <stop stop-color="#2563EB"/>
                        <stop offset="0.55" stop-color="#10B981"/>
                        <stop offset="1" stop-color="#34D399"/>
                    </linearGradient>
                </defs>
                <path d="M18 49L8.5 54L11.5 44.5C9.6 41.4 8.5 37.8 8.5 34C8.5 22.1 18.1 12.5 30 12.5C34.9 12.5 39.3 14.1 42.9 16.8" stroke="url(#iwg1)" stroke-width="4.4" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M22 37.5L30 29.5L38 33L53.5 16.5" stroke="url(#iwg1)" stroke-width="4.4" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M45.5 16.5H53.5V24.5" stroke="url(#iwg1)" stroke-width="4.4" stroke-linecap="round" stroke-linejoin="round"/>
                <circle cx="22" cy="37.5" r="4" fill="#2563EB"/>
                <circle cx="30" cy="29.5" r="4" fill="#10B981"/>
                <circle cx="38" cy="33" r="4" fill="#34D399"/>
            </svg>
        </span>';
    }

    public function render_settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $s = $this->get_settings();
        ?>
        <div class="wrap intentway-admin-wrap">
            <div class="iw-topbar">
                <div class="iw-brand">
                    <?php echo $this->logo_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <div>
                        <h1><span class="iw-brand-intent">Intent</span><span class="iw-brand-way">Way</span></h1>
                        <p><?php esc_html_e( 'Smart pre-contact routing', 'intentway' ); ?></p>
                    </div>
                </div>
                <div class="iw-version-badges">
                    <span class="iw-pill">Free <?php echo esc_html( INTENTWAY_VERSION ); ?></span>
                </div>
            </div>

            <form method="post" action="options.php" class="iw-form-shell">
                <?php settings_fields( 'intentway_group' ); ?>

                <div class="iw-layout">
                    <aside class="iw-sidebar" role="tablist" aria-label="<?php esc_attr_e( 'IntentWay settings sections', 'intentway' ); ?>">
                        <button type="button" id="iw-tab-geral" class="iw-tab is-active" role="tab" aria-selected="true" aria-controls="iw-panel-geral" tabindex="0" data-iw-tab="geral"><?php esc_html_e( 'General', 'intentway' ); ?></button>
                        <button type="button" id="iw-tab-pre" class="iw-tab" role="tab" aria-selected="false" aria-controls="iw-panel-pre" tabindex="-1" data-iw-tab="pre"><?php esc_html_e( 'Pre-contact', 'intentway' ); ?></button>
                        <button type="button" id="iw-tab-aparencia" class="iw-tab" role="tab" aria-selected="false" aria-controls="iw-panel-aparencia" tabindex="-1" data-iw-tab="aparencia"><?php esc_html_e( 'Appearance', 'intentway' ); ?></button>
                        <button type="button" id="iw-tab-ajuda" class="iw-tab" role="tab" aria-selected="false" aria-controls="iw-panel-ajuda" tabindex="-1" data-iw-tab="ajuda"><?php esc_html_e( 'Help', 'intentway' ); ?></button>
                    </aside>

                    <main class="iw-main">
                        <section id="iw-panel-geral" class="iw-panel is-active" role="tabpanel" aria-labelledby="iw-tab-geral" data-iw-panel="geral">
                            <div class="iw-panel-head">
                                <div>
                                    <h2><?php esc_html_e( 'General Settings', 'intentway' ); ?></h2>
                                    <p><?php esc_html_e( 'Set the main options to enable IntentWay on your site.', 'intentway' ); ?></p>
                                </div>
                                <div class="iw-panel-actions">
                                    <?php $this->checkbox( 'enabled', $s['enabled'], __( 'Enable on site', 'intentway' ) ); ?>
                                </div>
                            </div>

                            <div class="iw-card-grid">
                                <div class="iw-card">
                                    <label class="iw-field">
                                        <span><?php esc_html_e( 'WhatsApp number', 'intentway' ); ?></span>
                                        <input type="text" name="<?php echo esc_attr( $this->field_name( 'phone' ) ); ?>" value="<?php echo esc_attr( $s['phone'] ); ?>" placeholder="5571999999999">
                                        <small><?php esc_html_e( 'Use digits only, including country and area code.', 'intentway' ); ?></small>
                                    </label>

                                    <label class="iw-field">
                                        <span><?php esc_html_e( 'Button text', 'intentway' ); ?></span>
                                        <input type="text" name="<?php echo esc_attr( $this->field_name( 'button_text' ) ); ?>" value="<?php echo esc_attr( $s['button_text'] ); ?>">
                                        <small><?php esc_html_e( 'The preview below updates as you type.', 'intentway' ); ?></small>
                                    </label>
                                    <div class="iw-inline-button-preview">
                                        <span class="iw-inline-preview-label"><?php esc_html_e( 'Button preview', 'intentway' ); ?></span>
                                        <button type="button" class="iw-live-fab iw-live-anim-<?php echo esc_attr( $s['animation'] ); ?>" data-iw-live-fab style="background-color:<?php echo esc_attr( $s['button_color'] ); ?>;color:<?php echo esc_attr( $s['text_color'] ); ?>;border-radius:<?php echo (int) $s['border_radius']; ?>px;box-shadow:<?php echo ! empty( $s['shadow'] ) ? '0 8px 24px rgba(0,0,0,.22)' : 'none'; ?>;">
                                            <span class="iw-live-fab-icon" data-iw-live-icon style="color:<?php echo esc_attr( $s['icon_color'] ); ?>;">☎</span>
                                            <span data-iw-live-button-text><?php echo esc_html( $s['button_text'] ); ?></span>
                                        </button>
                                    </div>

                                    <label class="iw-field">
                                        <span><?php esc_html_e( 'Default message', 'intentway' ); ?></span>
                                        <textarea name="<?php echo esc_attr( $this->field_name( 'default_message' ) ); ?>" rows="4"><?php echo esc_textarea( $s['default_message'] ); ?></textarea>
                                    </label>

                                    <?php $this->checkbox( 'show_origin', $s['show_origin'], __( 'Automatically add source page', 'intentway' ) ); ?>
                                </div>

                                <div class="iw-card iw-preview-card">
                                    <h3><?php esc_html_e( 'Live preview', 'intentway' ); ?></h3>
                                    <p class="iw-preview-help"><?php esc_html_e( 'This area updates while you configure the plugin. Use it to preview the pre-contact popup and the floating button before saving.', 'intentway' ); ?></p>
                                    <div class="iw-mini-phone">
                                        <div class="iw-mini-popup">
                                            <strong data-iw-preview-title><?php echo esc_html( $s['popup_title'] ); ?></strong>
                                            <small data-iw-preview-subtitle><?php echo esc_html( $s['popup_subtitle'] ); ?></small>
                                            <button type="button" data-iw-preview-option="1"><?php echo esc_html( $s['option_1_label'] ); ?></button>
                                            <button type="button" data-iw-preview-option="2"><?php echo esc_html( $s['option_2_label'] ); ?></button>
                                        </div>
                                        <div class="iw-mini-fab" data-iw-preview-fab style="background:<?php echo esc_attr( $s['button_color'] ); ?>;color:<?php echo esc_attr( $s['text_color'] ); ?>;border-radius:<?php echo (int) $s['border_radius']; ?>px;">☎ <span data-iw-preview-button-text><?php echo esc_html( $s['button_text'] ); ?></span></div>
                                    </div>
                                    <ul class="iw-mini-meta">
                                        <li><strong><?php esc_html_e( 'Position:', 'intentway' ); ?></strong> <span data-iw-preview-position><?php echo esc_html( 'left' === $s['position'] ? __( 'Left', 'intentway' ) : ( 'center' === $s['position'] ? __( 'Center', 'intentway' ) : __( 'Right', 'intentway' ) ) ); ?></span></li>
                                        <li><strong><?php esc_html_e( 'Desktop:', 'intentway' ); ?></strong> <?php echo ! empty( $s['show_desktop'] ) ? esc_html__( 'Active', 'intentway' ) : esc_html__( 'Disabled', 'intentway' ); ?></li>
                                        <li><strong><?php esc_html_e( 'Mobile:', 'intentway' ); ?></strong> <?php echo ! empty( $s['show_mobile'] ) ? esc_html__( 'Active', 'intentway' ) : esc_html__( 'Disabled', 'intentway' ); ?></li>
                                    </ul>
                                </div>
                            </div>
                        </section>

                        <section id="iw-panel-pre" class="iw-panel" role="tabpanel" aria-labelledby="iw-tab-pre" data-iw-panel="pre" hidden>
                            <div class="iw-panel-head">
                                <div>
                                    <h2><?php esc_html_e( 'Pre-contact', 'intentway' ); ?></h2>
                                    <p><?php esc_html_e( 'Pre-contact: click, choose an option in the popup, then continue to WhatsApp. Disable the popup for direct mode: click and go straight to WhatsApp.', 'intentway' ); ?></p>
                                </div>
                                <div class="iw-panel-actions">
                                    <?php $this->checkbox( 'popup_enabled', $s['popup_enabled'], __( 'Use pre-contact popup', 'intentway' ) ); ?>
                                </div>
                            </div>

                            <div class="iw-card-grid iw-single-grid">
                                <div class="iw-card">
                                    <div class="iw-two-cols">
                                        <label class="iw-field">
                                            <span><?php esc_html_e( 'Popup title', 'intentway' ); ?></span>
                                            <input type="text" name="<?php echo esc_attr( $this->field_name( 'popup_title' ) ); ?>" value="<?php echo esc_attr( $s['popup_title'] ); ?>">
                                        </label>

                                        <label class="iw-field">
                                            <span><?php esc_html_e( 'Subtitle', 'intentway' ); ?></span>
                                            <input type="text" name="<?php echo esc_attr( $this->field_name( 'popup_subtitle' ) ); ?>" value="<?php echo esc_attr( $s['popup_subtitle'] ); ?>">
                                        </label>
                                    </div>

                                    <div class="iw-pre-workspace">
                                        <div class="iw-pre-fields">
                                            <div class="iw-choice-wrap iw-choice-wrap-compact">
                                                <div class="iw-choice-card iw-choice-card-compact">
                                                    <h3><?php esc_html_e( 'Option 1', 'intentway' ); ?></h3>
                                                    <label class="iw-field">
                                                        <span><?php esc_html_e( 'Label', 'intentway' ); ?></span>
                                                        <input type="text" name="<?php echo esc_attr( $this->field_name( 'option_1_label' ) ); ?>" value="<?php echo esc_attr( $s['option_1_label'] ); ?>" placeholder="<?php echo esc_attr__( 'e.g. Traffic management', 'intentway' ); ?>">
                                                    </label>
                                                    <label class="iw-field">
                                                        <span><?php esc_html_e( 'Message sent', 'intentway' ); ?></span>
                                                        <textarea name="<?php echo esc_attr( $this->field_name( 'option_1_message' ) ); ?>" rows="3" placeholder="<?php echo esc_attr__( 'e.g. Hello! I would like more information about traffic management.', 'intentway' ); ?>"><?php echo esc_textarea( $s['option_1_message'] ); ?></textarea>
                                                    </label>
                                                </div>

                                                <div class="iw-choice-card iw-choice-card-compact">
                                                    <h3><?php esc_html_e( 'Option 2', 'intentway' ); ?></h3>
                                                    <label class="iw-field">
                                                        <span><?php esc_html_e( 'Label', 'intentway' ); ?></span>
                                                        <input type="text" name="<?php echo esc_attr( $this->field_name( 'option_2_label' ) ); ?>" value="<?php echo esc_attr( $s['option_2_label'] ); ?>" placeholder="<?php echo esc_attr__( 'e.g. Social media management', 'intentway' ); ?>">
                                                    </label>
                                                    <label class="iw-field">
                                                        <span><?php esc_html_e( 'Message sent', 'intentway' ); ?></span>
                                                        <textarea name="<?php echo esc_attr( $this->field_name( 'option_2_message' ) ); ?>" rows="3" placeholder="<?php echo esc_attr__( 'e.g. Hello! I would like more information about social media management.', 'intentway' ); ?>"><?php echo esc_textarea( $s['option_2_message'] ); ?></textarea>
                                                    </label>
                                                </div>
                                            </div>

                                            <p class="iw-placeholder-note"><?php esc_html_e( 'The examples shown inside the fields are only suggestions and disappear automatically when you start typing.', 'intentway' ); ?></p>
                                        </div>

                                        <aside class="iw-pre-live-side">
                                            <span class="iw-example-kicker"><?php esc_html_e( 'Live preview', 'intentway' ); ?></span>
                                            <h3><?php esc_html_e( 'See the pre-contact step as you edit it', 'intentway' ); ?></h3>
                                            <p><?php esc_html_e( 'Title, subtitle, and option labels update instantly. The outgoing messages are sent only after the visitor chooses an option.', 'intentway' ); ?></p>
                                            <div class="iw-example-popup iw-example-popup-compact">
                                                <div class="iw-example-icon">↗</div>
                                                <strong data-iw-live-popup-title><?php echo esc_html( $s['popup_title'] ); ?></strong>
                                                <small data-iw-live-popup-subtitle><?php echo esc_html( $s['popup_subtitle'] ); ?></small>
                                                <button type="button"><span>1</span><b data-iw-live-option="1"><?php echo esc_html( $s['option_1_label'] ); ?></b></button>
                                                <button type="button"><span>2</span><b data-iw-live-option="2"><?php echo esc_html( $s['option_2_label'] ); ?></b></button>
                                            </div>
                                        </aside>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section id="iw-panel-aparencia" class="iw-panel" role="tabpanel" aria-labelledby="iw-tab-aparencia" data-iw-panel="aparencia" hidden>
                            <div class="iw-panel-head">
                                <div>
                                    <h2><?php esc_html_e( 'Appearance and display', 'intentway' ); ?></h2>
                                    <p><?php esc_html_e( 'Customize the button appearance and behavior on desktop and mobile.', 'intentway' ); ?></p>
                                </div>
                            </div>

                            <div class="iw-card-grid iw-single-grid">
                                <div class="iw-card">
                                    <div class="iw-two-cols iw-appearance-top">
                                        <label class="iw-field">
                                            <span><?php esc_html_e( 'Button position', 'intentway' ); ?></span>
                                            <select name="<?php echo esc_attr( $this->field_name( 'position' ) ); ?>">
                                                <option value="right" <?php selected( $s['position'], 'right' ); ?>><?php esc_html_e( 'Right', 'intentway' ); ?></option>
                                                <option value="center" <?php selected( $s['position'], 'center' ); ?>><?php esc_html_e( 'Center', 'intentway' ); ?></option>
                                                <option value="left" <?php selected( $s['position'], 'left' ); ?>><?php esc_html_e( 'Left', 'intentway' ); ?></option>
                                            </select>
                                        </label>

                                        <label class="iw-field">
                                            <span><?php esc_html_e( 'Corner radius (px)', 'intentway' ); ?></span>
                                            <input type="number" min="0" max="999" step="1" name="<?php echo esc_attr( $this->field_name( 'border_radius' ) ); ?>" value="<?php echo esc_attr( $s['border_radius'] ); ?>">
                                            <small><?php esc_html_e( 'Use 999 for a pill-shaped button or a smaller value for softer corners.', 'intentway' ); ?></small>
                                        </label>
                                    </div>

                                    <div class="iw-color-row iw-color-row-three">
                                        <label class="iw-field">
                                            <span><?php esc_html_e( 'Button color', 'intentway' ); ?></span>
                                            <input type="color" name="<?php echo esc_attr( $this->field_name( 'button_color' ) ); ?>" value="<?php echo esc_attr( $s['button_color'] ); ?>">
                                        </label>

                                        <label class="iw-field">
                                            <span><?php esc_html_e( 'Text color', 'intentway' ); ?></span>
                                            <input type="color" name="<?php echo esc_attr( $this->field_name( 'text_color' ) ); ?>" value="<?php echo esc_attr( $s['text_color'] ); ?>">
                                        </label>

                                        <label class="iw-field">
                                            <span><?php esc_html_e( 'Floating button icon color', 'intentway' ); ?></span>
                                            <input type="color" name="<?php echo esc_attr( $this->field_name( 'icon_color' ) ); ?>" value="<?php echo esc_attr( $s['icon_color'] ); ?>">
                                            <small><?php esc_html_e( 'Changes the icon displayed inside the floating WhatsApp button.', 'intentway' ); ?></small>
                                        </label>
                                    </div>

                                    <div class="iw-button-live-preview iw-button-live-preview-compact">
                                        <div class="iw-button-preview-copy">
                                            <span class="iw-example-kicker"><?php esc_html_e( 'Live button preview', 'intentway' ); ?></span>
                                            <h3><?php esc_html_e( 'See appearance and effects instantly', 'intentway' ); ?></h3>
                                            <p><?php esc_html_e( 'Colors, icon, corner radius, position, shadow and animation are reflected here while you configure the button.', 'intentway' ); ?></p>
                                        </div>
                                        <div class="iw-button-preview-stage iw-button-preview-stage-compact iw-preview-pos-<?php echo esc_attr( $s['position'] ); ?>" data-iw-button-preview-stage>
                                            <button type="button" class="iw-live-fab iw-live-anim-<?php echo esc_attr( $s['animation'] ); ?>" data-iw-live-fab style="background-color:<?php echo esc_attr( $s['button_color'] ); ?>;color:<?php echo esc_attr( $s['text_color'] ); ?>;border-radius:<?php echo (int) $s['border_radius']; ?>px;box-shadow:<?php echo ! empty( $s['shadow'] ) ? '0 8px 24px rgba(0,0,0,.22)' : 'none'; ?>;">
                                                <span class="iw-live-fab-icon" data-iw-live-icon style="color:<?php echo esc_attr( $s['icon_color'] ); ?>;">☎</span>
                                                <span data-iw-live-button-text><?php echo esc_html( $s['button_text'] ); ?></span>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="iw-effect-controls">
                                        <label class="iw-field iw-animation-field">
                                            <span><?php esc_html_e( 'Animation', 'intentway' ); ?></span>
                                            <select name="<?php echo esc_attr( $this->field_name( 'animation' ) ); ?>">
                                                <option value="none" <?php selected( $s['animation'], 'none' ); ?>><?php esc_html_e( 'None', 'intentway' ); ?></option>
                                                <option value="pulse" <?php selected( $s['animation'], 'pulse' ); ?>><?php esc_html_e( 'Pulse', 'intentway' ); ?></option>
                                                <option value="bounce" <?php selected( $s['animation'], 'bounce' ); ?>><?php esc_html_e( 'Bounce', 'intentway' ); ?></option>
                                            </select>
                                            <small><?php esc_html_e( 'Choose an effect and watch it immediately in the preview above.', 'intentway' ); ?></small>
                                        </label>
                                        <div class="iw-shadow-compact">
                                            <?php $this->checkbox( 'shadow', $s['shadow'], __( 'Show button shadow', 'intentway' ) ); ?>
                                        </div>
                                    </div>

                                    <div class="iw-display-grid iw-display-grid-compact">
                                        <?php $this->checkbox( 'show_desktop', $s['show_desktop'], __( 'Show on desktop', 'intentway' ) ); ?>
                                        <?php $this->checkbox( 'show_mobile', $s['show_mobile'], __( 'Show on mobile', 'intentway' ) ); ?>
                                        <?php $this->checkbox( 'new_tab', $s['new_tab'], __( 'Open WhatsApp in a new tab', 'intentway' ) ); ?>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section id="iw-panel-ajuda" class="iw-panel" role="tabpanel" aria-labelledby="iw-tab-ajuda" data-iw-panel="ajuda" hidden>
                            <div class="iw-panel-head">
                                <div>
                                    <h2><?php esc_html_e( 'Quick help', 'intentway' ); ?></h2>
                                    <p><?php esc_html_e( 'Quick guidance to configure the plugin safely.', 'intentway' ); ?></p>
                                </div>
                            </div>

                            <div class="iw-card-grid iw-single-grid">
                                <div class="iw-card">
                                    <div class="iw-help-grid">
                                        <div class="iw-help-box">
                                            <h3><?php esc_html_e( 'WhatsApp number', 'intentway' ); ?></h3>
                                            <p><?php esc_html_e( 'Enter the phone number using digits only, including country and area code. Example: 15551234567. This format helps prevent failures when opening the WhatsApp conversation.', 'intentway' ); ?></p>
                                        </div>
                                        <div class="iw-help-box">
                                            <h3><?php esc_html_e( 'Source page', 'intentway' ); ?></h3>
                                            <p><?php esc_html_e( 'When enabled, this option automatically adds the current page title to the outgoing message, helping you identify where each contact came from.', 'intentway' ); ?></p>
                                        </div>
                                        <div class="iw-help-box">
                                            <h3><?php esc_html_e( 'Pre-contact', 'intentway' ); ?></h3>
                                            <p><?php esc_html_e( 'Use short, clear labels focused on visitor intent. This reduces uncertainty, speeds up service, and helps turn clicks into more qualified conversations.', 'intentway' ); ?></p>
                                        </div>
                                        <div class="iw-help-box">
                                            <h3><?php esc_html_e( 'IntentWay Premium', 'intentway' ); ?></h3>
                                            <p><?php esc_html_e( 'Premium adds multiple destinations, flexible flows, display rules, leads, and contact statistics. IntentWay Free remains responsible for displaying the public button and popup.', 'intentway' ); ?></p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <div class="iw-footer-actions">
                            <?php submit_button( __( 'Save changes', 'intentway' ), 'primary iw-save-btn', 'submit', false ); ?>
                        </div>
                    </main>
                </div>
            </form>
        </div>
        <?php
    }
}
