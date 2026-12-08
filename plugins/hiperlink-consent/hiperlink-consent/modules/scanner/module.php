<?php
/**
 * Scanner module: only the weekly job is registered here (cron runs outside the dashboard); the scan is in scan.php and
 * the Scanner tab in admin.php. Nothing is added to pages.
 */

namespace Hiperlink\Consent\Scanner;

defined( 'ABSPATH' ) || exit;

const OPTION = 'hiperlink_consent_scanner';
const CRON   = 'hiperlink_consent_weekly_scan';

/** weekly: scan once a week and tell administrators when something new loads before consent (off by default). */
function settings() {
    $saved = get_option( OPTION, array() );
    return array( 'weekly' => is_array( $saved ) && ! empty( $saved['weekly'] ) ? 1 : 0 );
}

function weekly_scan() {
    if ( settings()['weekly'] ) {
        require_once __DIR__ . '/scan.php';
        run_scan( true );
    }
}
add_action( CRON, __NAMESPACE__ . '\weekly_scan' );
