<?php
/**
 * Live presence admin dashboard.
 *
 * @package DevlinGeoPulse\Admin
 */

declare(strict_types=1);

namespace DevlinGeoPulse\Admin;

use DevlinGeoPulse\Presence\PresenceService;
use DevlinGeoPulse\Support\Environment;

defined( 'ABSPATH' ) || exit;

final class AdminPage {

	private PresenceService $presence_service;

	public function __construct( PresenceService $presence_service ) {
		$this->presence_service = $presence_service;

		add_action( 'admin_menu', array( $this, 'register_page' ) );
		add_action( 'wp_ajax_devlin_geo_pulse_dismiss_guide', array( $this, 'dismiss_guide' ) );
	}

	/**
	 * Register the admin page under WooCommerce.
	 */
	public function register_page(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Live Visitor Geo Pulse', 'devlin-geo-pulse' ),
			__( 'Live Geo Pulse', 'devlin-geo-pulse' ),
			'manage_woocommerce',
			'devlin-geo-pulse',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render the admin page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'devlin-geo-pulse' ) );
		}

		$summary = $this->presence_service->get_summary();
		$ttl     = isset( $summary['ttl'] ) ? max( 15, (int) $summary['ttl'] ) : 45;
		?>
		<div class="wrap woocommerce devlin-geo-pulse-dashboard">
			<h1>
				<?php esc_html_e( 'Live Visitor Geo Pulse', 'devlin-geo-pulse' ); ?>
				<span class="lvgp-pulse-dot" aria-hidden="true"></span>
				<span class="screen-reader-text"><?php esc_html_e( 'Live', 'devlin-geo-pulse' ); ?></span>
			</h1>
			<hr class="wp-header-end">

			<?php $this->render_getting_started_guide(); ?>

			<!-- Stats summary row -->
			<div class="lvgp-stats-summary" aria-label="<?php esc_attr_e( 'Live metrics overview', 'devlin-geo-pulse' ); ?>">
				<div class="lvgp-stat">
					<p class="lvgp-stat__label"><?php esc_html_e( 'Active Visitors', 'devlin-geo-pulse' ); ?></p>
					<p class="lvgp-stat__value" data-lvgp-metric="active_visitors"><?php echo esc_html( (string) $summary['active_visitors'] ); ?></p>
					<p class="lvgp-stat__desc"><?php esc_html_e( 'Inside the live heartbeat window', 'devlin-geo-pulse' ); ?></p>
				</div>
				<div class="lvgp-stat">
					<p class="lvgp-stat__label"><?php esc_html_e( 'Countries Active', 'devlin-geo-pulse' ); ?></p>
					<p class="lvgp-stat__value" data-lvgp-metric="countries_active"><?php echo esc_html( (string) $summary['countries_active'] ); ?></p>
					<p class="lvgp-stat__desc"><?php esc_html_e( 'Distinct territories in snapshot', 'devlin-geo-pulse' ); ?></p>
				</div>
				<div class="lvgp-stat">
					<p class="lvgp-stat__label"><?php esc_html_e( 'Top Country', 'devlin-geo-pulse' ); ?></p>
					<p class="lvgp-stat__value" data-lvgp-metric="top_country"><?php echo esc_html( (string) $summary['top_country'] ); ?></p>
					<p class="lvgp-stat__desc"><?php esc_html_e( 'Strongest active concentration', 'devlin-geo-pulse' ); ?></p>
				</div>
				<div class="lvgp-stat">
					<p class="lvgp-stat__label"><?php esc_html_e( 'New Last Minute', 'devlin-geo-pulse' ); ?></p>
					<p class="lvgp-stat__value" data-lvgp-metric="new_visitors_last_minute"><?php echo esc_html( (string) $summary['new_visitors_last_minute'] ); ?></p>
					<p class="lvgp-stat__desc">
						<?php esc_html_e( 'Heartbeat window:', 'devlin-geo-pulse' ); ?>
						<span data-lvgp-summary-ttl><?php echo esc_html( (string) $ttl ); ?></span>s
					</p>
				</div>
			</div>

			<!-- Main content grid: country table + sidebar -->
			<div class="lvgp-content-grid">

				<!-- Country Pulse postbox -->
				<div class="postbox">
					<div class="postbox-header">
						<h2 class="hndle">
							<span><?php esc_html_e( 'Country Pulse', 'devlin-geo-pulse' ); ?></span>
							<span class="title-count" data-lvgp-generated-copy><?php esc_html_e( 'Updated just now', 'devlin-geo-pulse' ); ?></span>
						</h2>
					</div>
					<div class="inside">
						<table class="wp-list-table widefat fixed striped lvgp-country-table">
							<thead>
								<tr>
									<th scope="col" style="width:36px"><?php esc_html_e( '#', 'devlin-geo-pulse' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Country', 'devlin-geo-pulse' ); ?></th>
									<th scope="col" style="width:120px"><?php esc_html_e( 'Visitors', 'devlin-geo-pulse' ); ?></th>
									<th scope="col" style="width:80px"><?php esc_html_e( 'Share', 'devlin-geo-pulse' ); ?></th>
								</tr>
							</thead>
							<tbody data-lvgp-country-list>
								<?php $this->render_country_rows( $summary ); ?>
							</tbody>
						</table>
					</div>
				</div>

				<!-- Sidebar -->
				<div class="lvgp-sidebar">

					<!-- Device Mix postbox -->
					<div class="postbox">
						<div class="postbox-header">
							<h2 class="hndle"><span><?php esc_html_e( 'Device Mix', 'devlin-geo-pulse' ); ?></span></h2>
						</div>
						<div class="inside" data-lvgp-device-list>
							<?php $this->render_device_rows( $summary ); ?>
						</div>
					</div>

				<!-- How It Works postbox -->
					<div class="postbox">
						<div class="postbox-header">
							<h2 class="hndle"><span><?php esc_html_e( 'How It Works', 'devlin-geo-pulse' ); ?></span></h2>
						</div>
						<div class="inside">
							<ol class="lvgp-how-list">
								<li>
									<strong><?php esc_html_e( 'Heartbeat Tracking', 'devlin-geo-pulse' ); ?></strong><br>
									<?php esc_html_e( 'Visitors send anonymous heartbeats while browsing your store. No personal data is collected.', 'devlin-geo-pulse' ); ?>
								</li>
								<li>
									<strong><?php esc_html_e( 'Live Dashboard', 'devlin-geo-pulse' ); ?></strong><br>
									<?php esc_html_e( 'This page shows real-time visitor counts, countries, and devices. It refreshes automatically.', 'devlin-geo-pulse' ); ?>
								</li>
								<li>
									<strong><?php esc_html_e( 'Dashboard Widget', 'devlin-geo-pulse' ); ?></strong><br>
									<?php
									printf(
										/* translators: %s: WordPress Dashboard URL */
										esc_html__( 'A compact summary also appears on your %s.', 'devlin-geo-pulse' ),
										sprintf(
											'<a href="%s">%s</a>',
											esc_url( admin_url() ),
											esc_html__( 'WordPress Dashboard', 'devlin-geo-pulse' )
										)
									);
									?>
								</li>
								<li>
									<strong><?php esc_html_e( 'Admin Toolbar', 'devlin-geo-pulse' ); ?></strong><br>
									<?php esc_html_e( 'A live visitor count appears in the admin toolbar at the top of every page.', 'devlin-geo-pulse' ); ?>
								</li>
							</ol>
						</div>
					</div>

					<!-- Privacy Guardrails postbox -->
					<div class="postbox">
						<div class="postbox-header">
							<h2 class="hndle"><span><?php esc_html_e( 'Privacy Guardrails', 'devlin-geo-pulse' ); ?></span></h2>
						</div>
						<div class="inside">
							<ul>
								<li><?php esc_html_e( 'No IP addresses are stored.', 'devlin-geo-pulse' ); ?></li>
								<li><?php esc_html_e( 'Only coarse country presence is tracked.', 'devlin-geo-pulse' ); ?></li>
								<li><?php esc_html_e( 'No persistent visitor history is kept.', 'devlin-geo-pulse' ); ?></li>
								<li><?php esc_html_e( 'Presence expires automatically when heartbeats stop.', 'devlin-geo-pulse' ); ?></li>
							</ul>
							<p>
								<?php
								printf(
									/* translators: %s: settings page URL */
									esc_html__( 'Adjust heartbeat behavior from %s.', 'devlin-geo-pulse' ),
									sprintf(
										'<a href="%s">%s</a>',
										esc_url( admin_url( 'admin.php?page=wc-settings&tab=devlin_geo_pulse' ) ),
										esc_html__( 'WooCommerce Settings', 'devlin-geo-pulse' )
									)
								);
								?>
							</p>
						</div>
					</div>

					<?php if ( Environment::is_simulation_enabled() ) : ?>
						<!-- Preview Traffic postbox (dev/staging only) -->
					<div class="postbox lvgp-postbox--secondary">
							<div class="postbox-header">
								<h2 class="hndle">
									<span><?php esc_html_e( 'Preview Traffic', 'devlin-geo-pulse' ); ?></span>
									<span class="title-count"><?php esc_html_e( 'Sample Data', 'devlin-geo-pulse' ); ?></span>
									<span class="title-count" data-lvgp-preview-active hidden><?php esc_html_e( 'Preview Active', 'devlin-geo-pulse' ); ?></span>
								</h2>
							</div>
							<div class="inside">
								<div class="notice notice-info inline">
									<p><?php esc_html_e( 'This tool adds temporary sample visitors so you can preview the dashboard layout. It does not create real shopper activity or store permanent visitor history.', 'devlin-geo-pulse' ); ?></p>
								</div>
								<div class="lvgp-simulation-field">
									<label for="devlin-geo-pulse-simulation-count">
										<?php esc_html_e( 'Sample visitors', 'devlin-geo-pulse' ); ?>
									</label>
									<input
										id="devlin-geo-pulse-simulation-count"
										type="number"
										class="small-text"
										min="1"
										max="25"
										step="1"
										value="8"
										data-lvgp-simulation-count
									/>
								</div>
								<div class="lvgp-simulation-actions">
									<button type="button" class="button button-primary" data-lvgp-simulation-toggle>
										<?php esc_html_e( 'Start preview traffic', 'devlin-geo-pulse' ); ?>
									</button>
									<button type="button" class="button" data-lvgp-simulation-clear>
										<?php esc_html_e( 'Clear preview traffic', 'devlin-geo-pulse' ); ?>
									</button>
								</div>
								<p class="description" data-lvgp-simulation-status>
									<?php esc_html_e( 'Preview traffic is idle. Click start to show short-lived sample visitors on this dashboard.', 'devlin-geo-pulse' ); ?>
								</p>
								<p class="description" data-lvgp-preview-count>
									<?php esc_html_e( 'No sample visitors are currently injected from this browser session.', 'devlin-geo-pulse' ); ?>
								</p>
							</div>
						</div>
					<?php endif; ?>

				</div><!-- .lvgp-sidebar -->
			</div><!-- .lvgp-content-grid -->
		</div><!-- .wrap -->
		<?php
	}

	/**
	 * Render the dismissible getting-started guide.
	 */
	private function render_getting_started_guide(): void {
		$user_id   = get_current_user_id();
		$dismissed = get_user_meta( $user_id, 'devlin_geo_pulse_guide_dismissed', true );

		if ( 'yes' === $dismissed ) {
			return;
		}
		?>
		<div class="notice notice-info lvgp-guide" data-lvgp-guide>
			<h3><?php esc_html_e( 'Getting Started with Live Visitor Geo Pulse', 'devlin-geo-pulse' ); ?></h3>
			<p><?php esc_html_e( 'Your store is now tracking anonymous visitor presence in real time. Here is where to find your data:', 'devlin-geo-pulse' ); ?></p>
			<ul>
				<li>
					<strong><?php esc_html_e( 'This Dashboard', 'devlin-geo-pulse' ); ?></strong> &mdash;
					<?php esc_html_e( 'Live visitor counts, country breakdown, and device mix. Refreshes automatically every few seconds.', 'devlin-geo-pulse' ); ?>
				</li>
				<li>
					<strong><?php esc_html_e( 'WordPress Dashboard Widget', 'devlin-geo-pulse' ); ?></strong> &mdash;
					<?php
					printf(
						/* translators: %s: WordPress Dashboard URL */
						esc_html__( 'A compact summary appears on your %s so you can check activity at a glance whenever you log in.', 'devlin-geo-pulse' ),
						sprintf(
							'<a href="%s">%s</a>',
							esc_url( admin_url() ),
							esc_html__( 'main Dashboard', 'devlin-geo-pulse' )
						)
					);
					?>
				</li>
				<li>
					<strong><?php esc_html_e( 'Admin Toolbar', 'devlin-geo-pulse' ); ?></strong> &mdash;
					<?php esc_html_e( 'The live visitor count is shown in the toolbar at the top of every admin page for quick reference.', 'devlin-geo-pulse' ); ?>
				</li>
				<li>
					<strong><?php esc_html_e( 'Settings', 'devlin-geo-pulse' ); ?></strong> &mdash;
					<?php
					printf(
						/* translators: %s: settings page URL */
						esc_html__( 'Adjust the heartbeat interval, toggle tracking, and manage privacy copy in %s.', 'devlin-geo-pulse' ),
						sprintf(
							'<a href="%s">%s</a>',
							esc_url( admin_url( 'admin.php?page=wc-settings&tab=devlin_geo_pulse' ) ),
							esc_html__( 'WooCommerce Settings', 'devlin-geo-pulse' )
						)
					);
					?>
				</li>
			</ul>
			<p class="description"><?php esc_html_e( 'If you see zero visitors, that is normal! Data appears in real time as shoppers browse your store. Use the preview tool below to test the layout with sample data.', 'devlin-geo-pulse' ); ?></p>
			<p>
				<button type="button" class="button" data-lvgp-dismiss-guide>
					<?php esc_html_e( 'Got it, dismiss this guide', 'devlin-geo-pulse' ); ?>
				</button>
			</p>
		</div>
		<?php
	}

	/**
	 * AJAX handler to dismiss the getting-started guide.
	 */
	public function dismiss_guide(): void {
		check_ajax_referer( 'devlin_geo_pulse_dismiss_guide', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error();
		}

		$user_id = get_current_user_id();
		update_user_meta( $user_id, 'devlin_geo_pulse_guide_dismissed', 'yes' );
		wp_send_json_success();
	}

	/**
	 * Render the ranked country table rows.
	 *
	 * @param array<string, mixed> $summary Summary payload.
	 */
	private function render_country_rows( array $summary ): void {
		$active_visitors = isset( $summary['active_visitors'] ) ? max( 0, (int) $summary['active_visitors'] ) : 0;
		$by_country      = isset( $summary['by_country'] ) && is_array( $summary['by_country'] ) ? $summary['by_country'] : array();

		if ( array() === $by_country ) {
			printf(
				'<tr><td colspan="4">%s</td></tr>',
				esc_html__( 'No active visitors right now.', 'devlin-geo-pulse' )
			);
			return;
		}

		foreach ( $by_country as $index => $country_row ) {
			$country_code = isset( $country_row['country_code'] ) ? (string) $country_row['country_code'] : 'XX';
			$visitors     = isset( $country_row['visitors'] ) ? max( 0, (int) $country_row['visitors'] ) : 0;
			$share        = 0 < $active_visitors ? ( $visitors / $active_visitors ) * 100 : 0;
			$meter_width  = 0 < $share ? max( 10, $share ) : 0;

			?>
			<tr>
				<td><span class="lvgp-rank"><?php echo esc_html( (string) ( $index + 1 ) ); ?></span></td>
				<td>
					<strong><?php echo esc_html( $country_code ); ?></strong>
					<div class="lvgp-meter" aria-hidden="true">
						<span class="lvgp-meter__fill" style="<?php echo esc_attr( sprintf( 'width: %.2f%%;', $meter_width ) ); ?>"></span>
					</div>
				</td>
				<td><?php echo esc_html( (string) $visitors ); ?></td>
				<td><?php echo esc_html( (string) round( $share ) ); ?>%</td>
			</tr>
			<?php
		}
	}

	/**
	 * Render the active device mix.
	 *
	 * @param array<string, mixed> $summary Summary payload.
	 */
	private function render_device_rows( array $summary ): void {
		$active_visitors = isset( $summary['active_visitors'] ) ? max( 0, (int) $summary['active_visitors'] ) : 0;
		$device_split    = isset( $summary['device_split'] ) && is_array( $summary['device_split'] ) ? $summary['device_split'] : array();

		if ( array() === $device_split ) {
			printf(
				'<p class="description">%s</p>',
				esc_html__( 'No active device data yet.', 'devlin-geo-pulse' )
			);
			return;
		}

		arsort( $device_split );

		foreach ( $device_split as $device_type => $count ) {
			$device_count = max( 0, (int) $count );
			$share        = 0 < $active_visitors ? ( $device_count / $active_visitors ) * 100 : 0;
			?>
			<div class="lvgp-device-row">
				<span class="lvgp-device-row__label"><?php echo esc_html( $this->get_device_label( (string) $device_type ) ); ?></span>
				<span>
					<strong class="lvgp-device-row__count"><?php echo esc_html( (string) $device_count ); ?></strong>
					<span class="lvgp-device-row__share"><?php echo esc_html( (string) round( $share ) ); ?>%</span>
				</span>
			</div>
			<?php
		}
	}

	/**
	 * Map a device bucket to a readable label.
	 */
	private function get_device_label( string $device_type ): string {
		$labels = array(
			'bot'     => __( 'Bot', 'devlin-geo-pulse' ),
			'desktop' => __( 'Desktop', 'devlin-geo-pulse' ),
			'mobile'  => __( 'Mobile', 'devlin-geo-pulse' ),
			'tablet'  => __( 'Tablet', 'devlin-geo-pulse' ),
			'unknown' => __( 'Unknown', 'devlin-geo-pulse' ),
		);

		return $labels[ $device_type ] ?? $labels['unknown'];
	}
}
