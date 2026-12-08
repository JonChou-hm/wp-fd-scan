<?php
namespace ChatmanDesign\JustAskWP\Integrations;

use ChatmanDesign\JustAskWP\Core;

class GoogleTagManagerIntegration {
	/**
	 * Hook methods
	 *
	 * @return void
	 */
	public static function init(): void {
		\add_filter( Core::prefix( 'settings_sections' ), [ __CLASS__, 'register_settings_section' ] );
		\add_action( Core::prefix( 'register_settings' ), [ __CLASS__, 'register_settings' ], 10, 1 );
	}

	/**
	 * Register GTM settings section
	 *
	 * @param  array $sections
	 * @return array
	 */
	public static function register_settings_section( array $sections ): array {
		$sections[ Core::prefix( 'tracking_settings' ) ] = [
			'title' => 'Tracking',
			'desc'  => 'Links generated in the chat can be tracked using Google Tag Manager (GTM). To enable this, enter settings from GTM below. Leave blank if not using GTM.',
		];

		return $sections;
	}

	/**
	 * Register Google Tag Manager settings
	 *
	 * @param ChatmanDesign\JustAskWP\Admin\Settings $settings
	 * @return void
	 */
	public static function register_settings( $settings ): void {
		$settings->settings_api->register_fields(
			Core::prefix( 'tracking_settings' ),
			[
				[
					'name'              => 'gtm_container_id',
					'label'             => 'GTM Container ID',
					'sanitize_callback' => static function ( $value ) {
						return sanitize_text_field( wp_unslash( $value ) );
					},
				],
				[
					'name'              => 'utm_source',
					'label'             => 'UTM Source',
					'sanitize_callback' => static function ( $value ) {
						return sanitize_text_field( wp_unslash( $value ) );
					},
				],
				[
					'name'              => 'utm_medium',
					'label'             => 'UTM Medium',
					'sanitize_callback' => static function ( $value ) {
						return sanitize_text_field( wp_unslash( $value ) );
					},
				],
				[
					'name'              => 'utm_campaign',
					'label'             => 'UTM Campaign',
					'sanitize_callback' => static function ( $value ) {
						return sanitize_text_field( wp_unslash( $value ) );
					},
				],
			]
		);
	}
} // class
