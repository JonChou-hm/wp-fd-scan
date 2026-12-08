<?php
/**
 * Removes WordPress output that builder pages do not need.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Performance;

use Hosturia\Builder\Data\SettingsRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Runs only on builder pages, and each part can be switched off in settings.
 */
final class FrontendOptimizer {

	/**
	 * Constructor.
	 *
	 * @param SettingsRepository $settings Settings.
	 */
	public function __construct( private readonly SettingsRepository $settings ) {}

	/**
	 * Apply the enabled optimizations for the current request.
	 */
	public function apply(): void {
		if ( $this->enabled( 'emoji' ) ) {
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			remove_action( 'wp_print_styles', 'print_emoji_styles' );
			remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
			add_filter( 'emoji_svg_url', '__return_false' );
		}

		if ( $this->enabled( 'embeds' ) ) {
			remove_action( 'wp_head', 'wp_oembed_add_host_js' );
			add_action( 'wp_footer', static fn() => wp_dequeue_script( 'wp-embed' ), 1 );
		}

		if ( $this->enabled( 'dashicons' ) && ! is_user_logged_in() ) {
			add_action( 'wp_enqueue_scripts', static fn() => wp_dequeue_style( 'dashicons' ), 100 );
		}

		// Builder content never uses WordPress' default color, gradient and size presets (~9 KB of CSS).
		if ( $this->enabled( 'core_presets' ) ) {
			add_filter( 'wp_theme_json_data_default', array( $this, 'drop_core_presets' ) );
		}
	}

	/**
	 * Remove the core preset lists from the default theme.json data.
	 *
	 * @param \WP_Theme_JSON_Data $data Core theme.json data.
	 */
	public function drop_core_presets( \WP_Theme_JSON_Data $data ): \WP_Theme_JSON_Data {
		return $data->update_with(
			array(
				'version'  => 3,
				'settings' => array(
					'color'      => array(
						'palette'   => array(),
						'gradients' => array(),
						'duotone'   => array(),
					),
					'typography' => array( 'fontSizes' => array() ),
					'spacing'    => array( 'spacingSizes' => array() ),
					'shadow'     => array( 'presets' => array() ),
				),
			)
		);
	}

	/**
	 * Whether an optimization is on.
	 *
	 * @param string $key Optimization key.
	 */
	private function enabled( string $key ): bool {
		return (bool) $this->settings->get( 'optimizer.' . $key );
	}
}
