<?php
/**
 * Links a Cryptoway invoice to a WooCommerce order and applies invoice events to it.
 *
 * @package CryptowayPayment
 */

namespace CryptowayPayment;

defined( 'ABSPATH' ) || exit;

class OrderManager {

    public const META_INVOICE_ID       = '_cryptoway_invoice_id';
    public const META_INVOICE_STATUS   = '_cryptoway_invoice_status';
    public const META_PAY_URL          = '_cryptoway_pay_url';
    public const META_INVOICE_AMOUNT   = '_cryptoway_invoice_amount';
    public const META_INVOICE_CURRENCY = '_cryptoway_invoice_currency';
    public const META_SYMBOL           = '_cryptoway_symbol_id';
    public const META_PAID_AMOUNT      = '_cryptoway_paid_amount';
    public const META_TX_HASH          = '_cryptoway_tx_hash';
    public const META_DEADLINE         = '_cryptoway_deadline_at';
    public const META_LAST_SYNC        = '_cryptoway_last_sync';
    public const META_EVENTS           = '_cryptoway_events';
    public const META_UNVERIFIED       = '_cryptoway_unverified';
    public const META_EXTERNAL_ID      = '_cryptoway_external_id';
    public const META_TERMINAL_AT      = '_cryptoway_terminal_at';

    /** Invoice ids the order had before its current one, one meta row each. */
    public const META_PREVIOUS_INVOICE = '_cryptoway_previous_invoice_id';

    /** external_id values the order sent before the current one, one meta row each. */
    public const META_PREVIOUS_EXTERNAL = '_cryptoway_previous_external_id';

    /** Display only: the invoice's target_value_symbol as last read, for notes and the order screen. */
    public const META_TARGET_VALUE = '_cryptoway_target_value_symbol';

    /** Display only: the invoice's current_value as last read, for notes and the order screen. */
    public const META_CURRENT_VALUE = '_cryptoway_current_value';

    /** Meta that describes one invoice and must not carry over to the next one. */
    private const PER_INVOICE_META = [
        self::META_INVOICE_STATUS,
        self::META_PAY_URL,
        self::META_INVOICE_AMOUNT,
        self::META_INVOICE_CURRENCY,
        self::META_SYMBOL,
        self::META_PAID_AMOUNT,
        self::META_TX_HASH,
        self::META_DEADLINE,
        self::META_LAST_SYNC,
        self::META_EVENTS,
        self::META_UNVERIFIED,
        self::META_TERMINAL_AT,
        self::META_TARGET_VALUE,
        self::META_CURRENT_VALUE,
    ];

    /** Invoice states in which money is on the invoice or on its way. */
    private const MONEY_STATES = [ 'executed', 'pending', 'dirty_lock' ];

    /** How many earlier invoices are checked before an order is given up on. */
    private const PREVIOUS_CHECKED = 5;

    /**
     * Flag on orders placed in the retired test mode. Nothing writes it any more; such
     * orders never count as revenue, are not exported and are not looked up at Cryptoway.
     */
    public const META_LEGACY_TEST = '_cryptoway_test';

    public static function is_legacy_test_order( \WC_Abstract_Order $order ): bool {
        return 'yes' === (string) $order->get_meta( self::META_LEGACY_TEST );
    }

    /**
     * Order statuses that close the money question. Cryptoway updates never move such an
     * order: a refunded order moved back to Processing would ship goods already repaid.
     */
    public const SETTLED = [ 'processing', 'completed', 'refunded' ];

    /** Statuses that say the shop handed the money back. */
    public const REFUND_STATUSES = [ 'refunded' ];

    /** Invoice states that do not change on their own any more. */
    private const TERMINAL = [ 'executed', 'expired', 'cancelled' ];

    /** How long a held order on a closed invoice is still re-checked: money can land after the deadline. */
    private const TERMINAL_GRACE = HOUR_IN_SECONDS;

    private \WC_Abstract_Order $order;

    /**
     * The Cryptoway note this manager has written: '' none, 'confirming' the "money arrived,
     * confirming" note, 'other' any other. One manager handles one event, so a follow-up
     * note that would repeat what the event already said is skipped.
     */
    private string $noted = '';

    /** Why the invoice could not be read in this event, for the note that says so. */
    private ?\WP_Error $read_error = null;

    /** Whether this event is a deposit notification (save_deposit_data() was called): notes only. */
    private bool $deposit_event = false;

    public function __construct( \WC_Abstract_Order $order ) {
        $this->order = $order;
    }

    /** Find an order by a Cryptoway invoice id, current or earlier, in any order status. */
    public static function find_by_invoice_id( string $invoice_id ): ?\WC_Order {
        if ( '' === $invoice_id ) {
            return null;
        }

        // The current invoice first, then earlier ones: a late notification for a
        // replaced invoice must still find its order.
        foreach ( [ self::META_INVOICE_ID, self::META_PREVIOUS_INVOICE ] as $key ) {
            foreach ( self::order_ids_by_meta( $key, $invoice_id ) as $id ) {
                $order = wc_get_order( $id );

                if ( $order instanceof \WC_Order
                    && 'cryptoway' === $order->get_payment_method()
                    && ( (string) $order->get_meta( self::META_INVOICE_ID ) === $invoice_id
                        || in_array( $invoice_id, self::meta_values( $order, self::META_PREVIOUS_INVOICE ), true ) ) ) {
                    return $order;
                }
            }
        }

        return null;
    }

    /**
     * Every value stored under a meta key that may have several rows.
     *
     * @return string[]
     */
    private static function meta_values( \WC_Abstract_Order $order, string $key ): array {
        return array_map(
            static fn( $meta ): string => (string) $meta->value,
            (array) $order->get_meta( $key, false )
        );
    }

    /**
     * Ids of the orders whose meta $key equals $value.
     *
     * The meta table is read directly: wc_get_orders() drops meta_query on the posts
     * storage and returns the latest order instead, and only a direct query tells a
     * database failure apart from "no such order".
     *
     * @return int[]
     * @throws \RuntimeException When the query fails: the notification must be re-sent, not answered 404.
     */
    private static function order_ids_by_meta( string $key, string $value ): array {
        global $wpdb;

        $hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
            && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

        // With WP_DEBUG on, a printed database error would turn the 503 into a 200.
        $shown = $wpdb->hide_errors();

        // phpcs:disable WordPress.DB.DirectDatabaseQuery
        $ids = $hpos
            ? $wpdb->get_col( $wpdb->prepare(
                "SELECT order_id FROM {$wpdb->prefix}wc_orders_meta WHERE meta_key = %s AND meta_value = %s ORDER BY order_id DESC LIMIT 10",
                $key,
                $value
            ) )
            : $wpdb->get_col( $wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s ORDER BY post_id DESC LIMIT 10",
                $key,
                $value
            ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery

        $wpdb->show_errors( $shown );

        self::fail_on_database_error();

        return array_map( 'absint', (array) $ids );
    }

    /**
     * @throws \RuntimeException When the last database query failed.
     */
    private static function fail_on_database_error(): void {
        global $wpdb;

        if ( '' !== (string) $wpdb->last_error ) {
            // Caught by WebhookHandler and written to the log only; escaped all the same.
            throw new \RuntimeException( esc_html( 'database error: ' . $wpdb->last_error ) );
        }
    }

    /**
     * external_id for a new invoice: the order id plus a random tail, because Cryptoway
     * requires external_id to be unique across all merchants.
     */
    public static function new_external_id( \WC_Abstract_Order $order ): string {
        return $order->get_id() . '-' . bin2hex( random_bytes( 8 ) );
    }

    /**
     * Find an order by external_id ("<order id>-<random>").
     *
     * An order with a recorded external_id must match it or one of its earlier values;
     * orders from earlier versions have no record and are matched by id alone.
     */
    public static function find_by_external_id( string $external_id ): ?\WC_Order {
        global $wpdb;

        // See order_ids_by_meta(): a printed database error would turn a 503 into a 200.
        $shown = $wpdb->hide_errors();
        $order = wc_get_order( absint( $external_id ) );
        $wpdb->show_errors( $shown );

        if ( ! $order instanceof \WC_Order ) {
            // A missing order and a failed query look alike here; only the second is retried.
            self::fail_on_database_error();
            return null;
        }
        if ( 'cryptoway' !== $order->get_payment_method() ) {
            return null;
        }

        $known = (string) $order->get_meta( self::META_EXTERNAL_ID );

        if ( '' !== $known && $known !== $external_id
            && ! in_array( $external_id, self::meta_values( $order, self::META_PREVIOUS_EXTERNAL ), true ) ) {
            return null;
        }

        return $order;
    }

    /**
     * Give the order a fresh external_id for its next invoice. The caller saves.
     *
     * The old value stays on the order: an invoice whose creation response was lost is
     * known by its external_id alone.
     */
    public function assign_new_external_id(): string {
        $previous = $this->get_external_id();

        if ( '' !== $previous && ! in_array( $previous, self::meta_values( $this->order, self::META_PREVIOUS_EXTERNAL ), true ) ) {
            $this->order->add_meta_data( self::META_PREVIOUS_EXTERNAL, $previous );
        }

        $external_id = self::new_external_id( $this->order );
        $this->order->update_meta_data( self::META_EXTERNAL_ID, $external_id );

        return $external_id;
    }

    /**
     * Move the current invoice id to the earlier ones and clear its per-invoice meta,
     * so the next invoice does not inherit its amount, hash, events or hold flag.
     */
    public function retire_current_invoice(): void {
        $current = $this->get_invoice_id();

        if ( '' !== $current && ! in_array( $current, self::meta_values( $this->order, self::META_PREVIOUS_INVOICE ), true ) ) {
            $this->order->add_meta_data( self::META_PREVIOUS_INVOICE, $current );
        }

        $this->order->delete_meta_data( self::META_INVOICE_ID );

        foreach ( self::PER_INVOICE_META as $key ) {
            $this->order->delete_meta_data( $key );
        }

        $this->order->save();
    }

    /**
     * Whether the order may get a new invoice: not while any of its invoices took money,
     * and not when Cryptoway cannot be asked.
     *
     * @return array{verdict: string, error: ?\WP_Error} verdict: replace | paid | unknown.
     */
    public function check_before_new_invoice(): array {
        $current = $this->get_invoice_id();

        if ( '' !== $current ) {
            $invoice = ApiClient::from_settings()->get_invoice( $current );

            if ( is_wp_error( $invoice ) ) {
                if ( ! self::is_not_found( $invoice ) ) {
                    return [ 'verdict' => 'unknown', 'error' => $invoice ];
                }
            } elseif ( self::invoice_took_money( $invoice ) ) {
                $this->apply_money_invoice( $invoice, 'checkout' );
                return [ 'verdict' => 'paid', 'error' => null ];
            }
        }

        $previous = $this->find_paid_previous_invoice();

        if ( 'unknown' === $previous['state'] ) {
            return [ 'verdict' => 'unknown', 'error' => $previous['error'] ];
        }

        if ( 'money' === $previous['state'] ) {
            $this->adopt_invoice( $previous['invoice'], 'checkout' );
            return [ 'verdict' => 'paid', 'error' => null ];
        }

        return [ 'verdict' => 'replace', 'error' => null ];
    }

    /**
     * Handle a notification for an invoice that is not the order's current one:
     * it becomes current again only if it took money.
     *
     * @param array $deposit Deposit payload that came with the notification, if any.
     * @return string adopted | ignored | unknown (Cryptoway could not be asked).
     */
    public function take_over_invoice( string $invoice_id, string $source, array $deposit = [] ): string {
        $invoice = ApiClient::from_settings()->get_invoice( $invoice_id );

        if ( is_wp_error( $invoice ) ) {
            return self::is_not_found( $invoice ) ? 'ignored' : 'unknown';
        }

        if ( ! self::invoice_took_money( $invoice ) ) {
            return 'ignored';
        }

        $invoice['id'] = $invoice_id;
        $this->adopt_invoice( $invoice, $source, $deposit );

        return 'adopted';
    }

    /**
     * Before the order is given up on, look for money on its earlier invoices.
     *
     * @return string adopted | none | unknown (Cryptoway could not be asked).
     */
    public function recover_previous_payment( string $source ): string {
        $found = $this->find_paid_previous_invoice();

        if ( 'money' !== $found['state'] ) {
            return $found['state'];
        }

        $this->adopt_invoice( $found['invoice'], $source );

        return 'adopted';
    }

    /**
     * Ask Cryptoway about the order's earlier invoices, newest first.
     *
     * @return array{state: string, invoice: ?array, error: ?\WP_Error} state: none | money | unknown.
     */
    private function find_paid_previous_invoice(): array {
        $ids = array_slice( array_reverse( self::meta_values( $this->order, self::META_PREVIOUS_INVOICE ) ), 0, self::PREVIOUS_CHECKED );
        $api = null;

        foreach ( $ids as $id ) {
            if ( '' === $id || $id === $this->get_invoice_id() ) {
                continue;
            }

            $api     = $api ?? ApiClient::from_settings();
            $invoice = $api->get_invoice( $id );

            if ( is_wp_error( $invoice ) ) {
                if ( self::is_not_found( $invoice ) ) {
                    continue;
                }
                return [ 'state' => 'unknown', 'invoice' => null, 'error' => $invoice ];
            }

            if ( self::invoice_took_money( $invoice ) ) {
                $invoice['id'] = $id;
                return [ 'state' => 'money', 'invoice' => $invoice, 'error' => null ];
            }
        }

        return [ 'state' => 'none', 'invoice' => null, 'error' => null ];
    }

    /**
     * Make an earlier invoice that took money the current one and apply it.
     * A settled order is not switched: the extra money needs a person, so it gets a note.
     */
    private function adopt_invoice( array $invoice, string $source, array $deposit = [] ): void {
        $invoice_id = (string) ( $invoice['id'] ?? '' );

        if ( in_array( $this->refresh(), self::SETTLED, true ) ) {
            $this->order->add_order_note( sprintf(
                /* translators: %s - invoice identifier */
                __( 'Cryptoway: money arrived on an earlier payment of this order (%s), but the order is already settled. Check whether the customer paid twice.', 'cryptoway-payments' ),
                $invoice_id
            ) );
            return;
        }

        $this->retire_current_invoice();

        foreach ( (array) $this->order->get_meta( self::META_PREVIOUS_INVOICE, false ) as $meta ) {
            if ( (string) $meta->value === $invoice_id ) {
                $this->order->delete_meta_data_by_mid( $meta->id );
            }
        }

        $this->save_invoice_data( $invoice );

        // Not recorded as known yet, or the status below would be skipped.
        $this->order->update_meta_data( self::META_INVOICE_STATUS, '' );
        $this->order->save();

        if ( $deposit ) {
            $this->save_deposit_data( $deposit );
        }
        $this->record_received( $invoice );

        $this->order->add_order_note( sprintf(
            /* translators: %s - invoice identifier */
            __( 'Cryptoway: money arrived on an earlier payment of this order (%s). The order follows that payment from now on.', 'cryptoway-payments' ),
            $invoice_id
        ) );

        $this->apply_money_invoice( $invoice, $source );
    }

    /**
     * Apply an invoice that took money. A closed or confirming invoice goes through the
     * status path; an open one with part of the money holds the order like a partial deposit.
     */
    private function apply_money_invoice( array $invoice, string $source ): void {
        $status = (string) ( $invoice['status'] ?? '' );

        if ( in_array( $status, array_merge( self::MONEY_STATES, [ 'expired', 'cancelled' ] ), true ) ) {
            $this->apply_invoice_status( $status, $invoice, $source );
            return;
        }

        $this->record_received( $invoice );
        $this->note_partial_payment( $invoice );
    }

    /** Whether Cryptoway answered that it has no such invoice. */
    private static function is_not_found( \WP_Error $error ): bool {
        if ( 'cryptoway_bad_invoice_id' === $error->get_error_code() ) {
            return true;
        }

        $data = $error->get_error_data();

        return is_array( $data ) && 404 === (int) ( $data['status'] ?? 0 );
    }

    /**
     * Whether an invoice read back from Cryptoway holds money or has money on its way:
     * executed, pending, held by the AML check, or coins received.
     */
    public static function invoice_took_money( ?array $invoice ): bool {
        if ( ! is_array( $invoice ) ) {
            return false;
        }

        return in_array( self::invoice_field( $invoice, 'status' ), self::MONEY_STATES, true )
            || '' !== self::received_amount( $invoice );
    }

    /** The total received on an invoice (current_value), or '' when nothing readable has arrived. */
    private static function received_amount( ?array $invoice ): string {
        $paid = self::invoice_field( $invoice, 'current_value' );

        return 1 === self::compare_amounts( $paid, '0' ) ? self::plain_amount( $paid ) : '';
    }

    /** Store what the invoice says has arrived on it, in total. */
    private function record_received( ?array $invoice ): void {
        $received = self::received_amount( $invoice );

        if ( '' === $received ) {
            return;
        }

        $this->order->update_meta_data( self::META_PAID_AMOUNT, $received );

        $symbol = sanitize_text_field( self::invoice_field( $invoice, 'symbol_id' ) );
        if ( '' !== $symbol ) {
            $this->order->update_meta_data( self::META_SYMBOL, $symbol );
        }

        $this->order->save();
    }

    /** A field of an invoice as a string; '' when missing or not a scalar. */
    private static function invoice_field( ?array $invoice, string $key ): string {
        $value = is_array( $invoice ) ? ( $invoice[ $key ] ?? '' ) : '';

        return is_scalar( $value ) ? (string) $value : '';
    }

    /**
     * Compare two decimal amounts exactly, as the API writes them
     * ("20.004661090000000000"): digit strings, no float rounding.
     *
     * @return int|null -1, 0 or 1; null when either value is not a plain decimal.
     */
    public static function compare_amounts( string $a, string $b ): ?int {
        $a = self::split_decimal( $a );
        $b = self::split_decimal( $b );

        if ( null === $a || null === $b ) {
            return null;
        }

        if ( $a[0] !== $b[0] ) {
            return $a[0] <=> $b[0];
        }

        $int  = max( strlen( $a[1] ), strlen( $b[1] ) );
        $frac = max( strlen( $a[2] ), strlen( $b[2] ) );

        $digits_a = str_pad( $a[1], $int, '0', STR_PAD_LEFT ) . str_pad( $a[2], $frac, '0' );
        $digits_b = str_pad( $b[1], $int, '0', STR_PAD_LEFT ) . str_pad( $b[2], $frac, '0' );

        return $a[0] * ( strcmp( $digits_a, $digits_b ) <=> 0 );
    }

    /**
     * Sign, integer digits and fraction digits of a plain decimal, without leading or
     * trailing zeros.
     *
     * @return array{0: int, 1: string, 2: string}|null
     */
    private static function split_decimal( string $value ): ?array {
        if ( ! preg_match( '/^\s*([+-]?)(\d*)(?:\.(\d*))?\s*$/', $value, $m ) || '' === $m[2] . ( $m[3] ?? '' ) ) {
            return null;
        }

        $int  = ltrim( $m[2], '0' );
        $frac = rtrim( $m[3] ?? '', '0' );
        $sign = ( '-' === $m[1] && '' !== $int . $frac ) ? -1 : 1;

        return [ $sign, $int, $frac ];
    }

    /** A decimal without trailing zeros: "10.000000000000000000" -> "10". */
    private static function plain_amount( string $amount ): string {
        $amount = trim( $amount );

        return str_contains( $amount, '.' ) ? rtrim( rtrim( $amount, '0' ), '.' ) : $amount;
    }

    /** Write a Cryptoway note and remember that this event has one. */
    private function add_note( string $note, string $kind = 'other' ): void {
        $this->order->add_order_note( $note );
        $this->noted = $kind;
    }

    /**
     * Change the order status with a Cryptoway note, which WooCommerce writes once with the
     * change (and not at all when the status stays the same).
     */
    private function set_status( string $status, string $note ): void {
        $changes = ! $this->order->has_status( $status );

        $this->order->update_status( $status, $note );

        if ( $changes ) {
            $this->noted = 'other';
        }
    }

    /** "Cryptoway: could not check the payment — <reason>. It will be checked again automatically." */
    private static function read_failed_note( string $reason ): string {
        $reason = rtrim( trim( $reason ), '.' );

        if ( '' === $reason ) {
            $reason = __( 'Cryptoway did not return the invoice', 'cryptoway-payments' );
        }

        return sprintf(
            /* translators: %s: short reason, e.g. "Cryptoway is unreachable" */
            __( 'Cryptoway: could not check the payment — %s. It will be checked again automatically.', 'cryptoway-payments' ),
            $reason
        );
    }

    /**
     * A short reason for the read failure kept by explain_read_failure(), or $fallback when
     * there is none.
     */
    private function read_failure_reason( string $fallback ): string {
        $error = $this->read_error;

        if ( null === $error ) {
            return $fallback;
        }

        $data   = $error->get_error_data();
        $status = is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : 0;

        if ( 'cryptoway_http_error' === $error->get_error_code() || $status >= 500 ) {
            return __( 'Cryptoway is unreachable', 'cryptoway-payments' );
        }

        if ( $status > 0 ) {
            $body   = is_array( $data ) ? json_decode( (string) ( $data['body'] ?? '' ), true ) : null;
            $detail = is_array( $body ) ? ( $body['detail'] ?? '' ) : '';
            $detail = is_scalar( $detail ) ? (string) $detail : (string) wp_json_encode( $detail );
            $detail = sanitize_text_field( $detail );

            // The same test ApiClient uses: keys are bound to the first address they are used from.
            if ( in_array( $status, [ 401, 403 ], true ) ) {
                return 1 === preg_match( '/\bip\b/i', $detail )
                    ? __( "Cryptoway rejected the keys from this server's IP address", 'cryptoway-payments' )
                    : __( 'Cryptoway did not accept the keys', 'cryptoway-payments' );
            }

            // Any other answer: its HTTP status alone, as the other Cryptoway plugins write it.
            return sprintf( 'HTTP %d', $status );
        }

        // Not an HTTP answer (a malformed payment number): the first part of the message.
        $message = explode( ' — ', sanitize_text_field( $error->get_error_message() ) )[0];

        return '' !== $message ? $message : $fallback;
    }

    /**
     * The amounts a note and the order screen show, as the Cryptoway pay page shows them:
     * invoiced is target_value_symbol rounded up ("To pay"), paid is current_value rounded
     * down ("Received") — to the cent for USD stablecoins, to 8 decimals for other coins —
     * and the remainder or overpayment is the difference of those two shown numbers.
     * Display only: every decision uses the exact values.
     *
     * Without current_value the deposit amount from the webhook stands in for paid. It is
     * net of the Cryptoway fee, so it is never set against the invoiced amount: invoiced,
     * remaining and overpaid stay empty then.
     *
     * A paid amount above zero that would round down to nothing (dust, e.g. 0.004 USDT) is
     * shown exactly instead of as "0.00", and the remainder is taken from that exact figure,
     * so the numbers still add up.
     *
     * Without the coin the pay page's rounding is unknown: paid is shown alone then, too.
     *
     * @param array|null $invoice The invoice read back from Cryptoway; the stored copy is used without it.
     * @return array{coin: string, base: string, invoiced: string, paid: string, rest: string, over: string}
     *         Empty strings for what is not known or is zero (rest, over). coin: coin and network,
     *         for the invoiced amount; base: the coin alone, for a paid amount shown on its own.
     */
    public function shown_amounts( ?array $invoice = null ): array {
        $symbol = sanitize_text_field( self::invoice_field( $invoice, 'symbol_id' ) );
        $symbol = '' !== $symbol ? $symbol : $this->get_symbol();

        $target = self::positive_amount( self::invoice_field( $invoice, 'target_value_symbol' ) )
            ?? self::positive_amount( (string) $this->order->get_meta( self::META_TARGET_VALUE ) );
        $paid   = self::positive_amount( self::invoice_field( $invoice, 'current_value' ) )
            ?? self::positive_amount( (string) $this->order->get_meta( self::META_CURRENT_VALUE ) );

        $out = [
            'coin'     => '' !== $symbol ? Coins::note_label( $symbol ) : '',
            'base'     => '' !== $symbol ? Coins::note_coin( $symbol ) : '',
            'invoiced' => '',
            'paid'     => '',
            'rest'     => '',
            'over'     => '',
        ];

        if ( '' === $symbol ) {
            $target = null;
        }

        $places = Coins::is_usd_stable( $symbol ) ? 2 : 8;

        if ( null === $paid ) {
            $deposit = self::positive_amount( (string) $this->order->get_meta( self::META_PAID_AMOUNT ) );

            if ( null !== $deposit ) {
                [ $deposit_digits, $deposit_places ] = self::paid_digits( $deposit, $places );
                $out['paid'] = self::format_digits( $deposit_digits, $deposit_places );
                return $out;
            }
        }

        $invoiced_digits = null !== $target ? self::scaled_digits( $target, $places, true ) : null;
        $paid_digits     = null;
        $paid_places     = $places;

        if ( null !== $paid ) {
            [ $paid_digits, $paid_places ] = self::paid_digits( $paid, $places );
        }

        if ( null !== $invoiced_digits && null !== $paid_digits ) {
            // Both in the finer scale: equal unless the paid amount is dust shown exactly.
            $invoiced_scaled = $invoiced_digits . str_repeat( '0', $paid_places - $places );

            // Enough by the exact amounts, less only after rounding in opposite directions:
            // shown as paid in full, not as a remainder of one cent.
            if ( self::compare_digits( $paid_digits, $invoiced_scaled ) < 0 && ( self::compare_amounts( $paid, $target ) ?? -1 ) >= 0 ) {
                $paid_digits     = $invoiced_digits;
                $paid_places     = $places;
                $invoiced_scaled = $invoiced_digits;
            }

            $side = self::compare_digits( $paid_digits, $invoiced_scaled );

            if ( $side < 0 ) {
                $out['rest'] = self::format_digits( self::subtract_digits( $invoiced_scaled, $paid_digits ), $paid_places );
            } elseif ( $side > 0 ) {
                $out['over'] = self::format_digits( self::subtract_digits( $paid_digits, $invoiced_scaled ), $paid_places );
            }
        }

        $out['invoiced'] = null !== $invoiced_digits ? self::format_digits( $invoiced_digits, $places ) : '';
        $out['paid']     = null !== $paid_digits ? self::format_digits( $paid_digits, $paid_places ) : '';

        return $out;
    }

    /**
     * A paid amount above zero as shown digits and their places: rounded down to $places, or,
     * when that would show nothing (dust), exact to its own last decimal.
     *
     * @return array{0: string, 1: int} Digits in units of 10^-places, and the places.
     */
    private static function paid_digits( string $amount, int $places ): array {
        $digits = self::scaled_digits( $amount, $places, false );

        if ( '0' !== $digits ) {
            return [ $digits, $places ];
        }

        $exact = max( $places, strlen( ( self::split_decimal( $amount ) ?? [ 1, '', '' ] )[2] ) );

        return [ self::scaled_digits( $amount, $exact, false ), $exact ];
    }

    /**
     * The amounts as a note phrase: "invoiced 14.39 USDT (BEP20), paid 7.15, remaining 7.24";
     * '' when neither amount is known.
     */
    private static function amounts_phrase( array $amounts ): string {
        $invoiced = self::with_coin( $amounts['invoiced'], $amounts['coin'] );

        if ( '' !== $amounts['invoiced'] && '' !== $amounts['paid'] ) {
            if ( '' !== $amounts['rest'] ) {
                /* translators: 1: invoiced amount with coin, 2: paid amount, 3: remaining amount */
                return sprintf( __( 'invoiced %1$s, paid %2$s, remaining %3$s', 'cryptoway-payments' ), $invoiced, $amounts['paid'], $amounts['rest'] );
            }

            if ( '' !== $amounts['over'] ) {
                /* translators: 1: invoiced amount with coin, 2: paid amount, 3: overpaid amount */
                return sprintf( __( 'invoiced %1$s, paid %2$s, overpaid %3$s', 'cryptoway-payments' ), $invoiced, $amounts['paid'], $amounts['over'] );
            }

            /* translators: 1: invoiced amount with coin, 2: paid amount */
            return sprintf( __( 'invoiced %1$s, paid %2$s', 'cryptoway-payments' ), $invoiced, $amounts['paid'] );
        }

        if ( '' !== $amounts['invoiced'] ) {
            /* translators: %s: invoiced amount with coin */
            return sprintf( __( 'invoiced %s', 'cryptoway-payments' ), $invoiced );
        }

        if ( '' !== $amounts['paid'] ) {
            /* translators: %s: paid amount with coin */
            return sprintf( __( 'paid %s', 'cryptoway-payments' ), self::with_coin( $amounts['paid'], $amounts['base'] ) );
        }

        return '';
    }

    /**
     * Rows for the Cryptoway box on the order screen: invoiced and paid, and the remainder
     * or overpayment when there is one.
     *
     * @return array<string, string> Label => plain-text value.
     */
    public function amount_rows(): array {
        $amounts = $this->shown_amounts();
        $rows    = [];

        if ( '' !== $amounts['invoiced'] ) {
            $rows[ _x( 'Invoiced', 'order screen amount', 'cryptoway-payments' ) ] = self::with_coin( $amounts['invoiced'], $amounts['coin'] );
        }
        if ( '' !== $amounts['paid'] ) {
            $rows[ _x( 'Paid', 'order screen amount', 'cryptoway-payments' ) ] = '' !== $amounts['invoiced']
                ? $amounts['paid']
                : self::with_coin( $amounts['paid'], $amounts['base'] );
        }
        if ( '' !== $amounts['rest'] ) {
            $rows[ _x( 'Remaining', 'order screen amount', 'cryptoway-payments' ) ] = $amounts['rest'];
        }
        if ( '' !== $amounts['over'] ) {
            $rows[ _x( 'Overpaid', 'order screen amount', 'cryptoway-payments' ) ] = $amounts['over'];
        }

        return $rows;
    }

    private static function with_coin( string $amount, string $coin ): string {
        return trim( $amount . ' ' . $coin );
    }

    /** The first letter in upper case, for a phrase that starts a sentence. */
    private static function sentence_case( string $text ): string {
        if ( '' === $text ) {
            return '';
        }

        return function_exists( 'mb_strtoupper' )
            ? mb_strtoupper( mb_substr( $text, 0, 1 ) ) . mb_substr( $text, 1 )
            : ucfirst( $text );
    }

    /** A plain decimal above zero, trimmed; null for anything else. */
    private static function positive_amount( string $value ): ?string {
        $parts = self::split_decimal( $value );

        if ( null === $parts || 1 !== $parts[0] || '' === $parts[1] . $parts[2] ) {
            return null;
        }

        return trim( $value );
    }

    /**
     * A plain non-negative decimal as integer digits in units of 10^-$places, rounded up or
     * down: ("14.38007052", 2, up) -> "1439". Exact digit arithmetic, no float.
     */
    private static function scaled_digits( string $amount, int $places, bool $up ): string {
        $parts  = self::split_decimal( $amount ) ?? [ 1, '', '' ];
        $frac   = str_pad( $parts[2], $places, '0' );
        $digits = ltrim( $parts[1] . substr( $frac, 0, $places ), '0' );
        $digits = '' === $digits ? '0' : $digits;

        if ( $up && '' !== trim( (string) substr( $frac, $places ), '0' ) ) {
            $digits = self::add_one( $digits );
        }

        return $digits;
    }

    /** "1439" + 1 -> "1440", on digit strings. */
    private static function add_one( string $digits ): string {
        $i = strlen( $digits ) - 1;

        while ( $i >= 0 && '9' === $digits[ $i ] ) {
            $digits[ $i ] = '0';
            --$i;
        }

        return $i < 0 ? '1' . $digits : substr_replace( $digits, (string) ( (int) $digits[ $i ] + 1 ), $i, 1 );
    }

    /** Compare digit strings without leading zeros. */
    private static function compare_digits( string $a, string $b ): int {
        return strlen( $a ) <=> strlen( $b ) ?: strcmp( $a, $b ) <=> 0;
    }

    /** $a - $b on digit strings, $a not below $b. */
    private static function subtract_digits( string $a, string $b ): string {
        $b      = str_pad( $b, strlen( $a ), '0', STR_PAD_LEFT );
        $out    = '';
        $borrow = 0;

        for ( $i = strlen( $a ) - 1; $i >= 0; $i-- ) {
            $d = (int) $a[ $i ] - (int) $b[ $i ] - $borrow;
            $borrow = $d < 0 ? 1 : 0;
            $out    = (string) ( $d + 10 * $borrow ) . $out;
        }

        $out = ltrim( $out, '0' );

        return '' === $out ? '0' : $out;
    }

    /**
     * Digits in units of 10^-$places as a shown amount: two places are kept ("15.00"),
     * eight places lose their trailing zeros ("0.0023").
     */
    private static function format_digits( string $digits, int $places ): string {
        $digits = str_pad( $digits, $places + 1, '0', STR_PAD_LEFT );
        $amount = substr( $digits, 0, -$places ) . '.' . substr( $digits, -$places );

        return 2 === $places ? $amount : rtrim( rtrim( $amount, '0' ), '.' );
    }

    public function get_order(): \WC_Abstract_Order {
        return $this->order;
    }

    public function get_external_id(): string {
        return (string) $this->order->get_meta( self::META_EXTERNAL_ID );
    }

    public function save_invoice_data( array $invoice ): void {
        $this->order->update_meta_data( self::META_INVOICE_ID,     (string) ( $invoice['id'] ?? '' ) );
        $this->order->update_meta_data( self::META_INVOICE_STATUS, (string) ( $invoice['status'] ?? '' ) );
        $this->order->update_meta_data( self::META_PAY_URL,        (string) ( $invoice['pay_url'] ?? '' ) );

        if ( isset( $invoice['target_value_fiat'] ) ) {
            $this->order->update_meta_data( self::META_INVOICE_AMOUNT, (string) $invoice['target_value_fiat'] );
        }
        if ( ! empty( $invoice['target_currency_fiat'] ) ) {
            $this->order->update_meta_data( self::META_INVOICE_CURRENCY, strtoupper( (string) $invoice['target_currency_fiat'] ) );
        }
        if ( ! empty( $invoice['deadline_at'] ) ) {
            $this->order->update_meta_data( self::META_DEADLINE, (string) $invoice['deadline_at'] );

            // Check the invoice right after it expires instead of waiting for the next pass.
            Cron::schedule_deadline_check( $this->order->get_id(), (string) $invoice['deadline_at'] );
        }
        if ( ! empty( $invoice['symbol_id'] ) ) {
            $this->order->update_meta_data( self::META_SYMBOL, (string) $invoice['symbol_id'] );
        }

        $this->remember_amounts( $invoice );

        $this->order->save();
    }

    /**
     * Keep the invoice's coin and coin amounts for notes and the order screen. Display
     * only; the caller saves.
     */
    private function remember_amounts( ?array $invoice ): void {
        $symbol = sanitize_text_field( self::invoice_field( $invoice, 'symbol_id' ) );

        if ( '' !== $symbol ) {
            $this->order->update_meta_data( self::META_SYMBOL, $symbol );
        }

        foreach ( [
            'target_value_symbol' => self::META_TARGET_VALUE,
            'current_value'       => self::META_CURRENT_VALUE,
        ] as $field => $key ) {
            $value = self::invoice_field( $invoice, $field );

            if ( null !== self::split_decimal( $value ) ) {
                $this->order->update_meta_data( $key, self::plain_amount( $value ) );
            }
        }
    }

    /**
     * A coin amount for display: "19.90997179" instead of "19.909971790000000000".
     * Non-numeric input is returned sanitised.
     */
    public static function tidy_amount( string $amount ): string {
        $amount = sanitize_text_field( $amount );

        if ( ! is_numeric( $amount ) ) {
            return $amount;
        }

        return rtrim( rtrim( number_format( (float) $amount, 8, '.', '' ), '0' ), '.' );
    }

    /** Deposit data from a webhook: coin, amount, transaction hash. */
    public function save_deposit_data( array $payload ): void {
        // For the notes only: the deposit handler writes this event's money note after the invoice status.
        $this->deposit_event = true;

        if ( ! empty( $payload['symbol_id'] ) ) {
            $this->order->update_meta_data( self::META_SYMBOL, sanitize_text_field( (string) $payload['symbol_id'] ) );
        }
        if ( isset( $payload['amount'] ) ) {
            $this->order->update_meta_data( self::META_PAID_AMOUNT, self::tidy_amount( (string) $payload['amount'] ) );
        }

        $hash = $payload['blockchain_data']['hash'] ?? '';
        if ( '' !== $hash ) {
            $this->order->update_meta_data( self::META_TX_HASH, sanitize_text_field( (string) $hash ) );
        }

        $this->order->save();
    }

    /**
     * Apply an invoice status to the order.
     *
     * @param string     $invoice_status Status: active|executed|expired|cancelled.
     * @param array|null $invoice        Full invoice object, if available — for amount verification.
     * @param string     $source         Where it came from: webhook|cron|manual|checkout.
     */
    public function apply_invoice_status( string $invoice_status, ?array $invoice = null, string $source = 'webhook' ): void {

        $invoice_id = $this->get_invoice_id();

        if ( ! $this->acquire_lock( $invoice_id ) ) {
            // Another handler for this invoice is running: a second payment_complete()
            // would send the emails and reduce stock twice.
            return;
        }

        try {
            $previous = $this->get_invoice_status();
            $this->order->update_meta_data( self::META_LAST_SYNC, gmdate( 'c' ) );
            $this->remember_amounts( $invoice );

            // When the invoice closed, for should_recheck().
            if ( in_array( $invoice_status, self::TERMINAL, true )
                && '' === (string) $this->order->get_meta( self::META_TERMINAL_AT ) ) {
                $this->order->update_meta_data( self::META_TERMINAL_AT, (string) time() );
            }
            $this->order->save();

            // A customer paying again must get the closed invoice's outcome applied,
            // even if it was recorded before.
            $repeat = 'checkout' === $source && in_array( $invoice_status, self::TERMINAL, true );

            if ( $previous === $invoice_status && 'manual' !== $source && ! $repeat && ! $this->needs_verification() ) {
                return;
            }

            switch ( $invoice_status ) {

                case 'executed':
                    $this->handle_executed( $invoice, $previous );
                    break;

                case 'expired':
                case 'cancelled':
                    $this->handle_terminal( $invoice_status, $invoice );
                    break;

                case 'dirty_lock':
                    // Deposit held by the AML check: the order needs a manual review.
                    // A settled order only gets a note.
                    $status = $this->refresh();
                    $held   = __( 'Cryptoway: the payment is held by the AML check, do not ship until Cryptoway decides.', 'cryptoway-payments' );

                    if ( in_array( $status, self::SETTLED, true ) ) {
                        $this->add_note(
                            __( 'Cryptoway: the payment is held by a security check at Cryptoway. The order is already settled — its status was left unchanged.', 'cryptoway-payments' )
                        );
                    } elseif ( 'on-hold' === $status ) {
                        $this->add_note( $held );
                    } else {
                        $this->set_status( 'on-hold', $held );
                    }
                    break;

                case 'pending':
                    // A deposit that leaves the confirming invoice short: the deposit handler's
                    // note_partial_payment(), called next, writes this event's one note.
                    if ( $this->deposit_event && is_array( $invoice ) && ! $this->invoice_is_covered( $invoice ) ) {
                        break;
                    }

                    $this->add_note( __( 'Cryptoway: money arrived, confirming.', 'cryptoway-payments' ), 'confirming' );
                    break;

                case 'active':
                default:
                    break;
            }

            // The stored status records what was applied, so it is written after the
            // switch: if anything above fails, the re-delivered event is applied again.
            $this->order->update_meta_data( self::META_INVOICE_STATUS, $invoice_status );
            $this->order->save();
        } finally {
            $this->release_lock( $invoice_id );
        }
    }

    /**
     * @param array|null $invoice  Full invoice object, if available.
     * @param string     $previous Invoice status stored before this event.
     */
    private function handle_executed( ?array $invoice, string $previous = '' ): void {

        // Status from the database: another request may have paid the order after this
        // one loaded it, and the lock alone does not prevent acting on that stale copy.
        $status = $this->refresh();

        // A refund status on an order that was never paid, never seen as executed and
        // never held is not a refund: the payment is handled as a late one.
        $never_paid_refund = in_array( $status, self::REFUND_STATUSES, true )
            && ! $this->was_paid()
            && 'executed' !== $previous
            && ! $this->needs_verification();

        if ( in_array( $status, self::SETTLED, true ) && ! $never_paid_refund ) {
            // A refund stands. Note the payment once: a manual re-check of an invoice
            // already known as executed adds its own note.
            if ( 'refunded' === $status && ( 'executed' !== $previous || $this->needs_verification() ) ) {
                $this->add_note(
                    __( 'Cryptoway: the payment was reported as executed, but the order has already been refunded. Its status was left unchanged.', 'cryptoway-payments' )
                );
            }
            $this->clear_unverified();
            return;
        }

        // Never confirm on the status alone. An invoice read back as not executed
        // means the full amount has not arrived.
        if ( is_array( $invoice ) && ! empty( $invoice['status'] ) && 'executed' !== (string) $invoice['status'] ) {
            $this->mark_unverified( __( 'Cryptoway has not closed the invoice yet', 'cryptoway-payments' ) );
            return;
        }

        // Without the invoice amount (API unreachable, or a 2xx body that is not an
        // invoice) the stored checkout amount would pass the check on its own: hold instead.
        if ( ! is_array( $invoice ) || '' === (string) ( $invoice['target_value_fiat'] ?? '' ) ) {
            $this->mark_unverified(
                is_array( $invoice )
                    ? __( 'Cryptoway did not return the invoice amount', 'cryptoway-payments' )
                    : $this->read_failure_reason( __( 'Cryptoway did not return the invoice', 'cryptoway-payments' ) )
            );
            return;
        }

        $mismatch = $this->check_amount( $invoice );

        if ( null !== $mismatch ) {
            $this->clear_unverified();
            $this->set_status( 'on-hold', $mismatch );
            return;
        }

        // Executed with fewer coins than asked is an underpayment. Both amounts are in
        // coin units and include markup and fee; when either is missing nothing is decided.
        $short = $this->coin_shortfall_note( $invoice );

        if ( '' !== $short ) {
            $this->clear_unverified();

            if ( 'on-hold' === $status ) {
                $this->add_note( $short );
            } else {
                $this->set_status( 'on-hold', $short );
            }
            return;
        }

        $this->clear_unverified();

        // WooCommerce may have cancelled the order while the customer was paying, and
        // the stock is already back: hold it for a person instead of completing it.
        if ( in_array( $status, [ 'cancelled', 'failed' ], true ) || $never_paid_refund ) {
            $this->set_status(
                'on-hold',
                $never_paid_refund
                    ? __( 'Cryptoway: payment arrived for an order that was marked as refunded before the payment was complete. The money is with the shop — check it before doing anything else.', 'cryptoway-payments' )
                    : $this->late_payment_note( $invoice )
            );

            if ( $never_paid_refund && function_exists( 'wc_get_logger' ) ) {
                wc_get_logger()->warning(
                    sprintf( 'Order #%d: payment for invoice %s arrived after the order was marked refunded without ever being paid.', $this->order->get_id(), $this->get_invoice_id() ),
                    [ 'source' => 'cryptoway-payments' ]
                );
            }
            return;
        }

        // Setting an order to Refunded by hand records a refund. Completing the order with
        // it would show "fully refunded" totals, so a person deletes that refund first.
        $refunded = (float) $this->order->get_total_refunded();
        if ( $refunded > 0 ) {
            $note = sprintf(
                /* translators: %s: refunded amount with currency */
                __( 'Cryptoway: the payment is confirmed, but WooCommerce has a refund of %s recorded on this order. Delete that refund by hand, then check the payment again to complete the order.', 'cryptoway-payments' ),
                wc_format_decimal( $refunded, 2 ) . ' ' . $this->order->get_currency()
            );
            if ( 'on-hold' === $status ) {
                $this->add_note( $note );
            } else {
                $this->set_status( 'on-hold', $note );
            }
            return;
        }

        $invoice_id = $this->get_invoice_id();

        $this->order->payment_complete( $invoice_id );

        $this->add_note( $this->confirmed_note( $invoice ) );
    }

    /** The note for a confirmed payment: what was invoiced and paid, and any overpayment. */
    private function confirmed_note( ?array $invoice ): string {
        $amounts = $this->shown_amounts( $invoice );
        $phrase  = self::amounts_phrase( $amounts );

        if ( '' === $phrase ) {
            return __( 'Cryptoway: payment confirmed.', 'cryptoway-payments' );
        }

        if ( '' !== $amounts['over'] && $this->is_overpaid( $invoice ) ) {
            return sprintf(
                /* translators: %s: "invoiced 14.39 USDT (BEP20), paid 15.00, overpaid 0.61" */
                __( 'Cryptoway: %s. Payment confirmed, refund the overpayment to the customer in the Cryptoway account.', 'cryptoway-payments' ),
                $phrase
            );
        }

        return sprintf(
            /* translators: %s: "invoiced 14.39 USDT (BEP20), paid 14.39" */
            __( 'Cryptoway: %s. Payment confirmed.', 'cryptoway-payments' ),
            $phrase
        );
    }

    /** The note for money that arrived after the order was cancelled: the same words in every Cryptoway plugin. */
    private function late_payment_note( ?array $invoice ): string {
        $phrase = self::amounts_phrase( $this->shown_amounts( $invoice ) );

        if ( '' === $phrase ) {
            return __( 'Cryptoway: payment after the time ran out.', 'cryptoway-payments' );
        }

        return sprintf(
            /* translators: %s: "Invoiced 14.39 USDT (BEP20), paid 14.39" */
            __( 'Cryptoway: payment after the time ran out. %s.', 'cryptoway-payments' ),
            self::sentence_case( $phrase )
        );
    }

    /** Share over the asked amount from which an overpayment is noted. */
    private const OVERPAYMENT_THRESHOLD = 0.01;

    /**
     * Whether the overpayment is worth refunding. Wallets round the amount up, so the test
     * is proportional rather than any excess at all.
     */
    private function is_overpaid( ?array $invoice ): bool {

        if ( ! is_array( $invoice ) ) {
            return false;
        }

        $target = (string) ( $invoice['target_value_symbol'] ?? '' );
        $paid   = (string) ( $invoice['current_value'] ?? '' );

        if ( ! is_numeric( $target ) || ! is_numeric( $paid ) || (float) $target <= 0 ) {
            return false;
        }

        $excess = (float) $paid - (float) $target;

        if ( $excess <= 0 ) {
            return false;
        }

        // One step of the coin's precision is rounding the customer could not avoid
        // (5.00046 sent as 5.1 on a one-decimal coin), not an overpayment.
        $precision = $invoice['target_wallet']['symbol']['precision'] ?? null;

        if ( is_numeric( $precision ) && $excess <= pow( 10, -(int) $precision ) + 1e-9 ) {
            return false;
        }

        return ( $excess / (float) $target ) >= self::OVERPAYMENT_THRESHOLD;
    }

    /**
     * Money arrived but does not cover the invoice yet: put the order on hold at once,
     * so the merchant sees that money is involved.
     *
     * @param array|null $invoice The invoice read back from Cryptoway, when at hand (for the amounts in the note).
     */
    public function note_partial_payment( ?array $invoice = null ): void {

        // The rest may already have confirmed the order; the status comes from the database.
        $status = $this->refresh();

        if ( in_array( $status, self::SETTLED, true ) ) {
            $this->add_note(
                __( 'Cryptoway: a deposit notification arrived for an order that is already settled. Its status was left unchanged.', 'cryptoway-payments' )
            );
            return;
        }

        if ( 'on-hold' === $status ) {
            // A note this event already wrote (the closed invoice, the AML hold) has said it.
            if ( 'other' !== $this->noted ) {
                $this->add_note( $this->partial_payment_note( $invoice ) );
            }
            return;
        }

        // The status change carries the note, so it is written once.
        $this->set_status( 'on-hold', $this->partial_payment_note( $invoice ) );
    }

    /** The note for money that does not cover the invoice. */
    private function partial_payment_note( ?array $invoice ): string {
        $invoice_status = self::invoice_field( $invoice, 'status' );

        // The invoice has closed meanwhile: the rest will not come on it.
        if ( in_array( $invoice_status, [ 'expired', 'cancelled' ], true ) ) {
            return $this->closed_with_money_note( $invoice_status, $invoice );
        }

        $phrase = self::amounts_phrase( $this->shown_amounts( $invoice ) );

        if ( '' === $phrase ) {
            return __( 'Cryptoway: money arrived, but not the full amount. The order is waiting for the rest.', 'cryptoway-payments' );
        }

        return sprintf(
            /* translators: %s: "invoiced 14.39 USDT (BEP20), paid 7.15, remaining 7.24" */
            __( 'Cryptoway: %s. The order is waiting for the rest.', 'cryptoway-payments' ),
            $phrase
        );
    }

    /**
     * The full amount is in, but Cryptoway has not closed the invoice yet. Only a note:
     * the invoice notification or the scheduled check completes the order.
     */
    public function note_awaiting_confirmation(): void {

        // Said already: by this event, or by the "pending" status recorded for the invoice.
        if ( '' !== $this->noted || 'pending' === $this->get_invoice_status() ) {
            return;
        }

        $this->add_note( __( 'Cryptoway: money arrived, confirming.', 'cryptoway-payments' ), 'confirming' );
    }

    /**
     * Whether the coins on the invoice cover what it asks for. Both figures are in coin
     * units; when either is missing the answer is "not covered".
     */
    public function invoice_is_covered( ?array $invoice ): bool {

        if ( ! is_array( $invoice ) ) {
            return false;
        }

        $target = (string) ( $invoice['target_value_symbol'] ?? '' );
        $paid   = (string) ( $invoice['current_value'] ?? '' );

        if ( ! is_numeric( $target ) || ! is_numeric( $paid ) ) {
            return false;
        }

        if ( (float) $target <= 0 ) {
            return false;
        }

        // A hair of tolerance for binary rounding, not for missing money.
        return ( (float) $paid ) + 0.00000001 >= (float) $target;
    }

    /**
     * Money arrived, but the invoice status could not be read.
     *
     * @param \WP_Error|null $error Why the invoice could not be read, for the note.
     */
    public function note_deposit_unconfirmed( ?\WP_Error $error = null ): void {

        if ( in_array( $this->refresh(), self::SETTLED, true ) ) {
            $this->add_note(
                __( 'Cryptoway: money arrived for an order that is already settled, and the invoice state could not be checked right now. Its status was left unchanged.', 'cryptoway-payments' )
            );
            return;
        }

        if ( null !== $error ) {
            $this->explain_read_failure( $error );
        }

        // Every deposit gets its note, even on an order already waiting for the check.
        $this->mark_unverified( $this->read_failure_reason( __( 'Cryptoway did not return the invoice', 'cryptoway-payments' ) ), true );
    }

    /**
     * Keep why the invoice could not be read, so the note of this event can say it.
     * Nothing is decided on it.
     */
    public function explain_read_failure( \WP_Error $error ): void {
        $this->read_error = $error;
    }

    /**
     * The note for an executed invoice with fewer coins than it asked for.
     *
     * @return string Note text, or '' when the amounts cover the invoice or either is missing.
     */
    private function coin_shortfall_note( ?array $invoice ): string {

        $target = self::invoice_field( $invoice, 'target_value_symbol' );
        $paid   = self::invoice_field( $invoice, 'current_value' );

        if ( -1 !== self::compare_amounts( $paid, $target ) ) {
            return '';
        }

        $phrase = self::amounts_phrase( $this->shown_amounts( $invoice ) );

        return sprintf(
            /* translators: %s: "invoiced 14.39 USDT (BEP20), paid 7.15, remaining 7.24" */
            __( 'Cryptoway: %s. The invoice was closed short — settle it by hand.', 'cryptoway-payments' ),
            $phrase
        );
    }

    /**
     * The invoice expired or was cancelled: cancel the order, unless it is already settled
     * or money has arrived for it.
     *
     * @param string     $invoice_status expired | cancelled.
     * @param array|null $invoice        The invoice read back from Cryptoway, when at hand.
     */
    private function handle_terminal( string $invoice_status, ?array $invoice = null ): void {

        if ( in_array( $this->refresh(), self::SETTLED, true ) ) {
            $this->add_note(
                ( 'cancelled' === $invoice_status
                    ? __( 'Cryptoway: the invoice was cancelled.', 'cryptoway-payments' )
                    : __( 'Cryptoway: the time to pay has run out.', 'cryptoway-payments' ) )
                . ' ' . __( 'The order is already paid or refunded, its status was left unchanged.', 'cryptoway-payments' )
            );
            return;
        }

        // An order with money on it is never cancelled: it goes on hold with the amount.
        // current_value counts even if a deposit notification was missed; the stored
        // deposit amount is the fallback when the invoice is not at hand.
        $received = self::received_amount( $invoice );

        if ( '' !== $received ) {
            $this->record_received( $invoice );
        } elseif ( $this->has_partial_payment() ) {
            $received = (string) $this->order->get_meta( self::META_PAID_AMOUNT );
        }

        if ( '' !== $received ) {

            // Also on an order already cancelled: the money is on the closed invoice, with Cryptoway.
            $note = $this->closed_with_money_note( $invoice_status, $invoice );

            if ( $this->order->has_status( 'on-hold' ) ) {
                $this->add_note( $note );
                return;
            }

            $this->set_status( 'on-hold', $note );
            return;
        }

        if ( $this->order->has_status( 'cancelled' ) ) {
            return;
        }

        $this->set_status(
            'cancelled',
            'cancelled' === $invoice_status
                ? __( 'Cryptoway: the invoice was cancelled, nothing was paid.', 'cryptoway-payments' )
                : __( 'Cryptoway: the time to pay ran out, nothing was paid.', 'cryptoway-payments' )
        );
    }

    /**
     * The note for money on an invoice that expired or was cancelled, whatever the order's
     * status: the same words in every Cryptoway plugin.
     *
     * @param string     $invoice_status expired | cancelled.
     * @param array|null $invoice        The invoice read back from Cryptoway, when at hand.
     */
    private function closed_with_money_note( string $invoice_status, ?array $invoice ): string {
        $phrase = self::sentence_case( self::amounts_phrase( $this->shown_amounts( $invoice ) ) );

        if ( 'cancelled' === $invoice_status ) {
            return '' === $phrase
                ? __( 'Cryptoway: the invoice was cancelled. The money is with Cryptoway — settle it by hand.', 'cryptoway-payments' )
                : sprintf(
                    /* translators: %s: "Invoiced 14.39 USDT (BEP20), paid 7.15, remaining 7.24" */
                    __( 'Cryptoway: the invoice was cancelled. %s. The money is with Cryptoway — settle it by hand.', 'cryptoway-payments' ),
                    $phrase
                );
        }

        return '' === $phrase
            ? __( 'Cryptoway: the time to pay ran out. The money is with Cryptoway — settle it by hand.', 'cryptoway-payments' )
            : sprintf(
                /* translators: %s: "Invoiced 14.39 USDT (BEP20), paid 7.15, remaining 7.24" */
                __( 'Cryptoway: the time to pay ran out. %s. The money is with Cryptoway — settle it by hand.', 'cryptoway-payments' ),
                $phrase
            );
    }

    /** Whether a deposit amount is stored on the order. */
    private function has_partial_payment(): bool {

        $paid = (float) $this->order->get_meta( self::META_PAID_AMOUNT );

        return $paid > 0;
    }

    /** The order is waiting until the amount can be verified with Cryptoway. */
    public function needs_verification(): bool {
        return 'yes' === (string) $this->order->get_meta( self::META_UNVERIFIED );
    }

    /**
     * Whether the scheduled check should still ask about this order: always while the
     * invoice is open; once it is closed, only while the order is held and for
     * TERMINAL_GRACE after closing.
     */
    public function should_recheck(): bool {

        $status = (string) $this->order->get_meta( self::META_INVOICE_STATUS );

        if ( ! in_array( $status, self::TERMINAL, true ) ) {
            return true;
        }

        if ( ! $this->needs_verification() ) {
            return false;
        }

        return ( time() - $this->terminal_since( $status ) ) < self::TERMINAL_GRACE;
    }

    /**
     * When the invoice closed, as a timestamp. Orders without a record use the deadline
     * of an expired invoice, or now.
     */
    private function terminal_since( string $status ): int {

        $stamp = (int) $this->order->get_meta( self::META_TERMINAL_AT );

        if ( $stamp > 0 ) {
            return $stamp;
        }

        if ( 'expired' === $status ) {
            $deadline = strtotime( (string) $this->order->get_meta( self::META_DEADLINE ) );

            if ( false !== $deadline && $deadline > 0 ) {
                $this->order->update_meta_data( self::META_TERMINAL_AT, (string) $deadline );
                $this->order->save();
                return $deadline;
            }
        }

        $now = time();
        $this->order->update_meta_data( self::META_TERMINAL_AT, (string) $now );
        $this->order->save();

        return $now;
    }

    /**
     * @param string $reason Why the payment could not be checked, for the note.
     * @param bool   $repeat Note it even when the order already waits for the check.
     */
    private function mark_unverified( string $reason, bool $repeat = false ): void {

        // A settled order is not put back in play by an event that cannot be verified;
        // a note is enough, or the hold flag would stick to the order for good.
        $status = $this->refresh();

        if ( in_array( $status, self::SETTLED, true ) ) {
            $this->add_note(
                __( 'Cryptoway: an event for this payment could not be verified, but the order is already settled. Its status was left unchanged.', 'cryptoway-payments' )
            );
            return;
        }

        // Read before the flag is set: a held order already waiting for the check was told so.
        $waiting = $this->needs_verification();

        $this->order->update_meta_data( self::META_UNVERIFIED, 'yes' );
        $this->order->save();

        $note = self::read_failed_note( $reason );

        if ( 'on-hold' === $status ) {
            if ( ! $waiting || $repeat ) {
                $this->add_note( $note );
            }
            return;
        }

        $this->set_status( 'on-hold', $note );
    }

    private function clear_unverified(): void {
        if ( ! $this->needs_verification() ) {
            return;
        }
        $this->order->delete_meta_data( self::META_UNVERIFIED );
        $this->order->save();
    }

    /** One-cent tolerance for rate rounding when the fiat total is verified. */
    private const FIAT_TOLERANCE = 0.01;

    /**
     * Verify the invoice amount and currency against the order.
     *
     * @return string|null Mismatch note text, or null when everything checks out.
     */
    private function check_amount( ?array $invoice ): ?string {

        $expected_total    = (float) $this->order->get_total();
        $expected_currency = strtoupper( (string) $this->order->get_currency() );

        $amount   = $invoice['target_value_fiat']    ?? $this->order->get_meta( self::META_INVOICE_AMOUNT );
        $currency = $invoice['target_currency_fiat'] ?? $this->order->get_meta( self::META_INVOICE_CURRENCY );

        if ( '' === (string) $amount || null === $amount ) {
            // Nothing to verify against: leave a trace, but do not block the order.
            $this->add_note(
                __( 'Cryptoway: the amount could not be double-checked — it was not reported back.', 'cryptoway-payments' )
            );
            return null;
        }

        $amount = (float) $amount;

        // One-sided on purpose: less than the order total is a mismatch; more is a markup
        // or customer fee set in the project, and is accepted.
        if ( $expected_total - $amount > self::FIAT_TOLERANCE ) {
            return sprintf(
                /* translators: 1: invoice amount, 2: order total */
                __( 'Cryptoway: the amount paid (%1$s) does not match the order total (%2$s). The order is on hold — please check it before shipping.', 'cryptoway-payments' ),
                wc_format_decimal( $amount, 2 ),
                wc_format_decimal( $expected_total, 2 )
            );
        }

        if ( '' !== (string) $currency && strtoupper( (string) $currency ) !== $expected_currency ) {
            return sprintf(
                /* translators: 1: invoice currency, 2: order currency */
                __( 'Cryptoway: the currency paid (%1$s) does not match the order currency (%2$s). The order is on hold.', 'cryptoway-payments' ),
                strtoupper( (string) $currency ),
                $expected_currency
            );
        }

        return null;
    }

    /**
     * Read the invoice from the API and apply its status. The API is the source of truth:
     * Cryptoway does not re-send a webhook that got a 2xx.
     */
    public function sync_status_from_api( string $source = 'manual' ): bool {
        $invoice_id = $this->get_invoice_id();

        if ( '' === $invoice_id ) {
            if ( 'manual' === $source ) {
                $this->order->add_order_note( __( 'Cryptoway: this order has no payment attached to it.', 'cryptoway-payments' ) );
            }
            return false;
        }

        $result = ApiClient::from_settings()->get_invoice( $invoice_id );

        if ( is_wp_error( $result ) ) {
            $this->explain_read_failure( $result );
            $this->add_note( self::read_failed_note( $this->read_failure_reason( '' ) ) );
            return false;
        }

        $invoice_status = (string) ( $result['status'] ?? '' );

        if ( '' === $invoice_status ) {
            $this->add_note( self::read_failed_note( __( 'Cryptoway did not return the payment status', 'cryptoway-payments' ) ) );
            return false;
        }

        // Before a closed, empty invoice cancels the order, make sure no earlier invoice
        // of the order took money.
        if ( in_array( $invoice_status, [ 'expired', 'cancelled' ], true ) && ! self::invoice_took_money( $result ) ) {
            $previous = $this->recover_previous_payment( $source );

            if ( 'unknown' === $previous ) {
                $this->add_note( self::read_failed_note( __( 'an earlier payment of this order could not be checked', 'cryptoway-payments' ) ) );
                return false;
            }

            if ( 'adopted' === $previous ) {
                return true;
            }
        }

        $this->apply_invoice_status( $invoice_status, $result, $source );

        // The check has its own note only when applying the status wrote none.
        if ( 'manual' === $source && '' === $this->noted ) {
            $this->order->add_order_note( sprintf(
                /* translators: %s - invoice status returned by the API */
                __( 'Cryptoway: status checked manually → %s', 'cryptoway-payments' ),
                $invoice_status
            ) );
        }

        return true;
    }

    /**
     * Whether this event has already been applied.
     *
     * The event is recorded by remember_event() only after the work succeeded, so a
     * handler that dies halfway leaves it to the retry. Two simultaneous deliveries both
     * pass here; the lock in apply_invoice_status() lets one through.
     */
    public function is_duplicate_event( string $fingerprint ): bool {
        $seen = (array) $this->order->get_meta( self::META_EVENTS );

        return in_array( $fingerprint, $seen, true );
    }

    /** Record an event as applied. Call only after the work has succeeded. */
    public function remember_event( string $fingerprint ): void {
        $seen = (array) $this->order->get_meta( self::META_EVENTS );

        if ( in_array( $fingerprint, $seen, true ) ) {
            return;
        }

        $seen[] = $fingerprint;
        $this->order->update_meta_data( self::META_EVENTS, array_slice( $seen, -20 ) );
        $this->order->save();
    }

    /**
     * The order status as the database has it now, with the order object reloaded.
     * Every decision about a settled order goes through here.
     */
    private function refresh(): string {
        $id     = $this->order->get_id();
        $status = self::status_in_database( $id );

        // wc_get_order() answers from the order cache; evict the entry first.
        try {
            if ( class_exists( '\Automattic\WooCommerce\Caches\OrderCache' ) && function_exists( 'wc_get_container' ) ) {
                wc_get_container()->get( \Automattic\WooCommerce\Caches\OrderCache::class )->remove( $id );
            }
        } catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
            // An older WooCommerce without the cache service: nothing to evict.
        }
        clean_post_cache( $id );

        $fresh = wc_get_order( $id );
        if ( $fresh instanceof \WC_Order ) {
            $this->order = $fresh;
        }

        return $status;
    }

    /** Whether the order was ever paid, as opposed to merely marked so. */
    private function was_paid(): bool {
        return null !== $this->order->get_date_paid();
    }

    /** The order status read from the database on either storage, without the "wc-" prefix. */
    private static function status_in_database( int $order_id ): string {
        global $wpdb;

        $hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
            && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

        // phpcs:disable WordPress.DB.DirectDatabaseQuery -- the status as stored right now: a cached copy is what this read exists to avoid.
        $raw = $hpos
            ? $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}wc_orders WHERE id = %d", $order_id ) )
            : $wpdb->get_var( $wpdb->prepare( "SELECT post_status FROM {$wpdb->posts} WHERE ID = %d", $order_id ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery

        if ( null === $raw ) {
            return '';
        }

        return (string) preg_replace( '/^wc-/', '', (string) $raw );
    }

    /** How long a lock may be held before it is treated as abandoned. */
    private const LOCK_TTL = 60;

    private static function lock_key( string $invoice_id ): string {
        return 'cryptoway_lock_' . md5( $invoice_id );
    }

    /**
     * Mutual exclusion while an event is processed.
     *
     * A plain INSERT on the unique option_name is the lock. add_option() is not one: it
     * upserts, so simultaneous callers all succeed and an order can be paid twice.
     */
    private function acquire_lock( string $invoice_id ): bool {

        if ( '' === $invoice_id ) {
            return true;
        }

        $key = self::lock_key( $invoice_id );

        if ( self::claim_lock( $key ) ) {
            return true;
        }

        // Take over a lock left by a crashed process, deleting only the exact row judged
        // stale, so a single process wins the takeover.
        $held_since = self::lock_held_since( $key );

        if ( $held_since > 0 && ( time() - $held_since ) > self::LOCK_TTL ) {
            global $wpdb;
            // phpcs:disable WordPress.DB.DirectDatabaseQuery -- lock row: must bypass the options API and its cache.
            $deleted = $wpdb->query( $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
                $key,
                (string) $held_since
            ) );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery
            self::forget_option_cache( $key );

            if ( $deleted ) {
                return self::claim_lock( $key );
            }
        }

        return false;
    }

    /** Insert the lock row, or fail because someone else already holds it. */
    private static function claim_lock( string $key ): bool {
        global $wpdb;

        // A duplicate key is the expected outcome, not an error to print or log.
        $suppressed = $wpdb->suppress_errors( true );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery -- lock row: a plain INSERT the unique key refuses; add_option() would overwrite.
        $inserted   = $wpdb->query( $wpdb->prepare(
            "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)",
            $key,
            (string) time(),
            'off'
        ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery
        $wpdb->suppress_errors( $suppressed );

        if ( 1 !== (int) $inserted ) {
            return false;
        }

        self::forget_option_cache( $key );

        return true;
    }

    private static function lock_held_since( string $key ): int {
        global $wpdb;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery -- lock row: read from the table, not the options cache.
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            $key
        ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery
    }

    /** The lock rows bypass the options API, so its cache is told they changed. */
    private static function forget_option_cache( string $key ): void {
        wp_cache_delete( $key, 'options' );
        wp_cache_delete( 'notoptions', 'options' );
    }

    private function release_lock( string $invoice_id ): void {
        if ( '' === $invoice_id ) {
            return;
        }
        delete_option( self::lock_key( $invoice_id ) );
    }

    public function get_invoice_id(): string {
        return (string) $this->order->get_meta( self::META_INVOICE_ID );
    }

    public function get_invoice_status(): string {
        return (string) $this->order->get_meta( self::META_INVOICE_STATUS );
    }

    /**
     * The status to show a person. Uses the statistics classification, so an underpaid
     * `executed` invoice on a held order is not shown as paid.
     */
    public function display_status(): string {
        return Stats::outcome( $this->get_invoice_status(), $this->order->get_status(), $this->needs_verification() );
    }

    public function get_pay_url(): string {
        return (string) $this->order->get_meta( self::META_PAY_URL );
    }

    public function get_symbol(): string {
        return (string) $this->order->get_meta( self::META_SYMBOL );
    }

    public function get_tx_hash(): string {
        return (string) $this->order->get_meta( self::META_TX_HASH );
    }

    /** Invoice states in which the saved pay link can still be used. */
    private const PAYABLE = [ '', 'active', 'pending' ];

    /**
     * Whether the saved pay link can still be used: the invoice is payable (a closed one
     * sends the customer to a login page) and more than a minute is left before the deadline.
     */
    public function payment_link_is_alive(): bool {

        if ( ! in_array( $this->get_invoice_status(), self::PAYABLE, true ) ) {
            return false;
        }

        $deadline = $this->get_deadline();

        if ( '' === $deadline ) {
            // No known deadline: the status is re-checked by a notification or the scheduled check.
            return true;
        }

        $expires_at = strtotime( $deadline );

        if ( false === $expires_at ) {
            return true;
        }

        return $expires_at > ( time() + MINUTE_IN_SECONDS );
    }

    /** Whether the time to pay has run out; false when no deadline is known. */
    public function deadline_has_passed(): bool {

        $deadline = $this->get_deadline();

        if ( '' === $deadline ) {
            return false;
        }

        $at = strtotime( $deadline );

        return false !== $at && $at < time();
    }

    public function get_deadline(): string {
        return (string) $this->order->get_meta( self::META_DEADLINE );
    }
}
