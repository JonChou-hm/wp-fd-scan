<?php

namespace EssentialBlocks\Integrations;

use EssentialBlocks\Utils\Settings;

class Data extends ThirdPartyIntegration {
    public function __construct() {
        $this->add_ajax( [
            'eb_fetch_options_data' => [
                'callback' => 'fetch_options_data_callback',
                'public'   => false
            ],
            'eb_save_options_data'  => [
                'callback' => 'save_options_data_callback',
                'public'   => false
            ]
        ] );
    }

    /**
     * Option keys the generic fetch/save endpoints may read or write.
     * Only Essential Blocks options; secrets have their own validated save paths.
     *
     * @param string $key Option name.
     * @return bool
     */
    public static function is_allowed_key( $key ) {
        $key     = (string) $key;
        $allowed = (bool) preg_match( '/^(eb_|essential_blocks_)[a-z0-9_\-]*$/i', $key )
            && ! in_array( strtolower( $key ), [ 'eb_write_with_ai', 'eb_settings' ], true );

        /**
         * Filter whether an option key may be used with eb_fetch/save_options_data.
         *
         * @param bool   $allowed Allowed.
         * @param string $key     Option name.
         */
        return (bool) apply_filters( 'eb_options_data_allowed_key', $allowed, $key );
    }

    /**
     * fetch_options_data_callback
     */
    public function fetch_options_data_callback() {
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'admin-nonce' ) ) {
            wp_send_json_error( __( 'Nonce Error', 'essential-blocks' ) );
        }

        if ( ! current_user_can( 'activate_plugins' ) ) {
            wp_send_json_error( __( 'You are not authorized!', 'essential-blocks' ) );
        }

        if ( isset( $_POST['key'] ) ) {
            $key = sanitize_key( wp_unslash( $_POST['key'] ) );
            if ( ! self::is_allowed_key( $key ) ) {
                wp_send_json_error( __( 'This option cannot be accessed.', 'essential-blocks' ) );
            }
            $data = Settings::get( $key );

            if ( $data ) {
                wp_send_json_success( wp_unslash( $data ) );
            } else {
                wp_send_json_error( __( 'No Data Found!', 'essential-blocks' ) );
            }
        } else {
            wp_send_json_error( __( 'Something went wrong regarding getting options data.', 'essential-blocks' ) );
        }
        exit;
    }

    /**
     * save_options_data_callback
     */
    public function save_options_data_callback() {
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'admin-nonce' ) ) {
            wp_send_json_error( __( 'Nonce Error', 'essential-blocks' ) );
        }

        if ( ! current_user_can( 'activate_plugins' ) ) {
            wp_send_json_error( __( 'You are not authorized!', 'essential-blocks' ) );
        }

        if ( isset( $_POST['key'] ) && $_POST['value'] ) {
            $key = sanitize_key( wp_unslash( $_POST['key'] ) );
            if ( ! self::is_allowed_key( $key ) ) {
                wp_send_json_error( __( 'This option cannot be saved.', 'essential-blocks' ) );
            }
            // The JS client always sends JSON.stringify()'d data; reject anything else.
            json_decode( wp_unslash( $_POST['value'] ) );
            if ( JSON_ERROR_NONE !== json_last_error() ) {
                wp_send_json_error( __( 'Invalid data.', 'essential-blocks' ) );
            }
            // Stored exactly as before, so existing readers keep working.
            $value = trim( $_POST['value'] );

            $save = Settings::save( $key, $value );

            if ( $save ) {
                wp_send_json_success( $save );
            } else {
                wp_send_json_error( __( 'Couldn\'t save data', 'essential-blocks' ) );
            }
        } else {
            wp_send_json_error( __( 'Something went wrong regarding getting options data.', 'essential-blocks' ) );
        }
        exit;
    }
}
