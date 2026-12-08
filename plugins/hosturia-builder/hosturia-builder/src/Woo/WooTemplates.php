<?php
/**
 * WooCommerce template types: Single Product and Product Archive.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Woo;

use Hosturia\Builder\Core\Plugin;
use Hosturia\Builder\Data\TemplateRepository;
use Hosturia\Builder\ThemeBuilder\QueryContext;
use Hosturia\Builder\ThemeBuilder\TemplateType;
use Hosturia\Builder\ThemeBuilder\TemplateTypeRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Product pages and the shop as builder templates. WooCommerce keeps
 * running around them: notices before the product, the product wrapper
 * element (its classes are used by WooCommerce's scripts and styles), the
 * after-product hooks, and the product's structured data for search
 * engines.
 */
final class WooTemplates {

	/**
	 * Register hooks (only with WooCommerce active).
	 */
	public function register(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		add_action( 'hosturia_builder/template_types/register', array( $this, 'add_types' ) );
		add_action( 'hosturia_builder/content_template/before', array( $this, 'before' ) );
		add_action( 'hosturia_builder/content_template/after', array( $this, 'after' ) );
	}

	/**
	 * Add the types.
	 *
	 * @param TemplateTypeRegistry $types Registry.
	 */
	public function add_types( TemplateTypeRegistry $types ): void {
		$content = TemplateType::LOCATION_CONTENT;

		$types->add( new TemplateType( 'product', __( 'Single product', 'hosturia-builder' ), $content, 'div', static fn( QueryContext $c ): bool => ! empty( ( (array) $c->get( 'woo' ) )['product'] ), 'single' ) );
		$types->add(
			new TemplateType(
				'product_archive',
				__( 'Product archive (shop)', 'hosturia-builder' ),
				$content,
				'div',
				static fn( QueryContext $c ): bool => ! empty( ( (array) $c->get( 'woo' ) )['shop'] ) || self::is_product_taxonomy( (string) $c->get( 'taxonomy' ) ),
				'archive'
			)
		);
	}

	/**
	 * Before a content template: on product pages, set up the product, show
	 * notices and open WooCommerce's product element.
	 *
	 * @param int $template_id Template id (0 in the editor canvas).
	 */
	public function before( int $template_id ): void {
		if ( ! $this->is_product_template( $template_id ) ) {
			return;
		}

		// Sets the global post and product, as WooCommerce's own template does.
		if ( have_posts() ) {
			the_post();
		}

		do_action( 'woocommerce_before_single_product' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce hook.
		if ( post_password_required() ) {
			return;
		}

		echo '<div id="product-' . (int) get_the_ID() . '" ';
		wc_product_class( '', get_the_ID() );
		echo '>';

		// Product structured data (prices, availability, reviews) for search engines.
		if ( isset( WC()->structured_data ) ) {
			WC()->structured_data->generate_product_data();
		}
	}

	/**
	 * After a content template: close the product element.
	 *
	 * @param int $template_id Template id (0 in the editor canvas).
	 */
	public function after( int $template_id ): void {
		if ( ! $this->is_product_template( $template_id ) || post_password_required() ) {
			return;
		}

		echo '</div>';
		do_action( 'woocommerce_after_single_product' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce hook.
	}

	/**
	 * Whether a template is a Single product template shown on a product page.
	 *
	 * @param int $template_id Template id.
	 */
	private function is_product_template( int $template_id ): bool {
		if ( $template_id <= 0 || ! is_singular( 'product' ) ) {
			return false;
		}
		$settings = Plugin::container()?->get( TemplateRepository::class )->settings( $template_id );

		return 'product' === ( $settings['type'] ?? '' );
	}

	/**
	 * Product categories, tags and attributes.
	 *
	 * @param string $taxonomy Taxonomy of the archive.
	 */
	private static function is_product_taxonomy( string $taxonomy ): bool {
		return in_array( $taxonomy, array( 'product_cat', 'product_tag' ), true ) || str_starts_with( $taxonomy, 'pa_' );
	}
}
