<?php
/**
 * Dashboard Template
 *
 * Builds the dashboard configuration and renders it through the shared devdiggers-framework
 * dashboard builder ( DDFW_Dashboard ). The plugin only supplies data + config.
 *
 * @package WooCommerce Points and Rewards
 * @version 1.0.0
 */

namespace DDWCPointsAndRewards\Templates\Admin\Dashboard;

use DDWCPointsAndRewards\Helper\Dashboard\DDWCPR_Dashboard_Helper;
use DevDiggers\Framework\Includes\DDFW_SVG;
use DevDiggers\Framework\Includes\DDFW_Dashboard;

defined( 'ABSPATH' ) || exit();

if ( ! class_exists( 'DDWCPR_Dashboard_Template' ) ) {
	/**
	 * Dashboard template class
	 */
	class DDWCPR_Dashboard_Template {
		/**
		 * Configuration Variable
		 *
		 * @var array
		 */
		protected $ddwcpr_configuration;

		/**
		 * Dashboard Helper Variable
		 *
		 * @var DDWCPR_Dashboard_Helper
		 */
		protected $dashboard_helper;

		/**
		 * Dashboard Data Variable
		 *
		 * @var array
		 */
		protected $dashboard_data;

		/**
		 * Construct
		 *
		 * @param array $ddwcpr_configuration Plugin configuration.
		 */
		public function __construct( $ddwcpr_configuration ) {
			$this->ddwcpr_configuration = $ddwcpr_configuration;

			if ( ! class_exists( '\\DevDiggers\\Framework\\Includes\\DDFW_Dashboard' ) ) {
				return;
			}

			$this->dashboard_helper = new DDWCPR_Dashboard_Helper( $ddwcpr_configuration );
			$this->dashboard_data   = $this->dashboard_helper->get_dashboard_data();

			$this->render();
		}

		/**
		 * Render dashboard via the shared framework builder.
		 *
		 * @return void
		 */
		protected function render() {
			$data       = $this->dashboard_data;
			$summary    = $data['summary'];
			$date_label = $data['date_range']['label'];

			new DDFW_Dashboard(
				[
					'columns' => 6,
					'header'  => [
						/* translators: %s: current user display name. */
						'welcome'  => esc_html__( 'Welcome back, %s! 👋🏻', 'loyaltyx-points-and-rewards-for-woocommerce' ),
						'subtitle' => esc_html__( 'Here\'s what\'s happening with your points and rewards program', 'loyaltyx-points-and-rewards-for-woocommerce' ),
					],
					'summary_cards' => [
						[
							'title'       => esc_html__( 'Total Points Issued', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'value'       => $summary['total_points_issued']['value'],
							'change'      => $summary['total_points_issued']['change'],
							'is_positive' => $summary['total_points_issued']['is_positive'],
							'icon'        => DDFW_SVG::get_svg_icon( 'total_earned_points', true ),
						],
						[
							'title'       => esc_html__( 'Total Points Redeemed', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'value'       => $summary['total_points_redeemed']['value'],
							'change'      => $summary['total_points_redeemed']['change'],
							'is_positive' => $summary['total_points_redeemed']['is_positive'],
							'icon'        => DDFW_SVG::get_svg_icon( 'redeemed_points', true ),
						],
						[
							'title'       => esc_html__( 'Outstanding Points', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'value'       => $summary['outstanding_points']['value'],
							'change'      => $summary['outstanding_points']['change'],
							'is_positive' => $summary['outstanding_points']['is_positive'],
							'icon'        => DDFW_SVG::get_svg_icon( 'available_points', true ),
						],
						[
							'title'       => esc_html__( 'Active Coupons', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'value'       => $summary['active_coupons']['value'],
							'change'      => $summary['active_coupons']['change'],
							'is_positive' => $summary['active_coupons']['is_positive'],
							'icon'        => DDFW_SVG::get_svg_icon( 'converted_coupons', true ),
						],
						[
							'title'       => esc_html__( 'Revenue from Rewards', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'value'       => wc_price( $summary['revenue_with_rewards']['value'] ),
							'change'      => $summary['revenue_with_rewards']['change'],
							'is_positive' => $summary['revenue_with_rewards']['is_positive'],
							'value_type'  => 'html',
							'icon'        => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
						],
						[
							'title'       => esc_html__( 'Total Discount Given', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'value'       => wc_price( $summary['total_discount_value']['value'] ),
							'change'      => $summary['total_discount_value']['change'],
							'is_positive' => false,
							'value_type'  => 'html',
							'icon'        => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M19 5L5 19" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="7" cy="7" r="2" stroke="currentColor" stroke-width="2"/><circle cx="17" cy="17" r="2" stroke="currentColor" stroke-width="2"/></svg>',
						],
					],
					'charts' => [
						[
							'id'           => 'revenue-impact',
							'title'        => esc_html__( 'Revenue Impact Analysis', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'date_label'   => $date_label,
							'type'         => 'line',
							'value_format' => 'currency',
							'data'         => $data['charts']['revenue_impact'],
							'x_key'        => 'date',
							'series'       => [
								[ 'key' => 'with_rewards', 'label' => esc_html__( 'Revenue with Rewards', 'loyaltyx-points-and-rewards-for-woocommerce' ), 'color' => '#8b5cf6' ],
								[ 'key' => 'without_rewards', 'label' => esc_html__( 'Revenue without Rewards', 'loyaltyx-points-and-rewards-for-woocommerce' ), 'color' => '#0256ff' ],
							],
							'empty'        => [
								'title' => esc_html__( 'No revenue data available', 'loyaltyx-points-and-rewards-for-woocommerce' ),
								'desc'  => esc_html__( 'Revenue comparison will appear once orders are placed with and without rewards.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							],
						],
						[
							'id'         => 'points-performance',
							'title'      => esc_html__( 'Points Performance', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'date_label' => $date_label,
							'type'       => 'line',
							'data'       => $data['charts']['points_earned_vs_redeemed'],
							'x_key'      => 'date',
							'series'     => [
								[ 'key' => 'earned', 'label' => esc_html__( 'Points Earned', 'loyaltyx-points-and-rewards-for-woocommerce' ), 'color' => '#0256ff' ],
								[ 'key' => 'redeemed', 'label' => esc_html__( 'Points Redeemed', 'loyaltyx-points-and-rewards-for-woocommerce' ), 'color' => '#ec4899' ],
							],
							'empty'      => [
								'title' => esc_html__( 'No performance data available', 'loyaltyx-points-and-rewards-for-woocommerce' ),
								'desc'  => esc_html__( 'Start earning and redeeming points to see your performance trends here.', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							],
						],
					],
					'widgets' => [
						[
							'title'  => esc_html__( 'Recent Activities', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'render' => [ $this, 'render_recent_activities' ],
						],
						[
							'title'  => esc_html__( 'Top Customers', 'loyaltyx-points-and-rewards-for-woocommerce' ),
							'render' => [ $this, 'render_top_customers' ],
						],
					],
				]
			);
		}

		/**
		 * Render the recent activities widget body.
		 *
		 * @return void
		 */
		public function render_recent_activities() {
			$activities = $this->dashboard_data['tables']['recent_activities'];

			if ( empty( $activities ) ) {
				?>
				<div class="ddfw-dash-no-data"><?php esc_html_e( 'No recent activities', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></div>
				<?php
				return;
			}
			?>
			<div class="ddfw-dash-list">
				<?php foreach ( array_slice( $activities, 0, 5 ) as $activity ) : ?>
					<div class="ddfw-dash-list-item">
						<div class="ddfw-dash-list-info">
							<div class="ddfw-dash-list-title">
								<strong><?php echo esc_html( ! empty( $activity['display_name'] ) ? $activity['display_name'] : esc_html__( 'Guest', 'loyaltyx-points-and-rewards-for-woocommerce' ) ); ?></strong>
							</div>
							<div class="ddfw-dash-list-meta">
								<?php
								echo esc_html( ddwcpr_get_translation( $activity['event'] ) );
								echo ' • ';
								echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $activity['date'] ) ) );
								?>
							</div>
						</div>
						<div class="ddfw-dash-list-value <?php echo esc_attr( $activity['points'] > 0 ? 'positive' : 'negative' ); ?>">
							<?php echo esc_html( ( $activity['points'] > 0 ? '+' : '' ) . $activity['points'] ); ?>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
			<?php
		}

		/**
		 * Render the top customers widget body.
		 *
		 * @return void
		 */
		public function render_top_customers() {
			$customers = $this->dashboard_helper->get_top_customers_by_points( 5 );

			if ( empty( $customers ) ) {
				?>
				<div class="ddfw-dash-no-data"><?php esc_html_e( 'No customer data', 'loyaltyx-points-and-rewards-for-woocommerce' ); ?></div>
				<?php
				return;
			}
			?>
			<div class="ddfw-dash-list">
				<?php foreach ( $customers as $customer ) : ?>
					<div class="ddfw-dash-list-item">
						<div class="ddfw-dash-list-avatar"><?php echo get_avatar( $customer['ID'], 32 ); ?></div>
						<div class="ddfw-dash-list-info">
							<div class="ddfw-dash-list-title"><strong><?php echo esc_html( $customer['display_name'] ); ?></strong></div>
							<div class="ddfw-dash-list-meta">
								<?php
								/* translators: %s: formatted points balance. */
								printf( esc_html__( '%s points', 'loyaltyx-points-and-rewards-for-woocommerce' ), esc_html( number_format_i18n( $customer['current_balance'] ) ) );
								?>
							</div>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
			<?php
		}
	}
}
