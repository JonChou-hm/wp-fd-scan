<?php
/**
 * Activity screen.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Admin;

use OddevenLeadRouting\Data\ConnectionRepository;
use OddevenLeadRouting\Data\FeedRepository;
use OddevenLeadRouting\Data\SubmissionRepository;
use OddevenLeadRouting\Queue\Scheduler;
use OddevenLeadRouting\DTO\Feed;
use OddevenLeadRouting\DTO\Submission;
use OddevenLeadRouting\Queue\RetryPolicy;
use OddevenLeadRouting\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * What happened to each submission, in the words of someone who did not build this.
 *
 * Replaces the submissions list, and inverts the specific failures catalogued from a
 * live install of the plugin this one replaces:
 *
 * - **Never claim what we cannot know.** A REST write that returned a record id and a
 *   Web-to-Lead post that returned nothing are different facts and are shown as
 *   different things. The incumbent renders a green tick and "entry created TRUE" for
 *   Web-to-Lead, which is a statement it has no way to support. That distinction is
 *   the product's whole thesis, so it gets the most prominent column.
 * - **No permanently empty columns.** Every column here carries a value on nearly
 *   every row. "Salesforce ID: N/A" repeated down a page is not information.
 * - **Submitted by, not Entry ID.** A human recognises an email address. Nobody has
 *   ever recognised an entry id, and 0 is not even an entry id.
 * - **Every failure names its fix.** The error text comes from
 *   {@see \OddevenLeadRouting\Salesforce\RestErrorExplainer}, which describes the mapping row
 *   to change rather than the Salesforce error code.
 *
 * Status is conveyed in words. Colour is an addition to the text, never the carrier
 * of it, because a colour-blind administrator and a screen reader both get the text.
 */
final class ActivityPage {

	/**
	 * Menu slug.
	 */
	public const SLUG = 'oddeven-lead-routing-activity';

	/**
	 * Action name used by the replay handler.
	 */
	private const ACTION_REPLAY = 'lbsf_replay_submissions';

	/**
	 * Rows per page.
	 */
	private const PER_PAGE = 25;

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
	 * Connection store, for linking a record back to its org.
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
	 * Queue, for putting a replayed submission back on it.
	 *
	 * @var Scheduler
	 */
	private $scheduler;

	/**
	 * Feeds by id, resolved once per request.
	 *
	 * @var array<int, Feed>|null
	 */
	private $feed_cache = null;

	/**
	 * Constructor.
	 *
	 * @param SubmissionRepository                                              $submissions Submission store.
	 * @param FeedRepository                                                    $feeds       Feed store.
	 * @param ConnectionRepository                                              $connections Connection store.
	 * @param array<string, \OddevenLeadRouting\Contracts\FormAdapterInterface> $adapters   Registered adapters.
	 * @param Scheduler                                                         $scheduler  Queue.
	 */
	public function __construct(
		SubmissionRepository $submissions,
		FeedRepository $feeds,
		ConnectionRepository $connections,
		array $adapters,
		Scheduler $scheduler
	) {
		$this->submissions = $submissions;
		$this->feeds       = $feeds;
		$this->connections = $connections;
		$this->adapters    = $adapters;
		$this->scheduler   = $scheduler;
	}

	/**
	 * Hook the screen into the admin.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_' . self::ACTION_REPLAY, array( $this, 'handle_replay' ) );
	}

	/**
	 * Send a submission again.
	 *
	 * @return void
	 */
	public function handle_replay(): void {
		if ( ! Capabilities::current_user_can( Capabilities::REPLAY_SUBMISSIONS ) ) {
			wp_die(
				esc_html__( 'You do not have permission to replay submissions.', 'oddeven-lead-routing-for-salesforce' ),
				'',
				array( 'response' => 403 )
			);
		}

		check_admin_referer( self::ACTION_REPLAY );

		$id    = isset( $_POST['submission'] ) && is_numeric( $_POST['submission'] ) ? (int) $_POST['submission'] : 0;
		$count = 0;

		if ( $id > 0 ) {
			$row = $this->submissions->find( $id );

			if ( null !== $row ) {
				$count += $this->requeue( $row ) ? 1 : 0;
			}
		}

		$referer = wp_get_referer();

		wp_safe_redirect(
			add_query_arg(
				'lbsf_replayed',
				$count,
				false === $referer ? add_query_arg( 'page', self::SLUG, admin_url( 'admin.php' ) ) : $referer
			)
		);
		exit;
	}

	/**
	 * Put one submission back on the queue.
	 *
	 * @param array<string, mixed> $row Submission row.
	 * @return bool
	 */
	private function requeue( array $row ): bool {
		$id   = isset( $row['id'] ) && is_numeric( $row['id'] ) ? (int) $row['id'] : 0;
		$uuid = isset( $row['uuid'] ) && is_string( $row['uuid'] ) ? $row['uuid'] : '';

		if ( 0 === $id || '' === $uuid ) {
			return false;
		}

		// A submission whose payload was purged has nothing left to send.
		if ( ! isset( $row['payload_enc'] ) || ! is_string( $row['payload_enc'] ) || '' === $row['payload_enc'] ) {
			return false;
		}

		if ( $this->submissions->requeue( $id )->is_error() ) {
			return false;
		}

		$this->scheduler->enqueue( $uuid );

		return true;
	}

	/**
	 * Add the submenu entry.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		add_submenu_page(
			DashboardPage::SLUG,
			__( 'Activity', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Activity', 'oddeven-lead-routing-for-salesforce' ),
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
			wp_die( esc_html__( 'You do not have permission to view Oddeven Lead Routing activity.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Filtering a read-only listing changes nothing.
		$status  = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$feed_id = isset( $_GET['feed'] ) && is_numeric( $_GET['feed'] ) ? (int) $_GET['feed'] : 0;
		$days    = isset( $_GET['days'] ) && is_numeric( $_GET['days'] ) ? (int) $_GET['days'] : 0;
		$search  = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged   = isset( $_GET['paged'] ) && is_numeric( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		$detail  = isset( $_GET['submission'] ) && is_numeric( $_GET['submission'] ) ? (int) $_GET['submission'] : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Activity', 'oddeven-lead-routing-for-salesforce' ) . '</h1>';

		if ( $detail > 0 ) {
			$this->render_detail( $detail );
			echo '</div>';

			return;
		}

		$args = array(
			'status' => $status,
			'limit'  => self::PER_PAGE,
			'offset' => ( $paged - 1 ) * self::PER_PAGE,
		);

		if ( $feed_id > 0 ) {
			$args['feed_id'] = $feed_id;
		}

		if ( $days > 0 ) {
			$args['since'] = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		}

		$unmatchable = false;

		if ( '' !== $search ) {
			// Only a whole address can be looked up. The label is encrypted, so there is
			// nothing for a LIKE to match, and returning an empty table would leave the
			// reader thinking they have no submissions from that person.
			$hash = is_email( $search ) ? $this->submissions->subject_hash_for( $search ) : '';

			if ( '' === $hash ) {
				$unmatchable = true;
			} else {
				$args['subject_hash'] = $hash;
			}
		}

		$rows = $unmatchable ? array() : $this->submissions->find_all( $args );

		$this->render_filters( $status, $feed_id, $days, $search );

		if ( $unmatchable ) {
			echo '<div class="notice notice-info inline"><p>';
			esc_html_e( 'Search matches a complete email address. Submissions are stored encrypted, so a partial name or address cannot be searched for.', 'oddeven-lead-routing-for-salesforce' );
			echo '</p></div>';
		}

		$this->render_table( $rows );
		$this->render_pagination( $paged, count( $rows ) );

		echo '</div>';
	}

	/**
	 * Filter bar: status, form, period, search.
	 *
	 * A GET form, so every filtered view is a URL somebody can bookmark or send to a
	 * colleague, and so it works with JavaScript switched off.
	 *
	 * @param string $status  Current status filter.
	 * @param int    $feed_id Current feed filter.
	 * @param int    $days    Current period in days.
	 * @param string $search  Current search term.
	 * @return void
	 */
	private function render_filters( string $status, int $feed_id, int $days, string $search ): void {
		$counts = $this->submissions->count_by_status();

		echo '<form method="get" action="" style="margin:1em 0">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';

		echo '<label class="screen-reader-text" for="lbsf-status">' . esc_html__( 'Status', 'oddeven-lead-routing-for-salesforce' ) . '</label>';
		echo '<select id="lbsf-status" name="status">';
		echo '<option value="">' . esc_html__( 'All statuses', 'oddeven-lead-routing-for-salesforce' ) . '</option>';

		foreach ( $this->status_labels() as $key => $label ) {
			printf(
				'<option value="%1$s"%2$s>%3$s (%4$d)</option>',
				esc_attr( $key ),
				selected( $status, $key, false ),
				esc_html( $label ),
				(int) ( $counts[ $key ] ?? 0 )
			);
		}

		echo '</select> ';

		echo '<label class="screen-reader-text" for="lbsf-feed">' . esc_html__( 'Form', 'oddeven-lead-routing-for-salesforce' ) . '</label>';
		echo '<select id="lbsf-feed" name="feed">';
		echo '<option value="0">' . esc_html__( 'All forms', 'oddeven-lead-routing-for-salesforce' ) . '</option>';

		foreach ( $this->feeds->find_all() as $feed ) {
			printf(
				'<option value="%1$d"%2$s>%3$s</option>',
				(int) $feed->get_id(),
				selected( $feed_id, (int) $feed->get_id(), false ),
				esc_html( $this->form_name( $feed ) )
			);
		}

		echo '</select> ';

		echo '<label class="screen-reader-text" for="lbsf-days">' . esc_html__( 'Period', 'oddeven-lead-routing-for-salesforce' ) . '</label>';
		echo '<select id="lbsf-days" name="days">';

		foreach ( array(
			0  => __( 'Any time', 'oddeven-lead-routing-for-salesforce' ),
			1  => __( 'Last 24 hours', 'oddeven-lead-routing-for-salesforce' ),
			7  => __( 'Last 7 days', 'oddeven-lead-routing-for-salesforce' ),
			30 => __( 'Last 30 days', 'oddeven-lead-routing-for-salesforce' ),
		) as $value => $label ) {
			printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $value, selected( $days, $value, false ), esc_html( $label ) );
		}

		echo '</select> ';

		echo '<label class="screen-reader-text" for="lbsf-search">' . esc_html__( 'Email address', 'oddeven-lead-routing-for-salesforce' ) . '</label>';
		printf(
			'<input type="search" id="lbsf-search" name="s" value="%1$s" placeholder="%2$s"> ',
			esc_attr( $search ),
			esc_attr__( 'Email address', 'oddeven-lead-routing-for-salesforce' )
		);

		submit_button( __( 'Filter', 'oddeven-lead-routing-for-salesforce' ), 'secondary', '', false );

		echo '</form>';
	}

	/**
	 * The table.
	 *
	 * @param array<int, array<string, mixed>> $rows Submission rows.
	 * @return void
	 */
	private function render_table( array $rows ): void {
		echo '<table class="widefat striped"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Time', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Form', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Submitted by', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Status', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Salesforce record', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th scope="col"><span class="screen-reader-text">' . esc_html__( 'Details', 'oddeven-lead-routing-for-salesforce' ) . '</span></th>';
		echo '</tr></thead><tbody>';

		if ( array() === $rows ) {
			echo '<tr><td colspan="6" style="padding:2em 1em">';
			echo '<p><strong>' . esc_html__( 'Nothing here yet.', 'oddeven-lead-routing-for-salesforce' ) . '</strong></p>';
			echo '<p class="description">' . esc_html__( 'Every form submission Oddeven Lead Routing handles will appear here, with what was sent to Salesforce and what came back.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
			echo '</td></tr>';
		}

		foreach ( $rows as $row ) {
			$this->render_row( $row );
		}

		echo '</tbody></table>';
	}

	/**
	 * One row.
	 *
	 * @param array<string, mixed> $row Submission row.
	 * @return void
	 */
	private function render_row( array $row ): void {
		$id     = isset( $row['id'] ) ? (int) $row['id'] : 0;
		$status = isset( $row['status'] ) && is_string( $row['status'] ) ? $row['status'] : '';

		echo '<tr>';

		echo '<td>' . esc_html( $this->local_time( $row ) ) . '</td>';
		echo '<td>' . esc_html( $this->row_form_name( $row ) ) . '</td>';

		$label = $this->submissions->subject_label( $row );
		echo '<td>' . ( '' !== $label ? esc_html( $label ) : '<span class="description">' . esc_html__( 'Not recorded', 'oddeven-lead-routing-for-salesforce' ) . '</span>' ) . '</td>';

		echo '<td>';
		$this->render_status( $row, $status );
		echo '</td>';

		echo '<td>';
		$this->render_record( $row, $status );
		echo '</td>';

		echo '<td>';
		printf(
			'<a href="%1$s">%2$s</a>',
			esc_url(
				add_query_arg(
					array(
						'page'       => self::SLUG,
						'submission' => $id,
					),
					admin_url( 'admin.php' )
				)
			),
			esc_html__( 'Details', 'oddeven-lead-routing-for-salesforce' )
		);
		echo '</td>';

		echo '</tr>';
	}

	/**
	 * Status, in the fixed vocabulary.
	 *
	 * Text first. The colour is a second signal for people who can use it, never the
	 * only one.
	 *
	 * @param array<string, mixed> $row    Submission row.
	 * @param string               $status Row status.
	 * @return void
	 */
	private function render_status( array $row, string $status ): void {
		$attempts = isset( $row['attempts'] ) ? (int) $row['attempts'] : 0;

		switch ( $status ) {
			case Submission::STATUS_SUCCESS:
				$confirmed = $this->is_confirmed( $row );
				$this->badge(
					$confirmed ? __( 'Delivered', 'oddeven-lead-routing-for-salesforce' ) : __( 'Sent — outcome unknown', 'oddeven-lead-routing-for-salesforce' ),
					$confirmed ? '#00694e' : '#8a4b00'
				);

				if ( ! $confirmed ) {
					// "Sent" is the most this plugin can truthfully say about a
					// Web-to-Lead post, and it must not be readable as "delivered".
					echo '<br><span class="description">' . esc_html__( 'Salesforce accepted the post but never says whether it created the lead.', 'oddeven-lead-routing-for-salesforce' ) . '</span>';
				}
				break;

			case Submission::STATUS_FAILED:
				$this->badge( __( 'Waiting to retry', 'oddeven-lead-routing-for-salesforce' ), '#8a4b00' );
				echo '<br><span class="description">' . esc_html( $this->retry_detail( $row, $attempts ) ) . '</span>';
				break;

			case Submission::STATUS_DEAD:
				$this->badge( __( 'Failed', 'oddeven-lead-routing-for-salesforce' ), '#b32d2e' );
				$message = isset( $row['error_message'] ) && is_string( $row['error_message'] ) ? $row['error_message'] : '';

				if ( '' !== $message ) {
					echo '<br><span class="description">' . esc_html( $this->shorten( $message ) ) . '</span>';
				}
				break;

			case Submission::STATUS_TEST:
				$this->badge( __( 'Test mode', 'oddeven-lead-routing-for-salesforce' ), '#646970' );
				echo '<br><span class="description">' . esc_html__( 'Processed, deliberately not sent', 'oddeven-lead-routing-for-salesforce' ) . '</span>';
				break;

			case Submission::STATUS_PROCESSING:
				$this->badge( __( 'Sending', 'oddeven-lead-routing-for-salesforce' ), '#2271b1' );
				break;

			default:
				$this->badge( __( 'Waiting', 'oddeven-lead-routing-for-salesforce' ), '#646970' );
				break;
		}
	}

	/**
	 * The Salesforce record cell.
	 *
	 * The one place this plugin refuses to round up. A record id means Salesforce told
	 * us it created something and we can link to it; Web-to-Lead means it told us
	 * nothing at all, and saying so is the honest answer rather than a tick.
	 *
	 * @param array<string, mixed> $row    Submission row.
	 * @param string               $status Row status.
	 * @return void
	 */
	private function render_record( array $row, string $status ): void {
		$record_id = isset( $row['sf_record_id'] ) && is_string( $row['sf_record_id'] ) ? $row['sf_record_id'] : '';

		if ( '' !== $record_id ) {
			$url = $this->record_url( $row, $record_id );

			if ( '' !== $url ) {
				printf(
					'<a href="%1$s" target="_blank" rel="noopener noreferrer"><code>%2$s</code><span class="screen-reader-text"> %3$s</span></a>',
					esc_url( $url ),
					esc_html( $record_id ),
					esc_html__( '(opens in Salesforce)', 'oddeven-lead-routing-for-salesforce' )
				);

				return;
			}

			echo '<code>' . esc_html( $record_id ) . '</code>';

			return;
		}

		if ( Submission::STATUS_SUCCESS === $status ) {
			printf(
				'<span title="%1$s">%2$s</span>',
				esc_attr__( 'Web-to-Lead answers every post the same way whether or not a record was created, and returns no id. Use the full integration if you need confirmation.', 'oddeven-lead-routing-for-salesforce' ),
				esc_html__( 'Not confirmed', 'oddeven-lead-routing-for-salesforce' )
			);

			return;
		}

		echo '<span class="description">' . esc_html__( 'None', 'oddeven-lead-routing-for-salesforce' ) . '</span>';
	}

	/**
	 * Detail view for one submission.
	 *
	 * A page of its own rather than an expanding row. The spec asks for a slide-over
	 * panel, which is an enhancement this is designed to receive: the URL is real, the
	 * markup is complete, and script can later intercept the link and present the same
	 * content beside the table. Built the other way round, the no-JavaScript case ends
	 * up being the one nobody tries.
	 *
	 * @param int $id Submission id.
	 * @return void
	 */
	private function render_detail( int $id ): void {
		$row = $this->submissions->find( $id );

		printf(
			'<p><a href="%1$s">&larr; %2$s</a></p>',
			esc_url( add_query_arg( 'page', self::SLUG, admin_url( 'admin.php' ) ) ),
			esc_html__( 'Back to activity', 'oddeven-lead-routing-for-salesforce' )
		);

		if ( null === $row ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'That submission no longer exists.', 'oddeven-lead-routing-for-salesforce' ) . '</p></div>';

			return;
		}

		$status = isset( $row['status'] ) && is_string( $row['status'] ) ? $row['status'] : '';

		echo '<table class="widefat striped" style="max-width:60em"><tbody>';
		$this->detail_row( __( 'Received', 'oddeven-lead-routing-for-salesforce' ), $this->local_time( $row ) );
		$this->detail_row( __( 'Form', 'oddeven-lead-routing-for-salesforce' ), $this->row_form_name( $row ) );
		$this->detail_row( __( 'Submitted by', 'oddeven-lead-routing-for-salesforce' ), $this->submissions->subject_label( $row ) );
		$this->detail_row( __( 'Attempts', 'oddeven-lead-routing-for-salesforce' ), (string) ( isset( $row['attempts'] ) ? (int) $row['attempts'] : 0 ) );

		if ( isset( $row['error_message'] ) && is_string( $row['error_message'] ) && '' !== $row['error_message'] ) {
			$this->detail_row( __( 'What went wrong', 'oddeven-lead-routing-for-salesforce' ), $row['error_message'] );
		}

		if ( Submission::STATUS_SUCCESS === $status && ! $this->is_confirmed( $row ) ) {
			// The whole thesis, in one row: a Web-to-Lead post that Salesforce accepted
			// may still have created nothing, and this screen must never imply otherwise.
			$notify  = $this->notify_address_for( $row );
			$outcome = __( 'Unknown. Salesforce accepted the post, but Web-to-Lead never reports whether the lead was created.', 'oddeven-lead-routing-for-salesforce' );

			$outcome .= ' ' . ( '' !== $notify
				? sprintf(
					/* translators: %s: email address. */
					__( 'Salesforce emails a report of every post — including "could not create this lead" — to %s; check there.', 'oddeven-lead-routing-for-salesforce' ),
					$notify
				)
				: __( 'To be told about rejections, set a notification address on the connection; Salesforce emails a report of every post to it.', 'oddeven-lead-routing-for-salesforce' ) );

			$this->detail_row( __( 'Outcome', 'oddeven-lead-routing-for-salesforce' ), $outcome );
		}

		echo '</tbody></table>';

		if ( Submission::STATUS_TEST === $status ) {
			$preview = $this->submissions->get_test_preview( $id );

			echo '<h2>' . esc_html__( 'What would have been sent', 'oddeven-lead-routing-for-salesforce' ) . '</h2>';

			if ( null === $preview ) {
				echo '<p class="description">' . esc_html__( 'No longer available.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
			} else {
				echo '<table class="widefat striped" style="max-width:60em"><tbody>';

				foreach ( $preview as $field => $value ) {
					$this->detail_row( (string) $field, is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value ) );
				}

				echo '</tbody></table>';
			}
		}

		$this->render_replay( $row, $status );
	}

	/**
	 * Replay control on the detail view.
	 *
	 * @param array<string, mixed> $row    Submission row.
	 * @param string               $status Row status.
	 * @return void
	 */
	private function render_replay( array $row, string $status ): void {
		$replayable = in_array( $status, array( Submission::STATUS_DEAD, Submission::STATUS_FAILED, Submission::STATUS_TEST ), true );

		if ( ! $replayable || ! Capabilities::current_user_can( Capabilities::REPLAY_SUBMISSIONS ) ) {
			return;
		}

		$has_payload = isset( $row['payload_enc'] ) && is_string( $row['payload_enc'] ) && '' !== $row['payload_enc'];

		echo '<h2>' . esc_html__( 'Send it again', 'oddeven-lead-routing-for-salesforce' ) . '</h2>';

		if ( ! $has_payload ) {
			echo '<p class="description">' . esc_html__( 'The submitted data has been cleared by the retention policy, so there is nothing left to send.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';

			return;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION_REPLAY );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_REPLAY ) . '">';
		echo '<input type="hidden" name="submission" value="' . esc_attr( (string) ( isset( $row['id'] ) ? (int) $row['id'] : 0 ) ) . '">';
		echo '<p>' . esc_html__( 'Fix the cause first, then send this submission again.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Send again', 'oddeven-lead-routing-for-salesforce' ) . '</button>';
		echo '</form>';
	}

	/**
	 * Simple pagination.
	 *
	 * @param int $paged Current page.
	 * @param int $shown Rows on this page.
	 * @return void
	 */
	private function render_pagination( int $paged, int $shown ): void {
		if ( 1 === $paged && $shown < self::PER_PAGE ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Paging a read-only listing.
		$args = array_map( 'sanitize_text_field', wp_unslash( $_GET ) );

		echo '<p>';

		if ( $paged > 1 ) {
			printf(
				'<a class="button" href="%1$s">&larr; %2$s</a> ',
				esc_url( add_query_arg( array_merge( $args, array( 'paged' => $paged - 1 ) ), admin_url( 'admin.php' ) ) ),
				esc_html__( 'Newer', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		if ( $shown >= self::PER_PAGE ) {
			printf(
				'<a class="button" href="%1$s">%2$s &rarr;</a>',
				esc_url( add_query_arg( array_merge( $args, array( 'paged' => $paged + 1 ) ), admin_url( 'admin.php' ) ) ),
				esc_html__( 'Older', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		echo '</p>';
	}

	/**
	 * The address Salesforce emails Web-to-Lead reports to for a submission's feed.
	 *
	 * @param array<string, mixed> $row Submission row.
	 * @return string Empty when the feed, connection or address is missing.
	 */
	private function notify_address_for( array $row ): string {
		$feed = isset( $row['feed_id'] ) ? $this->feeds->find( (int) $row['feed_id'] ) : null;

		if ( ! $feed instanceof Feed ) {
			return '';
		}

		foreach ( $this->connections->find_all() as $connection ) {
			if ( $connection->get_external_id() === (string) $feed->get_connection_external_id() ) {
				return trim( (string) $connection->get_notify_email() );
			}
		}

		return '';
	}

	/**
	 * One labelled row of the detail table.
	 *
	 * @param string $label Row label.
	 * @param string $value Row value.
	 * @return void
	 */
	private function detail_row( string $label, string $value ): void {
		echo '<tr><th scope="row" style="width:14em">' . esc_html( $label ) . '</th>';
		echo '<td>' . ( '' === $value ? '<span class="description">&mdash;</span>' : esc_html( $value ) ) . '</td></tr>';
	}

	/**
	 * A status badge: text, with colour as a second signal.
	 *
	 * @param string $text  Status wording.
	 * @param string $color Text colour.
	 * @return void
	 */
	private function badge( string $text, string $color ): void {
		printf(
			'<strong style="color:%1$s">%2$s</strong>',
			esc_attr( $color ),
			esc_html( $text )
		);
	}

	/**
	 * When a submission arrived, in the site's timezone and format.
	 *
	 * @param array<string, mixed> $row Submission row.
	 * @return string
	 */
	private function local_time( array $row ): string {
		$created = isset( $row['created_at'] ) && is_string( $row['created_at'] ) ? $row['created_at'] : '';

		if ( '' === $created ) {
			return '';
		}

		$timestamp = strtotime( $created . ' UTC' );

		if ( false === $timestamp ) {
			return $created;
		}

		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	/**
	 * How long until the next attempt, in words.
	 *
	 * @param array<string, mixed> $row      Submission row.
	 * @param int                  $attempts Attempts so far.
	 * @return string
	 */
	private function retry_detail( array $row, int $attempts ): string {
		$next = isset( $row['next_attempt_at'] ) && is_string( $row['next_attempt_at'] ) ? strtotime( $row['next_attempt_at'] . ' UTC' ) : false;

		if ( false === $next || $next <= time() ) {
			return sprintf(
				/* translators: 1: attempt number, 2: maximum attempts. */
				__( 'attempt %1$d of %2$d, due now', 'oddeven-lead-routing-for-salesforce' ),
				$attempts,
				RetryPolicy::MAX_ATTEMPTS
			);
		}

		return sprintf(
			/* translators: 1: attempt number, 2: maximum attempts, 3: human readable duration. */
			__( 'attempt %1$d of %2$d, next in %3$s', 'oddeven-lead-routing-for-salesforce' ),
			$attempts,
			RetryPolicy::MAX_ATTEMPTS,
			human_time_diff( time(), $next )
		);
	}

	/**
	 * Whether the transport confirmed the write.
	 *
	 * @param array<string, mixed> $row Submission row.
	 * @return bool
	 */
	private function is_confirmed( array $row ): bool {
		if ( ! isset( $row['response'] ) || ! is_string( $row['response'] ) || '' === $row['response'] ) {
			return true;
		}

		$response = json_decode( $row['response'], true );

		if ( ! is_array( $response ) || ! array_key_exists( 'confirmed', $response ) ) {
			return true;
		}

		return false !== $response['confirmed'];
	}

	/**
	 * A link to the record in Salesforce, when we can build one.
	 *
	 * @param array<string, mixed> $row       Submission row.
	 * @param string               $record_id Salesforce record id.
	 * @return string Empty when the org is unknown.
	 */
	private function record_url( array $row, string $record_id ): string {
		$feed = $this->feed_for( $row );

		if ( null === $feed || null === $feed->get_connection_external_id() ) {
			return '';
		}

		foreach ( $this->connections->find_all() as $connection ) {
			if ( $connection->get_external_id() === $feed->get_connection_external_id() ) {
				$instance = rtrim( $connection->get_instance_url(), '/' );

				return '' === $instance ? '' : $instance . '/' . rawurlencode( $record_id );
			}
		}

		return '';
	}

	/**
	 * The form a row came from, named the way its author named it.
	 *
	 * @param array<string, mixed> $row Submission row.
	 * @return string
	 */
	private function row_form_name( array $row ): string {
		$feed = $this->feed_for( $row );

		return null === $feed ? __( 'Deleted form', 'oddeven-lead-routing-for-salesforce' ) : $this->form_name( $feed );
	}

	/**
	 * A feed's display name: the host form's own title where we can get it.
	 *
	 * @param Feed $feed Feed.
	 * @return string
	 */
	private function form_name( Feed $feed ): string {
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
	 * The feed a row belongs to.
	 *
	 * @param array<string, mixed> $row Submission row.
	 * @return Feed|null
	 */
	private function feed_for( array $row ): ?Feed {
		if ( null === $this->feed_cache ) {
			$this->feed_cache = array();

			foreach ( $this->feeds->find_all() as $feed ) {
				$this->feed_cache[ (int) $feed->get_id() ] = $feed;
			}
		}

		$feed_id = isset( $row['feed_id'] ) ? (int) $row['feed_id'] : 0;

		return $this->feed_cache[ $feed_id ] ?? null;
	}

	/**
	 * Status keys and their wording, for the filter.
	 *
	 * @return array<string, string>
	 */
	private function status_labels(): array {
		return Labels::submission_statuses();
	}

	/**
	 * Trim a message for a table cell.
	 *
	 * Our failure messages are written as a reason followed by its remedy, so the
	 * first sentence is the part that distinguishes one row from another. Cutting at a
	 * character count instead severed that sentence mid-word and repeated the same
	 * truncated prefix down the whole column, which reads as noise rather than as a
	 * cause. The remainder is not lost -- Details carries the message in full.
	 *
	 * @param string $message Message.
	 * @return string
	 */
	private function shorten( string $message ): string {
		$message = trim( $message );

		if ( preg_match( '/^(.+?[.!?])(\s|$)/u', $message, $match ) ) {
			$first = trim( $match[1] );

			if ( mb_strlen( $first ) <= 120 ) {
				return $first;
			}
		}

		if ( mb_strlen( $message ) <= 120 ) {
			return $message;
		}

		// No usable sentence break, so fall back to a word boundary rather than
		// slicing a word in half.
		$cut   = mb_substr( $message, 0, 117 );
		$space = mb_strrpos( $cut, ' ' );

		return ( false !== $space && $space > 60 ? mb_substr( $cut, 0, $space ) : $cut ) . '…';
	}
}
