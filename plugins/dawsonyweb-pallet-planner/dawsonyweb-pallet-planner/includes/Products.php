<?php
namespace DWPP;

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text JSON errors are encoded by REST and escaped by the workspace; HTML entities would corrupt the message.

/** Optional WooCommerce packing profiles, using WooCommerce CRUD for products and variations. */
final class Products {
	public const META = '_dwpp_carton';
	public static function boot(): void {
		add_action( 'woocommerce_product_options_shipping', array( self::class, 'fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( self::class, 'save_fields' ) );
		add_filter( 'post_row_actions', array( self::class, 'action_link' ), 10, 2 );
	}
	public static function fields(): void {
		if ( ! Plugin::allowed() ) {
			return; }
		echo '<div class="options_group"><p class="form-field"><strong>' . esc_html__( 'Pallet packing', 'dawsonyweb-pallet-planner' ) . '</strong><br>' . esc_html__( 'Optional outside measurements of one packed carton. Leave all measurements blank to use the product shipping dimensions and weight. Variations inherit this carton profile from their parent.', 'dawsonyweb-pallet-planner' ) . '</p>';
		wp_nonce_field( 'dwpp_product_carton', 'dwpp_carton_nonce' );
		global $product_object;
		$value = $product_object ? (array) $product_object->get_meta( self::META ) : array();
		foreach ( array(
			'width'            => __( 'Carton width (mm)', 'dawsonyweb-pallet-planner' ),
			'length'           => __( 'Carton length (mm)', 'dawsonyweb-pallet-planner' ),
			'height'           => __( 'Carton height (mm)', 'dawsonyweb-pallet-planner' ),
			'weight'           => __( 'Packed weight (kg)', 'dawsonyweb-pallet-planner' ),
			'units_per_carton' => __( 'Products per carton', 'dawsonyweb-pallet-planner' ),
		) as $key => $label ) {
			woocommerce_wp_text_input(
				array(
					'id'                => 'dwpp_' . $key,
					'label'             => $label,
					'type'              => 'number',
					'value'             => $value[ $key ] ?? '',
					'custom_attributes' => array(
						'min'  => 'units_per_carton' === $key ? 1 : ( 'weight' === $key ? 0.001 : 10 ),
						'max'  => 'units_per_carton' === $key ? 10000 : ( 'weight' === $key ? 2000 : 3000 ),
						'step' => 'units_per_carton' === $key ? 1 : 0.001,
					),
				)
			);
		}
		woocommerce_wp_checkbox(
			array(
				'id'    => 'dwpp_no_stack',
				'label' => __( 'Do not stack on top', 'dawsonyweb-pallet-planner' ),
				'value' => isset( $value['stackable'] ) && ! $value['stackable'] ? 'yes' : 'no',
			)
		);
		woocommerce_wp_checkbox(
			array(
				'id'    => 'dwpp_no_rotate',
				'label' => __( 'Keep carton orientation', 'dawsonyweb-pallet-planner' ),
				'value' => isset( $value['rotatable'] ) && ! $value['rotatable'] ? 'yes' : 'no',
			)
		);
		echo '</div>';
	}
	public static function save_fields( \WC_Product $product ): void {
		if ( ! Plugin::allowed() || ! current_user_can( 'edit_product', $product->get_id() ) || ! isset( $_POST['dwpp_carton_nonce'] ) || ! is_string( $_POST['dwpp_carton_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['dwpp_carton_nonce'] ) ), 'dwpp_product_carton' ) ) {
			return; }
		$values = array();
		foreach ( array( 'width', 'length', 'height', 'weight', 'units_per_carton' ) as $key ) {
			$values[ $key ] = isset( $_POST[ 'dwpp_' . $key ] ) && is_string( $_POST[ 'dwpp_' . $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'dwpp_' . $key ] ) ) : ''; }
		if ( '' === implode( '', $values ) ) {
			$product->delete_meta_data( self::META );
			return; }
		try {
			$labels = array(
				'width'  => __( 'Carton width', 'dawsonyweb-pallet-planner' ),
				'length' => __( 'Carton length', 'dawsonyweb-pallet-planner' ),
				'height' => __( 'Carton height', 'dawsonyweb-pallet-planner' ),
			);
			foreach ( array( 'width', 'length', 'height' ) as $key ) {
				$values[ $key ] = round( Planner::numeric( $values[ $key ], $labels[ $key ], 10, 3000 ), 1 ); }
			$values['weight'] = round( Planner::numeric( $values['weight'], __( 'Packed weight', 'dawsonyweb-pallet-planner' ), 0.001, 2000 ), 3 );
			$n                = Planner::numeric( '' === $values['units_per_carton'] ? 1 : $values['units_per_carton'], __( 'Products per carton', 'dawsonyweb-pallet-planner' ), 1, 10000 );
			if ( floor( $n ) !== $n ) {
				throw new \InvalidArgumentException( __( 'Products per carton must be a whole number.', 'dawsonyweb-pallet-planner' ) ); }
			$values['units_per_carton'] = (int) $n;
			$values['stackable']        = empty( $_POST['dwpp_no_stack'] );
			$values['rotatable']        = empty( $_POST['dwpp_no_rotate'] );
			$product->update_meta_data( self::META, $values );
		} catch ( \InvalidArgumentException $e ) {
			\WC_Admin_Meta_Boxes::add_error( esc_html( $e->getMessage() ) . ' ' . esc_html__( 'The previous pallet packing profile has been kept.', 'dawsonyweb-pallet-planner' ) ); }
	}
	public static function action_link( array $links, \WP_Post $post ): array {
		if ( 'product' === $post->post_type && Plugin::allowed() && current_user_can( 'edit_product', $post->ID ) ) {
			$product            = wc_get_product( $post->ID );
			$query              = $product && $product->is_type( 'variable' ) ? array( 'product_search' => wp_strip_all_tags( $product->get_name() ) ) : array( 'product_id' => $post->ID );
			$links['dwpp_plan'] = '<a href="' . esc_url(
				add_query_arg(
					array_merge( array( 'page' => Plugin::PAGE ), $query ),
					admin_url( 'admin.php' )
				)
			) . '">' . esc_html__( 'Plan a pallet', 'dawsonyweb-pallet-planner' ) . '</a>'; }
		return $links;
	}
	public static function data( \WC_Product $product ): array {
		if ( ! current_user_can( 'edit_product', $product->get_id() ) ) {
			throw new \InvalidArgumentException( __( 'You cannot read that product packing profile.', 'dawsonyweb-pallet-planner' ) ); }
		if ( $product->is_virtual() || ! $product->is_type( array( 'simple', 'variation' ) ) ) {
			throw new \InvalidArgumentException( __( 'Choose a physical simple product or a specific variation.', 'dawsonyweb-pallet-planner' ) ); }
		$profile = $product->get_meta( self::META );
		if ( ( ! is_array( $profile ) || ! $profile ) && $product->get_parent_id() ) {
			$parent  = wc_get_product( $product->get_parent_id() );
			$profile = $parent ? $parent->get_meta( self::META ) : null; }
		$custom = is_array( $profile ) && isset( $profile['width'], $profile['length'], $profile['height'], $profile['weight'] );
		$c      = $custom ? $profile : array(
			'width'            => wc_get_dimension( (float) $product->get_width(), 'mm' ),
			'length'           => wc_get_dimension( (float) $product->get_length(), 'mm' ),
			'height'           => wc_get_dimension( (float) $product->get_height(), 'mm' ),
			'weight'           => wc_get_weight( (float) $product->get_weight(), 'kg' ),
			'units_per_carton' => 1,
			'stackable'        => true,
			'rotatable'        => true,
		);
		$labels = array(
			'width'  => __( 'Product width (mm)', 'dawsonyweb-pallet-planner' ),
			'length' => __( 'Product length (mm)', 'dawsonyweb-pallet-planner' ),
			'height' => __( 'Product height (mm)', 'dawsonyweb-pallet-planner' ),
		);
		foreach ( array( 'width', 'length', 'height' ) as $key ) {
			$c[ $key ] = round( Planner::numeric( $c[ $key ] ?? null, $labels[ $key ], 10, 3000 ), 1 ); }
		$c['weight'] = round( Planner::numeric( $c['weight'] ?? null, __( 'Product packed weight (kg)', 'dawsonyweb-pallet-planner' ), 0.001, 2000 ), 3 );
		return array_merge(
			$c,
			array(
				'product_id' => $product->get_id(),
				'label'      => wp_strip_all_tags( $product->get_name() ),
				'sku'        => $product->get_sku(),
				'quantity'   => 1,
				'source'     => $custom ? __( 'Product packed-carton profile', 'dawsonyweb-pallet-planner' ) : __( 'Product shipping dimensions; assumed one product per carton', 'dawsonyweb-pallet-planner' ),
			)
		);
	}
	public static function row( int $id ): mixed {
		return Routes::attempt(
			static function () use ( $id ) {
				$p = wc_get_product( $id );
				if ( ! $p ) {
					throw new \InvalidArgumentException( __( 'Product not found.', 'dawsonyweb-pallet-planner' ) );
				} return self::data( $p );
			}
		); }
	public static function search( \WP_REST_Request $r ): array {
		$term     = sanitize_text_field( $r['search'] );
		$products = wc_get_products(
			array(
				'limit'  => 20,
				'status' => array( 'publish', 'private', 'draft' ),
				's'      => $term,
				'type'   => array( 'simple', 'variation' ),
			)
		);
		$id       = wc_get_product_id_by_sku( $term );
		if ( $id ) {
			$p = wc_get_product( $id );
			if ( $p ) {
				array_unshift( $products, $p ); }
		}
		$items = array();
		foreach ( $products as $p ) {
			if ( current_user_can( 'edit_product', $p->get_id() ) && ! $p->is_virtual() ) {
				$items[ $p->get_id() ] = array(
					'id'   => $p->get_id(),
					'name' => wp_strip_all_tags( $p->get_name() ),
					'sku'  => $p->get_sku(),
				); }
		}
		return array( 'items' => array_slice( array_values( $items ), 0, 20 ) );
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
