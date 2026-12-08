<?php
namespace Auctvibe\Admin;

use Auctvibe\AUCTVIBE_Dependencies;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AUCTVIBE_Admin_Status {


	public function add_plugin_admin_menu() {
		// Register as a submenu under the AuctionVibe top-level menu
		add_submenu_page(
			'auctionvibe-for-woocommerce',
			__( 'Auction System Status & Integrations', 'auctionvibe-for-woocommerce' ),
			__( 'Status & Integrations', 'auctionvibe-for-woocommerce' ),
			'manage_options',
			'auctvibe-status',
			array( $this, 'display_plugin_setup_page' )
		);
	}

	public function display_plugin_setup_page() {
		$active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'status'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'AuctionVibe Status & Integrations', 'auctionvibe-for-woocommerce' ); ?></h1>
			<h2 class="nav-tab-wrapper">
				<a href="?page=auctvibe-status&tab=status" class="nav-tab <?php echo 'status' === $active_tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'System Status', 'auctionvibe-for-woocommerce' ); ?></a>
				<a href="?page=auctvibe-status&tab=integrations" class="nav-tab <?php echo 'integrations' === $active_tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Integrations', 'auctionvibe-for-woocommerce' ); ?></a>
			</h2>
			<div class="tab-content" style="margin-top: 20px;">
		<?php
		if ( 'status' === $active_tab ) {
			$this->render_status_tab();
		} elseif ( 'integrations' === $active_tab ) {
			$this->render_integrations_tab();
		}
		?>
			</div>
		</div>
		<?php
	}

	private function render_status_tab() {
		// Build the full authenticated cron URL with secret key.
		$cron_secret = get_option( 'auctvibe_cron_secret_key', '' );
		if ( empty( $cron_secret ) ) {
			$cron_secret = wp_generate_password( 32, false );
			update_option( 'auctvibe_cron_secret_key', $cron_secret );
		}
		$cron_url_full = site_url( '?auctvibe_cron=run&key=' . $cron_secret );
		$cron_method   = get_option( 'auctvibe_cron_method', 'Server Cron (Recommended) / WP-Cron Fallback' );

		?>
		<table class="widefat striped" cellspacing="0" style="max-width: 800px;">
			<thead>
				<tr>
					<th colspan="2"><strong><?php esc_html_e( 'System Context', 'auctionvibe-for-woocommerce' ); ?></strong></th>
				</tr>
			</thead>
			<tbody>
				<tr>
					<td><?php esc_html_e( 'Plugin Version', 'auctionvibe-for-woocommerce' ); ?></td>
					<td><code><?php echo esc_html( AUCTVIBE_VERSION ); ?></code></td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'PHP Version', 'auctionvibe-for-woocommerce' ); ?></td>
					<td><code><?php echo esc_html( phpversion() ); ?></code></td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'WordPress Core Version', 'auctionvibe-for-woocommerce' ); ?></td>
					<td><code><?php echo esc_html( get_bloginfo( 'version' ) ); ?></code></td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'Cron Execution Layer', 'auctionvibe-for-woocommerce' ); ?></td>
					<td><?php echo wp_next_scheduled( 'auctvibe_hourly_cron' ) ? '<span style="color: green; font-weight: bold;">' . esc_html__( 'Active', 'auctionvibe-for-woocommerce' ) . '</span>' : '<span style="color: red; font-weight: bold;">' . esc_html__( 'Inactive', 'auctionvibe-for-woocommerce' ) . '</span>'; ?></td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'Selected Cron Method', 'auctionvibe-for-woocommerce' ); ?></td>
					<td><?php echo esc_html( $cron_method ); ?></td>
				</tr>
			</tbody>
		</table>

		<h3 style="margin-top: 30px;"><?php esc_html_e( 'Server Cron Setup (Optional)', 'auctionvibe-for-woocommerce' ); ?></h3>

		<div style="background: #e8f5e9; border-left: 4px solid #4caf50; padding: 12px 16px; margin-bottom: 20px; max-width: 800px; border-radius: 4px;">
			<strong><?php esc_html_e( 'WP-Cron is already active.', 'auctionvibe-for-woocommerce' ); ?></strong>
			<p style="margin: 6px 0 0;"><?php esc_html_e( 'Your expired auctions are automatically processed hourly by the built-in WP-Cron fallback. Server cron setup below is optional and only needed for higher-frequency processing.', 'auctionvibe-for-woocommerce' ); ?></p>
		</div>

		<p><?php esc_html_e( 'For more precise auction expiry timing, set up an external cron job using the authenticated URL below. This URL contains a unique secret key — do not share it publicly.', 'auctionvibe-for-woocommerce' ); ?></p>

		<table class="widefat striped" cellspacing="0" style="max-width: 800px;">
			<thead>
				<tr>
					<th colspan="2"><strong><?php esc_html_e( 'Server Cron Configuration', 'auctionvibe-for-woocommerce' ); ?></strong></th>
				</tr>
			</thead>
			<tbody>
				<tr>
					<td style="width: 200px;"><?php esc_html_e( 'Authenticated Cron URL', 'auctionvibe-for-woocommerce' ); ?></td>
					<td>
						<input type="text" readonly value="<?php echo esc_url( $cron_url_full ); ?>" style="font-family: monospace; width: 100%; padding: 8px; background: #f9f9f9; border: 1px solid #ccc; border-radius: 4px;" onclick="this.select();" />
						<p class="description" style="margin-top: 6px;"><?php esc_html_e( 'Click to select, then copy. Keep this URL private — it contains your authentication key.', 'auctionvibe-for-woocommerce' ); ?></p>
					</td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'Secret Key', 'auctionvibe-for-woocommerce' ); ?></td>
					<td><code style="background: #fff3cd; padding: 4px 8px; border-radius: 3px;"><?php echo esc_html( $cron_secret ); ?></code></td>
				</tr>
			</tbody>
		</table>

		<h4 style="margin-top: 20px;"><?php esc_html_e( 'Crontab Command (runs every minute):', 'auctionvibe-for-woocommerce' ); ?></h4>
		<textarea readonly cols="100" rows="1" onclick="this.select();" style="font-family: monospace; background: #fff; width: 100%; max-width: 800px; padding: 10px; border: 1px solid #ccc; border-radius: 4px;">* * * * * wget -q -O - "<?php echo esc_url( $cron_url_full ); ?>" >/dev/null 2>&1</textarea>
		<p class="description" style="max-width: 800px;"><?php esc_html_e( 'Paste this command into your server crontab. The secret key prevents unauthorized access to the cron endpoint.', 'auctionvibe-for-woocommerce' ); ?></p>
		<?php
	}

	private function render_integrations_tab() {
		// Check plugin integration status
		if ( ! function_exists( 'is_plugin_active' ) ) {
			include_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$integrations = array(
			'WooCommerce' => array(
				'path'        => 'woocommerce/woocommerce.php',
				'install_url' => wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=woocommerce' ), 'install-plugin_woocommerce' ),
			),
			'Elementor'   => array(
				'path'        => 'elementor/elementor.php',
				'install_url' => wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=elementor' ), 'install-plugin_elementor' ),
			),
		);
		?>
		<table class="widefat striped" style="max-width: 800px; background: #fff;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Supported Integration', 'auctionvibe-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'State', 'auctionvibe-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Network Action', 'auctionvibe-for-woocommerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
		<?php
		foreach ( $integrations as $name => $data ) :
			$is_active = is_plugin_active( $data['path'] );
			?>
					<tr>
						<td style="font-size: 14px;"><strong><?php echo esc_html( $name ); ?></strong></td>
						<td>
			<?php if ( $is_active ) : ?>
								<span style="color: green; font-weight: bold; background: #e6f4ea; padding: 4px 8px; border-radius: 4px; font-size: 12px;">&#10003; <?php esc_html_e( 'Active', 'auctionvibe-for-woocommerce' ); ?></span>
							<?php else : ?>
								<span style="color: #646970; font-weight: bold; background: #f0f0f1; padding: 4px 8px; border-radius: 4px; font-size: 12px;">&#10007; <?php esc_html_e( 'Missing / Inactive', 'auctionvibe-for-woocommerce' ); ?></span>
							<?php endif; ?>
						</td>
						<td>
			<?php if ( ! $is_active ) : ?>
								<a href="<?php echo esc_url( $data['install_url'] ); ?>" class="button button-secondary"><?php esc_html_e( 'Install / Activate', 'auctionvibe-for-woocommerce' ); ?></a>
							<?php else : ?>
								<span style="color: #ccc;">-</span>
							<?php endif; ?>
						</td>
					</tr>
		<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
