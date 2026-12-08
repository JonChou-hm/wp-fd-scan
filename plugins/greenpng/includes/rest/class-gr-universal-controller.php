<?php
/**
 * Universal workbench endpoints (docs/06 tree, docs/23 F6): the eight
 * scanner / tracer / rule / funnel writes the Ecosystem page drives,
 * moved off admin-ajax onto the plugin REST namespace. Both the
 * permission gate and the handlers check the capability and the
 * wp_rest nonce from the X-WP-Nonce header. Each
 * callback delegates to the page handler the unit tests pin, and the
 * JSON document shape ({"success":true/false,...} from
 * wp_send_json_success/error) is that pinned contract, shared
 * verbatim with the admin UI's response reader.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Rest;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Admin\Gr_Ecosystem_Page;
use WP_Error;
use WP_REST_Request;

/**
 * POST /greenpng/v1/universal/{scan,trace/*,rule*,funnel}.
 */
final class Gr_Universal_Controller {

    /**
     * Route registration on rest_api_init.
     *
     * @return void
     */
    public static function register_routes(): void {
        $routes = array(
            '/universal/scan'        => array( Gr_Ecosystem_Page::class, 'ajax_scan' ),
            '/universal/trace/start' => array( Gr_Ecosystem_Page::class, 'ajax_trace_start' ),
            '/universal/trace/poll'  => array( Gr_Ecosystem_Page::class, 'ajax_trace_poll' ),
            '/universal/trace/stop'  => array( Gr_Ecosystem_Page::class, 'ajax_trace_stop' ),
            '/universal/rule'        => array( Gr_Ecosystem_Page::class, 'ajax_save_rule' ),
            '/universal/rule/toggle' => array( Gr_Ecosystem_Page::class, 'ajax_toggle_rule' ),
            '/universal/rule/delete' => array( Gr_Ecosystem_Page::class, 'ajax_delete_rule' ),
            '/universal/funnel'      => array( Gr_Ecosystem_Page::class, 'ajax_create_funnel' ),
        );

        foreach ( $routes as $route => $callback ) {
            register_rest_route(
                'greenpng/v1',
                $route,
                array(
                    'methods'             => 'POST',
                    'callback'            => $callback,
                    'permission_callback' => array( new self(), 'gate' ),
                )
            );
        }
    }

    /**
     * Permission stage: workbench writes reconfigure monitoring for
     * the whole site, so they need the owner capability and a valid
     * wp_rest nonce in the X-WP-Nonce header.
     *
     * @param WP_REST_Request|null $request Incoming request.
     * @return true|WP_Error
     */
    public function gate( $request = null ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return new WP_Error(
                'greenpng_universal_forbidden',
                __( 'You do not have permission to use the universal event workbench.', 'greenpng' ),
                array( 'status' => 403 )
            );
        }

        $nonce = $request instanceof WP_REST_Request ? (string) $request->get_header( 'X-WP-Nonce' ) : '';
        if ( false === wp_verify_nonce( $nonce, 'wp_rest' ) ) {
            return new WP_Error(
                'greenpng_universal_bad_nonce',
                __( 'Your session has expired. Reload the page and try again.', 'greenpng' ),
                array( 'status' => 403 )
            );
        }

        return true;
    }
}
