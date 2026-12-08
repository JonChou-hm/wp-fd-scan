<?php
/**
 * Dependency checker.
 *
 * @package    AuctionVibe
 * @subpackage AuctionVibe/includes
 */

namespace Auctvibe;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class AUCTVIBE_Dependencies {


	/**
	 * Check if WooCommerce is active.
	 *
	 * @return bool
	 */
	public function check_woocommerce() {
		// A simple and reliable way to check for WooCommerce
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Display admin notice with 1-click install/activate.
	 */
	public function woocommerce_missing_notice() {
		if ( $this->check_woocommerce() ) {
			return;
		}
		$screen = get_current_screen();
		if ( isset( $screen->parent_file ) && 'plugins.php' === $screen->parent_file && 'update' === $screen->id ) {
			return; // Hide notice on update screen to prevent issues
		}

		$plugin_slug = 'woocommerce';
		$plugin_file = 'woocommerce/woocommerce.php';
		$installed   = file_exists( WP_PLUGIN_DIR . '/' . $plugin_file );

		if ( $installed ) {
			$url         = wp_nonce_url( self_admin_url( 'plugins.php?action=activate&plugin=' . $plugin_file ), 'activate-plugin_' . $plugin_file );
			$button_text = __( 'Activate WooCommerce', 'auctionvibe-for-woocommerce' );
		} else {
			$url         = wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=' . $plugin_slug ), 'install-plugin_' . $plugin_slug );
			$button_text = __( 'Install WooCommerce', 'auctionvibe-for-woocommerce' );
		}

		?>
		<div class="notice notice-error is-dismissible">
			<p>
				<strong><?php esc_html_e( 'AuctionVibe Requires WooCommerce', 'auctionvibe-for-woocommerce' ); ?></strong><br>
		<?php esc_html_e( 'Please install and activate WooCommerce for AuctionVibe to function correctly.', 'auctionvibe-for-woocommerce' ); ?>
			</p>
			<p>
				<a href="<?php echo esc_url( $url ); ?>" class="button button-primary">
		<?php echo esc_html( $button_text ); ?>
				</a>
			</p>
		</div>
		<?php
	}
}
