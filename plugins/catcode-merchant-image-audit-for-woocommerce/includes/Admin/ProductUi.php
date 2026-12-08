<?php
/**
 * Products list column and a box on the product edit screen.
 *
 * @package CatcodeMia
 */

namespace CatcodeMia\Admin;

use CatcodeMia\Core\Csv;
use CatcodeMia\Core\Scanner;
use CatcodeMia\Core\Settings;
use CatcodeMia\Core\Store;

defined( 'ABSPATH' ) || exit;

class ProductUi {

	/** @var array<int,string>|null */
	private $verdicts = null;

	public function register(): void {
		add_filter( 'manage_edit-product_columns', array( $this, 'columns' ), 30 );
		add_action( 'manage_product_posts_custom_column', array( $this, 'column' ), 10, 2 );
		add_action( 'add_meta_boxes_product', array( $this, 'meta_box' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'column_css' ) );
	}

	/**
	 * @param mixed $columns Columns.
	 * @return mixed
	 */
	public function columns( $columns ) {
		if ( ! is_array( $columns ) || ! Scanner::has_results() ) {
			return $columns;
		}
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'thumb' === $key ) {
				$out['catcode_mia'] = __( 'Google image', 'catcode-merchant-image-audit-for-woocommerce' );
			}
		}
		if ( ! isset( $out['catcode_mia'] ) ) {
			$out['catcode_mia'] = __( 'Google image', 'catcode-merchant-image-audit-for-woocommerce' );
		}
		return $out;
	}

	/**
	 * @param mixed $column  Column key.
	 * @param mixed $post_id Product ID.
	 */
	public function column( $column, $post_id ): void {
		if ( 'catcode_mia' !== $column ) {
			return;
		}
		if ( null === $this->verdicts ) {
			global $wp_query;
			$ids            = ( $wp_query && is_array( $wp_query->posts ) ) ? wp_list_pluck( $wp_query->posts, 'ID' ) : array( (int) $post_id );
			$this->verdicts = Store::verdicts_of( $ids );
		}
		$v = isset( $this->verdicts[ (int) $post_id ] ) ? $this->verdicts[ (int) $post_id ] : '';
		if ( '' === $v ) {
			echo '<span class="catcode-mia-col">–</span>';
			return;
		}
		$short = array(
			'ok'      => __( 'OK', 'catcode-merchant-image-audit-for-woocommerce' ),
			'fixable' => __( 'Small, large in gallery', 'catcode-merchant-image-audit-for-woocommerce' ),
			'small'   => __( 'Too small', 'catcode-merchant-image-audit-for-woocommerce' ),
			'bad'     => __( 'Unusable', 'catcode-merchant-image-audit-for-woocommerce' ),
			'none'    => __( 'No image', 'catcode-merchant-image-audit-for-woocommerce' ),
		);
		echo '<span class="catcode-mia-col catcode-mia-col--' . esc_attr( $v ) . '">' . esc_html( isset( $short[ $v ] ) ? $short[ $v ] : $v ) . '</span>';
	}

	/** @param string $hook Current admin page. */
	public function column_css( $hook ): void {
		if ( 'edit.php' !== $hook ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'edit-product' !== $screen->id ) {
			return;
		}
		wp_register_style( 'catcode-mia-products', false, array(), CATCODE_MIA_VERSION );
		wp_enqueue_style( 'catcode-mia-products' );
		wp_add_inline_style( 'catcode-mia-products', '.column-catcode_mia{width:9em}.catcode-mia-col--ok{color:#0f5b23}.catcode-mia-col--fixable{color:#996800}.catcode-mia-col--small,.catcode-mia-col--bad,.catcode-mia-col--none{color:#b32d2e;font-weight:600}' );
	}

	public function meta_box(): void {
		add_meta_box( 'catcode-mia', __( 'Image size for Google', 'catcode-merchant-image-audit-for-woocommerce' ), array( $this, 'render_box' ), 'product', 'side', 'low' );
	}

	/** @param \WP_Post $post Product post. */
	public function render_box( $post ): void {
		$pid = (int) $post->ID;
		if ( ! Scanner::has_results() ) {
			echo '<p>' . esc_html__( 'Run the audit once to see here whether the images of this product are large enough for Google Merchant Center.', 'catcode-merchant-image-audit-for-woocommerce' ) . '</p>';
			echo '<p><a href="' . esc_url( Page::url() ) . '">' . esc_html__( 'Merchant Image Audit', 'catcode-merchant-image-audit-for-woocommerce' ) . '</a></p>';
			return;
		}
		$verdicts = Store::verdicts_of( array( $pid ) );
		if ( ! isset( $verdicts[ $pid ] ) ) {
			echo '<p>' . esc_html__( 'Not checked yet: the product is checked when it is saved with a status the audit covers.', 'catcode-merchant-image-audit-for-woocommerce' ) . '</p>';
			return;
		}
		$labels = Csv::verdict_labels();
		echo '<p><strong>' . esc_html( isset( $labels[ $verdicts[ $pid ] ] ) ? $labels[ $verdicts[ $pid ] ] : $verdicts[ $pid ] ) . '</strong></p>';
		echo '<p class="description">' . esc_html(
			sprintf(
				/* translators: 1: minimum width, 2: minimum height. */
				__( 'Minimum %1$d×%2$d px for every image Google gets.', 'catcode-merchant-image-audit-for-woocommerce' ),
				Settings::min_width(),
				Settings::min_height()
			)
		) . '</p>';
		$items = array_values(
			array_filter(
				Store::items_of_product( $pid ),
				static function ( $row ) {
					return 'variable' !== $row['ptype'];
				}
			)
		);
		if ( 1 === count( $items ) ) {
			$statuses = Csv::status_labels();
			$roles    = Csv::role_labels();
			$images   = Store::images_for( $items );
			echo '<ul class="catcode-mia-box">';
			foreach ( Csv::rows_for_item( $items[0], isset( $images[ $pid ] ) ? $images[ $pid ] : array() ) as $img ) {
				echo '<li>' . esc_html(
					sprintf(
						'%1$s: %2$d×%3$d — %4$s',
						isset( $roles[ $img['_slot'] ] ) ? $roles[ $img['_slot'] ] : $img['_slot'],
						(int) $img['width'],
						(int) $img['height'],
						isset( $statuses[ $img['status'] ] ) ? $statuses[ $img['status'] ] : $img['status']
					)
				) . '</li>';
			}
			echo '</ul>';
		} elseif ( count( $items ) > 1 ) {
			$counts = array();
			foreach ( $items as $row ) {
				$counts[ $row['verdict'] ] = isset( $counts[ $row['verdict'] ] ) ? $counts[ $row['verdict'] ] + 1 : 1;
			}
			echo '<ul class="catcode-mia-box">';
			foreach ( $counts as $verdict => $n ) {
				echo '<li>' . esc_html( ( isset( $labels[ $verdict ] ) ? $labels[ $verdict ] : $verdict ) . ': ' . number_format_i18n( $n ) ) . '</li>';
			}
			echo '</ul>';
		}
		echo '<p><a href="' . esc_url( Page::url( 'list', array( 'filter' => 'all' ) ) ) . '">' . esc_html__( 'Details in the audit', 'catcode-merchant-image-audit-for-woocommerce' ) . '</a></p>';
	}
}
