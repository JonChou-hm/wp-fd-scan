<?php
/**
 * Dashboard Widget class.
 *
 * Displays AI score and quick actions on the WordPress admin dashboard.
 *
 * @package Amplest_Autopilot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dashboard Widget handler.
 */
class Amplest_Dashboard_Widget {

	/**
	 * License manager instance.
	 *
	 * @var Amplest_License_Manager
	 */
	private $license;

	/**
	 * Constructor.
	 *
	 * @param Amplest_License_Manager $license License manager instance.
	 */
	public function __construct( Amplest_License_Manager $license ) {
		$this->license = $license;

		add_action( 'wp_dashboard_setup', array( $this, 'register_widget' ) );
	}

	/**
	 * Register the dashboard widget.
	 */
	public function register_widget() {
		wp_add_dashboard_widget(
			'amplest_ai_score_widget',
			__( 'Amplest AI Score', 'amplest-autopilot' ),
			array( $this, 'render_widget' )
		);
	}

	/**
	 * Render the dashboard widget.
	 */
	public function render_widget() {
		$plan_tier  = $this->license->get_plan_tier();
		$is_active  = $this->license->is_active();
		$score_data = get_option( 'amplest_ai_score', array() );
		$score      = isset( $score_data['score'] ) ? absint( $score_data['score'] ) : 0;
		$updated    = isset( $score_data['updated'] ) ? $score_data['updated'] : '';

		// 見出しのラベルと内訳はクラウドが決める。
		// 何を主要指標とするかは運用元によって違うため、プラグインは描くだけにする。
		$score_label = isset( $score_data['score_label'] ) && $score_data['score_label'] !== ''
			? $score_data['score_label']
			: __( 'AI Score', 'amplest-autopilot' );
		$breakdown   = isset( $score_data['breakdown'] ) && is_array( $score_data['breakdown'] )
			? $score_data['breakdown']
			: array();

		// Determine score color class.
		$score_class = 'amplest-score-red';
		if ( $score >= 70 ) {
			$score_class = 'amplest-score-green';
		} elseif ( $score >= 40 ) {
			$score_class = 'amplest-score-yellow';
		}

		$plan_labels = array(
			'free'      => __( 'Free', 'amplest-autopilot' ),
			'planner'   => __( 'Planner', 'amplest-autopilot' ),
			'operator'  => __( 'Operator', 'amplest-autopilot' ),
			'autopilot' => __( 'Autopilot', 'amplest-autopilot' ),
		);
		?>
		<div class="amplest-dashboard-widget">
			<!-- Plan Badge -->
			<div class="amplest-widget-header">
				<span class="amplest-plan-badge amplest-plan-<?php echo esc_attr( $plan_tier ); ?>">
					<?php echo esc_html( isset( $plan_labels[ $plan_tier ] ) ? $plan_labels[ $plan_tier ] : $plan_labels['free'] ); ?>
				</span>
				<?php if ( $is_active ) : ?>
					<span class="amplest-status-active"><?php esc_html_e( 'Active', 'amplest-autopilot' ); ?></span>
				<?php else : ?>
					<span class="amplest-status-inactive"><?php esc_html_e( 'Not Connected', 'amplest-autopilot' ); ?></span>
				<?php endif; ?>
			</div>

			<!-- AI Score -->
			<div class="amplest-score-display">
				<div class="amplest-score-circle <?php echo esc_attr( $score_class ); ?>">
					<span class="amplest-score-number"><?php echo esc_html( $score ); ?></span>
					<span class="amplest-score-label"><?php echo esc_html( $score_label ); ?></span>
				</div>
				<div class="amplest-score-bar-wrapper">
					<div class="amplest-score-bar <?php echo esc_attr( $score_class ); ?>" style="width: <?php echo esc_attr( min( $score, 100 ) ); ?>%;"></div>
				</div>
			</div>

			<!-- Score breakdown -->
			<?php if ( ! empty( $breakdown ) ) : ?>
				<ul class="amplest-score-breakdown">
					<?php foreach ( $breakdown as $item ) : ?>
						<?php
						if ( ! is_array( $item ) || ! isset( $item['label'] ) ) {
							continue;
						}
						$value = isset( $item['value'] ) && $item['value'] !== null ? absint( $item['value'] ) : null;
						?>
						<li>
							<span class="amplest-breakdown-label"><?php echo esc_html( $item['label'] ); ?></span>
							<span class="amplest-breakdown-value">
								<?php echo null === $value ? '&mdash;' : esc_html( $value ); ?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<!-- Last Scan Date -->
			<?php if ( ! empty( $updated ) ) : ?>
				<p class="amplest-last-scan">
					<?php
					printf(
						/* translators: %s: Last scan date and time. */
						esc_html__( 'Last scan: %s', 'amplest-autopilot' ),
						esc_html( $updated )
					);
					?>
				</p>
			<?php else : ?>
				<p class="amplest-last-scan amplest-no-data">
					<?php esc_html_e( 'No scan has been run yet', 'amplest-autopilot' ); ?>
				</p>
			<?php endif; ?>

			<!-- Actions -->
			<div class="amplest-widget-actions">
				<?php if ( in_array( $plan_tier, array( 'operator', 'autopilot' ), true ) ) : ?>
					<button type="button" id="amplest-request-scan" class="button button-primary">
						<?php esc_html_e( 'Request Scan', 'amplest-autopilot' ); ?>
					</button>
				<?php else : ?>
					<button type="button" class="button" disabled title="<?php esc_attr_e( 'Available on Operator and Autopilot plans', 'amplest-autopilot' ); ?>">
						<?php esc_html_e( 'Request Scan', 'amplest-autopilot' ); ?>
					</button>
					<span class="amplest-pro-only-hint"><?php esc_html_e( 'Operator / Autopilot only', 'amplest-autopilot' ); ?></span>
				<?php endif; ?>

				<button type="button" id="amplest-refresh-score" class="button">
					<?php esc_html_e( 'Refresh Score', 'amplest-autopilot' ); ?>
				</button>
			</div>

			<div id="amplest-widget-message" class="amplest-message" style="display:none;"></div>

			<!-- v1.4: Recently applied improvements -->
			<?php $this->render_recent_improvements(); ?>

			<!-- Link to Full Dashboard -->
			<div class="amplest-widget-footer">
				<a href="https://amplest.cloud/dashboard" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'View details in the Amplest dashboard →', 'amplest-autopilot' ); ?>
				</a>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a short list of recently applied improvements (v1.4).
	 *
	 * Scans posts for _amplest_snapshots meta and lists the most recent entries
	 * across the site. Capped at 5 entries for widget readability.
	 */
	private function render_recent_improvements() {
		$recent = $this->collect_recent_snapshots( 5 );
		if ( empty( $recent ) ) {
			return;
		}

		$type_labels = array(
			'improve_meta'          => __( 'Meta updated', 'amplest-autopilot' ),
			'optimize_meta_for_ctr' => __( 'Meta updated', 'amplest-autopilot' ),
			'add_faq_schema'        => __( 'FAQ schema', 'amplest-autopilot' ),
			'add_structured_data'   => __( 'Structured data', 'amplest-autopilot' ),
			'improve_alt'           => __( 'Image alt', 'amplest-autopilot' ),
			'add_breadcrumb'        => __( 'Breadcrumb', 'amplest-autopilot' ),
		);

		echo '<div class="amplest-recent-improvements">';
		echo '<h4>' . esc_html__( 'Recently applied', 'amplest-autopilot' ) . '</h4>';
		echo '<ul>';
		foreach ( $recent as $entry ) {
			$label = isset( $type_labels[ $entry['action_type'] ] )
				? $type_labels[ $entry['action_type'] ]
				: $entry['action_type'];
			$edit  = get_edit_post_link( $entry['post_id'] );
			echo '<li>';
			echo '<span class="amplest-improvement-type">' . esc_html( $label ) . '</span> ';
			if ( $edit ) {
				echo '<a href="' . esc_url( $edit ) . '">' . esc_html( get_the_title( $entry['post_id'] ) ) . '</a>';
			} else {
				echo esc_html( get_the_title( $entry['post_id'] ) );
			}
			echo ' <span class="amplest-improvement-date">' . esc_html( $entry['timestamp'] ) . '</span>';
			echo '</li>';
		}
		echo '</ul>';
		echo '</div>';
	}

	/**
	 * Gather the most recent applied-improvement snapshots across all posts.
	 *
	 * @param int $limit Max number of entries.
	 * @return array
	 */
	private function collect_recent_snapshots( $limit = 5 ) {
		$post_ids = get_posts( array(
			'post_type'      => 'any',
			'post_status'    => array( 'publish', 'draft', 'private' ),
			'meta_key'       => '_amplest_snapshots',
			'posts_per_page' => 50,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		) );

		$entries = array();
		foreach ( $post_ids as $pid ) {
			$snapshots = get_post_meta( $pid, '_amplest_snapshots', true );
			if ( ! is_array( $snapshots ) ) {
				continue;
			}
			foreach ( $snapshots as $action_id => $snap ) {
				if ( ! is_array( $snap ) || empty( $snap['action_type'] ) || empty( $snap['timestamp'] ) ) {
					continue;
				}
				$entries[] = array(
					'post_id'     => $pid,
					'action_id'   => $action_id,
					'action_type' => $snap['action_type'],
					'timestamp'   => $snap['timestamp'],
				);
			}
		}

		usort( $entries, function( $a, $b ) {
			return strcmp( $b['timestamp'], $a['timestamp'] );
		} );

		return array_slice( $entries, 0, $limit );
	}
}
