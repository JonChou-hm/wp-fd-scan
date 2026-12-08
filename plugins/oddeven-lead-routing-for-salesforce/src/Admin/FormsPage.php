<?php
/**
 * Forms screen.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Admin;

use OddevenLeadRouting\Data\ConnectionRepository;
use OddevenLeadRouting\Data\FeedRepository;
use OddevenLeadRouting\Data\SubmissionRepository;
use OddevenLeadRouting\DTO\Feed;
use OddevenLeadRouting\DTO\Submission;
use OddevenLeadRouting\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Which WordPress forms send to Salesforce, and whether they are working.
 *
 * The data model calls these feeds. Nobody outside this codebase has ever called them
 * that, so the screen calls them forms, and names each one after the form its author
 * created rather than after our row.
 *
 * Two failures from the incumbent are inverted here in particular:
 *
 * - It lists feeds as "Feed #2" with no column showing which WordPress form they
 *   serve, so identifying one means opening it. The form's own title is the first
 *   column here, and the only name that appears at all unless two feeds share a form.
 * - It shows no status anywhere, so nothing tells you whether leads are flowing. Each
 *   row carries the last seven days and the last delivery, and a failure count is a
 *   link straight to those failures rather than a number to go hunting for.
 */
final class FormsPage {

	/**
	 * Menu slug.
	 */
	public const SLUG = 'oddeven-lead-routing-forms';

	/**
	 * Window reported per row, in days.
	 */
	private const WINDOW_DAYS = 7;

	/**
	 * Feed store.
	 *
	 * @var FeedRepository
	 */
	private $feeds;

	/**
	 * Submission store.
	 *
	 * @var SubmissionRepository
	 */
	private $submissions;

	/**
	 * Connection store.
	 *
	 * @var ConnectionRepository
	 */
	private $connections;

	/**
	 * Form adapters, for naming forms the way their author did.
	 *
	 * @var array<string, \OddevenLeadRouting\Contracts\FormAdapterInterface>
	 */
	private $adapters;

	/**
	 * Detector for another plugin also delivering to Salesforce.
	 *
	 * @var IncumbentDetector
	 */
	private $incumbents;

	/**
	 * Constructor.
	 *
	 * @param FeedRepository                                                    $feeds       Feed store.
	 * @param SubmissionRepository                                              $submissions Submission store.
	 * @param ConnectionRepository                                              $connections Connection store.
	 * @param array<string, \OddevenLeadRouting\Contracts\FormAdapterInterface> $adapters    Registered adapters.
	 * @param IncumbentDetector                                                 $incumbents  Conflict detector.
	 */
	public function __construct(
		FeedRepository $feeds,
		SubmissionRepository $submissions,
		ConnectionRepository $connections,
		array $adapters,
		IncumbentDetector $incumbents
	) {
		$this->feeds       = $feeds;
		$this->submissions = $submissions;
		$this->connections = $connections;
		$this->adapters    = $adapters;
		$this->incumbents  = $incumbents;
	}

	/**
	 * Hook the screen into the admin.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
	}

	/**
	 * Add the submenu entry.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		add_submenu_page(
			DashboardPage::SLUG,
			__( 'Forms', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Forms', 'oddeven-lead-routing-for-salesforce' ),
			Capabilities::READ_FEEDS,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! Capabilities::current_user_can( Capabilities::READ_FEEDS ) ) {
			wp_die( esc_html__( 'You do not have permission to view connected forms.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		$feeds = $this->feeds->find_all();

		echo '<div class="wrap">';
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Forms', 'oddeven-lead-routing-for-salesforce' ) . '</h1>';

		if ( Capabilities::current_user_can( Capabilities::EDIT_FEEDS ) ) {
			printf(
				' <a class="page-title-action" href="%1$s">%2$s</a>',
				esc_url(
					add_query_arg(
						array(
							'page'   => FeedsPage::SLUG,
							'action' => 'new',
						),
						admin_url( 'admin.php' )
					)
				),
				esc_html__( 'Connect a form', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		printf(
			' <a class="page-title-action" href="%1$s">%2$s</a>',
			esc_url( add_query_arg( 'page', CustomFormsPage::SLUG, admin_url( 'admin.php' ) ) ),
			esc_html__( 'Custom forms', 'oddeven-lead-routing-for-salesforce' )
		);

		echo '<hr class="wp-header-end">';

		$this->render_conflict_warning();

		if ( array() === $feeds ) {
			$this->render_empty_state();
			echo '</div>';

			return;
		}

		$this->render_table( $feeds );
		echo '</div>';
	}

	/**
	 * What to do when nothing is connected yet.
	 *
	 * A designed answer to "what now?" rather than an empty table with headings over
	 * nothing, which is what the incumbent shows and which tells a new administrator
	 * neither what went wrong nor what to do.
	 *
	 * @return void
	 */
	private function render_empty_state(): void {
		$has_connection = array() !== $this->connections->find_all();

		echo '<div class="notice notice-info inline" style="padding:1.5em;margin-top:1em"><h2 style="margin-top:0">';
		esc_html_e( 'No forms are sending to Salesforce yet.', 'oddeven-lead-routing-for-salesforce' );
		echo '</h2><p style="max-width:40em">';

		if ( $has_connection ) {
			esc_html_e( 'Salesforce is connected. Choose a form on this site, say which Salesforce record it should create, and match up the fields.', 'oddeven-lead-routing-for-salesforce' );
			echo '</p><p>';
			printf(
				'<a class="button button-primary" href="%1$s">%2$s</a>',
				esc_url(
					add_query_arg(
						array(
							'page'   => FeedsPage::SLUG,
							'action' => 'new',
						),
						admin_url( 'admin.php' )
					)
				),
				esc_html__( 'Connect a form', 'oddeven-lead-routing-for-salesforce' )
			);
		} else {
			esc_html_e( 'Connect Salesforce first. Once it is connected you can choose which forms send to it, and what they create.', 'oddeven-lead-routing-for-salesforce' );
			echo '</p><p>';
			printf(
				'<a class="button button-primary" href="%1$s">%2$s</a>',
				esc_url( add_query_arg( 'page', ConnectionsPage::SLUG, admin_url( 'admin.php' ) ) ),
				esc_html__( 'Connect Salesforce', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		echo '</p></div>';
	}

	/**
	 * The table.
	 *
	 * @param array<int, Feed> $feeds Feeds.
	 * @return void
	 */
	private function render_table( array $feeds ): void {
		$stats = $this->submissions->stats_by_feed_since( self::WINDOW_DAYS );
		$last  = $this->submissions->last_delivery_by_feed();
		$names = $this->display_names( $feeds );

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Form', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Sends to', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Status', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Last 7 days', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Last delivery', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'oddeven-lead-routing-for-salesforce' ) . '</span></th>';
		echo '</tr></thead><tbody>';

		foreach ( $feeds as $feed ) {
			$this->render_row( $feed, $names, $stats, $last );
		}

		echo '</tbody></table>';
	}

	/**
	 * One row.
	 *
	 * @param Feed                           $feed  Feed.
	 * @param array<int, string>             $names Display names by feed id.
	 * @param array<int, array<string, int>> $stats Counts by feed id.
	 * @param array<int, string>             $last  Last delivery by feed id.
	 * @return void
	 */
	private function render_row( Feed $feed, array $names, array $stats, array $last ): void {
		$id      = (int) $feed->get_id();
		$counts  = $stats[ $id ] ?? array();
		$sent    = (int) ( $counts[ Submission::STATUS_SUCCESS ] ?? 0 );
		$failed  = (int) ( $counts[ Submission::STATUS_DEAD ] ?? 0 );
		$waiting = (int) ( $counts[ Submission::STATUS_PENDING ] ?? 0 ) + (int) ( $counts[ Submission::STATUS_FAILED ] ?? 0 );
		$tested  = (int) ( $counts[ Submission::STATUS_TEST ] ?? 0 );

		echo '<tr>';

		echo '<td><strong>' . esc_html( $names[ $id ] ?? $feed->get_name() ) . '</strong></td>';
		echo '<td>' . esc_html( $this->destination( $feed ) ) . '</td>';

		echo '<td>';
		$this->render_status( $feed, $failed );
		echo '</td>';

		echo '<td>';
		$this->render_window( $id, $sent, $failed, $waiting, $tested );
		echo '</td>';

		echo '<td>';

		if ( isset( $last[ $id ] ) ) {
			echo esc_html( $this->local_time( $last[ $id ] ) );
		} else {
			echo '<span class="description">' . esc_html__( 'Never', 'oddeven-lead-routing-for-salesforce' ) . '</span>';
		}

		echo '</td>';

		echo '<td>';

		if ( Capabilities::current_user_can( Capabilities::EDIT_FEEDS ) ) {
			printf(
				'<a class="button button-small" href="%1$s">%2$s</a>',
				esc_url(
					add_query_arg(
						array(
							'page' => FeedsPage::SLUG,
							'feed' => $id,
						),
						admin_url( 'admin.php' )
					)
				),
				esc_html__( 'Edit', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		echo '</td></tr>';
	}

	/**
	 * The status badge.
	 *
	 * Needs attention outranks everything else: a form quietly failing is the state
	 * worth interrupting for, and it is the one the incumbent never shows.
	 *
	 * @param Feed $feed   Feed.
	 * @param int  $failed Failures in the window.
	 * @return void
	 */
	private function render_status( Feed $feed, int $failed ): void {
		if ( $failed > 0 ) {
			$this->badge( __( 'Needs attention', 'oddeven-lead-routing-for-salesforce' ), '#b32d2e' );

			return;
		}

		if ( $feed->is_test_mode() ) {
			$this->badge( __( 'Test mode', 'oddeven-lead-routing-for-salesforce' ), '#8a4b00' );
			echo '<br><span class="description">' . esc_html__( 'Nothing is being sent', 'oddeven-lead-routing-for-salesforce' ) . '</span>';

			return;
		}

		if ( ! $feed->is_active() ) {
			$this->badge( __( 'Paused', 'oddeven-lead-routing-for-salesforce' ), '#646970' );

			return;
		}

		$this->badge( __( 'Active', 'oddeven-lead-routing-for-salesforce' ), '#00694e' );
	}

	/**
	 * The seven day figures, with failures linking to the failures themselves.
	 *
	 * @param int $feed_id Feed id.
	 * @param int $sent    Delivered.
	 * @param int $failed  Failed.
	 * @param int $waiting Waiting or retrying.
	 * @param int $tested  Processed in Test Mode.
	 * @return void
	 */
	private function render_window( int $feed_id, int $sent, int $failed, int $waiting, int $tested ): void {
		if ( 0 === $sent && 0 === $failed && 0 === $waiting && 0 === $tested ) {
			echo '<span class="description">' . esc_html__( 'Nothing yet', 'oddeven-lead-routing-for-salesforce' ) . '</span>';

			return;
		}

		$parts = array();

		if ( $sent > 0 ) {
			/* translators: %d: number of submissions delivered. */
			$parts[] = esc_html( sprintf( _n( '%d sent', '%d sent', $sent, 'oddeven-lead-routing-for-salesforce' ), $sent ) );
		}

		if ( $failed > 0 ) {
			$parts[] = sprintf(
				'<a href="%1$s"><strong style="color:#b32d2e">%2$s</strong></a>',
				esc_url(
					add_query_arg(
						array(
							'page'   => ActivityPage::SLUG,
							'feed'   => $feed_id,
							'status' => Submission::STATUS_DEAD,
						),
						admin_url( 'admin.php' )
					)
				),
				/* translators: %d: number of submissions that failed. */
				esc_html( sprintf( _n( '%d failed', '%d failed', $failed, 'oddeven-lead-routing-for-salesforce' ), $failed ) )
			);
		}

		if ( $waiting > 0 ) {
			/* translators: %d: number of submissions still being attempted. */
			$parts[] = esc_html( sprintf( _n( '%d waiting', '%d waiting', $waiting, 'oddeven-lead-routing-for-salesforce' ), $waiting ) );
		}

		if ( $tested > 0 ) {
			/* translators: %d: number of submissions processed in Test Mode. */
			$parts[] = esc_html( sprintf( _n( '%d tested', '%d tested', $tested, 'oddeven-lead-routing-for-salesforce' ), $tested ) );
		}

		// Escaped piecewise above; the failure part carries a link by design.
		echo wp_kses_post( implode( ' &middot; ', $parts ) );
	}

	/**
	 * Where a feed sends, in words rather than in our nouns.
	 *
	 * @param Feed $feed Feed.
	 * @return string
	 */
	private function destination( Feed $feed ): string {
		$object = (string) $feed->get_sobject();
		$object = '' !== $object ? $object : __( 'Lead', 'oddeven-lead-routing-for-salesforce' );

		if ( Feed::TRANSPORT_WEB_TO_LEAD === $feed->get_transport() ) {
			return sprintf(
				/* translators: %s: Salesforce object name. */
				__( 'Salesforce %s (unconfirmed)', 'oddeven-lead-routing-for-salesforce' ),
				$object
			);
		}

		return sprintf(
			/* translators: %s: Salesforce object name. */
			__( 'Salesforce %s', 'oddeven-lead-routing-for-salesforce' ),
			$object
		);
	}

	/**
	 * Display names for every feed, disambiguated only where they collide.
	 *
	 * The form's own title is what an administrator recognises, so it is used alone
	 * wherever it is unambiguous. Two feeds on one form get the destination appended --
	 * "Contact form 1 — Lead", "Contact form 1 — Case" -- which is the distinction that
	 * actually separates them.
	 *
	 * @param array<int, Feed> $feeds Feeds.
	 * @return array<int, string> Feed id to display name.
	 */
	private function display_names( array $feeds ): array {
		$titles = array();
		$counts = array();

		foreach ( $feeds as $feed ) {
			$title = $this->form_title( $feed );

			$titles[ (int) $feed->get_id() ] = $title;
			$counts[ $title ]                = ( $counts[ $title ] ?? 0 ) + 1;
		}

		$names = array();

		foreach ( $feeds as $feed ) {
			$id    = (int) $feed->get_id();
			$title = $titles[ $id ];

			// Qualify with the name it was given, not with the object it sends to:
			// two connected forms on one form commonly both create Leads, and then
			// the object distinguishes nothing.
			$suffix = $feed->get_name();

			if ( '' === $suffix || $suffix === $title ) {
				$suffix = (string) $feed->get_sobject();
			}

			$names[ $id ] = ( $counts[ $title ] ?? 0 ) > 1
				? $title . ' — ' . $suffix
				: $title;
		}

		return $names;
	}

	/**
	 * The host form's own title, falling back to the feed's name.
	 *
	 * @param Feed $feed Feed.
	 * @return string
	 */
	private function form_title( Feed $feed ): string {
		$adapter = $this->adapters[ $feed->get_source() ] ?? null;

		if ( null !== $adapter ) {
			$title = $adapter->get_form_title( $feed->get_source_form_id() );

			if ( '' !== $title ) {
				return $title;
			}
		}

		return '' !== $feed->get_name() ? $feed->get_name() : __( 'Untitled form', 'oddeven-lead-routing-for-salesforce' );
	}

	/**
	 * Warn that another plugin is also sending this site's forms to Salesforce.
	 *
	 * @return void
	 */
	private function render_conflict_warning(): void {
		$conflicting = $this->incumbents->conflicting_plugins();

		if ( array() === $conflicting ) {
			return;
		}

		echo '<div class="notice notice-error inline" style="margin:1em 0"><p><strong>';
		esc_html_e( 'Another plugin is also sending this site to Salesforce.', 'oddeven-lead-routing-for-salesforce' );
		echo '</strong></p><p>';

		printf(
			/* translators: %s: comma separated plugin names. */
			esc_html__( 'Still active: %s. While both are running, one form submission is sent twice and Salesforce receives duplicate records.', 'oddeven-lead-routing-for-salesforce' ),
			'<strong>' . esc_html( implode( ', ', $conflicting ) ) . '</strong>'
		);

		echo '</p><p>';
		esc_html_e( 'Check the mapping in Test Mode first, then deactivate the other plugin and switch this one out of Test Mode together.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p></div>';
	}

	/**
	 * A UTC timestamp in the site's timezone and format.
	 *
	 * @param string $utc UTC datetime.
	 * @return string
	 */
	private function local_time( string $utc ): string {
		$timestamp = strtotime( $utc . ' UTC' );

		if ( false === $timestamp ) {
			return $utc;
		}

		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	/**
	 * A status badge: text, with colour as a second signal.
	 *
	 * @param string $text  Status wording.
	 * @param string $color Text colour.
	 * @return void
	 */
	private function badge( string $text, string $color ): void {
		printf( '<strong style="color:%1$s">%2$s</strong>', esc_attr( $color ), esc_html( $text ) );
	}
}
