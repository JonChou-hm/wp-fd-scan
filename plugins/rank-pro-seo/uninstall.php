<?php
/**
 * Rank Pro SEO uninstall.
 *
 * @package RankProSEO
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$options = get_option( 'rank_pro_seo_options', array() );
if ( empty( $options['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;

delete_option( 'rank_pro_seo_options' );
delete_option( 'rank_pro_seo_db_version' );
delete_option( 'rank_pro_seo_needs_wizard' );

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rank_pro_seo_redirects" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rank_pro_seo_404_logs" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rank_pro_seo_audit" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rank_pro_seo_link_index" );

$meta_keys = array(
	'_rank_pro_seo_title',
	'_rank_pro_seo_description',
	'_rank_pro_seo_keywords',
	'_rank_pro_seo_canonical',
	'_rank_pro_seo_robots',
	'_rank_pro_seo_schema_type',
	'_rank_pro_seo_score',
	'_rank_pro_seo_social_title',
	'_rank_pro_seo_social_description',
	'_rank_pro_seo_social_image',
	'_rank_pro_seo_last_slug',
);

foreach ( $meta_keys as $meta_key ) {
	delete_post_meta_by_key( $meta_key );
}
