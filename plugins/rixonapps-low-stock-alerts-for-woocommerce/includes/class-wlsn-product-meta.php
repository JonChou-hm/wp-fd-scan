<?php
defined( 'ABSPATH' ) || exit;

class WLSN_Product_Meta {

    public static function init() {
        add_action( 'woocommerce_product_options_inventory_product_data', [ __CLASS__, 'add_fields' ] );
        add_action( 'woocommerce_process_product_meta', [ __CLASS__, 'save_fields' ] );

        // Variation support.
        add_action( 'woocommerce_variation_options_inventory', [ __CLASS__, 'add_variation_fields' ], 10, 3 );
        add_action( 'woocommerce_save_product_variation', [ __CLASS__, 'save_variation_fields' ], 10, 2 );
    }

    public static function add_fields() {
        echo '<div class="options_group">';
        echo '<p style="padding:0 12px;color:#555;font-size:12px;font-weight:600;text-transform:uppercase;margin:8px 0 4px;">🔔 RixonApps Low Stock Alerts</p>';

        woocommerce_wp_text_input(
            [
                'id'                => '_wlsn_threshold',
                'label'             => __( 'Custom stock threshold', 'rixonapps-low-stock-alerts-for-woocommerce' ),
                'description'       => __( 'Leave blank to use the global threshold. Alerts fire when stock is at or below this number.', 'rixonapps-low-stock-alerts-for-woocommerce' ),
                'desc_tip'          => true,
                'type'              => 'number',
                'custom_attributes' => [ 'min' => '0', 'step' => '1' ],
            ]
        );

        woocommerce_wp_checkbox(
            [
                'id'          => '_wlsn_ignore',
                'label'       => __( 'Ignore this product', 'rixonapps-low-stock-alerts-for-woocommerce' ),
                'description' => __( 'Never send low stock alerts for this product.', 'rixonapps-low-stock-alerts-for-woocommerce' ),
            ]
        );

        echo '</div>';
    }

    public static function save_fields( $post_id ) {
        if ( ! self::can_save_fields( $post_id ) ) {
            return;
        }

        // The WooCommerce product-save nonce is verified by self::can_save_fields() above.
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        $threshold = isset( $_POST['_wlsn_threshold'] ) && is_scalar( $_POST['_wlsn_threshold'] )
            ? sanitize_text_field( wp_unslash( $_POST['_wlsn_threshold'] ) )
            : '';
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        update_post_meta( $post_id, '_wlsn_threshold', $threshold );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The WooCommerce product-save nonce is verified by self::can_save_fields() above.
        $ignore = isset( $_POST['_wlsn_ignore'] ) ? 'yes' : 'no';
        update_post_meta( $post_id, '_wlsn_ignore', $ignore );
    }

    public static function add_variation_fields( $loop, $variation_data, $variation ) {
        $threshold = get_post_meta( $variation->ID, '_wlsn_threshold', true );
        $ignore    = get_post_meta( $variation->ID, '_wlsn_ignore', true );
        ?>
        <div style="padding:6px 0;">
            <label style="font-size:12px;font-weight:600;color:#555;">
                <?php esc_html_e( 'RixonApps Low Stock Alerts', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
            </label><br>
            <label style="font-size:12px;">
                <?php esc_html_e( 'Custom threshold:', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
                <input type="number" min="0" step="1"
                    name="wlsn_variation_threshold[<?php echo esc_attr( $loop ); ?>]"
                    value="<?php echo esc_attr( $threshold ); ?>"
                    style="width:70px;"
                    placeholder="<?php esc_attr_e( 'global', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>">
            </label>
            &nbsp;
            <label style="font-size:12px;">
                <input type="checkbox"
                    name="wlsn_variation_ignore[<?php echo esc_attr( $loop ); ?>]"
                    <?php checked( $ignore, 'yes' ); ?>>
                <?php esc_html_e( 'Ignore', 'rixonapps-low-stock-alerts-for-woocommerce' ); ?>
            </label>
        </div>
        <input type="hidden" name="wlsn_variation_id[<?php echo esc_attr( $loop ); ?>]" value="<?php echo esc_attr( $variation->ID ); ?>">
        <?php
    }

    public static function save_variation_fields( $variation_id, $i ) {
        if ( ! self::can_save_fields( $variation_id ) ) {
            return;
        }

        // The WooCommerce product-save nonce is verified by self::can_save_fields() above.
        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $thresholds = isset( $_POST['wlsn_variation_threshold'] ) && is_array( $_POST['wlsn_variation_threshold'] )
            ? wp_unslash( $_POST['wlsn_variation_threshold'] )
            : [];
        $ignored = isset( $_POST['wlsn_variation_ignore'] ) && is_array( $_POST['wlsn_variation_ignore'] )
            ? wp_unslash( $_POST['wlsn_variation_ignore'] )
            : [];
        // phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        if ( isset( $thresholds[ $i ] ) && is_scalar( $thresholds[ $i ] ) ) {
            update_post_meta( $variation_id, '_wlsn_threshold', sanitize_text_field( $thresholds[ $i ] ) );
        }

        $ignore = isset( $ignored[ $i ] ) ? 'yes' : 'no';
        update_post_meta( $variation_id, '_wlsn_ignore', $ignore );
    }

    /**
     * Keep product-meta saves inside WooCommerce's existing product-save nonce.
     * No new form field is added, so standard WooCommerce product saving remains
     * unchanged for valid requests.
     *
     * @param int $post_id Product or variation ID.
     * @return bool
     */
    private static function can_save_fields( $post_id ) {
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return false;
        }

        if ( ! isset( $_POST['woocommerce_meta_nonce'] ) || ! is_scalar( $_POST['woocommerce_meta_nonce'] ) ) {
            return false;
        }

        $nonce = sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) );

        return (bool) wp_verify_nonce( $nonce, 'woocommerce_save_data' );
    }
}
