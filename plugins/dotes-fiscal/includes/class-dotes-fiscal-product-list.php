<?php
/**
 * Products list: "Fiscal" column and the "Missing fiscal data" filter.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Products list screen.
 */
class Dotes_Fiscal_Product_List {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'manage_edit-product_columns', array( __CLASS__, 'columns' ), 20 );
		add_action( 'manage_product_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'filter' ), 20 );
		add_action( 'pre_get_posts', array( __CLASS__, 'apply_filter' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'styles' ) );
	}

	/**
	 * Adds the column after the SKU (or at the end).
	 *
	 * @param array<string,string> $columns Columns.
	 * @return array<string,string>
	 */
	public static function columns( $columns ) {
		$result = array();
		foreach ( $columns as $key => $label ) {
			$result[ $key ] = $label;
			if ( 'sku' === $key ) {
				$result['dotes_fiscal'] = __( 'Fiscal', 'dotes-fiscal' );
			}
		}
		if ( ! isset( $result['dotes_fiscal'] ) ) {
			$result['dotes_fiscal'] = __( 'Fiscal', 'dotes-fiscal' );
		}
		return $result;
	}

	/**
	 * Prints the column.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Product ID.
	 */
	public static function column( $column, $post_id ) {
		if ( 'dotes_fiscal' !== $column ) {
			return;
		}
		$product = wc_get_product( $post_id );
		if ( ! $product ) {
			return;
		}
		$status = Dotes_Fiscal_Catalog::status( $product );
		$labels = Dotes_Fiscal_Catalog::labels();
		$class  = 'ok' === $status ? 'is-ok' : ( 'not_needed' === $status ? 'is-off' : 'is-missing' );
		$ncm    = (string) $product->get_meta( Dotes_Fiscal_Fields::NCM );

		echo '<span class="dotes-fiscal-status ' . esc_attr( $class ) . '">' . esc_html( $labels[ $status ] ?? $status ) . '</span>';
		if ( '' !== $ncm && 'not_needed' !== $status ) {
			echo '<br><small title="' . esc_attr( Dotes_Fiscal_Ncm::describe( $ncm ) ) . '">' . esc_html( Dotes_Fiscal_Ncm::format( $ncm ) ) . '</small>';
		}
		$code = (string) $product->get_meta( Dotes_Fiscal_Fields::CCLASSTRIB );
		if ( '' !== $code && 'not_needed' !== $status ) {
			$problem = Dotes_Fiscal_Cclasstrib::problem( $code, $ncm );
			$title   = '' !== $problem ? $problem : Dotes_Fiscal_Cclasstrib::describe( $code );
			/* translators: %s: tax classification code (cClassTrib). */
			$label = sprintf( __( 'cClassTrib %s', 'dotes-fiscal' ), $code );
			echo '<br><small class="dotes-fiscal-cclasstrib' . ( '' !== $problem ? ' is-problem' : '' ) . '" title="' . esc_attr( $title ) . '">' . esc_html( $label ) . ( '' !== $problem ? ' ⚠' : '' ) . '</small>';
		}
	}

	/**
	 * Filter select above the list.
	 *
	 * @param string $post_type Post type of the list.
	 */
	public static function filter( $post_type ) {
		if ( 'product' !== $post_type ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- List filter (read only).
		$current = isset( $_GET['dotes_fiscal_status'] ) ? sanitize_key( wp_unslash( $_GET['dotes_fiscal_status'] ) ) : '';
		echo '<label class="screen-reader-text" for="dotes-fiscal-status">' . esc_html__( 'Filter by fiscal data', 'dotes-fiscal' ) . '</label>';
		echo '<select name="dotes_fiscal_status" id="dotes-fiscal-status">';
		echo '<option value="">' . esc_html__( 'Fiscal data: all', 'dotes-fiscal' ) . '</option>';
		echo '<option value="incomplete"' . selected( $current, 'incomplete', false ) . '>' . esc_html__( 'Missing fiscal data', 'dotes-fiscal' ) . '</option>';
		echo '<option value="complete"' . selected( $current, 'complete', false ) . '>' . esc_html__( 'Fiscal data complete', 'dotes-fiscal' ) . '</option>';
		echo '<option value="no_cclasstrib"' . selected( $current, 'no_cclasstrib', false ) . '>' . esc_html__( 'Without tax classification (IBS/CBS)', 'dotes-fiscal' ) . '</option>';
		echo '</select>';
	}

	/**
	 * Applies the filter to the main query of the list.
	 *
	 * @param WP_Query $query Query.
	 */
	public static function apply_filter( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || 'product' !== $query->get( 'post_type' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- List filter (read only).
		$status = isset( $_GET['dotes_fiscal_status'] ) ? sanitize_key( wp_unslash( $_GET['dotes_fiscal_status'] ) ) : '';
		if ( 'incomplete' === $status ) {
			$ids = Dotes_Fiscal_Catalog::incomplete_ids();
		} elseif ( 'complete' === $status ) {
			$ids = array_keys( array_intersect( Dotes_Fiscal_Catalog::statuses(), array( 'ok' ) ) );
		} elseif ( 'no_cclasstrib' === $status ) {
			$ids = Dotes_Fiscal_Catalog::without_cclasstrib_ids();
		} else {
			return;
		}
		$query->set( 'post__in', $ids ? $ids : array( 0 ) );
	}

	/**
	 * Style of the column.
	 */
	public static function styles() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit-product' !== $screen->id ) {
			return;
		}
		dotes_fiscal_enqueue_products_style();
	}
}
