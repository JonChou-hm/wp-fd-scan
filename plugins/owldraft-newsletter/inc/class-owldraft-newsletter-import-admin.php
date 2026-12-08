<?php
/**
 * Subscribers → Import/Export: upload a CSV, review what was found, import;
 * or download the list as CSV (Owldraft_Newsletter_Subscribers_Admin::export()).
 *
 * Three steps, each its own screen, so a refresh never imports twice:
 *   upload  the form (no step)
 *   review  what the file holds, read from a per-user transient
 *   done    what was imported, then the new people go to Resend in batches
 *           while the page is open (Owldraft_Newsletter_Sync::drain(), over AJAX)
 *
 * @package Owldraft_Newsletter
 */

defined( 'ABSPATH' ) || exit;

final class Owldraft_Newsletter_Import_Admin {

	const SLUG = 'owldraft-newsletter-subscribers-import';

	const ACTION = 'owldraft_newsletter_import';

	/** Rows shown in the review step. */
	const SAMPLE = 10;

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'admin_menu' ), 11 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_post' ) );
		add_action( 'wp_ajax_owldraft_newsletter_sync_queue', array( $this, 'ajax_drain' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/** @var string This screen's hook, from add_submenu_page(). */
	private $hook = '';

	public function enqueue( $hook ) {
		if ( '' === $this->hook || $this->hook !== $hook ) {
			return;
		}

		wp_enqueue_style( 'owldraft-newsletter-import', OWLDRAFT_NEWSLETTER_URL . 'assets/import.css', array(), OWLDRAFT_NEWSLETTER_VERSION );

		// The queue's progress, on the last step only.
		if ( ! Owldraft_Newsletter_Sync::queue() ) {
			return;
		}

		wp_enqueue_script( 'owldraft-newsletter-import', OWLDRAFT_NEWSLETTER_URL . 'assets/import.js', array(), OWLDRAFT_NEWSLETTER_VERSION, true );
		wp_add_inline_script(
			'owldraft-newsletter-import',
			'window.owldraftNewsletterImport = ' . wp_json_encode(
				array(
					'i18n' => array(
						/* translators: 1: subscribers added so far, 2: all of them, 3: how many are left. */
						'left'    => __( '%1$s of %2$s added. %3$s to go…', 'owldraft-newsletter' ),
						'done'    => __( 'Everyone is in Resend. They get your next post.', 'owldraft-newsletter' ),
						'partly'  => __( 'Finished. Everyone else is in Resend.', 'owldraft-newsletter' ),
						/* translators: %s: number of subscribers. */
						'failed'  => __( '%s could not be added. "Sync to Resend now" on Subscribers tries them again.', 'owldraft-newsletter' ),
						'stopped' => __( 'Stopped: Resend kept refusing. Check the Resend key in Newsletter → Setup, then try again.', 'owldraft-newsletter' ),
						'error'   => __( 'The connection dropped. Try again.', 'owldraft-newsletter' ),
					),
				)
			) . ';',
			'before'
		);
	}

	public function admin_menu() {
		$this->hook = (string) add_submenu_page(
			Owldraft_Newsletter_Subscribers_Admin::SLUG,
			__( 'Import/Export subscribers', 'owldraft-newsletter' ),
			__( 'Import/Export', 'owldraft-newsletter' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/** @return string This screen, at a step. */
	public static function url( $step = '' ) {
		return add_query_arg( array_filter( array( 'page' => self::SLUG, 'step' => $step ) ), admin_url( 'admin.php' ) );
	}

	/** @return string Per user: two admins importing at once don't mix files. */
	private static function key( $what ) {
		return 'owldraft_newsletter_import_' . $what . '_' . get_current_user_id();
	}

	/* ---------------------------------------------------------------------
	 * Save.
	 * ------------------------------------------------------------------ */

	public function handle_post() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change this.', 'owldraft-newsletter' ) );
		}

		check_admin_referer( self::ACTION );

		$do = isset( $_POST['owldraft_newsletter_do'] ) ? sanitize_key( wp_unslash( $_POST['owldraft_newsletter_do'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.

		if ( 'read' === $do ) {
			$step = $this->read();
		} elseif ( 'import' === $do ) {
			$step = $this->import();
		} else {
			$step = '';
		}

		wp_safe_redirect( self::url( $step ) );
		exit;
	}

	/** @return string The step to go to. */
	private function read() {
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- checked in handle_post(); a file upload, read as data.
		$file = isset( $_FILES['owldraft_newsletter_file'] ) ? $_FILES['owldraft_newsletter_file'] : null;
		// phpcs:enable

		if ( ! $file || UPLOAD_ERR_NO_FILE === $file['error'] ) {
			Owldraft_Newsletter_Subscribers_Admin::notice( 'error', __( 'Choose a CSV file first.', 'owldraft-newsletter' ) );
			return '';
		}

		if ( in_array( $file['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
			/* translators: %s: size, e.g. 2 MB. */
			Owldraft_Newsletter_Subscribers_Admin::notice( 'error', sprintf( __( 'That file is bigger than this site accepts (%s). Split it into smaller files, or raise upload_max_filesize.', 'owldraft-newsletter' ), size_format( wp_max_upload_size() ) ) );
			return '';
		}

		if ( UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			Owldraft_Newsletter_Subscribers_Admin::notice( 'error', __( 'The upload failed. Try again.', 'owldraft-newsletter' ) );
			return '';
		}

		if ( ! preg_match( '/\.(csv|txt|tsv)$/i', (string) $file['name'] ) ) {
			Owldraft_Newsletter_Subscribers_Admin::notice( 'error', __( 'That is not a CSV file. Export your subscribers as CSV and upload that.', 'owldraft-newsletter' ) );
			return '';
		}

		$read = Owldraft_Newsletter_Import::read( $file['tmp_name'] );

		if ( is_wp_error( $read ) ) {
			Owldraft_Newsletter_Subscribers_Admin::notice( 'error', $read->get_error_message() );
			return '';
		}

		$read['file'] = sanitize_file_name( $file['name'] );

		set_transient( self::key( 'file' ), $read, HOUR_IN_SECONDS );

		return 'review';
	}

	/** @return string The step to go to. */
	private function import() {
		$read = get_transient( self::key( 'file' ) );

		if ( ! is_array( $read ) ) {
			Owldraft_Newsletter_Subscribers_Admin::notice( 'error', __( 'That upload expired. Choose the file again.', 'owldraft-newsletter' ) );
			return '';
		}

		delete_transient( self::key( 'file' ) );

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions
		}

		$done = Owldraft_Newsletter_Subscribers::import( $read['rows'] );

		$by_status = array();
		if ( $done['added'] ) {
			global $wpdb;
			$ids = array_map( 'intval', $done['added'] );
			$in  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $in is one %d per id, built above.
			$by_status = wp_list_pluck( $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS n FROM %i WHERE id IN ($in) GROUP BY status", array_merge( array( Owldraft_Newsletter_Subscribers::table() ), $ids ) ) ), 'n', 'status' );
		}

		set_transient(
			self::key( 'done' ),
			array(
				'file'      => $read['file'],
				'added'     => count( $done['added'] ),
				'by_status' => array_map( 'intval', $by_status ),
				'existing'  => $done['existing'],
			),
			HOUR_IN_SECONDS
		);

		return 'done';
	}

	/** One batch of the Resend queue, for the progress bar. */
	public function ajax_drain() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'owldraft_newsletter_sync_queue', false, false ) ) {
			wp_send_json_error( __( 'You are not allowed to do this. Reload the page.', 'owldraft-newsletter' ), 403 );
		}

		wp_send_json_success( Owldraft_Newsletter_Sync::drain() );
	}

	/* ---------------------------------------------------------------------
	 * Render.
	 * ------------------------------------------------------------------ */

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only view.
		?>
		<div class="wrap owldraft-newsletter">
			<h1><?php esc_html_e( 'Import/Export subscribers', 'owldraft-newsletter' ); ?></h1>
			<?php
			Owldraft_Newsletter_Subscribers_Admin::print_notice();

			if ( 'review' === $step && is_array( get_transient( self::key( 'file' ) ) ) ) {
				$this->render_review( get_transient( self::key( 'file' ) ) );
			} elseif ( 'done' === $step || 'sync' === $step ) {
				$this->render_done( 'done' === $step ? get_transient( self::key( 'done' ) ) : null );
			} else {
				$this->render_upload();
			}
			?>
		</div>
		<?php
	}

	private function render_upload() {
		?>
		<div class="owldraft-newsletter-import">
			<h2><?php esc_html_e( 'Import', 'owldraft-newsletter' ); ?></h2>
			<p><?php esc_html_e( 'Bring your list from Substack, beehiiv, Ghost, Mailchimp, Kit, or anywhere else: any CSV file with an email column works. Names and the date each person subscribed come along when the file has them.', 'owldraft-newsletter' ); ?></p>
			<p><?php esc_html_e( 'Leaving Substack? Use the Export button on your Substack Subscribers page and upload that file here.', 'owldraft-newsletter' ); ?></p>

			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
				<input type="hidden" name="owldraft_newsletter_do" value="read" />
				<?php wp_nonce_field( self::ACTION ); ?>
				<p class="owldraft-newsletter-import-file">
					<label class="screen-reader-text" for="owldraft-newsletter-file"><?php esc_html_e( 'CSV file', 'owldraft-newsletter' ); ?></label>
					<input type="file" id="owldraft-newsletter-file" name="owldraft_newsletter_file" accept=".csv,.txt,.tsv,text/csv" required />
				</p>
				<p class="description">
					<?php
					/* translators: %s: size, e.g. 2 MB. */
					echo esc_html( sprintf( __( 'Up to %s. Nothing is imported yet: the next screen shows what was found.', 'owldraft-newsletter' ), size_format( wp_max_upload_size() ) ) );
					?>
				</p>
				<?php submit_button( __( 'Upload and review', 'owldraft-newsletter' ) ); ?>
			</form>

			<?php $this->render_export(); ?>
		</div>
		<?php
	}

	/** Every column Owldraft Newsletter keeps, as CSV: the same file Import reads back. */
	private function render_export() {
		$counts = Owldraft_Newsletter_Subscribers::counts();
		?>
		<h2><?php esc_html_e( 'Export', 'owldraft-newsletter' ); ?></h2>
		<p><?php esc_html_e( 'Download your subscribers as a CSV file: email, names, status, source and dates. Import reads the same file back, here or on another site.', 'owldraft-newsletter' ); ?></p>

		<form method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( Owldraft_Newsletter_Subscribers_Admin::EXPORT ); ?>" />
			<?php wp_nonce_field( Owldraft_Newsletter_Subscribers_Admin::EXPORT, '_wpnonce', false ); ?>
			<p>
				<label for="owldraft-newsletter-export-status"><?php esc_html_e( 'Subscribers', 'owldraft-newsletter' ); ?></label>
				<select id="owldraft-newsletter-export-status" name="status">
					<option value="">
						<?php
						/* translators: %s: number of subscribers. */
						echo esc_html( sprintf( __( 'All (%s)', 'owldraft-newsletter' ), number_format_i18n( $counts['all'] ) ) );
						?>
					</option>
					<?php foreach ( Owldraft_Newsletter_Subscribers::statuses() as $status => $label ) : ?>
						<option value="<?php echo esc_attr( $status ); ?>"><?php echo esc_html( sprintf( '%1$s (%2$s)', $label, number_format_i18n( $counts[ $status ] ) ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<?php submit_button( __( 'Download CSV', 'owldraft-newsletter' ), 'secondary' ); ?>
		</form>
		<?php
	}

	private function render_review( array $read ) {
		$labels   = array(
			'email'      => __( 'Email', 'owldraft-newsletter' ),
			'first_name' => __( 'First name', 'owldraft-newsletter' ),
			'last_name'  => __( 'Last name', 'owldraft-newsletter' ),
			'name'       => __( 'Name (split into first and last)', 'owldraft-newsletter' ),
			'date'       => __( 'Date subscribed', 'owldraft-newsletter' ),
			'status'     => __( 'Status', 'owldraft-newsletter' ),
			'email_off'  => __( 'Emails turned off', 'owldraft-newsletter' ),
			'email_on'   => __( 'Gets emails', 'owldraft-newsletter' ),
		);
		$statuses = Owldraft_Newsletter_Subscribers::statuses();
		$have     = Owldraft_Newsletter_Subscribers::existing( array_column( $read['rows'], 0 ) );
		$new      = array();
		foreach ( $read['rows'] as $row ) {
			if ( ! isset( $have[ $row[0] ] ) ) {
				$new[ $row[3] ] = isset( $new[ $row[3] ] ) ? $new[ $row[3] ] + 1 : 1;
			}
		}
		$total = array_sum( $new );
		$date  = get_option( 'date_format' );
		?>
		<div class="owldraft-newsletter-import">
			<h2>
				<?php
				echo esc_html( $read['file'] );
				if ( $read['looks_like'] ) {
					/* translators: %s: a service, e.g. Substack. */
					echo ' <span class="description">' . esc_html( sprintf( __( '· looks like a %s export', 'owldraft-newsletter' ), $read['looks_like'] ) ) . '</span>';
				}
				?>
			</h2>

			<table class="owldraft-newsletter-import-facts">
				<?php foreach ( $read['columns'] as $field => $column ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $labels[ $field ] ); ?></th>
						<td><?php /* translators: %s: a column name from the file. */ echo esc_html( sprintf( __( 'from the "%s" column', 'owldraft-newsletter' ), $column ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</table>

			<h3><?php esc_html_e( 'What will happen', 'owldraft-newsletter' ); ?></h3>
			<ul class="ul-disc">
				<?php if ( ! empty( $new['active'] ) ) : ?>
					<li><strong><?php echo esc_html( sprintf( /* translators: %s: number. */ _n( '%s new active subscriber', '%s new active subscribers', $new['active'], 'owldraft-newsletter' ), number_format_i18n( $new['active'] ) ) ); ?></strong>: <?php esc_html_e( 'they get your next post, with no confirmation email.', 'owldraft-newsletter' ); ?></li>
				<?php endif; ?>
				<?php foreach ( array( 'unsubscribed', 'bounced' ) as $status ) : ?>
					<?php if ( ! empty( $new[ $status ] ) ) : ?>
						<li><?php echo esc_html( sprintf( /* translators: 1: number. 2: status, e.g. Unsubscribed. */ __( '%1$s kept as %2$s: on the list, never emailed.', 'owldraft-newsletter' ), number_format_i18n( $new[ $status ] ), strtolower( $statuses[ $status ] ) ) ); ?></li>
					<?php endif; ?>
				<?php endforeach; ?>
				<?php if ( $have ) : ?>
					<li class="owldraft-newsletter-import-skip"><?php echo esc_html( sprintf( /* translators: %s: number. */ _n( '%s already on your list: left as they are.', '%s already on your list: left as they are.', count( $have ), 'owldraft-newsletter' ), number_format_i18n( count( $have ) ) ) ); ?></li>
				<?php endif; ?>
				<?php if ( $read['unconfirmed'] ) : ?>
					<li class="owldraft-newsletter-import-skip"><?php echo esc_html( sprintf( /* translators: %s: number. */ _n( '%s never confirmed their subscription: left out.', '%s never confirmed their subscription: left out.', $read['unconfirmed'], 'owldraft-newsletter' ), number_format_i18n( $read['unconfirmed'] ) ) ); ?></li>
				<?php endif; ?>
				<?php if ( $read['duplicates'] ) : ?>
					<li class="owldraft-newsletter-import-skip"><?php echo esc_html( sprintf( /* translators: %s: number. */ _n( '%s repeated row: imported once.', '%s repeated rows: imported once.', $read['duplicates'], 'owldraft-newsletter' ), number_format_i18n( $read['duplicates'] ) ) ); ?></li>
				<?php endif; ?>
				<?php if ( $read['invalid'] ) : ?>
					<li class="owldraft-newsletter-import-skip">
						<?php echo esc_html( sprintf( /* translators: %s: number. */ _n( '%s row without a valid email: left out.', '%s rows without a valid email: left out.', $read['invalid'], 'owldraft-newsletter' ), number_format_i18n( $read['invalid'] ) ) ); ?>
						<?php if ( $read['invalid_samples'] ) : ?>
							(<code><?php echo implode( '</code>, <code>', array_map( 'esc_html', $read['invalid_samples'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the map. ?></code>)
						<?php endif; ?>
					</li>
				<?php endif; ?>
			</ul>

			<?php if ( $total ) : ?>
				<?php
				$sample = array();
				foreach ( $read['rows'] as $row ) {
					if ( ! isset( $have[ $row[0] ] ) ) {
						$sample[] = $row;
					}
					if ( count( $sample ) >= self::SAMPLE ) {
						break;
					}
				}
				?>
				<table class="widefat striped owldraft-newsletter-import-sample">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Email', 'owldraft-newsletter' ); ?></th>
							<th><?php esc_html_e( 'First name', 'owldraft-newsletter' ); ?></th>
							<th><?php esc_html_e( 'Last name', 'owldraft-newsletter' ); ?></th>
							<th><?php esc_html_e( 'Status', 'owldraft-newsletter' ); ?></th>
							<th><?php esc_html_e( 'Subscribed', 'owldraft-newsletter' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $sample as $row ) : ?>
							<tr>
								<td><?php echo esc_html( $row[0] ); ?></td>
								<td><?php echo esc_html( $row[1] ); ?></td>
								<td><?php echo esc_html( $row[2] ); ?></td>
								<td><span class="owldraft-newsletter-status is-<?php echo esc_attr( $row[3] ); ?>"><?php echo esc_html( $statuses[ $row[3] ] ); ?></span></td>
								<td><?php echo esc_html( get_date_from_gmt( $row[4], $date ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( $total > count( $sample ) ) : ?>
					<p class="description"><?php echo esc_html( sprintf( /* translators: 1: shown. 2: total. */ __( 'The first %1$s of %2$s.', 'owldraft-newsletter' ), number_format_i18n( count( $sample ) ), number_format_i18n( $total ) ) ); ?></p>
				<?php endif; ?>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
					<input type="hidden" name="owldraft_newsletter_do" value="import" />
					<?php wp_nonce_field( self::ACTION ); ?>
					<p class="description"><?php esc_html_e( 'Only import people who subscribed to you. Mail to people who did not ask for it gets reported as spam, and that can get your domain blocked.', 'owldraft-newsletter' ); ?></p>
					<p class="submit">
						<button type="submit" class="button button-primary"><?php echo esc_html( sprintf( /* translators: %s: number. */ _n( 'Import %s subscriber', 'Import %s subscribers', $total, 'owldraft-newsletter' ), number_format_i18n( $total ) ) ); ?></button>
						<a class="button-link" style="margin-left:12px" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Choose another file', 'owldraft-newsletter' ); ?></a>
					</p>
				</form>
			<?php else : ?>
				<p><strong><?php esc_html_e( 'Nobody new to import from this file.', 'owldraft-newsletter' ); ?></strong></p>
				<p><a class="button" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Choose another file', 'owldraft-newsletter' ); ?></a></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** @param array|null $done What the import did; null when only the queue is left to send. */
	private function render_done( $done ) {
		$left     = count( Owldraft_Newsletter_Sync::queue() );
		$statuses = Owldraft_Newsletter_Subscribers::statuses();
		?>
		<div class="owldraft-newsletter-import">
			<?php if ( is_array( $done ) ) : ?>
				<div class="notice notice-success inline">
					<p>
						<strong><?php echo esc_html( sprintf( /* translators: 1: number. 2: file name. */ _n( 'Imported %1$s subscriber from %2$s.', 'Imported %1$s subscribers from %2$s.', $done['added'], 'owldraft-newsletter' ), number_format_i18n( $done['added'] ), $done['file'] ) ); ?></strong>
						<?php
						$parts = array();
						foreach ( $done['by_status'] as $status => $n ) {
							$parts[] = number_format_i18n( $n ) . ' ' . strtolower( isset( $statuses[ $status ] ) ? $statuses[ $status ] : $status );
						}
						if ( $done['existing'] ) {
							/* translators: %s: number. */
							$parts[] = sprintf( __( '%s already on the list, left as they were', 'owldraft-newsletter' ), number_format_i18n( $done['existing'] ) );
						}
						echo esc_html( $parts ? implode( ', ', $parts ) . '.' : '' );
						?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( $left ) : ?>
				<div id="owldraft-newsletter-queue" data-total="<?php echo esc_attr( $left ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'owldraft_newsletter_sync_queue' ) ); ?>">
					<h2><?php esc_html_e( 'Adding them to Resend', 'owldraft-newsletter' ); ?></h2>
					<div class="owldraft-newsletter-progress"><span></span></div>
					<p class="owldraft-newsletter-queue-text"><?php echo esc_html( sprintf( /* translators: %s: number. */ __( '%s to go…', 'owldraft-newsletter' ), number_format_i18n( $left ) ) ); ?></p>
					<p class="description"><?php esc_html_e( 'Resend takes them one at a time: a few minutes for every few hundred people. Keep this page open; if you leave, come back from Subscribers to carry on.', 'owldraft-newsletter' ); ?></p>
					<p class="owldraft-newsletter-queue-errors"></p>
					<p class="owldraft-newsletter-queue-retry" hidden><button type="button" class="button"><?php esc_html_e( 'Try again', 'owldraft-newsletter' ); ?></button></p>
				</div>
			<?php elseif ( is_array( $done ) && ! Owldraft_Newsletter_Sync::ready() ) : ?>
				<p><?php esc_html_e( 'Resend is not set up yet, so nobody was sent there. After Newsletter → Setup, use "Sync to Resend now" on the Subscribers screen.', 'owldraft-newsletter' ); ?></p>
			<?php elseif ( is_array( $done ) ) : ?>
				<p><?php esc_html_e( 'Everyone is in Resend. They get your next post.', 'owldraft-newsletter' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Nothing is waiting for Resend.', 'owldraft-newsletter' ); ?></p>
			<?php endif; ?>

			<p>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Owldraft_Newsletter_Subscribers_Admin::SLUG ) ); ?>"><?php esc_html_e( 'Go to Subscribers', 'owldraft-newsletter' ); ?></a>
				<a class="button-link" style="margin-left:12px" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Import another file', 'owldraft-newsletter' ); ?></a>
			</p>
		</div>
		<?php
	}
}
