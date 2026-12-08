<?php
/**
 * Custom HTML widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Basic;

use Hosturia\Builder\Rendering\HtmlAttributes;
use Hosturia\Builder\Rendering\RenderContext;
use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * Custom HTML, filtered like post content (wp_kses_post) when saved and
 * when shown, for every user: no scripts, event handlers or javascript:
 * links. The editor preview is sanitized too.
 */
final class CustomHtml extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'html';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Custom HTML', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'code';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'advanced';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'code', __( 'HTML', 'hosturia-builder' ) )
			->control( 'code', 'html', __( 'HTML', 'hosturia-builder' ), array( 'default' => '<p>Hello</p>' ) );
	}

	/**
	 * Editor preview (sanitized).
	 */
	public function get_template(): string {
		return '<div {{@attrs}}>{{ code | html }}</div>';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed>  $data       Settings.
	 * @param array<string, string> $attributes Root attributes.
	 * @param string                $children   Child HTML.
	 * @param RenderContext         $context    Render context.
	 * @param array<string, string> $targets    Inner element classes.
	 */
	public function render( array $data, array $attributes, string $children, RenderContext $context, array $targets = array() ): string {
		// Filtered on save (ControlSanitizer::html) and again here, so HTML saved by an older version cannot run scripts either.
		return '<div ' . HtmlAttributes::build( $attributes ) . '>' . wp_kses_post( (string) ( $data['code'] ?? '' ) ) . '</div>';
	}
}
