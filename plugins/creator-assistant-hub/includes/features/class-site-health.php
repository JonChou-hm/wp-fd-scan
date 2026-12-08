<?php
/**
 * Site Health integration.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Features;

use Closure;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers a custom Site Health test that reports whether the Hub service
 * (TOS accepted + OpenAI + Qdrant) is fully configured and active.
 */
class Site_Health {

	const TEST_ID = 'creator_assistant_hub_service_active';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter(
			'site_status_tests',
			Closure::fromCallable( array( __CLASS__, 'register_tests' ) )
		);
	}

	/**
	 * Add the Hub service test to the Site Health async tests list.
	 *
	 * @param array $tests Existing tests.
	 *
	 * @return array
	 */
	private static function register_tests( array $tests ): array {
		$tests['direct'][ self::TEST_ID ] = array(
			'label' => __( 'Creator Assistant Hub service', 'creator-assistant-hub' ),
			'test'  => Closure::fromCallable( array( __CLASS__, 'run_test' ) ),
		);

		return $tests;
	}

	/**
	 * Run the Hub service test and return a Site Health result array.
	 *
	 * @return array
	 */
	public static function run_test(): array {
		if ( Settings::is_service_active() ) {
			return array(
				'label'       => __( 'Creator Assistant Hub is active', 'creator-assistant-hub' ),
				'status'      => 'good',
				'badge'       => array(
					'label' => __( 'Creator Assistant', 'creator-assistant-hub' ),
					'color' => 'blue',
				),
				'description' => sprintf(
					'<p>%s</p>',
					esc_html__(
						'The Hub service is fully configured: the Terms of Service have been accepted and both OpenAI and Qdrant are connected and ready.',
						'creator-assistant-hub'
					)
				),
				'actions'     => '',
				'test'        => self::TEST_ID,
			);
		}

		return array(
			'label'       => __( 'Creator Assistant Hub is not active', 'creator-assistant-hub' ),
			'status'      => 'recommended',
			'badge'       => array(
				'label' => __( 'Creator Assistant', 'creator-assistant-hub' ),
				'color' => 'orange',
			),
			'description' => sprintf(
				'<p>%s</p>',
				esc_html__(
					'The Hub service is not fully configured. Please accept the Terms of Service and provide valid API credentials for both OpenAI and Qdrant.',
					'creator-assistant-hub'
				)
			),
			'actions'     => sprintf(
				'<a href="%s" class="button button-primary">%s</a>',
				esc_url( admin_url( 'admin.php?page=' . Settings::MENU_SLUG ) ),
				esc_html__( 'Go to Hub settings', 'creator-assistant-hub' )
			),
			'test'        => self::TEST_ID,
		);
	}
}
