<?php

namespace DaftPlug\Rankify\Features;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
require_once __DIR__ . '/classes/Database.php';
require_once __DIR__ . '/classes/Rules.php';
require_once __DIR__ . '/classes/Log.php';
require_once __DIR__ . '/classes/Redirector.php';
/**
 * Redirect manager and 404 monitor. Both free.
 *
 * Free on purpose: Rank Math and SEOPress give these away, and they are the
 * first things an evaluating user checks. Paywalling them ends the evaluation
 * before the GEO layer Pro actually sells on is ever seen.
 */
class Redirects {
    public function __construct() {
        Redirects\Database::maybeInstall();
        new Redirects\Redirector();
        new Redirects\Log();
        add_action( 'rest_api_init', [$this, 'registerRoutes'] );
    }

    public function registerRoutes() {
        $canManage = function () {
            return current_user_can( 'manage_options' );
        };
        \DaftPlug\Rankify\Helpers\Utils::registerRestRoute( '/redirects', [[
            'methods'             => 'GET',
            'permission_callback' => $canManage,
            'callback'            => [$this, 'handleList'],
        ], [
            'methods'             => 'POST',
            'permission_callback' => $canManage,
            'callback'            => [$this, 'handleSave'],
        ]] );
        \DaftPlug\Rankify\Helpers\Utils::registerRestRoute( '/redirects/(?P<id>\\d+)', [
            'methods'             => 'DELETE',
            'permission_callback' => $canManage,
            'callback'            => [$this, 'handleDelete'],
        ] );
        \DaftPlug\Rankify\Helpers\Utils::registerRestRoute( '/redirects/import', [
            'methods'             => 'POST',
            'permission_callback' => $canManage,
            'callback'            => [$this, 'handleImport'],
        ] );
        // GET rather than a file download so the request still carries the REST
        // nonce; the browser builds the .csv from the response.
        \DaftPlug\Rankify\Helpers\Utils::registerRestRoute( '/redirects/export', [
            'methods'             => 'GET',
            'permission_callback' => $canManage,
            'callback'            => [$this, 'handleExport'],
        ] );
        \DaftPlug\Rankify\Helpers\Utils::registerRestRoute( '/404s', [[
            'methods'             => 'GET',
            'permission_callback' => $canManage,
            'callback'            => [$this, 'handleLogList'],
        ], [
            'methods'             => 'DELETE',
            'permission_callback' => $canManage,
            'callback'            => [$this, 'handleLogDelete'],
        ]] );
        \DaftPlug\Rankify\Helpers\Utils::registerRestRoute( '/404s/redirect', [
            'methods'             => 'POST',
            'permission_callback' => $canManage,
            'callback'            => [$this, 'handleLogRedirect'],
        ] );
    }

    protected function verifyNonce( \WP_REST_Request $request ) {
        return (bool) wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' );
    }

    public function handleList( \WP_REST_Request $request ) {
        $page = max( 1, (int) $request->get_param( 'page' ) );
        $perPage = min( 200, max( 1, (int) (( $request->get_param( 'perPage' ) ?: 50 )) ) );
        $search = sanitize_text_field( (string) $request->get_param( 'search' ) );
        return new \WP_REST_Response([
            'items' => Redirects\Rules::all( $perPage, ($page - 1) * $perPage, $search ),
            'total' => Redirects\Rules::count( $search ),
        ], 200);
    }

    public function handleSave( \WP_REST_Request $request ) {
        if ( !$this->verifyNonce( $request ) ) {
            return new \WP_Error('invalid_nonce', __( 'Invalid nonce', 'crownify' ), [
                'status' => 403,
            ]);
        }
        $result = Redirects\Rules::save( [
            'source'         => sanitize_text_field( (string) $request->get_param( 'source' ) ),
            'target'         => sanitize_text_field( (string) $request->get_param( 'target' ) ),
            'type'           => sanitize_key( (string) $request->get_param( 'type' ) ),
            'code'           => (int) $request->get_param( 'code' ),
            'enabled'        => ( null === $request->get_param( 'enabled' ) ? 1 : (int) $request->get_param( 'enabled' ) ),
            'match_existing' => (int) $request->get_param( 'match_existing' ),
        ], (int) $request->get_param( 'id' ) );
        if ( is_wp_error( $result ) ) {
            return new \WP_Error($result->get_error_code(), $result->get_error_message(), [
                'status' => 400,
            ]);
        }
        return new \WP_REST_Response([
            'id' => $result,
        ], 200);
    }

    public function handleDelete( \WP_REST_Request $request ) {
        if ( !$this->verifyNonce( $request ) ) {
            return new \WP_Error('invalid_nonce', __( 'Invalid nonce', 'crownify' ), [
                'status' => 403,
            ]);
        }
        return new \WP_REST_Response([
            'deleted' => Redirects\Rules::delete( (int) $request->get_param( 'id' ) ),
        ], 200);
    }

    public function handleImport( \WP_REST_Request $request ) {
        if ( !$this->verifyNonce( $request ) ) {
            return new \WP_Error('invalid_nonce', __( 'Invalid nonce', 'crownify' ), [
                'status' => 403,
            ]);
        }
        $csv = (string) $request->get_param( 'csv' );
        if ( '' === trim( $csv ) ) {
            return new \WP_Error('rankify_no_csv', __( 'Nothing to import.', 'crownify' ), [
                'status' => 400,
            ]);
        }
        return new \WP_REST_Response(Redirects\Rules::fromCsv( $csv ), 200);
    }

    public function handleExport() {
        return new \WP_REST_Response([
            'csv'   => Redirects\Rules::toCsv(),
            'count' => Redirects\Rules::count(),
        ], 200);
    }

    public function handleLogList( \WP_REST_Request $request ) {
        $page = max( 1, (int) $request->get_param( 'page' ) );
        $perPage = min( 200, max( 1, (int) (( $request->get_param( 'perPage' ) ?: 50 )) ) );
        return new \WP_REST_Response([
            'items' => Redirects\Log::all( $perPage, ($page - 1) * $perPage ),
            'total' => Redirects\Log::count(),
        ], 200);
    }

    public function handleLogDelete( \WP_REST_Request $request ) {
        if ( !$this->verifyNonce( $request ) ) {
            return new \WP_Error('invalid_nonce', __( 'Invalid nonce', 'crownify' ), [
                'status' => 403,
            ]);
        }
        $id = (int) $request->get_param( 'id' );
        if ( $id ) {
            return new \WP_REST_Response([
                'deleted' => Redirects\Log::delete( $id ),
            ], 200);
        }
        return new \WP_REST_Response([
            'cleared' => Redirects\Log::clear(),
        ], 200);
    }

    public function handleLogRedirect( \WP_REST_Request $request ) {
        if ( !$this->verifyNonce( $request ) ) {
            return new \WP_Error('invalid_nonce', __( 'Invalid nonce', 'crownify' ), [
                'status' => 403,
            ]);
        }
        $result = Redirects\Rules::createFromLog( (int) $request->get_param( 'logId' ), sanitize_text_field( (string) $request->get_param( 'target' ) ), (int) (( $request->get_param( 'code' ) ?: 301 )) );
        if ( is_wp_error( $result ) ) {
            return new \WP_Error($result->get_error_code(), $result->get_error_message(), [
                'status' => 400,
            ]);
        }
        return new \WP_REST_Response([
            'id' => $result,
        ], 200);
    }

}
