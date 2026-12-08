<?php
/**
 * Mini cart widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Woo\Widgets;

use Hosturia\Builder\Icons\IconLibrary;
use Hosturia\Builder\Rendering\HtmlAttributes;
use Hosturia\Builder\Rendering\RenderContext;
use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * A cart icon with the item count (and total), for headers. Clicking it
 * opens WooCommerce's mini cart in a popover (no JavaScript of ours).
 * WooCommerce's cart fragments keep the count, total and list up to date
 * after AJAX add to cart, also on cached pages.
 */
final class MiniCart extends AbstractWidget {

	public const COUNT_CLASS = 'hb-mini-cart__count';
	public const TOTAL_CLASS = 'hb-mini-cart__total';

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'mini-cart';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Mini cart', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'shopping-cart';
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
		return array( 'cart', 'basket', 'header', 'woocommerce' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_script(): string {
		return 'wp:wc-cart-fragments';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_dynamic(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'content', __( 'Mini cart', 'hosturia-builder' ) )
			->control( 'show_total', 'toggle', __( 'Show the cart total', 'hosturia-builder' ), array( 'default' => true ) );

		$c->tab( 'style' )
			->section( 'style', __( 'Style', 'hosturia-builder' ) )
			->control(
				'color',
				'color',
				__( 'Icon color', 'hosturia-builder' ),
				array(
					'default' => 'text',
					'classes' => 'text-{value}',
					'target'  => 'toggle',
				)
			)
			->control(
				'badge',
				'color',
				__( 'Count color', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'classes' => 'bg-{value}',
					'target'  => 'badge',
				)
			);
	}

	/**
	 * Editor template (an empty cart; the page shows the visitor's cart).
	 */
	public function get_template(): string {
		return '<div {{@attrs}}>' . $this->toggle( '{{ _node | attr }}', '0', '{{#if show_total}}' . $this->total_html( '' ) . '{{/if}}' ) . '</div>';
	}

	/**
	 * The mini cart on the page.
	 *
	 * @param array<string, mixed>  $data       Settings.
	 * @param array<string, string> $attributes Root attributes.
	 * @param string                $children   Child HTML.
	 * @param RenderContext         $context    Render context.
	 * @param array<string, string> $targets    Inner element classes.
	 */
	public function render( array $data, array $attributes, string $children, RenderContext $context, array $targets = array() ): string {
		if ( ! function_exists( 'WC' ) || null === WC()->cart ) {
			return '';
		}

		$node = sanitize_html_class( (string) ( $data['_node'] ?? 'cart' ) );

		ob_start();
		woocommerce_mini_cart();
		$list = (string) ob_get_clean();

		$toggle = $this->toggle( $node, self::count(), empty( $data['show_total'] ) ? '' : $this->total_html( self::total() ), $targets );
		$panel  = '<div popover id="hb-mini-cart-' . esc_attr( $node ) . '" class="tw:fixed tw:inset-auto tw:top-16 tw:end-4 tw:m-0 tw:w-80 tw:max-w-[calc(100vw-2rem)] tw:rounded-xl tw:border-0 tw:bg-background tw:p-4 tw:shadow-xl">'
			. '<div class="widget_shopping_cart_content">' . $list . '</div></div>';

		return '<div ' . HtmlAttributes::build( $attributes ) . '>' . $toggle . $panel . '</div>';
	}

	/**
	 * Current item count (escaped).
	 */
	public static function count(): string {
		return esc_html( number_format_i18n( (int) WC()->cart->get_cart_contents_count() ) );
	}

	/**
	 * Current cart total (WooCommerce price HTML, cleaned).
	 */
	public static function total(): string {
		return wp_kses_post( (string) WC()->cart->get_cart_subtotal() );
	}

	/**
	 * The bare total element. WooCommerce's cart fragments replace it after
	 * AJAX add to cart, so it carries no style classes (they sit on its wrapper).
	 *
	 * @param string $total Total HTML.
	 */
	public static function total_html( string $total ): string {
		return '<span class="' . self::TOTAL_CLASS . '">' . $total . '</span>';
	}

	/**
	 * The bare count element (replaced by cart fragments, like the total).
	 *
	 * @param string $count Count text.
	 */
	public static function count_html( string $count ): string {
		return '<span class="' . self::COUNT_CLASS . '">' . $count . '</span>';
	}

	/**
	 * The button that opens the cart.
	 *
	 * @param string                $node    Node id (for the popover id).
	 * @param string                $count   Count text.
	 * @param string                $total   Total element or ''.
	 * @param array<string, string> $targets Inner element classes (page only).
	 */
	private function toggle( string $node, string $count, string $total, array $targets = array() ): string {
		$toggle_classes = $targets['toggle'] ?? '{{@class:toggle}}';
		$badge_classes  = $targets['badge'] ?? '{{@class:badge}}';

		return '<button type="button" class="tw:inline-flex tw:cursor-pointer tw:items-center tw:gap-2 tw:border-0 tw:bg-transparent tw:p-0 ' . ( isset( $targets['toggle'] ) ? esc_attr( $toggle_classes ) : $toggle_classes ) . '" popovertarget="hb-mini-cart-' . esc_attr( $node ) . '">'
			. '<span class="tw:relative tw:inline-flex tw:text-2xl">' . IconLibrary::svg( 'shopping-cart' )
			. '<span class="tw:absolute tw:-top-2 tw:-end-2 tw:inline-flex tw:min-w-5 tw:justify-center tw:rounded-full tw:px-1 tw:text-xs tw:leading-5 tw:text-background ' . ( isset( $targets['badge'] ) ? esc_attr( $badge_classes ) : $badge_classes ) . '">' . self::count_html( $count ) . '</span></span>'
			. ( '' === $total ? '' : '<span class="tw:text-sm tw:font-semibold">' . $total . '</span>' )
			. '<span class="tw:sr-only">' . esc_html__( 'Cart', 'hosturia-builder' ) . '</span></button>';
	}
}
