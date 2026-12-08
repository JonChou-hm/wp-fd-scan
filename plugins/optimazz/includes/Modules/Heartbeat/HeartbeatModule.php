<?php
/**
 * Heartbeat control module.
 *
 * The WordPress Heartbeat API polls admin-ajax.php on a timer, which adds load.
 * This reduces its frequency or disables it per context (backend, post editor,
 * front-end).
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Heartbeat;

use Optimazz\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

class HeartbeatModule extends AbstractModule {

	public function id() {
		return 'heartbeat';
	}

	public function name() {
		return __( 'Heartbeat', 'optimazz' );
	}

	/**
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'maybe_disable' ), 11 );
		add_filter( 'heartbeat_settings', array( $this, 'maybe_reduce' ) );
	}

	/**
	 * Behavior ('default'|'reduce'|'disable') for the current request context.
	 *
	 * @return string
	 */
	private function behavior_for_context() {
		if ( ! is_admin() ) {
			return (string) $this->option( 'frontend', 'default' );
		}
		$pagenow = isset( $GLOBALS['pagenow'] ) ? $GLOBALS['pagenow'] : '';
		if ( in_array( $pagenow, array( 'post.php', 'post-new.php' ), true ) ) {
			return (string) $this->option( 'editor', 'default' );
		}
		return (string) $this->option( 'backend', 'default' );
	}

	/**
	 * Fully disable Heartbeat when the context calls for it.
	 *
	 * @return void
	 */
	public function maybe_disable() {
		if ( 'disable' === $this->behavior_for_context() ) {
			wp_deregister_script( 'heartbeat' );
		}
	}

	/**
	 * Slow the Heartbeat interval when the context calls for it.
	 *
	 * @param array $settings Heartbeat settings.
	 * @return array
	 */
	public function maybe_reduce( $settings ) {
		if ( 'reduce' === $this->behavior_for_context() ) {
			$settings['interval'] = 120; // seconds (WP clamps to 15–120).
		}
		return $settings;
	}
}
