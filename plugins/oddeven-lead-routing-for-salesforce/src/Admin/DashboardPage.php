<?php
/**
 * Dashboard screen.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Admin;

use OddevenLeadRouting\Data\ConnectionRepository;
use OddevenLeadRouting\Data\FeedRepository;
use OddevenLeadRouting\Data\SubmissionRepository;
use OddevenLeadRouting\DTO\Connection;
use OddevenLeadRouting\DTO\Feed;
use OddevenLeadRouting\DTO\Submission;
use OddevenLeadRouting\Security\Capabilities;
use OddevenLeadRouting\Security\Encryption;

defined( 'ABSPATH' ) || exit;

/**
 * The landing screen, and the answer to "is it working?".
 *
 * **Status before configuration.** This is the first thing the menu opens, and the
 * first line on it is a plain sentence about whether leads are arriving. The plugin
 * this replaces opens on a configuration table and has no status anywhere, so the only
 * way to discover that leads stopped three days ago is for somebody to go looking in
 * Salesforce.
 *
 * Everything here is a state, not a control panel. Where a state is wrong there is a
 * fix beside it, because a problem an administrator cannot act on is only anxiety.
 */
final class DashboardPage {

	/**
	 * Menu slug. This is the top level entry, so it is also the parent of every other
	 * Oddeven Lead Routing screen.
	 */
	public const SLUG = 'oddeven-lead-routing';

	/**
	 * Window reported, in days.
	 */
	private const WINDOW_DAYS = 7;

	/**
	 * Rows in the latest-submissions table.
	 *
	 * Enough to recognise the last few minutes of traffic, few enough that the screen
	 * stays a summary and Activity stays the place you go to search.
	 */
	private const RECENT_ROWS = 8;

	/**
	 * Submission store.
	 *
	 * @var SubmissionRepository
	 */
	private $submissions;

	/**
	 * Feed store.
	 *
	 * @var FeedRepository
	 */
	private $feeds;

	/**
	 * Connection store.
	 *
	 * @var ConnectionRepository
	 */
	private $connections;

	/**
	 * Encryption, for reporting the key state.
	 *
	 * @var Encryption
	 */
	private $encryption;

	/**
	 * Form adapters, for naming forms the way their author did.
	 *
	 * @var array<string, \OddevenLeadRouting\Contracts\FormAdapterInterface>
	 */
	private $adapters;

	/**
	 * Notices service, for the key status region.
	 *
	 * @var Notices
	 */
	private $notices;

	/**
	 * Key generation offer; this screen is where its form posts to.
	 *
	 * @var KeyOffer
	 */
	private $key_offer;

	/**
	 * Constructor.
	 *
	 * @param SubmissionRepository                                              $submissions Submission store.
	 * @param FeedRepository                                                    $feeds       Feed store.
	 * @param ConnectionRepository                                              $connections Connection store.
	 * @param Encryption                                                        $encryption  Encryption service.
	 * @param array<string, \OddevenLeadRouting\Contracts\FormAdapterInterface> $adapters    Registered adapters.
	 * @param Notices                                                           $notices     Notices service.
	 * @param KeyOffer                                                          $key_offer   Key generation offer.
	 */
	public function __construct(
		SubmissionRepository $submissions,
		FeedRepository $feeds,
		ConnectionRepository $connections,
		Encryption $encryption,
		array $adapters,
		Notices $notices,
		KeyOffer $key_offer
	) {
		$this->submissions = $submissions;
		$this->feeds       = $feeds;
		$this->connections = $connections;
		$this->encryption  = $encryption;
		$this->adapters    = $adapters;
		$this->notices     = $notices;
		$this->key_offer   = $key_offer;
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
	 * Add the top level menu.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		add_menu_page(
			__( 'Oddeven Lead Routing', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Oddeven Lead Routing', 'oddeven-lead-routing-for-salesforce' ),
			Capabilities::READ_SUBMISSIONS,
			self::SLUG,
			array( $this, 'render' ),
			'dashicons-share-alt2',
			58
		);

		// Without this, WordPress labels the first submenu entry after the menu itself.
		add_submenu_page(
			self::SLUG,
			__( 'Dashboard', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Dashboard', 'oddeven-lead-routing-for-salesforce' ),
			Capabilities::READ_SUBMISSIONS,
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
		if ( ! Capabilities::current_user_can( Capabilities::READ_SUBMISSIONS ) ) {
			wp_die( esc_html__( 'You do not have permission to view Oddeven Lead Routing.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		$feeds       = $this->feeds->find_all();
		$connections = $this->connections->find_all();
		$counts      = $this->submissions->count_by_status_since( self::WINDOW_DAYS * 24 );

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Oddeven Lead Routing', 'oddeven-lead-routing-for-salesforce' ) . '</h1>';

		// A generate-a-key request lands here. It is checked before the status region
		// prints so the region can leave its button out while the key is on screen,
		// and before the first-run branch because a fresh install is exactly when the
		// key is missing.
		$generating = $this->key_offer->is_requested();

		$this->notices->render_status_region( ! $generating );
		$this->key_offer->render_generated();

		if ( array() === $connections && array() === $feeds ) {
			$this->render_first_run();
			echo '</div>';

			return;
		}

		$this->render_headline( $counts );
		$this->render_problems( $feeds, $connections );
		$this->render_connections( $connections );
		$this->render_forms( $feeds );
		$this->render_recent( $feeds );

		echo '</div>';
	}

	/**
	 * One sentence, in plain English, about whether this is working.
	 *
	 * @param array<string, int> $counts Counts by status in the window.
	 * @return void
	 */
	private function render_headline( array $counts ): void {
		$delivered = (int) ( $counts[ Submission::STATUS_SUCCESS ] ?? 0 );
		$failed    = (int) ( $counts[ Submission::STATUS_DEAD ] ?? 0 );
		$waiting   = (int) ( $counts[ Submission::STATUS_PENDING ] ?? 0 ) + (int) ( $counts[ Submission::STATUS_FAILED ] ?? 0 );

		if ( $failed > 0 ) {
			echo '<div class="notice notice-error inline" style="padding:1em 1.5em;margin:1em 0"><p style="font-size:1.2em;margin:0">';
			echo '<strong>' . esc_html__( 'Attention needed', 'oddeven-lead-routing-for-salesforce' ) . '</strong> — ';
			printf(
				/* translators: %d: number of submissions that failed. */
				esc_html( _n( '%d submission failed to deliver.', '%d submissions failed to deliver.', $failed, 'oddeven-lead-routing-for-salesforce' ) ),
				(int) $failed
			);
			echo ' ';
			printf(
				'<a class="button button-small" href="%1$s">%2$s</a>',
				esc_url(
					add_query_arg(
						array(
							'page'   => ActivityPage::SLUG,
							'status' => Submission::STATUS_DEAD,
						),
						admin_url( 'admin.php' )
					)
				),
				esc_html__( 'Review', 'oddeven-lead-routing-for-salesforce' )
			);
			echo '</p></div>';

			return;
		}

		if ( 0 === $delivered && 0 === $waiting ) {
			echo '<div class="notice notice-info inline" style="padding:1em 1.5em;margin:1em 0"><p style="font-size:1.2em;margin:0">';
			echo '<strong>' . esc_html__( 'Nothing has come through yet', 'oddeven-lead-routing-for-salesforce' ) . '</strong> — ';
			esc_html_e( 'no form submissions in the last 7 days.', 'oddeven-lead-routing-for-salesforce' );
			echo '</p></div>';

			return;
		}

		echo '<div class="notice notice-success inline" style="padding:1em 1.5em;margin:1em 0"><p style="font-size:1.2em;margin:0">';
		echo '<strong>' . esc_html__( 'Working', 'oddeven-lead-routing-for-salesforce' ) . '</strong> — ';
		printf(
			/* translators: %d: number of submissions delivered. */
			esc_html( _n( '%d lead delivered in the last 7 days, none failed.', '%d leads delivered in the last 7 days, none failed.', $delivered, 'oddeven-lead-routing-for-salesforce' ) ),
			(int) $delivered
		);
		echo '</p></div>';
	}

	/**
	 * Problems, and only when there are any.
	 *
	 * Each one names what to do. A list of conditions with no actions attached is a
	 * list of things to worry about.
	 *
	 * @param array<int, Feed>       $feeds       Feeds.
	 * @param array<int, Connection> $connections Connections.
	 * @return void
	 */
	private function render_problems( array $feeds, array $connections ): void {
		$problems = array();

		if ( ! $this->encryption->is_available() ) {
			$problems[] = array(
				__( 'Salesforce credentials cannot be stored.', 'oddeven-lead-routing-for-salesforce' ),
				__( 'LBSF_ENCRYPTION_KEY is missing from wp-config.php, or is not usable, so nothing can be saved or sent. Generate a key at the top of this screen, or see Site Health for the detail.', 'oddeven-lead-routing-for-salesforce' ),
				admin_url( 'site-health.php' ),
				__( 'See Site Health', 'oddeven-lead-routing-for-salesforce' ),
			);
		}

		foreach ( $connections as $connection ) {
			if ( Connection::STATUS_ERROR === $connection->get_status() ) {
				// The two flows fail for different reasons and are fixed in different
				// places, so one sentence covering both would send half the readers to
				// the wrong screen. A signed-in grant is revoked or expired and needs
				// signing in again; client credentials is a setup fault in the org.
				$signed_in = Connection::FLOW_WEB_SERVER === $connection->get_auth_flow();

				$problems[] = array(
					sprintf(
						/* translators: %s: connection label. */
						__( '"%s" cannot deliver to Salesforce.', 'oddeven-lead-routing-for-salesforce' ),
						$connection->get_label()
					),
					$signed_in
						? __( 'Salesforce is refusing the stored sign-in, so every submission through this connection is failing. Signing in again replaces the grant and keeps the connection, its settings and every form pointing at it.', 'oddeven-lead-routing-for-salesforce' )
						: __( 'Salesforce refused these credentials, so every submission through this connection is failing. Test it to see what Salesforce said. Credentials, the client credentials flow, and the Run As user are the usual causes.', 'oddeven-lead-routing-for-salesforce' ),
					$this->health_url( $connection ),
					$signed_in
						? __( 'Reconnect', 'oddeven-lead-routing-for-salesforce' )
						: __( 'Check the connection', 'oddeven-lead-routing-for-salesforce' ),
				);
			}
		}

		$testing = array();

		foreach ( $feeds as $feed ) {
			if ( $feed->is_test_mode() && $feed->is_active() ) {
				$testing[] = $this->feed_label( $feed, $feeds );
			}
		}

		if ( array() !== $testing ) {
			$problems[] = array(
				__( 'Some forms are in Test Mode, so nothing is being sent.', 'oddeven-lead-routing-for-salesforce' ),
				sprintf(
					/* translators: %s: comma separated form names. */
					__( 'Submissions from %s are being recorded but deliberately not delivered. Turn Test Mode off to go live.', 'oddeven-lead-routing-for-salesforce' ),
					implode( ', ', $testing )
				),
				add_query_arg( 'page', FormsPage::SLUG, admin_url( 'admin.php' ) ),
				__( 'Open forms', 'oddeven-lead-routing-for-salesforce' ),
			);
		}

		if ( array() === $connections ) {
			$problems[] = array(
				__( 'Salesforce is not connected.', 'oddeven-lead-routing-for-salesforce' ),
				__( 'Submissions are being recorded, but nothing can be delivered until a connection exists.', 'oddeven-lead-routing-for-salesforce' ),
				add_query_arg( 'page', ConnectionsPage::SLUG, admin_url( 'admin.php' ) ),
				__( 'Connect Salesforce', 'oddeven-lead-routing-for-salesforce' ),
			);
		}

		if ( array() === $problems ) {
			return;
		}

		echo '<h2>' . esc_html__( 'Needs your attention', 'oddeven-lead-routing-for-salesforce' ) . '</h2>';
		echo '<table class="widefat striped" style="max-width:60em"><tbody>';

		foreach ( $problems as $problem ) {
			echo '<tr><td>';
			echo '<strong>' . esc_html( (string) $problem[0] ) . '</strong><br>';
			echo '<span class="description">' . esc_html( (string) $problem[1] ) . '</span>';
			echo '</td><td style="width:12em;text-align:right">';
			printf(
				'<a class="button button-small" href="%1$s">%2$s</a>',
				esc_url( (string) $problem[2] ),
				esc_html( (string) $problem[3] )
			);
			echo '</td></tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * The connection card.
	 *
	 * @param array<int, Connection> $connections Connections.
	 * @return void
	 */
	private function render_connections( array $connections ): void {
		if ( array() === $connections || ! Capabilities::current_user_can( Capabilities::READ_CONNECTIONS ) ) {
			return;
		}

		echo '<h2>' . esc_html__( 'Salesforce', 'oddeven-lead-routing-for-salesforce' ) . '</h2>';
		echo '<table class="widefat striped" style="max-width:60em"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Org', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Environment', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Sign in method', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Last confirmed', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $connections as $connection ) {
			echo '<tr>';
			echo '<td><strong>' . esc_html( $connection->get_label() ) . '</strong>';

			$org = (string) $connection->get_org_id();

			if ( '' !== $org ) {
				echo '<br><span class="description"><code>' . esc_html( $org ) . '</code></span>';
			}

			echo '</td>';

			echo '<td>' . esc_html(
				Connection::ENVIRONMENT_SANDBOX === $connection->get_environment()
					? __( 'Sandbox', 'oddeven-lead-routing-for-salesforce' )
					: __( 'Production', 'oddeven-lead-routing-for-salesforce' )
			) . '</td>';

			echo '<td>' . esc_html( $this->auth_label( $connection ) ) . '</td>';

			echo '<td>';
			$verified = (string) $connection->get_last_verified_at();

			if ( '' !== $verified ) {
				echo esc_html( $this->local_time( $verified ) );
			} else {
				echo '<span class="description">' . esc_html__( 'Never tested', 'oddeven-lead-routing-for-salesforce' ) . '</span>';
			}

			echo '</td></tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Per-form summary for the window.
	 *
	 * @param array<int, Feed> $feeds Feeds.
	 * @return void
	 */
	private function render_forms( array $feeds ): void {
		if ( array() === $feeds ) {
			return;
		}

		$stats = $this->submissions->stats_by_feed_since( self::WINDOW_DAYS );
		$last  = $this->submissions->last_delivery_by_feed();

		echo '<h2>' . esc_html__( 'Forms, last 7 days', 'oddeven-lead-routing-for-salesforce' ) . '</h2>';
		echo '<table class="widefat striped" style="max-width:60em"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Form', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Sent', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Failed', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Waiting', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Last delivery', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $feeds as $feed ) {
			$id      = (int) $feed->get_id();
			$counts  = $stats[ $id ] ?? array();
			$failed  = (int) ( $counts[ Submission::STATUS_DEAD ] ?? 0 );
			$waiting = (int) ( $counts[ Submission::STATUS_PENDING ] ?? 0 ) + (int) ( $counts[ Submission::STATUS_FAILED ] ?? 0 );

			echo '<tr>';
			echo '<td><strong>' . esc_html( $this->form_title( $feed ) ) . '</strong>';

			// One form can feed several destinations, and then the form's own title
			// names every row identically. The name is what tells them apart, so it
			// appears whenever it is not simply repeating the title.
			$name = $feed->get_name();

			if ( '' !== $name && $name !== $this->form_title( $feed ) ) {
				echo '<br><span class="description">' . esc_html( $name ) . '</span>';
			}

			echo '</td>';
			echo '<td>' . esc_html( (string) (int) ( $counts[ Submission::STATUS_SUCCESS ] ?? 0 ) ) . '</td>';

			echo '<td>';

			if ( $failed > 0 ) {
				printf(
					'<a href="%1$s"><strong style="color:#b32d2e">%2$d</strong></a>',
					esc_url(
						add_query_arg(
							array(
								'page'   => ActivityPage::SLUG,
								'feed'   => $id,
								'status' => Submission::STATUS_DEAD,
							),
							admin_url( 'admin.php' )
						)
					),
					(int) $failed
				);
			} else {
				echo '0';
			}

			echo '</td>';
			echo '<td>' . esc_html( (string) $waiting ) . '</td>';

			echo '<td>';

			if ( isset( $last[ $id ] ) ) {
				echo esc_html( $this->local_time( $last[ $id ] ) );
			} else {
				echo '<span class="description">' . esc_html__( 'Never', 'oddeven-lead-routing-for-salesforce' ) . '</span>';
			}

			echo '</td></tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * The last few submissions, whatever happened to them.
	 *
	 * The counts above answer "is it working"; this answers "did mine arrive", which
	 * is the question somebody actually opens the admin holding -- usually about one
	 * specific person who filled the form in ten minutes ago. Reaching it through
	 * Activity and its filters is three clicks to learn something the landing screen
	 * had room to say.
	 *
	 * @param array<int, Feed> $feeds Feeds, for naming the form a row came from.
	 * @return void
	 */
	private function render_recent( array $feeds ): void {
		$rows = $this->submissions->find_all( array( 'limit' => self::RECENT_ROWS ) );

		if ( array() === $rows ) {
			return;
		}

		$names = array();

		foreach ( $feeds as $feed ) {
			$names[ (int) $feed->get_id() ] = $this->feed_label( $feed, $feeds );
		}

		echo '<h2>' . esc_html__( 'Latest submissions', 'oddeven-lead-routing-for-salesforce' ) . '</h2>';
		echo '<table class="widefat striped" style="max-width:60em"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'When', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Form', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Submitted by', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Result', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $rows as $row ) {
			$status  = isset( $row['status'] ) && is_string( $row['status'] ) ? $row['status'] : '';
			$feed_id = isset( $row['feed_id'] ) ? (int) $row['feed_id'] : 0;
			$label   = $this->submissions->subject_label( $row );

			echo '<tr>';
			echo '<td>' . esc_html( $this->local_time( isset( $row['created_at'] ) && is_string( $row['created_at'] ) ? $row['created_at'] : '' ) ) . '</td>';
			echo '<td>' . esc_html( $names[ $feed_id ] ?? __( 'Deleted form', 'oddeven-lead-routing-for-salesforce' ) ) . '</td>';

			// Payload logging is off by default, so many rows genuinely have no
			// address to show. Saying so is better than an empty cell, which reads
			// like a fault rather than a setting.
			echo '<td>';

			if ( '' !== $label ) {
				echo esc_html( $label );
			} else {
				echo '<span class="description">' . esc_html__( 'Not recorded', 'oddeven-lead-routing-for-salesforce' ) . '</span>';
			}

			echo '</td>';

			printf(
				'<td><strong style="color:%1$s">%2$s</strong></td>',
				esc_attr( Labels::submission_colour( $status ) ),
				esc_html( Labels::submission_status( $status ) )
			);

			echo '</tr>';
		}

		echo '</tbody></table>';

		printf(
			'<p><a href="%1$s">%2$s</a></p>',
			esc_url( add_query_arg( 'page', ActivityPage::SLUG, admin_url( 'admin.php' ) ) ),
			esc_html__( 'See all activity', 'oddeven-lead-routing-for-salesforce' )
		);
	}

	/**
	 * The first-run screen: one thing to do, and why.
	 *
	 * @return void
	 */
	private function render_first_run(): void {
		echo '<div class="notice notice-info inline" style="padding:1.5em;margin-top:1em;max-width:46em">';
		echo '<h2 style="margin-top:0">' . esc_html__( 'Send your form submissions to Salesforce', 'oddeven-lead-routing-for-salesforce' ) . '</h2>';
		echo '<p>';
		esc_html_e( 'Connect Salesforce once, then choose which forms send to it and what they should create. Submissions are stored here first, so a slow or unreachable Salesforce never breaks a form or loses a lead.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p><p>';

		printf(
			'<a class="button button-primary button-hero" href="%1$s">%2$s</a>',
			esc_url( add_query_arg( 'page', ConnectionsPage::SLUG, admin_url( 'admin.php' ) ) ),
			esc_html__( 'Connect Salesforce', 'oddeven-lead-routing-for-salesforce' )
		);

		echo '</p></div>';
	}

	/**
	 * The health view for one connection.
	 *
	 * A problem row points at the screen that explains it and carries both remedies,
	 * rather than the list, which makes the reader find the row again.
	 *
	 * @param Connection $connection Connection.
	 * @return string
	 */
	private function health_url( Connection $connection ): string {
		return add_query_arg(
			array(
				'page'       => ConnectionsPage::SLUG,
				'action'     => 'health',
				'connection' => (int) $connection->get_id(),
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * A human name for a connection's sign-in method.
	 *
	 * @param Connection $connection Connection.
	 * @return string
	 */
	private function auth_label( Connection $connection ): string {
		return Labels::auth_flow( $connection->get_auth_flow() );
	}

	/**
	 * A form title that stays unambiguous when a form feeds more than one destination.
	 *
	 * Naming only the form would claim every submission from it is affected, which is
	 * wrong the moment a second connected form on the same form is not.
	 *
	 * @param Feed             $feed  Feed.
	 * @param array<int, Feed> $feeds All feeds, to tell whether the title is ambiguous.
	 * @return string
	 */
	private function feed_label( Feed $feed, array $feeds ): string {
		$title = $this->form_title( $feed );
		$name  = $feed->get_name();

		if ( '' === $name || $name === $title || ! $this->form_is_shared( $feed, $feeds ) ) {
			return $title;
		}

		return sprintf(
			/* translators: 1: host form title, 2: the name given to this connected form. */
			__( '%1$s (%2$s)', 'oddeven-lead-routing-for-salesforce' ),
			$title,
			$name
		);
	}

	/**
	 * Whether another connected form draws from the same host form.
	 *
	 * Qualifying a name that is already unique is noise, and repeated down a column it
	 * reads as though every row were a special case. So the qualifier appears only
	 * where it settles a real ambiguity.
	 *
	 * @param Feed             $feed  Feed under consideration.
	 * @param array<int, Feed> $feeds All feeds.
	 * @return bool
	 */
	private function form_is_shared( Feed $feed, array $feeds ): bool {
		$seen = 0;

		foreach ( $feeds as $other ) {
			if ( $other->get_source() === $feed->get_source()
				&& (string) $other->get_source_form_id() === (string) $feed->get_source_form_id() ) {
				++$seen;
			}

			if ( $seen > 1 ) {
				return true;
			}
		}

		return false;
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
}
