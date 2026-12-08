<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class IntentWay_Public {

    const OPTION_KEY = 'intentway_settings';
    const LEAD_CONTRACT_ACTION = 'intentway_lead_contract';
    const LEAD_COUNTRY_MIN_PREMIUM_VERSION = '0.1.18';

    public function register_hooks() {
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_action( 'wp_footer', array( $this, 'render_widget' ) );
        add_action( 'wp_ajax_' . self::LEAD_CONTRACT_ACTION, array( $this, 'lead_contract_ajax' ) );
        add_action( 'wp_ajax_nopriv_' . self::LEAD_CONTRACT_ACTION, array( $this, 'lead_contract_ajax' ) );
        add_filter( 'intentway_render_inline_cta', array( $this, 'render_inline_cta' ) );
    }

    /**
     * Reports only the lead payload capability needed by the public client.
     *
     * This fresh AJAX boundary avoids making compatibility decisions from
     * cacheable HTML and does not expose license or installation details.
     */
    public function lead_contract_ajax() {
        nocache_headers();
        header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );

        $supports_country = defined( 'INTENTWAY_PREMIUM_VERSION' )
            && version_compare( INTENTWAY_PREMIUM_VERSION, self::LEAD_COUNTRY_MIN_PREMIUM_VERSION, '>=' );

        wp_send_json(
            array(
                'version'       => 1,
                'phone_country' => $supports_country,
            )
        );
    }

    private function defaults() {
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

    private function settings() {
        return wp_parse_args( get_option( self::OPTION_KEY, array() ), $this->defaults() );
    }

    private function get_origin_title() {
        if ( is_singular() ) {
            $object_id = get_queried_object_id();
            $title = $object_id ? get_the_title( $object_id ) : '';
        } else {
            $title = wp_get_document_title();
        }

        $title = html_entity_decode(
            wp_strip_all_tags( (string) $title ),
            ENT_QUOTES | ENT_HTML5,
            get_bloginfo( 'charset' )
        );

        return trim( $title );
    }

    /**
     * Builds a deterministic cache key from the release and the asset contents.
     *
     * The content suffix invalidates caches whenever the asset contents change.
     *
     * @param string $relative_path Path relative to the plugin directory.
     * @return string
     */
    private function asset_version( $relative_path ) {
        static $versions = array();

        if ( isset( $versions[ $relative_path ] ) ) {
            return $versions[ $relative_path ];
        }

        $plugin_dir = defined( 'INTENTWAY_DIR' ) ? INTENTWAY_DIR : dirname( __DIR__ ) . '/';
        $path       = $plugin_dir . ltrim( $relative_path, '/\\' );
        $hash = is_readable( $path ) ? hash_file( 'sha256', $path ) : false;

        $versions[ $relative_path ] = INTENTWAY_VERSION . ( $hash ? '.' . substr( $hash, 0, 12 ) : '' );
        return $versions[ $relative_path ];
    }

    /**
     * Uses a content-signed filename so caches that remove query strings still
     * receive a distinct URL for every public asset revision.
     *
     * @param string $relative_path Canonical asset path relative to the plugin.
     * @return string
     */
    private function asset_url( $relative_path ) {
        $plugin_dir = defined( 'INTENTWAY_DIR' ) ? INTENTWAY_DIR : dirname( __DIR__ ) . '/';
        $path       = $plugin_dir . ltrim( $relative_path, '/\\' );
        $hash       = is_readable( $path ) ? hash_file( 'sha256', $path ) : false;

        if ( ! $hash ) {
            return INTENTWAY_URL . $relative_path;
        }

        $extension = pathinfo( $relative_path, PATHINFO_EXTENSION );
        $base      = substr( $relative_path, 0, -1 - strlen( $extension ) );
        return INTENTWAY_URL . $base . '.' . substr( $hash, 0, 12 ) . '.' . $extension;
    }

    public function enqueue_assets() {
        $s = $this->settings();

        if ( empty( $s['enabled'] ) || empty( $s['phone'] ) ) {
            return;
        }

        wp_enqueue_style(
            'intentway-public',
            $this->asset_url( 'assets/css/public.css' ),
            array(),
            $this->asset_version( 'assets/css/public.css' )
        );

        wp_enqueue_script(
            'intentway-public',
            $this->asset_url( 'assets/js/public.js' ),
            array(),
            $this->asset_version( 'assets/js/public.js' ),
            true
        );

        $origin = $this->get_origin_title();

        wp_localize_script(
            'intentway-public',
            'IntentWayData',
            array(
                'phone'           => $s['phone'],
                'defaultMessage'  => $s['default_message'],
                'showOrigin'      => (bool) $s['show_origin'],
                'origin'          => $origin,
                'originPrefix'    => __( 'Origin:', 'intentway' ),
                'popupEnabled'    => (bool) $s['popup_enabled'],
                'option1Message'  => $s['option_1_message'],
                'option2Message'  => $s['option_2_message'],
                'newTab'          => (bool) $s['new_tab'],
                'resolver'        => $this->public_resolver(),
                'phoneCountries'  => IntentWay_Phone_Countries::public_list(),
                'phoneDefaultCountry' => IntentWay_Phone_Countries::default_country(),
                'leadI18n'        => array(
                    'beforeContinuing' => __( 'Before continuing', 'intentway' ),
                    'name'             => __( 'Name', 'intentway' ),
                    'namePlaceholder'  => __( 'Your name (optional)', 'intentway' ),
                    'whatsapp'         => __( 'WhatsApp', 'intentway' ),
                    'continue'         => __( 'Continue on WhatsApp', 'intentway' ),
                    'skip'             => __( 'Continue without providing details', 'intentway' ),
                    'countryCode'      => __( 'Country and calling code', 'intentway' ),
                    'phonePlaceholder' => __( 'Area code and WhatsApp number', 'intentway' ),
                    'invalidPhone'     => __( 'Enter a valid WhatsApp number.', 'intentway' ),
                    'consentBefore'    => __( 'I have read the', 'intentway' ),
                    'privacyPolicy'    => __( 'Privacy Policy', 'intentway' ),
                    'consentAfter'     => __( 'and authorize use of the supplied data to continue this contact.', 'intentway' ),
                    'confirmPrivacy'   => __( 'Confirm the privacy notice to continue.', 'intentway' ),
                    'savingLead'       => __( 'Saving your details...', 'intentway' ),
                    'leadSaveError'    => __( 'We could not save your details. Please try again.', 'intentway' ),
                    'selectedOption'   => __( 'Selected option:', 'intentway' ),
                ),
            )
        );
    }

    /**
     * Discovers page-stable Premium metadata without resolving a visit in cached HTML.
     *
     * @return array|null
     */
    private function public_resolver() {
        try {
            $resolver = apply_filters( 'intentway_public_resolver', null );
            if ( ! is_array( $resolver ) || ! isset( $resolver['version'], $resolver['url'], $resolver['action'], $resolver['page_id'], $resolver['mobile_max_width'] )
                || 1 !== $resolver['version'] || ! is_string( $resolver['url'] ) || '' === $resolver['url']
                || ! is_string( $resolver['action'] ) || '' === $resolver['action']
                || ! is_int( $resolver['page_id'] ) || $resolver['page_id'] < 0
                || ! is_int( $resolver['mobile_max_width'] ) || $resolver['mobile_max_width'] < 1 ) {
                return null;
            }

            return array_intersect_key( $resolver, array_flip( array( 'version', 'url', 'action', 'page_id', 'mobile_max_width' ) ) );
        } catch ( Throwable $error ) {
            return null;
        }
    }

    /**
     * Returns the cache-safe inline entry point consumed by Premium integrations.
     * The global widget remains the only owner of the dialog and overlay.
     *
     * @param string $existing Existing filtered markup.
     * @return string
     */
    public function render_inline_cta( $existing = '' ) {
        unset( $existing );
        $s = $this->settings();

        if ( empty( $s['enabled'] ) || empty( $s['phone'] ) ) {
            return '';
        }

        $shadow = ! empty( $s['shadow'] ) ? '0 8px 24px rgba(0,0,0,.22)' : 'none';
        $style = sprintf(
            '--intentway-button:%1$s;--intentway-text:%2$s;--intentway-icon:%3$s;--intentway-radius:%4$dpx;--intentway-shadow:%5$s;background-color:%1$s !important;color:%2$s !important;border-radius:%4$dpx !important;box-shadow:%5$s !important;',
            esc_attr( $s['button_color'] ),
            esc_attr( $s['text_color'] ),
            esc_attr( $s['icon_color'] ),
            (int) $s['border_radius'],
            $shadow
        );
        $aria = '';
        if ( ! empty( $s['popup_enabled'] ) ) {
            $aria = ' aria-haspopup="dialog" aria-controls="intentway-dialog" aria-expanded="false"';
        }

        return sprintf(
            '<button type="button" class="intentway-inline-cta" data-intentway-trigger style="%1$s"%2$s><span class="intentway-wa-icon" style="color:%3$s !important;" aria-hidden="true">☎</span><span class="intentway-label">%4$s</span></button>',
            esc_attr( $style ),
            $aria,
            esc_attr( $s['icon_color'] ),
            esc_html( $s['button_text'] )
        );
    }

    public function render_widget() {
        $s = $this->settings();

        if ( empty( $s['enabled'] ) || empty( $s['phone'] ) ) {
            return;
        }

        $classes = array( 'intentway-root', 'intentway-' . $s['position'], 'intentway-anim-' . $s['animation'] );

        if ( empty( $s['show_desktop'] ) ) {
            $classes[] = 'intentway-hide-desktop';
        }
        if ( empty( $s['show_mobile'] ) ) {
            $classes[] = 'intentway-hide-mobile';
        }

        $shadow = ! empty( $s['shadow'] ) ? '0 8px 24px rgba(0,0,0,.22)' : 'none';

        $style = sprintf(
            '--intentway-button:%1$s;--intentway-text:%2$s;--intentway-icon:%3$s;--intentway-radius:%4$dpx;--intentway-shadow:%5$s;',
            esc_attr( $s['button_color'] ),
            esc_attr( $s['text_color'] ),
            esc_attr( $s['icon_color'] ),
            (int) $s['border_radius'],
            $shadow
        );

        // Critical visual properties are also applied inline with !important so
        // aggressive theme/button styles cannot override the configured button.
        $button_style = sprintf(
            'background-color:%1$s !important;color:%2$s !important;border-radius:%3$dpx !important;box-shadow:%4$s !important;',
            esc_attr( $s['button_color'] ),
            esc_attr( $s['text_color'] ),
            (int) $s['border_radius'],
            $shadow
        );

        $icon_style = sprintf( 'color:%s !important;', esc_attr( $s['icon_color'] ) );
        ?>
        <div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" style="<?php echo esc_attr( $style ); ?>">
            <button type="button" class="intentway-fab" style="<?php echo esc_attr( $button_style ); ?>"<?php if ( ! empty( $s['popup_enabled'] ) ) : ?> aria-haspopup="dialog" aria-controls="intentway-dialog" aria-expanded="false"<?php endif; ?>>
                <span class="intentway-wa-icon" style="<?php echo esc_attr( $icon_style ); ?>" aria-hidden="true">☎</span>
                <span class="intentway-label"><?php echo esc_html( $s['button_text'] ); ?></span>
            </button>

            <?php if ( ! empty( $s['popup_enabled'] ) ) : ?>
                <div class="intentway-overlay" hidden aria-hidden="true"></div>
                <div id="intentway-dialog" class="intentway-dialog" role="dialog" aria-modal="true" aria-labelledby="intentway-dialog-title" aria-describedby="intentway-dialog-description" hidden>
                    <button type="button" class="intentway-close" aria-label="<?php esc_attr_e( 'Close', 'intentway' ); ?>">×</button>
                    <div class="intentway-dialog-icon" aria-hidden="true">☎</div>
                    <h2 id="intentway-dialog-title"><?php echo esc_html( $s['popup_title'] ); ?></h2>
                    <p id="intentway-dialog-description"><?php echo esc_html( $s['popup_subtitle'] ); ?></p>
                    <button type="button" class="intentway-choice" data-intentway-choice="1">
                        <span class="intentway-number">1</span>
                        <span><?php echo esc_html( $s['option_1_label'] ); ?></span>
                    </button>
                    <button type="button" class="intentway-choice" data-intentway-choice="2">
                        <span class="intentway-number">2</span>
                        <span><?php echo esc_html( $s['option_2_label'] ); ?></span>
                    </button>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
}
