<?php
/**
 * PHP template renderer for files in views/. Templates must escape their own output.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Framework;

defined( 'ABSPATH' ) || exit;

final class View {

	public function __construct( private string $directory ) {}

	/**
	 * @param string               $template Relative path without .php, e.g. "admin/settings".
	 * @param array<string, mixed> $data     Variables made available to the template.
	 */
	public function render( string $template, array $data = array() ): string {
		ob_start();
		$this->display( $template, $data );
		return (string) ob_get_clean();
	}

	/**
	 * Outputs the template directly; every value is escaped inside the template, where it is printed.
	 *
	 * @param array<string, mixed> $data
	 */
	public function display( string $template, array $data = array() ): void {
		$file = trailingslashit( $this->directory ) . $template . '.php';
		if ( ! is_readable( $file ) ) {
			throw new \RuntimeException( sprintf( 'View "%s" not found.', esc_html( $template ) ) );
		}

		( static function ( string $__file, array $__data ): void {
			extract( $__data, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract
			require $__file;
		} )( $file, $data );
	}
}
