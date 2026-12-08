<?php
/** Opt-in uninstall cleanup for VanBlaisa Review Intelligence Lite. */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$vbril_settings = get_option( 'varm_settings', array() );
if ( ! is_array( $vbril_settings ) || empty( $vbril_settings['delete_data_on_uninstall'] ) ) {
	return;
}

// Never modify shared review data while the commercial edition is active.
$vbril_pro             = 'review-intelligence-engine/review-intelligence-engine.php';
$vbril_network_plugins = (array) get_site_option( 'active_sitewide_plugins', array() );
if ( in_array( $vbril_pro, (array) get_option( 'active_plugins', array() ), true ) || isset( $vbril_network_plugins[ $vbril_pro ] ) ) {
	return;
}

$vbril_statuses = array_values( get_post_stati( array(), 'names' ) );
foreach ( array( 'publish', 'pending', 'draft', 'private', 'future', 'auto-draft', 'inherit', 'trash' ) as $vbril_status ) {
	if ( ! in_array( $vbril_status, $vbril_statuses, true ) ) {
		$vbril_statuses[] = $vbril_status;
	}
}

$vbril_posts = get_posts(
	array(
		'post_type'      => 'varm_review',
		'post_status'    => $vbril_statuses,
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'no_found_rows'  => true,
	)
);
foreach ( $vbril_posts as $vbril_post_id ) {
	$vbril_post_id = absint( $vbril_post_id );
	$vbril_source  = sanitize_key( (string) get_post_meta( $vbril_post_id, '_varm_source', true ) );
	$vbril_marker  = (string) get_post_meta( $vbril_post_id, '_varm_google_review_id', true );

	// Lite owns local records with no source, manual source, or website source.
	$vbril_is_local = '' === $vbril_source || in_array( $vbril_source, array( 'manual', 'website' ), true );

	// The former Lite importer used this exact source plus a lowercase SHA-256 marker.
	// Other/ambiguous Google or commercial-source records are deliberately retained.
	$vbril_is_legacy_lite_google = 'google' === $vbril_source && 1 === preg_match( '/^[a-f0-9]{64}$/', $vbril_marker );

	if ( $vbril_is_local || $vbril_is_legacy_lite_google ) {
		wp_delete_post( $vbril_post_id, true );
	}
}

// Remove only settings owned by Lite; retain unknown commercial-edition keys.
$vbril_lite_setting_keys = array(
	'display_preset',
	'layout',
	'reviews_per_page',
	'count',
	'min_rating_display',
	'display_source',
	'display_orderby',
	'show_date',
	'show_reviewer_photo',
	'show_reviewer_name',
	'show_google_icon',
	'show_rating',
	'review_excerpt_words',
	'show_read_more',
	'show_quote_marks',
	'display_theme',
	'style_primary_color',
	'style_accent_color',
	'style_background_color',
	'style_card_background_color',
	'style_text_color',
	'style_muted_text_color',
	'style_border_color',
	'style_star_color',
	'style_card_hover_border_color',
	'style_hover_glow_color',
	'style_card_radius',
	'style_card_shadow',
	'style_card_gap',
	'style_max_width',
	'style_outer_padding',
	'style_card_padding',
	'style_border_width',
	'style_equal_height',
	'style_reviewer_image_size',
	'style_reviewer_image_shape',
	'style_reviewer_name_size',
	'style_reviewer_name_color',
	'style_review_text_color',
	'style_review_text_align',
	'style_review_font_size',
	'style_star_size',
	'cards_desktop',
	'cards_tablet',
	'cards_mobile',
	'slider_visible_items',
	'slider_navigation',
	'show_website_review_button',
	'website_reviews_require_approval',
	'review_form_placement',
	'website_review_form_heading',
	'website_review_form_intro',
	'website_review_field_help_text',
	'website_review_button_label',
	'review_form_show_email',
	'review_form_match_display',
	'website_review_success_message',
	'schema_mode',
	'show_attribution',
	'delete_data_on_uninstall',
	'google_api_key',
	'google_place_id',
	'google_language',
);
foreach ( $vbril_lite_setting_keys as $vbril_key ) {
	unset( $vbril_settings[ $vbril_key ] );
}
if ( empty( $vbril_settings ) ) {
	delete_option( 'varm_settings' );
} else {
	update_option( 'varm_settings', $vbril_settings, false );
}

foreach ( array(
	'varm_data_version',
	'vbril_data_version',
	'vbril_review_schema',
	'vbril_display_settings',
	'vbril_display_revision',
	'vbril_insights_cache_bump',
	'vbril_google_reviews_settings',
	'vbril_last_google_import',
	'rie_lite_insights_cache_bump',
	'rie_lite_last_google_import',
	'varm_edition_transition',
) as $vbril_option ) {
	delete_option( $vbril_option );
}

// Remove Lite-only transient rows, including timeout companions and public-form throttles.
global $wpdb;
if ( isset( $wpdb->options ) ) {
	foreach ( array( '_transient_vbril_', '_transient_timeout_vbril_', '_site_transient_vbril_', '_site_transient_timeout_vbril_' ) as $vbril_prefix ) {
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( $vbril_prefix ) . '%'
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Explicit uninstall cleanup.
	}
}

wp_clear_scheduled_hook( 'vbril_google_sync' ); // Historical hook cleanup only.
flush_rewrite_rules();
