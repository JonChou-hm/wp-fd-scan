<?php
/**
 * Email log screen.
 *
 * @package DadsFam_SMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dfsmtp_logger = DFSMTP_Logger::instance();

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
$dfsmtp_per_page = 50;
$dfsmtp_page     = max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) );
$dfsmtp_search   = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
$dfsmtp_status   = sanitize_key( wp_unslash( $_GET['log_status'] ?? '' ) );
// phpcs:enable

$dfsmtp_result = $dfsmtp_logger->get_logs( $dfsmtp_per_page, $dfsmtp_page, $dfsmtp_search, $dfsmtp_status );
$dfsmtp_rows   = $dfsmtp_result['rows'];
$dfsmtp_total  = $dfsmtp_result['total'];
$dfsmtp_pages  = $dfsmtp_per_page > 0 ? (int) ceil( $dfsmtp_total / $dfsmtp_per_page ) : 1;

/**
 * Extra table columns contributed by add-ons.
 *
 * @param array $dfsmtp_columns key => label
 */
$dfsmtp_extra_columns = apply_filters( 'dfsmtp_log_columns', array() );

// The log keeps the database's clock; show it in the site's own time zone (2.3.0).
$dfsmtp_fmt_date = static function ( $dfsmtp_val ): string {
	return false !== strtotime( (string) $dfsmtp_val ) ? (string) wp_date( 'j M y H:i', DFSMTP_Brain::db_time( (string) $dfsmtp_val ) ) : '—';
};

$dfsmtp_trunc = static function ( $dfsmtp_str, int $dfsmtp_len ): string {
	$dfsmtp_str = (string) $dfsmtp_str;
	if ( function_exists( 'mb_strimwidth' ) ) {
		return mb_strimwidth( $dfsmtp_str, 0, $dfsmtp_len, '…' );
	}
	return strlen( $dfsmtp_str ) > $dfsmtp_len ? substr( $dfsmtp_str, 0, $dfsmtp_len ) . '…' : $dfsmtp_str;
};

DFSMTP_Admin::page_header( __( 'DadsFam SMTP', 'dadsfam-email-smtp' ), __( 'Email Logs', 'dadsfam-email-smtp' ) );
?>

<div class="dfsmtp-card dfsmtp-toolbar-card">
	<div class="dfsmtp-toolbar">
		<form method="get" class="dfsmtp-toolbar-form">
			<input type="hidden" name="page" value="dfsmtp-logs">
			<input type="text" name="s" value="<?php echo esc_attr( $dfsmtp_search ); ?>" class="dfsmtp-search-input"
				placeholder="<?php esc_attr_e( 'Search subject or recipient…', 'dadsfam-email-smtp' ); ?>">
			<select name="log_status" class="dfsmtp-search-select">
				<option value="" <?php selected( $dfsmtp_status, '' ); ?>><?php esc_html_e( 'All statuses', 'dadsfam-email-smtp' ); ?></option>
				<option value="sent" <?php selected( $dfsmtp_status, 'sent' ); ?>><?php esc_html_e( 'Sent', 'dadsfam-email-smtp' ); ?></option>
				<option value="failed" <?php selected( $dfsmtp_status, 'failed' ); ?>><?php esc_html_e( 'Failed', 'dadsfam-email-smtp' ); ?></option>
				<option value="blocked" <?php selected( $dfsmtp_status, 'blocked' ); ?>><?php esc_html_e( 'Blocked', 'dadsfam-email-smtp' ); ?></option>
				<option value="suppressed" <?php selected( $dfsmtp_status, 'suppressed' ); ?>><?php esc_html_e( 'Suppressed', 'dadsfam-email-smtp' ); ?></option>
				<option value="deferred" <?php selected( $dfsmtp_status, 'deferred' ); ?>><?php esc_html_e( 'Deferred', 'dadsfam-email-smtp' ); ?></option>
				<option value="held" <?php selected( $dfsmtp_status, 'held' ); ?>><?php esc_html_e( 'Held', 'dadsfam-email-smtp' ); ?></option>
				<option value="released" <?php selected( $dfsmtp_status, 'released' ); ?>><?php esc_html_e( 'Released', 'dadsfam-email-smtp' ); ?></option>
				<option value="bounced" <?php selected( $dfsmtp_status, 'bounced' ); ?>><?php esc_html_e( 'Bounced', 'dadsfam-email-smtp' ); ?></option>
			</select>
			<button type="submit" class="dfsmtp-btn dfsmtp-btn-secondary dfsmtp-btn-sm"><?php esc_html_e( 'Search', 'dadsfam-email-smtp' ); ?></button>
			<?php if ( $dfsmtp_search || $dfsmtp_status ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=dfsmtp-logs' ) ); ?>" class="dfsmtp-btn dfsmtp-btn-sm dfsmtp-btn-ghost"><?php esc_html_e( 'Clear', 'dadsfam-email-smtp' ); ?></a>
			<?php endif; ?>
		</form>
		<div class="dfsmtp-btn-group">
			<button type="button" class="dfsmtp-btn dfsmtp-btn-secondary dfsmtp-btn-sm" id="dfsmtp-btn-export-csv"><?php esc_html_e( 'Export CSV', 'dadsfam-email-smtp' ); ?></button>
			<button type="button" class="dfsmtp-btn dfsmtp-btn-danger dfsmtp-btn-sm" id="dfsmtp-btn-clear-logs"><?php esc_html_e( 'Clear all', 'dadsfam-email-smtp' ); ?></button>
		</div>
	</div>
</div>

<div class="dfsmtp-card dfsmtp-card-flush">
	<div class="dfsmtp-table-wrap">
	<?php if ( empty( $dfsmtp_rows ) ) : ?>
		<div class="dfsmtp-empty">
			<p class="dfsmtp-empty-title">
				<?php
				if ( $dfsmtp_search ) {
					printf(
						/* translators: %s: search term */
						esc_html__( 'No logs matching %s.', 'dadsfam-email-smtp' ),
						'<strong>' . esc_html( $dfsmtp_search ) . '</strong>'
					);
				} else {
					esc_html_e( 'No email logs yet.', 'dadsfam-email-smtp' );
				}
				?>
			</p>
			<p class="dfsmtp-empty-sub">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=dfsmtp-test' ) ); ?>"><?php esc_html_e( 'Send a test email', 'dadsfam-email-smtp' ); ?></a>
				<?php esc_html_e( 'to see entries appear here.', 'dadsfam-email-smtp' ); ?>
			</p>
		</div>
	<?php else : ?>
		<table class="dfsmtp-table">
			<thead>
				<tr>
					<th class="dfsmtp-col-id">#</th>
					<th><?php esc_html_e( 'Status', 'dadsfam-email-smtp' ); ?></th>
					<th><?php esc_html_e( 'Subject', 'dadsfam-email-smtp' ); ?></th>
					<th><?php esc_html_e( 'To', 'dadsfam-email-smtp' ); ?></th>
					<th><?php esc_html_e( 'Connection', 'dadsfam-email-smtp' ); ?></th>
					<?php foreach ( $dfsmtp_extra_columns as $dfsmtp_label ) : ?>
						<th class="dfsmtp-col-center"><?php echo esc_html( $dfsmtp_label ); ?></th>
					<?php endforeach; ?>
					<th class="dfsmtp-col-center"><?php esc_html_e( 'Retries', 'dadsfam-email-smtp' ); ?></th>
					<th><?php esc_html_e( 'Sent at', 'dadsfam-email-smtp' ); ?></th>
					<th class="dfsmtp-col-actions"><?php esc_html_e( 'Actions', 'dadsfam-email-smtp' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php
			$dfsmtp_status_names = array(
				'sent'       => __( 'Sent', 'dadsfam-email-smtp' ),
				'failed'     => __( 'Failed', 'dadsfam-email-smtp' ),
				'blocked'    => __( 'Blocked', 'dadsfam-email-smtp' ),
				'suppressed' => __( 'Suppressed', 'dadsfam-email-smtp' ),
				'deferred'   => __( 'Deferred', 'dadsfam-email-smtp' ),
				'held'       => __( 'Held', 'dadsfam-email-smtp' ),
				'released'   => __( 'Released', 'dadsfam-email-smtp' ),
				'bounced'    => __( 'Bounced', 'dadsfam-email-smtp' ),
			);
			foreach ( $dfsmtp_rows as $dfsmtp_r ) :
				$dfsmtp_row_status = $dfsmtp_r->status ?? 'sent';
				$dfsmtp_badge      = 'dfsmtp-pill--' . preg_replace( '/[^a-z]/', '', strtolower( $dfsmtp_row_status ) );
				?>
				<tr>
					<td class="dfsmtp-col-muted"><?php echo esc_html( $dfsmtp_r->id ); ?></td>
					<td><span class="dfsmtp-pill <?php echo esc_attr( $dfsmtp_badge ); ?>"><?php echo esc_html( $dfsmtp_status_names[ $dfsmtp_row_status ] ?? ucfirst( $dfsmtp_row_status ) ); ?></span></td>
					<td>
						<span title="<?php echo esc_attr( $dfsmtp_r->subject ?? '' ); ?>"><?php echo esc_html( $dfsmtp_trunc( $dfsmtp_r->subject ?? '', 46 ) ); ?></span>
						<?php
						if ( ! empty( $dfsmtp_r->error_msg ) ) :
							// A failure in plain words; the server's own words stay in the tooltip and under View.
							$dfsmtp_reading = in_array( $dfsmtp_row_status, array( 'failed', 'bounced' ), true ) ? DFSMTP_Brain_Errors::read( (string) $dfsmtp_r->error_msg, array( 'to' => (string) ( $dfsmtp_r->to_email ?? '' ) ) ) : array();
							$dfsmtp_why     = ! empty( $dfsmtp_reading ) && 'unknown' !== $dfsmtp_reading['id'] ? (string) $dfsmtp_reading['title'] : $dfsmtp_trunc( $dfsmtp_r->error_msg, 70 );
							?>
							<div class="dfsmtp-row-error" title="<?php echo esc_attr( $dfsmtp_r->error_msg ); ?>"><?php echo esc_html( $dfsmtp_why ); ?></div>
						<?php endif; ?>
					</td>
					<td class="dfsmtp-col-muted"><?php echo esc_html( $dfsmtp_trunc( $dfsmtp_r->to_email ?? '', 34 ) ); ?></td>
					<td class="dfsmtp-col-muted"><?php echo esc_html( DFSMTP_Mailer::provider_name( (string) ( $dfsmtp_r->provider ?? '' ) ) ); ?></td>
					<?php
					/**
					 * Add-ons echo one <td> per column they registered.
					 *
					 * @param object $dfsmtp_r Log row.
					 */
					do_action( 'dfsmtp_log_row_cells', $dfsmtp_r );
					?>
					<?php $dfsmtp_retries = (int) ( $dfsmtp_r->retry_count ?? 0 ); ?>
					<td class="dfsmtp-col-center"<?php echo DFSMTP_Logger::RETRY_NEVER <= $dfsmtp_retries ? ' title="' . esc_attr__( 'Not retried: this email has no valid recipient.', 'dadsfam-email-smtp' ) . '"' : ''; ?>><?php echo esc_html( DFSMTP_Logger::RETRY_NEVER <= $dfsmtp_retries ? '—' : (string) $dfsmtp_retries ); ?></td>
					<td class="dfsmtp-col-muted"><?php echo esc_html( $dfsmtp_fmt_date( $dfsmtp_r->sent_at ?? '' ) ); ?></td>
					<td>
						<div class="dfsmtp-row-actions">
							<button type="button" class="dfsmtp-mini dfsmtp-btn-view-log" data-id="<?php echo esc_attr( $dfsmtp_r->id ); ?>"><?php esc_html_e( 'View', 'dadsfam-email-smtp' ); ?></button>
							<button type="button" class="dfsmtp-mini dfsmtp-btn-resend" data-id="<?php echo esc_attr( $dfsmtp_r->id ); ?>"><?php esc_html_e( 'Resend', 'dadsfam-email-smtp' ); ?></button>
							<button type="button" class="dfsmtp-mini dfsmtp-mini-danger dfsmtp-btn-delete-log" data-id="<?php echo esc_attr( $dfsmtp_r->id ); ?>"><?php esc_html_e( 'Delete', 'dadsfam-email-smtp' ); ?></button>
						</div>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
	</div>
</div>

<?php if ( $dfsmtp_pages > 1 ) : ?>
<div class="dfsmtp-pagination">
	<?php
	$dfsmtp_base = admin_url( 'admin.php?page=dfsmtp-logs' );
	if ( $dfsmtp_search ) {
		$dfsmtp_base = add_query_arg( 's', rawurlencode( $dfsmtp_search ), $dfsmtp_base );
	}
	if ( $dfsmtp_status ) {
		$dfsmtp_base = add_query_arg( 'log_status', $dfsmtp_status, $dfsmtp_base );
	}
	echo wp_kses_post(
		paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%', $dfsmtp_base ),
				'format'    => '',
				'current'   => $dfsmtp_page,
				'total'     => $dfsmtp_pages,
				'prev_text' => '&laquo;',
				'next_text' => '&raquo;',
			)
		)
	);
	?>
	<span class="dfsmtp-pagination-count">
		<?php
		printf(
			/* translators: %s: total number of log entries */
			esc_html__( '%s entries', 'dadsfam-email-smtp' ),
			esc_html( number_format_i18n( $dfsmtp_total ) )
		);
		?>
	</span>
</div>
<?php endif; ?>

<!-- Email viewer. The preview frame is created by admin.js each time an email is opened. -->
<div id="dfsmtp-log-modal" class="dfsmtp-viewer" role="dialog" aria-modal="true" aria-labelledby="dfsmtp-viewer-title" hidden>
	<div class="dfsmtp-viewer-panel">
		<div class="dfsmtp-viewer-head">
			<h2 id="dfsmtp-viewer-title" class="dfsmtp-viewer-title"><?php esc_html_e( 'Email', 'dadsfam-email-smtp' ); ?></h2>
			<button type="button" id="dfsmtp-modal-close" class="dfsmtp-viewer-close" aria-label="<?php esc_attr_e( 'Close', 'dadsfam-email-smtp' ); ?>">&times;</button>
		</div>
		<div id="dfsmtp-modal-meta" class="dfsmtp-viewer-meta"></div>
		<div id="dfsmtp-modal-preview" class="dfsmtp-viewer-body"></div>
	</div>
</div>

<?php DFSMTP_Admin::page_footer(); ?>
