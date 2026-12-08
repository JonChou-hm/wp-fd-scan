<?php

declare (strict_types = 1);
namespace FunnelNode;

defined( 'ABSPATH' ) || exit;
final class Uninstaller {
    public static function uninstall() : void {
        $settings = Settings::all();
        if ( empty( $settings['advanced']['delete_on_uninstall'] ) ) {
            return;
        }
        global $wpdb;
        $post_ids = get_posts( [
            'post_type'   => FunnelCpt::POST_TYPE,
            'post_status' => array_keys( get_post_stati() ),
            'numberposts' => -1,
            'fields'      => 'ids',
        ] );
        foreach ( $post_ids as $post_id ) {
            wp_delete_post( (int) $post_id, true );
        }
        foreach ( [Migrations::TABLE_SUBMISSIONS, Migrations::TABLE_MAIL_LOG, Migrations::TABLE_VIEWS] as $table ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $wpdb->query( 'DROP TABLE IF EXISTS ' . Migrations::table( $table ) );
        }
        delete_option( 'funnelnode_settings' );
        delete_option( Settings::OPTION_BRANDING );
        delete_option( 'funnelnode_db_version' );
        delete_option( 'funnelnode_schema_last_seen_step' );
        delete_option( 'funnelnode_patch_honeypot_default_off' );
        delete_option( 'funnelnode_hash_salt' );
        delete_option( 'funnelnode_onboarding_done' );
        delete_option( 'funnelnode_schema_page_url' );
        delete_option( Review::FIRST_LEAD_OPTION );
        delete_metadata(
            'user',
            0,
            'funnelnode_tour_list_done',
            '',
            true
        );
        delete_metadata(
            'user',
            0,
            'funnelnode_review',
            '',
            true
        );
        delete_metadata(
            'user',
            0,
            'funnelnode_tour_builder_done',
            '',
            true
        );
        $wpdb->query( "DELETE FROM {$wpdb->options}\n             WHERE option_name LIKE '\\_transient\\_funnelnode\\_%'\n                OR option_name LIKE '\\_transient\\_timeout\\_funnelnode\\_%'" );
    }

}
