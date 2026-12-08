<?php
/**
 * REST endpoint used by the branded store login page to verify WordPress credentials.
 */
defined( 'ABSPATH' ) || exit;

class StoreCanvas_Store_Auth {

    public static function init(): void {
        add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
    }

    public static function register_routes(): void {
        register_rest_route(
            'storecanvas-sync/v1',
            '/auth/verify',
            [
                'methods'             => 'POST',
                'callback'            => [ __CLASS__, 'verify_login' ],
                'permission_callback' => [ __CLASS__, 'verify_login_permission' ],
                'args'                => [
                    'email'    => [
                        'type'              => 'string',
                        'required'          => true,
                        'sanitize_callback' => 'sanitize_email',
                    ],
                    'password' => [
                        'type'     => 'string',
                        'required' => true,
                    ],
                    'store_id' => [
                        'type'              => 'integer',
                        'required'          => false,
                        'sanitize_callback' => 'absint',
                    ],
                ],
            ]
        );
    }

    /**
     * Login check is public: credentials and store membership are enforced in the callback.
     *
     * @return bool
     */
    public static function verify_login_permission() {
        return true;
    }

    public static function verify_login( WP_REST_Request $request ) {
        $email    = sanitize_email( (string) $request->get_param( 'email' ) );
        $password = (string) $request->get_param( 'password' );
        $store_id = absint( $request->get_param( 'store_id' ) );

        if ( ! $email || ! $password ) {
            return new WP_REST_Response(
                [ 'success' => false, 'error' => 'missing_credentials' ],
                400
            );
        }

        $user = wp_authenticate( $email, $password );
        if ( is_wp_error( $user ) ) {
            $by_login = get_user_by( 'login', sanitize_user( $email ) );
            if ( $by_login ) {
                $user = wp_authenticate( $by_login->user_login, $password );
            }
        }
        if ( is_wp_error( $user ) ) {
            return new WP_REST_Response(
                [ 'success' => false, 'error' => 'invalid_credentials' ],
                401
            );
        }

        $store_ids = self::collect_store_ids_for_user( (int) $user->ID );
        $is_admin  = user_can( $user, 'manage_options' );

        if ( $store_id ) {
            if ( ! $is_admin && ! in_array( $store_id, $store_ids, true ) ) {
                return new WP_REST_Response(
                    [ 'success' => false, 'error' => 'store_forbidden' ],
                    403
                );
            }
        } elseif ( ! empty( $store_ids ) ) {
            $store_id = (int) $store_ids[0];
        } elseif ( ! $is_admin ) {
            return new WP_REST_Response(
                [ 'success' => false, 'error' => 'store_forbidden' ],
                403
            );
        }

        return new WP_REST_Response(
            [
                'success'   => true,
                'email'     => $user->user_email,
                'user_id'   => (int) $user->ID,
                'store_id'  => $store_id,
                'store_ids' => $store_ids,
            ],
            200
        );
    }

    private static function collect_store_ids_for_user( int $user_id ): array {
        $store_ids = [];
        $json      = get_user_meta( $user_id, 'odoo_store_ids', true );
        if ( $json ) {
            $decoded = json_decode( $json, true );
            if ( is_array( $decoded ) ) {
                $store_ids = array_map( 'intval', $decoded );
            }
        }

        global $wpdb;
        $table = $wpdb->prefix . 'woocommerce_api_keys';
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
            $keys = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT key_id FROM {$table} WHERE user_id = %d",
                    $user_id
                )
            );
            foreach ( $keys as $key ) {
                $sid = absint( get_user_meta( $user_id, 'odoo_store_id_key_' . $key->key_id, true ) );
                if ( $sid ) {
                    $store_ids[] = $sid;
                }
            }
        }

        return array_values( array_unique( array_filter( $store_ids ) ) );
    }
}

StoreCanvas_Store_Auth::init();
