<?php
/**
 * Dynamic admin notices for the React settings app.
 *
 * Filter: wpext_dealpulse_admin_notices
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin notices registry (compatibility, upsell, caching, errors, …).
 */
class WPEXT_Dealpulse_Admin_Notices_Registry {

	/**
	 * Summary.
	 * @return void
	 */
	public static function init() {
		// Reserved for future hooks.
	}

	/**
	 * Default notices (welcome banner content migrated here).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_default_notices() {
		$plugin_name = apply_filters(
			'wpext_dealpulse_white_label_plugin_name',
			esc_html__( 'Congratulations! You’ve Successfully Installed DealPulse! ', 'dealpulse' )
		);

		$notices = array(
			array(
				'id'          => 'welcome',
				'type'        => 'info',
				'layout'      => 'hero',
				'group'       => 'getting_started',
				'priority'    => 10,
				'title'       => $plugin_name,
				'lead_text'   => '',
				'message'     => sprintf(
					/* translators: %s: plugin name */
					__( 'DealPulse is ready to help you create high-converting WooCommerce sales campaigns. Boost sales and drive customer engagement with powerful features, including countdown timers, inventory counters, dynamic discounts, and flexible campaign scheduling.

If you have any questions or need assistance, please don’t hesitate to contact our support team. We’re here to help you get the most out of DealPulse!', 'dealpulse' ),
					$plugin_name
				),
				'image'       => WPEXT_DEALPULSE_URL . 'assets/img/featured-image.webp',
				'dismissible' => true,
				'dismiss_key' => 'notice_welcome',
				'buttons'     => array(
					array(
						'text'    => __( 'Documentation', 'dealpulse' ),
						'url'     => 'https://wpextender.dev/documentation',
						'variant' => 'primary',
					),
					array(
						'text'    => __( 'Get support', 'dealpulse' ),
						'url'     => 'https://wpextender.dev/contact-us',
						'variant' => 'primary',
					),
				),
			),
		);

		return $notices;
	}

	/**
	 * Collect notices, evaluate visibility, sort by priority.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_notices() {
		/**
		 * Register admin notices for the React app (compatibility, upsell, caching, errors, …).
		 *
		 * Each notice: id, type, title, lead_text, message, image, dismissible, dismiss_key,
		 * buttons[{text,url,variant}], priority, visible (bool|callable).
		 *
		 * @param array<int, array<string, mixed>> $notices Notice definitions.
		 */
		$notices = apply_filters(
			'wpext_dealpulse_admin_notices',
			self::get_default_notices()
		);

		if ( ! is_array( $notices ) ) {
			return array();
		}

		$visible = array();
		foreach ( $notices as $notice ) {
			if ( ! is_array( $notice ) || empty( $notice['id'] ) ) {
				continue;
			}
			if ( ! self::is_notice_visible( $notice ) ) {
				continue;
			}
			$visible[] = $notice;
		}

		usort(
			$visible,
			static function ( $a, $b ) {
				return (int) ( $a['priority'] ?? 50 ) - (int) ( $b['priority'] ?? 50 );
			}
		);

		return array_map( array( __CLASS__, 'sanitize_notice_export' ), $visible );
	}

	/**
	 * Sanitize a notice for JSON / React.
	 *
	 * @param array<string, mixed> $notice Raw notice.
	 * @return array<string, mixed>
	 */
	public static function sanitize_notice_export( $notice ) {
		$buttons = array();
		foreach ( $notice['buttons'] ?? array() as $btn ) {
			$sanitized = WPEXT_Dealpulse_Security::sanitize_notice_button( $btn );
			if ( ! empty( $sanitized ) ) {
				$buttons[] = $sanitized;
			}
		}

		$image  = isset( $notice['image'] ) ? esc_url_raw( $notice['image'] ) : '';
		$layout = isset( $notice['layout'] ) ? sanitize_key( $notice['layout'] ) : '';
		if ( '' === $layout ) {
			$layout = $image ? 'hero' : 'alert';
		}

		$id = sanitize_key( $notice['id'] ?? '' );

		return array(
			'id'             => $id,
			'type'           => sanitize_key( $notice['type'] ?? 'info' ),
			'layout'         => in_array( $layout, array( 'hero', 'alert' ), true ) ? $layout : 'alert',
			'group'          => sanitize_key( $notice['group'] ?? 'default' ),
			'priority'       => (int) ( $notice['priority'] ?? 50 ),
			'title'          => isset( $notice['title'] ) ? WPEXT_Dealpulse_Security::sanitize_text_for_js( $notice['title'] ) : '',
			'lead_text'      => isset( $notice['lead_text'] ) ? WPEXT_Dealpulse_Security::sanitize_text_for_js( $notice['lead_text'] ) : '',
			'message'        => isset( $notice['message'] ) ? WPEXT_Dealpulse_Security::sanitize_text_for_js( $notice['message'] ) : '',
			'image'          => $image,
			'dismissible'    => ! empty( $notice['dismissible'] ),
			'dismiss_key'    => sanitize_key( $notice['dismiss_key'] ?? ( 'notice_' . $id ) ),
			'buttons'        => $buttons,
			'blocks_editing' => ! empty( $notice['blocks_editing'] ),
		);
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $notice Notice definition.
	 * @return bool
	 */
	private static function is_notice_visible( $notice ) {
		if ( ! isset( $notice['visible'] ) ) {
			return true;
		}
		if ( is_bool( $notice['visible'] ) ) {
			return $notice['visible'];
		}
		if ( is_callable( $notice['visible'] ) ) {
			return (bool) call_user_func( $notice['visible'], $notice );
		}
		return (bool) $notice['visible'];
	}

	/**
	 * Summary.
	 * @return array<int, array<string, mixed>>
	 */
	public static function export_for_admin() {
		return self::get_notices();
	}
}
