<?php
/**
 * The MultiVendo page in wp-admin.
 *
 * @package MultiVendo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Connect the store, open the dashboard, check the setup, and the storefront
 * settings. Only users who manage WooCommerce see any of it.
 */
class MultiVendo_Admin {

	const PAGE = 'multivendo';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_multivendo_open', array( __CLASS__, 'open_dashboard' ) );
		add_action( 'admin_post_multivendo_save_settings', array( __CLASS__, 'save_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MULTIVENDO_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu() {
		add_menu_page(
			__( 'MultiVendo', 'multivendo' ),
			__( 'MultiVendo', 'multivendo' ),
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'render' ),
			'dashicons-store',
			56
		);
	}

	/**
	 * @param array<int, string> $links Plugin row links.
	 * @return array<int, string>
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ), esc_html__( 'Settings', 'multivendo' ) )
		);

		return $links;
	}

	/**
	 * Sign the dashboard link at the moment of the click (it works once and
	 * only for a few minutes) and send the administrator there.
	 */
	public static function open_dashboard() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to open MultiVendo.', 'multivendo' ), 403 );
		}

		check_admin_referer( 'multivendo_open' );

		$url = MultiVendo_Connection::dashboard_url();

		if ( '' === $url ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
			exit;
		}

		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the MultiVendo dashboard is on its own domain.
		exit;
	}

	public static function save_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'multivendo' ), 403 );
		}

		check_admin_referer( 'multivendo_save_settings' );

		update_option(
			'multivendo_settings',
			array( 'show_sold_by' => ! empty( $_POST['show_sold_by'] ) ),
			false
		);

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE . '&saved=1' ) );
		exit;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$connection = MultiVendo_Connection::get();
		$checks     = MultiVendo_Diagnostics::run();
		$settings   = MultiVendo_Storefront::settings();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'MultiVendo', 'multivendo' ); ?></h1>

			<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'multivendo' ); ?></p></div>
			<?php endif; ?>

			<div class="card" style="max-width: 720px;">
				<?php if ( $connection ) : ?>
					<h2><?php esc_html_e( 'Your marketplace is connected', 'multivendo' ); ?></h2>
					<p>
						<?php
						printf(
							/* translators: %s: date the store was connected. */
							esc_html__( 'Connected on %s. Sellers, products, orders, commissions and payouts are managed in the MultiVendo dashboard.', 'multivendo' ),
							esc_html( wp_date( get_option( 'date_format' ), (int) $connection['connected_at'] ) )
						);
						?>
					</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" target="_blank" style="display:inline-block;margin-right:8px;">
						<input type="hidden" name="action" value="multivendo_open">
						<?php wp_nonce_field( 'multivendo_open' ); ?>
						<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Open MultiVendo dashboard', 'multivendo' ); ?></button>
					</form>
					<a class="button button-hero" href="<?php echo esc_url( MultiVendo_Connection::connect_url() ); ?>"><?php esc_html_e( 'Reconnect', 'multivendo' ); ?></a>
				<?php else : ?>
					<h2><?php esc_html_e( 'Connect your store', 'multivendo' ); ?></h2>
					<p><?php esc_html_e( 'WooCommerce will ask you to give MultiVendo read and write access to products and orders. Your catalog and the last 30 days of orders are then imported, and you land in your marketplace dashboard.', 'multivendo' ); ?></p>
					<a class="button button-primary button-hero" href="<?php echo esc_url( MultiVendo_Connection::connect_url() ); ?>"><?php esc_html_e( 'Connect to MultiVendo', 'multivendo' ); ?></a>
				<?php endif; ?>
			</div>

			<h2><?php esc_html_e( 'Storefront', 'multivendo' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="multivendo_save_settings">
				<?php wp_nonce_field( 'multivendo_save_settings' ); ?>
				<label>
					<input type="checkbox" name="show_sold_by" value="1" <?php checked( $settings['show_sold_by'] ); ?>>
					<?php esc_html_e( 'Show "Sold by" with the seller\'s store name on seller products', 'multivendo' ); ?>
				</label>
				<?php submit_button( __( 'Save', 'multivendo' ), 'secondary', 'submit', false ); ?>
			</form>

			<h2><?php esc_html_e( 'Setup check', 'multivendo' ); ?></h2>
			<table class="widefat striped" style="max-width: 720px;">
				<tbody>
				<?php foreach ( $checks as $check ) : ?>
					<tr>
						<td style="width:28px;"><span class="dashicons <?php echo esc_attr( $check['ok'] ? 'dashicons-yes-alt' : 'dashicons-warning' ); ?>" style="color:<?php echo esc_attr( $check['ok'] ? '#008a20' : '#b32d2e' ); ?>"></span></td>
						<td><strong><?php echo esc_html( $check['label'] ); ?></strong><br><?php echo esc_html( $check['detail'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<p style="max-width:720px;"><?php esc_html_e( 'Contacting support? Copy this report into your message:', 'multivendo' ); ?></p>
			<textarea readonly rows="8" class="large-text code" style="max-width:720px;" onclick="this.select();"><?php echo esc_textarea( MultiVendo_Diagnostics::report( $checks ) ); ?></textarea>
		</div>
		<?php
	}
}
