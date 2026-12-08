<?php
/**
 * Scheduled status reconciliation. Cryptoway does not re-send a webhook that got a 2xx,
 * so unpaid orders are polled; without it a payment with a lost webhook is never applied.
 *
 * @package CryptowayPayment
 */

namespace CryptowayPayment;

defined( 'ABSPATH' ) || exit;

class Cron {

    public const HOOK     = 'cryptoway_sync_pending_orders';
    public const INTERVAL = 'cryptoway_ten_minutes';

    /** One-off check of a single order, right after its invoice expires. */
    public const HOOK_DEADLINE = 'cryptoway_check_order_deadline';

    /**
     * Delay after the deadline before the check. The deadline notification still says
     * "active"; Cryptoway flips the invoice to expired slightly later.
     */
    private const DEADLINE_GRACE = 30;

    /** Max orders per run, to stay within the API rate limit. */
    private const BATCH = 25;

    /** Seconds one pass may take: fits the strictest shared-hosting execution limit. */
    private const TIME_BUDGET = 30;

    public function register(): void {
        add_filter( 'cron_schedules', [ $this, 'add_interval' ] ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected
        add_action( self::HOOK, [ $this, 'run' ] );
        add_action( self::HOOK_DEADLINE, [ $this, 'check_one' ] );
        add_action( 'init', [ $this, 'maybe_schedule' ] );
    }

    /**
     * Schedule a one-off check of an order right after its invoice expires, instead of
     * waiting up to ten minutes for the shared pass.
     *
     * @param string $deadline_at Deadline in ISO 8601.
     */
    public static function schedule_deadline_check( int $order_id, string $deadline_at ): void {

        $at = strtotime( $deadline_at );

        if ( false === $at || $order_id <= 0 ) {
            return;
        }

        $at += self::DEADLINE_GRACE;

        // Already past — the shared pass will pick it up.
        if ( $at <= time() ) {
            return;
        }

        $args = [ $order_id ];

        if ( ! wp_next_scheduled( self::HOOK_DEADLINE, $args ) ) {
            wp_schedule_single_event( $at, self::HOOK_DEADLINE, $args );
        }
    }

    /** One-off check of a single order. */
    public function check_one( $order_id ): void {

        $order = wc_get_order( absint( $order_id ) );

        if ( ! $order instanceof \WC_Order || 'cryptoway' !== $order->get_payment_method() ) {
            return;
        }

        if ( $order->has_status( array_merge( OrderManager::SETTLED, [ 'cancelled' ] ) ) ) {
            return;
        }

        $manager = new OrderManager( $order );

        // A retired test-mode order has an invoice number Cryptoway does not know.
        if ( '' === $manager->get_invoice_id() || OrderManager::is_legacy_test_order( $order ) ) {
            return;
        }

        // Without keys a request only produces a refusal and a note on the order.
        if ( ! self::keys_present() ) {
            return;
        }

        // The deadline notification has often resolved the invoice already.
        if ( ! $manager->should_recheck() ) {
            return;
        }

        $manager->sync_status_from_api( 'cron' );
        Stats::flush_cache();
    }

    public function add_interval( array $schedules ): array {
        $schedules[ self::INTERVAL ] = [
            'interval' => 10 * MINUTE_IN_SECONDS,
            'display'  => __( 'Every 10 minutes (Cryptoway)', 'cryptoway-payments' ),
        ];
        return $schedules;
    }

    /** Keep the shared pass scheduled while the gateway is enabled and has keys. */
    public function maybe_schedule(): void {
        $settings = get_option( 'woocommerce_cryptoway_settings', [] );
        $enabled  = 'yes' === ( $settings['enabled'] ?? 'no' ) && self::keys_present();

        if ( $enabled && ! wp_next_scheduled( self::HOOK ) ) {
            wp_schedule_event( time() + 60, self::INTERVAL, self::HOOK );
        }

        if ( ! $enabled ) {
            self::unschedule( false );
        }
    }

    /** Whether both API keys are set. */
    public static function keys_present(): bool {
        $settings = get_option( 'woocommerce_cryptoway_settings', [] );

        return '' !== trim( (string) ( $settings['api_key_id'] ?? '' ) )
            && '' !== trim( (string) ( $settings['api_key_secret'] ?? '' ) );
    }

    /**
     * @param bool $deadlines Also drop the one-off deadline checks (deactivation, uninstall);
     *                        false when the gateway is only switched off.
     */
    public static function unschedule( bool $deadlines = true ): void {
        wp_unschedule_hook( self::HOOK );

        if ( ! $deadlines ) {
            return;
        }

        // The deadline events carry an order id; only wp_unschedule_hook() removes events
        // regardless of their arguments.
        wp_unschedule_hook( self::HOOK_DEADLINE );
    }

    public function run(): void {

        $started = microtime( true );

        if ( ! self::keys_present() ) {
            return;
        }

        // Notifications cannot be verified without the callback key: retry the fetch
        // here, once per pass, if the settings save could not get it.
        if ( '' === CallbackKey::stored() ) {
            $fetched = CallbackKey::refresh();

            if ( ! $fetched['ok'] && function_exists( 'wc_get_logger' ) ) {
                wc_get_logger()->warning(
                    'Scheduled check: could not get the callback key from Cryptoway: ' . $fetched['error'],
                    [ 'source' => 'cryptoway-payments' ]
                );
            }
        }

        $orders = wc_get_orders( [
            'limit'          => self::BATCH,
            'payment_method' => 'cryptoway',
            'status'         => [ 'pending', 'on-hold', 'failed' ],
            'orderby'        => 'date',
            'order'          => 'DESC',
            'date_created'   => '>=' . ( time() - 14 * DAY_IN_SECONDS ),
        ] );

        $checked = 0;

        foreach ( $orders as $order ) {

            // Stop at the time budget: with the API hanging, each request takes about 17 s
            // with retries, and a host limit would kill the pass halfway. The rest stays
            // unpaid and is taken by the next pass.
            if ( microtime( true ) - $started > self::TIME_BUDGET ) {
                if ( function_exists( 'wc_get_logger' ) ) {
                    wc_get_logger()->info(
                        sprintf(
                            'Scheduled check stopped on time: %d of %d orders done. The next pass will take the rest.',
                            $checked,
                            count( $orders )
                        ),
                        [ 'source' => 'cryptoway-payments' ]
                    );
                }
                break;
            }

            if ( ! $order instanceof \WC_Order ) {
                continue;
            }

            $manager = new OrderManager( $order );

            if ( '' === $manager->get_invoice_id() || OrderManager::is_legacy_test_order( $order ) ) {
                continue;
            }

            // A closed invoice no longer changes; see OrderManager::should_recheck().
            if ( ! $manager->should_recheck() ) {
                continue;
            }

            $manager->sync_status_from_api( 'cron' );
            $checked++;
        }

        Stats::flush_cache();
    }
}
