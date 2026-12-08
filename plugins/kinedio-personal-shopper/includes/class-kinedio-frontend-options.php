<?php
/**
 * Storefront option priming for fewer per-request database round-trips.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Frontend_Options
 */
class Kinedio_Frontend_Options {

	/**
	 * Whether option caches were primed on this request.
	 *
	 * @var bool
	 */
	private static $primed = false;

	/**
	 * Option keys read while rendering the storefront chat (floating or inline).
	 *
	 * @return string[]
	 */
	public static function option_names() {
		return array(
			Kinedio_Floating_Config::OPTION_ENABLED,
			Kinedio_Floating_Config::OPTION_TITLE,
			Kinedio_Floating_Config::OPTION_BUTTON_TEXT,
			Kinedio_Floating_Config::OPTION_PLACEHOLDER,
			Kinedio_Floating_Config::OPTION_WELCOME_MESSAGE,
			Kinedio_Floating_Config::OPTION_VISIBILITY_PAGES,
			Kinedio_Floating_Config::OPTION_INCLUDED_IDS,
			Kinedio_Floating_Config::OPTION_EXCLUDED_IDS,
			Kinedio_Floating_Config::OPTION_DEVICE,
			Kinedio_Floating_Config::OPTION_USERS,
			Kinedio_Floating_Config::OPTION_HIDE_CHECKOUT,
			'kinedio_color_primary',
			'kinedio_color_link',
			'kinedio_color_success',
			'kinedio_color_inline_title',
			'kinedio_inline_title_align',
			'kinedio_color_header',
			'kinedio_color_button',
			'kinedio_color_header_text',
			'kinedio_color_user_bubble',
			'kinedio_color_user_bubble_text',
			'kinedio_color_button_text',
			'kinedio_color_button_hover',
			'kinedio_color_button_hover_text',
			'kinedio_button_radius',
			'kinedio_window_radius',
			'kinedio_font_size_base',
			'kinedio_mention_result_counts',
			'kinedio_show_turn_progress',
			Kinedio_Availability::OPTION_CHAT_PAUSED,
			Kinedio_Availability::OPTION_AUTOHIDE_ON_CREDIT_ERROR,
			Kinedio_Availability::OPTION_CREDIT_BLOCK_STATE,
			Kinedio_Availability::OPTION_PAUSED_MESSAGE,
		);
	}

	/**
	 * Prime non-autoloaded storefront options in one batch query (WP 6.4+).
	 *
	 * @return void
	 */
	public static function prime_caches() {
		if ( self::$primed || ! function_exists( 'wp_prime_option_caches' ) ) {
			return;
		}

		self::$primed = true;
		wp_prime_option_caches( self::option_names() );
	}
}
