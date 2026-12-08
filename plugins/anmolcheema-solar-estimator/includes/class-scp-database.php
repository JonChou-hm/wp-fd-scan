<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ACSE_Database {
    public static function insert_lead( $data ) {
        global $wpdb;
        $acse_table = esc_sql( $wpdb->prefix . 'acse_leads' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        return $wpdb->insert( $acse_table, $data );
    }

    public static function get_leads( $limit = 50, $offset = 0 ) {
        global $wpdb;
        $acse_table = esc_sql( $wpdb->prefix . 'acse_leads' );
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$acse_table} ORDER BY created_at DESC LIMIT %d OFFSET %d", $limit, $offset ) );
        // phpcs:enable
    }

    public static function update_lead_status( $id, $status ) {
        global $wpdb;
        $acse_table = esc_sql( $wpdb->prefix . 'acse_leads' );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->update( $acse_table, array( 'lead_status' => sanitize_text_field( $status ) ), array( 'id' => absint( $id ) ) );
        // phpcs:enable
    }

    public static function delete_lead( $id ) {
        global $wpdb;
        $acse_table = esc_sql( $wpdb->prefix . 'acse_leads' );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->delete( $acse_table, array( 'id' => absint( $id ) ) );
        // phpcs:enable
    }
}