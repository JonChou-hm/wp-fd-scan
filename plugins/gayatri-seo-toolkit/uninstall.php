<?php
/**
 * Uninstall SEO Toolkit
 *
 * Removes plugin options on uninstall.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Delete plugin options.
delete_option( 'gayatri_seo_max_links' );
delete_option( 'gayatri_seo_enable_alt' );