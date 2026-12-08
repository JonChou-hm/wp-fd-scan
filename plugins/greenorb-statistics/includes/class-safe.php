<?php
/**
 * GreenOrbStatistics_Safe
 *
 * Graceful boundary wrapper (defence layer 2). Runs a callback inside a
 * try/catch( \Throwable ) so a bug at the edge of the plugin degrades to a
 * logged notice instead of a site-wide fatal.
 *
 * Use it at BOUNDARIES only — admin page renders and hook callbacks that touch
 * third-party objects (e.g. WooCommerce orders) whose shape we don't fully
 * control. Do NOT sprinkle it around ordinary internal calls; over-broad
 * catching hides real bugs. The rule is: catch at the boundary, always log,
 * and degrade visibly.
 *
 * Two entry points:
 *   - render() for admin pages — on failure, prints an admin notice in place of
 *     the page (note: if the inner render already echoed part of the page before
 *     throwing, you get the partial output plus the notice — still better than a
 *     500).
 *   - guard()  for side-effect callbacks (hook handlers, backfills) — on failure,
 *     logs and returns $default. Tracking must never break a front-end request
 *     or checkout, so those callers swallow-but-log.
 *
 * Example — wrap an admin page callback at registration time:
 *
 *     add_submenu_page( 'greenorb-statistics', 'Title', 'Menu', $cap, $slug,
 *         GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_overview' ), 'reports:overview' ) );
 *
 * Example — wrap a hook handler that reads a WC order:
 *
 *     GreenOrbStatistics_Safe::guard( static function () use ( $order_id ) {
 *         self::record_order( $order_id );
 *     }, 'woo:on_purchase' );
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_Safe {

    /**
     * Run an admin-page render callback. On any Throwable, log it and render a
     * friendly notice instead of letting the page fatal.
     *
     * @param callable $callback The render callback (echoes its own output).
     * @param string   $context  Short label for the error log, e.g. 'woo:overview'.
     */
    public static function render( callable $callback, string $context ): void {
        try {
            call_user_func( $callback );
        } catch ( \Throwable $e ) {
            self::log( $context, $e );
            self::render_notice();
        }
    }

    /**
     * Run a side-effect callback. On any Throwable, log it and return $default —
     * never propagate, so analytics can't break the host request.
     *
     * @param callable $callback The callback to run.
     * @param string   $context  Short label for the error log.
     * @param mixed    $default  Returned when the callback throws.
     * @return mixed             The callback's return value, or $default on failure.
     */
    public static function guard( callable $callback, string $context, $default = null ) {
        try {
            return call_user_func( $callback );
        } catch ( \Throwable $e ) {
            self::log( $context, $e );
            return $default;
        }
    }

    /**
     * Wrap an ACTION callback so a Throwable is logged and swallowed instead of
     * propagating into WordPress / WooCommerce core. Use for callbacks that run
     * inside a visitor, cart, or checkout request — analytics must never break
     * the host flow. Returns a closure that forwards every hook argument through.
     *
     * Actions only: on failure it returns null, which would be wrong for a filter.
     *
     * @param callable $callback The real hook callback.
     * @param string   $context  Short label for the error log, e.g. 'woo:purchase'.
     * @return \Closure
     */
    public static function hook( callable $callback, string $context ): \Closure {
        return static function ( ...$args ) use ( $callback, $context ) {
            try {
                return $callback( ...$args );
            } catch ( \Throwable $e ) {
                self::log( $context, $e );
                return null;
            }
        };
    }

    /**
     * Wrap an admin render callback for direct use as a menu / metabox / dashboard
     * callback. Same protection as render() — a Throwable is logged and replaced
     * with a notice instead of fatalling — but returned as a closure that forwards
     * any args, so it also fits add_meta_box() and wp_add_dashboard_widget().
     *
     * @param callable $callback The render callback (echoes its own output).
     * @param string   $context  Short label for the error log, e.g. 'reports:journeys'.
     * @return \Closure
     */
    public static function render_cb( callable $callback, string $context ): \Closure {
        return static function ( ...$args ) use ( $callback, $context ) {
            try {
                $callback( ...$args );
            } catch ( \Throwable $e ) {
                self::log( $context, $e );
                self::render_notice();
            }
        };
    }

    // ── Internals ────────────────────────────────────────────────────────────

    private static function log( string $context, \Throwable $e ): void {
        $message = $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine();
        if ( class_exists( 'GreenOrbStatistics_Error_Store' ) ) {
            GreenOrbStatistics_Error_Store::log( $context, $message );
        } else {
            error_log( 'GreenOrb Statistics [' . $context . ']: ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }

    private static function render_notice(): void {
        $can_manage = function_exists( 'current_user_can' ) && current_user_can( 'manage_options' );
        echo '<div class="notice notice-error"><p><strong>GreenOrb Statistics:</strong> This section ran into an error and could not be displayed.';
        if ( $can_manage && function_exists( 'admin_url' ) ) {
            echo ' The details were logged — see <a href="' . esc_url( admin_url( 'admin.php?page=greenorb-settings' ) ) . '">Settings &amp; Privacy &rarr; error log</a>.';
        }
        echo '</p></div>';
    }
}
