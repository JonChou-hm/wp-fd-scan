<?php
/**
 * Admin notices, including "flash" notices that survive a redirect (stored per user).
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Framework\Admin;

defined( 'ABSPATH' ) || exit;

final class Notices {

	/** @var array<int, array{type: string, message: string}> */
	private array $now = array();

	public function __construct( private string $prefix ) {}

	public function listen(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
	}

	/** Show on the current request. Types: success, info, warning, error. */
	public function add( string $message, string $type = 'success' ): void {
		$this->now[] = array(
			'type'    => $type,
			'message' => $message,
		);
	}

	/** Show on the next admin page load (use before wp_safe_redirect). */
	public function flash( string $message, string $type = 'success' ): void {
		$key     = $this->key();
		$queue   = get_transient( $key ) ?: array();
		$queue[] = array(
			'type'    => $type,
			'message' => $message,
		);
		set_transient( $key, $queue, 5 * MINUTE_IN_SECONDS );
	}

	public function render(): void {
		$notices = $this->now;
		$flashed = get_transient( $this->key() );
		if ( $flashed ) {
			delete_transient( $this->key() );
			$notices = array_merge( $notices, $flashed );
		}

		foreach ( $notices as $notice ) {
			printf(
				'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
				esc_attr( $notice['type'] ),
				wp_kses_post( $notice['message'] )
			);
		}
	}

	private function key(): string {
		return $this->prefix . '_notices_' . get_current_user_id();
	}
}
