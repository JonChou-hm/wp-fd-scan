<?php
/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://wordpress.org/plugins/simple-product-table-for-woocommerce/
 * @since      1.0.0
 *
 * @package    Sptable
 * @subpackage Sptable/Frontend
 */

namespace SimpleProductTable\Frontend;

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and hooks for the public-facing side.
 *
 * @package    Sptable
 * @subpackage Sptable/Frontend
 * @author     Bluegamediversion <bluegamediversion@gmail.com>
 */
class Frontend {

	/**
	 * The ID of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $plugin_name    The string used to uniquely identify this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param    string $plugin_name    The name of the plugin.
	 * @param    string $version        The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
	}

	/**
	 * Register the stylesheets for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_styles() {
		wp_enqueue_style( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'css/sptable-public.css', array(), $this->version, 'all' );
		wp_enqueue_style( $this->plugin_name . '-datatables', plugin_dir_url( __FILE__ ) . 'css/datatables.min.css', array(), $this->version, 'all' );

		// The Tailwind utilities are only needed where a table is actually shown.
		$post = get_post();
		if ( is_singular() && $post && has_shortcode( $post->post_content, 'sptable' ) ) {
			wp_enqueue_style( $this->plugin_name . '-tailwind', SPTABLE_URL . 'src/assets/css/tailwind.build.css', array(), $this->version, 'all' );
		}
	}

	/**
	 * Register the JavaScript for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_scripts() {
		wp_enqueue_script( $this->plugin_name . '-datatables', plugin_dir_url( __FILE__ ) . 'js/datatables.min.js', array( 'jquery' ), $this->version, true );
		wp_enqueue_script( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'js/sptable-public.js', array( 'jquery' ), $this->version, true );

		$data = array(
			'sptables_ajaxurl' => admin_url( 'admin-ajax.php' ),
			'sptable_nonce'    => wp_create_nonce( 'sptable_add_to_cart_nonce' ),
		);
		wp_localize_script( $this->plugin_name, 'sptable_public_vars', $data );
	}

	/**
	 * Register the [sptable] shortcode.
	 *
	 * @since    1.0.0
	 */
	public static function register_shortcodes() {
		if ( ! is_admin() ) {
			add_shortcode( 'sptable', array( self::class, 'get_product_datatable' ) );
		}
	}

	/**
	 * Render the product datatable for the given shortcode attributes.
	 *
	 * @since    1.0.0
	 * @param    array $atts    Shortcode attributes.
	 * @return   string|void    HTML output or void on early return.
	 */
	public static function get_product_datatable( $atts ) {
		$atts_array = shortcode_atts(
			array(
				'id'       => null,
				'category' => '',
				'tag'      => '',
			),
			$atts
		);

		$sptable_config_post_id = absint( $atts_array['id'] );
		if ( ! $sptable_config_post_id ) {
			return;
		}

		$raw_config = get_post_meta( $sptable_config_post_id, SPTABLE_TABLE_CONFIG, true );

		if ( ! is_array( $raw_config ) || ! isset( $raw_config['table_data'] ) ) {
			return;
		}

		$table_config               = $raw_config;
		$table_config['table_data'] = is_array( $table_config['table_data'] ) ? $table_config['table_data'] : array();

		$products_ids = self::resolve_product_ids( $atts_array, $table_config );
		if ( empty( $products_ids ) ) {
			return;
		}

		$has_cart = false;
		foreach ( $table_config['table_data'] as $config ) {
			if ( 'add_to_cart_btn' === $config['cells'] ) {
				$has_cart = true;
				break;
			}
		}

		// Categories present among the listed products, used to build the filter dropdown.
		$categories = array();
		foreach ( $products_ids as $prod_id ) {
			$terms = get_the_terms( $prod_id, 'product_cat' );
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					$categories[ $term->slug ] = $term->name;
				}
			}
		}
		asort( $categories );

		$settings         = get_option( 'sptable_settings', array() );
		$add_to_cart_text = is_array( $settings ) && ! empty( $settings['add_to_cart_text'] ) ? $settings['add_to_cart_text'] : __( 'Add to cart', 'simple-product-table-for-woocommerce' );

		// A shortcode must return its markup; the rendered content is also built
		// during REST saves, where stray output would corrupt the JSON response.
		ob_start();
		?>
		<div class="sptable-wrap">
			<?php if ( $has_cart ) : ?>
				<div class="sptable-toolbar">
					<button type="button" class="button sptable-bulk-add sptable-bulk-add--top sptable-bg-brand hover:sptable-bg-brand-dark sptable-text-white sptable-border-0 sptable-rounded-lg sptable-px-4 sptable-py-2 sptable-font-semibold sptable-cursor-pointer"><?php esc_html_e( 'Add all to cart', 'simple-product-table-for-woocommerce' ); ?></button>
				</div>
			<?php endif; ?>
			<?php if ( ! empty( $categories ) ) : ?>
				<div class="sptable-filters sptable-mb-3 sptable-flex sptable-items-center sptable-gap-2">
					<label class="sptable-text-sm sptable-text-gray-600"><?php esc_html_e( 'Filter by category', 'simple-product-table-for-woocommerce' ); ?></label>
					<select class="sptable-filter-cat sptable-rounded-lg sptable-border sptable-border-gray-300 sptable-px-3 sptable-py-1.5 sptable-text-sm">
						<option value=""><?php esc_html_e( 'All categories', 'simple-product-table-for-woocommerce' ); ?></option>
						<?php foreach ( $categories as $slug => $name ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $name ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			<?php endif; ?>
			<table id="sptable_datatable" cellspacing="5">
				<thead>
					<tr>
						<?php if ( $has_cart ) : ?>
							<th class="sptable-select-col"><input type="checkbox" class="sptable-check-all" checked /></th>
						<?php endif; ?>
						<?php foreach ( $table_config['table_data'] as $config ) : ?>
							<th><?php echo esc_html( $config['heading'] ); ?></th>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $products_ids as $prod_id ) : ?>
						<?php
						$product = wc_get_product( $prod_id );
						if ( ! $product || ! $product->exists() ) {
							continue;
						}
						$product_permalink = $product->is_visible() ? $product->get_permalink() : '';
						$sptable_row_cats  = array();
						$sptable_row_terms = get_the_terms( $prod_id, 'product_cat' );
						if ( is_array( $sptable_row_terms ) ) {
							foreach ( $sptable_row_terms as $sptable_term ) {
								$sptable_row_cats[] = $sptable_term->slug;
							}
						}
						?>
						<tr data-categories="<?php echo esc_attr( implode( ',', $sptable_row_cats ) ); ?>">
							<?php if ( $has_cart ) : ?>
								<td class="sptable-select-col"><input type="checkbox" class="sptable-row-check" data-product_id="<?php echo esc_attr( $prod_id ); ?>" checked /></td>
							<?php endif; ?>
							<?php foreach ( $table_config['table_data'] as $config ) : ?>
								<?php if ( 'prod_name' === $config['cells'] ) : ?>
									<td class="product-name" data-title="<?php esc_attr_e( 'Product', 'simple-product-table-for-woocommerce' ); ?>">
										<?php if ( $product_permalink ) : ?>
											<a href="<?php echo esc_url( $product_permalink ); ?>"><?php echo esc_html( $product->get_name() ); ?></a>
										<?php else : ?>
											<?php echo esc_html( $product->get_name() ); ?>
										<?php endif; ?>
									</td>
								<?php elseif ( 'add_to_cart_btn' === $config['cells'] ) : ?>
									<td>
										<a href="?add-to-cart=<?php echo esc_attr( $prod_id ); ?>"
											data-quantity="1"
											class="button sptable-add-to-cart sptable-add-to-cart-<?php echo esc_attr( $prod_id ); ?>"
											data-product_id="<?php echo esc_attr( $prod_id ); ?>">
											<?php echo esc_html( $add_to_cart_text ); ?>
										</a>
									</td>
								<?php elseif ( 'prod_thumb' === $config['cells'] ) : ?>
									<td class="product-thumbnail">
										<?php if ( $product_permalink ) : ?>
											<a href="<?php echo esc_url( $product_permalink ); ?>"><?php echo wp_kses_post( $product->get_image( array( 96, 96 ), array( 'class' => 'sptable-w-14 sptable-h-14 sptable-object-cover sptable-rounded-md sptable-block' ) ) ); ?></a>
										<?php else : ?>
											<?php echo wp_kses_post( $product->get_image( array( 96, 96 ), array( 'class' => 'sptable-w-14 sptable-h-14 sptable-object-cover sptable-rounded-md sptable-block' ) ) ); ?>
										<?php endif; ?>
									</td>
								<?php elseif ( 'prod_price' === $config['cells'] ) : ?>
									<td class="product-price" data-title="<?php esc_attr_e( 'Price', 'simple-product-table-for-woocommerce' ); ?>">
										<?php echo wp_kses_post( wc_price( $product->get_price() ) ); ?>
									</td>
								<?php elseif ( 'prod_qty' === $config['cells'] ) : ?>
									<td class="product-quantity" data-title="<?php esc_attr_e( 'Quantity', 'simple-product-table-for-woocommerce' ); ?>">
										<?php if ( $product->is_sold_individually() ) : ?>
											1 <input type="hidden" class="sptable_quantity" name="sptable-quantity" value="1" />
										<?php else : ?>
											<?php
											woocommerce_quantity_input(
												array(
													'input_name'  => 'sptable-quantity',
													'classes'     => 'sptable_quantity',
													'placeholder' => $prod_id,
												),
												$product,
												true
											);
											?>
										<?php endif; ?>
									</td>
								<?php elseif ( 'prod_sku' === $config['cells'] ) : ?>
									<td class="product-sku" data-title="<?php esc_attr_e( 'SKU', 'simple-product-table-for-woocommerce' ); ?>">
										<?php echo esc_html( $product->get_sku() ); ?>
									</td>
								<?php elseif ( 'prod_short_desc' === $config['cells'] ) : ?>
									<td class="product-short-description">
										<?php echo wp_kses_post( $product->get_short_description() ); ?>
									</td>
								<?php elseif ( 'prod_cat' === $config['cells'] ) : ?>
									<td class="product-category" data-title="<?php esc_attr_e( 'Category', 'simple-product-table-for-woocommerce' ); ?>">
										<?php echo wp_kses_post( wc_get_product_category_list( $product->get_id() ) ); ?>
									</td>
								<?php elseif ( 'prod_stock' === $config['cells'] ) : ?>
									<td class="product-stock" data-title="<?php esc_attr_e( 'Stock status', 'simple-product-table-for-woocommerce' ); ?>">
										<?php echo esc_html( $product->is_in_stock() ? __( 'In stock', 'simple-product-table-for-woocommerce' ) : __( 'Out of stock', 'simple-product-table-for-woocommerce' ) ); ?>
									</td>
								<?php endif; ?>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( $has_cart ) : ?>
				<div class="sptable-sticky-bar sptable-flex sptable-hidden sptable-fixed sptable-bottom-0 sptable-left-0 sptable-right-0 sptable-z-50 sptable-items-center sptable-justify-between sptable-gap-4 sptable-bg-white sptable-border-t sptable-border-gray-200 sptable-shadow-lg sptable-px-5 sptable-py-3">
					<span class="sptable-selected-count sptable-text-sm sptable-font-medium sptable-text-gray-700"></span>
					<button type="button" class="button sptable-bulk-add sptable-bg-brand hover:sptable-bg-brand-dark sptable-text-white sptable-border-0 sptable-rounded-lg sptable-px-5 sptable-py-2.5 sptable-font-semibold sptable-cursor-pointer"><?php esc_html_e( 'Add all to cart', 'simple-product-table-for-woocommerce' ); ?></button>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Handle AJAX add-to-cart request.
	 *
	 * @since    1.0.0
	 */
	public static function add_product_to_cart() {
		check_ajax_referer( 'sptable_add_to_cart_nonce', 'nonce' );

		$product_id  = absint( filter_input( INPUT_POST, 'product_id' ) );
		$product_qty = absint( filter_input( INPUT_POST, 'product_qty' ) );

		if ( ! $product_id || ! $product_qty ) {
			wp_send_json_error( array( 'message' => 'Invalid product data.' ) );
		}

		WC()->cart->add_to_cart( $product_id, $product_qty );
		wp_send_json_success();
	}

	/**
	 * Resolve which product IDs the table shows.
	 *
	 * A category or tag attribute on the shortcode pulls products live from those
	 * terms; otherwise the manually curated product list assigned to the table is used.
	 *
	 * @since    1.2.0
	 * @param    array $atts            Shortcode attributes.
	 * @param    array $table_config    The table configuration.
	 * @return   array
	 */
	private static function resolve_product_ids( $atts, $table_config ) {
		$category = sanitize_text_field( $atts['category'] );
		$tag      = sanitize_text_field( $atts['tag'] );

		if ( '' !== $category || '' !== $tag ) {
			$tax_query = array();
			if ( '' !== $category ) {
				$tax_query[] = array(
					'taxonomy' => 'product_cat',
					'field'    => 'slug',
					'terms'    => array_map( 'trim', explode( ',', $category ) ),
				);
			}
			if ( '' !== $tag ) {
				$tax_query[] = array(
					'taxonomy' => 'product_tag',
					'field'    => 'slug',
					'terms'    => array_map( 'trim', explode( ',', $tag ) ),
				);
			}
			if ( count( $tax_query ) > 1 ) {
				$tax_query['relation'] = 'AND';
			}
			$ids = get_posts(
				array(
					'post_type'   => 'product',
					'post_status' => 'publish',
					'numberposts' => 100,
					'orderby'     => 'title',
					'order'       => 'ASC',
					'fields'      => 'ids',
					'tax_query'   => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				)
			);
			return is_array( $ids ) ? $ids : array();
		}

		if ( ! isset( $table_config['prod_list'] ) ) {
			return array();
		}
		$list = get_post_meta( absint( $table_config['prod_list'] ), 'sptable_prod_list', true );
		return is_array( $list ) ? $list : array();
	}
}
