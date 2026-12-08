<?php
/**
 * Front-end: detects context (language, currency, user role) and injects the
 * OliSearch widget configuration + SDK script.
 *
 * Equivalent to hookDisplayHeader / hookDisplayFooter in the PrestaShop module.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Olisearch_Front {

    public function __construct() {
        add_action( 'wp_enqueue_scripts', [ $this, 'inject_widget' ] );
        add_action( 'wp_footer',          [ $this, 'inject_footer_container' ] );
    }

    // -------------------------------------------------------------------------
    // Detect context and inject config + SDK
    // -------------------------------------------------------------------------

    public function inject_widget(): void {
        // Only on the frontend (not in admin)
        if ( is_admin() ) {
            return;
        }

        $iso_lang  = $this->get_current_language();
        $currency  = $this->get_current_currency();
        $user_role = $this->get_current_user_role();

        $engine = Olisearch_Engine::find_for_context( $iso_lang, $currency, $user_role );
        // No Client ID: engine created by "Conectar con OliSearch" and not connected yet
        if ( ! $engine || $engine->clientid === '' ) {
            return;
        }

        // Resolve logo URL
        $logo = $engine->get_logo_url();

        // CSS selector fallback
        $selector = $engine->pointers ?: '.woocommerce-product-search input[type="search"]';

        $primary_color = $engine->primaryColor ?: '#1d1d1d';

        $currency_symbol = Olisearch_Tools::get_currency_symbol( $engine->currency );

        // Build config array (will be JSON-encoded inline).
        // The appearance goes in "defaults": the widget applies the appearance set in the
        // OliSearch panel (Apariencia) on top of it. Top-level keys added through the
        // filter below still win over the panel.
        $config = [
            'apiUrl'   => trailingslashit( $engine->url ),
            'apiKey'   => $engine->clientid,
            'locale'   => $iso_lang,
            'currency' => $currency_symbol,
            'defaults' => [
                'selector'          => $selector,
                'logo'              => $logo,
                'logoText'          => get_bloginfo( 'name' ) ?: 'OliSearch',
                'primaryColor'      => $primary_color,
                'showFilters'       => true,
                'showStock'         => (bool) $engine->showStock,
                'showPrice'         => (bool) $engine->show_prices,
                'showDiscountBadge' => (bool) $engine->showDiscountBadge,
            ],
        ];

        // Allow themes / plugins to override config
        $config = apply_filters( 'olisearch_widget_config', $config, $engine );

        // Encode safely for inline output: escape <, > and & so the value can never
        // break out of the inline script.
        $json = wp_json_encode( $config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP );

        // SDK loaded asynchronously in <head>, with the config printed right before it
        wp_enqueue_script(
            'olisearch-sdk',
            'https://cdn.olisearch.com/v5/script.js',
            [],
            OLISEARCH_VERSION,
            [ 'in_footer' => false, 'strategy' => 'async' ]
        );
        wp_add_inline_script( 'olisearch-sdk', 'window.__oliSearchConfig = ' . $json . ';', 'before' );
    }

    public function inject_footer_container(): void {
        if ( is_admin() ) {
            return;
        }
        echo '<div id="olesearchadvance-push"></div>' . PHP_EOL;
    }

    // -------------------------------------------------------------------------
    // Context detection helpers
    // -------------------------------------------------------------------------

    /**
     * Returns the current language ISO code.
     * Supports WPML, Polylang, and falls back to WordPress locale.
     */
    private function get_current_language(): string {
        // WPML
        if ( defined( 'ICL_LANGUAGE_CODE' ) ) {
            return ICL_LANGUAGE_CODE;
        }
        // Polylang
        if ( function_exists( 'pll_current_language' ) ) {
            return pll_current_language( 'slug' ) ?: 'es';
        }
        // WordPress locale → derive ISO 639-1 (e.g. "es_ES" → "es")
        $locale = get_locale();
        return substr( $locale, 0, 2 );
    }

    /**
     * Returns the current WooCommerce currency ISO code.
     */
    private function get_current_currency(): string {
        if ( function_exists( 'get_woocommerce_currency' ) ) {
            return get_woocommerce_currency();
        }
        return 'EUR';
    }

    /**
     * Returns the primary role of the current logged-in user, or '' for guests.
     */
    private function get_current_user_role(): string {
        if ( ! is_user_logged_in() ) {
            return '';
        }
        $user = wp_get_current_user();
        return ! empty( $user->roles ) ? $user->roles[0] : '';
    }
}
