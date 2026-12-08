<?php
/**
 * Privacy tools: suggested privacy policy text, and personal data export and
 * erasure through WordPress' own tools (Tools > Export / Erase Personal Data).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Comeback_Privacy {

    public static function init() {
        add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
        add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
        add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
    }

    public static function policy_text() {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) { return; }
        $text = '<p>' . esc_html__( 'We use your order history (number of orders, amount spent and order dates) to understand when you usually shop with us. If you have not ordered for longer than usual, we may send you an email with a personal discount code. Every email has a link to stop these emails. This data stays on our website and is not shared with others.', 'secherit-comeback' ) . '</p>';
        wp_add_privacy_policy_content( 'Secherit Comeback', wp_kses_post( $text ) );
    }

    public static function register_exporter( $exporters ) {
        $exporters['secherit-comeback'] = array( 'exporter_friendly_name' => __( 'Comeback customer insights', 'secherit-comeback' ), 'callback' => array( __CLASS__, 'export' ) );
        return $exporters;
    }

    public static function register_eraser( $erasers ) {
        $erasers['secherit-comeback'] = array( 'eraser_friendly_name' => __( 'Comeback customer insights', 'secherit-comeback' ), 'callback' => array( __CLASS__, 'erase' ) );
        return $erasers;
    }

    public static function export( $email ) {
        $row = Comeback_Store::get_customer( $email );
        $data = array();
        if ( $row ) {
            $fields = array(
                __( 'Orders', 'secherit-comeback' ) => (int) $row->orders_count,
                __( 'Amount spent', 'secherit-comeback' ) => wc_format_decimal( $row->total_spent, 2 ),
                __( 'First order', 'secherit-comeback' ) => (string) $row->first_order,
                __( 'Last order', 'secherit-comeback' ) => (string) $row->last_order,
                __( 'Last win-back email', 'secherit-comeback' ) => (string) $row->emailed_at,
                __( 'Unsubscribed', 'secherit-comeback' ) => $row->unsubscribed ? __( 'Yes', 'secherit-comeback' ) : __( 'No', 'secherit-comeback' ),
            );
            $items = array();
            foreach ( $fields as $name => $value ) { $items[] = array( 'name' => $name, 'value' => $value ); }
            $data[] = array( 'group_id' => 'secherit-comeback', 'group_label' => __( 'Comeback customer insights', 'secherit-comeback' ), 'item_id' => 'comeback-' . (int) $row->id, 'data' => $items );
        }
        return array( 'data' => $data, 'done' => true );
    }

    public static function erase( $email ) {
        global $wpdb;
        $row = Comeback_Store::get_customer( $email );
        if ( ! $row ) { return array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true ); }
        $wpdb->delete( Comeback_Store::table(), array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        Comeback_Store::flush_summary();
        return array( 'items_removed' => true, 'items_retained' => false, 'messages' => array(), 'done' => true );
    }
}
