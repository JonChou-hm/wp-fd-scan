<?php
/**
 * Loads the plugin's code.
 *
 * The plugin's main file defines DOSB_VERSION, DOSB_FILE and DOSB_DIR first.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DOSB_REST_NAMESPACE', 'designorbital-starter-blocks/v1' );

require_once DOSB_DIR . 'includes/promos.php';
require_once DOSB_DIR . 'includes/upgrade-notes.php';
require_once DOSB_DIR . 'includes/card-links.php';
require_once DOSB_DIR . 'includes/editor.php';
require_once DOSB_DIR . 'includes/blocks.php';
require_once DOSB_DIR . 'includes/breakpoints.php';
require_once DOSB_DIR . 'includes/extensions.php';
require_once DOSB_DIR . 'includes/slider.php';
require_once DOSB_DIR . 'includes/countdown.php';
require_once DOSB_DIR . 'includes/number-counter.php';
require_once DOSB_DIR . 'includes/image-comparison.php';
require_once DOSB_DIR . 'includes/rotating-badge.php';
require_once DOSB_DIR . 'includes/progress-bar.php';
require_once DOSB_DIR . 'includes/back-to-top.php';
require_once DOSB_DIR . 'includes/settings.php';
require_once DOSB_DIR . 'includes/admin-page.php';
require_once DOSB_DIR . 'includes/rest/library.php';
require_once DOSB_DIR . 'includes/rest/import-image.php';
require_once DOSB_DIR . 'includes/rest/blocks.php';
require_once DOSB_DIR . 'includes/rest/extensions.php';
require_once DOSB_DIR . 'includes/rest/settings.php';
