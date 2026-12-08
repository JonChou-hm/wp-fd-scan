<?php
/** Delivery-estimate subsystem. Internal bost shipment identifiers are intentionally retained for upgrades. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

// Unique BOBSORMA_ class prefix and bobsorma_ registration/storage identifiers.
// Historical internal data is migrated on upgrades without deleting the originals.
final class BOBSORMA_Estimates {
    const OPTION = 'bobsorma_estimate_options';
    private static $instance = null;

    public static function boot() {
        if ( ! class_exists( 'WooCommerce' ) ) { return; }
        if ( ! self::$instance ) { self::$instance = new self(); }
    }
    private function __construct() {
        add_action( 'admin_menu', array( $this, 'menu' ), 25 );
        add_action( 'admin_post_bobsorma_save_estimates', array( $this, 'save_settings' ) );
        add_action( 'woocommerce_product_options_shipping', array( $this, 'product_fields' ) );
        add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product' ) );
        add_action( 'woocommerce_product_after_variable_attributes', array( $this, 'variation_fields' ), 10, 3 );
        add_action( 'woocommerce_save_product_variation', array( $this, 'save_variation' ), 10, 2 );
        add_action( 'woocommerce_single_product_summary', array( $this, 'product_display' ), 24 );
        add_filter( 'woocommerce_get_item_data', array( $this, 'cart_item_data' ), 10, 2 );
        add_action( 'woocommerce_cart_totals_after_order_total', array( $this, 'cart_combined_estimate' ) );
        add_action( 'woocommerce_review_order_after_order_total', array( $this, 'cart_combined_estimate' ) );
        add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'snapshot_order_item' ), 10, 4 );
        add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'snapshot_store_api_order' ), 15 );
        add_action( 'woocommerce_order_details_after_order_table', array( $this, 'order_estimates' ), 7 );
        add_action( 'woocommerce_after_order_itemmeta', array( $this, 'admin_order_item_estimate' ), 12, 3 );
        add_action( 'wp_enqueue_scripts', array( $this, 'product_assets' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
    }
    public static function defaults() {
        return array( 'mode' => 'days', 'min' => 3, 'max' => 5, 'display' => 'days' );
    }
    public static function settings() {
        $stored = get_option( self::OPTION, array() );
        $clean = wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
        // Legacy specific-date rules are no longer active, but their saved values are not deleted.
        if ( 'days' !== $clean['mode'] ) { $clean['mode'] = 'days'; }
        return $clean;
    }
    public static function modes( $inherit = false ) {
        $modes = array( 'days' => __( 'Working-day range', 'bobs-order-manager-for-woocommerce' ) );
        return $inherit ? array( 'inherit' => __( 'Use shop default', 'bobs-order-manager-for-woocommerce' ) ) + $modes : $modes;
    }
    private static function safe_date( $value ) {
        if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) { return ''; }
        $d = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
        return $d && $d->format( 'Y-m-d' ) === $value ? $value : '';
    }
    public static function sanitize_rule( $input, $allow_inherit = true ) {
        $modes = self::modes( $allow_inherit );
        $mode = isset( $input['mode'] ) && is_string( $input['mode'] ) ? sanitize_key( $input['mode'] ) : ( $allow_inherit ? 'inherit' : 'days' );
        $mode = array_key_exists( $mode, $modes ) ? $mode : ( $allow_inherit ? 'inherit' : 'days' );
        $min = isset( $input['min'] ) && is_scalar( $input['min'] ) && '' !== (string) $input['min'] ? absint( $input['min'] ) : 3;
        $max = isset( $input['max'] ) && is_scalar( $input['max'] ) && '' !== (string) $input['max'] ? absint( $input['max'] ) : 5;
        $min = min( 365, max( 1, $min ) );
        $max = min( 365, max( $min, $max ) );
        $display = isset( $input['display'] ) && is_string( $input['display'] ) && 'dates' === sanitize_key( $input['display'] ) ? 'dates' : 'days';
        // Legacy shop-wide date rules remain retired; optional per-product restock dates are handled separately.
        return compact( 'mode', 'min', 'max', 'display' );
    }
    public static function get_rule( $product ) {
        $default = self::settings();
        if ( ! $product instanceof WC_Product ) { return $default; }
        $use = $product;
        $mode = $use->get_meta( '_bobsorma_estimate_mode', true );
        if ( ( ! $mode || 'inherit' === $mode ) && $product->is_type( 'variation' ) ) {
            $parent = wc_get_product( $product->get_parent_id() );
            if ( $parent ) { $use = $parent; $mode = $use->get_meta( '_bobsorma_estimate_mode', true ); }
        }
        if ( ! $mode || 'inherit' === $mode || ! isset( self::modes()[ $mode ] ) ) { return $default; }
        $rule = array( 'mode' => $mode );
        foreach ( array( 'min', 'max', 'display' ) as $key ) {
            $rule[ $key ] = $use->get_meta( '_bobsorma_estimate_' . $key, true );
        }
        return self::sanitize_rule( $rule, false );
    }
    public static function is_working_day( $date ) {
        $business_day = (int) $date->format( 'N' ) <= 5;
        return (bool) apply_filters( 'bobsorma_is_working_day', $business_day, $date );
    }
    public static function next_working_date( $date, $days ) {
        $start = $date;
        $count = 0;
        // Advance at least one day; never promise same-day dispatch.
        for ( $i = 0; $i < 800; $i++ ) {
            $date = $date->modify( '+1 day' );
            if ( self::is_working_day( $date ) ) { $count++; }
            if ( $count >= $days ) { return $date; }
        }
        return $start->modify( '+800 days' );
    }
    private static function date_label( $date, $format = 'j M Y' ) {
        $parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
        return $parsed ? wp_date( $format, $parsed->getTimestamp() ) : '';
    }
    /**
     * Find optional restock dates configured in Free for this product or variation.
     * Leave both fields blank for the normal unavailable/backorder message.
     * Advanced extensions can override the result using the existing public filter.
     */
    private static function free_restock_window( $product ) {
        if ( ! $product instanceof WC_Product ) { return null; }
        $start = self::safe_date( $product->get_meta( '_bobsorma_free_restock_start', true ) );
        $end   = self::safe_date( $product->get_meta( '_bobsorma_free_restock_end', true ) );
        if ( ( ! $start || ! $end || $start > $end ) && $product->is_type( 'variation' ) ) {
            $parent = wc_get_product( $product->get_parent_id() );
            if ( $parent instanceof WC_Product ) {
                $start = self::safe_date( $parent->get_meta( '_bobsorma_free_restock_start', true ) );
                $end   = self::safe_date( $parent->get_meta( '_bobsorma_free_restock_end', true ) );
            }
        }
        return $start && $end && $start <= $end ? array( 'start' => $start, 'end' => $end ) : null;
    }
    /**
     * Estimate from the actual availability of the product/variation.
     * Free supports optional expected restock dates; add-ons may refine the window.
     * Quantity allows cart lines which exceed stock to be treated as backorders.
     */
    public static function estimate( $product, $at = null, $quantity = null ) {
        $rule = self::get_rule( $product );
        $now = $at instanceof DateTimeInterface ? ( new DateTimeImmutable( '@' . $at->getTimestamp() ) )->setTimezone( wp_timezone() ) : new DateTimeImmutable( 'now', wp_timezone() );
        $anchor = apply_filters( 'bobsorma_estimate_anchor', $now, $rule, $product );
        if ( ! $anchor instanceof DateTimeInterface ) { $anchor = $now; }
        $anchor = ( new DateTimeImmutable( '@' . $anchor->getTimestamp() ) )->setTimezone( wp_timezone() );

        if ( $product instanceof WC_Product ) {
            $status = $product->get_stock_status();
            $backorder = 'onbackorder' === $status || ( method_exists( $product, 'is_on_backorder' ) && $product->is_on_backorder( null === $quantity ? 1 : max( 1, (int) $quantity ) ) );
            $unavailable = 'outofstock' === $status || $backorder;
            if ( $unavailable ) {
                $window = apply_filters( 'bobsorma_estimate_restock_window', self::free_restock_window( $product ), $product );
                $today = $now->format( 'Y-m-d' );
                if ( is_array( $window ) && ! empty( $window['start'] ) && ! empty( $window['end'] ) ) {
                    $start = self::safe_date( $window['start'] );
                    $end = self::safe_date( $window['end'] );
                    if ( $start && $end && $start <= $end && $end >= $today ) {
                        $start = max( $start, $today );
                        $ready_early = new DateTimeImmutable( $start, wp_timezone() );
                        $ready_late = new DateTimeImmutable( $end, wp_timezone() );
                        // The delivery period starts *after* the item is expected back, not when ordered.
                        // Unlike same-day ordering, a future restock date is not affected by today's cut-off.
                        $delivery_early = self::next_working_date( $ready_early, (int) $rule['min'] );
                        $delivery_late = self::next_working_date( $ready_late, (int) $rule['max'] );
                        $restock_label = $start === $end ? self::date_label( $start ) : self::date_label( $start ) . ' – ' . self::date_label( $end );
                        $delivery_label = wp_date( 'j M Y', $delivery_early->getTimestamp() ) . ' – ' . wp_date( 'j M Y', $delivery_late->getTimestamp() );
                        return array(
                            /* translators: 1: restock availability date or date range; 2: estimated delivery date range. */
                            'text' => sprintf( __( 'Expected back in stock: %1$s. Estimated delivery: %2$s', 'bobs-order-manager-for-woocommerce' ), $restock_label, $delivery_label ),
                            'from' => $delivery_early->format( 'Y-m-d' ),
                            'to' => $delivery_late->format( 'Y-m-d' ),
                            'mode' => 'restock',
                        );
                    }
                }
                return array(
                    'text' => $backorder
                        ? __( 'On backorder — estimated delivery to be confirmed', 'bobs-order-manager-for-woocommerce' )
                        : __( 'Out of stock — estimated delivery not currently available', 'bobs-order-manager-for-woocommerce' ),
                    'from' => '', 'to' => '', 'mode' => 'unavailable',
                );
            }
        }

        $min_date = self::next_working_date( $anchor, (int) $rule['min'] );
        $max_date = self::next_working_date( $anchor, (int) $rule['max'] );
        $text = 'dates' === $rule['display']
            /* translators: 1: earliest estimated delivery date; 2: latest estimated delivery date. */
            ? sprintf( __( 'Estimated delivery: %1$s – %2$s', 'bobs-order-manager-for-woocommerce' ), wp_date( 'j M Y', $min_date->getTimestamp() ), wp_date( 'j M Y', $max_date->getTimestamp() ) )
            /* translators: 1: minimum working days; 2: maximum working days. */
            : sprintf( __( 'Estimated delivery: %1$d–%2$d working days', 'bobs-order-manager-for-woocommerce' ), (int) $rule['min'], (int) $rule['max'] );
        return array( 'text' => $text, 'from' => $min_date->format( 'Y-m-d' ), 'to' => $max_date->format( 'Y-m-d' ), 'mode' => 'days' );
    }
    public function menu() {
        add_submenu_page( 'bost-tracking', __( 'Delivery Estimates', 'bobs-order-manager-for-woocommerce' ), __( 'Delivery Estimates', 'bobs-order-manager-for-woocommerce' ), 'manage_woocommerce', 'bobsorma-estimates', array( $this, 'settings_page' ) );
    }
    public function settings_page() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( esc_html__( 'Permission denied', 'bobs-order-manager-for-woocommerce' ) ); }
        $options = self::settings();
        $tabs = apply_filters( 'bobsorma_estimates_tabs', array( 'general' => __( 'Delivery Estimate Settings', 'bobs-order-manager-for-woocommerce' ) ) );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter or escaped status notice; no state change.
        $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
        if ( ! isset( $tabs[ $tab ] ) ) { $tab = 'general'; }
        echo '<div class="wrap"><h1>' . esc_html__( 'Bobs Order Manager — Delivery Estimates', 'bobs-order-manager-for-woocommerce' ) . '</h1>';
        echo '<p>' . esc_html__( 'Set working-day delivery estimates for your shop and override them in the Shipping tab of individual products and variations.', 'bobs-order-manager-for-woocommerce' ) . '</p>';
        // Restock dates are optional product/variation fields included in Free, not a second shop-wide delivery rule.
        echo '<div class="notice notice-info inline" style="margin:12px 0 18px;padding:9px 14px">';
        echo '<p><strong>' . esc_html__( 'Out-of-stock and backorder restock dates', 'bobs-order-manager-for-woocommerce' ) . '</strong></p>';
        echo '<p>' . esc_html__( 'Free includes optional restock dates. To add them, go to Products → Edit product → Product data → Shipping → Expected restock dates (Free). Enter the first and last expected restock dates. For a product variation, open the Variations tab and enter the dates for that variation; if left blank, it can use the parent product’s dates. When an item is out of stock or on backorder, the delivery estimate uses the restock dates plus the working-day delivery range. Leave the restock dates empty if they are unknown.', 'bobs-order-manager-for-woocommerce' ) . '</p>';
        if ( current_user_can( 'edit_products' ) ) {
            echo '<p><a href="' . esc_url( admin_url( 'edit.php?post_type=product' ) ) . '">' . esc_html__( 'Open WooCommerce Products', 'bobs-order-manager-for-woocommerce' ) . '</a></p>';
        }
        echo '</div>';
        if ( count( $tabs ) > 1 ) {
            echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Delivery estimate sections', 'bobs-order-manager-for-woocommerce' ) . '">';
            foreach ( $tabs as $key => $label ) {
                $url = add_query_arg( array( 'page' => 'bobsorma-estimates', 'tab' => $key ), admin_url( 'admin.php' ) );
                echo '<a class="nav-tab' . ( $tab === $key ? ' nav-tab-active' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
            }
            echo '</nav>';
        }
        if ( 'general' === $tab ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter or escaped status notice; no state change.
            if ( isset( $_GET['updated'] ) ) { echo '<div class="notice notice-success"><p>' . esc_html__( 'Delivery estimates saved.', 'bobs-order-manager-for-woocommerce' ) . '</p></div>'; }
            echo '<h2>' . esc_html__( 'Shop-wide default', 'bobs-order-manager-for-woocommerce' ) . '</h2>';
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bobsorma_save_estimates">';
            wp_nonce_field( 'bobsorma_save_estimates' );
            self::rule_editor( $options, 'bdt', false );
            submit_button( __( 'Save delivery settings', 'bobs-order-manager-for-woocommerce' ) );
            echo '<p class="description">' . esc_html__( 'Dates are estimates, not guaranteed courier delivery appointments. Free excludes weekends by default; Pro adds configurable closures and cut-off rules.', 'bobs-order-manager-for-woocommerce' ) . '</p></form>';
        } else {
            do_action( 'bobsorma_estimates_render_tab', $tab );
        }
        echo '</div>';
    }
    public function save_settings() {
        if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'bobsorma_save_estimates' ) ) { wp_die( esc_html__( 'Permission denied', 'bobs-order-manager-for-woocommerce' ) ); }
        $post = isset( $_POST['bdt'] ) && is_array( $_POST['bdt'] ) ? map_deep( wp_unslash( $_POST['bdt'] ), 'sanitize_text_field' ) : array();
        $clean = self::sanitize_rule( $post, false );
        // Keep historic fixed-date values in storage for reversibility; stop displaying/applying them.
        $previous = get_option( self::OPTION, array() );
        if ( is_array( $previous ) ) {
            foreach ( array( 'date', 'start', 'end' ) as $legacy ) {
                if ( array_key_exists( $legacy, $previous ) ) { $clean[ $legacy ] = $previous[ $legacy ]; }
            }
        }
        update_option( self::OPTION, $clean, false );
        wp_safe_redirect( add_query_arg( array( 'page' => 'bobsorma-estimates', 'updated' => '1' ), admin_url( 'admin.php' ) ) );
        exit;
    }
    /** A compact editor shared by shop defaults, product overrides and variations. */
    private static function rule_editor( $rule, $name, $include_inherit = true, $variation = false ) {
        $rule = wp_parse_args( $rule, array( 'mode' => 'inherit' ) + self::defaults() );
        $id = 'bobsorma-est-' . sanitize_html_class( str_replace( array( '[', ']' ), '-', $name ) );
        $modes = self::modes( $include_inherit );
        if ( $variation && $include_inherit ) {
            $modes['inherit'] = __( 'Use parent product setting', 'bobs-order-manager-for-woocommerce' );
        }
        $days_visible = 'days' === $rule['mode'];
        echo '<div class="bobsorma-rule-editor" role="group" aria-label="' . esc_attr__( 'Estimated delivery override', 'bobs-order-manager-for-woocommerce' ) . '">';
        echo '<div class="bobsorma-est-field"><label for="' . esc_attr( $id ) . '-mode">' . esc_html__( 'Delivery estimate', 'bobs-order-manager-for-woocommerce' ) . '</label>';
        echo '<select class="bobsorma-mode" id="' . esc_attr( $id ) . '-mode" name="' . esc_attr( $name ) . '[mode]">';
        foreach ( $modes as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '" ' . selected( $rule['mode'], $key, false ) . '>' . esc_html( $label ) . '</option>'; }
        echo '</select></div>';
        echo '<div class="bobsorma-est-days" data-bobsorma-for="days"' . ( $days_visible ? '' : ' hidden' ) . '>';
        echo '<div class="bobsorma-est-two-col">';
        echo '<div class="bobsorma-est-field"><label for="' . esc_attr( $id ) . '-min">' . esc_html__( 'Minimum working days', 'bobs-order-manager-for-woocommerce' ) . '</label>';
        echo '<input id="' . esc_attr( $id ) . '-min" type="number" min="1" max="365" step="1" name="' . esc_attr( $name ) . '[min]" value="' . esc_attr( $rule['min'] ) . '"></div>';
        echo '<div class="bobsorma-est-field"><label for="' . esc_attr( $id ) . '-max">' . esc_html__( 'Maximum working days', 'bobs-order-manager-for-woocommerce' ) . '</label>';
        echo '<input id="' . esc_attr( $id ) . '-max" type="number" min="1" max="365" step="1" name="' . esc_attr( $name ) . '[max]" value="' . esc_attr( $rule['max'] ) . '"></div>';
        echo '</div>';
        echo '<div class="bobsorma-est-field"><label for="' . esc_attr( $id ) . '-display">' . esc_html__( 'Show to customers as', 'bobs-order-manager-for-woocommerce' ) . '</label>';
        echo '<select id="' . esc_attr( $id ) . '-display" name="' . esc_attr( $name ) . '[display]">';
        echo '<option value="days" ' . selected( $rule['display'], 'days', false ) . '>' . esc_html__( 'Working days (e.g. 3–5 working days)', 'bobs-order-manager-for-woocommerce' ) . '</option>';
        echo '<option value="dates" ' . selected( $rule['display'], 'dates', false ) . '>' . esc_html__( 'Calculated calendar dates (e.g. 4–6 Nov)', 'bobs-order-manager-for-woocommerce' ) . '</option>';
        echo '</select></div></div></div>';
    }
    public function product_fields() {
        global $product_object;
        $product = $product_object instanceof WC_Product ? $product_object : null;
        $rule = array( 'mode' => $product ? $product->get_meta( '_bobsorma_estimate_mode', true ) : 'inherit' );
        foreach ( array( 'min', 'max', 'display' ) as $field ) { $rule[ $field ] = $product ? $product->get_meta( '_bobsorma_estimate_' . $field, true ) : ''; }
        $rule = wp_parse_args( $rule, self::defaults() );
        if ( empty( $rule['mode'] ) ) { $rule['mode'] = 'inherit'; }
        echo '<div class="bobsorma-product-rules bobsorma-est-admin-panel">';
        echo '<div class="bobsorma-est-heading">' . esc_html__( 'Estimated delivery — Free', 'bobs-order-manager-for-woocommerce' ) . '</div>';
        echo '<div class="bobsorma-est-help">' . esc_html__( 'Use the shop default or override this product with its own working-day estimate. You can also set optional restock dates below for out-of-stock or backordered items.', 'bobs-order-manager-for-woocommerce' ) . '</div>';
        self::rule_editor( $rule, 'bobsorma_product' );
        self::free_restock_fields( $product, 'bobsorma_free_restock_product' );
        echo '</div>';
    }
    /** Simple Free date fields; WooCommerce's normal product-edit nonce protects saving. */
    private static function free_restock_fields( $product, $name ) {
        $start = $product instanceof WC_Product ? self::safe_date( $product->get_meta( '_bobsorma_free_restock_start', true ) ) : '';
        $end = $product instanceof WC_Product ? self::safe_date( $product->get_meta( '_bobsorma_free_restock_end', true ) ) : '';
        // Dedicated field wrappers keep WooCommerce's floated admin labels away from date inputs.
        // The same markup works inside the main Shipping panel and each Variations panel.
        $field_id = 'bobsorma-free-restock-' . sanitize_html_class( str_replace( array( '[', ']' ), '-', $name ) );
        echo '<fieldset class="bobsorma-free-restock">';
        echo '<legend><strong>' . esc_html__( 'Expected restock dates (Free)', 'bobs-order-manager-for-woocommerce' ) . '</strong></legend>';
        echo '<p class="description">' . esc_html__( 'Optional. If the item is out of stock or on backorder, delivery is estimated after these dates. Leave both blank if the restock date is unknown. For a variation, blank dates use the parent product dates. These dates do not change WooCommerce inventory or backorder settings.', 'bobs-order-manager-for-woocommerce' ) . '</p>';
        echo '<div class="bobsorma-free-restock-fields">';
        echo '<div class="bobsorma-free-restock-field"><label for="' . esc_attr( $field_id . '-start' ) . '">' . esc_html__( 'First expected restock date', 'bobs-order-manager-for-woocommerce' ) . '</label>';
        echo '<input type="date" id="' . esc_attr( $field_id . '-start' ) . '" name="' . esc_attr( $name ) . '[start]" value="' . esc_attr( $start ) . '"></div>';
        echo '<div class="bobsorma-free-restock-field"><label for="' . esc_attr( $field_id . '-end' ) . '">' . esc_html__( 'Last expected restock date', 'bobs-order-manager-for-woocommerce' ) . '</label>';
        echo '<input type="date" id="' . esc_attr( $field_id . '-end' ) . '" name="' . esc_attr( $name ) . '[end]" value="' . esc_attr( $end ) . '"></div>';
        echo '</div></fieldset>';
    }
    private static function save_free_restock( $product, $raw ) {
        if ( ! $product instanceof WC_Product || ! is_array( $raw ) ) { return; }
        $start = self::safe_date( $raw['start'] ?? '' );
        $end = self::safe_date( $raw['end'] ?? '' );
        if ( ! $start || ! $end || $start > $end ) { $start = ''; $end = ''; }
        $product->update_meta_data( '_bobsorma_free_restock_start', $start );
        $product->update_meta_data( '_bobsorma_free_restock_end', $end );
    }
    private static function update_product( $product, $raw ) {
        $clean = self::sanitize_rule( $raw, true );
        foreach ( $clean as $key => $value ) { $product->update_meta_data( '_bobsorma_estimate_' . $key, $value ); }
    }
    /** Verify the original WooCommerce product edit or variation AJAX submission. */
    private static function verified_product_save() {
        if ( ! current_user_can( 'edit_products' ) ) { return false; }
        if ( isset( $_POST['woocommerce_meta_nonce'] ) ) {
            $nonce = sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) );
            return (bool) wp_verify_nonce( $nonce, 'woocommerce_save_data' );
        }
        if ( wp_doing_ajax() && isset( $_POST['security'] ) ) {
            $nonce = sanitize_text_field( wp_unslash( $_POST['security'] ) );
            return (bool) wp_verify_nonce( $nonce, 'save-variations' );
        }
        return false;
    }
    public function save_product( $product ) {
        if ( ! $product instanceof WC_Product || ! self::verified_product_save() ) { return; }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified_product_save() checks the WooCommerce product/variation nonce before these fields are read.
        if ( isset( $_POST['bobsorma_product'] ) && is_array( $_POST['bobsorma_product'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified_product_save() checks the WooCommerce product/variation nonce before these fields are read.
            self::update_product( $product, map_deep( wp_unslash( $_POST['bobsorma_product'] ), 'sanitize_text_field' ) );
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified_product_save() checks the WooCommerce product/variation nonce before these fields are read.
        if ( isset( $_POST['bobsorma_free_restock_product'] ) && is_array( $_POST['bobsorma_free_restock_product'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified_product_save() checks the WooCommerce product/variation nonce before these fields are read.
            self::save_free_restock( $product, map_deep( wp_unslash( $_POST['bobsorma_free_restock_product'] ), 'sanitize_text_field' ) );
        }
    }
    public function variation_fields( $loop, $variation_data, $variation ) {
        $product = wc_get_product( $variation->ID );
        if ( ! $product ) { return; }
        $rule = array( 'mode' => $product->get_meta( '_bobsorma_estimate_mode', true ) );
        foreach ( array( 'min', 'max', 'display' ) as $field ) { $rule[ $field ] = $product->get_meta( '_bobsorma_estimate_' . $field, true ); }
        $rule = wp_parse_args( $rule, self::defaults() );
        if ( ! $rule['mode'] ) { $rule['mode'] = 'inherit'; }
        echo '<div class="bobsorma-variation-fields bobsorma-est-admin-panel">';
        echo '<div class="bobsorma-est-heading">' . esc_html__( 'Estimated delivery override — Free', 'bobs-order-manager-for-woocommerce' ) . '</div>';
        self::rule_editor( $rule, 'bobsorma_variation[' . absint( $loop ) . ']', true, true );
        self::free_restock_fields( $product, 'bobsorma_free_restock_variation[' . absint( $loop ) . ']' );
        echo '</div>';
    }
    public function save_variation( $variation_id, $loop ) {
        if ( ! self::verified_product_save() || ( ! current_user_can( 'edit_post', $variation_id ) && ! current_user_can( 'edit_products' ) ) ) { return; }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified_product_save() checks the WooCommerce product/variation nonce before these fields are read.
        $has_estimate = isset( $_POST['bobsorma_variation'][ $loop ] ) && is_array( $_POST['bobsorma_variation'][ $loop ] );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified_product_save() checks the WooCommerce product/variation nonce before these fields are read.
        $has_restock = isset( $_POST['bobsorma_free_restock_variation'][ $loop ] ) && is_array( $_POST['bobsorma_free_restock_variation'][ $loop ] );
        if ( ! $has_estimate && ! $has_restock ) { return; }
        $product = wc_get_product( $variation_id );
        if ( $product instanceof WC_Product ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified_product_save() checks the WooCommerce product/variation nonce before these fields are read.
            if ( $has_estimate ) { self::update_product( $product, map_deep( wp_unslash( $_POST['bobsorma_variation'][ $loop ] ), 'sanitize_text_field' ) ); }
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified_product_save() checks the WooCommerce product/variation nonce before these fields are read.
            if ( $has_restock ) { self::save_free_restock( $product, map_deep( wp_unslash( $_POST['bobsorma_free_restock_variation'][ $loop ] ), 'sanitize_text_field' ) ); }
            $product->save();
        }
    }
    public function product_display() {
        global $product;
        if ( ! $product instanceof WC_Product || ! $product->needs_shipping() ) { return; }
        $estimate = self::estimate( $product );
        echo '<div class="bobsorma-product-estimate" aria-live="polite">🚚 <span>' . esc_html( $estimate['text'] ) . '</span></div>';
    }
    public function product_assets() {
        if ( function_exists( 'is_product' ) && is_product() ) {
            wp_enqueue_script( 'bobsorma-product', plugins_url( 'assets/product.js', BOST_FILE ), array( 'jquery' ), BOST_VERSION, true );
            wp_enqueue_style( 'bobsorma-estimate', plugins_url( 'assets/estimates.css', BOST_FILE ), array(), BOST_VERSION );
            global $post;
            if ( $post ) {
                $product = wc_get_product( $post->ID );
                if ( $product && $product->is_type( 'variable' ) ) {
                    $values = array();
                    foreach ( $product->get_children() as $id ) { $variation = wc_get_product( $id ); if ( $variation && $variation->needs_shipping() ) { $values[ $id ] = self::estimate( $variation )['text']; } }
                    wp_localize_script( 'bobsorma-product', 'bobsormaVariationEstimates', $values );
                }
            }
        }
    }
    public function admin_assets() {
        $screen = get_current_screen();
        if ( ! $screen ) { return; }
        if ( in_array( $screen->id, array( 'product', 'bobs-delivery-tracking_page_bobsorma-estimates', 'bobs-order-manager_page_bobsorma-estimates', 'woocommerce_page_bobsorma-estimates' ), true ) ) {
            wp_enqueue_script( 'bobsorma-estimate-admin', plugins_url( 'assets/estimates-admin.js', BOST_FILE ), array(), BOST_VERSION, true );
            if ( 'product' === $screen->id ) { wp_enqueue_style( 'bobsorma-estimate-product-admin', plugins_url( 'assets/product-admin.css', BOST_FILE ), array(), BOST_VERSION ); }
        }
    }
    public function cart_item_data( $data, $cart_item ) {
        $product = isset( $cart_item['data'] ) ? $cart_item['data'] : null;
        if ( $product instanceof WC_Product && $product->needs_shipping() ) {
            $estimate = self::estimate( $product, null, isset( $cart_item['quantity'] ) ? $cart_item['quantity'] : 1 );
            $data[] = array( 'key' => __( 'Delivery estimate', 'bobs-order-manager-for-woocommerce' ), 'value' => $estimate['text'], 'display' => $estimate['text'] );
        }
        return $data;
    }
    public function cart_combined_estimate() {
        if ( ! function_exists( 'WC' ) || ! WC()->cart ) { return; }
        $from = ''; $to = ''; $count = 0;
        foreach ( WC()->cart->get_cart() as $entry ) {
            $product = isset( $entry['data'] ) ? $entry['data'] : null;
            if ( ! $product instanceof WC_Product || ! $product->needs_shipping() ) { continue; }
            $one = self::estimate( $product, null, isset( $entry['quantity'] ) ? $entry['quantity'] : 1 );
            if ( ! $one['from'] || ! $one['to'] ) { return; }
            $from = max( $from, $one['from'] );
            $to = max( $to, $one['to'] );
            $count++;
        }
        if ( $count < 2 || ! $from || ! $to ) { return; }
        /* translators: 1: start date of combined delivery estimate; 2: end date. */
        $label = sprintf( __( '%1$s – %2$s', 'bobs-order-manager-for-woocommerce' ), self::date_label( $from ), self::date_label( $to ) );
        echo '<tr class="bobsorma-combined-delivery"><th>' . esc_html__( 'Estimated delivery if shipped together', 'bobs-order-manager-for-woocommerce' ) . '</th><td data-title="' . esc_attr__( 'Estimated delivery', 'bobs-order-manager-for-woocommerce' ) . '">' . esc_html( $label ) . '</td></tr>';
    }
    public function snapshot_order_item( $item, $cart_item_key, $values, $order ) {
        $product = isset( $values['data'] ) ? $values['data'] : null;
        if ( $product instanceof WC_Product && $product->needs_shipping() ) { $item->update_meta_data( '_bobsorma_estimate_snapshot', self::estimate( $product, null, isset( $values['quantity'] ) ? $values['quantity'] : 1 ) ); }
    }
    public function snapshot_store_api_order( $order ) {
        if ( ! $order instanceof WC_Order ) { return; }
        foreach ( $order->get_items() as $item ) {
            if ( ! $item->get_meta( '_bobsorma_estimate_snapshot', true ) ) {
                $product = $item->get_product();
                if ( $product && $product->needs_shipping() ) { $item->update_meta_data( '_bobsorma_estimate_snapshot', self::estimate( $product, null, $item->get_quantity() ) ); $item->save(); }
            }
        }
    }
    /** Preserve each item's estimate from checkout rather than silently changing historic promises. */
    public static function order_item_estimate_text( $item ) {
        if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) { return ''; }
        $data = $item->get_meta( '_bobsorma_estimate_snapshot', true );
        if ( ! is_array( $data ) ) { return ''; }
        $from = self::safe_date( $data['from'] ?? '' );
        $to = self::safe_date( $data['to'] ?? '' );
        if ( $from && $to ) {
            return 'Estimated delivery: ' . self::date_label( $from ) . ( $from === $to ? '' : ' – ' . self::date_label( $to ) );
        }
        return isset( $data['text'] ) && is_scalar( $data['text'] ) ? sanitize_text_field( (string) $data['text'] ) : '';
    }
    /** WooCommerce classic and HPOS admin order editors call this hook per line item. */
    public function admin_order_item_estimate( $item_id, $item, $product ) {
        if ( ! is_admin() || ! is_object( $item ) || ! method_exists( $item, 'get_type' ) || 'line_item' !== $item->get_type() ) { return; }
        $label = self::order_item_estimate_text( $item );
        if ( '' !== $label ) { echo '<div class="bobsorma-admin-item-estimate" style="margin:6px 0 0;color:#385b78;font-size:12px"><strong>' . esc_html( $label ) . '</strong></div>'; }
    }
    public function order_estimates( $order ) {
        if ( ! $order instanceof WC_Order ) { return; }
        $html = '';
        foreach ( $order->get_items() as $item ) {
            $snapshot = $item->get_meta( '_bobsorma_estimate_snapshot', true );
            if ( is_array( $snapshot ) && ! empty( $snapshot['text'] ) ) {
                $html .= '<li><strong>' . esc_html( $item->get_name() ) . '</strong> — ' . esc_html( $snapshot['text'] ) . '</li>';
            }
        }
        if ( $html ) { echo '<section class="bobsorma-order-estimates"><h2>' . esc_html__( 'Estimated delivery', 'bobs-order-manager-for-woocommerce' ) . '</h2><ul>' . wp_kses_post( $html ) . '</ul><p><small>' . esc_html__( 'Estimated when the order was placed; courier updates may provide a revised delivery window.', 'bobs-order-manager-for-woocommerce' ) . '</small></p></section>'; }
    }
}
