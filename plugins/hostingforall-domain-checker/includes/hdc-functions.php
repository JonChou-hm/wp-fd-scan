<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Helper function to get a specific setting from the plugin options.
 */

/**
 * Get current language code in a translation-plugin-agnostic way.
 * Returns a short code like 'en' or 'nl'. Falls back to WordPress locale.
 */
function hfadc_get_current_language_code() {
    // WPML
    if ( function_exists( 'apply_filters' ) ) {
        $wpml_lang = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML core hook.
        if ( is_string( $wpml_lang ) && $wpml_lang !== '' ) {
            return strtolower( $wpml_lang );
        }
    }
    if ( defined( 'ICL_LANGUAGE_CODE' ) && ICL_LANGUAGE_CODE ) {
        return strtolower( ICL_LANGUAGE_CODE );
    }

    // Polylang
    if ( function_exists( 'pll_current_language' ) ) {
        $pll_lang = pll_current_language();
        if ( is_string( $pll_lang ) && $pll_lang !== '' ) {
            return strtolower( $pll_lang );
        }
    }

    // Fallback: WP locale -> language part
    $locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
    if ( is_string( $locale ) && $locale !== '' ) {
        $parts = explode( '_', $locale );
        return strtolower( $parts[0] );
    }

    return 'en';
}


function hfadc_get_option( $key, $default = '' ) {
    // 1) Per-language overrides from the Translations tab.
    $language = hfadc_get_current_language_code();
    $translations = get_option( 'hfadc_translations', [] );
    if ( ! is_array( $translations ) ) {
        $translations = [];
    }

    if ( is_array( $translations ) && isset( $translations[ $language ] ) && is_array( $translations[ $language ] ) ) {
        if ( array_key_exists( $key, $translations[ $language ] ) && $translations[ $language ][ $key ] !== '' ) {
            return $translations[ $language ][ $key ];
        }
    }

    // 2) Global (default) settings.
    $options = get_option( 'hfadc_settings', [] );
    if ( ! is_array( $options ) ) {
        $options = [];
    }
    if ( isset( $options[ $key ] ) && $options[ $key ] !== '' ) {
        return $options[ $key ];
    }

    // 3) Backwards compatibility: old EN override keys (pre-Translations tab).
    $language_overridable_keys = [
        'placeholder_text',
        'button_text',
        'text_available',
        'text_unavailable',
        'text_order_button',
        'text_tld_not_supported',
    ];

    if ( $language === 'en' && in_array( $key, $language_overridable_keys, true ) && is_array( $options ) ) {
        $en_key = $key . '_en';
        if ( isset( $options[ $en_key ] ) && $options[ $en_key ] !== '' ) {
            return $options[ $en_key ];
        }
    }

    return $default;
}

if ( ! function_exists( 'hfadc_get_pro_product_url' ) ) {
    function hfadc_get_pro_product_url() {
        $locale = function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale();
        $locale = is_string( $locale ) ? $locale : '';

        $is_dutch_backend = in_array( $locale, [ 'nl_NL', 'nl_BE' ], true );

        $url = $is_dutch_backend
            ? 'https://dev.hostingforall.nl/product/hostingforall-domain-checker/'
            : 'https://dev.hostingforall.nl/en/product/hostingforall-domain-checker-pro/';

        return (string) apply_filters( 'hfadc_pro_product_url', $url, $locale );
    }
}

if ( ! function_exists( 'hfadc_get_request_value' ) ) {
    function hfadc_is_allowed_request_key( $key ) {
        if ( ! is_string( $key ) || '' === $key ) {
            return false;
        }

        $allowed_keys = [
            'hfadc_multi_nonce',
            'add-to-cart',
            'add-to-cart-multi',
            'domain_name',
            'product_id',
        ];

        if ( in_array( $key, $allowed_keys, true ) ) {
            return true;
        }

        return 0 === strpos( $key, 'hfadc_domain_name_for_product_' );
    }

    function hfadc_get_request_value( $key ) {
        $key = (string) $key;
        if ( '' === $key ) {
            return null;
        }

        if ( ! hfadc_is_allowed_request_key( $key ) ) {
            return null;
        }

        if ( 'hfadc_multi_nonce' === $key ) {
            $has_nonce = filter_input( INPUT_POST, 'hfadc_multi_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
            if ( null === $has_nonce || false === $has_nonce || '' === $has_nonce ) {
                $has_nonce = filter_input( INPUT_GET, 'hfadc_multi_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
            }
            if ( null === $has_nonce || false === $has_nonce || '' === $has_nonce ) {
                return null;
            }

            check_admin_referer( 'hfadc_multi_add_to_cart', 'hfadc_multi_nonce' );

            $nonce_value = filter_input( INPUT_POST, 'hfadc_multi_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
            if ( null === $nonce_value || false === $nonce_value ) {
                $nonce_value = filter_input( INPUT_GET, 'hfadc_multi_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
            }

            return is_string( $nonce_value ) ? sanitize_text_field( wp_unslash( $nonce_value ) ) : null;
        }

        $has_nonce = filter_input( INPUT_POST, 'hfadc_multi_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
        if ( null === $has_nonce || false === $has_nonce || '' === $has_nonce ) {
            $has_nonce = filter_input( INPUT_GET, 'hfadc_multi_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
        }
        if ( null === $has_nonce || false === $has_nonce || '' === $has_nonce ) {
            return null;
        }

        check_admin_referer( 'hfadc_multi_add_to_cart', 'hfadc_multi_nonce' );

        $value = filter_input( INPUT_POST, $key, FILTER_SANITIZE_FULL_SPECIAL_CHARS );
        if ( null === $value || false === $value ) {
            $value = filter_input( INPUT_GET, $key, FILTER_SANITIZE_FULL_SPECIAL_CHARS );
        }

        return is_string( $value ) ? wp_unslash( $value ) : null;
    }
}

/**
 * Renders the [hfadc_chosen_domain] shortcode.
 */
if ( ! function_exists( 'hfadc_render_chosen_domain_shortcode' ) ) {
    function hfadc_render_chosen_domain_shortcode() {
        $domain_name_raw = filter_input( INPUT_GET, 'domain_name', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
        if ( is_string( $domain_name_raw ) && '' !== $domain_name_raw ) {
            $domain_name = sanitize_text_field( wp_unslash( $domain_name_raw ) );
            return '<span class="hdc-chosen-domain-display">' . esc_html( $domain_name ) . '</span>';
        }
        return '';
    }
    add_shortcode( 'hfadc_chosen_domain', 'hfadc_render_chosen_domain_shortcode' );
}

/**
 * Removes all WooCommerce notices on the hosting choice page.
 */
if ( ! function_exists( 'hfadc_clear_notices_on_hosting_page' ) ) {
    function hfadc_clear_notices_on_hosting_page() {
        $hosting_page_id = hfadc_get_option( 'hosting_choice_page_id' );
        $hosting_page_id_i18n = function_exists('hfadc_translate_post_id') ? hfadc_translate_post_id( $hosting_page_id, 'page' ) : $hosting_page_id;
        $domain_name_raw = filter_input( INPUT_GET, 'domain_name', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
        if ( is_page( $hosting_page_id_i18n ) && is_string( $domain_name_raw ) && '' !== $domain_name_raw ) {
            if ( function_exists( 'wc_clear_notices' ) ) {
                wc_clear_notices();
            }
        }
    }
    add_action( 'template_redirect', 'hfadc_clear_notices_on_hosting_page' );
}

/**
 * Enqueues the frontend JavaScript and passes necessary data.
 */
if ( ! function_exists( 'hfadc_enqueue_hosting_page_scripts' ) ) {
    function hfadc_enqueue_hosting_page_scripts() {
        $hosting_page_id = hfadc_get_option( 'hosting_choice_page_id' );
        $hosting_page_id_i18n = function_exists('hfadc_translate_post_id') ? hfadc_translate_post_id( $hosting_page_id, 'page' ) : $hosting_page_id;
        $domain_name_raw = filter_input( INPUT_GET, 'domain_name', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
        $product_id_raw  = filter_input( INPUT_GET, 'product_id', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
        if ( is_page( $hosting_page_id_i18n ) && is_string( $domain_name_raw ) && '' !== $domain_name_raw && is_string( $product_id_raw ) && '' !== $product_id_raw ) {
            wp_enqueue_script(
                'hfadc-frontend-script',
                HFADC_PLUGIN_URL . 'assets/js/hdc-frontend-script.js',
                [ 'jquery' ],
                HFADC_VERSION,
                true
            );
            wp_localize_script(
                'hfadc-frontend-script',
                'hfadc_params',
                [
                    'domain_name'       => sanitize_text_field( wp_unslash( $domain_name_raw ) ),
                    'domain_product_id' => function_exists('hfadc_translate_post_id') ? hfadc_translate_post_id( absint( wp_unslash( $product_id_raw ) ), 'product' ) : absint( wp_unslash( $product_id_raw ) ),
                    'cart_url'          => wc_get_cart_url(),
                    'hfadc_multi_nonce'   => wp_create_nonce( 'hfadc_multi_add_to_cart' ),
                ]
            );
        }
    }
    add_action( 'wp_enqueue_scripts', 'hfadc_enqueue_hosting_page_scripts' );
}

// --- START DEFINITIVE FIX FOR MEMORY ERROR ---

/**
 * Function 1: Adds the domain product to the cart.
 * This function is called at a safe moment to prevent the infinite loop.
 */
if ( ! function_exists( 'hfadc_handle_multi_add_to_cart' ) ) {
    function hfadc_handle_multi_add_to_cart() {
        // Use a static variable to ensure this only runs once per request.
        static $is_domain_added = false;

        $add_to_cart_multi = hfadc_get_request_value( 'add-to-cart-multi' );

        if ( ! $is_domain_added && is_string( $add_to_cart_multi ) && '' !== $add_to_cart_multi ) {
            $is_domain_added = true; // Mark as executed

            $nonce_value = hfadc_get_request_value( 'hfadc_multi_nonce' );
            $nonce_value = is_string( $nonce_value ) ? sanitize_text_field( $nonce_value ) : '';
            if ( empty( $nonce_value ) || ! wp_verify_nonce( $nonce_value, 'hfadc_multi_add_to_cart' ) ) {
                return;
            }
            
            // Add hosting product first (if present in URL)
            $hosting_product_id = absint( hfadc_get_request_value( 'add-to-cart' ) ?? 0 );
            
            // Add the domain product
            $domain_product_id = absint( $add_to_cart_multi );
            if ( $domain_product_id > 0 ) {
                // Add the domain name as custom data to this specific product.
                $domain_data = [];
                $param_key = 'hfadc_domain_name_for_product_' . $domain_product_id;
                $domain_name_for_product = hfadc_get_request_value( $param_key );
                if ( is_string( $domain_name_for_product ) && '' !== $domain_name_for_product ) {
                    $domain_data['hfadc_domain_name'] = sanitize_text_field( $domain_name_for_product );
                }
                
                // Add hosting product if present (before WooCommerce can add it and cause duplicates)
                if ( $hosting_product_id > 0 ) {
                    // Check if this hosting product is already in cart to prevent duplicates
                    $found_in_cart = false;
                    foreach ( WC()->cart->get_cart() as $cart_item ) {
                        if ( absint( $cart_item['product_id'] ) === $hosting_product_id ) {
                            $found_in_cart = true;
                            break;
                        }
                    }
                    if ( ! $found_in_cart ) {
                        WC()->cart->add_to_cart( $hosting_product_id, 1 );
                    }
                }
                
                // Add the domain product to the cart.
                WC()->cart->add_to_cart( $domain_product_id, 1, 0, [], $domain_data );
                
                // Redirect based on backend setting (cart or checkout).
                if ( ! wp_doing_ajax() ) {
                    $redirect_url = wc_get_cart_url();

                    $settings = get_option( 'hfadc_settings', [] );
                    $target = ! empty( $settings['custom_pricing_target'] ) ? sanitize_key( $settings['custom_pricing_target'] ) : 'cart';
                    if ( $target === 'checkout' && function_exists( 'wc_get_checkout_url' ) ) {
                        $redirect_url = wc_get_checkout_url();
                    }
                    
                    wp_safe_redirect( $redirect_url );
                    exit;
                }
            }
        }
    }
    // Hook into an early, safe action.
    add_action( 'wp_loaded', 'hfadc_handle_multi_add_to_cart' );
}

/**
 * Function 2: Adds the domain name to the hosting product.
 * This function now only performs its single, simple task and no longer causes a loop.
 */
if ( ! function_exists( 'hfadc_handle_cart_item_data' ) ) {
    function hfadc_handle_cart_item_data( $cart_item_data, $product_id, $variation_id ) {
        $nonce_value = hfadc_get_request_value( 'hfadc_multi_nonce' );
        $nonce_value = is_string( $nonce_value ) ? sanitize_text_field( $nonce_value ) : '';
        $has_valid_nonce = ! empty( $nonce_value ) && wp_verify_nonce( $nonce_value, 'hfadc_multi_add_to_cart' );

        $param_key = 'hfadc_domain_name_for_product_' . $product_id;
        $domain_name_for_product = hfadc_get_request_value( $param_key );
        if ( $has_valid_nonce && is_string( $domain_name_for_product ) && '' !== $domain_name_for_product ) {
            $cart_item_data['hfadc_domain_name'] = sanitize_text_field( $domain_name_for_product );
        } else {
            $domain_name_raw = hfadc_get_request_value( 'domain_name' );
            $domain_name = is_string( $domain_name_raw ) ? sanitize_text_field( $domain_name_raw ) : '';
            if ( '' !== $domain_name && strpos( $domain_name, '.' ) !== false ) {
                $cart_item_data['hfadc_domain_name'] = $domain_name;
            }
        }
        return $cart_item_data;
    }
    add_filter( 'woocommerce_add_cart_item_data', 'hfadc_handle_cart_item_data', 10, 3 );
}

/**
 * Fallback: ensure domain name is present on the just-added cart item.
 */
if ( ! function_exists( 'hfadc_backfill_domain_name_on_add_to_cart' ) ) {
    function hfadc_backfill_domain_name_on_add_to_cart( $cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data ) {
        if ( empty( $cart_item_key ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
            return;
        }

        if ( ! empty( WC()->cart->cart_contents[ $cart_item_key ]['hfadc_domain_name'] ) ) {
            return;
        }

        $domain_name = '';
        $param_key = 'hfadc_domain_name_for_product_' . absint( $product_id );
        $domain_name_for_product = hfadc_get_request_value( $param_key );
        $domain_name_raw = hfadc_get_request_value( 'domain_name' );

        if ( is_string( $domain_name_for_product ) && '' !== $domain_name_for_product ) {
            $domain_name = sanitize_text_field( $domain_name_for_product );
        } elseif ( is_string( $domain_name_raw ) && '' !== $domain_name_raw ) {
            $domain_name = sanitize_text_field( $domain_name_raw );
        }

        if ( '' === $domain_name || strpos( $domain_name, '.' ) === false ) {
            return;
        }

        WC()->cart->cart_contents[ $cart_item_key ]['hfadc_domain_name'] = $domain_name;
        WC()->cart->set_session();
    }
    add_action( 'woocommerce_add_to_cart', 'hfadc_backfill_domain_name_on_add_to_cart', 10, 6 );
}

// --- END DEFINITIVE FIX ---

/**
 * Shows the chosen domain name under the product in the cart.
 */
if ( ! function_exists( 'hfadc_display_domain_in_cart' ) ) {
    function hfadc_display_domain_in_cart( $item_data, $cart_item ) {
        if ( isset( $cart_item['hfadc_domain_name'] ) ) {
            $item_data[] = [
                'key'     => __( 'Domain Name', 'hostingforall-domain-checker' ),
                'value'   => esc_html( $cart_item['hfadc_domain_name'] ),
                'display' => '',
            ];
        }
        return $item_data;
    }
    add_filter( 'woocommerce_get_item_data', 'hfadc_display_domain_in_cart', 10, 2 );
}

/**
 * Fallback visibility: append chosen domain below product title in cart/checkout.
 */
if ( ! function_exists( 'hfadc_append_domain_to_cart_item_name' ) ) {
    function hfadc_append_domain_to_cart_item_name( $product_name, $cart_item, $cart_item_key ) {
        if ( empty( $cart_item['hfadc_domain_name'] ) ) {
            return $product_name;
        }

        $domain = esc_html( $cart_item['hfadc_domain_name'] );
        $label  = esc_html__( 'Domain Name', 'hostingforall-domain-checker' );

        return $product_name . '<br><small class="hdc-domain-inline"><strong>' . $label . ':</strong> ' . $domain . '</small>';
    }
    add_filter( 'woocommerce_cart_item_name', 'hfadc_append_domain_to_cart_item_name', 10, 3 );
}

/**
 * Saves the domain name to the order metadata.
 */
if ( ! function_exists( 'hfadc_add_domain_to_order_meta' ) ) {
    function hfadc_add_domain_to_order_meta( $item, $cart_item_key, $values, $order ) {
        if ( isset( $values['hfadc_domain_name'] ) ) {
            $item->add_meta_data( __( 'Domain Name', 'hostingforall-domain-checker' ), $values['hfadc_domain_name'] );
        }
    }
    add_action( 'woocommerce_checkout_create_order_line_item', 'hfadc_add_domain_to_order_meta', 10, 4 );
}

if ( ! function_exists( 'hfadc_modify_product_image_link' ) ) {
    function hfadc_modify_product_image_link( $link, $product ) {
        // Get the ID of the configured hosting choice page
        $hosting_page_id = hfadc_get_option( 'hosting_choice_page_id' );
        $hosting_page_id_i18n = function_exists('hfadc_translate_post_id') ? hfadc_translate_post_id( $hosting_page_id, 'page' ) : $hosting_page_id;

        if ( ! is_page( $hosting_page_id_i18n ) ) {
            return $link;
        }

        $nonce = hfadc_get_request_value( 'hfadc_multi_nonce' );
        $nonce = is_string( $nonce ) ? sanitize_text_field( $nonce ) : '';
        $has_valid_nonce = '' !== $nonce && wp_verify_nonce( $nonce, 'hfadc_multi_add_to_cart' );

        if ( ! $has_valid_nonce ) {
            return $link;
        }

        $domain_name_raw = hfadc_get_request_value( 'domain_name' );
        $product_id_raw  = hfadc_get_request_value( 'product_id' );

        // Check if we are currently on the hosting choice page and if the necessary domain parameters are present in the URL
        if ( is_string( $domain_name_raw ) && '' !== $domain_name_raw && is_string( $product_id_raw ) && '' !== $product_id_raw ) {
            $domain_name = sanitize_text_field( $domain_name_raw );
            $domain_product_id = function_exists('hfadc_translate_post_id') ? hfadc_translate_post_id( absint( $product_id_raw ), 'product' ) : absint( $product_id_raw );
            $hosting_product_id = $product->get_id(); // Get the ID of the current hosting product

            // Ensure both product IDs are valid
            if ( $hosting_product_id > 0 && $domain_product_id > 0 ) {
                // Get the WooCommerce cart URL
                $cart_url = function_exists('wc_get_cart_url') ? wc_get_cart_url() : '';
                if ( empty($cart_url) ) {
                    return $link; // Cannot proceed without cart URL
                }

                // Construct the parameter key for the domain name, matching the AJAX and function logic
                $param_key = 'hfadc_domain_name_for_product_' . $domain_product_id;

                // Build the new URL, including all necessary parameters for both products to be added
                $new_link = add_query_arg( [
                    'add-to-cart'          => $hosting_product_id, // Add the hosting product
                    'add-to-cart-multi'    => $domain_product_id,  // Add the domain product
                    $param_key             => $domain_name,        // Pass the chosen domain name
                    'hfadc_multi_nonce'      => wp_create_nonce( 'hfadc_multi_add_to_cart' ),
                ], $cart_url );

                return $new_link; // Return the modified link
            }
        }
        return $link; // Return the original link if conditions are not met
    }
    // Hook this function to the woocommerce_loop_product_link filter
    add_filter( 'woocommerce_loop_product_link', 'hfadc_modify_product_image_link', 10, 2 );
}

/**
 * Translate a post/product ID for WPML/Polylang (optional dependencies).
 *
 * @param int    $post_id Original ID.
 * @param string $type    Object type: 'page', 'post', 'product', etc.
 * @return int Translated ID when available, otherwise original.
 */
function hfadc_translate_post_id( $post_id, $type = 'post' ) {
    $post_id = absint( $post_id );
    if ( $post_id <= 0 ) {
        return 0;
    }

    // WPML
    if ( has_filter( 'wpml_object_id' ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML core hook.
        $translated = apply_filters( 'wpml_object_id', $post_id, $type, true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML core hook.
        if ( ! empty( $translated ) ) {
            return absint( $translated );
        }
    }

    // Polylang
    if ( function_exists( 'pll_get_post' ) ) {
        $translated = pll_get_post( $post_id );
        if ( ! empty( $translated ) ) {
            return absint( $translated );
        }
    }

    return $post_id;
}

/**
 * Register and translate a single string for WPML/Polylang (optional dependencies).
 *
 * @param string $value Default/current value.
 * @param string $name  String name (unique within domain).
 * @return string Translated value when available.
 */
function hfadc_translate_string( $value, $name ) {
    $value = (string) $value;
    $name  = (string) $name;

    // WPML
    if ( function_exists( 'do_action' ) && function_exists( 'apply_filters' ) ) {
        // Register (safe even if WPML not present).
        do_action( 'wpml_register_single_string', 'hostingforall-domain-checker', $name, $value ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML core hook.
        $translated = apply_filters( 'wpml_translate_single_string', $value, 'hostingforall-domain-checker', $name ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML core hook.
        if ( is_string( $translated ) && $translated !== '' ) {
            return $translated;
        }
    }

    // Polylang
    if ( function_exists( 'pll_register_string' ) && function_exists( 'pll__' ) ) {
        pll_register_string( $name, $value, 'hostingforall-domain-checker' );
        $translated = pll__( $value );
        if ( is_string( $translated ) && $translated !== '' ) {
            return $translated;
        }
    }

    return $value;
}
