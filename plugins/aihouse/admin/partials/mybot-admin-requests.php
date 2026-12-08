<?php
/**
 * The screen that manages the questions visitors left for a human.
 *
 * Everything a visitor typed into the hand-over form is here, on one screen, in one list: the
 * question, the answer the bot gave before giving up, their name, email, phone, extra note,
 * language and the conversation it came from. Until 1.6.6 this lived as a card at the bottom of the
 * settings page — a place where somebody looking for a customer's phone number had to scroll past
 * four tabs of configuration to find it. It is not a setting, so it is not on the settings screen.
 *
 * Available: $plugin (MYBOT_Plugin).
 *
 * @package AI House
 */

defined( 'ABSPATH' ) || exit;

$mybot_status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( (string) $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
$mybot_status = in_array( $mybot_status, MYBOT_Requests::STATUSES, true ) ? $mybot_status : '';

$mybot_per_page = 20;
$mybot_paged    = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( (string) $_GET['paged'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only paging.
$mybot_total    = MYBOT_Requests::count( $mybot_status );
$mybot_pages    = max( 1, (int) ceil( $mybot_total / $mybot_per_page ) );
$mybot_paged    = min( $mybot_paged, $mybot_pages );
$mybot_requests = MYBOT_Requests::recent( $mybot_per_page, $mybot_status, ( $mybot_paged - 1 ) * $mybot_per_page );
$mybot_counts   = MYBOT_Requests::counts();
$mybot_base     = admin_url( 'admin.php?page=' . MYBOT_Admin::REQUESTS_SLUG );

$mybot_filters = array(
	''         => __( 'All', 'aihouse' ),
	'new'      => __( 'New', 'aihouse' ),
	'answered' => __( 'Answered', 'aihouse' ),
	'closed'   => __( 'Closed', 'aihouse' ),
);
?>
<div class="wrap mybot-admin mybot-admin--requests">
	<?php
	MYBOT_Admin::brand_header(
		__( 'Questions for a human', 'aihouse' ),
		__( 'Everything a visitor left through the chat widget, in one list. Reply by email, then mark the request answered or closed.', 'aihouse' )
	);
	?>

	<?php if ( ! MYBOT_Requests::table_exists() ) : ?>
		<p class="mybot-alert mybot-alert--error">
			<?php esc_html_e( 'The requests table does not exist yet. Deactivate and activate the plugin once so the database upgrade can create it.', 'aihouse' ); ?>
		</p>
	<?php endif; ?>

	<?php
	/*
	 * THE CONVERSATIONS BOX, ABOVE THE REQUESTS (1.22.7).
	 *
	 * The owner asked for the customer's requests to sit BELOW the conversation they came from, so one screen answers both
	 * questions a support person actually has: "who was talking to the bot" and "who is waiting for me". Until now the
	 * conversations existed only in the React dashboard, and the requests only on this screen — two places, and no way to
	 * see that the person who left a question is the person in a conversation.
	 *
	 * ⚠️ It is a SUMMARY, not a third conversation viewer: the last few sessions with a count and the last line of the
	 * conversation. Reading a whole conversation stays in the dashboard.
	 */
	$mybot_new_count = (int) $mybot_counts['new'];

	if ( $mybot_new_count > 0 ) :
		?>
		<p class="mybot-alert mybot-alert--warning" id="mybot-requests-new">
			<strong>
				<?php
				printf(
					/* translators: %s: number of requests that no one has answered yet */
					esc_html( _n( '%s new request is waiting for a reply.', '%s new requests are waiting for a reply.', $mybot_new_count, 'aihouse' ) ),
					esc_html( number_format_i18n( $mybot_new_count ) )
				);
				?>
			</strong>
			<?php if ( '' === $mybot_status ) : ?>
				&nbsp;
				<a href="<?php echo esc_url( add_query_arg( 'status', 'new', $mybot_base ) ); ?>"><?php esc_html_e( 'Show only those', 'aihouse' ); ?></a>
			<?php endif; ?>
		</p>
	<?php endif; ?>

	<?php
	$mybot_sessions = array();

	global $wpdb;

	$mybot_messages_table = $wpdb->prefix . MYBOT_TABLE_SUFFIX . 'messages';
	$mybot_table_requests = $wpdb->prefix . MYBOT_TABLE_SUFFIX . 'requests';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin screen, one query.
	$mybot_sessions = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT session_id, COUNT(*) AS total, MAX(created_at) AS last_at
			FROM {$mybot_messages_table}
			GROUP BY session_id
			ORDER BY last_at DESC
			LIMIT %d",
			8
		),
		ARRAY_A
	);

	$mybot_sessions = is_array( $mybot_sessions ) ? $mybot_sessions : array();
	?>
	<div class="card" id="mybot-conversations-box">
		<h2><?php esc_html_e( 'Recent conversations', 'aihouse' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'The last few conversations the assistant had. The requests they left are listed underneath, on this same screen.', 'aihouse' ); ?>
		</p>

		<?php if ( empty( $mybot_sessions ) ) : ?>
			<p><?php esc_html_e( 'No conversations yet.', 'aihouse' ); ?></p>
		<?php else : ?>
			<table class="widefat striped mybot-conversations">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Conversation', 'aihouse' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Messages', 'aihouse' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Last activity', 'aihouse' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Waiting for a reply', 'aihouse' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php
					foreach ( $mybot_sessions as $mybot_session ) :
						$mybot_session_id = (string) $mybot_session['session_id'];
						$mybot_waiting    = 0;

						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin screen.
						$mybot_waiting = (int) $wpdb->get_var(
							$wpdb->prepare(
								"SELECT COUNT(*) FROM {$mybot_table_requests} WHERE session_id = %s AND status = 'new'",
								$mybot_session_id
							)
						);
						?>
						<tr>
							<td><code><?php echo esc_html( $mybot_session_id ); ?></code></td>
							<td><?php echo esc_html( number_format_i18n( (int) $mybot_session['total'] ) ); ?></td>
							<td><?php echo esc_html( (string) $mybot_session['last_at'] ); ?></td>
							<td>
								<?php if ( $mybot_waiting > 0 ) : ?>
									<strong style="color:#b32d2e;">
										<?php
										printf(
											/* translators: %s: number of unanswered requests from this conversation */
											esc_html( _n( '%s request', '%s requests', $mybot_waiting, 'aihouse' ) ),
											esc_html( number_format_i18n( $mybot_waiting ) )
										);
										?>
									</strong>
								<?php else : ?>
									<span class="mybot-muted">&mdash;</span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>

	<h2><?php esc_html_e( 'Requests from customers', 'aihouse' ); ?></h2>

	<?php
	/*
	 * The probe lives here rather than on the settings card it came from: this is the screen somebody
	 * is looking at when the report is "the form saved nothing", and the test is the thing to press.
	 */
	?>
	<p class="mybot-requests__probe">
		<button type="button" class="button" data-mybot-action="support-path">
			<?php esc_html_e( 'Test the hand-over path', 'aihouse' ); ?>
		</button>
		<span class="mybot-muted">
			<?php esc_html_e( 'Writes one question, reads it back and deletes it again — it does not notify anybody and it does not change the Status card.', 'aihouse' ); ?>
		</span>
	</p>

	<?php
	/*
	 * The log box, and it is not optional.
	 *
	 * The shared admin script prints the result of every `data-mybot-action` button into
	 * `#mybot-index-log`, and `log()` returns quietly when that element is missing. Without this div
	 * the probe above would run, write a real row, delete it again, and report **nothing at all** —
	 * a button that looks like it did nothing, which is the exact shape of 3.28 and the reason the
	 * comment on `setStatus()` in mybot-admin.js exists. The id is the one the script looks for, so
	 * it keeps that name even though this screen is not the Knowledge card.
	 */
	?>
	<div id="mybot-index-log" class="mybot-log" role="status" aria-live="polite"></div>

	<h2 class="nav-tab-wrapper mybot-requests__filters">
		<?php
		foreach ( $mybot_filters as $mybot_key => $mybot_label ) :
			$mybot_count = ( '' === $mybot_key ) ? array_sum( $mybot_counts ) : (int) $mybot_counts[ $mybot_key ];
			$mybot_url   = ( '' === $mybot_key ) ? $mybot_base : add_query_arg( 'status', $mybot_key, $mybot_base );
			?>
			<a class="nav-tab<?php echo $mybot_status === $mybot_key ? ' nav-tab-active' : ''; ?>"
				href="<?php echo esc_url( $mybot_url ); ?>">
				<?php
				printf(
					/* translators: 1: filter label, 2: number of requests */
					esc_html__( '%1$s (%2$s)', 'aihouse' ),
					esc_html( $mybot_label ),
					esc_html( number_format_i18n( $mybot_count ) )
				);
				?>
			</a>
			<?php
		endforeach;
		?>
	</h2>

	<?php if ( empty( $mybot_requests ) ) : ?>
		<div class="card">
			<p class="description">
				<?php
				if ( '' !== $mybot_status ) {
					esc_html_e( 'No requests with this status.', 'aihouse' );
				} else {
					esc_html_e( 'Nothing yet. When the bot cannot answer and a visitor leaves an email address, the question appears here.', 'aihouse' );
				}
				?>
			</p>
		</div>
	<?php else : ?>
		<p class="mybot-muted mybot-requests__range">
			<?php
			printf(
				/* translators: 1: first row number, 2: last row number, 3: total rows */
				esc_html__( 'Showing %1$s–%2$s of %3$s.', 'aihouse' ),
				esc_html( number_format_i18n( ( $mybot_paged - 1 ) * $mybot_per_page + 1 ) ),
				esc_html( number_format_i18n( ( $mybot_paged - 1 ) * $mybot_per_page + count( $mybot_requests ) ) ),
				esc_html( number_format_i18n( $mybot_total ) )
			);
			?>
		</p>

		<?php
		foreach ( $mybot_requests as $mybot_request ) :
			$mybot_id         = (int) $mybot_request['id'];
			$mybot_state      = isset( $mybot_request['status'] ) ? (string) $mybot_request['status'] : 'new';
			$mybot_created_at = (string) $mybot_request['created_at'];
			$mybot_created    = strtotime( $mybot_created_at );
			?>
			<div class="mybot-request mybot-request--<?php echo esc_attr( $mybot_state ); ?>">
				<p class="mybot-request__head">
					<strong>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: request number */
								__( 'Request #%d', 'aihouse' ),
								$mybot_id
							)
						);
						?>
					</strong>
					<span class="mybot-badge mybot-badge--<?php echo esc_attr( $mybot_state ); ?>"><?php echo esc_html( $mybot_filters[ $mybot_state ] ?? $mybot_state ); ?></span>

					<span class="mybot-muted">
						<?php
						/*
						 * The two times in this span — `%s ago` here and the clock time under it — must not be
						 * produced by handing the SAME value to two helpers that read it differently.
						 *
						 * `created_at` is written with `current_time( 'mysql' )`, which is the site's LOCAL wall
						 * clock. `strtotime()` runs under WordPress' UTC default timezone, so `$mybot_created` is
						 * "the local time read as if it were UTC" — WordPress' own `date_i18n()` calls that shape
						 * a "sum of Unix timestamp and timezone offset" and carries a reverse operation for it
						 * ("This is the best attempt to reverse that operation into a local time to use").
						 *
						 * The two lines then disagree by the whole UTC offset: `wp_date()` adds the site's offset
						 * a SECOND time, so on a UTC+7 site a request that arrived "2 mins ago" was printed as
						 * tomorrow 04:28. `mysql2date()` is the function whose documented contract is exactly
						 * this input — "`$date` is expected to be local time in MySQL format" — and it
						 * round-trips back to the stored wall clock. Measured, with the arithmetic and the
						 * control case, by `tools/check-timezone.mjs` (docs/08 muc 6.33).
						 */
						?>
						<?php
						printf(
							/* translators: %s: time difference, for example "2 hours" */
							esc_html__( '%s ago', 'aihouse' ),
							esc_html( human_time_diff( $mybot_created, current_time( 'timestamp' ) ) )
						);
						?>
						<?php if ( '' !== $mybot_created_at ) : ?>
							· <?php echo esc_html( (string) mysql2date( 'Y-m-d H:i', $mybot_created_at ) ); ?>
						<?php endif; ?>
						<?php if ( '' !== (string) $mybot_request['lang'] ) : ?>
							· 
							<?php
							printf(
								/* translators: %s: language code the visitor used */
								esc_html__( 'language: %s', 'aihouse' ),
								esc_html( (string) $mybot_request['lang'] )
							);
							?>
						<?php endif; ?>
						<?php if ( empty( $mybot_request['notified'] ) ) : ?>
							· <em><?php esc_html_e( 'not notified', 'aihouse' ); ?></em>
						<?php endif; ?>
					</span>
				</p>

				<p class="mybot-request__contact">
					<?php if ( '' !== (string) $mybot_request['name'] ) : ?>
						<strong><?php echo esc_html( (string) $mybot_request['name'] ); ?></strong> ·
					<?php endif; ?>
					<a href="mailto:<?php echo esc_attr( (string) $mybot_request['email'] ); ?>?subject=<?php echo esc_attr( rawurlencode( sprintf( /* translators: %s: site name */ __( 'Your question on %s', 'aihouse' ), get_bloginfo( 'name' ) ) ) ); ?>">
						<?php echo esc_html( (string) $mybot_request['email'] ); ?>
					</a>
					<?php if ( '' !== (string) $mybot_request['phone'] ) : ?>
						· 
						<?php
						printf(
							/* translators: %s: phone number the visitor left */
							esc_html__( 'Phone: %s', 'aihouse' ),
							esc_html( (string) $mybot_request['phone'] )
						);
						?>
					<?php endif; ?>
				</p>

				<p class="mybot-request__question"><?php echo esc_html( (string) $mybot_request['question'] ); ?></p>

				<?php if ( '' !== (string) $mybot_request['answer'] ) : ?>
					<p class="mybot-request__answer">
						<span class="mybot-muted"><?php esc_html_e( 'What the bot answered before handing over:', 'aihouse' ); ?></span>
						<?php echo wp_kses_post( (string) $mybot_request['answer'] ); ?>
					</p>
				<?php endif; ?>

				<?php if ( '' !== (string) $mybot_request['note'] ) : ?>
					<p class="description">
						<span class="mybot-muted"><?php esc_html_e( 'Visitor note:', 'aihouse' ); ?></span>
						<?php echo esc_html( (string) $mybot_request['note'] ); ?>
					</p>
				<?php endif; ?>

				<?php if ( '' !== (string) $mybot_request['session_id'] ) : ?>
					<p class="mybot-muted mybot-request__session">
						<?php
						printf(
							/* translators: %s: conversation identifier */
							esc_html__( 'Conversation: %s', 'aihouse' ),
							esc_html( (string) $mybot_request['session_id'] )
						);
						?>
					</p>
				<?php endif; ?>

				<?php if ( ! empty( $mybot_request['notify_error'] ) ) : ?>
					<p class="mybot-alert mybot-alert--error">
						<strong><?php esc_html_e( 'Notification problem:', 'aihouse' ); ?></strong>
						<?php echo esc_html( (string) $mybot_request['notify_error'] ); ?>
					</p>
				<?php endif; ?>

				<p class="mybot-actions">
					<a class="button button-small button-primary"
						href="mailto:<?php echo esc_attr( (string) $mybot_request['email'] ); ?>?subject=<?php echo esc_attr( rawurlencode( sprintf( /* translators: %s: site name */ __( 'Your question on %s', 'aihouse' ), get_bloginfo( 'name' ) ) ) ); ?>">
						<?php esc_html_e( 'Reply by email', 'aihouse' ); ?>
					</a>

					<?php if ( 'answered' !== $mybot_state ) : ?>
						<button type="button" class="button button-small"
							data-mybot-support="<?php echo esc_attr( $mybot_id ); ?>"
							data-mybot-status="answered">
							<?php esc_html_e( 'Mark answered', 'aihouse' ); ?>
						</button>
					<?php endif; ?>

					<?php if ( 'closed' !== $mybot_state ) : ?>
						<button type="button" class="button button-small"
							data-mybot-support="<?php echo esc_attr( $mybot_id ); ?>"
							data-mybot-status="closed">
							<?php esc_html_e( 'Close', 'aihouse' ); ?>
						</button>
					<?php else : ?>
						<button type="button" class="button button-small"
							data-mybot-support="<?php echo esc_attr( $mybot_id ); ?>"
							data-mybot-status="new">
							<?php esc_html_e( 'Reopen', 'aihouse' ); ?>
						</button>
					<?php endif; ?>
				</p>
			</div>
			<?php
		endforeach;
		?>

		<?php if ( $mybot_pages > 1 ) : ?>
			<p class="mybot-requests__paging">
				<?php if ( $mybot_paged > 1 ) : ?>
					<a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $mybot_paged - 1, '' === $mybot_status ? $mybot_base : add_query_arg( 'status', $mybot_status, $mybot_base ) ) ); ?>">
						&larr; <?php esc_html_e( 'Previous', 'aihouse' ); ?>
					</a>
				<?php endif; ?>

				<span class="mybot-muted">
					<?php
					printf(
						/* translators: 1: current page, 2: total pages */
						esc_html__( 'Page %1$s of %2$s', 'aihouse' ),
						esc_html( number_format_i18n( $mybot_paged ) ),
						esc_html( number_format_i18n( $mybot_pages ) )
					);
					?>
				</span>

				<?php if ( $mybot_paged < $mybot_pages ) : ?>
					<a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $mybot_paged + 1, '' === $mybot_status ? $mybot_base : add_query_arg( 'status', $mybot_status, $mybot_base ) ) ); ?>">
						<?php esc_html_e( 'Next', 'aihouse' ); ?> &rarr;
					</a>
				<?php endif; ?>
			</p>
		<?php endif; ?>
	<?php endif; ?>

	<?php
	/*
	 * The pictures visitors sent (1.14.0).
	 *
	 * This block exists because of a limit in this repository rather than a limit in the plugin: the
	 * Conversations screen is a React bundle, and `admin/build/index.js` cannot be rebuilt here (there is
	 * no `node_modules`), so a photo stored for a conversation has nowhere else to be seen. Without this
	 * list the pictures would be stored, counted, deleted on schedule — and never once looked at, which
	 * is not a feature.
	 *
	 * It is a `<details>` block, closed by default: it is not what somebody came to this screen for. The
	 * images point at `mybot/v1/attachment`, which is `manage_options` only, never cached, and addressed
	 * by message id — the file name is never printed, here or anywhere (docs/16 muc 5.6).
	 */
	$mybot_pictures = mybot()->logger->recent_attachments( 12 );
	?>
	<?php if ( ! empty( $mybot_pictures ) ) : ?>
		<details class="mybot-pictures">
			<summary>
				<?php
				printf(
					/* translators: %s: number of messages that carried a picture */
					esc_html__( 'Pictures visitors sent (%s)', 'aihouse' ),
					esc_html( number_format_i18n( count( $mybot_pictures ) ) )
				);
				?>
			</summary>

			<p class="description">
				<?php esc_html_e( 'Pictures are kept out of the Media Library and served only to administrators, through a permission-checked link. They are deleted together with the conversation they belong to.', 'aihouse' ); ?>
			</p>

			<ul class="mybot-pictures__list">
				<?php
				foreach ( $mybot_pictures as $mybot_picture ) :
					$mybot_picture_id     = (int) $mybot_picture['id'];
					$mybot_picture_record = MYBOT_Attachments::record( (string) $mybot_picture['attachments'], 0 );

					if ( empty( $mybot_picture_record ) ) {
						continue;
					}

					$mybot_picture_url = add_query_arg(
						array(
							'message_id' => $mybot_picture_id,
							'index'      => 0,
						),
						rest_url( MYBOT_REST_NAMESPACE . MYBOT_REST_Attachment::ROUTE )
					);
					?>
					<li class="mybot-pictures__item">
						<a href="<?php echo esc_url( $mybot_picture_url ); ?>" target="_blank" rel="noopener noreferrer">
							<img class="mybot-pictures__thumb"
								src="<?php echo esc_url( $mybot_picture_url ); ?>"
								alt="<?php esc_attr_e( 'A picture a visitor sent with a question', 'aihouse' ); ?>"
								loading="lazy" />
						</a>
						<span class="mybot-muted">
							<?php
							printf(
								/* translators: 1: picture width in pixels, 2: picture height in pixels, 3: file size, 4: date and time */
								esc_html__( '%1$s×%2$s px · %3$s · %4$s', 'aihouse' ),
								esc_html( number_format_i18n( $mybot_picture_record['width'] ) ),
								esc_html( number_format_i18n( $mybot_picture_record['height'] ) ),
								esc_html( size_format( (int) $mybot_picture_record['bytes'], 1 ) ),
								esc_html( (string) mysql2date( 'Y-m-d H:i', (string) $mybot_picture['created_at'] ) )
							);
							?>
						</span>
						<span class="mybot-muted mybot-pictures__conversation">
							<?php
							printf(
								/* translators: 1: message number in the log, 2: conversation identifier */
								esc_html__( 'message #%1$d · conversation %2$s', 'aihouse' ),
								(int) $mybot_picture_id,
								esc_html( (string) $mybot_picture['session_id'] )
							);
							?>
						</span>
					</li>
					<?php
				endforeach;
				?>
			</ul>
		</details>
	<?php endif; ?>
</div>
