<?php
/**
 * Quiet mode: the list of public names, the copy of consent.js in uploads/ (banner.css is inline) and cleanup. Loaded
 * by hiperlink-consent.php only in quiet mode, in the dashboard, in cron and in WP-CLI, so other page views do not
 * load it.
 */

namespace Hiperlink\Consent;

defined( 'ABSPATH' ) || exit;

/**
 * Every fixed public name: what pages, consent.js and banner.css contain. The banner's id is also the name of the DOM
 * event, and the cookie's name is also the dataLayer event, so each pair shares one quiet name.
 */
function public_names() {
    return array(
        'hiperlink-consent', 'hiperlink-consent-title', 'hiperlink-consent-text', 'hiperlink-consent-cats',
        'hiperlink-consent-necessary', 'hiperlink-consent-analytics', 'hiperlink-consent-marketing',
        'hiperlink-consent-necessary-desc', 'hiperlink-consent-analytics-desc', 'hiperlink-consent-marketing-desc',
        'hiperlink-consent-open', 'hiperlink-consent-handle', 'hiperlink-consent-defaults', 'hiperlink-consent-config',
        'hiperlink-consent-gtag', 'hiperlink-consent-gtm', 'hiperlink_consent', 'hiperlink_consent_preview',
        'hiperlink-consent-rest', 'hiperlink-consent-rest-choice', 'hiperlink-consent-rest-log', 'hiperlink-consent-log-handle',
        'hiperlink_consent_id',
        'data-hiperlink-consent', 'data-hiperlink-type', 'data-hlc', 'data-hlc-play', 'data-rev', 'data-days',
        'data-cats', 'data-stats', 'data-tcf', 'data-log',
        'hlc-in', 'hlc-title', 'hlc-text', 'hlc-cats', 'hlc-legend', 'hlc-cat', 'hlc-desc', 'hlc-actions', 'hlc-btn',
        'hlc-embed', 'hlc-embed-video', 'hlc-embed-map', 'hlc-embed-audio', 'hlc-embed-post', 'hlc-embed-title',
        'hlc-embed-note', 'hlc-embed-actions', 'hlc-embed-load', 'hlc-corner', 'hlc-id', 'hlc-bg', 'hlc-fg', 'hlc-button-bg', 'hlc-button-fg',
    );
}

/** Fixed => quiet names, for the copies of consent.js and banner.css. */
function name_map() {
    $map = array();
    foreach ( public_names() as $fixed ) {
        $map[ $fixed ] = 0 === strpos( $fixed, 'data-' ) ? 'data-' . quiet_name( 'consent|' . $fixed ) : quiet_name( 'consent|' . $fixed );
    }
    return $map;
}

const QUIET_OPTION = 'hiperlink_consent_quiet';

/** What the copies depend on: the plugin version and this site's names. */
function quiet_signature() {
    return VERSION . '-' . quiet_name( 'consent|signature' );
}

/** uploads/<assets>/: path and URL of the folder for copies, shared by all Hiperlink plugins. */
function assets_dir() {
    $up = wp_upload_dir( null, false );
    $name = quiet_name( 'assets' );
    return array( trailingslashit( $up['basedir'] ) . $name, trailingslashit( $up['baseurl'] ) . $name );
}

/** One of our files with the quiet names written in and without comments. */
function quiet_code( $file ) {
    $code = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of this plugin.
    $code = (string) preg_replace( '#/\*.*?\*/\s*#s', '', $code );
    return strtr( $code, name_map() );
}

/**
 * In quiet mode, the copy of one of our files: array( url, code ). The copy is written once (first need, new version,
 * new names) to uploads/<assets>/<first 10 characters of its sha256>.<js|css>; url is '' when the folder cannot be
 * written, and then code is printed inline instead.
 */
function quiet_asset( $file ) {
    $state = get_option( QUIET_OPTION, array() );
    $key   = basename( $file );
    if ( is_array( $state ) && quiet_signature() === ( $state['sig'] ?? '' ) && ! empty( $state['files'][ $key ] ) ) {
        return array( $state['files'][ $key ], '' );
    }
    $code = quiet_code( $file );
    list( $dir, $url ) = assets_dir();
    $name = substr( hash( 'sha256', $code ), 0, 10 ) . '.' . pathinfo( $file, PATHINFO_EXTENSION );
    if ( ! wp_mkdir_p( $dir ) || ! is_writable( $dir ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- checked before writing a copy.
        return array( '', $code );
    }
    if ( ! is_file( $dir . '/index.php' ) ) {
        file_put_contents( $dir . '/index.php', "<?php\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- an empty index for the folder.
    }
    if ( false === file_put_contents( $dir . '/' . $name, $code ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- the copy itself.
        return array( '', $code );
    }
    if ( ! is_array( $state ) || quiet_signature() !== ( $state['sig'] ?? '' ) ) {
        // A new version reached a page before the dashboard: cached pages may still load the old copies, so they stay
        // for a week (quiet_check() then deletes them) instead of being forgotten in uploads/.
        $old   = is_array( $state ) ? array_merge( (array) ( $state['old'] ?? array() ), array_values( (array) ( $state['paths'] ?? array() ) ) ) : array();
        $state = array( 'sig' => quiet_signature(), 'files' => array(), 'paths' => array(), 'old' => array_values( array_unique( $old ) ), 'since' => time() );
    }
    $state['files'][ $key ] = $url . '/' . $name;
    $state['paths'][ $key ] = $dir . '/' . $name;
    update_option( QUIET_OPTION, $state, true );
    return array( $url . '/' . $name, '' );
}

/** Deletes our copies (and the folder when it is empty) and their record: when leaving quiet mode or the names change. */
function quiet_cleanup() {
    $state = get_option( QUIET_OPTION, null );
    if ( null === $state ) {
        return;
    }
    delete_copies( quiet_paths( $state ) );
    delete_option( QUIET_OPTION );
}

/** Every copy a record names: the current ones and those kept from an earlier version. */
function quiet_paths( $state ) {
    if ( ! is_array( $state ) ) {
        return array();
    }
    return array_merge( array_values( (array) ( $state['paths'] ?? array() ) ), (array) ( $state['old'] ?? array() ) );
}

/** Deletes copies, and their folder when only its index.php is left. */
function delete_copies( $paths ) {
    foreach ( $paths as $path ) {
        if ( is_string( $path ) && is_file( $path ) ) {
            wp_delete_file( $path );
        }
        $dir = dirname( (string) $path );
        if ( is_dir( $dir ) && array( 'index.php' ) === array_values( array_diff( (array) scandir( $dir ), array( '.', '..' ) ) ) ) {
            wp_delete_file( $dir . '/index.php' );
            rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our empty folder.
        }
    }
}

/** Quiet mode switched or names changed: old copies go, new ones are made on the next page, and page caches are cleared. */
function quiet_sync() {
    quiet_cleanup();
    clear_page_cache();
}
add_action( 'add_option_hiperlink_quiet', __NAMESPACE__ . '\quiet_sync', 10, 0 );
add_action( 'update_option_hiperlink_quiet', __NAMESPACE__ . '\quiet_sync', 10, 0 );
add_action( 'delete_option_hiperlink_quiet', __NAMESPACE__ . '\quiet_sync', 10, 0 );

/** The constant, a filter or the salt can change without a hook: checked whenever the dashboard is opened. */
function quiet_check() {
    $state = get_option( QUIET_OPTION, null );
    if ( null === $state ) {
        return;
    }
    $missing = false;
    foreach ( is_array( $state ) && isset( $state['paths'] ) ? (array) $state['paths'] : array() as $path ) {
        $missing = $missing || ! is_file( (string) $path );
    }
    if ( ! quiet() || ! is_array( $state ) || quiet_signature() !== ( $state['sig'] ?? '' ) || $missing ) {
        quiet_sync();
        return;
    }
    if ( ! empty( $state['old'] ) && time() - (int) ( $state['since'] ?? 0 ) > WEEK_IN_SECONDS ) {
        delete_copies( array_diff( (array) $state['old'], array_values( (array) ( $state['paths'] ?? array() ) ) ) );
        unset( $state['old'], $state['since'] );
        update_option( QUIET_OPTION, $state, true );
    }
}
add_action( 'admin_init', __NAMESPACE__ . '\quiet_check' );
