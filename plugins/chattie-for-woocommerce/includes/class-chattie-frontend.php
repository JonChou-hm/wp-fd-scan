<?php
/**
 * Chattie Frontend – vkládání chat widgetu na e-shop.
 */

defined( 'ABSPATH' ) || exit;

class Chattie_Frontend {

    /** @var string Handle enqueue skriptu widgetu. */
    private const SCRIPT_HANDLE = 'chattie-widget';

    public function __construct() {
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_widget' ] );
        add_filter( 'script_loader_tag', [ $this, 'filter_widget_script_tag' ], 10, 2 );
    }

    /**
     * Registrace a enqueue widgetu (skript + inline konfigurace).
     */
    public function enqueue_widget(): void {
        $settings = $this->get_settings();

        // Bez public key widget neemitujeme.
        if ( empty( $settings['public_key'] ) ) {
            return;
        }

        $widget_url = $this->get_widget_url( $settings );

        wp_enqueue_script( self::SCRIPT_HANDLE, $widget_url, [], CHATTIE_WC_VERSION, true );

        $config   = $this->build_widget_config( $settings );
        $identity = $this->build_signed_identity( $settings );

        $inline = 'window.chattieConfig = ' . wp_json_encode( $config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . ';';

        if ( null !== $identity ) {
            $inline .= "\n" . 'window.chattieIdentity = ' . wp_json_encode( $identity, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . ';';
        }

        // WooCommerce Store API nonce pro přidávání do košíku z chatu.
        if ( function_exists( 'WC' ) ) {
            $inline .= "\n" . 'window.wc_store_nonce = ' . wp_json_encode( wp_create_nonce( 'wc_store_api' ) ) . ';';
        }

        wp_add_inline_script( self::SCRIPT_HANDLE, $inline, 'before' );
        wp_add_inline_script( self::SCRIPT_HANDLE, $this->get_init_script(), 'after' );
    }

    /**
     * Inicializační skript widgetu.
     *
     * Skript widgetu se načítá asynchronně, proto inicializaci navážeme na jeho
     * load event. Pokud se stihl načíst dřív (např. z cache), zavoláme ji rovnou.
     */
    private function get_init_script(): string {
        $script_id = self::SCRIPT_HANDLE . '-js';

        $lines = [
            '( function () {',
            '    function chattieInit() {',
            '        if ( window.ChattieWidget && window.chattieConfig ) {',
            '            window.ChattieWidget.init( window.chattieConfig );',
            "        } else if ( window.chattie && window.chattieConfig ) {",
            "            window.chattie( 'init', window.chattieConfig );",
            '        }',
            '        if ( window.ChattieWidget && window.chattieIdentity ) {',
            '            window.ChattieWidget.identify( window.chattieIdentity );',
            '        } else if ( window.chattie && window.chattieIdentity ) {',
            "            window.chattie( 'identify', window.chattieIdentity );",
            '        }',
            '    }',
            '    if ( window.ChattieWidget || window.chattie ) {',
            '        chattieInit();',
            '        return;',
            '    }',
            '    var script = document.getElementById( ' . wp_json_encode( $script_id ) . ' );',
            '    if ( script ) {',
            "        script.addEventListener( 'load', chattieInit );",
            '    } else {',
            "        window.addEventListener( 'load', chattieInit );",
            '    }',
            '} )();',
        ];

        return implode( "\n", $lines );
    }

    /**
     * Doplnění async/defer na script tag widgetu.
     */
    public function filter_widget_script_tag( string $tag, string $handle ): string {
        if ( self::SCRIPT_HANDLE !== $handle ) {
            return $tag;
        }

        return str_replace( ' src=', ' async defer src=', $tag );
    }

    /**
     * Sestavení konfiguračního objektu pro widget.
     */
    private function build_widget_config( array $settings ): array {
        $config = [
            'publicKey' => $settings['public_key'],
        ];

        // API URL – widget ji může potřebovat pro načtení své konfigurace.
        $api_url = $this->get_api_url( $settings );
        if ( ! empty( $api_url ) ) {
            $config['apiUrl'] = $api_url;
        }

        // Identita zákazníka (pokud je přihlášen).
        $customer = $this->get_customer_identity();
        if ( null !== $customer ) {
            $config['customer'] = $customer;
        }

        /**
         * Filtr pro úpravu konfigurace widgetu.
         *
         * @param array $config  Konfigurace předávaná widgetu.
         * @param array $settings Nastavení pluginu.
         */
        return apply_filters( 'chattie_wc_widget_config', $config, $settings );
    }

    /**
     * Sestavení podepsané identity zákazníka pro ChattieWidget.identify().
     *
     * Vrací null, pokud zákazník není přihlášen, nemá e-mail, nebo není
     * nastaven Signing Secret (bez něj nelze identitu ověřit na backendu).
     */
    private function build_signed_identity( array $settings ): ?array {
        $customer = $this->get_customer_identity();

        if ( null === $customer || empty( $customer['email'] ) ) {
            return null;
        }

        $signing_secret = $this->get_signing_secret( $settings );

        if ( empty( $signing_secret ) ) {
            return null;
        }

        // Normalizace e-mailu (jednou) – stejná hodnota se použije pro hash i pole "email".
        $email = strtolower( trim( $customer['email'] ) );

        if ( '' === $email ) {
            return null;
        }

        $identity = [
            'email'     => $email,
            'emailHash' => hash_hmac( 'sha256', $email, $signing_secret ),
        ];

        if ( ! empty( $customer['firstName'] ) ) {
            $identity['firstName'] = $customer['firstName'];
        }
        if ( ! empty( $customer['lastName'] ) ) {
            $identity['lastName'] = $customer['lastName'];
        }

        return $identity;
    }

    /**
     * Detekce přihlášeného zákazníka.
     *
     * Vrací pole s informacemi o zákazníkovi, nebo null.
     */
    private function get_customer_identity(): ?array {
        if ( ! is_user_logged_in() ) {
            return null;
        }

        $user = wp_get_current_user();

        if ( ! $user || ! $user->exists() ) {
            return null;
        }

        $customer = [
            'email' => $user->user_email,
        ];

        // WooCommerce billing jméno, pokud existuje.
        $first_name = get_user_meta( $user->ID, 'billing_first_name', true );
        $last_name  = get_user_meta( $user->ID, 'billing_last_name', true );

        // Fallback na WP display name.
        if ( empty( $first_name ) ) {
            $first_name = $user->first_name;
        }
        if ( empty( $last_name ) ) {
            $last_name = $user->last_name;
        }

        if ( ! empty( $first_name ) ) {
            $customer['firstName'] = $first_name;
        }
        if ( ! empty( $last_name ) ) {
            $customer['lastName'] = $last_name;
        }

        $phone = get_user_meta( $user->ID, 'billing_phone', true );
        if ( ! empty( $phone ) ) {
            $customer['phone'] = $phone;
        }

        /**
         * Filtr pro úpravu identity zákazníka předávané widgetu.
         *
         * @param array    $customer Zákaznická data.
         * @param \WP_User $user     WordPress uživatel.
         */
        return apply_filters( 'chattie_wc_customer_identity', $customer, $user );
    }

    /**
     * Získání nastavení.
     */
    private function get_settings(): array {
        // Pokud je admin třída dostupná, využijeme její metodu.
        if ( class_exists( 'Chattie_Admin' ) ) {
            return Chattie_Admin::get_settings();
        }

        // Fallback.
        $defaults = [
            'public_key'        => '',
            'signing_secret'    => '',
            'custom_widget_url' => '',
            'custom_api_url'    => '',
        ];

        return wp_parse_args( get_option( 'chattie_wc_settings', $defaults ), $defaults );
    }

    /**
     * Widget script URL.
     */
    private function get_widget_url( array $settings ): string {
        if ( class_exists( 'Chattie_Admin' ) ) {
            return Chattie_Admin::get_widget_url();
        }

        $env_urls = [
            'production' => 'https://app.chattie.cz/widget/chattie-widget.js',
            'stage'      => 'https://stage.chattie.cz/widget/chattie-widget.js',
        ];

        if ( 'custom' === CHATTIE_WC_ENV && ! empty( $settings['custom_widget_url'] ) ) {
            return $settings['custom_widget_url'];
        }

        return $env_urls[ CHATTIE_WC_ENV ] ?? $env_urls['production'];
    }

    /**
     * API URL.
     */
    private function get_api_url( array $settings ): string {
        if ( class_exists( 'Chattie_Admin' ) ) {
            return Chattie_Admin::get_api_url();
        }

        $env_urls = [
            'production' => 'https://api.chattie.cz',
            'stage'      => 'https://api.stage.chattie.cz',
        ];

        if ( 'custom' === CHATTIE_WC_ENV && ! empty( $settings['custom_api_url'] ) ) {
            return $settings['custom_api_url'];
        }

        return $env_urls[ CHATTIE_WC_ENV ] ?? $env_urls['production'];
    }

    /**
     * Signing Secret pro HMAC podpis identity zákazníka.
     */
    private function get_signing_secret( array $settings ): string {
        if ( class_exists( 'Chattie_Admin' ) ) {
            return Chattie_Admin::get_signing_secret();
        }

        return $settings['signing_secret'] ?? '';
    }
}
