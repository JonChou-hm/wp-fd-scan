<?php
defined( 'ABSPATH' ) || exit;

/**
 * One-time migration from legacy sio_* storage keys to dcawio_*.
 */
final class Dcawio_Migration {

    private const FLAG = 'dcawio_storage_migrated_v1';

    /**
     * @var array<string, string>
     */
    private const OPTION_MAP = [
        'sio_settings'                => 'dcawio_settings',
        'sio_image_queue'             => 'dcawio_image_queue',
        'sio_bulk_scan_summary'       => 'dcawio_bulk_scan_summary',
        'sio_queue_last_run'          => 'dcawio_queue_last_run',
        'sio_queue_throughput'        => 'dcawio_queue_throughput',
        'sio_queue_throughput_sample' => 'dcawio_queue_throughput_sample',
    ];

    public static function maybe_run(): void {
        if ( get_option( self::FLAG ) ) {
            return;
        }

        foreach ( self::OPTION_MAP as $legacy => $current ) {
            $value = get_option( $legacy, null );
            if ( null === $value ) {
                continue;
            }

            if ( false === get_option( $current, false ) ) {
                update_option( $current, $value, false );
            }

            delete_option( $legacy );
        }

        wp_clear_scheduled_hook( 'sio_process_image_queue' );

        update_option( self::FLAG, DCAWIO_VERSION, true );
    }
}
