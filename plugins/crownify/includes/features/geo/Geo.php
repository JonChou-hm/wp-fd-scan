<?php

namespace DaftPlug\Rankify\Features;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
require_once __DIR__ . '/classes/Database.php';
require_once __DIR__ . '/classes/CrawlerLog.php';
require_once __DIR__ . '/classes/CrawlerBeacon.php';
/**
 * The GEO measurement layer.
 *
 * Everything else in Crownify makes a page easier for an answer engine to read.
 * This is the half that tells you whether any of it worked — which assistants
 * are actually fetching your pages, which pages they read, and whether anyone
 * arrived from an AI answer.
 *
 * The 7-day crawler log is free because a measurement you cannot see once is
 * not worth trusting. Verification, 90-day history and referral attribution are
 * Pro.
 */
class Geo {
    public function __construct() {
        Geo\Database::maybeInstall();
        new Geo\CrawlerLog();
        add_action( 'rest_api_init', [$this, 'registerRoutes'] );
    }

    public function registerRoutes() {
        $canManage = function () {
            return current_user_can( 'manage_options' );
        };
        \DaftPlug\Rankify\Helpers\Utils::registerRestRoute( '/geo/crawlers', [
            'methods'             => 'GET',
            'permission_callback' => $canManage,
            'callback'            => [$this, 'handleCrawlers'],
        ] );
        \DaftPlug\Rankify\Helpers\Utils::registerRestRoute( '/geo/referrals', [
            'methods'             => 'GET',
            'permission_callback' => $canManage,
            'callback'            => [$this, 'handleReferrals'],
        ] );
        \DaftPlug\Rankify\Helpers\Utils::registerRestRoute( '/geo/clear', [
            'methods'             => 'POST',
            'permission_callback' => $canManage,
            'callback'            => [$this, 'handleClear'],
        ] );
        \DaftPlug\Rankify\Helpers\Utils::registerRestRoute( '/geo/indexnow', [
            'methods'             => 'POST',
            'permission_callback' => $canManage,
            'callback'            => [$this, 'handleIndexNow'],
        ] );
    }

    protected function verifyNonce( \WP_REST_Request $request ) {
        return (bool) wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' );
    }

    protected function days( \WP_REST_Request $request ) {
        $requested = (int) $request->get_param( 'days' );
        $max = Geo\Database::retentionDays();
        // Clamped to the retention window rather than refused: a Pro user dropping
        // to free should see a shorter report, not an error.
        return ( $requested > 0 ? min( $requested, $max ) : $max );
    }

    public function handleCrawlers( \WP_REST_Request $request ) {
        $days = $this->days( $request );
        return new \WP_REST_Response([
            'totals'                => Geo\CrawlerLog::totals( $days ),
            'bots'                  => Geo\CrawlerLog::byBot( $days ),
            'urls'                  => Geo\CrawlerLog::topUrls( 10, $days ),
            'trend'                 => Geo\CrawlerLog::trend( $days ),
            'retentionDays'         => Geo\Database::retentionDays(),
            'pageCache'             => Geo\CrawlerLog::pageCacheActive(),
            'unverifiable'          => ( class_exists( '\\DaftPlug\\Rankify\\Features\\Geo\\Verification' ) ? \DaftPlug\Rankify\Features\Geo\Verification::unverifiableBots() : [] ),
            'verificationAvailable' => class_exists( '\\DaftPlug\\Rankify\\Features\\Geo\\Verification' ),
        ], 200);
    }

    public function handleReferrals( \WP_REST_Request $request ) {
        if ( !class_exists( '\\DaftPlug\\Rankify\\Features\\Geo\\Referrals' ) ) {
            return new \WP_REST_Response([
                'available' => false,
                'sources'   => [],
                'urls'      => [],
                'trend'     => [],
            ], 200);
        }
        $days = $this->days( $request );
        return new \WP_REST_Response([
            'available' => true,
            'totals'    => \DaftPlug\Rankify\Features\Geo\Referrals::totals( $days ),
            'sources'   => \DaftPlug\Rankify\Features\Geo\Referrals::bySource( $days ),
            'urls'      => Geo\CrawlerLog::topUrls( 10, $days, Geo\Database::KIND_REFERRAL ),
            'trend'     => Geo\CrawlerLog::trend( $days, Geo\Database::KIND_REFERRAL ),
        ], 200);
    }

    public function handleClear( \WP_REST_Request $request ) {
        if ( !$this->verifyNonce( $request ) ) {
            return new \WP_Error('invalid_nonce', __( 'Invalid nonce', 'crownify' ), [
                'status' => 403,
            ]);
        }
        return new \WP_REST_Response([
            'deleted' => Geo\CrawlerLog::clear(),
        ], 200);
    }

    public function handleIndexNow( \WP_REST_Request $request ) {
        if ( !$this->verifyNonce( $request ) ) {
            return new \WP_Error('invalid_nonce', __( 'Invalid nonce', 'crownify' ), [
                'status' => 403,
            ]);
        }
        if ( !class_exists( '\\DaftPlug\\Rankify\\Features\\Geo\\IndexNow' ) ) {
            return new \WP_Error('rankify_indexnow_unavailable', __( 'IndexNow is available on Pro.', 'crownify' ), [
                'status' => 400,
            ]);
        }
        // Submits the home page as a live check that the key file resolves — the
        // only way to tell the user whether their setup actually works.
        $result = \DaftPlug\Rankify\Features\Geo\IndexNow::submit( [home_url( '/' )] );
        return new \WP_REST_Response([
            'message' => \DaftPlug\Rankify\Features\Geo\IndexNow::describeResponse( $result ),
            'ok'      => !is_wp_error( $result ) && in_array( (int) $result['code'], [200, 202], true ),
            'keyUrl'  => \DaftPlug\Rankify\Features\Geo\IndexNow::keyUrl(),
        ], 200);
    }

}
