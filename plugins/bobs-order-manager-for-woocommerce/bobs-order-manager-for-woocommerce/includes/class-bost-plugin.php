<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class BOST_Plugin {
    private static $instance = null;

    public static function boot() {
        if ( ! class_exists( 'WooCommerce' ) ) {
            if ( is_admin() ) {
                add_action( 'admin_notices', static function () {
                    echo '<div class="notice notice-warning"><p>' . esc_html__( 'Bobs Delivery & Tracking requires WooCommerce to be active.', 'bobs-order-manager-for-woocommerce' ) . '</p></div>';
                } );
            }
            return;
        }
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
    }

    public static function activate() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table   = $wpdb->prefix . 'bost_shipments';
        $charset = $wpdb->get_charset_collate();
        $sql     = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned NOT NULL,
            courier varchar(40) NOT NULL,
            custom_courier varchar(100) NOT NULL DEFAULT '',
            tracking_number varchar(120) NOT NULL,
            tracking_hash char(64) NOT NULL,
            booking_provider varchar(40) NOT NULL DEFAULT '',
            booking_reference varchar(120) NOT NULL DEFAULT '',
            custom_url varchar(255) NOT NULL DEFAULT '',
            status varchar(30) NOT NULL DEFAULT 'label_created',
            status_source varchar(20) NOT NULL DEFAULT 'manual',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            notified_at datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY order_id (order_id),
            KEY tracking_hash (tracking_hash),
            KEY status (status),
            KEY updated_at (updated_at)
        ) {$charset};";
        dbDelta( $sql );
        update_option( 'bost_db_version', BOST_VERSION, false );

        $page_id = absint( get_option( 'bost_tracking_page_id', 0 ) );
        if ( ! $page_id || 'trash' === get_post_status( $page_id ) || ! get_post( $page_id ) ) {
            $page_id = wp_insert_post( array(
                'post_title'   => __( 'Track Your Parcel', 'bobs-order-manager-for-woocommerce' ),
                'post_name'    => 'track-your-parcel',
                'post_status'  => 'publish',
                'post_type'    => 'page',
                'post_content' => '[bobs_order_tracking]',
            ), true );
            if ( ! is_wp_error( $page_id ) ) {
                update_option( 'bost_tracking_page_id', absint( $page_id ), false );
            }
        }
    }

    private function __construct() {
        // Show the parcel editor in its own full-width order meta box, outside WooCommerce's General column.
        add_action( 'add_meta_boxes', array( $this, 'register_order_tracking_metabox' ) );
        BOBSORMA_Fulfilment::boot();
        BOBSORMA_History::boot();
        add_action( 'wp_ajax_bost_save_shipments', array( $this, 'save_shipments' ) );
        add_action( 'admin_menu', array( $this, 'register_admin' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'front_assets' ) );
        add_shortcode( 'bobs_order_tracking', array( $this, 'tracking_shortcode' ) );
        add_action( 'woocommerce_order_details_after_order_table', array( $this, 'order_tracking_details' ) );
        add_action( 'woocommerce_delete_order', array( $this, 'delete_order_shipments' ) );
        add_action( 'wp_ajax_bost_quick_add', array( $this, 'quick_add' ) );
        add_action( 'admin_post_bobsorma_save_couriers', array( $this, 'save_couriers' ) );
        add_action( 'admin_post_bobsorma_add_courier', array( $this, 'add_courier' ) );
        add_filter( 'manage_edit-shop_order_columns', array( $this, 'orders_columns' ), 22 );
        add_action( 'manage_shop_order_posts_custom_column', array( $this, 'legacy_orders_column' ), 22, 2 );
        add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'orders_columns' ), 22 );
        add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'hpos_orders_column' ), 22, 2 );
        add_filter( 'woocommerce_my_account_my_orders_columns', array( $this, 'my_orders_column' ) );
        add_action( 'woocommerce_my_account_my_orders_column_bost_tracking', array( $this, 'my_orders_column_value' ) );
    }

    private static function table() {
        global $wpdb;
        return $wpdb->prefix . 'bost_shipments';
    }

    /** Stable courier IDs are retained so existing shipments and Pro API mappings remain valid. */
    private static function default_couriers() {
        return array(
            'royalmail'    => array( 'name' => 'Royal Mail', 'url' => 'https://www.royalmail.com/track-your-item' ),
            'parcelforce'  => array( 'name' => 'Parcelforce', 'url' => 'https://www.parcelforce.com/track-trace' ),
            'evri'         => array( 'name' => 'Evri', 'url' => 'https://www.evri.com/track-a-parcel' ),
            'dpd'          => array( 'name' => 'DPD', 'url' => 'https://tracking.dpd.co.uk/' ),
            'dhl'          => array( 'name' => 'DHL', 'url' => 'https://www.dhl.com/gb-en/home/tracking.html' ),
            'yodel'        => array( 'name' => 'Yodel (now InPost)', 'url' => 'https://inpost.co.uk/tracking' ),
            'ups'          => array( 'name' => 'UPS', 'url' => 'https://www.ups.com/gb/en/support/tracking-support' ),
            'inpost'       => array( 'name' => 'InPost', 'url' => 'https://inpost.co.uk/tracking' ),
            'parcelmonkey' => array( 'name' => 'Parcel Monkey', 'url' => 'https://www.parcelmonkey.co.uk/tracking.php' ),
            'parcelhero'   => array( 'name' => 'ParcelHero', 'url' => 'https://www.parcelhero.com/en-gb/parcel-tracking' ),
            'other'        => array( 'name' => 'Other courier (one-off)', 'url' => '' ),
        );
    }

    /** Use only saved courier records with safe, predictable IDs and field types. */
    public static function couriers() {
        $defaults = self::default_couriers();
        $overrides = get_option( 'bobsorma_courier_overrides', array() );
        if ( is_array( $overrides ) ) {
            foreach ( $overrides as $key => $item ) {
                if ( 'other' !== $key && isset( $defaults[ $key ] ) && is_array( $item ) ) {
                    $name = isset( $item['name'] ) ? sanitize_text_field( $item['name'] ) : '';
                    $url  = isset( $item['url'] ) ? (string) $item['url'] : '';
                    if ( '' !== trim( $name ) ) { $defaults[ $key ]['name'] = $name; }
                    if ( '' !== $url ) { $defaults[ $key ]['url'] = $url; }
                }
            }
        }
        $custom = get_option( 'bobsorma_custom_couriers', array() );
        if ( is_array( $custom ) ) {
            foreach ( $custom as $key => $item ) {
                if ( preg_match( '/^custom-[a-z0-9-]{1,33}$/', (string) $key ) && is_array( $item ) && ! empty( $item['name'] ) && ! empty( $item['url'] ) ) {
                    $defaults[ $key ] = array( 'name' => sanitize_text_field( $item['name'] ), 'url' => (string) $item['url'] );
                }
            }
        }
        return $defaults;
    }

    /** Keep the replacement placeholder intact when sanitising a saved URL. */
    public static function sanitise_tracking_template( $raw, $require_token = false ) {
        $raw = trim( (string) $raw );
        if ( strlen( $raw ) > 255 || ( $require_token && false === strpos( $raw, '{tracking_number}' ) ) ) { return ''; }
        $marker = 'BDTTRACKINGNUMBERPLACEHOLDER';
        $url = str_replace( $marker, '{tracking_number}', esc_url_raw( str_replace( '{tracking_number}', $marker, $raw ), array( 'https' ) ) );
        // Validate protocol, public host and template expansion; do not permit javascript or local/internal destinations.
        $check_url = str_replace( '{tracking_number}', 'EXAMPLE123', $url );
        $parts = wp_parse_url( $check_url );
        if ( ! is_array( $parts ) || ( $parts['scheme'] ?? '' ) !== 'https' || empty( $parts['host'] ) || ! wp_http_validate_url( $check_url ) ) { return ''; }
        return $url;
    }

    /** Never interpolate a tracking number except as a URL-encoded placeholder. */
    public static function expand_tracking_template( $template, $number ) {
        $template = (string) $template;
        if ( ! $template ) { return ''; }
        $url = str_replace( '{tracking_number}', rawurlencode( (string) $number ), $template );
        return esc_url_raw( $url, array( 'https', 'http' ) );
    }

    private static function is_live_status( $row ) {
        return in_array( (string) ( $row['status_source'] ?? '' ), array( 'aftership', 'direct_api', 'track123' ), true );
    }

    public static function customer_status_label( $row ) {
        if ( ! self::is_live_status( $row ) ) { return __( 'Tracking provided', 'bobs-order-manager-for-woocommerce' ); }
        $statuses = self::statuses();
        return $statuses[ $row['status'] ] ?? __( 'Courier update', 'bobs-order-manager-for-woocommerce' );
    }

    public static function available_couriers() {
        $all = self::couriers();
        $disabled = (array) get_option( 'bobsorma_disabled_couriers', array() );
        return array_diff_key( $all, array_fill_keys( array_diff( $disabled, array( 'other' ) ), true ) );
    }

    public static function statuses() {
        return array(
            'label_created'     => __( 'Tracking added / label created', 'bobs-order-manager-for-woocommerce' ),
            'collected'         => __( 'Collected by courier', 'bobs-order-manager-for-woocommerce' ),
            'in_transit'        => __( 'In transit', 'bobs-order-manager-for-woocommerce' ),
            'out_for_delivery'  => __( 'Out for delivery', 'bobs-order-manager-for-woocommerce' ),
            'delivery_attempted'=> __( 'Delivery attempted', 'bobs-order-manager-for-woocommerce' ),
            'delayed'           => __( 'Delayed / issue', 'bobs-order-manager-for-woocommerce' ),
            'delivered'         => __( 'Delivered', 'bobs-order-manager-for-woocommerce' ),
            'available_for_pickup' => __( 'Ready for collection', 'bobs-order-manager-for-woocommerce' ),
            'returned'          => __( 'Returned to sender', 'bobs-order-manager-for-woocommerce' ),
        );
    }

    private static function normalize_number( $number ) {
        return strtoupper( preg_replace( '/\\s+/', '', trim( (string) $number ) ) );
    }


    /**
     * After checkout-email ownership is verified, put the requested tracking
     * number first. Keep every other parcel in its original saved order.
     * This is presentation-only: no shipment rows or statuses are updated.
     */
    private static function searched_shipments_first( $shipments, $number ) {
        $needle = self::normalize_number( $number );
        if ( '' === $needle || ! is_array( $shipments ) ) {
            return $shipments;
        }
        $requested = array();
        $other = array();
        foreach ( $shipments as $shipment ) {
            $candidate = is_array( $shipment ) ? self::normalize_number( $shipment['tracking_number'] ?? '' ) : '';
            if ( '' !== $candidate && hash_equals( $needle, $candidate ) ) {
                $requested[] = $shipment;
            } else {
                $other[] = $shipment;
            }
        }
        return array_merge( $requested, $other );
    }
    private static function booking_providers() {
        return array( '' => __( 'Booked directly / not applicable', 'bobs-order-manager-for-woocommerce' ), 'parcelmonkey' => 'Parcel Monkey', 'parcelhero' => 'ParcelHero' );
    }

    public static function get_shipments( $order_id ) {
        global $wpdb;
        if ( ! absint( $order_id ) ) {
            return array();
        }
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned shipment/document tables, live state or transactional operation; caching would risk stale records.
        return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE order_id = %d ORDER BY id ASC", $table, absint( $order_id ) ), ARRAY_A );
    }

    private static function courier_label( $row ) {
        $couriers = self::couriers();
        $key = $row['courier'];
        if ( 'other' === $key && ! empty( $row['custom_courier'] ) ) {
            return $row['custom_courier'];
        }
        return isset( $couriers[ $key ] ) ? $couriers[ $key ]['name'] : __( 'Courier', 'bobs-order-manager-for-woocommerce' );
    }

    private static function courier_link( $row ) {
        $couriers = self::couriers();
        $key = $row['courier'];
        if ( 'other' === $key && ! empty( $row['custom_url'] ) ) {
            return self::expand_tracking_template( $row['custom_url'], $row['tracking_number'] );
        }
        return isset( $couriers[ $key ] ) ? self::expand_tracking_template( $couriers[ $key ]['url'], $row['tracking_number'] ) : '';
    }

    private static function courier_link_auto_fills( $row ) {
        $couriers = self::couriers();
        $key = $row['courier'];
        $template = 'other' === $key ? ( $row['custom_url'] ?? '' ) : ( $couriers[ $key ]['url'] ?? '' );
        return false !== strpos( (string) $template, '{tracking_number}' );
    }

    private static function tracking_page_url( $number = '' ) {
        $id = absint( get_option( 'bost_tracking_page_id', 0 ) );
        $url = $id && 'publish' === get_post_status( $id ) ? get_permalink( $id ) : home_url( '/track-your-parcel/' );
        return $number ? add_query_arg( 'bost_number', rawurlencode( $number ), $url ) : $url;
    }

    public function admin_assets( $hook ) {
        // This small stylesheet affects only this plugin's own sidebar menu item.
        // The admin sidebar is visible on every screen for authorised shop staff.
        if ( current_user_can( 'manage_woocommerce' ) ) {
            wp_enqueue_style( 'bobsorma-admin-menu', plugins_url( 'assets/admin-menu.css', BOST_FILE ), array(), BOST_VERSION );
        }
        // Order edit scripts only run on WooCommerce order screens; the panel uses its own AJAX save.
        $screen = get_current_screen();
        $order_editor_screens = array( 'shop_order', 'woocommerce_page_wc-orders', 'admin_page_wc-orders' );
        if ( function_exists( 'wc_get_page_screen_id' ) ) {
            $order_editor_screens[] = wc_get_page_screen_id( 'shop-order' );
        }
        if ( $screen && in_array( $screen->id, array_filter( array_unique( $order_editor_screens ) ), true ) ) {
            wp_enqueue_style( 'bost-admin', plugins_url( 'assets/admin.css', BOST_FILE ), array(), BOST_VERSION );
            wp_enqueue_script( 'bost-admin', plugins_url( 'assets/admin.js', BOST_FILE ), array(), BOST_VERSION, true );
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter or escaped status notice; no state change.
        if ( $screen && isset( $_GET['page'] ) && 'bost-tracking' === sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
            wp_enqueue_style( 'bost-courier-settings', plugins_url( 'assets/courier-settings.css', BOST_FILE ), array(), BOST_VERSION );
        }
        if ( $screen && in_array( $screen->id, array( 'edit-shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
            wp_enqueue_script( 'bobsorma-quick', plugins_url( 'assets/quick-entry.js', BOST_FILE ), array(), BOST_VERSION, true );
            wp_localize_script( 'bobsorma-quick', 'bobsormaQuick', array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'bost_quick_add' ), 'couriers' => array_diff_key( self::available_couriers(), array( 'other' => true ) ), 'defaultCourier' => get_option( 'bobsorma_default_courier', 'royalmail' ) ) );
        }
    }

    public function front_assets() {
        // Load only where the shortcode, account or checkout order details may be shown.
        $post = get_post();
        $shortcode_page = $post && has_shortcode( $post->post_content, 'bobs_order_tracking' );
        $account_or_checkout = ( function_exists( 'is_account_page' ) && is_account_page() ) || ( function_exists( 'is_checkout' ) && is_checkout() );
        if ( $shortcode_page || $account_or_checkout ) {
            wp_enqueue_style( 'bost-public', plugins_url( 'assets/public.css', BOST_FILE ), array(), BOST_VERSION );
        }
    }

    private static function can_manage_shipments() {
        return current_user_can( 'edit_shop_orders' ) || current_user_can( 'manage_woocommerce' );
    }

    /**
     * Use a proper WordPress/WooCommerce order meta box rather than nesting tracking
     * inside the one-third-width General column of the WooCommerce Order data box.
     * Both the classic order editor and the HPOS wc-orders editor support meta boxes.
     */
    public function register_order_tracking_metabox() {
        if ( ! self::can_manage_shipments() ) {
            return;
        }
        $screen = get_current_screen();
        if ( ! $screen ) {
            return;
        }
        $order_screens = array( 'shop_order' );
        if ( function_exists( 'wc_get_page_screen_id' ) ) {
            $order_screens[] = wc_get_page_screen_id( 'shop-order' );
        }
        if ( ! in_array( $screen->id, array_filter( array_unique( $order_screens ) ), true ) ) {
            return;
        }
        add_meta_box(
            'bobsorma-order-tracking',
            __( 'Tracking Information', 'bobs-order-manager-for-woocommerce' ),
            array( $this, 'order_tracking_metabox_content' ),
            $screen->id,
            'normal',
            'low'
        );
    }

    /** Resolve WP_Post for legacy orders and WC_Order for HPOS before rendering. */
    public function order_tracking_metabox_content( $post_or_order ) {
        $order = $post_or_order instanceof WC_Order ? $post_or_order : null;
        if ( ! $order && $post_or_order instanceof WP_Post ) {
            $order = wc_get_order( $post_or_order->ID );
        }
        if ( $order instanceof WC_Order ) {
            $this->order_admin_panel( $order );
        } else {
            echo '<p>' . esc_html__( 'Save the order first to add parcel tracking.', 'bobs-order-manager-for-woocommerce' ) . '</p>';
        }
    }

    public function order_admin_panel( $order ) {
        if ( ! $order instanceof WC_Order || ! self::can_manage_shipments() ) {
            return;
        }
        $rows      = self::get_shipments( $order->get_id() );
        $couriers  = self::couriers();
        $statuses  = self::statuses();
        $providers = self::booking_providers();
        $item_catalog = BOBSORMA_Fulfilment::items( $order );
        $allocations = BOBSORMA_Fulfilment::allocations( $order );
        $dispatched = BOBSORMA_Fulfilment::dispatch_dates( $order );
        $collection = BOBSORMA_Fulfilment::is_collection( $order );
        ?>
        <div class="bost-order-panel" id="bost-panel" data-order="<?php echo esc_attr( $order->get_id() ); ?>" data-original-count="<?php echo esc_attr( count( $rows ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'bost_save_' . $order->get_id() ) ); ?>" data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
            <p class="description"><?php esc_html_e( 'Add one or more parcels, set a manual status and optionally email the customer. Courier tracking links open the courier’s website. Optional Pro live updates are managed under Parcel Tracking → Live Tracking. Changing a live status manually pauses its automatic updates until resumed.', 'bobs-order-manager-for-woocommerce' ); ?></p>
            <div class="bobsorma-fulfilment-options">
                <div><label for="bobsorma-fulfilment-mode"><strong><?php esc_html_e( 'Fulfilment method', 'bobs-order-manager-for-woocommerce' ); ?></strong></label>
                    <select id="bobsorma-fulfilment-mode"><option value="delivery" <?php selected( ! $collection ); ?>><?php esc_html_e( 'Courier delivery', 'bobs-order-manager-for-woocommerce' ); ?></option><option value="collection" <?php selected( $collection ); ?>><?php esc_html_e( 'Customer collection', 'bobs-order-manager-for-woocommerce' ); ?></option></select></div>
                <div class="bobsorma-collection-settings">
                    <label for="bobsorma-collection-date"><?php esc_html_e( 'Estimated collection-ready date (optional)', 'bobs-order-manager-for-woocommerce' ); ?></label>
                    <input type="date" id="bobsorma-collection-date" value="<?php echo esc_attr( $order->get_meta( '_bobsorma_collection_estimate', true ) ); ?>">
                    <label for="bobsorma-collection-note"><?php esc_html_e( 'Collection instructions (optional)', 'bobs-order-manager-for-woocommerce' ); ?></label>
                    <textarea id="bobsorma-collection-note" rows="2" maxlength="1000" placeholder="<?php esc_attr_e( 'e.g. Collection opening hours or where to collect', 'bobs-order-manager-for-woocommerce' ); ?>"><?php echo esc_textarea( $order->get_meta( '_bobsorma_collection_note', true ) ); ?></textarea>
                    <?php if ( $order->get_meta( '_bobsorma_collection_ready_at', true ) ) : ?><p class="description"><strong><?php esc_html_e( 'This order has already been marked ready for collection.', 'bobs-order-manager-for-woocommerce' ); ?></strong></p><?php endif; ?>
                </div>
            </div>
            <p id="bobsorma-allocation-feedback" class="description" role="status" aria-live="polite">Product quantities assigned to a parcel are reserved; they cannot also be assigned to a second parcel.</p>
            <div id="bost-rows" aria-label="<?php esc_attr_e( 'Order parcels', 'bobs-order-manager-for-woocommerce' ); ?>">
                <?php foreach ( $rows as $row ) : self::admin_row( $row, $couriers, $statuses, $providers, $item_catalog, $allocations, $dispatched ); endforeach; ?>
            </div>
            <template id="bost-row-template"><?php self::admin_row( array(), $couriers, $statuses, $providers, $item_catalog, array(), array() ); ?></template>
            <div class="bost-actions">
                <button type="button" class="button" id="bost-add-row"><?php esc_html_e( '+ Add parcel', 'bobs-order-manager-for-woocommerce' ); ?></button>
                <button type="button" class="button button-primary" id="bost-save-rows"><?php esc_html_e( 'Save tracking', 'bobs-order-manager-for-woocommerce' ); ?></button>
                <button type="button" class="button button-secondary" id="bobsorma-dispatch-order"><?php esc_html_e( 'Save & mark dispatched', 'bobs-order-manager-for-woocommerce' ); ?></button>
                <button type="button" class="button button-secondary" id="bobsorma-ready-collection"><?php esc_html_e( 'Mark ready for collection', 'bobs-order-manager-for-woocommerce' ); ?></button>
            </div>
            <div class="bobsorma-dispatch-choices">
                <label><input type="checkbox" id="bobsorma-dispatch-notify" checked> <?php esc_html_e( 'Send customer a dispatch / ready-for-collection email', 'bobs-order-manager-for-woocommerce' ); ?></label>
                <label><input type="checkbox" id="bobsorma-complete-order"> <?php esc_html_e( 'Also complete the WooCommerce order, but only if fully dispatched and paid', 'bobs-order-manager-for-woocommerce' ); ?></label>
            </div>
            <label class="bost-notify"><input type="checkbox" id="bost-notify-customer" /> <?php esc_html_e( 'Email tracking details to customer when I click Save tracking', 'bobs-order-manager-for-woocommerce' ); ?></label>
            <p id="bost-save-message" role="status" aria-live="polite"></p>
            <p class="description"><?php esc_html_e( 'Manual statuses are provided by the shop. When Pro live tracking is connected, courier updates are identified separately.', 'bobs-order-manager-for-woocommerce' ); ?></p>
            <p><a href="<?php echo esc_url( self::tracking_page_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View customer tracking page', 'bobs-order-manager-for-woocommerce' ); ?></a></p>
            <?php BOBSORMA_History::admin_panel( $order ); ?>
        </div>
        <?php
    }

    private static function admin_row( $row, $couriers, $statuses, $providers, $item_catalog = array(), $allocations = array(), $dispatched = array() ) {
        $row = wp_parse_args( $row, array( 'id' => 0, 'courier' => get_option( 'bobsorma_default_courier', 'royalmail' ), 'custom_courier' => '', 'tracking_number' => '', 'booking_provider' => '', 'booking_reference' => '', 'custom_url' => '', 'status' => 'label_created' ) );
        ?>
        <div class="bost-row" data-id="<?php echo esc_attr( $row['id'] ); ?>">
            <div class="bost-row-head"><strong><?php esc_html_e( 'Parcel', 'bobs-order-manager-for-woocommerce' ); ?></strong> <button type="button" class="button-link-delete bost-remove-row"><?php esc_html_e( 'Remove parcel', 'bobs-order-manager-for-woocommerce' ); ?></button></div>
            <div class="bost-fields">
                <label><?php esc_html_e( 'Delivery company', 'bobs-order-manager-for-woocommerce' ); ?><select data-field="courier">
                    <?php foreach ( $couriers as $slug => $courier ) : ?><option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $row['courier'], $slug ); ?> <?php disabled( 'other' !== $slug && in_array( $slug, (array) get_option( 'bobsorma_disabled_couriers', array() ), true ) && $slug !== $row['courier'] ); ?>><?php echo esc_html( $courier['name'] ); ?></option><?php endforeach; ?>
                </select></label>
                <label><?php esc_html_e( 'Tracking number', 'bobs-order-manager-for-woocommerce' ); ?><input type="text" data-field="tracking_number" maxlength="120" value="<?php echo esc_attr( $row['tracking_number'] ); ?>" placeholder="<?php esc_attr_e( 'Enter courier tracking number', 'bobs-order-manager-for-woocommerce' ); ?>" /></label>
                <label><?php esc_html_e( 'Shipment status (manual change pauses live updates)', 'bobs-order-manager-for-woocommerce' ); ?><select data-field="status">
                    <?php foreach ( $statuses as $slug => $name ) : ?><option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $row['status'], $slug ); ?>><?php echo esc_html( $name ); ?></option><?php endforeach; ?>
                </select><?php if ( ! empty( $row['status_source'] ) && in_array( $row['status_source'], array( 'aftership', 'direct_api', 'track123' ), true ) ) : ?><small style="display:block"><?php echo esc_html( 'direct_api' === $row['status_source'] ? 'Live update from courier API' : ( 'track123' === $row['status_source'] ? 'Courier update through TRACK123' : 'Courier update through AfterShip' ) ); ?></small><?php elseif ( ! empty( $row['status_source'] ) && 'manual_override' === $row['status_source'] ) : ?><small style="display:block"><?php esc_html_e( 'Manual override — live updates paused', 'bobs-order-manager-for-woocommerce' ); ?></small><?php endif; ?></label>
                <label><?php esc_html_e( 'Booked through (optional)', 'bobs-order-manager-for-woocommerce' ); ?><select data-field="booking_provider">
                    <?php foreach ( $providers as $slug => $name ) : ?><option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $row['booking_provider'], $slug ); ?>><?php echo esc_html( $name ); ?></option><?php endforeach; ?>
                </select></label>
                <label><?php esc_html_e( 'Booking reference (optional)', 'bobs-order-manager-for-woocommerce' ); ?><input type="text" data-field="booking_reference" maxlength="120" value="<?php echo esc_attr( $row['booking_reference'] ); ?>" /></label>
                <label><?php esc_html_e( 'Custom courier name (if Other)', 'bobs-order-manager-for-woocommerce' ); ?><input type="text" data-field="custom_courier" maxlength="100" value="<?php echo esc_attr( $row['custom_courier'] ); ?>" /></label>
                <label><?php esc_html_e( 'Custom courier tracking URL (optional; use {tracking_number})', 'bobs-order-manager-for-woocommerce' ); ?><input type="url" data-field="custom_url" maxlength="255" value="<?php echo esc_attr( isset( $row['custom_url'] ) ? $row['custom_url'] : '' ); ?>" /></label>
            </div>
            <?php if ( empty( $dispatched[ (int) $row['id'] ] ) ) : ?><label class="bobsorma-dispatch-row-choice"><input type="checkbox" class="bobsorma-dispatch-select" <?php checked( empty( $row['id'] ) ); ?> /> <?php esc_html_e( 'Include this parcel when I click Save & mark dispatched', 'bobs-order-manager-for-woocommerce' ); ?></label><?php endif; ?>
            <?php if ( $item_catalog ) : ?>
            <details class="bobsorma-parcel-products" <?php if ( ! empty( $allocations[ (int) $row['id'] ] ) ) { echo 'open'; } ?>>
                <summary><?php esc_html_e( 'Products in this parcel', 'bobs-order-manager-for-woocommerce' ); ?> <small><?php esc_html_e( '(set quantities to 0 when not in this parcel)', 'bobs-order-manager-for-woocommerce' ); ?></small></summary>
                <div class="bobsorma-parcel-product-grid">
                <?php foreach ( $item_catalog as $item_id => $item ) : ?>
                    <label><span><?php echo esc_html( $item['name'] ); ?> <small>(<?php /* translators: %d: quantity ordered. */
 echo esc_html( sprintf( __( '%d ordered', 'bobs-order-manager-for-woocommerce' ), $item['quantity'] ) ); ?>)</small></span>
                    <input type="number" class="bobsorma-item-qty" data-item-id="<?php echo esc_attr( $item_id ); ?>" data-ordered="<?php echo esc_attr( $item['quantity'] ); ?>" min="0" max="<?php echo esc_attr( $item['quantity'] ); ?>" step="1" value="<?php echo esc_attr( (int) ( $allocations[ (int) $row['id'] ][ $item_id ] ?? 0 ) ); ?>" <?php disabled( ! empty( $dispatched[ (int) $row['id'] ] ) ); ?> /></label>
                <?php endforeach; ?></div>
                <?php if ( ! empty( $dispatched[ (int) $row['id'] ] ) ) : ?><p class="bobsorma-dispatched-indicator"><?php /* translators: %s: the dispatch date. */
 echo esc_html( sprintf( __( 'Marked dispatched on %s. Allocation is locked.', 'bobs-order-manager-for-woocommerce' ), get_date_from_gmt( $dispatched[ (int) $row['id'] ], 'j M Y' ) ) ); ?></p><?php endif; ?>
            </details>
            <?php endif; ?>
        </div>
        <?php
    }

    /** Safe, testable reconciliation when a parcel is saved from the WooCommerce order editor. */
    public static function retain_live_status( $candidate, $old ) {
        $same_identity = (string) $candidate['courier'] === (string) $old['courier']
            && (string) $candidate['tracking_hash'] === (string) $old['tracking_hash'];
        if ( ! $same_identity ) {
            // A replacement tracking number must never inherit the original parcel's delivered state.
            if ( in_array( $old['status_source'], array( 'aftership', 'direct_api', 'track123' ), true ) && $candidate['status'] === $old['status'] ) {
                $candidate['status'] = 'label_created';
            }
            return $candidate;
        }
        if ( in_array( $old['status_source'], array( 'aftership', 'direct_api', 'track123' ), true ) ) {
            $candidate['status_source'] = $candidate['status'] === $old['status'] ? $old['status_source'] : 'manual_override';
        } elseif ( 'manual_override' === $old['status_source'] ) {
            $candidate['status_source'] = 'manual_override';
        }
        return $candidate;
    }

    public function save_shipments() {
        if ( ! self::can_manage_shipments() ) {
            wp_send_json_error( array( 'message' => __( 'You cannot edit tracking information.', 'bobs-order-manager-for-woocommerce' ) ), 403 );
        }
        $order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
        $nonce    = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! $order_id || ! wp_verify_nonce( $nonce, 'bost_save_' . $order_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Your session has expired. Refresh the page and try again.', 'bobs-order-manager-for-woocommerce' ) ), 403 );
        }
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            wp_send_json_error( array( 'message' => __( 'Order not found.', 'bobs-order-manager-for-woocommerce' ) ), 404 );
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Preserve structured or exact-format input for subsequent field-specific validation; do not flatten JSON, URL tokens or credentials.
        $submitted = isset( $_POST['shipments'] ) && is_array( $_POST['shipments'] ) ? wp_unslash( $_POST['shipments'] ) : array();
        if ( count( $submitted ) > 30 ) {
            wp_send_json_error( array( 'message' => __( 'Maximum 30 parcels per order.', 'bobs-order-manager-for-woocommerce' ) ), 400 );
        }
        $couriers = self::couriers();
        $statuses = self::statuses();
        $providers = self::booking_providers();
        $valid = array();
        $seen_ids = array();
        $seen_hashes = array();
        foreach ( $submitted as $incoming ) {
            if ( ! is_array( $incoming ) ) {
                wp_send_json_error( array( 'message' => __( 'Invalid parcel information.', 'bobs-order-manager-for-woocommerce' ) ), 400 );
            }
            $id = isset( $incoming['id'] ) ? absint( $incoming['id'] ) : 0;
            $courier = isset( $incoming['courier'] ) ? sanitize_key( $incoming['courier'] ) : '';
            $number = isset( $incoming['tracking_number'] ) ? trim( sanitize_text_field( $incoming['tracking_number'] ) ) : '';
            $status = isset( $incoming['status'] ) ? sanitize_key( $incoming['status'] ) : '';
            $provider = isset( $incoming['booking_provider'] ) ? sanitize_key( $incoming['booking_provider'] ) : '';
            $custom = isset( $incoming['custom_courier'] ) ? sanitize_text_field( $incoming['custom_courier'] ) : '';
            $reference = isset( $incoming['booking_reference'] ) ? sanitize_text_field( $incoming['booking_reference'] ) : '';
            $raw_custom_url = isset( $incoming['custom_url'] ) ? trim( (string) $incoming['custom_url'] ) : '';
            // esc_url_raw strips curly braces; preserve our safe replacement token across URL sanitization.
            $token = 'BDTTRACKINGNUMBERPLACEHOLDER';
            $custom_url = str_replace( $token, '{tracking_number}', esc_url_raw( str_replace( '{tracking_number}', $token, $raw_custom_url ), array( 'http', 'https' ) ) );
            if ( ! empty( $incoming['custom_url'] ) && ( ! $custom_url || ! wp_http_validate_url( str_replace( '{tracking_number}', 'test', $custom_url ) ) ) ) {
                wp_send_json_error( array( 'message' => __( 'Enter a valid HTTPS or HTTP courier URL.', 'bobs-order-manager-for-woocommerce' ) ), 400 );
            }
            if ( ! isset( $couriers[ $courier ], $statuses[ $status ], $providers[ $provider ] ) || ! $number || strlen( $number ) > 120 || strlen( $custom ) > 100 || strlen( $reference ) > 120 || ( 'other' === $courier && '' === trim( $custom ) ) ) {
                wp_send_json_error( array( 'message' => __( 'Please complete the courier and tracking number for each parcel. Other courier also needs a name.', 'bobs-order-manager-for-woocommerce' ) ), 400 );
            }
            $hash = hash( 'sha256', self::normalize_number( $number ) );
            if ( ( $id && isset( $seen_ids[ $id ] ) ) || isset( $seen_hashes[ $hash ] ) ) {
                wp_send_json_error( array( 'message' => __( 'Each parcel must have a unique tracking number on this order.', 'bobs-order-manager-for-woocommerce' ) ), 400 );
            }
            if ( $id ) {
                $seen_ids[ $id ] = true;
            }
            $seen_hashes[ $hash ] = true;
            $valid[] = array(
                'id'                => $id,
                'courier'           => $courier,
                'custom_courier'    => 'other' === $courier ? $custom : '',
                'tracking_number'   => $number,
                'tracking_hash'     => $hash,
                'booking_provider'  => $provider,
                'booking_reference' => $reference,
                'custom_url'        => $custom_url,
                'status'            => $status,
                'status_source'     => 'manual',
            );
        }
        global $wpdb;
        $table = self::table();
        $before = self::get_shipments( $order_id );
        $existing = array();
        foreach ( $before as $old ) {
            $existing[ (int) $old['id'] ] = $old;
        }
        // Preserve verified courier status when the shop edits other parcel fields.
        // An explicit manual status edit pauses future Pro live updates.
        foreach ( $valid as &$candidate ) {
            $old = $candidate['id'] && isset( $existing[ $candidate['id'] ] ) ? $existing[ $candidate['id'] ] : null;
            if ( $old ) { $candidate = self::retain_live_status( $candidate, $old ); }
        }
        unset( $candidate );
        foreach ( $valid as $row ) {
            if ( $row['id'] && ! isset( $existing[ $row['id'] ] ) ) {
                wp_send_json_error( array( 'message' => __( 'Parcel details changed in another session. Refresh and try again.', 'bobs-order-manager-for-woocommerce' ) ), 409 );
            }
        }
        // Do not silently change or remove parcels already marked dispatched in Stage 4.
        $locked = BOBSORMA_Fulfilment::dispatch_dates( $order );
        foreach ( $locked as $locked_id => $date ) {
            if ( empty( $date ) || ! isset( $existing[ (int) $locked_id ] ) ) { continue; }
            $candidate = null;
            foreach ( $valid as $check ) {
                if ( (int) $check['id'] === (int) $locked_id ) { $candidate = $check; break; }
            }
            if ( ! $candidate || $candidate['courier'] !== $existing[ (int) $locked_id ]['courier'] || $candidate['tracking_hash'] !== $existing[ (int) $locked_id ]['tracking_hash'] ) {
                wp_send_json_error( array( 'message' => __( 'A dispatched parcel cannot be removed or have its courier/tracking number changed.', 'bobs-order-manager-for-woocommerce' ) ), 409 );
            }
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned shipment/document tables, live state or transactional operation; caching would risk stale records.
        $wpdb->query( 'START TRANSACTION' );
        $now = current_time( 'mysql', true );
        $keep = array();
        $submitted_ids = array();
        $failed = false;
        foreach ( $valid as $row ) {
            $id = $row['id'];
            unset( $row['id'] );
            $row['updated_at'] = $now;
            if ( $id ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned shipment/document tables, live state or transactional operation; caching would risk stale records.
                $result = $wpdb->update( $table, $row, array( 'id' => $id, 'order_id' => $order_id ) );
                if ( false === $result ) {
                    $failed = true;
                    break;
                }
                $keep[] = $id;
                $submitted_ids[] = $id;
            } else {
                $row['order_id']   = $order_id;
                $row['created_at'] = $now;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin-owned shipment/document tables, live state or transactional operation; caching would risk stale records.
                $result = $wpdb->insert( $table, $row );
                if ( false === $result ) {
                    $failed = true;
                    break;
                }
                $keep[] = (int) $wpdb->insert_id;
                $submitted_ids[] = (int) $wpdb->insert_id;
            }
        }
        if ( ! $failed ) {
            foreach ( array_keys( $existing ) as $id ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned shipment/document tables, live state or transactional operation; caching would risk stale records.
                if ( ! in_array( $id, $keep, true ) && false === $wpdb->delete( $table, array( 'id' => $id, 'order_id' => $order_id ) ) ) {
                    $failed = true;
                    break;
                }
            }
        }
        if ( $failed ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned shipment/document tables, live state or transactional operation; caching would risk stale records.
            $wpdb->query( 'ROLLBACK' );
            wp_send_json_error( array( 'message' => __( 'Unable to save tracking details. Nothing has been changed.', 'bobs-order-manager-for-woocommerce' ) ), 500 );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned shipment/document tables, live state or transactional operation; caching would risk stale records.
        $wpdb->query( 'COMMIT' );
        $after = self::get_shipments( $order_id );
        // A WooCommerce CRUD snapshot helps future integrations access these details, regardless of order storage mode.
        $snapshot = array();
        foreach ( $after as $item ) {
            $snapshot[] = array(
                'id' => (int) $item['id'],
                'courier' => $item['courier'],
                'custom_courier' => $item['custom_courier'],
                'tracking_number' => $item['tracking_number'],
                'booking_provider' => $item['booking_provider'],
                'booking_reference' => $item['booking_reference'],
                'custom_url' => isset( $item['custom_url'] ) ? $item['custom_url'] : '',
                'status' => $item['status'],
                'status_source' => $item['status_source'],
            );
        }
        $order->update_meta_data( '_bost_shipments', $snapshot );
        // A removed, non-dispatched draft must not leave invisible reserved quantities.
        // This also heals orphan metadata for parcels deleted in an older version.
        $saved_ids = array_fill_keys( array_map( 'intval', array_column( $after, 'id' ) ), true );
        $allocations = BOBSORMA_Fulfilment::allocations( $order );
        $dispatch_dates = BOBSORMA_Fulfilment::dispatch_dates( $order );
        $clean_allocations = array_intersect_key( $allocations, $saved_ids );
        $clean_dispatch = array_intersect_key( $dispatch_dates, $saved_ids );
        if ( $clean_allocations !== $allocations ) { $order->update_meta_data( '_bobsorma_parcel_allocations', $clean_allocations ); }
        if ( $clean_dispatch !== $dispatch_dates ) { $order->update_meta_data( '_bobsorma_parcel_dispatched', $clean_dispatch ); }
        $order->save();
        BOBSORMA_History::shipment_changes( $order, $before, $after );
        $notify = ! empty( $_POST['notify'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['notify'] ) );
        $message = __( 'Tracking saved.', 'bobs-order-manager-for-woocommerce' );
        $new_or_changed = false;
        foreach ( $after as $item ) {
            $old = isset( $existing[ (int) $item['id'] ] ) ? $existing[ (int) $item['id'] ] : null;
            if ( ! $old || empty( $old['notified_at'] ) ) { $new_or_changed = true; break; }
            foreach ( array( 'courier', 'tracking_number', 'status', 'booking_provider', 'booking_reference', 'custom_url' ) as $key ) {
                if ( (string) ( isset( $old[ $key ] ) ? $old[ $key ] : '' ) !== (string) ( isset( $item[ $key ] ) ? $item[ $key ] : '' ) ) {
                    $new_or_changed = true; break 2;
                }
            }
        }
        if ( $notify && $after && ! $new_or_changed ) {
            $message .= ' ' . __( 'Email skipped: these tracking details have already been sent and have not changed.', 'bobs-order-manager-for-woocommerce' );
        } elseif ( $notify && $after ) {
            if ( $this->email_customer( $order, $after ) ) {
                foreach ( $after as $item ) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned shipment/document tables, live state or transactional operation; caching would risk stale records.
                    $wpdb->update( $table, array( 'notified_at' => $now ), array( 'id' => $item['id'], 'order_id' => $order_id ) );
                }
                $message .= ' ' . __( 'Customer tracking email sent.', 'bobs-order-manager-for-woocommerce' );
            } else {
                $message .= ' ' . __( 'However, the email could not be sent. Check email delivery on your website.', 'bobs-order-manager-for-woocommerce' );
            }
        } elseif ( $notify && ! $after ) {
            $message .= ' ' . __( 'No email sent because this order has no parcels.', 'bobs-order-manager-for-woocommerce' );
        }
        wp_send_json_success( array( 'message' => $message, 'shipments' => $after, 'submitted_ids' => $submitted_ids ) );
    }

    /** Shared builder for the real tracking notice and Pro preview/test. Does not send or mutate orders. */
    public static function prepare_tracking_email( $order, $rows ) {
        if ( ! function_exists( 'WC' ) || ! WC()->mailer() ) { return array(); }
        /* translators: %s: the WooCommerce order number. */
        $subject = apply_filters( 'bobsorma_email_subject', sprintf( __( 'Tracking details for your order #%s', 'bobs-order-manager-for-woocommerce' ), $order->get_order_number() ), $order );
        $body = apply_filters( 'bobsorma_email_intro', '<p>' . esc_html__( 'Your shop has added tracking details for your order. You can check the current information below.', 'bobs-order-manager-for-woocommerce' ) . '</p>', $order );
        foreach ( $rows as $row ) {
            $body .= '<p><strong>' . esc_html( self::courier_label( $row ) ) . '</strong><br />';
            $body .= esc_html__( 'Tracking number:', 'bobs-order-manager-for-woocommerce' ) . ' ' . esc_html( $row['tracking_number'] ) . '<br />';
            $body .= esc_html__( 'Delivery status:', 'bobs-order-manager-for-woocommerce' ) . ' ' . esc_html( self::customer_status_label( $row ) ) . '<br />';
            if ( ! self::is_live_status( $row ) ) {
                $body .= esc_html__( 'Live tracking is not available here. Please use the courier tracking link and number for updates.', 'bobs-order-manager-for-woocommerce' ) . '<br />';
            }
            $body .= '<a href="' . esc_url( self::tracking_page_url( $row['tracking_number'] ) ) . '">' . esc_html__( 'View parcel on our website', 'bobs-order-manager-for-woocommerce' ) . '</a>';
            $courier_url = self::courier_link( $row );
            if ( $courier_url ) {
                $body .= ' | <a href="' . esc_url( $courier_url ) . '">' . esc_html__( 'View latest status with courier', 'bobs-order-manager-for-woocommerce' ) . '</a>';
                if ( ! self::courier_link_auto_fills( $row ) ) { $body .= ' (' . esc_html__( 'enter your tracking number on the courier website', 'bobs-order-manager-for-woocommerce' ) . ')'; }
            }
            $parcel_details = apply_filters( 'bobsorma_tracking_email_parcel_details', '', $row, $order );
            $body .= (string) $parcel_details;
            $body .= '</p>';
        }
        $body .= '<p>' . esc_html__( 'Our website tracking page may ask for your order email address. Courier websites may also ask for your postcode or other delivery information.', 'bobs-order-manager-for-woocommerce' ) . '</p>';
        $footer = apply_filters( 'bobsorma_tracking_email_footer', '', $order );
        $body .= (string) $footer;
        $mailer = WC()->mailer();
        $html = $mailer->wrap_message( esc_html( get_bloginfo( 'name' ) ), $body );
        return array( 'subject' => $subject, 'body' => $body, 'html' => $html );
    }

    private function email_customer( $order, $rows ) {
        $email = sanitize_email( $order->get_billing_email() );
        if ( ! is_email( $email ) ) { return false; }
        $preview = self::prepare_tracking_email( $order, $rows );
        if ( ! $preview ) { return false; }
        $accepted = (bool) WC()->mailer()->send( $email, $preview['subject'], $preview['html'] );
        BOBSORMA_History::email_result( $order, 'Tracking notification', $accepted );
        return $accepted;
    }

    public function delete_order_shipments( $order_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned shipment/document tables, live state or transactional operation; caching would risk stale records.
        $wpdb->delete( self::table(), array( 'order_id' => absint( $order_id ) ), array( '%d' ) );
    }

    public function register_admin() {
        // One standalone admin area; the Free menu remains visible when Pro is disabled.
        add_menu_page(
            __( 'Bobs Order Manager', 'bobs-order-manager-for-woocommerce' ),
            __( 'Bobs Order Manager', 'bobs-order-manager-for-woocommerce' ),
            'manage_woocommerce',
            'bost-tracking',
            array( $this, 'admin_dashboard' ),
            'dashicons-location-alt',
            2.1 // Immediately below WordPress Dashboard; no other menu positions are changed.
        );
        // Matches the top-level slug so WordPress does not generate a third, duplicate submenu.
        add_submenu_page(
            'bost-tracking',
            __( 'Parcel Tracking', 'bobs-order-manager-for-woocommerce' ),
            __( 'Parcel Tracking', 'bobs-order-manager-for-woocommerce' ),
            'manage_woocommerce',
            'bost-tracking',
            array( $this, 'admin_dashboard' )
        );
    }

    public function admin_dashboard() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'Not authorised.', 'bobs-order-manager-for-woocommerce' ) );
        }
        $tabs = apply_filters( 'bobsorma_tracking_tabs', array(
            'overview' => __( 'Shipments Overview', 'bobs-order-manager-for-woocommerce' ),
            'couriers' => __( 'Courier Settings', 'bobs-order-manager-for-woocommerce' ),
        ) );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter or escaped status notice; no state change.
        $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
        if ( ! isset( $tabs[ $tab ] ) ) { $tab = 'overview'; }
        echo '<div class="wrap"><h1>' . esc_html__( 'Bobs Order Manager — Parcel Tracking', 'bobs-order-manager-for-woocommerce' ) . '</h1>';
        echo '<p>' . esc_html__( 'Manage parcels and couriers here. Product delivery estimates have their own section in the left menu.', 'bobs-order-manager-for-woocommerce' ) . '</p>';
        echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Parcel tracking sections', 'bobs-order-manager-for-woocommerce' ) . '">';
        foreach ( $tabs as $key => $label ) {
            $url = add_query_arg( array( 'page' => 'bost-tracking', 'tab' => $key ), admin_url( 'admin.php' ) );
            echo '<a class="nav-tab' . ( $tab === $key ? ' nav-tab-active' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
        }
        echo '</nav>';
        if ( 'overview' === $tab ) { $this->dashboard_overview(); }
        elseif ( 'couriers' === $tab ) { $this->courier_settings_page(); }
        else {
            do_action( 'bobsorma_tracking_render_tab', $tab );
        }
        echo '</div>';
    }

    private function dashboard_overview() {
        global $wpdb;
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned shipment/document tables, live state or transactional operation; caching would risk stale records.
        $totals = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS total FROM %i GROUP BY status", $table ), ARRAY_A );
        $counts = array();
        foreach ( $totals as $item ) {
            $counts[ $item['status'] ] = (int) $item['total'];
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned shipment/document tables, live state or transactional operation; caching would risk stale records.
        $recent = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY updated_at DESC, id DESC LIMIT 50", $table ), ARRAY_A );
        echo '<h2>' . esc_html__( 'Parcel tracking overview', 'bobs-order-manager-for-woocommerce' ) . '</h2>';
        echo '<p>' . esc_html__( 'Manual parcel management, editable courier links, and optional Pro live tracking connections.', 'bobs-order-manager-for-woocommerce' ) . '</p>';
        echo '<h2>' . esc_html__( 'Shipment overview', 'bobs-order-manager-for-woocommerce' ) . '</h2><div style="display:flex;flex-wrap:wrap;gap:12px;margin:18px 0">';
        foreach ( self::statuses() as $key => $label ) {
            echo '<div style="background:#fff;border:1px solid #ccd0d4;border-radius:7px;padding:14px;min-width:130px"><strong>' . esc_html( $label ) . '</strong><br><span style="font-size:24px">' . esc_html( (string) ( $counts[ $key ] ?? 0 ) ) . '</span></div>';
        }
        echo '</div><p><strong>' . esc_html__( 'Customer tracking page:', 'bobs-order-manager-for-woocommerce' ) . '</strong> <a href="' . esc_url( self::tracking_page_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( self::tracking_page_url() ) . '</a></p>';
        echo '<p>' . esc_html__( 'Shortcode for any other page:', 'bobs-order-manager-for-woocommerce' ) . ' <code>[bobs_order_tracking]</code></p>';
        echo '<h2>' . esc_html__( 'Recently updated parcels (latest 50)', 'bobs-order-manager-for-woocommerce' ) . '</h2><table class="widefat striped"><thead><tr>';
        foreach ( array( 'Order', 'Courier', 'Tracking number', 'Delivery status', 'Last edited', 'Courier tracking' ) as $title ) {
            echo '<th scope="col">' . esc_html( $title ) . '</th>';
        }
        echo '</tr></thead><tbody>';
        if ( ! $recent ) {
            echo '<tr><td colspan="6">' . esc_html__( 'No parcels yet. Open a WooCommerce order and add your first tracking number.', 'bobs-order-manager-for-woocommerce' ) . '</td></tr>';
        }
        foreach ( $recent as $item ) {
            $order = wc_get_order( $item['order_id'] );
            echo '<tr><td>';
            if ( $order ) {
                echo '<a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a>';
            } else {
                echo esc_html__( 'Order unavailable', 'bobs-order-manager-for-woocommerce' );
            }
            echo '</td><td>' . esc_html( self::courier_label( $item ) ) . '</td><td><code>' . esc_html( $item['tracking_number'] ) . '</code></td><td>' . esc_html( self::statuses()[ $item['status'] ] ?? $item['status'] ) . ( in_array( $item['status_source'], array( 'aftership', 'direct_api', 'track123' ), true ) ? ' <small>(courier)</small>' : '' ) . '</td><td>' . esc_html( get_date_from_gmt( $item['updated_at'], 'j M Y, H:i' ) ) . '</td><td>';
            $url = self::courier_link( $item );
            if ( $url ) {
                echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open tracking', 'bobs-order-manager-for-woocommerce' ) . '</a>';
            } else {
                echo '&mdash;';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }

    private static function shipment_markup( $row, $searched = false ) {
        $statuses = self::statuses();
        $url = self::courier_link( $row );
        $provider = self::booking_providers();
        ob_start();
        ?>
        <div class="bost-shipment<?php echo $searched ? ' bost-shipment--searched' : ''; ?>">
            <?php if ( $searched ) : ?><p class="bost-search-match"><?php esc_html_e( 'Your searched parcel', 'bobs-order-manager-for-woocommerce' ); ?></p><?php endif; ?>
            <div class="bost-shipment-top"><strong><?php echo esc_html( self::courier_label( $row ) ); ?></strong><span class="bost-status bost-status-<?php echo esc_attr( sanitize_html_class( self::is_live_status( $row ) ? $row['status'] : 'tracking_provided' ) ); ?>"><?php echo esc_html( self::customer_status_label( $row ) ); ?></span></div>
            <div class="bost-shipment-number"><span><?php esc_html_e( 'Tracking number:', 'bobs-order-manager-for-woocommerce' ); ?></span> <code><?php echo esc_html( $row['tracking_number'] ); ?></code></div>
            <?php if ( ! empty( $row['booking_provider'] ) && isset( $provider[ $row['booking_provider'] ] ) ) : ?>
                <p><?php /* translators: %s: booking provider. */
 echo esc_html( sprintf( __( 'Booked through %s', 'bobs-order-manager-for-woocommerce' ), $provider[ $row['booking_provider'] ] ) ); ?><?php if ( $row['booking_reference'] ) : ?> — <?php echo esc_html( $row['booking_reference'] ); ?><?php endif; ?></p>
            <?php endif; ?>
            <?php if ( ! self::is_live_status( $row ) ) : ?>
                <p class="bost-manual-notice"><?php esc_html_e( 'Tracking details have been provided, but live delivery updates are not available here. Please use the courier tracking link and tracking number for the latest information.', 'bobs-order-manager-for-woocommerce' ); ?></p>
                <?php if ( 'label_created' !== $row['status'] && isset( $statuses[ $row['status'] ] ) ) : ?>
                    <small><?php /* translators: %s: manually supplied tracking status. */
 echo esc_html( sprintf( __( 'Shop-provided status (not live): %s', 'bobs-order-manager-for-woocommerce' ), $statuses[ $row['status'] ] ) ); ?></small>
                <?php endif; ?>
            <?php else : ?>
                <small><?php esc_html_e( 'Courier-confirmed update. Courier data can be delayed.', 'bobs-order-manager-for-woocommerce' ); ?></small>
            <?php endif; ?>
            <?php if ( ! empty( $row['updated_at'] ) ) : ?><small> <?php /* translators: %s: last updated date. */
 echo esc_html( sprintf( __( 'Last updated: %s', 'bobs-order-manager-for-woocommerce' ), get_date_from_gmt( $row['updated_at'], 'j M Y, H:i' ) ) ); ?></small><?php endif; ?>
            <?php
            do_action( 'bobsorma_tracking_shipment_extra', $row );
            ?>
            <?php if ( $url ) : ?><p><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer" class="bost-courier-link"><?php esc_html_e( 'Check latest status with courier', 'bobs-order-manager-for-woocommerce' ); ?> ↗</a> <?php if ( ! self::courier_link_auto_fills( $row ) ) : ?><small><?php esc_html_e( '(enter your tracking number on their website)', 'bobs-order-manager-for-woocommerce' ); ?></small><?php endif; ?></p><?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    public function order_tracking_details( $order ) {
        if ( ! $order instanceof WC_Order ) {
            return;
        }
        $shipments = self::get_shipments( $order->get_id() );
        if ( ! $shipments ) {
            return;
        }
        echo '<section class="bost-customer-section"><h2>' . esc_html__( 'Track your parcels', 'bobs-order-manager-for-woocommerce' ) . '</h2>';
        foreach ( $shipments as $row ) {
            echo wp_kses_post( self::shipment_markup( $row ) ); // Defence in depth: markup also escapes all dynamic values.
        }
        echo '</section>';
    }

    public function my_orders_column( $columns ) {
        $result = array();
        foreach ( $columns as $key => $value ) {
            if ( 'order-actions' === $key ) {
                $result['bost_tracking'] = __( 'Tracking', 'bobs-order-manager-for-woocommerce' );
            }
            $result[ $key ] = $value;
        }
        if ( ! isset( $result['bost_tracking'] ) ) {
            $result['bost_tracking'] = __( 'Tracking', 'bobs-order-manager-for-woocommerce' );
        }
        return $result;
    }

    public function my_orders_column_value( $order ) {
        if ( ! $order instanceof WC_Order ) {
            echo '&mdash;';
            return;
        }
        $shipments = self::get_shipments( $order->get_id() );
        if ( ! $shipments ) {
            if ( BOBSORMA_Fulfilment::is_collection( $order ) ) {
                echo '<a href="' . esc_url( $order->get_view_order_url() ) . '">' . esc_html( $order->get_meta( '_bobsorma_collection_ready_at', true ) ? __( 'Ready for collection', 'bobs-order-manager-for-woocommerce' ) : __( 'Preparing collection', 'bobs-order-manager-for-woocommerce' ) ) . '</a>';
            } else {
                echo '&mdash;';
            }
            return;
        }
        $latest = end( $shipments );
        $status_class = sanitize_html_class( self::is_live_status( $latest ) ? (string) $latest['status'] : 'tracking_provided' );
        echo '<a class="bost-orders-tracking-link" href="' . esc_url( $order->get_view_order_url() ) . '"><span class="bost-status bost-status-' . esc_attr( $status_class ) . '">' . esc_html( self::customer_status_label( $latest ) ) . '</span></a>';
        if ( count( $shipments ) > 1 ) {
            /* translators: %d: number of parcels for the order (singular and plural). */
            echo '<br><small>' . esc_html( sprintf( _n( '%d parcel', '%d parcels', count( $shipments ), 'bobs-order-manager-for-woocommerce' ), count( $shipments ) ) ) . '</small>';
        }
    }

    public function tracking_shortcode() {
        // DONOTCACHEPAGE is a WordPress-wide, established constant, not a plugin global.
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard cross-plugin page-cache directive, not a plugin-owned constant.
        if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
        if ( ! headers_sent() ) { nocache_headers(); }
        if ( ! function_exists( 'wc_get_order' ) ) {
            return '<p>' . esc_html__( 'Tracking is currently unavailable.', 'bobs-order-manager-for-woocommerce' ) . '</p>';
        }
        $preset = isset( $_GET['bost_number'] ) && is_string( $_GET['bost_number'] ) ? sanitize_text_field( wp_unslash( $_GET['bost_number'] ) ) : '';
        $number = '';
        $email  = '';
        $result = '';
        $message = '';
        if ( isset( $_POST['bost_lookup_submit'] ) ) {
            $number = isset( $_POST['bost_tracking_number'] ) ? sanitize_text_field( wp_unslash( $_POST['bost_tracking_number'] ) ) : '';
            $email  = isset( $_POST['bost_order_email'] ) ? sanitize_email( wp_unslash( $_POST['bost_order_email'] ) ) : '';
            $nonce  = isset( $_POST['bost_lookup_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['bost_lookup_nonce'] ) ) : '';
            $ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
            $bucket = 'bost_attempts_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 30 );
            $attempts = (int) get_transient( $bucket );
            if ( $attempts >= 10 ) {
                $message = __( 'Too many tracking attempts. Please try again in 10 minutes.', 'bobs-order-manager-for-woocommerce' );
            } elseif ( ! wp_verify_nonce( $nonce, 'bost_public_lookup' ) || ! is_email( $email ) || ! $number || strlen( $number ) > 120 ) {
                $message = __( 'Please enter a valid tracking number and the email used at checkout.', 'bobs-order-manager-for-woocommerce' );
            } else {
                set_transient( $bucket, $attempts + 1, 10 * MINUTE_IN_SECONDS );
                global $wpdb;
                $table = self::table();
                $hash = hash( 'sha256', self::normalize_number( $number ) );
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned shipment/document tables, live state or transactional operation; caching would risk stale records.
                $found = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE tracking_hash = %s LIMIT 30", $table, $hash ), ARRAY_A );
                $matched = null;
                foreach ( $found as $row ) {
                    $order = wc_get_order( $row['order_id'] );
                    if ( $order && 0 === strcasecmp( $order->get_billing_email(), $email ) ) {
                        $matched = $order;
                        break;
                    }
                }
                if ( $matched ) {
                    /* translators: %s: the WooCommerce order number. */
                    $result = '<div class="bost-lookup-results"><h3>' . esc_html( sprintf( __( 'Tracking for order #%s', 'bobs-order-manager-for-woocommerce' ), $matched->get_order_number() ) ) . '</h3>';
                    $requested_number = self::normalize_number( $number );
                    $shipments = self::searched_shipments_first( self::get_shipments( $matched->get_id() ), $number );
                    foreach ( $shipments as $row ) {
                        $is_searched = hash_equals( $requested_number, self::normalize_number( $row['tracking_number'] ?? '' ) );
                        $result .= self::shipment_markup( $row, $is_searched );
                    }
                    $result .= '</div>';
                } else {
                    $message = __( 'No matching parcel was found. Check the tracking number and checkout email, or contact the shop.', 'bobs-order-manager-for-woocommerce' );
                }
            }
        } else {
            $number = $preset;
        }
        ob_start();
        ?>
        <div class="bost-track-page">
            <h2><?php esc_html_e( 'Track Your Parcel', 'bobs-order-manager-for-woocommerce' ); ?></h2>
            <p><?php esc_html_e( 'Enter the tracking number from your dispatch email and the email address used for your order.', 'bobs-order-manager-for-woocommerce' ); ?></p>
            <form method="post" class="bost-lookup-form">
                <?php wp_nonce_field( 'bost_public_lookup', 'bost_lookup_nonce' ); ?>
                <label for="bost_tracking_number"><?php esc_html_e( 'Tracking number', 'bobs-order-manager-for-woocommerce' ); ?></label>
                <input required maxlength="120" id="bost_tracking_number" name="bost_tracking_number" type="text" value="<?php echo esc_attr( $number ); ?>" autocomplete="off" />
                <label for="bost_order_email"><?php esc_html_e( 'Order email address', 'bobs-order-manager-for-woocommerce' ); ?></label>
                <input required id="bost_order_email" name="bost_order_email" type="email" value="<?php echo esc_attr( $email ); ?>" autocomplete="email" />
                <button name="bost_lookup_submit" type="submit" value="1"><?php esc_html_e( 'Track my parcel', 'bobs-order-manager-for-woocommerce' ); ?></button>
            </form>
            <?php if ( $message ) : ?><p class="bost-feedback" role="alert"><?php echo esc_html( $message ); ?></p><?php endif; ?>
            <?php echo wp_kses_post( $result ); // Internal escaped tracking markup; allow only safe HTML. ?>
            <p class="bost-footnote"><?php esc_html_e( 'Without a live courier connection, the status is Tracking provided. Always use the courier link for the latest delivery information.', 'bobs-order-manager-for-woocommerce' ); ?></p>
        </div>
        <?php
        return ob_get_clean();
    }


    public function courier_settings_page() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'Not authorised' ); }
        $couriers = self::couriers();
        $disabled = (array) get_option( 'bobsorma_disabled_couriers', array() );
        $default = (string) get_option( 'bobsorma_default_courier', 'royalmail' );
        echo '<h2>' . esc_html__( 'Manage couriers and tracking links', 'bobs-order-manager-for-woocommerce' ) . '</h2>';
        echo '<p>' . esc_html__( 'Edit courier names or tracking links, set your default, or add your own courier. Existing parcel tracking numbers are kept. Changes to a tracking link will also apply to existing orders using that courier.', 'bobs-order-manager-for-woocommerce' ) . '</p>';
        echo '<p class="description">' . esc_html__( 'To insert the tracking number automatically, include {tracking_number} in the URL. For example: https://courier.example/track?number={tracking_number}. The courier website must support that URL format; otherwise use its standard tracking page and customers can paste the number.', 'bobs-order-manager-for-woocommerce' ) . '</p>';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter or escaped status notice; no state change.
        if ( isset( $_GET['updated'] ) ) { echo '<div class="notice notice-success"><p>' . esc_html__( 'Courier settings saved.', 'bobs-order-manager-for-woocommerce' ) . '</p></div>'; }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter or escaped status notice; no state change.
        if ( isset( $_GET['added'] ) ) { echo '<div class="notice notice-success"><p>' . esc_html__( 'New courier added.', 'bobs-order-manager-for-woocommerce' ) . '</p></div>'; }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter or escaped status notice; no state change.
        if ( isset( $_GET['error'] ) ) { echo '<div class="notice notice-error"><p>' . esc_html__( 'Could not save courier. Check that the name and valid HTTPS URL are entered, and include {tracking_number} for new couriers.', 'bobs-order-manager-for-woocommerce' ) . '</p></div>'; }
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bobsorma_save_couriers">';
        wp_nonce_field( 'bobsorma_save_couriers' );
        echo '<p><label for="bobsorma-default-courier"><strong>' . esc_html__( 'Default courier', 'bobs-order-manager-for-woocommerce' ) . '</strong></label><br><select id="bobsorma-default-courier" name="default">';
        foreach ( $couriers as $key => $item ) {
            if ( 'other' === $key ) { continue; }
            echo '<option value="' . esc_attr( $key ) . '" ' . selected( $key, $default, false ) . '>' . esc_html( $item['name'] ) . '</option>';
        }
        echo '</select></p>';
        echo '<div class="bobsorma-courier-table-wrap"><table class="widefat striped bobsorma-courier-table"><thead><tr><th>' . esc_html__( 'Enabled', 'bobs-order-manager-for-woocommerce' ) . '</th><th>' . esc_html__( 'Courier name', 'bobs-order-manager-for-woocommerce' ) . '</th><th>' . esc_html__( 'Tracking URL / template', 'bobs-order-manager-for-woocommerce' ) . '</th></tr></thead><tbody>';
        foreach ( $couriers as $key => $item ) {
            if ( 'other' === $key ) { continue; }
            echo '<tr><td><label><input type="checkbox" name="enabled[]" value="' . esc_attr( $key ) . '" ' . checked( ! in_array( $key, $disabled, true ), true, false ) . '> <span class="screen-reader-text">' . esc_html( $item['name'] ) . '</span></label></td>';
            echo '<td><input type="text" name="couriers[' . esc_attr( $key ) . '][name]" value="' . esc_attr( $item['name'] ) . '" maxlength="100" required class="regular-text"/><br><small>' . esc_html( $key ) . '</small></td>';
            echo '<td><input type="url" name="couriers[' . esc_attr( $key ) . '][url]" value="' . esc_attr( $item['url'] ) . '" maxlength="255" required class="large-text" placeholder="https://example.com/track/{tracking_number}"/><br><small>' . ( false !== strpos( $item['url'], '{tracking_number}' ) ? esc_html__( 'Automatically inserts tracking number', 'bobs-order-manager-for-woocommerce' ) : esc_html__( 'General tracking page: customer may need to enter the number', 'bobs-order-manager-for-woocommerce' ) ) . '</small></td></tr>';
        }
        echo '</tbody></table></div>';
        echo '<p class="description">' . esc_html__( 'The one-off “Other courier” option remains available in the order editor. Disable couriers you do not need; disabled couriers remain visible on existing shipments.', 'bobs-order-manager-for-woocommerce' ) . '</p>';
        submit_button( __( 'Save courier changes', 'bobs-order-manager-for-woocommerce' ) );
        echo '</form>';
        echo '<hr/><h2>' . esc_html__( 'Add a courier', 'bobs-order-manager-for-woocommerce' ) . '</h2>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bobsorma_add_courier">';
        wp_nonce_field( 'bobsorma_add_courier' );
        echo '<p><label for="bobsorma-new-courier-name"><strong>' . esc_html__( 'Courier name', 'bobs-order-manager-for-woocommerce' ) . '</strong></label><br><input type="text" id="bobsorma-new-courier-name" name="new_name" maxlength="100" required class="regular-text" placeholder="My Local Courier"></p>';
        echo '<p><label for="bobsorma-new-courier-url"><strong>' . esc_html__( 'Tracking link template', 'bobs-order-manager-for-woocommerce' ) . '</strong></label><br><input type="url" id="bobsorma-new-courier-url" name="new_url" maxlength="255" required class="large-text" placeholder="https://courier.example/track?number={tracking_number}"></p>';
        echo '<p class="description">' . esc_html__( 'Your new courier must support a tracking URL containing the {tracking_number} placeholder. The plugin replaces it with each order’s tracking number automatically. Only HTTPS links are accepted.', 'bobs-order-manager-for-woocommerce' ) . '</p>';
        submit_button( __( 'Add courier', 'bobs-order-manager-for-woocommerce' ), 'secondary' );
        echo '</form>';
    }

    public function save_couriers() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'Permission denied' ); }
        check_admin_referer( 'bobsorma_save_couriers' );
        $all = self::couriers();
        $defaults = self::default_couriers();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Preserve structured or exact-format input for subsequent field-specific validation; do not flatten JSON, URL tokens or credentials.
        $posted = isset( $_POST['couriers'] ) && is_array( $_POST['couriers'] ) ? wp_unslash( $_POST['couriers'] ) : array();
        $overrides = (array) get_option( 'bobsorma_courier_overrides', array() );
        $custom = (array) get_option( 'bobsorma_custom_couriers', array() );
        // Validate all submitted changes before committing any options.
        foreach ( $all as $key => $original ) {
            if ( 'other' === $key || ! isset( $posted[ $key ] ) || ! is_array( $posted[ $key ] ) ) { continue; }
            $name = sanitize_text_field( $posted[ $key ]['name'] ?? '' );
            $url  = self::sanitise_tracking_template( $posted[ $key ]['url'] ?? '', ! isset( $defaults[ $key ] ) );
            if ( '' === trim( $name ) || strlen( $name ) > 100 || ! $url ) {
                wp_safe_redirect( add_query_arg( array( 'page' => 'bost-tracking', 'tab' => 'couriers', 'error' => 1 ), admin_url( 'admin.php' ) ) ); exit;
            }
            if ( isset( $defaults[ $key ] ) ) { $overrides[ $key ] = array( 'name' => $name, 'url' => $url ); }
            elseif ( isset( $custom[ $key ] ) ) { $custom[ $key ] = array( 'name' => $name, 'url' => $url ); }
        }
        $enabled = isset( $_POST['enabled'] ) && is_array( $_POST['enabled'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['enabled'] ) ) : array();
        $enabled = array_values( array_intersect( array_keys( $all ), $enabled ) );
        if ( ! $enabled ) { $enabled = array( 'royalmail' ); }
        $disabled = array_values( array_diff( array_keys( $all ), $enabled ) );
        $default = isset( $_POST['default'] ) ? sanitize_key( wp_unslash( $_POST['default'] ) ) : '';
        if ( ! in_array( $default, $enabled, true ) || 'other' === $default ) { $default = reset( $enabled ); }
        update_option( 'bobsorma_courier_overrides', $overrides, false );
        update_option( 'bobsorma_custom_couriers', $custom, false );
        update_option( 'bobsorma_disabled_couriers', $disabled, false );
        update_option( 'bobsorma_default_courier', $default, false );
        wp_safe_redirect( add_query_arg( array( 'page' => 'bost-tracking', 'tab' => 'couriers', 'updated' => 1 ), admin_url( 'admin.php' ) ) ); exit;
    }

    public function add_courier() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'Permission denied' ); }
        check_admin_referer( 'bobsorma_add_courier' );
        $name = isset( $_POST['new_name'] ) ? sanitize_text_field( wp_unslash( $_POST['new_name'] ) ) : '';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Preserve structured or exact-format input for subsequent field-specific validation; do not flatten JSON, URL tokens or credentials.
        $url = isset( $_POST['new_url'] ) && is_string( $_POST['new_url'] ) ? self::sanitise_tracking_template( wp_unslash( $_POST['new_url'] ), true ) : '';
        $custom = (array) get_option( 'bobsorma_custom_couriers', array() );
        $slug_base = substr( sanitize_title( $name ), 0, 25 );
        if ( ! $name || strlen( $name ) > 100 || ! $url || ! $slug_base || count( $custom ) >= 40 ) {
            wp_safe_redirect( add_query_arg( array( 'page' => 'bost-tracking', 'tab' => 'couriers', 'error' => 1 ), admin_url( 'admin.php' ) ) ); exit;
        }
        $slug = 'custom-' . $slug_base;
        $counter = 2;
        while ( isset( self::couriers()[ $slug ] ) || isset( $custom[ $slug ] ) ) {
            $slug = 'custom-' . substr( $slug_base, 0, 23 ) . '-' . $counter;
            ++$counter;
        }
        $custom[ $slug ] = array( 'name' => $name, 'url' => $url );
        update_option( 'bobsorma_custom_couriers', $custom, false );
        wp_safe_redirect( add_query_arg( array( 'page' => 'bost-tracking', 'tab' => 'couriers', 'added' => 1 ), admin_url( 'admin.php' ) ) ); exit;
    }

    /** Safe shared insertion API for inline admin entry and optional Pro CSV imports. */
    public static function add_parcel( $order_id, $courier, $number, $status = 'label_created', $origin = 'quick_entry' ) {
        $order = wc_get_order( absint( $order_id ) );
        $couriers = self::couriers();
        if ( ! $order || ! isset( $couriers[ $courier ] ) || 'other' === $courier || ! isset( self::statuses()[ $status ] ) ) {
            return new WP_Error( 'bad_parcel', __( 'Choose a valid order and standard courier.', 'bobs-order-manager-for-woocommerce' ) );
        }
        $number = trim( sanitize_text_field( $number ) );
        if ( ! $number || strlen( $number ) > 120 ) {
            return new WP_Error( 'bad_number', __( 'Enter a valid tracking number (maximum 120 characters).', 'bobs-order-manager-for-woocommerce' ) );
        }
        global $wpdb;
        $table = self::table();
        $hash = hash( 'sha256', self::normalize_number( $number ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned shipment/document tables, live state or transactional operation; caching would risk stale records.
        $count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE order_id = %d", $table, $order->get_id() ) );
        if ( $count >= 30 ) { return new WP_Error( 'too_many', __( 'This order already has 30 parcels.', 'bobs-order-manager-for-woocommerce' ) ); }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned shipment/document tables, live state or transactional operation; caching would risk stale records.
        $duplicate = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE order_id = %d AND tracking_hash = %s", $table, $order->get_id(), $hash ) );
        if ( $duplicate ) { return new WP_Error( 'duplicate', __( 'That tracking number is already on this order.', 'bobs-order-manager-for-woocommerce' ) ); }
        $now = current_time( 'mysql', true );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin-owned shipment/document tables, live state or transactional operation; caching would risk stale records.
        $result = $wpdb->insert( $table, array(
            'order_id' => $order->get_id(), 'courier' => $courier, 'custom_courier' => '', 'custom_url' => '',
            'tracking_number' => $number, 'tracking_hash' => $hash, 'booking_provider' => '',
            'booking_reference' => '', 'status' => $status, 'status_source' => 'manual',
            'created_at' => $now, 'updated_at' => $now,
        ) );
        if ( false === $result ) { return new WP_Error( 'db_error', __( 'Could not save parcel.', 'bobs-order-manager-for-woocommerce' ) ); }
        self::sync_order( $order );
        BOBSORMA_History::record( $order, 'tracking_added', sprintf( 'Parcel #%d: tracking added.', (int) $wpdb->insert_id ), (int) $wpdb->insert_id, $origin );
        return (int) $wpdb->insert_id;
    }
    public static function sync_order( $order ) {
        if ( ! $order instanceof WC_Order ) { return; }
        $snapshot = array();
        foreach ( self::get_shipments( $order->get_id() ) as $item ) {
            $snapshot[] = array(
                'id' => (int) $item['id'], 'courier' => $item['courier'], 'custom_courier' => $item['custom_courier'],
                'tracking_number' => $item['tracking_number'], 'booking_provider' => $item['booking_provider'],
                'booking_reference' => $item['booking_reference'], 'custom_url' => isset( $item['custom_url'] ) ? $item['custom_url'] : '',
                'status' => $item['status'], 'status_source' => $item['status_source'],
            );
        }
        $order->update_meta_data( '_bost_shipments', $snapshot );
        $order->save();
    }
    public function quick_add() {
        if ( ! self::can_manage_shipments() ) { wp_send_json_error( array( 'message' => 'Permission denied' ), 403 ); }
        check_ajax_referer( 'bost_quick_add', 'nonce' );
        $order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
        $courier = isset( $_POST['courier'] ) ? sanitize_key( wp_unslash( $_POST['courier'] ) ) : '';
        $number = isset( $_POST['number'] ) ? sanitize_text_field( wp_unslash( $_POST['number'] ) ) : '';
        $result = self::add_parcel( $order_id, $courier, $number );
        if ( is_wp_error( $result ) ) { wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 ); }
        $order = wc_get_order( $order_id );
        $email_sent = false;
        if ( ! empty( $_POST['notify'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['notify'] ) ) && $order ) {
            $email_sent = $this->email_customer( $order, self::get_shipments( $order_id ) );
            if ( $email_sent ) {
                global $wpdb;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned shipment/document tables, live state or transactional operation; caching would risk stale records.
                $wpdb->update( self::table(), array( 'notified_at' => current_time( 'mysql', true ) ), array( 'id' => $result ) );
            }
        }
        wp_send_json_success( array( 'message' => $email_sent ? __( 'Tracking saved and email sent.', 'bobs-order-manager-for-woocommerce' ) : __( 'Tracking saved.', 'bobs-order-manager-for-woocommerce' ) ) );
    }
    public function orders_columns( $columns ) {
        $columns['bobsorma_quick'] = __( 'Delivery tracking', 'bobs-order-manager-for-woocommerce' );
        return $columns;
    }
    public function legacy_orders_column( $column, $post_id ) {
        if ( 'bobsorma_quick' === $column ) { $this->quick_column( wc_get_order( $post_id ) ); }
    }
    public function hpos_orders_column( $column, $order ) {
        if ( 'bobsorma_quick' === $column ) { $this->quick_column( $order instanceof WC_Order ? $order : wc_get_order( $order ) ); }
    }
    private function quick_column( $order ) {
        if ( ! $order instanceof WC_Order || ! self::can_manage_shipments() ) { echo '&mdash;'; return; }
        $rows = self::get_shipments( $order->get_id() );
        echo '<button class="button button-small bobsorma-quick-open" type="button" data-id="' . esc_attr( $order->get_id() ) . '">+ ' . esc_html__( 'Add tracking', 'bobs-order-manager-for-woocommerce' ) . '</button>';
        if ( $rows ) {
            $marked = BOBSORMA_Fulfilment::dispatch_dates( $order );
            $dispatched_count = 0;
            foreach ( $rows as $row ) { if ( ! empty( $marked[ (int) $row['id'] ] ) ) { ++$dispatched_count; } }
            echo '<p><small>' . esc_html( sprintf( '%d saved tracking · %d dispatched · %d draft', count( $rows ), $dispatched_count, count( $rows ) - $dispatched_count ) ) . '</small></p>';
        }
    }

}
