<?php
/**
 * Product texts a key user did not send stay exactly as they are stored.
 *
 * @package Solution25\AiConnector
 */

namespace Solution25\AiConnector;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The stored texts are read byte for byte, past every cache and filter.

/**
 * A key user does not have unfiltered_html, so WordPress filters every text
 * of a product it saves (kses). WooCommerce saves the name, description and
 * short description together whenever one of them, the status, the slug or
 * the menu order changes. Renaming a product through the connector would
 * otherwise strip the iframes, style blocks and srcset an administrator put
 * into its description.
 *
 * For key users, a text the request sent is filtered as WordPress does; a
 * text it did not send keeps its stored bytes.
 */
final class Stored_Texts {

	/**
	 * Post fields and the REST parameter that sends each.
	 */
	private const FIELDS = array(
		'post_title'   => 'name',
		'post_content' => 'description',
		'post_excerpt' => 'short_description',
	);

	private const PRODUCT = 'product';

	/**
	 * The post fields each product's REST request sent, by product id.
	 *
	 * @var array<int, list<string>>
	 */
	private static $sent = array();

	/**
	 * Hooks into WooCommerce's product updates and WordPress's post save.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_rest_pre_insert_product_object', array( self::class, 'remember_sent' ), 100, 3 );
		add_filter( 'wp_insert_post_data', array( self::class, 'keep_unsent' ), 100, 4 );
	}

	/**
	 * Notes which texts a key user's update request sent for a product.
	 *
	 * @param \WC_Product|mixed      $product  Product about to be saved.
	 * @param \WP_REST_Request|mixed $request  Request, also one item of a batch.
	 * @param bool                   $creating Whether the product is new.
	 * @return \WC_Product|mixed
	 */
	public static function remember_sent( $product, $request, $creating ) {
		if ( ! $creating && $product instanceof \WC_Product && $request instanceof \WP_REST_Request && Key_User::is_key_user( get_current_user_id() ) ) {
			self::$sent[ $product->get_id() ] = array_keys( array_filter( self::FIELDS, static fn ( string $parameter ): bool => null !== $request->get_param( $parameter ) ) );
		}

		return $product;
	}

	/**
	 * Puts the stored bytes back into every text a key user did not send.
	 *
	 * @param array<string, mixed> $data                Slashed, filtered post fields about to be written.
	 * @param array<string, mixed> $postarr             Sanitized post data, with the ID.
	 * @param array<string, mixed> $unsanitized_postarr Post data before sanitizing.
	 * @param bool                 $update              Whether an existing post is updated.
	 * @return array<string, mixed>
	 */
	public static function keep_unsent( $data, $postarr, $unsanitized_postarr, $update ) {
		$post_id = (int) ( $postarr['ID'] ?? 0 );
		if ( ! $update || $post_id <= 0 || self::PRODUCT !== ( $data['post_type'] ?? '' ) || ! Key_User::is_key_user( get_current_user_id() ) ) {
			return $data;
		}

		global $wpdb;
		$stored = $wpdb->get_row( $wpdb->prepare( 'SELECT post_title, post_content, post_excerpt FROM %i WHERE ID = %d', $wpdb->posts, $post_id ), ARRAY_A );
		if ( ! is_array( $stored ) ) {
			return $data;
		}

		$sent = self::$sent[ $post_id ] ?? array();
		foreach ( array_keys( self::FIELDS ) as $field ) {
			if ( ! in_array( $field, $sent, true ) ) {
				$data[ $field ] = wp_slash( (string) $stored[ $field ] );
			}
		}

		return $data;
	}
}
