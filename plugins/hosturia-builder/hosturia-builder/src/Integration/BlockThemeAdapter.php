<?php
/**
 * Headers and footers for block themes (Twenty Twenty-Five, ...).
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Integration;

use Hosturia\Builder\Rendering\AllowedHtml;
use Hosturia\Builder\Contracts\ThemeAdapterInterface;
use Hosturia\Builder\ThemeBuilder\LocationRenderer;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces the output of the theme's header and footer template parts.
 * When the builder has nothing for a location, the part renders unchanged.
 */
final class BlockThemeAdapter implements ThemeAdapterInterface {

	/**
	 * Constructor.
	 *
	 * @param LocationRenderer $locations Location renderer.
	 */
	public function __construct( private readonly LocationRenderer $locations ) {}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'block';
	}

	/**
	 * {@inheritDoc}
	 */
	public function supports_current_theme(): bool {
		return wp_is_block_theme();
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_filter( 'render_block_core/template-part', array( $this, 'filter_part' ), 10, 2 );
	}

	/**
	 * Swap a header or footer template part.
	 *
	 * @param string|null          $content Rendered part.
	 * @param array<string, mixed> $block   Parsed block.
	 */
	public function filter_part( $content, $block ): string {
		$content = (string) $content;
		$block   = (array) $block;
		$location = $this->location( (array) ( $block['attrs'] ?? array() ) );
		if ( '' === $location ) {
			return $content;
		}

		$html = $this->locations->html( $location );

		return null === $html ? $content : wp_kses( $html, AllowedHtml::tags() );
	}

	/**
	 * Location of a template part from its area, tag or slug.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 */
	private function location( array $attrs ): string {
		foreach ( array( 'header', 'footer' ) as $location ) {
			if ( ( $attrs['area'] ?? '' ) === $location || ( $attrs['tagName'] ?? '' ) === $location || str_starts_with( (string) ( $attrs['slug'] ?? '' ), $location ) ) {
				return $location;
			}
		}

		return '';
	}
}
