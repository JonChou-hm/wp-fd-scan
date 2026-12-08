<?php
/**
 * Chattie Admin – stránka nastavení v WordPress admin panelu.
 */

defined( 'ABSPATH' ) || exit;

class Chattie_Admin {

    /** @var string Slug stránky nastavení. */
    private const PAGE_SLUG = 'chattie-for-woocommerce';

    /** @var string Název option v DB. */
    private const OPTION_NAME = 'chattie_wc_settings';

    /** @var string Povolené znaky přihlašovacích údajů (hex, base64 i base64url). */
    private const CREDENTIAL_CHARSET_PATTERN = '#^[A-Za-z0-9+/=_.-]{1,512}$#';

    /** @var string Očekávaný tvar Public Key – 32 znaků lowercase hex. */
    private const PUBLIC_KEY_PATTERN = '#^[0-9a-f]{32}$#';

    /** @var string Očekávaný tvar Signing Secret – 64 znaků lowercase hex. */
    private const SIGNING_SECRET_PATTERN = '#^[0-9a-f]{64}$#';

    /** @var array Mapování prostředí na URL. */
    private const ENVIRONMENTS = [
        'production' => [
            'label'      => 'Produkce',
            'widget_url' => 'https://app.chattie.cz/widget/chattie-widget.js',
            'api_url'    => 'https://api.chattie.cz',
        ],
        'stage' => [
            'label'      => 'Stage',
            'widget_url' => 'https://stage.chattie.cz/widget/chattie-widget.js',
            'api_url'    => 'https://api.stage.chattie.cz',
        ],
        'custom' => [
            'label'      => 'Vlastní',
            'widget_url' => '',
            'api_url'    => '',
        ],
    ];

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'register_menu' ] );
        add_action( 'admin_init', [ $this, 'register_settings' ] );
        add_action( 'admin_init', [ $this, 'handle_connect_return' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
    }

    /**
     * Registrace položky v menu.
     */
    public function register_menu(): void {
        add_menu_page(
            __( 'Chattie', 'chattie-for-woocommerce' ),
            __( 'Chattie', 'chattie-for-woocommerce' ),
            'manage_woocommerce',
            self::PAGE_SLUG,
            [ $this, 'render_settings_page' ],
            $this->get_menu_icon_svg(),
            58 // Za WooCommerce.
        );
    }

    /**
     * Registrace nastavení (Settings API).
     */
    public function register_settings(): void {
        register_setting(
            'chattie_wc_settings_group',
            self::OPTION_NAME,
            [
                'type'              => 'array',
                'sanitize_callback' => [ $this, 'sanitize_settings' ],
                'default'           => [
                    'public_key'        => '',
                    'signing_secret'    => '',
                    'custom_widget_url' => '',
                    'custom_api_url'    => '',
                    'custom_app_url'    => '',
                ],
            ]
        );
    }

    /**
     * Sanitizace vstupů.
     */
    public function sanitize_settings( $input ): array {
        if ( ! is_array( $input ) ) {
            $input = [];
        }

        $previous = self::get_settings();

        $sanitized = [];

        $sanitized['public_key'] = $this->sanitize_credential(
            $input['public_key'] ?? '',
            $previous['public_key'],
            __( 'Public Key', 'chattie-for-woocommerce' ),
            'public_key',
            self::PUBLIC_KEY_PATTERN
        );

        $sanitized['signing_secret'] = $this->sanitize_credential(
            $input['signing_secret'] ?? '',
            $previous['signing_secret'],
            __( 'Signing Secret', 'chattie-for-woocommerce' ),
            'signing_secret',
            self::SIGNING_SECRET_PATTERN
        );

        $sanitized['custom_widget_url'] = esc_url_raw( $input['custom_widget_url'] ?? '' );
        $sanitized['custom_api_url']    = esc_url_raw( $input['custom_api_url'] ?? '' );
        $sanitized['custom_app_url']    = esc_url_raw( $input['custom_app_url'] ?? '' );

        return $sanitized;
    }

    /**
     * Ověření Public Key / Signing Secret.
     *
     * Obě hodnoty jsou kryptografické přihlašovací údaje – Signing Secret navíc
     * slouží přímo jako klíč pro HMAC-SHA256 (Chattie backend pracuje s jeho
     * UTF-8 bajty). Textová sanitizace typu sanitize_text_field() by mohla
     * hodnotu tiše změnit, a tím rozbít ověření podpisu. Hodnotu proto
     * neupravujeme: pouze ořízneme okolní bílé znaky a ověříme povolenou
     * znakovou sadu. Nepovolený vstup se neuloží a ponechá se předchozí hodnota.
     *
     * Chattie generuje obě hodnoty jako lowercase hex (Public Key 32 znaků,
     * Signing Secret 64 znaků). Odchylku od tohoto tvaru proto hlásíme jako
     * varování, ale hodnotu uložíme – kdyby se formát v budoucnu změnil,
     * plugin uživatele nezablokuje.
     *
     * @param mixed  $value    Hodnota z formuláře.
     * @param string $fallback Předchozí uložená hodnota.
     * @param string $label    Název pole pro hlášku.
     * @param string $field    Slug pole (kód chyby).
     * @param string $pattern  Očekávaný tvar hodnoty.
     */
    private function sanitize_credential( $value, string $fallback, string $label, string $field, string $pattern ): string {
        if ( ! is_string( $value ) ) {
            return '';
        }

        // Hodnota přichází z options.php už bez slashes, jen ořízneme bílé znaky.
        $value = trim( $value );

        // Prázdná hodnota je platná – znamená „nenastaveno“ (např. odpojení).
        if ( '' === $value ) {
            return '';
        }

        if ( ! preg_match( self::CREDENTIAL_CHARSET_PATTERN, $value ) ) {
            add_settings_error(
                self::OPTION_NAME,
                'chattie_invalid_' . $field,
                sprintf(
                    /* translators: %s: název pole nastavení (Public Key / Signing Secret). */
                    __( '%s obsahuje nepovolené znaky a nebyl uložen. Zkopírujte hodnotu prosím znovu z Chattie admin panelu.', 'chattie-for-woocommerce' ),
                    $label
                ),
                'error'
            );

            return $fallback;
        }

        if ( ! preg_match( $pattern, $value ) ) {
            add_settings_error(
                self::OPTION_NAME,
                'chattie_unexpected_' . $field,
                sprintf(
                    /* translators: %s: název pole nastavení (Public Key / Signing Secret). */
                    __( '%s nemá očekávaný tvar. Uložili jsme ho, ale zkontrolujte prosím, že jste zkopírovali celou hodnotu z Chattie admin panelu.', 'chattie-for-woocommerce' ),
                    $label
                ),
                'warning'
            );
        }

        return $value;
    }

    /**
     * Načtení admin stylů a skriptů.
     */
    public function enqueue_admin_assets( string $hook ): void {
        if ( 'toplevel_page_' . self::PAGE_SLUG !== $hook ) {
            return;
        }

        wp_enqueue_style(
            'chattie-admin',
            CHATTIE_WC_PLUGIN_URL . 'assets/css/chattie-admin.css',
            [],
            CHATTIE_WC_VERSION
        );

        wp_enqueue_script(
            'chattie-admin',
            CHATTIE_WC_PLUGIN_URL . 'assets/js/chattie-admin.js',
            [],
            CHATTIE_WC_VERSION,
            true
        );

        wp_localize_script(
            'chattie-admin',
            'chattieAdminSettings',
            [
                'confirmDisconnect' => __( 'Opravdu chcete odpojit Chattie? Widget přestane fungovat.', 'chattie-for-woocommerce' ),
            ]
        );
    }

    /**
     * Získání aktuálních nastavení.
     */
    public static function get_settings(): array {
        $defaults = [
            'public_key'        => '',
            'signing_secret'    => '',
            'custom_widget_url' => '',
            'custom_api_url'    => '',
            'custom_app_url'    => '',
        ];

        $settings = get_option( self::OPTION_NAME, $defaults );

        return wp_parse_args( $settings, $defaults );
    }

    /**
     * Vrací Signing Secret pro ověření identity zákazníka (HMAC).
     */
    public static function get_signing_secret(): string {
        $settings = self::get_settings();

        return $settings['signing_secret'] ?? '';
    }

    /**
     * Vrací Widget URL dle aktuálního prostředí.
     */
    public static function get_widget_url(): string {
        $settings = self::get_settings();
        $env = CHATTIE_WC_ENV;

        if ( 'custom' === $env && ! empty( $settings['custom_widget_url'] ) ) {
            return $settings['custom_widget_url'];
        }

        return self::ENVIRONMENTS[ $env ]['widget_url']
            ?? self::ENVIRONMENTS['production']['widget_url'];
    }

    /**
     * Vrací API URL dle aktuálního prostředí.
     */
    public static function get_api_url(): string {
        $settings = self::get_settings();
        $env = CHATTIE_WC_ENV;

        if ( 'custom' === $env && ! empty( $settings['custom_api_url'] ) ) {
            return $settings['custom_api_url'];
        }

        return self::ENVIRONMENTS[ $env ]['api_url']
            ?? self::ENVIRONMENTS['production']['api_url'];
    }

    /**
     * Vrací URL Chattie dashboardu dle aktuálního prostředí.
     */
    public static function get_dashboard_url(): string {
        $settings = self::get_settings();
        $env = CHATTIE_WC_ENV;

        $base_urls = [
            'production' => 'https://app.chattie.cz',
            'stage'      => 'https://stage.chattie.cz',
        ];

        return $base_urls[ $env ] ?? ( $settings['custom_app_url'] ?? 'https://app.chattie.cz' );
    }

    /**
     * Sestavení URL pro propojení s Chattie (přesměrování na Chattie admin panel).
     */
    public static function get_connect_url(): string {
        $settings = self::get_settings();
        $env = CHATTIE_WC_ENV;

        $base_urls = [
            'production' => 'https://app.chattie.cz',
            'stage'      => 'https://stage.chattie.cz',
        ];

        if ( 'custom' === $env ) {
            $base_url = ! empty( $settings['custom_app_url'] ) ? $settings['custom_app_url'] : 'https://app.chattie.cz';
        } else {
            $base_url = $base_urls[ $env ] ?? 'https://app.chattie.cz';
        }

        $token = wp_generate_password( 32, false );
        set_transient( 'chattie_connect_token', $token, HOUR_IN_SECONDS );

        $callback_url = add_query_arg(
            [
                'page'          => self::PAGE_SLUG,
                'chattie_token' => $token,
                'chattie_nonce' => wp_create_nonce( 'chattie_connect_return' ),
            ],
            admin_url( 'admin.php' )
        );

        return $base_url . '/integrations/connect?' . http_build_query( [
            'platform'    => 'woocommerce',
            'storeUrl'    => home_url(),
            'storeName'   => get_bloginfo( 'name' ),
            'callbackUrl' => $callback_url,
        ] );
    }

    /**
     * Zpracování návratu z Chattie po úspěšném propojení.
     */
    public function handle_connect_return(): void {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        $nonce = isset( $_GET['chattie_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['chattie_nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'chattie_connect_return' ) ) {
            return;
        }

        if ( ! isset( $_GET['page'] ) || $_GET['page'] !== self::PAGE_SLUG ) {
            return;
        }
        if ( ! isset( $_GET['chattie_connected'] ) || $_GET['chattie_connected'] !== '1' ) {
            return;
        }

        $expected_token = get_transient( 'chattie_connect_token' );
        $received_token = isset( $_GET['chattie_token'] ) ? sanitize_text_field( wp_unslash( $_GET['chattie_token'] ) ) : '';
        if ( ! $expected_token || ! hash_equals( $expected_token, $received_token ) ) {
            return;
        }
        delete_transient( 'chattie_connect_token' );

        $settings = self::get_settings();

        $public_key = isset( $_GET['public_key'] ) ? sanitize_text_field( wp_unslash( $_GET['public_key'] ) ) : '';
        if ( ! empty( $public_key ) ) {
            $settings['public_key'] = $public_key;
        }

        update_option( self::OPTION_NAME, $settings );

        $notice = ! empty( $public_key ) ? 'connected' : 'connected_no_key';
        wp_safe_redirect(
            add_query_arg(
                [
                    'page'           => self::PAGE_SLUG,
                    'chattie_notice' => $notice,
                    'chattie_nonce'  => wp_create_nonce( 'chattie_notice' ),
                ],
                admin_url( 'admin.php' )
            )
        );
        exit;
    }

    /**
     * Vykreslení notifikace po propojení jako vlastního banneru uvnitř UI pluginu.
     *
     * Nahrazuje klasický WordPress admin_notices banner, který WP po načtení
     * přesouvá a občas vykresluje na špatném místě.
     */
    private function render_connect_banner(): void {
        $nonce = isset( $_GET['chattie_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['chattie_nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'chattie_notice' ) ) {
            return;
        }

        if ( ! isset( $_GET['chattie_notice'] ) ) {
            return;
        }

        $notice = sanitize_text_field( wp_unslash( $_GET['chattie_notice'] ) );

        if ( $notice === 'connected' ) {
            $variant = 'success';
            $title   = __( 'Chattie bylo úspěšně propojeno s vaším e-shopem!', 'chattie-for-woocommerce' );
            $text    = __( 'Widget je nyní aktivní na všech stránkách.', 'chattie-for-woocommerce' );
        } elseif ( $notice === 'connected_no_key' ) {
            $variant = 'warning';
            $title   = __( 'Propojení dokončeno, ale neproběhlo zcela úspěšně.', 'chattie-for-woocommerce' );
            $text    = __( 'Widget public key se nepodařilo automaticky získat. Zadejte ho prosím ručně v pokročilém nastavení.', 'chattie-for-woocommerce' );
        } else {
            return;
        }
        ?>
        <div class="chattie-banner chattie-banner-<?php echo esc_attr( $variant ); ?>" role="status">
            <span class="chattie-banner-icon">
                <?php if ( 'success' === $variant ) : ?>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                        <polyline points="22 4 12 14.01 9 11.01"/>
                    </svg>
                <?php else : ?>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
                        <line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
                    </svg>
                <?php endif; ?>
            </span>
            <div class="chattie-banner-content">
                <strong><?php echo esc_html( $title ); ?></strong>
                <span><?php echo esc_html( $text ); ?></span>
            </div>
            <button type="button" class="chattie-banner-close" aria-label="<?php esc_attr_e( 'Zavřít', 'chattie-for-woocommerce' ); ?>">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                </svg>
            </button>
        </div>
        <?php
    }

    /**
     * Vykreslení stránky nastavení.
     */
    public function render_settings_page(): void {
        $settings   = self::get_settings();
        $has_key    = ! empty( $settings['public_key'] );
        $widget_url = self::get_widget_url();
        $api_url    = self::get_api_url();
        $wc_version = defined( 'WC_VERSION' ) ? WC_VERSION : null;
        ?>
        <div class="chattie-admin-wrap">

            <!-- Header -->
            <div class="chattie-header">
                <div class="chattie-header-inner">
                    <div class="chattie-header-left">
                        <div class="chattie-logo">
                            <img src="<?php echo esc_url( CHATTIE_WC_PLUGIN_URL . 'assets/images/robot_head.png' ); ?>" alt="Chattie" width="40" height="40" />
                        </div>
                        <div>
                            <h1><?php esc_html_e( 'Chattie for WooCommerce', 'chattie-for-woocommerce' ); ?></h1>
                            <p class="chattie-header-subtitle">
                                <?php esc_html_e( 'Propojte AI chatbota s vaším e-shopem', 'chattie-for-woocommerce' ); ?>
                            </p>
                        </div>
                    </div>
                    <div class="chattie-header-right">
                        <span class="chattie-status-badge <?php echo $has_key ? 'chattie-status-connected' : 'chattie-status-disconnected'; ?>">
                            <span class="chattie-status-dot"></span>
                            <?php echo $has_key
                                ? esc_html__( 'Propojeno', 'chattie-for-woocommerce' )
                                : esc_html__( 'Nepropojeno', 'chattie-for-woocommerce' ); ?>
                        </span>
                        <span class="chattie-version">v<?php echo esc_html( CHATTIE_WC_VERSION ); ?></span>
                    </div>
                </div>
            </div>

            <!-- Content -->
            <div class="chattie-content">
                <?php
                // Vlastní stránka pluginu – chyby ze sanitizace musíme vypsat sami.
                settings_errors( self::OPTION_NAME );
                $this->render_connect_banner();
                ?>
                <form method="post" action="options.php">
                    <?php settings_fields( 'chattie_wc_settings_group' ); ?>

                    <div class="chattie-grid">

                        <!-- Card: Propojení -->
                        <div class="chattie-card chattie-card-wide">
                            <div class="chattie-card-header">
                                <div class="chattie-card-icon">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/>
                                        <path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>
                                    </svg>
                                </div>
                                <h2><?php esc_html_e( 'Propojení s Chattie', 'chattie-for-woocommerce' ); ?></h2>
                            </div>

                            <div class="chattie-card-body">

                                <?php if ( ! $has_key ) : ?>

                                    <!-- Stav: nepropojeno – tlačítko pro propojení -->
                                    <div class="chattie-connect-cta">
                                        <p class="chattie-connect-text">
                                            <?php esc_html_e( 'Propojte váš e-shop s AI chatbotem Chattie jedním kliknutím', 'chattie-for-woocommerce' ); ?>
                                        </p>
                                        <a href="<?php echo esc_url( self::get_connect_url() ); ?>" class="chattie-btn-connect">
                                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/>
                                                <path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>
                                            </svg>
                                            <?php esc_html_e( 'Propojit', 'chattie-for-woocommerce' ); ?>
                                        </a>
                                    </div>

                                    <!-- Pokročilé nastavení – collapsible -->
                                    <div class="chattie-advanced-toggle">
                                        <button type="button" id="chattie-toggle-advanced" class="chattie-btn-toggle-advanced" aria-expanded="false" aria-controls="chattie-advanced-section">
                                            <svg class="chattie-toggle-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <polyline points="6 9 12 15 18 9"/>
                                            </svg>
                                            <?php esc_html_e( 'Pokročilé nastavení', 'chattie-for-woocommerce' ); ?>
                                        </button>
                                    </div>

                                    <div id="chattie-advanced-section" class="chattie-hidden">

                                <?php else : ?>

                                    <!-- Stav: propojeno -->
                                    <div class="chattie-connected-status">
                                        <div class="chattie-connected-badge">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                                                <polyline points="22 4 12 14.01 9 11.01"/>
                                            </svg>
                                            <?php esc_html_e( 'Propojeno', 'chattie-for-woocommerce' ); ?>
                                        </div>
                                        <div class="chattie-connected-key">
                                            <span class="chattie-connected-key-label"><?php esc_html_e( 'Public Key:', 'chattie-for-woocommerce' ); ?></span>
                                            <code><?php echo esc_html( $settings['public_key'] ); ?></code>
                                        </div>
                                        <div class="chattie-connected-actions">
                                            <a href="<?php echo esc_url( self::get_dashboard_url() ); ?>" class="chattie-btn-dashboard" target="_blank">
                                                <?php esc_html_e( 'Otevřít Chattie dashboard', 'chattie-for-woocommerce' ); ?>
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                    <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>
                                                    <polyline points="15 3 21 3 21 9"/>
                                                    <line x1="10" y1="14" x2="21" y2="3"/>
                                                </svg>
                                            </a>
                                            <button type="button" id="chattie-disconnect-btn" class="chattie-btn-disconnect">
                                                <?php esc_html_e( 'Odpojit', 'chattie-for-woocommerce' ); ?>
                                            </button>
                                        </div>
                                    </div>

                                <?php endif; ?>

                                <div class="chattie-field">
                                    <label for="chattie_public_key">
                                        <?php esc_html_e( 'Public Key', 'chattie-for-woocommerce' ); ?>
                                        <span class="chattie-required">*</span>
                                    </label>
                                    <input
                                        type="text"
                                        id="chattie_public_key"
                                        name="<?php echo esc_attr( self::OPTION_NAME ); ?>[public_key]"
                                        value="<?php echo esc_attr( $settings['public_key'] ); ?>"
                                        class="chattie-input"
                                        autocomplete="off"
                                        <?php echo $has_key ? 'readonly' : ''; ?>
                                    />
                                    <p class="chattie-field-hint">
                                        <?php esc_html_e( 'Najdete v Chattie admin panelu → Projekt → Widget.', 'chattie-for-woocommerce' ); ?>
                                    </p>
                                </div>

                                <div class="chattie-field">
                                    <label for="chattie_signing_secret">
                                        <?php esc_html_e( 'Signing Secret', 'chattie-for-woocommerce' ); ?>
                                    </label>
                                    <input
                                        type="password"
                                        id="chattie_signing_secret"
                                        name="<?php echo esc_attr( self::OPTION_NAME ); ?>[signing_secret]"
                                        value="<?php echo esc_attr( $settings['signing_secret'] ); ?>"
                                        class="chattie-input"
                                        autocomplete="off"
                                    />
                                    <p class="chattie-field-hint">
                                        <?php esc_html_e( 'Najdete v Chattie admin panelu → Projekt → Email kanál (Sběr e-mailů), po nastavení ověření identity na „Vyžadováno". Bez tohoto klíče AI nebude znát identitu přihlášeného zákazníka.', 'chattie-for-woocommerce' ); ?>
                                    </p>
                                </div>

                                <?php if ( ! $has_key ) : ?>
                                    </div><!-- #chattie-advanced-section -->
                                <?php endif; ?>

                            </div>

                            <div class="chattie-card-footer">
                                <?php submit_button(
                                    __( 'Uložit nastavení', 'chattie-for-woocommerce' ),
                                    'primary chattie-btn-primary',
                                    // Záměrně NE 'submit' – vstup s name/id "submit" přepíše
                                    // nativní metodu form.submit() a rozbije programové
                                    // odeslání formuláře (tlačítko Odpojit).
                                    'chattie_submit',
                                    false
                                ); ?>
                            </div>
                        </div>

                        <!-- Card: Stav propojení -->
                        <div class="chattie-card">
                            <div class="chattie-card-header">
                                <div class="chattie-card-icon">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                                        <polyline points="22 4 12 14.01 9 11.01"/>
                                    </svg>
                                </div>
                                <h2><?php esc_html_e( 'Stav propojení', 'chattie-for-woocommerce' ); ?></h2>
                            </div>

                            <div class="chattie-card-body">
                                <div class="chattie-diagnostics">
                                    <?php
                                    $checks = [
                                        [
                                            'label' => __( 'WooCommerce', 'chattie-for-woocommerce' ),
                                            'ok'    => null !== $wc_version,
                                            'value' => null !== $wc_version
                                                /* translators: %s: WooCommerce version number. */
                                                ? sprintf( __( 'Aktivní (v%s)', 'chattie-for-woocommerce' ), $wc_version )
                                                : __( 'Neaktivní', 'chattie-for-woocommerce' ),
                                        ],
                                        [
                                            'label' => __( 'Public Key', 'chattie-for-woocommerce' ),
                                            'ok'    => $has_key,
                                            'value' => $has_key
                                                ? __( 'Nastaven', 'chattie-for-woocommerce' )
                                                : __( 'Nenastavený', 'chattie-for-woocommerce' ),
                                        ],
                                        [
                                            'label' => __( 'Widget', 'chattie-for-woocommerce' ),
                                            'ok'    => $has_key,
                                            'value' => $has_key
                                                ? __( 'Aktivní na všech stránkách', 'chattie-for-woocommerce' )
                                                : __( 'Neaktivní – chybí Public Key', 'chattie-for-woocommerce' ),
                                        ],
                                    ];

                                    foreach ( $checks as $check ) : ?>
                                        <div class="chattie-diagnostic-row">
                                            <span class="chattie-diagnostic-icon <?php echo $check['ok'] ? 'chattie-diagnostic-ok' : 'chattie-diagnostic-warn'; ?>">
                                                <?php if ( $check['ok'] ) : ?>
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                        <polyline points="20 6 9 17 4 12"/>
                                                    </svg>
                                                <?php else : ?>
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                        <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                                                    </svg>
                                                <?php endif; ?>
                                            </span>
                                            <span class="chattie-diagnostic-label"><?php echo esc_html( $check['label'] ); ?></span>
                                            <span class="chattie-diagnostic-value"><?php echo esc_html( $check['value'] ); ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <div class="chattie-info-box">
                                    <div class="chattie-info-box-content">
                                        <strong><?php esc_html_e( 'URL vašeho e-shopu', 'chattie-for-woocommerce' ); ?></strong>
                                        <code class="chattie-site-url"><?php echo esc_html( home_url() ); ?></code>
                                    </div>
                                    <button type="button" class="chattie-btn-copy" data-copy="<?php echo esc_attr( home_url() ); ?>" title="<?php esc_attr_e( 'Zkopírovat', 'chattie-for-woocommerce' ); ?>">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <rect x="9" y="9" width="13" height="13" rx="2" ry="2"/>
                                            <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Card: Nápověda -->
                        <div class="chattie-card">
                            <div class="chattie-card-header">
                                <div class="chattie-card-icon">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <circle cx="12" cy="12" r="10"/>
                                        <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/>
                                        <line x1="12" y1="17" x2="12.01" y2="17"/>
                                    </svg>
                                </div>
                                <h2><?php esc_html_e( 'Jak to funguje', 'chattie-for-woocommerce' ); ?></h2>
                            </div>

                            <div class="chattie-card-body">
                                <div class="chattie-feature-list">
                                    <div class="chattie-feature">
                                        <div class="chattie-feature-icon">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                                            </svg>
                                        </div>
                                        <div>
                                            <strong><?php esc_html_e( 'AI chat widget', 'chattie-for-woocommerce' ); ?></strong>
                                            <p><?php esc_html_e( 'Plugin automaticky vloží Chattie chat widget na všechny stránky vašeho e-shopu.', 'chattie-for-woocommerce' ); ?></p>
                                        </div>
                                    </div>
                                    <div class="chattie-feature">
                                        <div class="chattie-feature-icon">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/>
                                                <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
                                            </svg>
                                        </div>
                                        <div>
                                            <strong><?php esc_html_e( 'Přidání do košíku', 'chattie-for-woocommerce' ); ?></strong>
                                            <p><?php esc_html_e( 'AI asistent může přidat produkty do košíku přímo z chatu pomocí WooCommerce Store API.', 'chattie-for-woocommerce' ); ?></p>
                                        </div>
                                    </div>
                                    <div class="chattie-feature">
                                        <div class="chattie-feature-icon">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                                                <circle cx="12" cy="7" r="4"/>
                                            </svg>
                                        </div>
                                        <div>
                                            <strong><?php esc_html_e( 'Identifikace zákazníka', 'chattie-for-woocommerce' ); ?></strong>
                                            <p><?php esc_html_e( 'U přihlášených zákazníků plugin automaticky předá identitu AI asistentovi pro personalizované odpovědi.', 'chattie-for-woocommerce' ); ?></p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div><!-- .chattie-grid -->
                </form>
            </div><!-- .chattie-content -->

        </div><!-- .chattie-admin-wrap -->
        <?php
    }

    /**
     * SVG ikona pro menu (base64 encoded).
     */
    private function get_menu_icon_svg(): string {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="8" width="18" height="12" rx="2"/><circle cx="9" cy="14" r="0.5" stroke-width="2"/><circle cx="15" cy="14" r="0.5" stroke-width="2"/><path d="M12 2v4"/><circle cx="12" cy="2" r="1" stroke-width="2"/><path d="M3 14H1m22 0h-2"/></svg>';
        return 'data:image/svg+xml;base64,' . base64_encode( $svg );
    }

}
