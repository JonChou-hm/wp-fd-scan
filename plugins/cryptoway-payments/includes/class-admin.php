<?php
/**
 * Admin: menu, notices, CSV export and the order meta box.
 *
 * @package CryptowayPayment
 */

namespace CryptowayPayment;

defined( 'ABSPATH' ) || exit;

class Admin {

    public const PAGE_SLUG = 'cryptoway-stats';

    /**
     * Menu icon as an SVG data URI: WordPress sizes it like the other menu icons, while a
     * PNG is shown at its natural size.
     */
    private static function menu_icon(): string {
        return Brand::glyph_uri( Brand::MENU );
    }

    public function register(): void {
        add_action( 'admin_menu', [ $this, 'add_menu' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
        add_action( 'admin_notices', [ $this, 'render_notices' ] );
        add_action( 'add_meta_boxes', [ $this, 'add_order_metabox' ] );
        add_action( 'admin_init', [ $this, 'maybe_export_csv' ] );
    }

    public function add_menu(): void {
        add_menu_page(
            __( 'Cryptoway', 'cryptoway-payments' ),
            __( 'Cryptoway', 'cryptoway-payments' ),
            'manage_woocommerce',
            self::PAGE_SLUG,
            [ StatsPage::class, 'render' ],
            self::menu_icon(),
            57
        );

        add_submenu_page(
            self::PAGE_SLUG,
            __( 'Statistics', 'cryptoway-payments' ),
            __( 'Statistics', 'cryptoway-payments' ),
            'manage_woocommerce',
            self::PAGE_SLUG,
            [ StatsPage::class, 'render' ]
        );

        add_submenu_page(
            self::PAGE_SLUG,
            __( 'Gateway settings', 'cryptoway-payments' ),
            __( 'Gateway settings', 'cryptoway-payments' ),
            'manage_woocommerce',
            'admin.php?page=wc-settings&tab=checkout&section=cryptoway'
        );
    }

    public function enqueue( string $hook ): void {

        // Gateway settings screen: the translations table.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( (string) $_GET['section'] ) ) : '';

        if ( 'woocommerce_page_wc-settings' === $hook && 'cryptoway' === $section ) {
            wp_enqueue_script(
                'cryptoway-settings',
                CRYPTOWAY_PLUGIN_URL . 'assets/js/settings.js',
                [],
                CRYPTOWAY_VERSION,
                true
            );
            wp_enqueue_style(
                'cryptoway-admin',
                CRYPTOWAY_PLUGIN_URL . 'assets/css/admin.css',
                [],
                CRYPTOWAY_VERSION
            );
        }

        // Order edit screen: the Cryptoway box.
        if ( self::is_order_edit_screen( $hook ) ) {
            wp_enqueue_style(
                'cryptoway-admin',
                CRYPTOWAY_PLUGIN_URL . 'assets/css/admin.css',
                [],
                CRYPTOWAY_VERSION
            );
        }

        if ( false === strpos( $hook, self::PAGE_SLUG ) ) {
            return;
        }

        wp_enqueue_style(
            'cryptoway-admin',
            CRYPTOWAY_PLUGIN_URL . 'assets/css/admin.css',
            [],
            CRYPTOWAY_VERSION
        );

        wp_enqueue_script(
            'cryptoway-admin',
            CRYPTOWAY_PLUGIN_URL . 'assets/js/admin.js',
            [],
            CRYPTOWAY_VERSION,
            true
        );

        // Month and day names come from WordPress, in the site language.
        global $wp_locale;

        wp_localize_script( 'cryptoway-admin', 'cryptowayCalendar', [
            'months'  => $wp_locale ? array_values( $wp_locale->month ) : [],
            'days'    => $wp_locale ? array_values( $wp_locale->weekday_abbrev ) : [],
            'prev'    => __( 'Previous month', 'cryptoway-payments' ),
            'next'    => __( 'Next month', 'cryptoway-payments' ),
            'time'    => __( 'Time', 'cryptoway-payments' ),
            'hours'   => __( 'Hours', 'cryptoway-payments' ),
            'minutes' => __( 'Minutes', 'cryptoway-payments' ),
            'done'    => __( 'Done', 'cryptoway-payments' ),
            'pick'    => __( 'Pick a date', 'cryptoway-payments' ),
            'weekStart' => (int) get_option( 'start_of_week', 1 ),
        ] );

    }

    /**
     * Whether this is a screen that shows one order: HPOS (wc-orders, edit or new) or the
     * post editor for shop_order. The order list is not.
     */
    private static function is_order_edit_screen( string $hook ): bool {

        if ( 'woocommerce_page_wc-orders' === $hook ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $action = isset( $_GET['action'] ) && is_string( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';

            return in_array( $action, [ 'edit', 'new' ], true );
        }

        if ( 'post.php' === $hook || 'post-new.php' === $hook ) {
            $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

            return $screen instanceof \WP_Screen && 'shop_order' === $screen->post_type;
        }

        return false;
    }

    /** Warn about an enabled but incomplete configuration, and about server clock skew. */
    public function render_notices(): void {

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        $screen = get_current_screen();
        $on_our_screens = $screen && (
            false !== strpos( (string) $screen->id, self::PAGE_SLUG )
            || 'dashboard' === $screen->id
            || 'plugins' === $screen->id
            || false !== strpos( (string) $screen->id, 'woocommerce' )
        );

        if ( ! $on_our_screens ) {
            return;
        }

        $settings = get_option( 'woocommerce_cryptoway_settings', [] );

        if ( 'yes' !== ( $settings['enabled'] ?? 'no' ) ) {
            return;
        }

        $gateway  = new Gateway();
        $problems = $gateway->get_configuration_problems();

        if ( $problems ) {
            $link = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=cryptoway' );
            echo '<div class="notice notice-warning"><p><strong>Cryptoway:</strong> '
                . esc_html__( 'the payment method is on but not fully set up — customers will not see it.', 'cryptoway-payments' )
                . '</p><ul style="list-style:disc;margin-left:22px">';
            foreach ( $problems as $problem ) {
                echo '<li>' . esc_html( $problem ) . '</li>';
            }
            echo '</ul><p><a class="button button-primary" href="' . esc_url( $link ) . '">'
                . esc_html__( 'Open settings', 'cryptoway-payments' )
                . '</a></p></div>';
            return;
        }

        $skew = ApiClient::last_clock_skew();

        if ( null !== $skew && abs( $skew ) > ApiClient::CLOCK_TOLERANCE ) {
            echo '<div class="notice notice-error"><p><strong>Cryptoway:</strong> '
                . esc_html( sprintf(
                    /* translators: 1: skew in seconds, 2: tolerance */
                    __( 'the server clock is %1$+d seconds off from Cryptoway, and only ±%2$d is allowed. Until the time is corrected, payments cannot be created at all.', 'cryptoway-payments' ),
                    $skew,
                    ApiClient::CLOCK_TOLERANCE
                ) )
                . '</p></div>';
        }
    }

    /** Export payments for the chosen period to CSV, streamed one row at a time. */
    public function maybe_export_csv(): void {

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( ! isset( $_GET['cryptoway_export'] ) ) {
            return;
        }

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        check_admin_referer( 'cryptoway_export' );

        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $from = isset( $_GET['from'] ) && is_string( $_GET['from'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['from'] ) ) : '';
        $to   = isset( $_GET['to'] ) && is_string( $_GET['to'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['to'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $from_time = self::local_to_timestamp( $from ) ?: ( time() - 30 * DAY_IN_SECONDS );
        $to_time   = self::local_to_timestamp( $to ) ?: time();

        [ $from_time, $to_time ] = Stats::clamp_period( $from_time, $to_time );

        $limit = 5000;

        // Ids only: thousands of order objects would take tens of megabytes. One more than
        // the cap is requested to tell "exactly the cap" from "more than fits".
        $ids = wc_get_orders( [
            'limit'          => $limit + 1,
            'payment_method' => 'cryptoway',
            'orderby'        => 'date',
            'order'          => 'DESC',
            'status'         => 'any',
            'date_created'   => $from_time . '...' . $to_time,
            'return'         => 'ids',
        ] );

        $ids = is_array( $ids ) ? $ids : [];
        $cut = count( $ids ) > $limit;
        $ids = array_slice( $ids, 0, $limit );

        $filename = sprintf(
            'cryptoway-%s-%s.csv',
            wp_date( 'Y-m-d', $from_time ),
            wp_date( 'Y-m-d', $to_time )
        );

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename=' . $filename );

        // BOM so Excel reads UTF-8. The export is streamed, no file is written.
        echo "\xEF\xBB\xBF"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

        $out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

        fputcsv( $out, [
            __( 'Order', 'cryptoway-payments' ),
            __( 'Date', 'cryptoway-payments' ),
            __( 'Order status', 'cryptoway-payments' ),
            __( 'Payment status', 'cryptoway-payments' ),
            __( 'Amount', 'cryptoway-payments' ),
            __( 'Currency', 'cryptoway-payments' ),
            __( 'Coin', 'cryptoway-payments' ),
            __( 'Received', 'cryptoway-payments' ),
            __( 'Payment number', 'cryptoway-payments' ),
            __( 'Transaction hash', 'cryptoway-payments' ),
        ], ';', '"', '\\' );

        foreach ( (array) $ids as $id ) {

            $order = wc_get_order( (int) $id );

            if ( ! $order instanceof \WC_Order ) {
                continue;
            }

            $created = $order->get_date_created();
            $ts      = $created ? $created->getTimestamp() : 0;

            // Same period as the screen. Orders without an invoice and retired test-mode
            // orders are not payments, as in the statistics.
            if ( ! $ts || $ts < $from_time || $ts > $to_time ) {
                continue;
            }

            $invoice_id = (string) $order->get_meta( OrderManager::META_INVOICE_ID );

            if ( '' === $invoice_id || OrderManager::is_legacy_test_order( $order ) ) {
                continue;
            }

            fputcsv( $out, array_map( [ self::class, 'csv_safe' ], [
                $order->get_order_number(),
                wp_date( 'Y-m-d H:i', $ts ),
                $order->get_status(),
                (string) $order->get_meta( OrderManager::META_INVOICE_STATUS ),
                wc_format_decimal( $order->get_total(), 2 ),
                $order->get_currency(),
                (string) $order->get_meta( OrderManager::META_SYMBOL ),
                (string) $order->get_meta( OrderManager::META_PAID_AMOUNT ),
                $invoice_id,
                (string) $order->get_meta( OrderManager::META_TX_HASH ),
            ] ), ';', '"', '\\' );
        }

        // Over the cap, the last row says so: one text cell padded to the header width.
        if ( $cut ) {
            fputcsv( $out, array_pad( [ self::csv_safe( sprintf(
                /* translators: %d: number of orders */
                __( 'Only the %d most recent orders were exported — narrow the period to see the rest.', 'cryptoway-payments' ),
                $limit
            ) ) ], 10, '' ), ';', '"', '\\' );
        }

        exit;
    }

    public function add_order_metabox(): void {
        $screen = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
            && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
                ? wc_get_page_screen_id( 'shop-order' )
                : 'shop_order';

        add_meta_box(
            'cryptoway-order-box',
            __( 'Cryptoway', 'cryptoway-payments' ),
            [ $this, 'render_order_metabox' ],
            $screen,
            'side',
            'default'
        );
    }

    /**
     * @param \WP_Post|\WC_Order $post_or_order
     */
    public function render_order_metabox( $post_or_order ): void {

        $order = $post_or_order instanceof \WC_Order
            ? $post_or_order
            : wc_get_order( $post_or_order->ID ?? 0 );

        if ( ! $order instanceof \WC_Order ) {
            return;
        }

        if ( 'cryptoway' !== $order->get_payment_method() ) {
            echo '<p>' . esc_html__( 'This order was not paid via Cryptoway.', 'cryptoway-payments' ) . '</p>';
            return;
        }

        $manager = new OrderManager( $order );
        $meta    = Stats::status_meta( $manager->display_status() );

        echo '<div class="cryptoway-order-box cryptoway-stats"><table>';

        $rows = [
            __( 'Payment status', 'cryptoway-payments' ) => sprintf(
                '<span class="cw-status cw-status--%1$s"><span class="cw-status__icon" aria-hidden="true">%2$s</span>%3$s</span>',
                esc_attr( $meta['role'] ),
                esc_html( $meta['icon'] ),
                esc_html( $meta['label'] )
            ),
        ];

        // Invoiced and paid as the Cryptoway pay page shows them, and any remainder or overpayment.
        foreach ( $manager->amount_rows() as $label => $amount ) {
            $rows[ $label ] = esc_html( $amount );
        }

        $rows += [
            __( 'Payment number', 'cryptoway-payments' ) => '<code>' . esc_html( $manager->get_invoice_id() ?: '—' ) . '</code>',
            __( 'Coin', 'cryptoway-payments' )     => esc_html( '' !== $manager->get_symbol() ? Coins::note_label( $manager->get_symbol() ) : '—' ),
            __( 'Transaction hash', 'cryptoway-payments' ) => '<code>' . esc_html( $manager->get_tx_hash() ?: '—' ) . '</code>',
            __( 'Pay before', 'cryptoway-payments' )    => esc_html( self::format_deadline( $manager->get_deadline() ) ?: '—' ),
        ];

        foreach ( $rows as $label => $value ) {
            printf(
                '<tr><td>%s</td><td>%s</td></tr>',
                esc_html( $label ),
                wp_kses_post( $value )
            );
        }

        echo '</table>';

        $pay_url = $manager->get_pay_url();
        if ( '' !== $pay_url ) {
            printf(
                '<p><a href="%s" target="_blank" rel="noopener noreferrer">%s</a></p>',
                esc_url( $pay_url ),
                esc_html__( 'Open the payment page', 'cryptoway-payments' )
            );
        }

        echo '<p class="description">'
            . esc_html__( 'To check the status now, choose “Cryptoway: check this payment” in the order actions.', 'cryptoway-payments' )
            . '</p>';

        echo '</div>';
    }

    /**
     * The invoice deadline (ISO 8601 in UTC, as Cryptoway sends it) in the store's date and
     * time format and timezone. A value that does not parse is shown as it is.
     */
    private static function format_deadline( string $deadline ): string {

        if ( '' === $deadline ) {
            return '';
        }

        $timestamp = strtotime( $deadline );

        if ( false === $timestamp || $timestamp <= 0 ) {
            return $deadline;
        }

        $shown = wp_date( wc_date_format() . ' ' . wc_time_format(), $timestamp );

        return is_string( $shown ) && '' !== $shown ? $shown : $deadline;
    }

    /** A CSV value that spreadsheets will not run as a formula. */
    private static function csv_safe( $value ): string {
        $value = (string) $value;

        if ( '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ) {
            return "'" . $value;
        }

        return $value;
    }

    /** A date from the form, in store-local time, as a Unix timestamp. */
    private static function local_to_timestamp( string $value ): int {
        $value = trim( $value );

        if ( '' === $value ) {
            return 0;
        }

        try {
            $date = new \DateTimeImmutable( $value, Stats::timezone() );
        } catch ( \Exception $e ) {
            return 0;
        }

        return $date->getTimestamp();
    }

}
