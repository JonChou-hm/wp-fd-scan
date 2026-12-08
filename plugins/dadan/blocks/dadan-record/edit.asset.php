<?php
/**
 * Asset dependencies for edit.js.
 *
 * @package Dadan_Video
 */

defined( 'ABSPATH' ) || exit;

return array(
	'dependencies' => array(
		'wp-blocks',
		'wp-element',
		'wp-block-editor',
		'wp-components',
		'wp-i18n',
	),
	'version'      => defined( 'DADAN_VIDEO_VERSION' ) ? DADAN_VIDEO_VERSION : '1.1.0',
);
