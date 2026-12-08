<?php
/**
 * Settings, history and the write guard.
 *
 * The plugin's only stored data is one option. It is written only from the plugin's wp-admin screen
 * by someone who manages the site (or by WP-CLI). Any other write, for example from a front-end page,
 * an AJAX call or a visitor, is refused, even when the code that asks is a bug.
 *
 * @package Tajmeel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
class Tajmeel_Settings {

	/** Option name. */
	const OPTION = 'tajmeel_settings';

	/** Looks kept in the history. */
	const HISTORY = 5;

	/**
	 * True only while this class writes.
	 *
	 * @var bool
	 */
	private static $writing = false;

	/**
	 * Writes refused during this request (tests).
	 *
	 * @var int
	 */
	public static $refused = 0;

	/** Hooks. */
	public static function init() {
		add_filter( 'pre_update_option_' . self::OPTION, array( __CLASS__, 'guard' ), 1, 2 );
	}

	/** Settings of the 1.0.0 test build (old working name). Copied once, never deleted. */
	const OLD_OPTION = 'wcld_settings';

	/**
	 * Activation: store the defaults (nothing is shown until the admin picks a design).
	 * If the 1.0.0 test build (old working name) left a chosen look, copy it once so the site keeps its look.
	 */
	public static function activate() {
		if ( false !== get_option( self::OPTION, false ) ) {
			return;
		}
		$old = get_option( self::OLD_OPTION, false );
		$new = is_array( $old ) ? self::clean( $old ) : self::defaults();
		add_option( self::OPTION, $new, '', true );
	}

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'design'              => '',
			'tone'                => 'pack',
			'history'             => array(),
			'delete_on_uninstall' => false,
			'changed'             => 0,
		);
	}

	/**
	 * Current settings, cleaned.
	 *
	 * @return array
	 */
	public static function get() {
		$s = get_option( self::OPTION, array() );
		return self::clean( is_array( $s ) ? $s : array() );
	}

	/**
	 * Clean a settings array.
	 *
	 * @param array $s Raw.
	 * @return array
	 */
	public static function clean( array $s ) {
		$d   = self::defaults();
		$out = array(
			'design'              => isset( $s['design'] ) ? sanitize_key( $s['design'] ) : $d['design'],
			'tone'                => isset( $s['tone'] ) && in_array( $s['tone'], array( 'pack', 'light', 'dark' ), true ) ? $s['tone'] : $d['tone'],
			'history'             => array(),
			'delete_on_uninstall' => ! empty( $s['delete_on_uninstall'] ),
			'changed'             => isset( $s['changed'] ) ? absint( $s['changed'] ) : 0,
		);
		if ( isset( $s['history'] ) && is_array( $s['history'] ) ) {
			foreach ( array_slice( $s['history'], 0, self::HISTORY ) as $h ) {
				if ( is_array( $h ) ) {
					$out['history'][] = array(
						'design' => isset( $h['design'] ) ? sanitize_key( $h['design'] ) : '',
						'tone'   => isset( $h['tone'] ) && in_array( $h['tone'], array( 'pack', 'light', 'dark' ), true ) ? $h['tone'] : 'pack',
						'time'   => isset( $h['time'] ) ? absint( $h['time'] ) : 0,
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Whether this request may write the site's look.
	 *
	 * @return bool
	 */
	public static function may_write() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return true;
		}
		return is_admin() && ! wp_doing_ajax() && is_user_logged_in() && current_user_can( 'manage_options' );
	}

	/**
	 * Guard on every write of the option.
	 *
	 * @param mixed $value     New value.
	 * @param mixed $old_value Old value.
	 * @return mixed
	 */
	public static function guard( $value, $old_value ) {
		if ( self::$writing && self::may_write() ) {
			return $value;
		}
		++self::$refused;
		return $old_value; // Same value: WordPress then writes nothing.
	}

	/**
	 * Save (only from this class).
	 *
	 * @param array $s Settings.
	 * @return bool
	 */
	private static function write( array $s ) {
		if ( ! self::may_write() ) {
			++self::$refused;
			return false;
		}
		self::$writing = true;
		$s['changed']  = time();
		$ok            = update_option( self::OPTION, self::clean( $s ), true );
		self::$writing = false;
		return $ok;
	}

	/**
	 * Use a design (or '' for the site's own look).
	 *
	 * @param string $design Slug or ''.
	 * @param string $tone   pack|light|dark.
	 * @return bool
	 */
	public static function apply( $design, $tone ) {
		$s = self::get();
		if ( $s['design'] === $design && $s['tone'] === $tone ) {
			return true;
		}
		array_unshift(
			$s['history'],
			array(
				'design' => $s['design'],
				'tone'   => $s['tone'],
				'time'   => time(),
			)
		);
		$s['history'] = array_slice( $s['history'], 0, self::HISTORY );
		$s['design']  = $design;
		$s['tone']    = $tone;
		return self::write( $s );
	}

	/**
	 * Go back one step in the history.
	 *
	 * @return bool
	 */
	public static function undo() {
		$s = self::get();
		if ( ! $s['history'] ) {
			return false;
		}
		$prev        = array_shift( $s['history'] );
		$s['design'] = $prev['design'];
		$s['tone']   = $prev['tone'];
		return self::write( $s );
	}

	/**
	 * Keep or delete the settings when the plugin is deleted.
	 *
	 * @param bool $delete Delete.
	 * @return bool
	 */
	public static function set_delete_on_uninstall( $delete ) {
		$s                        = self::get();
		$s['delete_on_uninstall'] = (bool) $delete;
		return self::write( $s );
	}
}
