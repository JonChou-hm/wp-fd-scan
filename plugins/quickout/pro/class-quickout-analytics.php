<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Minimal per-funnel conversion tracking: raw view counters on landing
 * steps, raw conversion counters on the funnel itself (bumped from
 * Quickout_Step_Router when an order gets tagged with a funnel — see
 * the `quickout_order_converted` action there). No sessions, no
 * de-duplication, no date breakdowns — just enough to see whether a funnel
 * is converting at all. A real analytics rewrite (unique visitors, per-day
 * charts) is a bigger follow-up once there's usage data to prioritize from.
 */
class Quickout_Analytics {

	const VIEW_META_KEY = '_quickout_views';
	const CONVERSION_META_KEY = '_quickout_conversions';

	public static function init() {
		add_action( 'wp', array( __CLASS__, 'track_view' ) );
		add_action( 'quickout_order_converted', array( __CLASS__, 'track_conversion' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
	}

	public static function track_view() {
		if ( is_admin() || ! is_singular( Quickout_Step_CPT::POST_TYPE ) ) {
			return;
		}

		$post_id   = get_queried_object_id();
		$funnel_id = get_post_meta( $post_id, '_quickout_funnel_id', true );
		if ( ! $funnel_id ) {
			return;
		}

		// Don't let the merchant's own visits while building the funnel
		// inflate the numbers.
		if ( current_user_can( 'edit_pages' ) ) {
			return;
		}

		$count = (int) get_post_meta( $post_id, self::VIEW_META_KEY, true );
		update_post_meta( $post_id, self::VIEW_META_KEY, $count + 1 );
	}

	public static function track_conversion( $funnel_id ) {
		$count = (int) get_post_meta( $funnel_id, self::CONVERSION_META_KEY, true );
		update_post_meta( $funnel_id, self::CONVERSION_META_KEY, $count + 1 );
	}

	public static function register_menu() {
		add_submenu_page(
			'edit.php?post_type=quickout_funnel',
			__( 'Analytics', 'quickout' ),
			__( 'Analytics (free for now)', 'quickout' ),
			'manage_woocommerce',
			'quickout-analytics',
			array( __CLASS__, 'render_page' )
		);
	}

	public static function render_page() {
		$funnels = get_posts(
			array(
				'post_type'      => Quickout_Funnel_CPT::POST_TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$total_views       = 0;
		$total_conversions = 0;
		$rows              = array();

		foreach ( $funnels as $funnel ) {
			$views = 0;
			foreach ( Quickout_Funnel_CPT::get_steps( $funnel->ID ) as $step ) {
				if ( 'landing' === $step->step_type ) {
					$views += (int) get_post_meta( $step->ID, self::VIEW_META_KEY, true );
				}
			}
			$conversions = (int) get_post_meta( $funnel->ID, self::CONVERSION_META_KEY, true );
			$rate        = $views ? round( ( $conversions / $views ) * 100, 1 ) : 0;

			$total_views       += $views;
			$total_conversions += $conversions;

			$rows[] = array(
				'title'       => $funnel->post_title,
				'views'       => $views,
				'conversions' => $conversions,
				'rate'        => $rate,
			);
		}

		$overall_rate = $total_views ? round( ( $total_conversions / $total_views ) * 100, 1 ) : 0;
		?>
		<div class="wrap quickout-wrap">
			<?php
			Quickout_Admin::render_banner(
				'dashicons-chart-line',
				__( 'Analytics', 'quickout' ),
				__( 'Raw landing-page views and conversions per funnel.', 'quickout' ),
				__( 'PRO', 'quickout' )
			);
			?>

			<div class="quickout-layout quickout-layout--full">
				<div>
					<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px;margin-bottom:20px;">
						<div class="quickout-card" style="margin-bottom:0;text-align:center;">
							<div style="font-size:28px;font-weight:700;color:var(--fc-primary);"><?php echo esc_html( count( $funnels ) ); ?></div>
							<div style="color:var(--fc-text-soft);font-size:13px;"><?php esc_html_e( 'Funnels', 'quickout' ); ?></div>
						</div>
						<div class="quickout-card" style="margin-bottom:0;text-align:center;">
							<div style="font-size:28px;font-weight:700;color:var(--fc-primary);"><?php echo esc_html( $total_views ); ?></div>
							<div style="color:var(--fc-text-soft);font-size:13px;"><?php esc_html_e( 'Landing views', 'quickout' ); ?></div>
						</div>
						<div class="quickout-card" style="margin-bottom:0;text-align:center;">
							<div style="font-size:28px;font-weight:700;color:var(--fc-success);"><?php echo esc_html( $total_conversions ); ?></div>
							<div style="color:var(--fc-text-soft);font-size:13px;"><?php esc_html_e( 'Conversions', 'quickout' ); ?></div>
						</div>
						<div class="quickout-card" style="margin-bottom:0;text-align:center;">
							<div style="font-size:28px;font-weight:700;color:var(--fc-success);"><?php echo esc_html( $overall_rate ); ?>%</div>
							<div style="color:var(--fc-text-soft);font-size:13px;"><?php esc_html_e( 'Overall rate', 'quickout' ); ?></div>
						</div>
					</div>

					<div class="quickout-card">
						<table class="widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Funnel', 'quickout' ); ?></th>
									<th><?php esc_html_e( 'Landing views', 'quickout' ); ?></th>
									<th><?php esc_html_e( 'Conversions', 'quickout' ); ?></th>
									<th><?php esc_html_e( 'Conversion rate', 'quickout' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php if ( ! $rows ) : ?>
									<tr><td colspan="4"><?php esc_html_e( 'No funnels yet.', 'quickout' ); ?></td></tr>
								<?php endif; ?>
								<?php foreach ( $rows as $row ) : ?>
									<tr>
										<td><strong><?php echo esc_html( $row['title'] ); ?></strong></td>
										<td><?php echo esc_html( $row['views'] ); ?></td>
										<td><?php echo esc_html( $row['conversions'] ); ?></td>
										<td><?php echo esc_html( $row['rate'] ); ?>%</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
