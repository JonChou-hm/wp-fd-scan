<?php
/**
 * Consent log module: proof of consent. When a visitor makes a choice in the banner, log.js keeps a random consent ID
 * in the first-party cookie hiperlink_consent_id (as long as the choice) and sends the ID with the choice to a REST
 * route, which adds a row to the table {prefix}hiperlink_consent_log: time, consent ID, banner revision, the two
 * categories, the categories offered, the banner version (the owner's texts and settings, kept once per version), the
 * page language and, only when the owner turns it on, a shortened IP address. The visitor sees the ID when they open
 * the cookie settings again. Rows older than the time the owner sets are deleted daily. With Google's consent message
 * our banner does not ask, so nothing is logged. Loaded by hiperlink-consent.php only when the module is on; the table
 * code is in store.php, the tab in admin.php.
 */

namespace Hiperlink\Consent\Log;

defined( 'ABSPATH' ) || exit;

const OPTION     = 'hiperlink_consent_log';
const DB_VERSION = 1;
const PURGE_HOOK = 'hiperlink_consent_log_purge';

/** keep: days a row is kept (30 to 3650, default 395, a little more than the longest consent); ip: store a shortened IP. */
function settings() {
    $saved = get_option( OPTION, array() );
    $saved = is_array( $saved ) ? $saved : array();
    return array(
        'keep' => isset( $saved['keep'] ) ? max( 30, min( 3650, (int) $saved['keep'] ) ) : 395,
        'ip'   => empty( $saved['ip'] ) ? 0 : 1,
        'db'   => isset( $saved['db'] ) ? (int) $saved['db'] : 0,
    );
}

/** Whether choices are logged: the table exists, the banner module is on and our banner asks (not Google's message). */
function active() {
    return DB_VERSION === settings()['db'] && \Hiperlink\Consent\module_enabled( 'banner' ) && ! \Hiperlink\Consent\google_cmp();
}

/** REST namespace and route; in quiet mode names of this site. */
function route() {
    return \Hiperlink\Consent\quiet() ? array( \Hiperlink\Consent\name( 'hiperlink-consent-rest' ) . '/v1', \Hiperlink\Consent\name( 'hiperlink-consent-rest-log' ) ) : array( 'hiperlink-consent/v1', 'log' );
}

function enqueue() {
    if ( ! active() || ! function_exists( '\Hiperlink\Consent\Banner\needed' ) || ! \Hiperlink\Consent\Banner\needed() ) {
        return;
    }
    if ( ! \Hiperlink\Consent\quiet() ) {
        wp_enqueue_script( 'hiperlink-consent-log', plugins_url( 'log.js', __FILE__ ), array(), \Hiperlink\Consent\VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
        return;
    }
    // Quiet mode: a copy with this site's names, like consent.js (see the Banner module).
    \Hiperlink\Consent\load_quiet();
    $handle            = \Hiperlink\Consent\name( 'hiperlink-consent-log-handle' );
    list( $url, $code ) = \Hiperlink\Consent\quiet_asset( __DIR__ . '/log.js' );
    if ( '' !== $url ) {
        wp_enqueue_script( $handle, $url, array(), null, array( 'in_footer' => true, 'strategy' => 'defer' ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- quiet mode: no ?ver=, a new copy has a new file name.
    } else {
        wp_register_script( $handle, false, array(), null, array( 'in_footer' => true ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- quiet mode: no ?ver=.
        wp_enqueue_script( $handle );
        wp_add_inline_script( $handle, $code );
    }
}
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\enqueue', 20 );

/** Inside the banner: the visitor's consent ID (filled in and shown by log.js once there is one) and where choices go. */
function render_id() {
    if ( ! active() ) {
        return;
    }
    list( $namespace, $route ) = route();
    echo '<p class="hlc-text hlc-id" data-log="' . esc_url( rest_url( $namespace . '/' . $route ) ) . '" hidden>' . esc_html__( 'Your consent ID:', 'hiperlink-consent' ) . ' <code></code></p>';
}
add_action( 'hiperlink_consent_banner_inside', __NAMESPACE__ . '\render_id' );

/* The table code (store.php) loads only for the REST request that logs a choice, the daily cleanup and the dashboard. */
add_action(
    'rest_api_init',
    static function () {
        if ( active() ) {
            require_once __DIR__ . '/store.php';
            register_route();
        }
    }
);

add_action(
    PURGE_HOOK,
    static function () {
        require_once __DIR__ . '/store.php';
        purge();
    }
);
