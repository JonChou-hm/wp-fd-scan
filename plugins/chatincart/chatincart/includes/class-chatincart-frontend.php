<?php
/**
 * Loads the chat widget on the public site.
 *
 * @package ChatInCart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues the ChatInCart embed script.
 */
class ChatInCart_Frontend {

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Whether the widget should load on the current request.
	 *
	 * @return bool
	 */
	public static function should_load() {
		$settings = ChatInCart_Options::get();
		$load     = true;

		if ( empty( $settings['enabled'] ) || '' === $settings['agent_url'] ) {
			$load = false;
		} elseif ( is_feed() || is_embed() || wp_doing_ajax() ) {
			$load = false;
		} elseif ( 'logged_out' === $settings['visibility'] && is_user_logged_in() ) {
			$load = false;
		} elseif ( 'logged_in' === $settings['visibility'] && ! is_user_logged_in() ) {
			$load = false;
		} else {
			$excluded = ChatInCart_Options::parse_ids( $settings['exclude_ids'] );
			if ( $excluded && is_singular() && in_array( (int) get_queried_object_id(), $excluded, true ) ) {
				$load = false;
			}
		}

		/**
		 * Filters whether the ChatInCart widget loads on the current page.
		 *
		 * @param bool  $load     Whether to load the widget.
		 * @param array $settings Plugin settings.
		 */
		return (bool) apply_filters( 'chatincart_should_load', $load, $settings );
	}

	/**
	 * Build window.ChatInCartConfig for this request.
	 *
	 * Only keys that differ from the dashboard are sent, because the
	 * widget treats the dashboard as the source of truth for the rest.
	 *
	 * @return array<string, string|bool>
	 */
	public static function widget_config() {
		$settings = ChatInCart_Options::get();
		$config   = array();

		if ( in_array( $settings['position'], array( 'bottom-right', 'bottom-left' ), true ) ) {
			$config['position'] = $settings['position'];
		}

		if ( empty( $settings['track_pages'] ) ) {
			$config['trackPageViews'] = false;
		}

		if ( ! empty( $settings['identify_users'] ) && is_user_logged_in() ) {
			$user = wp_get_current_user();
			if ( $user->exists() ) {
				$config['email'] = $user->user_email;
				$config['name']  = $user->display_name;
			}
		}

		/**
		 * Filters the configuration passed to the ChatInCart widget.
		 *
		 * @param array $config Keys: position, email, name, primaryColor, zIndex.
		 */
		return (array) apply_filters( 'chatincart_widget_config', $config );
	}

	/**
	 * Enqueue the embed script with its configuration.
	 */
	public static function enqueue() {
		if ( ! self::should_load() ) {
			return;
		}

		$src = ChatInCart_Options::embed_script_url();

		wp_enqueue_script(
			'chatincart-embed',
			$src,
			array(),
			CHATINCART_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'async',
			)
		);

		$config = self::widget_config();
		if ( $config ) {
			wp_add_inline_script(
				'chatincart-embed',
				'window.ChatInCartConfig = ' . wp_json_encode( $config ) . ';',
				'before'
			);
		}
	}
}
