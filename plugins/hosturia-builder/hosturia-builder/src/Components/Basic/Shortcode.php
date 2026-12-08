<?php
/**
 * Shortcode widget.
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
 * Runs a WordPress shortcode from any plugin (forms, sliders, ...). It runs on
 * the page; the editor shows the shortcode as a placeholder.
 */
final class Shortcode extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'shortcode';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Shortcode', 'hosturia-builder' );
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
	 */
	public function get_keywords(): array {
		return array( 'shortcode', 'plugin', 'embed' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'content', __( 'Shortcode', 'hosturia-builder' ) )
			->control(
				'shortcode',
				'text',
				__( 'Shortcode', 'hosturia-builder' ),
				array( 'placeholder' => '[contact-form-7 id="1"]' )
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<div {{@attrs}}><div class="tw:rounded-lg tw:border tw:border-dashed tw:border-muted tw:p-4 tw:text-center tw:font-mono tw:text-sm tw:text-muted" dir="ltr">{{#if shortcode}}{{ shortcode }}{{else}}[shortcode]{{/if}}</div></div>';
	}

	/**
	 * Run the shortcode. Output comes from the plugin that owns the shortcode.
	 *
	 * @param array<string, mixed>  $data       Settings.
	 * @param array<string, string> $attributes Root attributes.
	 * @param string                $children   Child HTML.
	 * @param RenderContext         $context    Render context.
	 * @param array<string, string> $targets    Inner element classes.
	 */
	public function render( array $data, array $attributes, string $children, RenderContext $context, array $targets = array() ): string {
		$shortcode = trim( (string) ( $data['shortcode'] ?? '' ) );
		if ( '' === $shortcode ) {
			return '';
		}

		return '<div ' . HtmlAttributes::build( $attributes ) . '>' . do_shortcode( $shortcode ) . '</div>';
	}
}
