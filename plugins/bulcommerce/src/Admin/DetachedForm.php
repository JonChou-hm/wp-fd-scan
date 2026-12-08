<?php
/**
 * A small form inside a box of the order screen. The boxes sit inside WooCommerce's own
 * order form, and a browser ignores a form inside another form: its fields would be sent
 * with the order when it is saved. So the form element itself is printed at the end of the
 * page, and the fields in the box point to it with the form attribute.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

final class DetachedForm {

	/** @var array<string,string> form id => method */
	private static array $forms = array();

	private static bool $hooked = false;

	/**
	 * Hidden fields for a form sent to admin-post.php, and the form printed at the end of the page.
	 *
	 * @param array<string,string|int> $hidden action and other fixed values
	 */
	public static function open( string $id, array $hidden, string $method = 'get' ): string {
		self::$forms[ $id ] = 'post' === $method ? 'post' : 'get';
		if ( ! self::$hooked ) {
			self::$hooked = true;
			add_action( 'admin_footer', array( self::class, 'print_forms' ) );
		}
		$html = '';
		foreach ( $hidden as $name => $value ) {
			$html .= '<input type="hidden" form="' . esc_attr( $id ) . '" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		return $html;
	}

	/** The attribute that ties a field or button in the box to its form. */
	public static function attr( string $id ): string {
		return ' form="' . esc_attr( $id ) . '"';
	}

	public static function print_forms(): void {
		foreach ( self::$forms as $id => $method ) {
			echo '<form id="' . esc_attr( $id ) . '" method="' . esc_attr( $method ) . '" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" hidden></form>';
		}
		self::$forms = array();
	}
}
