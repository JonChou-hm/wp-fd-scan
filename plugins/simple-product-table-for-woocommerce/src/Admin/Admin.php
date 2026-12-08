<?php
/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://wordpress.org/plugins/simple-product-table-for-woocommerce/
 * @since      1.0.0
 *
 * @package    Sptable
 * @subpackage Sptable/Admin
 */

namespace SimpleProductTable\Admin;

use function SimpleProductTable\Support\sanitize_text_field_array_of_array;

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and hooks for the admin area.
 *
 * @package    Sptable
 * @subpackage Sptable/Admin
 * @author     Bluegamediversion <bluegamediversion@gmail.com>
 */
class Admin {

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
	 * Available cell types for table columns.
	 *
	 * @since    1.0.0
	 * @var      array
	 */
	const CELLS_DATA = array(
		''                => '',
		'add_to_cart_btn' => 'Add to cart',
		'prod_name'       => 'Product Name',
		'prod_thumb'      => 'Thumbnail',
		'prod_price'      => 'Price',
		'prod_qty'        => 'Quantity',
		'prod_sku'        => 'SKU',
		'prod_short_desc' => 'Short description',
		'prod_cat'        => 'Category',
		'prod_stock'      => 'Stock status',
	);

	/**
	 * Option name storing the plugin settings.
	 *
	 * @since    1.2.0
	 * @var      string
	 */
	const SETTINGS_OPTION = 'sptable_settings';

	/**
	 * Settings page slug.
	 *
	 * @since    1.2.0
	 * @var      string
	 */
	const SETTINGS_PAGE = 'sptable-settings';

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param    string $plugin_name    The name of this plugin.
	 * @param    string $version        The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
	}

	/**
	 * Register the stylesheets for the admin area.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_styles() {
		$my_current_screen = get_current_screen();
		if ( ! $my_current_screen ) {
			return;
		}
		if ( false !== strpos( $my_current_screen->id, SPTABLE_CPT_PROD_TABLE ) || false !== strpos( $my_current_screen->id, SPTABLE_CPT_PROD_LIST ) ) {
			wp_enqueue_style( $this->plugin_name . '-select2', plugin_dir_url( __FILE__ ) . 'css/select-css/select2.css', array(), $this->version, 'all' );
			wp_enqueue_style( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'css/sptable-admin.css', array(), $this->version, 'all' );
		}
	}

	/**
	 * Register the JavaScript for the admin area.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_scripts() {
		$my_current_screen = get_current_screen();
		if ( ! $my_current_screen ) {
			return;
		}
		if ( false !== strpos( $my_current_screen->id, SPTABLE_CPT_PROD_TABLE ) || false !== strpos( $my_current_screen->id, SPTABLE_CPT_PROD_LIST ) ) {
			wp_enqueue_script( $this->plugin_name . '-select2', plugin_dir_url( __FILE__ ) . 'js/select-js/select2.full.js', array( 'jquery' ), $this->version, true );
			wp_enqueue_script( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'js/sptable-admin.js', array( 'jquery' ), $this->version, true );

			$data = array(
				'sptables_cells_data' => $this::CELLS_DATA,
			);
			wp_localize_script( $this->plugin_name, 'sptable_vars', $data );
		}
	}

	/**
	 * Register the Product List custom post type.
	 *
	 * @since    1.0.0
	 */
	public static function register_cpt_product_list() {
		$labels = array(
			'name'               => __( 'List', 'simple-product-table-for-woocommerce' ),
			'singular_name'      => __( 'List', 'simple-product-table-for-woocommerce' ),
			'add_new'            => __( 'New list', 'simple-product-table-for-woocommerce' ),
			'add_new_item'       => __( 'New list', 'simple-product-table-for-woocommerce' ),
			'edit_item'          => __( 'Edit list', 'simple-product-table-for-woocommerce' ),
			'new_item'           => __( 'New list', 'simple-product-table-for-woocommerce' ),
			'view_item'          => __( 'View list', 'simple-product-table-for-woocommerce' ),
			'not_found'          => __( 'No product list found', 'simple-product-table-for-woocommerce' ),
			'not_found_in_trash' => __( 'No list in the trash', 'simple-product-table-for-woocommerce' ),
			'menu_name'          => __( 'Lists', 'simple-product-table-for-woocommerce' ),
		);

		$args = array(
			'labels'              => $labels,
			'hierarchical'        => false,
			'description'         => 'Lists',
			'supports'            => array( 'title' ),
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => false,
			'show_in_nav_menus'   => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'has_archive'         => false,
			'query_var'           => false,
			'can_export'          => true,
		);

		register_post_type( SPTABLE_CPT_PROD_LIST, $args );
	}

	/**
	 * Register the Product Table custom post type.
	 *
	 * @since    1.0.0
	 */
	public static function register_cpt_product_table() {
		$labels = array(
			'name'                  => _x( 'Simple Product Table', 'Post Type General Name', 'simple-product-table-for-woocommerce' ),
			'singular_name'         => _x( 'Simple Product Table', 'Post Type Singular Name', 'simple-product-table-for-woocommerce' ),
			'menu_name'             => __( 'Simple Product Table', 'simple-product-table-for-woocommerce' ),
			'name_admin_bar'        => __( 'Simple Product Table', 'simple-product-table-for-woocommerce' ),
			'archives'              => __( 'Archives', 'simple-product-table-for-woocommerce' ),
			'attributes'            => __( 'Attributes', 'simple-product-table-for-woocommerce' ),
			'parent_item_colon'     => __( 'Parent:', 'simple-product-table-for-woocommerce' ),
			'all_items'             => __( 'Product Tables', 'simple-product-table-for-woocommerce' ),
			'add_new_item'          => __( 'Add New Table', 'simple-product-table-for-woocommerce' ),
			'add_new'               => __( 'Add New', 'simple-product-table-for-woocommerce' ),
			'new_item'              => __( 'New', 'simple-product-table-for-woocommerce' ),
			'edit_item'             => __( 'Edit', 'simple-product-table-for-woocommerce' ),
			'update_item'           => __( 'Update', 'simple-product-table-for-woocommerce' ),
			'view_item'             => __( 'View', 'simple-product-table-for-woocommerce' ),
			'view_items'            => __( 'View All', 'simple-product-table-for-woocommerce' ),
			'search_items'          => __( 'Search', 'simple-product-table-for-woocommerce' ),
			'not_found'             => __( 'Not found', 'simple-product-table-for-woocommerce' ),
			'not_found_in_trash'    => __( 'Not found in Trash', 'simple-product-table-for-woocommerce' ),
			'featured_image'        => __( 'Featured Image', 'simple-product-table-for-woocommerce' ),
			'set_featured_image'    => __( 'Set featured image', 'simple-product-table-for-woocommerce' ),
			'remove_featured_image' => __( 'Remove featured image', 'simple-product-table-for-woocommerce' ),
			'use_featured_image'    => __( 'Use as featured image', 'simple-product-table-for-woocommerce' ),
			'insert_into_item'      => __( 'Insert into table', 'simple-product-table-for-woocommerce' ),
			'uploaded_to_this_item' => __( 'Uploaded to this table', 'simple-product-table-for-woocommerce' ),
			'items_list'            => __( 'Tables list', 'simple-product-table-for-woocommerce' ),
			'items_list_navigation' => __( 'Tables list navigation', 'simple-product-table-for-woocommerce' ),
			'filter_items_list'     => __( 'Filter tables list', 'simple-product-table-for-woocommerce' ),
		);

		$args = array(
			'label'               => __( 'Simple Product Table', 'simple-product-table-for-woocommerce' ),
			'description'         => __( 'Create product table', 'simple-product-table-for-woocommerce' ),
			'labels'              => $labels,
			'supports'            => array( 'title' ),
			'hierarchical'        => false,
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'menu_position'       => 5,
			'menu_icon'           => 'dashicons-editor-table',
			'show_in_admin_bar'   => true,
			'show_in_nav_menus'   => false,
			'can_export'          => true,
			'has_archive'         => false,
			'exclude_from_search' => true,
			'publicly_queryable'  => false,
			'capability_type'     => 'post',
			'show_in_rest'        => true,
		);

		register_post_type( SPTABLE_CPT_PROD_TABLE, $args );
	}

	/**
	 * Create admin menu and submenu pages.
	 *
	 * @since    1.0.0
	 */
	public static function add_sptable_menu() {
		$parent_slug = 'edit.php?post_type=' . SPTABLE_CPT_PROD_TABLE;
		add_submenu_page(
			$parent_slug,
			__( 'Products Lists', 'simple-product-table-for-woocommerce' ),
			__( 'Products Lists', 'simple-product-table-for-woocommerce' ),
			'manage_product_terms',
			'edit.php?post_type=' . SPTABLE_CPT_PROD_LIST,
			false
		);
	}

	/**
	 * Add a Shortcode column to the product tables list screen.
	 *
	 * @since    1.2.0
	 * @param    array $columns    Existing columns.
	 * @return   array
	 */
	public function add_shortcode_column( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['sptable_shortcode'] = __( 'Shortcode', 'simple-product-table-for-woocommerce' );
			}
		}
		return $new;
	}

	/**
	 * Render the Shortcode column as a click-to-copy chip, so the shortcode can be
	 * grabbed from the list without opening each table.
	 *
	 * @since    1.2.0
	 * @param    string $column     The column key.
	 * @param    int    $post_id    The post ID.
	 */
	public function render_shortcode_column( $column, $post_id ) {
		if ( 'sptable_shortcode' !== $column ) {
			return;
		}
		$shortcode = '[sptable id="' . absint( $post_id ) . '"]';
		?>
		<button type="button" class="sptable-copy-shortcode" data-shortcode="<?php echo esc_attr( $shortcode ); ?>" title="<?php esc_attr_e( 'Click to copy', 'simple-product-table-for-woocommerce' ); ?>">
			<code><?php echo esc_html( $shortcode ); ?></code>
			<span class="dashicons dashicons-clipboard" aria-hidden="true"></span>
			<span class="sptable-copied" aria-live="polite"><?php esc_html_e( 'Copied!', 'simple-product-table-for-woocommerce' ); ?></span>
		</button>
		<?php
	}

	/**
	 * Register meta boxes for both CPTs.
	 *
	 * @since    1.0.0
	 * @return   void
	 */
	public function get_main_options_metabox() {
		add_meta_box(
			'sptable-options-box',
			__( 'Product Table Configuration', 'simple-product-table-for-woocommerce' ),
			array( $this, 'get_sptable_columns_metabox' ),
			array( SPTABLE_CPT_PROD_TABLE )
		);
		add_meta_box(
			'sptable-product-list-option',
			__( 'Product List', 'simple-product-table-for-woocommerce' ),
			array( $this, 'get_sptable_new_product_list_metabox' ),
			array( SPTABLE_CPT_PROD_LIST )
		);
		add_meta_box(
			'sptable-help-box',
			__( 'How to use', 'simple-product-table-for-woocommerce' ),
			array( $this, 'get_sptable_help_metabox' ),
			array( SPTABLE_CPT_PROD_TABLE ),
			'side'
		);
	}

	/**
	 * Render a short how-to guide for new users on the table screen.
	 *
	 * @since    1.2.0
	 */
	public function get_sptable_help_metabox() {
		?>
		<ol class="sptable-help" style="margin:0 0 10px;padding-left:18px;">
			<li><?php esc_html_e( 'Pick the columns to show on the left (name, price, quantity, add-to-cart…).', 'simple-product-table-for-woocommerce' ); ?></li>
			<li><?php esc_html_e( 'Choose your products: assign a Product List, or pull them in by category/tag from the shortcode.', 'simple-product-table-for-woocommerce' ); ?></li>
			<li><?php esc_html_e( 'Publish, copy the shortcode above, and paste it on any page or post.', 'simple-product-table-for-woocommerce' ); ?></li>
		</ol>

		<p style="margin:0 0 6px;"><strong><?php esc_html_e( 'Shortcode examples', 'simple-product-table-for-woocommerce' ); ?></strong></p>
		<ul style="margin:0;list-style:none;padding:0;">
			<li><code>[sptable id="<?php esc_html_e( 'ID', 'simple-product-table-for-woocommerce' ); ?>"]</code> — <?php esc_html_e( 'your assigned list', 'simple-product-table-for-woocommerce' ); ?></li>
			<li><code>[sptable id="<?php esc_html_e( 'ID', 'simple-product-table-for-woocommerce' ); ?>" category="<?php esc_html_e( 'slug', 'simple-product-table-for-woocommerce' ); ?>"]</code> — <?php esc_html_e( 'products from a category', 'simple-product-table-for-woocommerce' ); ?></li>
			<li><code>[sptable id="<?php esc_html_e( 'ID', 'simple-product-table-for-woocommerce' ); ?>" tag="<?php esc_html_e( 'slug', 'simple-product-table-for-woocommerce' ); ?>"]</code> — <?php esc_html_e( 'products from a tag', 'simple-product-table-for-woocommerce' ); ?></li>
		</ul>

		<p class="description" style="margin-top:10px;"><?php esc_html_e( 'The exact shortcode for this table appears in the configuration box once you publish.', 'simple-product-table-for-woocommerce' ); ?></p>
		<?php
	}

	/**
	 * Render the table configuration meta box.
	 *
	 * @since    1.0.0
	 */
	public function get_sptable_columns_metabox() {
		$post_id            = get_the_ID();
		$raw_meta           = get_post_meta( $post_id, SPTABLE_TABLE_CONFIG, true );
		$table_config       = is_array( $raw_meta ) ? $raw_meta : array();
		$prod_list_selected = isset( $table_config['prod_list'] ) ? $table_config['prod_list'] : null;

		$product_lists = get_posts(
			array(
				'post_type'   => array( SPTABLE_CPT_PROD_LIST ),
				'numberposts' => 100,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);
		$product_lists = is_array( $product_lists ) ? $product_lists : array();
		$is_saved      = ! in_array( get_post_status( $post_id ), array( 'auto-draft', 'new' ), true );
		$has_lists     = ! empty( $product_lists );
		$new_list_url  = admin_url( 'post-new.php?post_type=' . SPTABLE_CPT_PROD_LIST );
		?>

		<?php if ( ! $has_lists ) : ?>
			<div class="notice notice-warning inline" style="margin: 8px 0 12px;">
				<p>
					<?php esc_html_e( 'No product list found. You need to create a product list before configuring a table.', 'simple-product-table-for-woocommerce' ); ?>
					&nbsp;
					<a href="<?php echo esc_url( $new_list_url ); ?>" class="button button-primary">
						<?php esc_html_e( 'Create a product list', 'simple-product-table-for-woocommerce' ); ?>
					</a>
				</p>
			</div>
		<?php endif; ?>

		<form method="POST">
			<div>
				<tr>
					<td>
						<label><strong><?php esc_html_e( 'Shortcode:', 'simple-product-table-for-woocommerce' ); ?></strong></label>
					</td>
					<td>
						<?php if ( $is_saved ) : ?>
							<?php $shortcode = '[sptable id="' . absint( $post_id ) . '"]'; ?>
							<button type="button" class="sptable-copy-shortcode" data-shortcode="<?php echo esc_attr( $shortcode ); ?>" title="<?php esc_attr_e( 'Click to copy', 'simple-product-table-for-woocommerce' ); ?>">
								<code><?php echo esc_html( $shortcode ); ?></code>
								<span class="dashicons dashicons-clipboard" aria-hidden="true"></span>
								<span class="sptable-copied" aria-live="polite"><?php esc_html_e( 'Copied!', 'simple-product-table-for-woocommerce' ); ?></span>
							</button>
						<?php else : ?>
							<em><?php esc_html_e( 'Save the table first to generate the shortcode.', 'simple-product-table-for-woocommerce' ); ?></em>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<td>
						<label>
							<?php esc_html_e( 'Choose product list:', 'simple-product-table-for-woocommerce' ); ?>
							<span class="sptable-tip sptable-tip--dark">
								<span class="dashicons dashicons-editor-help"></span>
								<span class="sptable-tip__bubble"><?php esc_html_e( 'A product list groups the WooCommerce products displayed in this table. Create one from Simple Product Table → Products Lists → Add New.', 'simple-product-table-for-woocommerce' ); ?></span>
							</span>
						</label>
					</td>
					<td>
						<?php if ( $has_lists ) : ?>
							<select name="spt_table_config[prod_list]" required>
								<?php foreach ( $product_lists as $prod_list ) : ?>
									<option value="<?php echo esc_attr( $prod_list->ID ); ?>" <?php selected( (string) $prod_list->ID, $prod_list_selected ); ?>>
										<?php echo esc_html( $prod_list->post_title ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						<?php else : ?>
							<em>—</em>
						<?php endif; ?>
					</td>
				</tr>
			</div>

			<p class="description" style="margin: 10px 0 6px;">
				<?php esc_html_e( 'Each row defines one column in your product table, displayed left to right. Click "Add column" to add a new column.', 'simple-product-table-for-woocommerce' ); ?>
			</p>

			<table id="stptable-form-table">
				<thead>
					<tr>
						<th>
							<span class="sptable-tip" title="<?php esc_attr_e( 'Check to select all rows for bulk deletion.', 'simple-product-table-for-woocommerce' ); ?>">
								<input type="checkbox" class="spt_table_all_ckbx" />
							</span>
						</th>
						<th>
							<?php esc_html_e( 'Column header', 'simple-product-table-for-woocommerce' ); ?>
							<span class="sptable-tip">
								<span class="dashicons dashicons-editor-help"></span>
								<span class="sptable-tip__bubble"><?php esc_html_e( 'The label shown at the top of this column in your table. Example: "Price" or "Add to basket".', 'simple-product-table-for-woocommerce' ); ?></span>
							</span>
						</th>
						<th>
							<?php esc_html_e( 'Display', 'simple-product-table-for-woocommerce' ); ?>
							<span class="sptable-tip">
								<span class="dashicons dashicons-editor-help"></span>
								<span class="sptable-tip__bubble"><?php esc_html_e( 'The product data shown in each cell of this column (name, price, image, quantity or add-to-cart button).', 'simple-product-table-for-woocommerce' ); ?></span>
							</span>
						</th>
					</tr>
				</thead>
				<tbody>
					<?php
					$table_rows = ( isset( $table_config['table_data'] ) && is_array( $table_config['table_data'] ) ) ? $table_config['table_data'] : array();
					foreach ( $table_rows as $key => $conf ) :
						?>
						<tr data-key="<?php echo esc_attr( $key ); ?>">
							<td><input type="checkbox" class="spt_table_record" name="check1" /></td>
							<td><input type="text" class="td_full_input" placeholder="<?php esc_attr_e( 'e.g. Price', 'simple-product-table-for-woocommerce' ); ?>" name="spt_table_config[table_data][<?php echo esc_attr( $key ); ?>][heading]" value="<?php echo esc_attr( $conf['heading'] ); ?>" /></td>
							<td>
								<select class="td_full_input" name="spt_table_config[table_data][<?php echo esc_attr( $key ); ?>][cells]" required>
									<?php foreach ( $this::CELLS_DATA as $cell_key => $cell_val ) : ?>
										<option value="<?php echo esc_attr( $cell_key ); ?>" <?php selected( $cell_key, $conf['cells'] ); ?>>
											<?php echo esc_html( $cell_val ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</form>
		<div style="margin-top: 2%;">
			<button type="button" class="sptable_button sptable_btn_delete delete-row"><?php esc_html_e( 'Delete column', 'simple-product-table-for-woocommerce' ); ?></button>
			<button type="button" class="sptable_button sptable_btn_add add-row"><?php esc_html_e( 'Add column', 'simple-product-table-for-woocommerce' ); ?></button>
		</div>
		<input type="hidden" name="securite_nonce" value="<?php echo esc_attr( wp_create_nonce( 'securite-nonce-sptable' ) ); ?>" />
		<?php
	}

	/**
	 * Render the product list selection meta box.
	 *
	 * @since    1.0.0
	 */
	public function get_sptable_new_product_list_metabox() {
		$products = get_posts(
			array(
				'post_type'   => array( 'product', 'product_variation' ),
				'numberposts' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_numberposts -- Admin-only product selector; limit prevents unbounded queries on large catalogs.
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);

		$post_id           = get_the_ID();
		$raw_prod_list     = get_post_meta( $post_id, 'sptable_prod_list', true );
		$prod_ids_for_list = is_array( $raw_prod_list ) ? $raw_prod_list : array();
		?>
		<form method="POST">
			<table>
				<tr>
					<td><label><?php esc_html_e( 'Product List', 'simple-product-table-for-woocommerce' ); ?></label></td>
					<td>
						<select multiple id="sptable_select_prod_list" name="sptable_prod_list[]" required>
							<?php foreach ( $products as $prod ) : ?>
								<option value="<?php echo esc_attr( $prod->ID ); ?>" <?php echo in_array( (string) $prod->ID, $prod_ids_for_list, true ) ? 'selected' : ''; ?>>
									<?php echo esc_html( $prod->post_title ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
			</table>
		</form>
		<input type="hidden" name="securite_nonce" value="<?php echo esc_attr( wp_create_nonce( 'securite-nonce-product-list-sptable' ) ); ?>" />
		<?php
	}

	/**
	 * Save the table configuration meta on post save.
	 *
	 * @since    1.0.0
	 * @param    int      $post_id    The post ID.
	 * @param    \WP_Post $post       The post object.
	 * @param    bool     $update     Whether this is an update.
	 */
	public function save_table_config_cpt( $post_id, $post, $update ) {
		if ( ! isset( $_POST['securite_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['securite_nonce'] ), 'securite-nonce-sptable' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via sanitize_text_field_array_of_array().
		$to_save = isset( $_POST[ SPTABLE_TABLE_CONFIG ] ) ? sanitize_text_field_array_of_array( wp_unslash( $_POST[ SPTABLE_TABLE_CONFIG ] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		update_post_meta( $post_id, SPTABLE_TABLE_CONFIG, $to_save );
	}

	/**
	 * Save the product list meta on post save.
	 *
	 * @since    1.0.0
	 * @param    int $post_id    The post ID.
	 */
	public function save_product_list_cpt( $post_id ) {
		if ( ! isset( $_POST['securite_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['securite_nonce'] ), 'securite-nonce-product-list-sptable' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via sanitize_text_field_array_of_array().
		$to_save = isset( $_POST['sptable_prod_list'] ) ? sanitize_text_field_array_of_array( wp_unslash( $_POST['sptable_prod_list'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		update_post_meta( $post_id, 'sptable_prod_list', $to_save );
	}

	/**
	 * Add the Settings submenu page under the plugin menu.
	 *
	 * @since    1.2.0
	 */
	public function add_settings_submenu() {
		add_submenu_page(
			'edit.php?post_type=' . SPTABLE_CPT_PROD_TABLE,
			__( 'Settings', 'simple-product-table-for-woocommerce' ),
			__( 'Settings', 'simple-product-table-for-woocommerce' ),
			'manage_options',
			self::SETTINGS_PAGE,
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Load the styling for the settings page only.
	 *
	 * @since    1.2.0
	 * @param    string $hook_suffix    The current admin page.
	 */
	public function enqueue_settings_assets( $hook_suffix ) {
		if ( false === strpos( (string) $hook_suffix, self::SETTINGS_PAGE ) ) {
			return;
		}
		wp_enqueue_style( $this->plugin_name . '-tailwind', SPTABLE_URL . 'src/assets/css/tailwind.build.css', array(), $this->version, 'all' );
	}

	/**
	 * The settings sections listed on the page, top to bottom.
	 *
	 * Add an entry here (plus a matching render_section_* method) to introduce a
	 * new group of settings — it is rendered automatically.
	 *
	 * @since    1.2.0
	 * @return   array
	 */
	private function get_settings_sections() {
		return array(
			'display' => array(
				'title'       => __( 'Display', 'simple-product-table-for-woocommerce' ),
				'description' => __( 'Customize how the product tables appear on your store.', 'simple-product-table-for-woocommerce' ),
			),
			'data'    => array(
				'title'       => __( 'Data & cleanup', 'simple-product-table-for-woocommerce' ),
				'description' => __( 'Choose what happens to your tables and lists when the plugin is removed.', 'simple-product-table-for-woocommerce' ),
			),
		);
	}

	/**
	 * Persist the submitted settings.
	 *
	 * @since    1.2.0
	 * @return   bool    Whether settings were saved.
	 */
	private function maybe_save_settings() {
		if ( ! isset( $_POST['sptable_settings_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['sptable_settings_nonce'] ), 'sptable_save_settings' ) ) {
			return false;
		}

		$settings = get_option( self::SETTINGS_OPTION, array() );
		$settings = is_array( $settings ) ? $settings : array();

		$settings['remove_data_on_uninstall'] = ( isset( $_POST['remove_data_on_uninstall'] ) && 'yes' === $_POST['remove_data_on_uninstall'] ) ? 'yes' : 'no';
		$settings['add_to_cart_text']         = isset( $_POST['add_to_cart_text'] ) ? sanitize_text_field( wp_unslash( $_POST['add_to_cart_text'] ) ) : '';

		update_option( self::SETTINGS_OPTION, $settings );
		return true;
	}

	/**
	 * Render the settings page: a single page listing every section, with one
	 * Save button at the bottom.
	 *
	 * @since    1.2.0
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$saved    = $this->maybe_save_settings();
		$sections = $this->get_settings_sections();

		$settings = get_option( self::SETTINGS_OPTION, array() );
		$settings = is_array( $settings ) ? $settings : array();
		?>
		<div class="wrap">
			<div class="sptable-max-w-3xl sptable-mt-6">

				<div class="sptable-flex sptable-items-center sptable-gap-4 sptable-mb-6">
					<div class="sptable-flex sptable-items-center sptable-justify-center sptable-w-12 sptable-h-12 sptable-rounded-xl sptable-bg-brand sptable-text-white sptable-shadow-md">
						<span class="dashicons dashicons-editor-table" style="font-size:24px;width:24px;height:24px;"></span>
					</div>
					<div>
						<h1 class="sptable-text-2xl sptable-font-bold sptable-text-gray-900 sptable-m-0 sptable-leading-tight"><?php esc_html_e( 'Simple Product Table', 'simple-product-table-for-woocommerce' ); ?></h1>
						<p class="sptable-text-sm sptable-text-gray-500 sptable-m-0"><?php esc_html_e( 'Settings', 'simple-product-table-for-woocommerce' ); ?></p>
					</div>
				</div>

				<?php if ( $saved ) : ?>
					<div class="sptable-flex sptable-items-center sptable-gap-2 sptable-mb-5 sptable-rounded-lg sptable-bg-green-50 sptable-border sptable-border-green-200 sptable-text-green-800 sptable-px-4 sptable-py-3">
						<span class="dashicons dashicons-yes-alt"></span>
						<span class="sptable-text-sm sptable-font-medium"><?php esc_html_e( 'Settings saved.', 'simple-product-table-for-woocommerce' ); ?></span>
					</div>
				<?php endif; ?>

				<form method="post">
					<?php wp_nonce_field( 'sptable_save_settings', 'sptable_settings_nonce' ); ?>

					<div class="sptable-bg-white sptable-rounded-2xl sptable-shadow-sm sptable-border sptable-border-gray-200 sptable-overflow-hidden">
						<?php
						$first = true;
						foreach ( $sections as $key => $section ) :
							?>
							<div class="sptable-px-6 sptable-py-6<?php echo $first ? '' : ' sptable-border-t sptable-border-gray-100'; ?>">
								<h2 class="sptable-text-base sptable-font-semibold sptable-text-gray-900 sptable-m-0"><?php echo esc_html( $section['title'] ); ?></h2>
								<p class="sptable-text-sm sptable-text-gray-500 sptable-mt-1 sptable-mb-0"><?php echo esc_html( $section['description'] ); ?></p>
								<div class="sptable-mt-4">
									<?php $this->render_settings_section( $key, $settings ); ?>
								</div>
							</div>
							<?php
							$first = false;
						endforeach;
						?>

						<div class="sptable-flex sptable-items-center sptable-justify-end sptable-gap-3 sptable-px-6 sptable-py-4 sptable-bg-gray-50 sptable-border-t sptable-border-gray-100">
							<button type="submit" class="sptable-inline-flex sptable-items-center sptable-gap-2 sptable-rounded-lg sptable-bg-brand hover:sptable-bg-brand-dark sptable-text-white sptable-text-sm sptable-font-semibold sptable-px-5 sptable-py-2.5 sptable-no-underline sptable-shadow-sm sptable-transition-colors sptable-border-0 sptable-cursor-pointer">
								<?php esc_html_e( 'Save settings', 'simple-product-table-for-woocommerce' ); ?>
							</button>
						</div>
					</div>
				</form>

			</div>
		</div>
		<?php
	}

	/**
	 * Render the controls for one settings section.
	 *
	 * @since    1.2.0
	 * @param    string $key         The section key.
	 * @param    array  $settings    The stored settings.
	 */
	private function render_settings_section( $key, $settings ) {
		switch ( $key ) {
			case 'display':
				$this->render_section_display( $settings );
				break;
			case 'data':
				$this->render_section_data( $settings );
				break;
		}
	}

	/**
	 * Render the "Display" section.
	 *
	 * @since    1.2.0
	 * @param    array $settings    The stored settings.
	 */
	private function render_section_display( $settings ) {
		$add_to_cart_text = isset( $settings['add_to_cart_text'] ) ? $settings['add_to_cart_text'] : '';
		?>
		<div>
			<label for="sptable_add_to_cart_text" class="sptable-block sptable-text-sm sptable-font-semibold sptable-text-gray-900 sptable-mb-1"><?php esc_html_e( 'Add to cart button text', 'simple-product-table-for-woocommerce' ); ?></label>
			<input type="text" id="sptable_add_to_cart_text" name="add_to_cart_text" value="<?php echo esc_attr( $add_to_cart_text ); ?>" placeholder="<?php esc_attr_e( 'Add to cart', 'simple-product-table-for-woocommerce' ); ?>" class="sptable-w-full sptable-max-w-sm sptable-rounded-lg sptable-border sptable-border-gray-300 sptable-px-3 sptable-py-2 sptable-text-sm" />
			<p class="sptable-text-xs sptable-text-gray-500 sptable-mt-1 sptable-mb-0"><?php esc_html_e( 'Leave empty to use the default label.', 'simple-product-table-for-woocommerce' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Render the "Data & cleanup" section.
	 *
	 * @since    1.2.0
	 * @param    array $settings    The stored settings.
	 */
	private function render_section_data( $settings ) {
		$remove_data = isset( $settings['remove_data_on_uninstall'] ) && 'yes' === $settings['remove_data_on_uninstall'];
		?>
		<div class="sptable-flex sptable-items-start sptable-gap-4 sptable-rounded-xl sptable-border sptable-border-danger/30 sptable-bg-danger-soft sptable-p-4">
			<div class="sptable-flex sptable-items-center sptable-justify-center sptable-w-9 sptable-h-9 sptable-rounded-lg sptable-bg-danger/10 sptable-text-danger sptable-shrink-0">
				<span class="dashicons dashicons-trash"></span>
			</div>
			<div class="sptable-flex-1 sptable-min-w-0">
				<div class="sptable-flex sptable-items-center sptable-justify-between sptable-gap-4">
					<div>
						<p class="sptable-text-sm sptable-font-semibold sptable-text-gray-900 sptable-m-0"><?php esc_html_e( 'Delete all data on uninstall', 'simple-product-table-for-woocommerce' ); ?></p>
						<p class="sptable-text-sm sptable-text-gray-600 sptable-mt-1 sptable-mb-0"><?php esc_html_e( 'When you delete this plugin, permanently remove every product table and product list you created.', 'simple-product-table-for-woocommerce' ); ?></p>
					</div>
					<label class="sptable-relative sptable-inline-flex sptable-items-center sptable-cursor-pointer sptable-shrink-0">
						<input type="checkbox" name="remove_data_on_uninstall" value="yes" class="sptable-peer sptable-sr-only" <?php checked( $remove_data ); ?> />
						<span class="sptable-block sptable-w-12 sptable-h-7 sptable-bg-gray-300 sptable-rounded-full sptable-transition-colors peer-checked:sptable-bg-danger"></span>
						<span class="sptable-absolute sptable-left-1 sptable-top-1 sptable-w-5 sptable-h-5 sptable-bg-white sptable-rounded-full sptable-shadow sptable-transition-transform peer-checked:sptable-translate-x-5"></span>
					</label>
				</div>
				<p class="sptable-flex sptable-items-center sptable-gap-1.5 sptable-text-xs sptable-text-danger-dark sptable-mt-3 sptable-mb-0">
					<span class="dashicons dashicons-warning" style="font-size:14px;width:14px;height:14px;"></span>
					<?php esc_html_e( 'This cannot be undone. Leave it off to keep your data if you reinstall later.', 'simple-product-table-for-woocommerce' ); ?>
				</p>
			</div>
		</div>
		<?php
	}
}
