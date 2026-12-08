<?php
defined( 'ABSPATH' ) || exit;

/**
 * Lucide icon helper.
 * Outputs <i data-lucide="name"> tags — lucide.createIcons() replaces them with SVG at runtime.
 */
class OF4301_Icons {

	/**
	 * Lucide icon name map (our alias => lucide icon name).
	 */
	private static array $map = [
		'dashboard'      => 'layout-dashboard',
		'logs'           => 'file-text',
		'redirects'      => 'shuffle',
		'settings'       => 'settings',
		'search-console' => 'search',
		'logo'           => 'rotate-cw',
		'active'         => 'check-circle',
		'woocommerce'    => 'shopping-cart',
		'mail'           => 'mail',
		'shield-off'     => 'shield-off',
		'alert'          => 'alert-triangle',
		'chart'          => 'bar-chart-2',
		'plus'           => 'plus',
		'download'       => 'download',
		'trash'          => 'trash-2',
		'edit'           => 'pencil',
		'close'          => 'x',
		'refresh'        => 'refresh-cw',
		'import'         => 'upload',
		'external'       => 'external-link',
		'link'           => 'link',
		'check'          => 'check',
		'info'           => 'info',
		'google'         => 'globe',
		'key'            => 'key',
		'disconnect'     => 'unlink',
		'rebuild'        => 'database',
		'sort'           => 'grip-vertical',
		'export'         => 'file-down',
		'filter'         => 'filter',
		'eye'            => 'eye',
		'eye-off'        => 'eye-off',
		'calendar'       => 'calendar',
		'clock'          => 'clock',
		'bulb'           => 'lightbulb',
	];

	public static function get( string $name, int $size = 16, string $class = '' ): string {
		$lucide_name = self::$map[ $name ] ?? $name;
		$classes     = 'of4301-icon' . ( $class ? ' ' . esc_attr( $class ) : '' );
		return sprintf(
			'<i data-lucide="%s" class="%s" style="width:%dpx;height:%dpx;" aria-hidden="true"></i>',
			esc_attr( $lucide_name ),
			esc_attr( $classes ),
			$size,
			$size
		);
	}

	/**
	 * Echo the icon tag, safely escaped via wp_kses.
	 */
	public static function render( string $name, int $size = 16, string $class = '' ): void {
		echo wp_kses( self::get( $name, $size, $class ), [
			'i' => [
				'data-lucide'  => true,
				'class'        => true,
				'style'        => true,
				'aria-hidden'  => true,
			],
		] );
	}
}
