<?php
/**
 * Optional product list column.
 *
 * @package Sanestly\ConditionManager
 */

namespace Sanestly\ConditionManager\Admin;

use Sanestly\ConditionManager\Condition\ConditionResolver;
use Sanestly\ConditionManager\Support\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Opt-in effective condition column (uses loaded WC product; no custom queries).
 */
final class ProductListColumn {

	/** @var ConditionResolver */
	private $resolver;

	/**
	 * @param ConditionResolver $resolver Resolver.
	 */
	public function __construct( ConditionResolver $resolver ) {
		$this->resolver = $resolver;
	}

	/**
	 * @return void
	 */
	public function register() {
		add_filter( 'manage_edit-product_columns', array( $this, 'add_column' ) );
		add_action( 'manage_product_posts_custom_column', array( $this, 'render_column' ), 10, 2 );
	}

	/**
	 * @return bool
	 */
	private function enabled() {
		$stored = get_option( Sanitizer::OPTION_KEY, array() );
		return is_array( $stored ) && ! empty( $stored['show_product_list_column'] );
	}

	/**
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public function add_column( $columns ) {
		if ( ! $this->enabled() ) {
			return $columns;
		}
		$columns['sncm_condition'] = __( 'Condition', 'sanestly-condition-manager' );
		return $columns;
	}

	/**
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public function render_column( $column, $post_id ) {
		if ( 'sncm_condition' !== $column || ! $this->enabled() ) {
			return;
		}
		if ( ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		$product = wc_get_product( (int) $post_id );
		if ( ! $product ) {
			echo '—';
			return;
		}
		$condition = $this->resolver->resolve( $product );
		echo $condition ? esc_html( $condition->label() ) : '—';
	}
}
