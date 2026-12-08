<?php
defined( 'ABSPATH' ) || exit;

class WLSN_Checker {

    public static function init() {
        // Check on stock change (order placed, manual edit, etc.)
        add_action( 'woocommerce_product_set_stock',          [ __CLASS__, 'on_stock_change' ] );
        add_action( 'woocommerce_variation_set_stock',        [ __CLASS__, 'on_stock_change' ] );

        // Daily digest cron
        add_action( 'wlsn_daily_digest', [ __CLASS__, 'run_daily_digest' ] );
    }

    /**
     * Called whenever WooCommerce updates a product's stock level.
     */
    public static function on_stock_change( $product ) {
        if ( WLSN_Settings::get( 'notify_on_save' ) !== 'yes' ) {
            return;
        }

        $result = self::check_product( $product );
        if ( $result ) {
            WLSN_Notifier::send_instant_alert( [ $result ] );
        }
    }

    /**
     * Scan all products and return those that are low/critical/out.
     */
    public static function get_all_low_stock() {
        $global_threshold = intval( WLSN_Settings::get( 'global_threshold', 5 ) );

        $args = [
            'post_type'      => [ 'product', 'product_variation' ],
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- WooCommerce stores stock-management state in post meta; this full stock report intentionally filters managed-stock products.
            'meta_query'     => [
                [
                    'key'     => '_manage_stock',
                    'value'   => 'yes',
                    'compare' => '=',
                ],
            ],
        ];

        $ids     = get_posts( $args );
        $results = [];

        foreach ( $ids as $id ) {
            $product = wc_get_product( $id );
            if ( ! $product ) {
                continue;
            }
            $result = self::check_product( $product, $global_threshold );
            if ( $result ) {
                $results[] = $result;
            }
        }

        // Sort: out first, then critical, then warning
        usort( $results, function ( $a, $b ) {
            $order = [ 'out' => 0, 'critical' => 1, 'warning' => 2 ];
            return $order[ $a['level'] ] <=> $order[ $b['level'] ];
        } );

        return $results;
    }

    /**
     * Check a single product against its threshold.
     * Returns array with product info + urgency level, or false.
     */
    public static function check_product( $product, $global_threshold = null ) {
        if ( ! $product->managing_stock() ) {
            return false;
        }

        $stock = $product->get_stock_quantity();
        if ( $stock === null ) {
            return false;
        }

        if ( $global_threshold === null ) {
            $global_threshold = intval( WLSN_Settings::get( 'global_threshold', 5 ) );
        }

        // Per-product override
        $product_id         = $product->get_id();
        $per_product_thresh = get_post_meta( $product_id, '_wlsn_threshold', true );
        $threshold          = ( $per_product_thresh !== '' && $per_product_thresh !== false )
            ? intval( $per_product_thresh )
            : $global_threshold;

        // Check if ignored
        if ( get_post_meta( $product_id, '_wlsn_ignore', true ) === 'yes' ) {
            return false;
        }

        if ( $stock <= 0 ) {
            $level = 'out';
        } elseif ( $stock <= intval( $threshold / 2 ) ) {
            $level = 'critical';
        } elseif ( $stock <= $threshold ) {
            $level = 'warning';
        } else {
            return false;
        }

        // Get parent product name for variations
        $name = $product->get_name();
        if ( $product->is_type( 'variation' ) ) {
            $parent = wc_get_product( $product->get_parent_id() );
            if ( $parent ) {
                $name = $parent->get_name() . ' — ' . wc_get_formatted_variation( $product, true );
            }
        }

        return [
            'id'        => $product_id,
            'name'      => $name,
            'sku'       => $product->get_sku() ?: '—',
            'stock'     => $stock,
            'threshold' => $threshold,
            'level'     => $level,
            'edit_url'  => get_edit_post_link( $product->get_type() === 'variation' ? $product->get_parent_id() : $product_id, 'raw' ),
        ];
    }

    /**
     * Triggered by cron — send digest of all low-stock products.
     */
    public static function run_daily_digest() {
        if ( WLSN_Settings::get( 'daily_digest' ) !== 'yes' ) {
            return;
        }
        $items = self::get_all_low_stock();
        if ( ! empty( $items ) ) {
            WLSN_Notifier::send_digest( $items );
        }
    }
}
