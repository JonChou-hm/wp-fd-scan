<?php
/**
 * Admin screens: price history page and product meta box.
 *
 * @package LowestPrice30Days
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class LDLP_Admin {

	const PAGE     = 'ldlp-price-history';
	const PER_PAGE = 50;

	/**
	 * Hook into the admin.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'add_meta_boxes_product', array( __CLASS__, 'meta_box' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LDLP_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Submenu under WooCommerce.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Price History', 'lakesidedigital-lowest-price-30-days' ),
			__( 'Price History', 'lakesidedigital-lowest-price-30-days' ),
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'page' )
		);
	}

	/**
	 * Settings link on the plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( LDLP_Settings::url() ) . '">' . esc_html__( 'Settings', 'lakesidedigital-lowest-price-30-days' ) . '</a>' );
		return $links;
	}

	/**
	 * Format a stored price for the admin.
	 *
	 * @param mixed $value Price or null.
	 * @return string
	 */
	private static function money( $value ) {
		return null === $value ? '–' : wp_strip_all_tags( wc_price( (float) $value ) );
	}

	/**
	 * Format a stored UTC date in the site timezone.
	 *
	 * @param string $utc Date in UTC.
	 * @return string
	 */
	private static function date( $utc ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $utc . ' UTC' ) );
	}

	/**
	 * Price history page: latest changes across the shop.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		global $wpdb;
		$table = LDLP_History::table();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$product_id = isset( $_GET['product'] ) ? absint( $_GET['product'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination.
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$offset = ( $paged - 1 ) * self::PER_PAGE;
		if ( $product_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE product_id = %d OR parent_id = %d ORDER BY changed_at DESC, id DESC LIMIT %d OFFSET %d', $table, $product_id, $product_id, self::PER_PAGE + 1, $offset ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY changed_at DESC, id DESC LIMIT %d OFFSET %d', $table, self::PER_PAGE + 1, $offset ) );
		}
		$has_next = count( $rows ) > self::PER_PAGE;
		$rows     = array_slice( $rows, 0, self::PER_PAGE );
		$base     = admin_url( 'admin.php?page=' . self::PAGE . ( $product_id ? '&product=' . $product_id : '' ) );
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Price History', 'lakesidedigital-lowest-price-30-days' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( LDLP_Settings::url() ); ?>"><?php esc_html_e( 'Settings', 'lakesidedigital-lowest-price-30-days' ); ?></a>
			<hr class="wp-header-end">
			<p><?php esc_html_e( 'Every price change of your products and variations, newest first. The lowest price shown in the shop is calculated from this history.', 'lakesidedigital-lowest-price-30-days' ); ?></p>
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
				<label for="ldlp-product"><?php esc_html_e( 'Product ID', 'lakesidedigital-lowest-price-30-days' ); ?></label>
				<input type="number" min="0" id="ldlp-product" name="product" value="<?php echo $product_id ? esc_attr( (string) $product_id ) : ''; ?>" class="small-text">
				<?php submit_button( __( 'Filter', 'lakesidedigital-lowest-price-30-days' ), 'secondary', '', false ); ?>
				<?php if ( $product_id ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ); ?>"><?php esc_html_e( 'Show all', 'lakesidedigital-lowest-price-30-days' ); ?></a>
				<?php endif; ?>
			</form>
			<table class="widefat striped" style="margin-top:12px">
				<thead><tr>
					<th><?php esc_html_e( 'Date', 'lakesidedigital-lowest-price-30-days' ); ?></th>
					<th><?php esc_html_e( 'Product', 'lakesidedigital-lowest-price-30-days' ); ?></th>
					<th><?php esc_html_e( 'Price', 'lakesidedigital-lowest-price-30-days' ); ?></th>
					<th><?php esc_html_e( 'Regular price', 'lakesidedigital-lowest-price-30-days' ); ?></th>
					<th><?php esc_html_e( 'Sale price', 'lakesidedigital-lowest-price-30-days' ); ?></th>
					<th><?php esc_html_e( 'Lowest price shown now', 'lakesidedigital-lowest-price-30-days' ); ?></th>
				</tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'No price changes recorded yet. Current prices are recorded in the background shortly after activation.', 'lakesidedigital-lowest-price-30-days' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $row ) : ?>
					<?php $product = wc_get_product( (int) $row->product_id ); ?>
					<tr>
						<td><?php echo esc_html( self::date( $row->changed_at ) ); ?></td>
						<td>
							<?php if ( $product ) : ?>
								<?php $edit_id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id(); ?>
								<a href="<?php echo esc_url( (string) get_edit_post_link( $edit_id ) ); ?>"><?php echo esc_html( $product->get_name() ); ?></a>
								<a href="<?php echo esc_url( add_query_arg( 'product', $edit_id, admin_url( 'admin.php?page=' . self::PAGE ) ) ); ?>" title="<?php esc_attr_e( 'Only this product', 'lakesidedigital-lowest-price-30-days' ); ?>">#<?php echo esc_html( (string) $product->get_id() ); ?></a>
							<?php else : ?>
								#<?php echo esc_html( (string) $row->product_id ); ?>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( self::money( $row->price ) ); ?></td>
						<td><?php echo esc_html( self::money( $row->regular_price ) ); ?></td>
						<td><?php echo esc_html( self::money( $row->sale_price ) ); ?></td>
						<td><?php echo esc_html( $product ? self::lowest_label( $product ) : '–' ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<div class="tablenav"><div class="tablenav-pages">
				<?php if ( $paged > 1 ) : ?>
					<a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $paged - 1, $base ) ); ?>">&laquo; <?php esc_html_e( 'Newer', 'lakesidedigital-lowest-price-30-days' ); ?></a>
				<?php endif; ?>
				<?php if ( $has_next ) : ?>
					<a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $paged + 1, $base ) ); ?>"><?php esc_html_e( 'Older', 'lakesidedigital-lowest-price-30-days' ); ?> &raquo;</a>
				<?php endif; ?>
			</div></div>
			<?php do_action( 'ldlp_history_page_after' ); ?>
		</div>
		<?php
	}

	/**
	 * Text for the lowest price that the shop currently shows for a product.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	private static function lowest_label( $product ) {
		if ( ! $product->is_on_sale() ) {
			return __( 'not on sale', 'lakesidedigital-lowest-price-30-days' );
		}
		$lowest = LDLP_History::lowest_before_reduction( $product, max( 1, (int) apply_filters( 'ldlp_days', LDLP_Settings::days(), $product ) ) );
		if ( null === $lowest ) {
			return 'hide' === get_option( 'ldlp_fallback', 'regular' ) ? __( 'no earlier price (hidden)', 'lakesidedigital-lowest-price-30-days' ) : self::money( $product->get_regular_price() ) . ' ' . __( '(regular price)', 'lakesidedigital-lowest-price-30-days' );
		}
		return self::money( $lowest );
	}

	/**
	 * Meta box on the product edit screen.
	 */
	public static function meta_box() {
		add_meta_box( 'ldlp-history', __( 'Price history', 'lakesidedigital-lowest-price-30-days' ), array( __CLASS__, 'render_meta_box' ), 'product', 'side', 'default' );
	}

	/**
	 * Meta box content: last changes and the lowest price shown now.
	 *
	 * @param WP_Post $post Product post.
	 */
	public static function render_meta_box( $post ) {
		$product = wc_get_product( $post->ID );
		if ( ! $product ) {
			return;
		}
		$items = $product->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $product->get_children() ) ) : array( $product );
		foreach ( array_slice( $items, 0, 10 ) as $item ) {
			$rows = array_reverse( array_slice( LDLP_History::rows( $item->get_id() ), -5 ) );
			if ( count( $items ) > 1 ) {
				echo '<p><strong>' . esc_html( wc_get_formatted_variation( $item, true, false ) ) . '</strong></p>';
			}
			echo '<p>' . esc_html__( 'Lowest price shown now:', 'lakesidedigital-lowest-price-30-days' ) . ' ' . esc_html( self::lowest_label( $item ) ) . '</p>';
			if ( $rows ) {
				echo '<ul style="margin-top:0">';
				foreach ( $rows as $row ) {
					echo '<li>' . esc_html( self::date( $row->changed_at ) . ': ' . self::money( $row->price ) ) . '</li>';
				}
				echo '</ul>';
			}
		}
		/**
		 * Fires at the end of the price history meta box.
		 *
		 * @param WC_Product $product Product.
		 */
		do_action( 'ldlp_meta_box_after', $product );
		echo '<p><a href="' . esc_url( add_query_arg( 'product', $product->get_id(), admin_url( 'admin.php?page=' . self::PAGE ) ) ) . '">' . esc_html__( 'Full history', 'lakesidedigital-lowest-price-30-days' ) . '</a></p>';
	}
}
