<?php
/**
 * Checks PHP / WordPress versions, PHP extensions and required plugins.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Framework;

defined( 'ABSPATH' ) || exit;

final class Requirements {

	/** @var string[]|null */
	private ?array $errors = null;

	/**
	 * @param array{php?: string, wp?: string, extensions?: string[], plugins?: array<string, string>} $requirements
	 *        "plugins" maps a display name to a plugin basename, e.g. [ 'WooCommerce' => 'woocommerce/woocommerce.php' ].
	 */
	public function __construct(
		private string $name,
		private array $requirements
	) {}

	public function met(): bool {
		return array() === $this->errors();
	}

	/** @return string[] */
	public function errors(): array {
		if ( null !== $this->errors ) {
			return $this->errors;
		}

		$errors = array();
		$req    = $this->requirements;

		if ( ! empty( $req['php'] ) && version_compare( PHP_VERSION, $req['php'], '<' ) ) {
			/* translators: 1: plugin name, 2: version */
			$errors[] = sprintf( __( '%1$s requires PHP %2$s or newer.', 'flowvia-auto-print-packing-slips' ), $this->name, $req['php'] );
		}

		if ( ! empty( $req['wp'] ) && version_compare( get_bloginfo( 'version' ), $req['wp'], '<' ) ) {
			/* translators: 1: plugin name, 2: version */
			$errors[] = sprintf( __( '%1$s requires WordPress %2$s or newer.', 'flowvia-auto-print-packing-slips' ), $this->name, $req['wp'] );
		}

		foreach ( $req['extensions'] ?? array() as $extension ) {
			if ( ! extension_loaded( $extension ) ) {
				/* translators: 1: plugin name, 2: PHP extension */
				$errors[] = sprintf( __( '%1$s requires the PHP extension "%2$s".', 'flowvia-auto-print-packing-slips' ), $this->name, $extension );
			}
		}

		foreach ( $req['plugins'] ?? array() as $label => $basename ) {
			if ( ! $this->is_plugin_active( $basename ) ) {
				/* translators: 1: plugin name, 2: required plugin name */
				$errors[] = sprintf( __( '%1$s requires %2$s to be installed and active.', 'flowvia-auto-print-packing-slips' ), $this->name, $label );
			}
		}

		$this->errors = $errors;
		return $errors;
	}

	public function show_admin_notice(): void {
		add_action(
			'admin_notices',
			function (): void {
				foreach ( $this->errors() as $error ) {
					printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $error ) );
				}
			}
		);
	}

	private function is_plugin_active( string $basename ): bool {
		$active = (array) get_option( 'active_plugins', array() );
		if ( in_array( $basename, $active, true ) ) {
			return true;
		}
		if ( is_multisite() ) {
			return isset( get_site_option( 'active_sitewide_plugins', array() )[ $basename ] );
		}
		return false;
	}
}
