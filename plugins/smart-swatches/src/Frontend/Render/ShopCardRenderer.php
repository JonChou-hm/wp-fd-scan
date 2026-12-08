<?php
/**
 * Swatches on shop cards (docs/redevelopment/PLAN.md Phase 6).
 *
 * Replaces 1.1.7's Frontend::variation_swatches_html_shop_page() behind the 2.0 flag. The markup is
 * 1.x's (`.spswp_variations_form` > `table.spswp-shop-variations`, one row per attribute, the
 * label rows, the hidden reset link), so themes, add-ons and the 1.x script keep working and
 * upgraded stores render byte for byte as before. What is new:
 * - Attributes come from Domain\CardAttributeResolver (`legacy` mode reproduces 1.x, catalog rules
 *   included), then the 2.0 post-processing: one attribute over the image, attributes with a single
 *   option dropped (`hide_single_option`).
 * - Positions over / below the image and after Add to Cart (hook map per theme), and the card
 *   layout features (show on hover, touch, reserved height) through body classes and
 *   resources/js/frontend/cards.js. The position's class is only added for the new positions, so the
 *   1.x positions keep 1.x's markup.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Frontend\Render;

use ShapedPlugin\SmartSwatches\Domain\CardAttributeResolver;
use ShapedPlugin\SmartSwatches\Settings\Repository;
use WC_Product;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shop card renderer.
 */
final class ShopCardRenderer {

	/**
	 * Positions added by 2.0 (the others are 1.x's).
	 */
	const NEW_POSITIONS = array( 'over_image', 'below_image', 'after_cart' );

	/**
	 * Settings.
	 *
	 * @var Repository
	 */
	private $settings;

	/**
	 * Card attribute resolver.
	 *
	 * @var CardAttributeResolver
	 */
	private $resolver;

	/**
	 * Constructor.
	 *
	 * @param Repository            $settings Settings.
	 * @param CardAttributeResolver $resolver Card attribute resolver.
	 */
	public function __construct( Repository $settings, CardAttributeResolver $resolver ) {
		$this->settings = $settings;
		$this->resolver = $resolver;
	}

	/**
	 * The card's swatch block, or '' when the card shows none.
	 *
	 * @param WC_Product|mixed $product Product of the card.
	 * @return string
	 */
	public function render( $product ) {
		if ( ! $product instanceof WC_Product || ! $this->settings->get( 'shop_swatches_enabled' ) ) {
			return '';
		}
		if ( ! $product->is_type( 'variable' ) ) {
			return $this->placeholder();
		}
		$product_id = $product->get_id();
		$threshold  = count( $product->get_children() ) <= apply_filters( 'woocommerce_ajax_variation_threshold', 30, $product ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's filter.
		$variations = $threshold ? $product->get_available_variations() : false;
		// Built once: the card's data when it carries it, otherwise the variation objects only (above the
		// threshold the full data, with prices, was built just for this check).
		if ( ! ( $threshold ? $variations : $product->get_available_variations( 'objects' ) ) ) {
			return $this->placeholder();
		}
		$attributes = $this->attributes( $product_id, $product->get_variation_attributes() );
		if ( ! $attributes ) {
			return $this->placeholder();
		}

		$names    = array_keys( $attributes );
		$position = $this->position();
		$classes  = 'spswp_variations_form variations_form' . ( in_array( $position, self::NEW_POSITIONS, true ) ? ' ssw-card-swatches ssw-pos-' . $position : '' );

		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's filters, applied as WooCommerce's own template does.
		$sold_out = apply_filters( 'woocommerce_out_of_stock_message', __( 'This product is currently out of stock and unavailable.', 'smart-swatches' ) );
		$reset    = apply_filters( 'woocommerce_reset_variations_link', '<a class="reset_variations" href="#">' . esc_html__( 'Clear', 'smart-swatches' ) . '</a>' );
		// phpcs:enable

		ob_start();
		?>
		<div class="<?php echo esc_attr( $classes ); ?>" data-product_variations="<?php echo esc_attr( wp_json_encode( $variations ) ); ?>" data-product_id="<?php echo absint( $product_id ); ?>">
			<?php if ( empty( $variations ) && false !== $variations ) { ?>
				<p class="stock out-of-stock"><?php echo esc_html( $sold_out ); ?></p>
			<?php } else { ?>
				<table class="spswp-shop-variations variations" cellspacing="0">
					<tbody>
						<?php
						foreach ( $attributes as $attribute_name => $options ) {
							if ( $this->settings->get( 'shop_show_attribute_name' ) ) {
								?>
							<tr>
								<td class="label woocommerce-loop-product__title"><label for="<?php echo esc_attr( sanitize_title( $attribute_name ) ); ?>">
									<?php echo esc_html( wc_attribute_label( $attribute_name ) ); ?>
									</label>
								</td>
							</tr>
							<?php } ?>
							<tr>
								<td class="value">
									<?php
									wc_dropdown_variation_attribute_options(
										array(
											'options'   => $options,
											'attribute' => $attribute_name,
											'product'   => $product,
										)
									);
									echo end( $names ) === $attribute_name ? wp_kses_post( $reset ) : '';
									?>
								</td>
							</tr>
						<?php } ?>
					</tbody>
				</table>
			<?php } ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Attributes shown on a card: the resolver's choice, then the 2.0 post-processing (PLAN §7.4 step 5).
	 *
	 * @param int   $product_id Product id.
	 * @param array $attributes Variation attributes (name => options).
	 * @return array|false
	 */
	public function attributes( $product_id, array $attributes ) {
		$result = $this->resolver->resolve( $product_id, $attributes );
		return $this->post_process( $result['attributes'] );
	}

	/**
	 * The 2.0 post-processing of the resolver's choice: attributes with one option hidden (when set).
	 * Over the image the strip shows every chosen attribute, one row each, as the other positions do.
	 *
	 * @param array|false $chosen Resolver attributes.
	 * @return array|false
	 */
	public function post_process( $chosen ) {
		if ( ! is_array( $chosen ) || ! $chosen ) {
			return false;
		}
		if ( $this->settings->get( 'hide_single_option' ) ) {
			$chosen = array_filter(
				$chosen,
				static function ( $options ) {
					return count( (array) $options ) > 1;
				}
			);
		}
		return $chosen ? $chosen : false;
	}

	/**
	 * Swatch Position (`before_title` / `before_price` are 1.x's, the others new in 2.0 or unchanged).
	 *
	 * @return string
	 */
	public function position() {
		return (string) $this->settings->get( 'shop_position' );
	}

	/**
	 * Empty block that keeps a card without swatches as tall as the others ("Reserve Consistent
	 * Swatch Height"; cards.js sizes it). Nothing at all while that setting is off, as in 1.x, and
	 * none for swatches that take no room in the card (over the image, or shown on hover), the same
	 * rule as StyleVars' `ssw-card-reserve` body class (the placeholder has its own class: a body class would match its selector).
	 *
	 * @return string
	 */
	private function placeholder() {
		$position = $this->position();
		$hover    = in_array( $position, array( 'over_image', 'below_image' ), true ) && 'hover' === $this->settings->get( 'shop_show_swatches' );
		if ( ! $this->settings->get( 'reserve_swatch_height' ) || 'over_image' === $position || $hover || ! $this->settings->get( 'shop_swatches_enabled' ) ) {
			return '';
		}
		return '<div class="ssw-card-placeholder' . ( in_array( $position, self::NEW_POSITIONS, true ) ? ' ssw-pos-' . esc_attr( $position ) : '' ) . '" aria-hidden="true"></div>';
	}
}
