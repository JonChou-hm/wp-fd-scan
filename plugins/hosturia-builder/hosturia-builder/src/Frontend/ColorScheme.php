<?php
/**
 * Color scheme of the page.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Frontend;

use Hosturia\Builder\Rendering\StyleOutput;
use Hosturia\Builder\Styling\StyleTokens;

defined( 'ABSPATH' ) || exit;

/**
 * Marks the <html> element with the site's fixed scheme: "light" when dark
 * mode is off (so a dark device never switches the page), "dark" when it
 * is always on. In "auto" mode there is no mark: the visitor's device
 * decides, until the Dark mode toggle widget stores a choice.
 */
final class ColorScheme {

	/**
	 * Constructor.
	 *
	 * @param StyleTokens $tokens Design tokens (they know the mode).
	 * @param StyleOutput $styles Page styles.
	 */
	public function __construct(
		private readonly StyleTokens $tokens,
		private readonly StyleOutput $styles
	) {}

	/**
	 * Register the hooks.
	 */
	public function register(): void {
		add_filter( 'language_attributes', array( $this, 'attribute' ) );
		add_action( 'wp', array( $this, 'colors_everywhere' ) );
	}

	/**
	 * With dark mode on, the site colors are printed on every page (not only
	 * builder pages), so the theme and plugins that use them switch too.
	 */
	public function colors_everywhere(): void {
		if ( 'off' !== $this->tokens->mode() ) {
			$this->styles->add( null );
		}
	}

	/**
	 * Add data-hb-scheme to the <html> attributes.
	 *
	 * @param string $output Attributes.
	 */
	public function attribute( string $output ): string {
		$scheme = match ( $this->tokens->mode() ) {
			'always' => 'dark',
			'auto'   => '',
			default  => 'light',
		};

		return '' === $scheme ? $output : $output . ' data-hb-scheme="' . esc_attr( $scheme ) . '"';
	}
}
