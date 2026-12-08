<?php
/**
 * Custom Code behavior.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\CustomCode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Outputs the saved CSS/JS, if any, once the feature is enabled.
 */
final class Feature {

	private const TAB = 'custom_code';

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public function register(): void {

		if ( ! $this->enabled() ) {
			return;
		}

		add_action( 'wp_head', array( $this, 'print_frontend_css' ) );
		add_action( 'wp_footer', array( $this, 'print_frontend_js' ) );
		add_action( 'admin_head', array( $this, 'print_admin_css' ) );
	}

	/**
	 * Print the saved frontend CSS.
	 *
	 * @return void
	 */
	public function print_frontend_css(): void {

		$css = $this->value( 'frontend_css' );

		if ( '' === trim( $css ) ) {
			return;
		}

		echo "<style id=\"aiou-custom-css\">\n" . wp_strip_all_tags( $css ) . "\n</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- admin-authored CSS; tags stripped (as core does for "Additional CSS") so it can't close the <style> tag.
	}

	/**
	 * Print the saved frontend JS.
	 *
	 * @return void
	 */
	public function print_frontend_js(): void {

		$js = $this->value( 'frontend_js' );

		if ( '' === trim( $js ) ) {
			return;
		}

		echo "<script id=\"aiou-custom-js\">\n" . str_ireplace( '</script', '<\/script', $js ) . "\n</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- admin-authored JS; "</script" escaped so it can't close the tag early.
	}

	/**
	 * Print the saved admin-area CSS.
	 *
	 * @return void
	 */
	public function print_admin_css(): void {

		$css = $this->value( 'admin_css' );

		if ( '' === trim( $css ) ) {
			return;
		}

		echo "<style id=\"aiou-custom-admin-css\">\n" . wp_strip_all_tags( $css ) . "\n</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- admin-authored CSS; tags stripped, as above.
	}

	/**
	 * Whether the feature is enabled.
	 *
	 * @return bool
	 */
	private function enabled(): bool {
		return (bool) aiou()->settings()->get_value( self::TAB, 'code', 'enabled', 0 );
	}

	/**
	 * A saved field's value.
	 *
	 * @param string $field_id Field id.
	 * @return string
	 */
	private function value( string $field_id ): string {
		return (string) aiou()->settings()->get_value( self::TAB, 'code', $field_id, '' );
	}
}
