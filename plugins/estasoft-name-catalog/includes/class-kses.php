<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The HTML this plugin is allowed to print, as a wp_kses() allow-list.
 *
 * The plugin's own renderers (the name grid, cards and table, and the breadcrumb trail)
 * escape every value as they build their markup. Templates and shortcodes still pass the
 * finished string through wp_kses() with this list at the moment they print it - escaping
 * late - so what reaches the page is limited to exactly these tags and attributes, whatever
 * a future change puts into the string.
 */
class WPNED_Kses {

	/**
	 * Tag => allowed attributes for everything the renderers emit. Nothing here can run script:
	 * no event handlers, no script/iframe/form elements, and href goes through kses's protocol check.
	 *
	 * @return array<string,array<string,bool>>
	 */
	public static function allowed_html() {
		$common = array(
			'class'       => true,
			'dir'         => true,
			'aria-hidden' => true,
		);

		return array(
			'div'     => $common + array(
				'data-cols' => true,
				'style'     => true,
			),
			'a'       => $common + array(
				'href' => true,
			),
			'span'    => $common,
			'button'  => $common + array(
				'type'              => true,
				'aria-pressed'      => true,
				'data-id'           => true,
				'data-label-add'    => true,
				'data-label-remove' => true,
			),
			'nav'     => $common + array(
				'aria-label' => true,
			),
			'table'   => $common,
			'caption' => $common,
			'thead'   => $common,
			'tbody'   => $common,
			'tr'      => $common,
			'th'      => $common + array(
				'scope' => true,
			),
			'td'      => $common + array(
				'data-label' => true,
			),
		);
	}
}
