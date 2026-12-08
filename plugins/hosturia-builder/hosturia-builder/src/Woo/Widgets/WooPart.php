<?php
/**
 * A widget that prints a piece of WooCommerce output.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Woo\Widgets;

use Hosturia\Builder\Rendering\HtmlAttributes;
use Hosturia\Builder\Rendering\RenderContext;
use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\CommonControls;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * Cart, checkout, product tabs, related products...: WooCommerce's own
 * output, wrapped in a builder element so it can be placed and spaced like
 * any widget. WooCommerce's templates and hooks run unchanged, so payment
 * gateways, extensions and structured data keep working.
 *
 * One class, many widgets: each instance gets a name, a title and the
 * callback that prints its part.
 */
final class WooPart extends AbstractWidget {

	/**
	 * Constructor.
	 *
	 * @param string   $name        Widget name.
	 * @param string   $title       Translated title.
	 * @param string   $icon        Icon name.
	 * @param string[] $keywords    Search keywords.
	 * @param \Closure $output      fn( array $settings ): void — prints the part.
	 * @param bool     $preview     Show the real output in the editor (false: a placeholder, for cart and checkout).
	 * @param string   $script      Scripts the part needs (see WidgetInterface::get_script()).
	 * @param array    $options     Extra select control: [ id, label, options, default ] or [].
	 * @param bool     $product     Add a "Product ID" field (empty: the current product).
	 */
	public function __construct(
		private readonly string $name,
		private readonly string $title,
		private readonly string $icon,
		private readonly array $keywords,
		private readonly \Closure $output,
		private readonly bool $preview = true,
		private readonly string $script = '',
		private readonly array $options = array(),
		private readonly bool $product = false
	) {}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return $this->name;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return $this->title;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return $this->icon;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'woocommerce';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return $this->keywords;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_script(): string {
		return $this->script;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_dynamic(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_data_source(): string {
		return $this->preview ? 'preview' : '';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		if ( $this->product ) {
			$c->tab( 'content' )
				->section( 'product', __( 'Product', 'hosturia-builder' ) )
				->control(
					'product',
					'number',
					__( 'Product ID (empty: the current product)', 'hosturia-builder' ),
					array(
						'min'     => 1,
						'dynamic' => false,
					)
				);
		}

		if ( array() !== $this->options ) {
			$c->tab( 'content' )
				->section( 'content', __( 'Content', 'hosturia-builder' ) )
				->control(
					(string) $this->options[0],
					'select',
					(string) $this->options[1],
					array(
						'options' => (array) $this->options[2],
						'default' => (string) $this->options[3],
					)
				);
		}

		$c->tab( 'style' )->section( 'style', __( 'Text', 'hosturia-builder' ) );
		CommonControls::alignment( $c );
		$c->control(
			'color',
			'color',
			__( 'Text color', 'hosturia-builder' ),
			array( 'classes' => 'text-{value}' )
		);
	}

	/**
	 * Editor template: the server's output, or a placeholder box.
	 */
	public function get_template(): string {
		return '<div {{@attrs}}>{{#if html}}{{ html | html }}{{else}}<div class="tw:rounded-lg tw:border tw:border-dashed tw:border-muted tw:p-6 tw:text-center tw:text-muted">'
			. esc_html( $this->title ) . '</div>{{/if}}</div>';
	}

	/**
	 * Editor preview: the real output for the previewed content.
	 *
	 * @param array<string, mixed> $data Settings.
	 * @return array<string, mixed>
	 */
	protected function prepare_data( array $data ): array {
		if ( $this->preview ) {
			$data['html'] = $this->capture( $data );
		}

		return $data;
	}

	/**
	 * The part on the page.
	 *
	 * @param array<string, mixed>  $data       Settings.
	 * @param array<string, string> $attributes Root attributes.
	 * @param string                $children   Child HTML.
	 * @param RenderContext         $context    Render context.
	 * @param array<string, string> $targets    Inner element classes.
	 */
	public function render( array $data, array $attributes, string $children, RenderContext $context, array $targets = array() ): string {
		$html = $this->capture( $data );

		return '' === trim( $html ) ? '' : '<div ' . HtmlAttributes::build( $attributes ) . '>' . $html . '</div>';
	}

	/**
	 * Run the callback and collect its HTML ('' without WooCommerce): what it
	 * returns as a string, or what WooCommerce's template functions print.
	 * The page HTML is later printed through wp_kses() with the allow-list.
	 *
	 * @param array<string, mixed> $data Settings.
	 */
	private function capture( array $data ): string {
		if ( ! function_exists( 'WC' ) ) {
			return '';
		}

		ob_start();
		try {
			$returned = ( $this->output )( $data );
		} finally {
			$html = (string) ob_get_clean();
		}

		return $html . ( is_string( $returned ?? null ) ? $returned : '' );
	}
}
