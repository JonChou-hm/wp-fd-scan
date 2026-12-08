<?php
/**
 * WordPress Dashboard widget for at-a-glance live visitor metrics.
 *
 * @package DevlinGeoPulse\Admin
 */

declare(strict_types=1);

namespace DevlinGeoPulse\Admin;

use DevlinGeoPulse\Presence\PresenceService;

defined( 'ABSPATH' ) || exit;

final class DashboardWidget {

	private PresenceService $presence_service;

	public function __construct( PresenceService $presence_service ) {
		$this->presence_service = $presence_service;

		add_action( 'wp_dashboard_setup', array( $this, 'register_widget' ) );
	}

	/**
	 * Register the dashboard widget for WooCommerce managers.
	 */
	public function register_widget(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		wp_add_dashboard_widget(
			'devlin_geo_pulse_widget',
			__( 'Live Visitor Geo Pulse', 'devlin-geo-pulse' ),
			array( $this, 'render_widget' )
		);
	}

	/**
	 * Render the compact widget content.
	 */
	public function render_widget(): void {
		$summary          = $this->presence_service->get_summary();
		$active_visitors  = isset( $summary['active_visitors'] ) ? (int) $summary['active_visitors'] : 0;
		$countries_active = isset( $summary['countries_active'] ) ? (int) $summary['countries_active'] : 0;
		$top_country      = isset( $summary['top_country'] ) ? (string) $summary['top_country'] : 'XX';
		?>
		<div class="lvgp-widget" data-lvgp-widget>
			<div class="lvgp-widget-stats">
				<div class="lvgp-widget-stat">
					<span class="lvgp-widget-stat__value" data-lvgp-widget-metric="active_visitors"><?php echo esc_html( (string) $active_visitors ); ?></span>
					<span class="lvgp-widget-stat__label"><?php esc_html_e( 'Active Visitors', 'devlin-geo-pulse' ); ?></span>
				</div>
				<div class="lvgp-widget-stat">
					<span class="lvgp-widget-stat__value" data-lvgp-widget-metric="countries_active"><?php echo esc_html( (string) $countries_active ); ?></span>
					<span class="lvgp-widget-stat__label"><?php esc_html_e( 'Countries', 'devlin-geo-pulse' ); ?></span>
				</div>
				<div class="lvgp-widget-stat">
					<span class="lvgp-widget-stat__value" data-lvgp-widget-metric="top_country"><?php echo esc_html( $top_country ); ?></span>
					<span class="lvgp-widget-stat__label"><?php esc_html_e( 'Top Country', 'devlin-geo-pulse' ); ?></span>
				</div>
			</div>

			<?php if ( 0 === $active_visitors ) : ?>
				<p class="description lvgp-widget-empty"><?php esc_html_e( 'No visitors yet. Live data appears here as shoppers browse your store.', 'devlin-geo-pulse' ); ?></p>
			<?php endif; ?>

			<div class="lvgp-widget-footer">
				<span class="lvgp-widget-freshness" data-lvgp-widget-freshness>
					<?php esc_html_e( 'Updated just now', 'devlin-geo-pulse' ); ?>
				</span>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=devlin-geo-pulse' ) ); ?>">
					<?php esc_html_e( 'View full dashboard', 'devlin-geo-pulse' ); ?> &rarr;
				</a>
			</div>
		</div>
		<?php
	}
}
