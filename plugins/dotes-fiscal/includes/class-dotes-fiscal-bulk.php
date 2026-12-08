<?php
/**
 * Fiscal data in bulk: the WooCommerce bulk edit panel of the products list,
 * the "Apply to a category" tool and the NCM and tax classification searches
 * of the Catalog tab.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bulk changes.
 */
class Dotes_Fiscal_Bulk {

	/**
	 * Products changed per request of the category tool.
	 */
	const BATCH = 50;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_product_bulk_edit_end', array( __CLASS__, 'bulk_edit_fields' ) );
		add_action( 'woocommerce_product_bulk_edit_save', array( __CLASS__, 'bulk_edit_save' ) );
		add_action( 'wp_ajax_dotes_fiscal_category_count', array( __CLASS__, 'ajax_count' ) );
		add_action( 'wp_ajax_dotes_fiscal_category_apply', array( __CLASS__, 'ajax_apply' ) );
		add_action( 'wp_ajax_dotes_fiscal_ncm_search', array( __CLASS__, 'ajax_ncm_search' ) );
		add_action( 'wp_ajax_dotes_fiscal_cclasstrib_search', array( __CLASS__, 'ajax_cclasstrib_search' ) );
	}

	/**
	 * Fields of the bulk edit panel ("— No change —" by default).
	 */
	public static function bulk_edit_fields() {
		$no_change = __( '— No change —', 'dotes-fiscal' );
		echo '<br class="clear"><h4 class="dotes-fiscal-bulk-title">' . esc_html__( 'Fiscal data', 'dotes-fiscal' ) . '</h4>';
		foreach ( Dotes_Fiscal_Fields::definitions() as $key => $field ) {
			echo '<div class="inline-edit-group"><label class="alignleft"><span class="title">' . esc_html( $field['label'] ) . '</span><span class="input-text-wrap">';
			if ( 'text' === $field['type'] ) {
				echo '<input type="text" name="dotes_fiscal_bulk[' . esc_attr( $key ) . ']" value="" placeholder="' . esc_attr( $no_change ) . '">';
			} else {
				$options = 'checkbox' === $field['type'] ? array(
					'yes' => __( 'Yes', 'dotes-fiscal' ),
					'no'  => __( 'No', 'dotes-fiscal' ),
				) : Dotes_Fiscal_Fields::options( $key );
				echo '<select name="dotes_fiscal_bulk[' . esc_attr( $key ) . ']"><option value="">' . esc_html( $no_change ) . '</option>';
				foreach ( $options as $value => $label ) {
					echo '<option value="' . esc_attr( $value ) . '">' . esc_html( $label ) . '</option>';
				}
				echo '</select>';
			}
			echo '</span></label></div>';
		}
	}

	/**
	 * Saves the bulk edit panel for one product (WooCommerce saved the product already).
	 *
	 * @param WC_Product $product Product.
	 */
	public static function bulk_edit_save( $product ) {
		if ( ! isset( $_REQUEST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_REQUEST['_wpnonce'] ) ), 'bulk-posts' ) || ! current_user_can( 'edit_post', $product->get_id() ) ) {
			return;
		}
		if ( empty( $_REQUEST['dotes_fiscal_bulk'] ) || ! is_array( $_REQUEST['dotes_fiscal_bulk'] ) ) {
			return;
		}
		$changes = self::changes( map_deep( wp_unslash( $_REQUEST['dotes_fiscal_bulk'] ), 'sanitize_text_field' ) );
		if ( $changes ) {
			Dotes_Fiscal_Product_Panel::apply( $product, $changes );
			$product->save();
		}
	}

	/**
	 * Keeps the fields that have a value (empty = no change).
	 *
	 * @param array $posted Submitted fields.
	 * @return array<string,string>
	 */
	private static function changes( $posted ) {
		$changes = array();
		foreach ( array_keys( Dotes_Fiscal_Fields::definitions() ) as $key ) {
			$value = isset( $posted[ $key ] ) ? trim( (string) $posted[ $key ] ) : '';
			if ( '' !== $value ) {
				$changes[ $key ] = $value;
			}
		}
		return $changes;
	}

	/**
	 * Checks the capabilities for the AJAX requests of the Products tab (the
	 * nonce is checked by each handler).
	 */
	private static function check_request() {
		if ( ! current_user_can( dotes_fiscal_capability() ) || ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'dotes-fiscal' ) ), 403 );
		}
	}

	/**
	 * IDs of the products of a category (with its subcategories), oldest first.
	 *
	 * @param int $term_id Category.
	 * @return int[]
	 */
	public static function category_product_ids( $term_id ) {
		if ( $term_id <= 0 || ! term_exists( $term_id, 'product_cat' ) ) {
			return array();
		}
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'        => 'product',
					'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
					'fields'           => 'ids',
					'posts_per_page'   => -1,
					'orderby'          => 'ID',
					'order'            => 'ASC',
					'tax_query'        => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Admin tool run on demand.
						array(
							'taxonomy'         => 'product_cat',
							'field'            => 'term_id',
							'terms'            => $term_id,
							'include_children' => true,
						),
					),
				)
			)
		);
	}

	/**
	 * Preview: how many products the category has.
	 */
	public static function ajax_count() {
		check_ajax_referer( 'dotes_fiscal_catalog', 'nonce' );
		self::check_request();
		$term_id = isset( $_POST['term'] ) ? absint( $_POST['term'] ) : 0;
		$ids     = self::category_product_ids( $term_id );
		$missing = count( array_intersect( $ids, Dotes_Fiscal_Catalog::incomplete_ids() ) );
		wp_send_json_success(
			array(
				'count'   => count( $ids ),
				'missing' => $missing,
			)
		);
	}

	/**
	 * Applies the fields to one batch of products of the category.
	 */
	public static function ajax_apply() {
		check_ajax_referer( 'dotes_fiscal_catalog', 'nonce' );
		self::check_request();
		$term_id    = isset( $_POST['term'] ) ? absint( $_POST['term'] ) : 0;
		$offset     = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
		$only_empty = ! empty( $_POST['only_empty'] );
		$changes    = isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ? self::changes( map_deep( wp_unslash( $_POST['fields'] ), 'sanitize_text_field' ) ) : array();

		if ( ! $changes ) {
			wp_send_json_error( array( 'message' => __( 'Fill at least one field to apply.', 'dotes-fiscal' ) ) );
		}

		$ids     = self::category_product_ids( $term_id );
		$batch   = array_slice( $ids, $offset, self::BATCH );
		$changed = 0;
		foreach ( $batch as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$apply = $changes;
			if ( $only_empty ) {
				$own   = Dotes_Fiscal_Fields::own_values( $product );
				$apply = array_filter(
					$changes,
					static function ( $key ) use ( $own ) {
						return '' === $own[ $key ];
					},
					ARRAY_FILTER_USE_KEY
				);
			}
			if ( $apply ) {
				Dotes_Fiscal_Product_Panel::apply( $product, $apply );
				$product->save();
				++$changed;
			}
		}

		$next = $offset + count( $batch );
		wp_send_json_success(
			array(
				'total'   => count( $ids ),
				'next'    => $next,
				'changed' => $changed,
				'done'    => $next >= count( $ids ),
			)
		);
	}

	/**
	 * NCM search by code or description.
	 */
	public static function ajax_ncm_search() {
		check_ajax_referer( 'dotes_fiscal_catalog', 'nonce' );
		self::check_request();
		$search  = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$results = array();
		foreach ( Dotes_Fiscal_Ncm::search( $search, 30 ) as $code => $text ) {
			$results[] = array(
				'code'        => Dotes_Fiscal_Ncm::format( $code ),
				'description' => $text,
			);
		}
		wp_send_json_success( array( 'results' => $results ) );
	}

	/**
	 * Tax classification (IBS/CBS) search by code or description.
	 */
	public static function ajax_cclasstrib_search() {
		check_ajax_referer( 'dotes_fiscal_catalog', 'nonce' );
		self::check_request();
		$search  = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$results = array();
		foreach ( Dotes_Fiscal_Cclasstrib::search( $search, 50 ) as $item ) {
			$results[] = array(
				'code'        => $item['code'],
				'description' => $item['description'],
				/* translators: 1: CST code, 2: CST description. */
				'cst'         => sprintf( __( 'CST %1$s – %2$s', 'dotes-fiscal' ), $item['cst'], $item['cst_description'] ),
				'ncm'         => $item['ncm_count'] > 0 ? __( 'Only for some NCM codes', 'dotes-fiscal' ) : '',
			);
		}
		wp_send_json_success( array( 'results' => $results ) );
	}
}
