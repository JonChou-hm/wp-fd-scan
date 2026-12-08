<?php
/**
 * Product Sync
 *
 * Hooks into WooCommerce product lifecycle events and pushes product data
 * (name, SKU, stock) to Odoo.
 *
 * Sync logic (mirrors the Odoo woocommerce_service.py):
 *   1. Fetch product data from WooCommerce (name, SKU, stock)
 *   2. Log data to the sync log table
 *   3. Match product in Odoo by SKU (default_code)
 *   4. If matched → update name + stock via stock.quant
 *   5. If no match → create product in Odoo
 */

defined( 'ABSPATH' ) || exit;

class StoreCanvas_Product_Sync {

    /** @var self */
    private static $instance = null;

    /** @var StoreCanvas_API|null */
    private $api = null;

    // ------------------------------------------------------------------ //
    //  Singleton                                                           //
    // ------------------------------------------------------------------ //

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->register_hooks();
    }

    // ------------------------------------------------------------------ //
    //  WooCommerce Hooks                                                   //
    // ------------------------------------------------------------------ //

    private function register_hooks() {
        // Trigger sync when a product is saved / updated in WooCommerce
        add_action( 'woocommerce_new_product',    [ $this, 'on_product_save' ], 20, 2 );
        add_action( 'woocommerce_update_product', [ $this, 'on_product_save' ], 20, 2 );

        // Also sync when stock quantity changes (e.g. order placed)
        add_action( 'woocommerce_product_set_stock', [ $this, 'on_stock_change' ], 20, 1 );

        // Admin AJAX: manual full sync
        add_action( 'wp_ajax_storecanvas_all',      [ $this, 'ajax_sync_all' ] );
        add_action( 'wp_ajax_storecanvas_test',     [ $this, 'ajax_test_connection' ] );
        add_action( 'wp_ajax_storecanvas_single',   [ $this, 'ajax_sync_single' ] );
    }

    // ------------------------------------------------------------------ //
    //  API instance (lazy, built from saved settings)                      //
    // ------------------------------------------------------------------ //

    private function get_api() {
        if ( null === $this->api ) {
            $this->api = StoreCanvas_API::from_settings();
        }
        return $this->api;
    }

    /** Reset cached API instance (after settings change). */
    public function reset_api() {
        $this->api = null;
    }

    // ------------------------------------------------------------------ //
    //  Hook callbacks                                                      //
    // ------------------------------------------------------------------ //

    /**
     * Called when a WooCommerce product is created or updated.
     *
     * @param int        $product_id
     * @param WC_Product $product
     */
    public function on_product_save( $product_id, $product = null ) {
        // Avoid syncing during import / bulk edit if disabled
        if ( ! $this->is_sync_enabled() ) {
            return;
        }
        if ( null === $product ) {
            $product = wc_get_product( $product_id );
        }
        if ( ! $product ) {
            return;
        }

        $this->sync_single_product( $product, 'auto' );
    }

    /**
     * Called when WooCommerce changes the stock level of a product.
     *
     * @param WC_Product $product
     */
    public function on_stock_change( $product ) {
        if ( ! $this->is_sync_enabled() ) {
            return;
        }
        $this->sync_single_product( $product, 'auto' );
    }

    // ------------------------------------------------------------------ //
    //  Core sync logic                                                     //
    // ------------------------------------------------------------------ //

    /**
     * Sync a single WooCommerce product to Odoo.
     *
     * @param WC_Product $product
     * @param string     $trigger  'auto' | 'manual' | 'cron'
     * @return array               result summary
     */
    public function sync_single_product( $product, $trigger = 'manual' ) {
        $api = $this->get_api();

        $wc_id   = $product->get_id();
        $name    = $product->get_name();
        $sku     = $product->get_sku();
        $stock   = $product->get_stock_quantity();
        $manages = $product->managing_stock();
        $status  = $product->get_status();
        $price   = (float) $product->get_regular_price();
        $desc    = wp_strip_all_tags( $product->get_short_description() ?: $product->get_description() );

        $log_base = [
            'trigger_type' => $trigger,
            'wc_product_id' => $wc_id,
            'wc_sku'        => $sku,
            'wc_name'       => $name,
        ];

        // ── Skip if SKU is empty and "require SKU" option is on ──── //
        $require_sku = get_option( 'storecanvas_settings', [] )['require_sku'] ?? '0';
        if ( $require_sku === '1' && empty( $sku ) ) {
            StoreCanvas_Logger::log( array_merge( $log_base, [
                'action' => 'skipped',
                'state'  => 'success',
                'error_message' => 'No SKU — skipped per plugin settings.',
            ] ) );
            return [ 'action' => 'skipped', 'reason' => 'no_sku' ];
        }

        // ── Try to match by SKU ─────────────────────────────────── //
        $odoo_product = null;
        if ( $sku ) {
            $odoo_product = $api->find_product_by_sku( $sku );
        }

        // Fallback: look for woo_<id> code
        if ( ! $odoo_product ) {
            $result = $api->search_read(
                'product.product',
                [ [ 'default_code', '=', 'woo_' . $wc_id ] ],
                [ 'id', 'name', 'default_code', 'qty_available' ],
                1
            );
            if ( ! is_wp_error( $result ) && ! empty( $result ) ) {
                $odoo_product = $result[0];
            }
        }

        // ── Prepare image as base64 ─────────────────────────────── //
        $image_b64 = null;
        $attachment_id = $product->get_image_id();
        if ( $attachment_id ) {
            $img_path = get_attached_file( $attachment_id );
            if ( $img_path && file_exists( $img_path ) ) {
                $raw = @file_get_contents( $img_path );
                if ( $raw ) {
                    $image_b64 = base64_encode( $raw );
                }
            }
        }

        // ── Odoo stock location ─────────────────────────────────── //
        $location_id = (int) ( get_option( 'storecanvas_settings', [] )['odoo_location_id'] ?? 0 );

        if ( $odoo_product ) {
            // ── UPDATE existing Odoo product ─────────────────────── //
            $odoo_id  = (int) $odoo_product['id'];
            $wc_stock = $manages ? (float) $stock : null;

            $vals = [
                'name'         => $name,
                'description_sale' => $desc,
                'list_price'   => $price,
            ];
            if ( $sku ) {
                $vals['default_code'] = $sku;
            }
            if ( $image_b64 ) {
                $vals['image_1920'] = $image_b64;
            }

            $write_result = $api->write( 'product.product', $odoo_id, $vals );

            if ( is_wp_error( $write_result ) ) {
                StoreCanvas_Logger::log_error(
                    array_merge( $log_base, [ 'odoo_id' => $odoo_id, 'action' => 'updated' ] ),
                    $write_result->get_error_message()
                );
                return [ 'action' => 'error', 'error' => $write_result->get_error_message() ];
            }

            // Update stock
            if ( $manages && $wc_stock !== null && $location_id ) {
                $stock_result = $api->update_stock( $odoo_id, $wc_stock, $location_id );
                if ( is_wp_error( $stock_result ) ) {
                    StoreCanvas_Logger::log_error(
                        array_merge( $log_base, [ 'odoo_id' => $odoo_id, 'action' => 'updated', 'stock_sent' => $wc_stock ] ),
                        'Stock update failed: ' . $stock_result->get_error_message()
                    );
                    return [ 'action' => 'error', 'error' => $stock_result->get_error_message() ];
                }
            }

            StoreCanvas_Logger::log_success( array_merge( $log_base, [
                'odoo_id'    => $odoo_id,
                'action'     => 'updated',
                'stock_sent' => $manages ? $wc_stock : null,
            ] ) );

            return [ 'action' => 'updated', 'odoo_id' => $odoo_id ];

        } else {
            // ── CREATE new product in Odoo ──────────────────────── //
            $vals = [
                'name'             => $name,
                'default_code'     => $sku ?: 'woo_' . $wc_id,
                'description_sale' => $desc,
                'list_price'       => $price,
                'type'             => 'consu',
            ];
            if ( $image_b64 ) {
                $vals['image_1920'] = $image_b64;
            }

            $new_id = $api->create( 'product.product', $vals );

            if ( is_wp_error( $new_id ) ) {
                StoreCanvas_Logger::log_error(
                    array_merge( $log_base, [ 'action' => 'created' ] ),
                    $new_id->get_error_message()
                );
                return [ 'action' => 'error', 'error' => $new_id->get_error_message() ];
            }

            // Set stock for new product
            $wc_stock = $manages ? (float) $stock : null;
            if ( $manages && $wc_stock !== null && $location_id ) {
                $api->update_stock( (int) $new_id, $wc_stock, $location_id );
            }

            StoreCanvas_Logger::log_success( array_merge( $log_base, [
                'odoo_id'    => (int) $new_id,
                'action'     => 'created',
                'stock_sent' => $manages ? $wc_stock : null,
            ] ) );

            return [ 'action' => 'created', 'odoo_id' => (int) $new_id ];
        }
    }

    /**
     * Sync ALL published WooCommerce products to Odoo.
     *
     * @param string $trigger  'manual' | 'cron'
     * @return array  Summary stats
     */
    public function sync_all_products( $trigger = 'manual' ) {
        $results = [ 'created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0, 'total' => 0 ];

        $query = new WC_Product_Query( [
            'status'   => 'publish',
            'limit'    => -1,
            'return'   => 'objects',
            'orderby'  => 'ID',
            'order'    => 'ASC',
        ] );
        $products = $query->get_products();
        $results['total'] = count( $products );

        foreach ( $products as $product ) {
            $res = $this->sync_single_product( $product, $trigger );
            $action = $res['action'] ?? 'failed';
            if ( isset( $results[ $action ] ) ) {
                $results[ $action ]++;
            } else {
                $results['failed']++;
            }
        }

        return $results;
    }

    // ------------------------------------------------------------------ //
    //  Helper                                                              //
    // ------------------------------------------------------------------ //

    private function is_sync_enabled() {
        $opts = get_option( 'storecanvas_settings', [] );
        $enabled = $opts['sync_enabled'] ?? '0';
        return $enabled === '1';
    }

    // ------------------------------------------------------------------ //
    //  AJAX handlers                                                       //
    // ------------------------------------------------------------------ //

    public function ajax_test_connection() {
        check_ajax_referer( 'storecanvas_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( esc_html__( 'Unauthorized', 'printintegrator-sync' ) );
        }

        $this->reset_api();
        $result = $this->get_api()->test_connection();

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( $result->get_error_message() );
        }
        wp_send_json_success( $result );
    }

    public function ajax_sync_all() {
        check_ajax_referer( 'storecanvas_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( esc_html__( 'Unauthorized', 'printintegrator-sync' ) );
        }

        $this->reset_api();
        $results = $this->sync_all_products( 'manual' );
        wp_send_json_success( $results );
    }

    public function ajax_sync_single() {
        check_ajax_referer( 'storecanvas_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( esc_html__( 'Unauthorized', 'printintegrator-sync' ) );
        }

        $product_id = absint( wp_unslash( $_POST['product_id'] ?? 0 ) );
        $product    = wc_get_product( $product_id );
        if ( ! $product ) {
            wp_send_json_error( 'Product not found.' );
        }

        $this->reset_api();
        $result = $this->sync_single_product( $product, 'manual' );
        if ( ( $result['action'] ?? '' ) === 'error' ) {
            wp_send_json_error( $result['error'] );
        }
        wp_send_json_success( $result );
    }
}
