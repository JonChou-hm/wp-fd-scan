<?php
/**
 * Default configuration. No other file hard-codes these values.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

return array(

	// Stored in the `hosturia_builder_settings` option; users can change these on the settings page.
	'settings'     => array(
		'debug'                => false,
		'inline_css_max_bytes' => 12288,
		'optimizer'            => array(
			'emoji'        => false,
			'embeds'       => false,
			'dashicons'    => false,
			'core_presets' => false,
		),
		// Dark mode: off (default, sites keep their look), auto (device + toggle) or always.
		'dark_mode'            => 'off',
		// Dark colors set by the owner ('' or missing = generated from the light colors).
		'dark_tokens'          => array(
			'primary'    => '',
			'secondary'  => '',
			'accent'     => '',
			'text'       => '',
			'muted'      => '',
			'surface'    => '',
			'background' => '',
		),
		'tokens'               => array(
			'primary'       => '#2563eb',
			'secondary'     => '#7c3aed',
			'accent'        => '#f59e0b',
			'text'          => '#111827',
			'muted'         => '#6b7280',
			'surface'       => '#f3f4f6',
			'background'    => '#ffffff',
			'content_width' => '1200px',
			'font_heading'  => 'system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans Arabic", Tahoma, sans-serif',
			'font_body'     => 'system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans Arabic", Tahoma, sans-serif',
		),
	),

	// Hard safety limits for anything a user can send.
	'limits'       => array(
		'max_document_bytes'   => 2 * 1024 * 1024,
		'max_nodes'            => 2000,
		'max_depth'            => 12,
		'max_css_bytes'        => 300 * 1024,
		'max_class_length'     => 120,
		'max_classes_per_node' => 80,
		'max_text_length'      => 1000,
	),

	// Post types that can be edited with the builder (templates included).
	'post_types'   => array( 'page', 'post', 'hosturia_template' ),

	// Theme Builder templates.
	'templates'    => array(
		'post_type'        => 'hosturia_template',
		'default_priority' => 10,
		'max_conditions'   => 50,
	),

	// Desktop-first: desktop values have no variant, smaller screens override.
	'breakpoints'  => array(
		'desktop' => array(
			'variant'      => '',
			'canvas_width' => 0,
		),
		'tablet'  => array(
			'variant'      => 'max-lg',
			'canvas_width' => 800,
		),
		'mobile'  => array(
			'variant'      => 'max-md',
			'canvas_width' => 390,
		),
	),

	'tailwind'     => array(
		'prefix' => 'tw',
	),

	'spacing'      => array( '0', '0.5', '1', '2', '3', '4', '5', '6', '8', '10', '12', '16', '20', '24', '32' ),

	'capabilities' => array(
		'hosturia_builder_edit_documents'  => array( 'administrator', 'editor' ),
		'hosturia_builder_edit_templates'  => array( 'administrator' ),
		'hosturia_builder_manage_settings' => array( 'administrator' ),
	),

	'uploads_dir'  => 'hosturia-builder',

	'rest'         => array(
		'namespace' => 'hosturia-builder/v1',
	),

	// Pictures added to the media library when a design is inserted (built-in
	// library) or imported (export files: downloaded from the source site).
	'library'      => array(
		'timeout'         => 10,
		'max_images'      => 30,
		'max_image_bytes' => 2 * 1024 * 1024,
	),

	'cache_group'  => 'hosturia_builder',
);
