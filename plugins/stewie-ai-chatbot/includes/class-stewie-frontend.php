<?php
/**
 * Stewie front-end loader.
 *
 * @package Stewie_AI_Chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Injects the Stewie embed script through WordPress's enqueue API.
 */
class Stewie_Frontend {

	/**
	 * Script handle.
	 */
	const SCRIPT_HANDLE = 'stewie-ai-chatbot-embed';

	/**
	 * Registers WordPress hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_script' ) );
		add_filter( 'wp_script_attributes', array( __CLASS__, 'add_script_attributes' ) );
	}

	/**
	 * Enqueues the remote Stewie loader on public front-end requests.
	 *
	 * @return void
	 */
	public static function enqueue_script() {
		if ( is_admin() || is_preview() || is_customize_preview() ) {
			return;
		}

		$company_id = get_option( STEWIE_COMPANY_ID_OPTION, '' );
		if ( ! is_string( $company_id ) || '' === trim( $company_id ) ) {
			return;
		}

		$company_id = trim( $company_id );
		$script_url = add_query_arg(
			'co',
			$company_id,
			stewie_get_origin() . '/api/embed.js'
		);

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			$script_url,
			array(),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- The remote service versions its loader; avoid adding WordPress's version query.
			array(
				'strategy'  => 'async',
				'in_footer' => true,
			)
		);
	}

	/**
	 * Adds the company ID attribute to this plugin's script tag.
	 *
	 * @param array<string, mixed> $attributes Script tag attributes.
	 * @return array<string, mixed>
	 */
	public static function add_script_attributes( $attributes ) {
		$script_id = isset( $attributes['id'] ) && is_string( $attributes['id'] )
			? $attributes['id']
			: '';

		if ( self::SCRIPT_HANDLE . '-js' !== $script_id ) {
			return $attributes;
		}

		$company_id = get_option( STEWIE_COMPANY_ID_OPTION, '' );
		if ( ! is_string( $company_id ) || '' === trim( $company_id ) ) {
			return $attributes;
		}

		$attributes['data-company'] = esc_attr( trim( $company_id ) );

		return $attributes;
	}
}
