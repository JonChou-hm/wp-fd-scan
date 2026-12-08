<?php
/**
 * The screen that lists the visitors who left their details.
 *
 * WHY THIS SCREEN EXISTS
 *
 * 1.17.0 asks visitors for a name and a way to reach them, and the whole point of asking is that somebody
 * can look at the answer. A table with no screen is a feature for the person who wrote it: the owner would
 * have to open phpMyAdmin to find the phone number a customer left an hour ago.
 *
 * It is deliberately a **list, not a dashboard**: who, how to reach them, whether they agreed to be
 * contacted, and when. Everything else — how many asked about batteries, which language they read — belongs
 * to the reporting work that follows.
 *
 * ⚠️ **Three things are on this screen for reasons that are not visual:**
 *
 *   1. **The consent column is printed as a fact, not as a colour.** "Yes, on 16/10/2026" or "No" — because
 *      the question "may I call this person" has to be answerable by looking, and a green dot is not an
 *      answer anybody can defend to a regulator.
 *   2. **Deleting is a POST with a nonce**, never a link, and it asks first. Deleting a person's details is
 *      not something a prefetch or a mis-click should do (and the same button is what answers a customer who
 *      says "please delete what you hold about me").
 *   3. **The download link carries a nonce too.** It is a link because a download IS a link (see
 *      `MYBOT_Admin::handle_contacts_export`), and a nonce because the file contains personal data.
 *
 * Available: $plugin (MYBOT_Plugin).
 *
 * @package AI House
 */

defined( 'ABSPATH' ) || exit;

$mybot_per_page = 25;
$mybot_paged    = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( (string) $_GET['paged'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only paging.
$mybot_total    = MYBOT_Contacts::count();
$mybot_pages    = max( 1, (int) ceil( $mybot_total / $mybot_per_page ) );
$mybot_paged    = min( $mybot_paged, $mybot_pages );

/*
 * The list is read through the repository rather than with a query here: a screen is not the place where a
 * table name and a column list live, and the day this data moves, one file has to change.
 */
$mybot_rows = MYBOT_Contacts::recent( $mybot_per_page, ( $mybot_paged - 1 ) * $mybot_per_page );

$mybot_base = admin_url( 'admin.php?page=' . MYBOT_Admin::CONTACTS_SLUG );
$mybot_msg  = isset( $_GET['mybot_msg'] ) ? sanitize_key( wp_unslash( (string) $_GET['mybot_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice.
?>
<div class="wrap mybot-admin mybot-admin--contacts">
	<?php
	MYBOT_Admin::brand_header(
		__( 'Customers who left their details', 'aihouse' ),
		__( 'Everyone who filled in the contact form in the chat, with the way they asked to be reached. These details are stored on this website only: they are never copied to Supabase, and the export below is the only way they leave it.', 'aihouse' )
	);
	?>

	<?php if ( ! MYBOT_Contacts::table_exists() ) : ?>
		<p class="mybot-alert mybot-alert--error">
			<?php esc_html_e( 'The contacts table does not exist yet. Deactivate and activate the plugin once so the database upgrade can create it.', 'aihouse' ); ?>
		</p>
	<?php endif; ?>

	<?php if ( 'deleted' === $mybot_msg ) : ?>
		<p class="mybot-alert mybot-alert--ok"><?php esc_html_e( 'Those details have been deleted.', 'aihouse' ); ?></p>
	<?php elseif ( 'notfound' === $mybot_msg ) : ?>
		<p class="mybot-alert mybot-alert--error"><?php esc_html_e( 'Those details were already gone.', 'aihouse' ); ?></p>
	<?php endif; ?>

	<p class="mybot-contacts__bar">
		<a class="button button-primary"
			href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mybot_contacts_export' ), 'mybot_contacts_export' ) ); ?>">
			<?php esc_html_e( 'Download CSV', 'aihouse' ); ?>
		</a>
		<span class="mybot-muted">
			<?php
			printf(
				/* translators: %s: number of customers */
				esc_html__( '%s customer(s) so far. The file opens in Excel with Vietnamese characters intact.', 'aihouse' ),
				esc_html( number_format_i18n( $mybot_total ) )
			);
			?>
		</span>
	</p>

	<?php if ( empty( $mybot_rows ) ) : ?>
		<div class="card">
			<p class="description">
				<?php esc_html_e( 'Nobody has left their details yet. The form appears in the chat after a few questions, and there is a button for it in the message box at any time.', 'aihouse' ); ?>
			</p>
		</div>
	<?php else : ?>
		<table class="widefat striped mybot-contacts__table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Name', 'aihouse' ); ?></th>
					<th scope="col"><?php esc_html_e( 'How to reach them', 'aihouse' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Agreed to be contacted', 'aihouse' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Note', 'aihouse' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Language', 'aihouse' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Date', 'aihouse' ); ?></th>
					<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'aihouse' ); ?></span></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $mybot_rows as $mybot_row ) : ?>
					<?php
					$mybot_id      = (int) $mybot_row['id'];
					$mybot_channel = (string) $mybot_row['channel'];
					?>
					<tr>
						<td>
							<strong><?php echo esc_html( (string) $mybot_row['name'] ); ?></strong>
							<?php if ( (int) $mybot_row['submissions'] > 1 ) : ?>
								<span class="mybot-muted">
									<?php
									printf(
										/* translators: %d: how many times this person left their details */
										esc_html__( '· left details %d times', 'aihouse' ),
										(int) $mybot_row['submissions']
									);
									?>
								</span>
							<?php endif; ?>
						</td>
						<td>
							<?php if ( '' !== (string) $mybot_row['phone'] ) : ?>
								<a href="tel:<?php echo esc_attr( (string) $mybot_row['phone'] ); ?>"><?php echo esc_html( (string) $mybot_row['phone'] ); ?></a>
								<?php if ( 'phone' === $mybot_channel ) : ?>
									<span class="mybot-badge mybot-badge--new"><?php esc_html_e( 'preferred', 'aihouse' ); ?></span>
								<?php endif; ?>
							<?php endif; ?>
							<?php if ( '' !== (string) $mybot_row['phone'] && '' !== (string) $mybot_row['email'] ) : ?>
								<br />
							<?php endif; ?>
							<?php if ( '' !== (string) $mybot_row['email'] ) : ?>
								<a href="mailto:<?php echo esc_attr( (string) $mybot_row['email'] ); ?>"><?php echo esc_html( (string) $mybot_row['email'] ); ?></a>
								<?php if ( 'email' === $mybot_channel ) : ?>
									<span class="mybot-badge mybot-badge--new"><?php esc_html_e( 'preferred', 'aihouse' ); ?></span>
								<?php endif; ?>
							<?php endif; ?>
						</td>
						<td>
							<?php if ( empty( $mybot_row['consent'] ) ) : ?>
								<span class="mybot-muted"><?php esc_html_e( 'No', 'aihouse' ); ?></span>
							<?php else : ?>
								<?php
								printf(
									/* translators: %s: the date the visitor agreed */
									esc_html__( 'Yes, on %s', 'aihouse' ),
									esc_html( (string) mysql2date( 'Y-m-d H:i', (string) $mybot_row['consent_at'] ) )
								);
								?>
								<?php if ( '' !== (string) $mybot_row['consent_text'] ) : ?>
									<br /><span class="mybot-muted"><?php echo esc_html( (string) $mybot_row['consent_text'] ); ?></span>
								<?php endif; ?>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( (string) $mybot_row['note'] ); ?></td>
						<td><?php echo esc_html( (string) $mybot_row['lang'] ); ?></td>
						<td class="mybot-muted"><?php echo esc_html( (string) mysql2date( 'Y-m-d H:i', (string) $mybot_row['created_at'] ) ); ?></td>
						<td>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
								onsubmit="return confirm('<?php echo esc_js( __( 'Delete these details for good? This cannot be undone.', 'aihouse' ) ); ?>');">
								<input type="hidden" name="action" value="mybot_contacts_delete" />
								<input type="hidden" name="id" value="<?php echo esc_attr( (string) $mybot_id ); ?>" />
								<?php wp_nonce_field( 'mybot_contacts_delete_' . $mybot_id ); ?>
								<button type="submit" class="button button-small"><?php esc_html_e( 'Delete', 'aihouse' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( $mybot_pages > 1 ) : ?>
			<p class="mybot-contacts__paging">
				<?php if ( $mybot_paged > 1 ) : ?>
					<a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $mybot_paged - 1, $mybot_base ) ); ?>">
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
					<a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $mybot_paged + 1, $mybot_base ) ); ?>">
						<?php esc_html_e( 'Next', 'aihouse' ); ?> &rarr;
					</a>
				<?php endif; ?>
			</p>
		<?php endif; ?>
	<?php endif; ?>

	<p class="mybot-muted mybot-contacts__privacy">
		<?php esc_html_e( 'A visitor may ask what this website holds about them, or ask you to delete it. WordPress answers both under Tools → Export Personal Data and Tools → Erase Personal Data, and this plugin registers itself there: searching for their phone number or email address finds and removes these rows.', 'aihouse' ); ?>
	</p>
</div>
