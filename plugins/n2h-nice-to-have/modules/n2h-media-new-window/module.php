<?php
/**
 * Media New Window module.
 *
 * @package N2hWpPlugins
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'ZOUINC_MEDIA_NEW_WINDOW_LOADED' ) ) {
	return;
}

define( 'ZOUINC_MEDIA_NEW_WINDOW_LOADED', true );

add_action( 'admin_enqueue_scripts', 'zouinc_media_new_window_enqueue_admin_assets' );

/**
 * Enqueue the Media menu script and popup styles.
 *
 * @param string $hook_suffix Current admin page.
 */
function zouinc_media_new_window_enqueue_admin_assets( $hook_suffix ) {
	wp_register_script( 'zouinc-media-new-window', false, array(), '1.1.1', true );
	wp_enqueue_script( 'zouinc-media-new-window' );
	wp_add_inline_script( 'zouinc-media-new-window', zouinc_media_new_window_get_admin_script() );

	if ( 'upload.php' !== $hook_suffix || ! zouinc_media_new_window_is_popup() ) {
		return;
	}

	wp_register_style( 'zouinc-media-new-window-popup', false, array(), '1.1.1' );
	wp_enqueue_style( 'zouinc-media-new-window-popup' );
	wp_add_inline_style( 'zouinc-media-new-window-popup', zouinc_media_new_window_get_popup_style() );
}

/**
 * Check whether the media library is open in the plugin's popup window.
 *
 * @return bool
 */
function zouinc_media_new_window_is_popup() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL flag set by this plugin's own popup window; it only controls admin presentation and never writes data.
	return isset( $_GET['zouinc_media_new_window_popup'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['zouinc_media_new_window_popup'] ) );
}

/**
 * Get the Media menu script.
 *
 * @return string
 */
function zouinc_media_new_window_get_admin_script() {
	return <<<'JS'
(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		const mediaMenu = document.querySelector('#menu-media > a');

		if (!mediaMenu) {
			return;
		}

		mediaMenu.addEventListener('click', function (event) {
			event.preventDefault();

			const mediaUrl = new URL(this.href);
			mediaUrl.searchParams.set('zouinc_media_new_window_popup', '1');

			window.open(
				mediaUrl.toString(),
				'zouincMediaLibrary',
				'width=1200,height=800,resizable=yes,scrollbars=yes,popup=yes,location=no,toolbar=no,menubar=no'
			);
		});
	});
}());
JS;
}

/**
 * Get the popup-only admin styles.
 *
 * @return string
 */
function zouinc_media_new_window_get_popup_style() {
	return <<<'CSS'
html.wp-toolbar {
	padding-top: 0 !important;
}

#wpadminbar,
#adminmenumain,
#screen-meta,
#screen-meta-links,
#wpfooter {
	display: none !important;
}

#wpcontent,
#wpfooter {
	margin-left: 0 !important;
}

#wpcontent {
	padding-left: 20px !important;
}

#wpbody-content {
	padding-bottom: 20px !important;
}

body.folded #wpcontent,
body.auto-fold #wpcontent {
	margin-left: 0 !important;
}
CSS;
}
