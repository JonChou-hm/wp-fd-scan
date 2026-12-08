<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class HFADC_Ajax {

    public function __construct() {
        add_action( 'wp_ajax_hfadc_check_domain', [ $this, 'handle_ajax_check_domain' ] );
        add_action( 'wp_ajax_nopriv_hfadc_check_domain', [ $this, 'handle_ajax_check_domain' ] );
    }

    public function handle_ajax_check_domain() {
        $nonce_raw = filter_input( INPUT_POST, 'nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
        $nonce     = is_string( $nonce_raw ) ? sanitize_text_field( wp_unslash( $nonce_raw ) ) : '';
        if ( '' === $nonce ) {
            wp_send_json_error( [ 'message' => __( 'Security error.', 'hostingforall-domain-checker' ) ] );
            return;
        }

        if ( ! wp_verify_nonce( $nonce, 'hfadc_check_domain_nonce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Security error.', 'hostingforall-domain-checker' ) ] );
            return;
        }

        if ( function_exists( 'hfadc_pro_handle_ajax_check_domain' ) ) {
            hfadc_pro_handle_ajax_check_domain();
            return;
        }

        $raw_domain = filter_input( INPUT_POST, 'domain', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
        $raw_domain = is_string( $raw_domain ) ? trim( wp_unslash( $raw_domain ) ) : '';

        if ( '' === $raw_domain ) {
            wp_send_json_error( [ 'message' => __( 'No domain name provided.', 'hostingforall-domain-checker' ) ] );
            return;
        }

        $domain_input = sanitize_text_field( $raw_domain );
        $results = $this->perform_domain_check( $domain_input );

        if ( is_wp_error( $results ) ) {
            wp_send_json_error( [ 'message' => $results->get_error_message() ] );
        } else {
            wp_send_json_success( $results );
        }
    }

    public function perform_domain_check( $domain_input ) {
        try {
            $domain_input = strtolower( $domain_input );
            $options = get_option( 'hfadc_settings', [] );
            $options = is_array( $options ) ? $options : [];
            $results = [];

            // FREE plugin: DNS check only.
            if ( strpos( $domain_input, '.' ) !== false ) {
                $tld_info = $this->find_tld_info($domain_input, $options);
                if ($tld_info === null) {
                    return new \WP_Error('tld_not_supported', $this->get_tld_not_supported_message($domain_input));
                }
                $results[] = $this->perform_dns_check($domain_input, $tld_info, $options);
            } else {
                $tlds_settings = $options['tld_list'] ?? [];
                if (empty($tlds_settings)) {
                    return new \WP_Error('no_tlds_configured', __( 'There are no TLDs configured in the plugin settings.', 'hostingforall-domain-checker' ));
                }
                foreach ($tlds_settings as $tld_info) {
                    $extension = ltrim($tld_info['extension'] ?? '', '.');
                    if (!empty($extension)) {
                        $full_domain = $domain_input . '.' . $extension;
                        $results[] = $this->perform_dns_check($full_domain, $tld_info, $options);
                    }
                }
            }

            return $results;

        } catch ( \Exception $e ) {
            return new \WP_Error('server_error', __( 'An unexpected server error occurred.', 'hostingforall-domain-checker' ));
        }
    }
    
    private function get_tld_not_supported_message($domain_input) {
        $default_error_text = __( 'The TLD {tld} is not supported.', 'hostingforall-domain-checker' );
        $error_text = hfadc_get_option('text_tld_not_supported', $default_error_text);
        return str_replace('{tld}', '.' . esc_html(pathinfo($domain_input, PATHINFO_EXTENSION)), $error_text);
    }

    private function is_domain_available( $domain ) {
        return ! checkdnsrr( $domain, 'ANY' );
    }

    private function find_tld_info($domain_input, $options) {
        $input_tld_extension = pathinfo($domain_input, PATHINFO_EXTENSION);
        $tlds_settings = $options['tld_list'] ?? [];
        
        foreach ($tlds_settings as $setting) {
            if (isset($setting['extension'])) {
                $saved_tld_extension = ltrim(trim($setting['extension']), '.');
                if ($saved_tld_extension === $input_tld_extension) {
                    return $setting;
                }
            }
        }
        return null;
    }

    private function perform_dns_check($full_domain, $tld_info, $options) {
        $is_available = $this->is_domain_available( $full_domain );
        return $this->build_result_array($full_domain, $is_available, $tld_info, $options);
    }
    
    private function build_result_array($full_domain, $is_available, $tld_info, $options, $is_error = false, $error_message = '') {
        $add_to_cart_url = '';
        if ( $is_available && !$is_error ) {
            $product_id = $tld_info['product_id'] ?? 0;
            if (!empty($product_id)) {
                if ( function_exists('wc_get_cart_url') ) {
                    $add_to_cart_url = add_query_arg( [ 'add-to-cart' => intval( $product_id ), 'domain_name' => $full_domain, 'hfadc_multi_nonce' => wp_create_nonce( 'hfadc_multi_add_to_cart' ) ], wc_get_cart_url() );
                }
            }
        }
        
        // Format price using WooCommerce currency settings when available.
        $raw_price = $tld_info['price'] ?? '';
        $formatted_price = $raw_price;
        if ( $raw_price !== '' ) {
            // Convert to float (supports "9,95" and "9.95").
            $price_num = (float) str_replace( ',', '.', preg_replace( '/[^0-9,\.]/', '', (string) $raw_price ) );
            if ( function_exists( 'wc_price' ) ) {
                // wc_price returns safe HTML including currency symbol and correct formatting.
                $formatted_price = wp_kses_post( wc_price( $price_num ) );
            } else {
                $formatted_price = (string) $raw_price;
            }
        }

        $result = [
            'domain'          => esc_html( $full_domain ),
            'available'       => $is_available,
            // Use formatted price so the currency symbol always matches WooCommerce settings.
            'price'           => $formatted_price,
            'add_to_cart_url' => $add_to_cart_url,
        ];
        
        if ($is_error) {
            $result['available'] = false; 
            $result['error_message'] = $error_message;
        }

        return $result;
    }
}