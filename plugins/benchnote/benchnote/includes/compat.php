<?php
/**
 * Living alongside the Work Period plugin, which Benchnote replaces.
 *
 * @package Benchnote
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep Work Period away from projects: Benchnote shows their period itself.
 *
 * @param string[] $post_types Post types Work Period handles.
 * @return string[]
 */
function benchnote_exclude_from_work_period( $post_types ) {
	return array_values( array_diff( (array) $post_types, array( BENCHNOTE_POST_TYPE ) ) );
}
add_filter( 'work_period_post_types', 'benchnote_exclude_from_work_period', 99 );

/**
 * A hint on the Plugins and Projects screens while Work Period is still active.
 */
function benchnote_work_period_notice() {
	if ( ! defined( 'WORK_PERIOD_VERSION' ) || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'edit-' . BENCHNOTE_POST_TYPE ), true ) ) {
		return;
	}
	echo '<div class="notice notice-info"><p>' . esc_html__( 'Benchnote includes everything Work Period does. Once your entries are imported into Projects (Projects > Import), you can deactivate Work Period.', 'benchnote' ) . '</p></div>';
}
add_action( 'admin_notices', 'benchnote_work_period_notice' );
