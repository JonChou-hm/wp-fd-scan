<?php
/**
 * Fixed-window rate limiter for public write surfaces (docs/02 §2.5):
 * per-key atomic counters (Gr_Counter), so parallel hits cannot slip
 * past the limit together. Requests already over the limit stop after
 * one read, so floods do not multiply writes.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Per-key counters with a shared cache-group discipline.
 */
final class Gr_Rate_Limiter {

    /**
     * Whether one more hit is allowed in the current window.
     *
     * @param string $bucket Bucket name, e.g. 'collect'.
     * @param string $key    Caller key, usually the client IP.
     * @param int    $limit  Allowed hits per window.
     * @param int    $window Window seconds.
     * @return bool
     */
    public static function allowed( string $bucket, string $key, int $limit, int $window ): bool {
        $limit  = max( 1, $limit );
        $window = max( 10, $window );
        $name   = 'greenpng_rl_' . $bucket . '_' . md5( $key );

        if ( Gr_Counter::get( $name ) >= $limit ) {
            return false;
        }

        return Gr_Counter::increment( $name, $window ) <= $limit;
    }
}
