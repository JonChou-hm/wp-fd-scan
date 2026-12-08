<?php
/**
 * Uninstall routine for NeoTrends SEO.
 * Removes plugin options and post meta cleanly when the plugin is deleted.
 *
 * @package NeoTrends_SEO
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Delete plugin options.
delete_option( 'neotrends_seo_sitemap_version' );

// Delete plugin post meta keys.
$neotrends_seo_meta_keys = array(
	'_neotrends_seo_title',
	'_neotrends_seo_discover_title',
	'_neotrends_seo_description',
	'_neotrends_seo_focus_keyword',
	'_neotrends_seo_og_image',
	'_neotrends_seo_canonical_url',
	'_neotrends_seo_robots',
	'_neotrends_seo_software_schema_enabled',
	'_neotrends_seo_software_name',
	'_neotrends_seo_software_price',
	'_neotrends_seo_software_currency',
	'_neotrends_seo_software_os',
	'_neotrends_seo_software_category',
	'_neotrends_seo_software_rating_value',
	'_neotrends_seo_software_review_count',
	'_neotrends_seo_faq_items',
	'_neotrends_seo_faq_render_html',
);

foreach ( $neotrends_seo_meta_keys as $neotrends_seo_key ) {
	delete_post_meta_by_key( $neotrends_seo_key );
}
