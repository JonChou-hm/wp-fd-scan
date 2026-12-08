<?php
/**
 * Products widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Woo\Widgets;

use Hosturia\Builder\Rendering\HtmlAttributes;
use Hosturia\Builder\Rendering\RenderContext;
use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;
use Hosturia\Builder\Widgets\StyleOptions;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * A grid of products with our own light card markup, built from
 * WooCommerce functions: product image (srcset), price, rating and
 * WooCommerce's own add-to-cart button, so AJAX add to cart, variable
 * products and extensions behave as in the shop.
 *
 * One WP_Query with WooCommerce's catalog visibility rules (hidden
 * products never show).
 */
final class Products extends AbstractWidget {

	private const MAX = 24;

	private const LIST_CLASSES = 'woocommerce tw:m-0 tw:grid tw:list-none tw:p-0';

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'products';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Products', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'shopping-bag';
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
		return array( 'shop', 'store', 'woocommerce', 'products', 'grid' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_script(): string {
		return 'wp:wc-add-to-cart';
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
		return 'preview';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'query', __( 'Products', 'hosturia-builder' ) )
			->control(
				'source',
				'select',
				__( 'Show', 'hosturia-builder' ),
				array(
					'default' => 'recent',
					'options' => array(
						'recent'       => __( 'Newest products', 'hosturia-builder' ),
						'featured'     => __( 'Featured products', 'hosturia-builder' ),
						'on_sale'      => __( 'Products on sale', 'hosturia-builder' ),
						'best_selling' => __( 'Best selling', 'hosturia-builder' ),
						'top_rated'    => __( 'Top rated', 'hosturia-builder' ),
						'category'     => __( 'A category', 'hosturia-builder' ),
						'ids'          => __( 'Chosen products', 'hosturia-builder' ),
					),
				)
			)
			->control( 'category', 'text', __( 'Category slug', 'hosturia-builder' ), array( 'dynamic' => false ) )
			->control(
				'ids',
				'text',
				__( 'Product IDs (comma separated)', 'hosturia-builder' ),
				array(
					'placeholder' => '12, 34',
					'dynamic'     => false,
				)
			)
			->control(
				'count',
				'number',
				__( 'Number of products', 'hosturia-builder' ),
				array(
					'default' => 4,
					'min'     => 1,
					'max'     => self::MAX,
					'dynamic' => false,
				)
			)
			->control( 'hide_out_of_stock', 'toggle', __( 'Hide out of stock products', 'hosturia-builder' ) )
			->control( 'show_rating', 'toggle', __( 'Show the rating', 'hosturia-builder' ), array( 'default' => true ) )
			->control( 'show_button', 'toggle', __( 'Show the add to cart button', 'hosturia-builder' ), array( 'default' => true ) );

		$c->tab( 'style' )
			->section( 'layout', __( 'Layout', 'hosturia-builder' ) )
			->control(
				'columns',
				'select',
				__( 'Columns', 'hosturia-builder' ),
				array(
					'default'    => array(
						'desktop' => '4',
						'tablet'  => '3',
						'mobile'  => '2',
					),
					'options'    => array(
						'1' => '1',
						'2' => '2',
						'3' => '3',
						'4' => '4',
						'5' => '5',
						'6' => '6',
					),
					'classes'    => 'grid-cols-{value}',
					'responsive' => true,
					'target'     => 'grid',
				)
			)
			->control(
				'gap',
				'select',
				__( 'Gap', 'hosturia-builder' ),
				array(
					'default' => '6',
					'options' => StyleOptions::spacing(),
					'classes' => 'gap-{value}',
					'target'  => 'grid',
				)
			);
	}

	/**
	 * Editor template: the cards come from the server.
	 */
	public function get_template(): string {
		return '<div {{@attrs}}>{{#if html}}<ul class="' . self::LIST_CLASSES . ' {{@class:grid}}">{{ html | html }}</ul>{{else}}<p class="tw:rounded-lg tw:border tw:border-dashed tw:border-muted tw:p-6 tw:text-center tw:text-muted">' . esc_html__( 'No products to show.', 'hosturia-builder' ) . '</p>{{/if}}</div>';
	}

	/**
	 * Editor preview data.
	 *
	 * @param array<string, mixed> $data Settings.
	 * @return array<string, mixed>
	 */
	protected function prepare_data( array $data ): array {
		$data['html'] = $this->cards( $data );

		return $data;
	}

	/**
	 * The grid on the page.
	 *
	 * @param array<string, mixed>  $data       Settings.
	 * @param array<string, string> $attributes Root attributes.
	 * @param string                $children   Child HTML.
	 * @param RenderContext         $context    Render context.
	 * @param array<string, string> $targets    Inner element classes.
	 */
	public function render( array $data, array $attributes, string $children, RenderContext $context, array $targets = array() ): string {
		$cards = $this->cards( $data );

		return '' === $cards ? '' : '<div ' . HtmlAttributes::build( $attributes ) . '><ul class="' . self::LIST_CLASSES . ' ' . esc_attr( $targets['grid'] ?? '' ) . '">' . $cards . '</ul></div>';
	}

	/**
	 * The product cards (list items).
	 *
	 * @param array<string, mixed> $data Settings.
	 */
	private function cards( array $data ): string {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return '';
		}

		$query = new WP_Query( $this->args( $data ) );
		if ( ! $query->have_posts() ) {
			return '';
		}

		$saved_post    = $GLOBALS['post'] ?? null;
		$saved_product = $GLOBALS['product'] ?? null;
		$cards         = '';

		foreach ( $query->posts as $post ) {
			$product = wc_get_product( $post );
			if ( ! $product || ! $product->is_visible() ) {
				continue;
			}
			// WooCommerce's templates read the global post and product.
			// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restored after the loop, as WooCommerce's own loops do.
			$GLOBALS['post']    = $post;
			$GLOBALS['product'] = $product;
			// phpcs:enable
			$cards .= $this->card( $product, $data );
		}

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		$GLOBALS['post']    = $saved_post;
		$GLOBALS['product'] = $saved_product;
		// phpcs:enable

		return $cards;
	}

	/**
	 * One product card.
	 *
	 * @param \WC_Product          $product Product.
	 * @param array<string, mixed> $data    Settings.
	 */
	private function card( \WC_Product $product, array $data ): string {
		$link   = esc_url( (string) $product->get_permalink() );
		$rating = ! empty( $data['show_rating'] ) ? wc_get_rating_html( (float) $product->get_average_rating() ) : '';

		$button = '';
		if ( ! empty( $data['show_button'] ) ) {
			ob_start();
			woocommerce_template_loop_add_to_cart();
			$button = (string) ob_get_clean();
		}

		return '<li class="product tw:flex tw:flex-col tw:gap-2">'
			. '<a class="tw:block tw:overflow-hidden tw:rounded-xl" href="' . $link . '">' . $product->get_image( 'woocommerce_thumbnail', array( 'loading' => 'lazy' ) ) . '</a>'
			. '<h3 class="tw:m-0 tw:text-lg tw:font-semibold"><a class="tw:text-inherit tw:no-underline" href="' . $link . '">' . esc_html( $product->get_name() ) . '</a></h3>'
			. $rating
			. '<span class="price">' . wp_kses_post( $product->get_price_html() ) . '</span>'
			. $button
			. '</li>';
	}

	/**
	 * WP_Query arguments: published products visible in the catalog.
	 *
	 * @param array<string, mixed> $data Settings.
	 * @return array<string, mixed>
	 */
	private function args( array $data ): array {
		$exclude = array( 'exclude-from-catalog' );
		if ( ! empty( $data['hide_out_of_stock'] ) || 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) ) {
			$exclude[] = 'outofstock';
		}

		$args = array(
			'post_type'           => 'product',
			'post_status'         => 'publish',
			'posts_per_page'      => max( 1, min( self::MAX, (int) ( $data['count'] ?? 4 ) ) ),
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
			'has_password'        => false,
			'tax_query'           => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- WooCommerce's visibility rules.
				array(
					'taxonomy' => 'product_visibility',
					'field'    => 'name',
					'terms'    => $exclude,
					'operator' => 'NOT IN',
				),
			),
		);

		switch ( (string) ( $data['source'] ?? 'recent' ) ) {
			case 'featured':
				$args['tax_query'][] = array(
					'taxonomy' => 'product_visibility',
					'field'    => 'name',
					'terms'    => array( 'featured' ),
				);
				break;
			case 'on_sale':
				$args['post__in'] = array_merge( array( 0 ), array_map( 'intval', wc_get_product_ids_on_sale() ) );
				break;
			case 'best_selling':
				$args['meta_key'] = 'total_sales'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- WooCommerce's own sort.
				$args['orderby']  = 'meta_value_num';
				break;
			case 'top_rated':
				$args['meta_key'] = '_wc_average_rating'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- WooCommerce's own sort.
				$args['orderby']  = 'meta_value_num';
				break;
			case 'category':
				$args['tax_query'][] = array(
					'taxonomy' => 'product_cat',
					'field'    => 'slug',
					'terms'    => array( sanitize_title( (string) ( $data['category'] ?? '' ) ) ),
				);
				break;
			case 'ids':
				$parts            = preg_split( '/[\s,]+/', (string) ( $data['ids'] ?? '' ) );
				$ids              = array_filter( array_map( 'absint', false === $parts ? array() : $parts ) );
				$args['post__in'] = array() === $ids ? array( 0 ) : array_slice( $ids, 0, self::MAX );
				$args['orderby']  = 'post__in';
				break;
		}//end switch

		return $args;
	}
}
