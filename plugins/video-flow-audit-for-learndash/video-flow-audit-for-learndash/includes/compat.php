<?php
/**
 * Coexistence with the commercial "Video Flow for LearnDash" plugin,
 * which already includes this audit view.
 *
 * To avoid a duplicate menu — and any chance of a function-name clash
 * between bundled libraries — this plugin goes dormant (loads nothing but
 * a status line in its own Plugins-screen row) whenever that plugin is active.
 *
 * @package VideoFlowAuditForLearnDash
 */

defined( 'ABSPATH' ) || exit;

/**
 * Is the commercial "Video Flow for LearnDash" plugin active (site or network)?
 */
function vfldaudit_companion_plugin_active(): bool {
	$companion = 'video-flow-for-learndash/video-flow-for-learndash.php';

	$active = (array) get_option( 'active_plugins', array() );
	if ( in_array( $companion, $active, true ) ) {
		return true;
	}

	if ( is_multisite() ) {
		$network = (array) get_site_option( 'active_sitewide_plugins', array() );
		if ( isset( $network[ $companion ] ) ) {
			return true;
		}
	}

	// Belt and braces: the companion plugin defines this.
	return function_exists( 'vfld_admin_page' );
}

/**
 * Status line in this plugin's own row on the Plugins screen — instead of
 * an admin notice, so nothing is ever shown elsewhere in the dashboard.
 * Says why the plugin is doing nothing: the companion plugin is active, or
 * LearnDash is missing.
 *
 * @param string[] $links Row meta links.
 * @param string   $file  Plugin basename of the row.
 * @return string[]
 */
function vfldaudit_plugin_row_meta( $links, $file ) {
	if ( plugin_basename( VFLDAUDIT_PLUGIN_FILE ) !== $file ) {
		return $links;
	}

	if ( vfldaudit_companion_plugin_active() ) {
		$links[] = esc_html__( 'Inactive while Video Flow for LearnDash is active (it includes this audit).', 'video-flow-audit-for-learndash' );
	} elseif ( ! defined( 'LEARNDASH_VERSION' ) ) {
		$links[] = esc_html__( 'Requires LearnDash LMS.', 'video-flow-audit-for-learndash' );
	}

	return $links;
}
