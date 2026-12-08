<?php
/**
 * Dependency manifest for the block editor script.
 *
 * WordPress reads this file for scripts declared as "file:./index.js" in
 * block.json. The block is written in plain JavaScript, so there is no build
 * step; the list below only names the WordPress packages it relies on.
 *
 * @package Skeduvo_Booking
 */

return array(
	'dependencies' => array(
		'wp-blocks',
		'wp-element',
		'wp-block-editor',
		'wp-components',
		'wp-i18n',
	),
	'version'      => '0.1.0',
);
