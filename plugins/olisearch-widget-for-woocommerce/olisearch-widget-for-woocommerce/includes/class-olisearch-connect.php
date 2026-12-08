<?php
/**
 * "Conectar con OliSearch": prepares the shop engines (one per language and currency),
 * sends them to the OliSearch panel, where the merchant logs in and picks the ones to
 * create, and on the way back redeems the one-time code for the API URL and the Client ID
 * of each engine.
 *
 * Panel side of the flow: docs/prestashop.md (section WooCommerce) in the panel repo.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Olisearch_Connect {

    const DEFAULT_PANEL_URL = 'https://panel.olisearch.com';

    const OPTION_PANEL_URL = 'olisearch_panel_url';
    const OPTION_STATE     = 'olisearch_connect_state';
    const OPTION_CREATED   = 'olisearch_connect_created';
    const RETURN_NONCE     = 'olisearch_connect_return';

    public static function panel_url(): string {
        $url = (string) get_option( self::OPTION_PANEL_URL, '' );

        return untrailingslashit( $url !== '' ? $url : self::DEFAULT_PANEL_URL );
    }

    /** Saves the panel URL (Advanced). Anything that is not an http(s) URL resets it. */
    public static function set_panel_url( string $url ): string {
        $url = untrailingslashit( esc_url_raw( trim( $url ), [ 'http', 'https' ] ) );
        update_option( self::OPTION_PANEL_URL, $url !== '' ? $url : self::DEFAULT_PANEL_URL, false );

        return self::panel_url();
    }

    /**
     * Plugin page. With $nonce, the URL the panel sends the browser back to with the code
     * (the nonce is checked on the way back).
     */
    public static function return_url( bool $nonce = false ): string {
        $url = admin_url( 'admin.php?page=' . Olisearch_Admin::MENU_SLUG );

        return $nonce ? add_query_arg( '_wpnonce', wp_create_nonce( self::RETURN_NONCE ), $url ) : $url;
    }

    /**
     * Shop currencies: the WooCommerce currency. Multi-currency plugins can add theirs with
     * the "olisearch_connect_currencies" filter.
     */
    public static function currencies(): array {
        $currencies = function_exists( 'get_woocommerce_currency' ) ? [ get_woocommerce_currency() ] : [ 'EUR' ];
        $currencies = (array) apply_filters( 'olisearch_connect_currencies', $currencies );

        return array_values( array_unique( array_filter( array_map( 'strtoupper', array_map( 'strval', $currencies ) ) ) ) );
    }

    /**
     * One engine per language and currency for all users: reuses the existing ones and
     * creates, without Client ID, the missing ones.
     *
     * @return array [['key', 'language', 'currency', 'feed_url'], ...]
     */
    public static function prepare_engines( string $panel_url ): array {
        $engines = [];
        $created = [];

        foreach ( array_keys( Olisearch_Tools::get_languages() ) as $iso_lang ) {
            // The panel only accepts ISO codes such as "es" or "pt-br"
            if ( ! preg_match( '/^[a-z]{2}([-_][a-z]{2})?$/i', (string) $iso_lang ) ) {
                continue;
            }

            foreach ( self::currencies() as $currency ) {
                $engine = Olisearch_Engine::find_exact( (string) $iso_lang, $currency, '' );

                // Engines from old versions may have no feed token yet: save() creates it
                if ( $engine && $engine->feed_token === '' ) {
                    $engine->save();
                }

                if ( ! $engine ) {
                    $engine = self::new_engine( (string) $iso_lang, $currency, $panel_url );
                    if ( ! $engine ) {
                        continue;
                    }
                    $created[] = $engine->id;
                }

                $engines[] = [
                    'key'      => $engine->id,
                    'language' => (string) $iso_lang,
                    'currency' => $currency,
                    'feed_url' => $engine->get_feed_url(),
                ];
            }
        }

        // The ones just created are deleted if the merchant does not pick them in the panel
        update_option( self::OPTION_CREATED, implode( ',', $created ), false );

        return $engines;
    }

    /** New engine with the recommended values, so the search works without more settings. */
    private static function new_engine( string $iso_lang, string $currency, string $panel_url ): ?Olisearch_Engine {
        $engine                 = new Olisearch_Engine();
        $engine->name           = 'OliSearch ' . strtoupper( $iso_lang ) . ' ' . $currency;
        $engine->url            = $panel_url;
        $engine->clientid       = '';
        $engine->iso_lang       = $iso_lang;
        $engine->currency       = $currency;
        $engine->user_role      = '';
        $engine->image_size     = 'woocommerce_thumbnail';
        $engine->prices_use_tax = get_option( 'woocommerce_tax_display_shop' ) === 'incl';
        $engine->show_prices    = true;
        $engine->showStock      = true;
        $engine->attributes_on  = true;

        return $engine->save() ? $engine : null;
    }

    public static function new_state(): string {
        $state = wp_generate_password( 32, false );
        update_option( self::OPTION_STATE, $state, false );

        return $state;
    }

    /**
     * Redeems the code for the panel engines and saves the API URL and Client ID in the
     * shop engines. Deletes the engines this connection created that were not picked.
     *
     * @return int|false number of connected engines, false if the exchange fails
     */
    public static function finish( string $code, string $state ) {
        $expected = (string) get_option( self::OPTION_STATE, '' );

        if ( $expected === '' || ! hash_equals( $expected, $state ) ) {
            return false;
        }

        // The state is used once
        update_option( self::OPTION_STATE, '', false );

        $response = wp_remote_post( self::panel_url() . '/api/woocommerce/exchange', [
            'timeout' => 20,
            'headers' => [ 'Accept' => 'application/json' ],
            'body'    => [ 'code' => $code, 'state' => $state ],
        ] );

        if ( is_wp_error( $response ) || (int) wp_remote_retrieve_response_code( $response ) !== 200 ) {
            return false;
        }

        $data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

        if ( ! is_array( $data ) || empty( $data['api_url'] ) || ! isset( $data['engines'] ) || ! is_array( $data['engines'] ) ) {
            return false;
        }

        $connected = [];

        foreach ( $data['engines'] as $item ) {
            $engine = Olisearch_Engine::find( (int) ( $item['key'] ?? 0 ) );

            if ( ! $engine || empty( $item['api_key'] ) ) {
                continue;
            }

            $engine->clientid = sanitize_text_field( (string) $item['api_key'] );
            $engine->url      = esc_url_raw( (string) $data['api_url'] );
            if ( $engine->save() ) {
                $connected[] = $engine->id;
            }
        }

        foreach ( array_filter( array_map( 'intval', explode( ',', (string) get_option( self::OPTION_CREATED, '' ) ) ) ) as $id ) {
            $engine = Olisearch_Engine::find( $id );
            if ( $engine && ! in_array( $engine->id, $connected, true ) && $engine->clientid === '' ) {
                Olisearch_Engine::delete( $engine->id );
            }
        }
        update_option( self::OPTION_CREATED, '', false );

        return count( $connected );
    }
}
