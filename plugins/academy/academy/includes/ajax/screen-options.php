<?php
/**
 * Per-user "Screen Options" for Academy admin list screens.
 *
 * Every list screen's preferences (column visibility/order, items per page)
 * live in ONE user-meta entry:
 *
 *   academy_screen_options => array( 'v' => 1, 'screens' => array( '<screen>' => array(...) ) )
 *
 * It is localized into `AcademyGlobal.screen_options` on Academy admin pages
 * (see ScriptsBase::get_backend_scripts_data()) so the React app has it on
 * first paint; changes are saved back with a small debounced AJAX call.
 */

namespace Academy\Ajax;

use Academy\Classes\AbstractAjaxHandler;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ScreenOptions extends AbstractAjaxHandler {

	const META_KEY = 'academy_screen_options';

	const MAX_PER_PAGE = 200;

	public function __construct() {
		// `read`: a user only ever reads/writes their OWN preferences; the
		// academy_nonce (only localized on Academy screens) gates the request.
		$this->actions = array(
			'save_screen_options'  => array(
				'capability' => 'read',
				'callback'   => array( $this, 'save' ),
				'payload'    => array(
					'screen'  => 'key',
					'options' => 'json_string',
				),
			),
			'reset_screen_options' => array(
				'capability' => 'read',
				'callback'   => array( $this, 'reset' ),
				'payload'    => array(
					'screen' => 'key',
				),
			),
		);
	}

	/**
	 * The current (or given) user's preferences, always normalised to
	 * `array( 'v' => 1, 'screens' => array(...) )`.
	 *
	 * @param int|null $user_id User ID. Defaults to the current user.
	 * @return array
	 */
	public static function get_all( $user_id = null ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		$data    = $user_id ? get_user_meta( $user_id, self::META_KEY, true ) : array();
		$screens = is_array( $data ) && isset( $data['screens'] ) && is_array( $data['screens'] ) ? $data['screens'] : array();

		return array(
			'v'       => 1,
			// An empty PHP array would JSON-encode as `[]`; the client needs a map.
			'screens' => empty( $screens ) ? new \stdClass() : $screens,
		);
	}

	public function save( $payload ) {
		$screen  = isset( $payload['screen'] ) ? sanitize_key( $payload['screen'] ) : '';
		$options = isset( $payload['options'] ) && is_string( $payload['options'] ) ? json_decode( $payload['options'], true ) : null;

		if ( '' === $screen || ! is_array( $options ) ) {
			wp_send_json_error( __( 'Invalid screen options.', 'academy' ), 400 );
		}

		$all                = self::get_all();
		$screens            = (array) $all['screens'];
		$screens[ $screen ] = self::sanitize_screen( $options );
		$all['screens']     = $screens;
		update_user_meta( get_current_user_id(), self::META_KEY, $all );

		wp_send_json_success( array( 'screen_options' => self::get_all() ) );
	}

	public function reset( $payload ) {
		$screen  = isset( $payload['screen'] ) ? sanitize_key( $payload['screen'] ) : '';
		$all     = self::get_all();
		$screens = (array) $all['screens'];

		if ( '' !== $screen && isset( $screens[ $screen ] ) ) {
			unset( $screens[ $screen ] );
			$all['screens'] = $screens;
			update_user_meta( get_current_user_id(), self::META_KEY, $all );
		}

		wp_send_json_success( array( 'screen_options' => self::get_all() ) );
	}

	/**
	 * Whitelist and clamp one screen's options.
	 *
	 * @param array $options Raw decoded options.
	 * @return array
	 */
	protected static function sanitize_screen( array $options ) {
		$out = array();

		if ( isset( $options['per_page'] ) ) {
			$out['per_page'] = max( 1, min( self::MAX_PER_PAGE, (int) $options['per_page'] ) );
		}

		if ( isset( $options['columns'] ) && is_array( $options['columns'] ) ) {
			$columns = array();
			foreach ( $options['columns'] as $index => $column ) {
				if ( ! is_array( $column ) || empty( $column['id'] ) ) {
					continue;
				}
				$columns[] = array(
					'id'      => sanitize_key( (string) $column['id'] ),
					'visible' => ! empty( $column['visible'] ),
					'order'   => isset( $column['order'] ) ? (int) $column['order'] : (int) $index,
				);
			}
			$out['columns'] = $columns;
		}

		return $out;
	}
}
