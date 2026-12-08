<?php
/**
 * Editor script dependencies. The script is plain JavaScript using WordPress
 * globals, so there is no build step.
 *
 * @package MeltValue_Prices
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'dependencies' => array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
	'version'      => '1.0.0',
);
