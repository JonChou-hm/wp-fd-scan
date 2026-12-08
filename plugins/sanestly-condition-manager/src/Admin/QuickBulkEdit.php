<?php
/**
 * Quick Edit and Bulk Edit for parent products.
 *
 * @package Sanestly\ConditionManager
 */

namespace Sanestly\ConditionManager\Admin;

use Sanestly\ConditionManager\Condition\ConditionMeta;
use Sanestly\ConditionManager\Condition\ConditionRegistry;
use Sanestly\ConditionManager\Support\Sanitizer;
use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * Parent-only list-table editing.
 */
final class QuickBulkEdit {

	/** @var ConditionRegistry */
	private $registry;

	/** @var ConditionMeta */
	private $meta;

	/** @var Sanitizer */
	private $sanitizer;

	/**
	 * @param ConditionRegistry $registry Registry.
	 * @param ConditionMeta     $meta     Meta.
	 * @param Sanitizer         $sanitizer Sanitizer.
	 */
	public function __construct( ConditionRegistry $registry, ConditionMeta $meta, Sanitizer $sanitizer ) {
		$this->registry  = $registry;
		$this->meta      = $meta;
		$this->sanitizer = $sanitizer;
	}

	/**
	 * @return void
	 */
	public function register() {
		add_action( 'woocommerce_product_quick_edit_end', array( $this, 'render_quick_edit' ) );
		add_action( 'woocommerce_product_bulk_edit_end', array( $this, 'render_bulk_edit' ) );
		add_action( 'woocommerce_product_quick_edit_save', array( $this, 'save_quick_edit' ) );
		add_action( 'woocommerce_product_bulk_edit_save', array( $this, 'save_bulk_edit' ) );
		add_action( 'manage_product_posts_custom_column', array( $this, 'output_row_data' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_script' ) );
	}

	/**
	 * @return void
	 */
	public function render_quick_edit() {
		$this->render_select( 'sncm_condition_quick', false );
		wp_nonce_field( 'sncm_quick_edit_condition', 'sncm_quick_edit_nonce' );
	}

	/**
	 * @return void
	 */
	public function render_bulk_edit() {
		$this->render_select( 'sncm_condition_bulk', true );
		wp_nonce_field( 'sncm_bulk_edit_condition', 'sncm_bulk_edit_nonce' );
	}

	/**
	 * @param string $name      Field name.
	 * @param bool   $bulk_mode Include no-change option.
	 * @return void
	 */
	private function render_select( $name, $bulk_mode ) {
		$options = array();
		if ( $bulk_mode ) {
			$options[ Sanitizer::BULK_NO_CHANGE ] = __( '— No change —', 'sanestly-condition-manager' );
		}
		$options['']     = __( 'Use store default', 'sanestly-condition-manager' );
		$options['none'] = __( 'No condition', 'sanestly-condition-manager' );
		foreach ( $this->registry->all() as $condition ) {
			$options[ $condition->key() ] = $condition->label();
		}
		echo '<div class="inline-edit-group sncm-quick-bulk-condition">';
		echo '<label class="alignleft"><span class="title">' . esc_html__( 'Condition', 'sanestly-condition-manager' ) . '</span>';
		echo '<select name="' . esc_attr( $name ) . '" class="' . esc_attr( $name ) . '">';
		foreach ( $options as $value => $label ) {
			$is_selected = ( $bulk_mode && Sanitizer::BULK_NO_CHANGE === $value );
			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( (string) $value ),
				$is_selected ? ' selected="selected"' : '',
				esc_html( $label )
			);
		}
		echo '</select></label></div>';
	}

	/**
	 * Hidden data attribute source for Quick Edit JS (stored override, not effective).
	 *
	 * @param string $column Column name.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public function output_row_data( $column, $post_id ) {
		if ( 'name' !== $column ) {
			return;
		}
		if ( ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		$product = wc_get_product( (int) $post_id );
		if ( ! $product instanceof WC_Product || $product->is_type( 'variation' ) ) {
			return;
		}
		$raw = $this->meta->get_raw( $product );
		$val = '';
		if ( 'none' === $raw ) {
			$val = 'none';
		} elseif ( $raw && $this->registry->has( $raw ) ) {
			$val = $raw;
		}
		echo '<div class="sncm-condition-row-data" data-sncm-condition="' . esc_attr( $val ) . '" style="display:none"></div>';
	}

	/**
	 * @param string $hook Hook suffix.
	 * @return void
	 */
	public function enqueue_admin_script( $hook ) {
		if ( 'edit.php' !== $hook ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
		if ( 'product' !== $post_type ) {
			return;
		}
		$path = SNCM_PATH . 'assets/js/admin-quick-edit.js';
		if ( ! is_readable( $path ) ) {
			return;
		}
		wp_enqueue_script(
			'sncm-admin-quick-edit',
			SNCM_URL . 'assets/js/admin-quick-edit.js',
			array( 'jquery', 'inline-edit-post' ),
			SNCM_VERSION,
			true
		);
	}

	/**
	 * @param WC_Product $product Product.
	 * @return void
	 */
	public function save_quick_edit( $product ) {
		if ( ! $product instanceof WC_Product || $product->is_type( 'variation' ) ) {
			return;
		}
		$product_id = (int) $product->get_id();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_REQUEST['sncm_quick_edit_nonce'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_REQUEST['sncm_quick_edit_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'sncm_quick_edit_condition' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $product_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
		$posted = isset( $_REQUEST['sncm_condition_quick'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['sncm_condition_quick'] ) ) : '';
		$value  = $this->sanitizer->sanitize_parent_write( $posted );
		$this->meta->write( $product, $value );
		$product->save();
	}

	/**
	 * @param WC_Product $product Product.
	 * @return void
	 */
	public function save_bulk_edit( $product ) {
		if ( ! $product instanceof WC_Product || $product->is_type( 'variation' ) ) {
			return;
		}
		$product_id = (int) $product->get_id();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_REQUEST['sncm_bulk_edit_nonce'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_REQUEST['sncm_bulk_edit_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'sncm_bulk_edit_condition' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $product_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
		$posted = isset( $_REQUEST['sncm_condition_bulk'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['sncm_condition_bulk'] ) ) : Sanitizer::BULK_NO_CHANGE;
		$value  = $this->sanitizer->sanitize_bulk_write( $posted );
		if ( false === $value ) {
			return;
		}
		$this->meta->write( $product, $value );
		$product->save();
	}
}
