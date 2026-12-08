<?php
/**
 * Dashboard summary of the last 24 hours.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Admin;

use OddevenLeadRouting\Data\SubmissionRepository;
use OddevenLeadRouting\DTO\Submission;
use OddevenLeadRouting\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * A 24 hour delivery summary on the WordPress dashboard.
 *
 * Placed here because it is the screen an administrator already opens. An integration
 * that only reports its health on its own settings page is reporting to people who
 * have gone looking, and the ones worth catching are the days nobody does.
 *
 * Within the zero-nag policy: it renders nothing promotional, shows only this site's
 * own delivery counts, and is visible only to users who can already read the queue.
 * When everything is working it is four numbers and no call to action.
 *
 * The window is deliberate. "How many have ever failed" includes a mapping fixed
 * three weeks ago and reports a problem that no longer exists; "is this working
 * today" is the question worth answering.
 */
final class DashboardWidget {

	/**
	 * Widget id.
	 */
	private const WIDGET_ID = 'lbsf_delivery_summary';

	/**
	 * Window reported, in hours.
	 */
	private const HOURS = 24;

	/**
	 * Submission store.
	 *
	 * @var SubmissionRepository
	 */
	private $submissions;

	/**
	 * Constructor.
	 *
	 * @param SubmissionRepository $submissions Submission store.
	 */
	public function __construct( SubmissionRepository $submissions ) {
		$this->submissions = $submissions;
	}

	/**
	 * Register the widget.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_dashboard_setup', array( $this, 'add_widget' ) );
	}

	/**
	 * Add the widget for users who can read the queue.
	 *
	 * @return void
	 */
	public function add_widget(): void {
		if ( ! Capabilities::current_user_can( Capabilities::READ_SUBMISSIONS ) ) {
			return;
		}

		wp_add_dashboard_widget(
			self::WIDGET_ID,
			__( 'Oddeven Lead Routing — Salesforce delivery', 'oddeven-lead-routing-for-salesforce' ),
			array( $this, 'render' )
		);
	}

	/**
	 * Render the summary.
	 *
	 * @return void
	 */
	public function render(): void {
		$counts = $this->submissions->count_by_status_since( self::HOURS );

		$delivered = (int) ( $counts[ Submission::STATUS_SUCCESS ] ?? 0 );
		$pending   = (int) ( $counts[ Submission::STATUS_PENDING ] ?? 0 ) + (int) ( $counts[ Submission::STATUS_PROCESSING ] ?? 0 );
		$retrying  = (int) ( $counts[ Submission::STATUS_FAILED ] ?? 0 );
		$dead      = (int) ( $counts[ Submission::STATUS_DEAD ] ?? 0 );
		$tested    = (int) ( $counts[ Submission::STATUS_TEST ] ?? 0 );

		echo '<p class="description">' . esc_html__( 'Last 24 hours.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';

		echo '<ul style="display:flex;gap:1.5em;flex-wrap:wrap;margin:0 0 1em">';
		$this->stat( __( 'Delivered', 'oddeven-lead-routing-for-salesforce' ), $delivered, '#2271b1' );
		$this->stat( __( 'Waiting', 'oddeven-lead-routing-for-salesforce' ), $pending, '#646970' );
		$this->stat( __( 'Retrying', 'oddeven-lead-routing-for-salesforce' ), $retrying, $retrying > 0 ? '#8a4b00' : '#646970' );
		$this->stat( __( 'Dead letter', 'oddeven-lead-routing-for-salesforce' ), $dead, $dead > 0 ? '#b32d2e' : '#646970' );
		echo '</ul>';

		if ( $tested > 0 ) {
			echo '<p><strong>' . esc_html(
				sprintf(
					/* translators: %d: number of submissions processed in Test Mode. */
					_n(
						'%d submission was processed in Test Mode and deliberately not sent.',
						'%d submissions were processed in Test Mode and deliberately not sent.',
						$tested,
						'oddeven-lead-routing-for-salesforce'
					),
					$tested
				)
			) . '</strong></p>';
		}

		if ( $dead > 0 ) {
			echo '<p>';
			printf(
				'<a class="button button-small" href="%1$s">%2$s</a>',
				esc_url( admin_url( 'admin.php?page=oddeven-lead-routing&status=' . Submission::STATUS_DEAD ) ),
				esc_html__( 'See what failed and why', 'oddeven-lead-routing-for-salesforce' )
			);
			echo '</p>';

			return;
		}

		if ( 0 === $delivered && 0 === $pending && 0 === $tested ) {
			echo '<p class="description">' . esc_html__( 'No submissions in the last 24 hours.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
		}
	}

	/**
	 * Render one figure.
	 *
	 * @param string $label Label.
	 * @param int    $value Count.
	 * @param string $color Colour for the number.
	 * @return void
	 */
	private function stat( string $label, int $value, string $color ): void {
		echo '<li style="margin:0">';
		echo '<span style="display:block;font-size:1.8em;line-height:1.2;font-weight:600;color:' . esc_attr( $color ) . '">';
		echo esc_html( number_format_i18n( $value ) );
		echo '</span>';
		echo '<span class="description">' . esc_html( $label ) . '</span>';
		echo '</li>';
	}
}
