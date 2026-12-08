<?php
defined( 'ABSPATH' ) || exit;

class WLSN_Dashboard_Widget {

    public static function init() {
        add_action( 'wp_dashboard_setup', [ __CLASS__, 'register' ] );
    }

    public static function register() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }
        wp_add_dashboard_widget(
            'wlsn_dashboard_widget',
            '🔔 ' . __( 'Low Stock Overview', 'rixonapps-low-stock-alerts-for-woocommerce' ),
            [ __CLASS__, 'render' ]
        );
    }

    public static function render() {
        $items = WLSN_Checker::get_all_low_stock();

        if ( empty( $items ) ) {
            echo '<p style="color:#46b450;font-weight:600;">✅ ' . esc_html__( 'All products are sufficiently stocked.', 'rixonapps-low-stock-alerts-for-woocommerce' ) . '</p>';
            echo '<p style="font-size:12px;color:#888;">' . esc_html__( 'Alerts fire when stock drops to or below each product\'s threshold.', 'rixonapps-low-stock-alerts-for-woocommerce' ) . '</p>';
            return;
        }

        $counts = [ 'out' => 0, 'critical' => 0, 'warning' => 0 ];
        foreach ( $items as $item ) {
            $counts[ $item['level'] ]++;
        }

        // Summary badges
        echo '<div style="display:flex;gap:10px;margin-bottom:14px;">';
        if ( $counts['out'] ) {
            echo '<span style="background:#dc3545;color:#fff;padding:4px 10px;border-radius:4px;font-size:12px;font-weight:700;">🔴 ' . intval( $counts['out'] ) . ' Out of Stock</span>';
        }
        if ( $counts['critical'] ) {
            echo '<span style="background:#fd7e14;color:#fff;padding:4px 10px;border-radius:4px;font-size:12px;font-weight:700;">🟠 ' . intval( $counts['critical'] ) . ' Critical</span>';
        }
        if ( $counts['warning'] ) {
            echo '<span style="background:#ffc107;color:#212529;padding:4px 10px;border-radius:4px;font-size:12px;font-weight:700;">🟡 ' . intval( $counts['warning'] ) . ' Low Stock</span>';
        }
        echo '</div>';

        // Table (max 8 items in widget)
        $display = array_slice( $items, 0, 8 );
        echo '<table style="width:100%;border-collapse:collapse;font-size:12px;">';
        echo '<thead><tr style="border-bottom:2px solid #eee;">'
            . '<th style="text-align:left;padding:4px 6px;color:#555;">' . esc_html__( 'Product', 'rixonapps-low-stock-alerts-for-woocommerce' ) . '</th>'
            . '<th style="text-align:center;padding:4px 6px;color:#555;">' . esc_html__( 'Stock', 'rixonapps-low-stock-alerts-for-woocommerce' ) . '</th>'
            . '<th style="text-align:center;padding:4px 6px;color:#555;">' . esc_html__( 'Status', 'rixonapps-low-stock-alerts-for-woocommerce' ) . '</th>'
            . '</tr></thead><tbody>';

        $level_colors = [ 'out' => '#dc3545', 'critical' => '#fd7e14', 'warning' => '#e6a817' ];
        $level_labels = [ 'out' => 'Out', 'critical' => 'Critical', 'warning' => 'Low' ];

        foreach ( $display as $item ) {
            $color = $level_colors[ $item['level'] ];
            $label = $level_labels[ $item['level'] ];
            echo '<tr style="border-bottom:1px solid #f5f5f5;">'
                . '<td style="padding:5px 6px;"><a href="' . esc_url( $item['edit_url'] ) . '" style="color:#7f54b3;text-decoration:none;">' . esc_html( $item['name'] ) . '</a></td>'
                . '<td style="padding:5px 6px;text-align:center;font-weight:700;color:' . esc_attr( $color ) . ';">' . intval( $item['stock'] ) . '</td>'
                . '<td style="padding:5px 6px;text-align:center;"><span style="background:' . esc_attr( $color ) . ';color:#fff;padding:2px 7px;border-radius:3px;font-size:11px;">' . esc_html( $label ) . '</span></td>'
                . '</tr>';
        }

        echo '</tbody></table>';

        if ( count( $items ) > 8 ) {
            $remaining = count( $items ) - 8;
            echo '<p style="font-size:12px;color:#888;margin-top:8px;">+ ' . intval( $remaining ) . ' ' . esc_html__( 'more products', 'rixonapps-low-stock-alerts-for-woocommerce' ) . ' &mdash; <a href="' . esc_url( admin_url( 'admin.php?page=wlsn-settings' ) ) . '">' . esc_html__( 'View all', 'rixonapps-low-stock-alerts-for-woocommerce' ) . '</a></p>';
        }

        echo '<p style="margin-top:12px;"><a href="' . esc_url( admin_url( 'admin.php?page=wlsn-settings' ) ) . '" class="button button-small">' . esc_html__( 'Notifier Settings', 'rixonapps-low-stock-alerts-for-woocommerce' ) . '</a></p>';
    }
}
