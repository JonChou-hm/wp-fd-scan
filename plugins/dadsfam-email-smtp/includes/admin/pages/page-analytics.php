<?php
/**
 * Analytics screen.
 *
 * @package DadsFam_SMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dfsmtp_logger    = DFSMTP_Logger::instance();
$dfsmtp_totals    = $dfsmtp_logger->get_totals();
$dfsmtp_chart     = $dfsmtp_logger->get_7day_stats();
$dfsmtp_providers = $dfsmtp_logger->get_provider_stats();

DFSMTP_Admin::page_header( __( 'DadsFam SMTP', 'dadsfam-email-smtp' ), __( 'Analytics', 'dadsfam-email-smtp' ) );

$dfsmtp_peak = 1;
foreach ( $dfsmtp_chart as $dfsmtp_d ) {
	$dfsmtp_peak = max( $dfsmtp_peak, (int) $dfsmtp_d['sent'] + (int) $dfsmtp_d['failed'] );
}

$dfsmtp_all_total = (int) $dfsmtp_totals['total'];
$dfsmtp_all_sent  = $dfsmtp_all_total - 0;
$dfsmtp_rate      = DFSMTP_Logger::rate_text( (int) $dfsmtp_totals['sent_7day'], (int) $dfsmtp_totals['failed_7day'] );
?>

<div class="dfsmtp-stats">
	<div class="dfsmtp-stat-card dfsmtp-stat--blue">
		<div class="dfsmtp-stat-icon">&#9993;</div>
		<div class="dfsmtp-stat-value"><?php echo esc_html( number_format_i18n( $dfsmtp_totals['sent_7day'] ) ); ?></div>
		<div class="dfsmtp-stat-label"><?php esc_html_e( 'Sent (7 days)', 'dadsfam-email-smtp' ); ?></div>
	</div>
	<div class="dfsmtp-stat-card <?php echo $dfsmtp_totals['failed_7day'] > 0 ? 'dfsmtp-stat--red' : 'dfsmtp-stat--green'; ?>">
		<div class="dfsmtp-stat-icon">&#9888;</div>
		<div class="dfsmtp-stat-value"><?php echo esc_html( number_format_i18n( $dfsmtp_totals['failed_7day'] ) ); ?></div>
		<div class="dfsmtp-stat-label"><?php esc_html_e( 'Failed (7 days)', 'dadsfam-email-smtp' ); ?></div>
	</div>
	<div class="dfsmtp-stat-card dfsmtp-stat--green">
		<div class="dfsmtp-stat-icon">&#10003;</div>
		<div class="dfsmtp-stat-value"><?php echo esc_html( $dfsmtp_rate ); ?></div>
		<div class="dfsmtp-stat-label"><?php esc_html_e( 'Success rate', 'dadsfam-email-smtp' ); ?></div>
	</div>
	<div class="dfsmtp-stat-card dfsmtp-stat--indigo">
		<div class="dfsmtp-stat-icon">&#128202;</div>
		<div class="dfsmtp-stat-value"><?php echo esc_html( number_format_i18n( $dfsmtp_all_total ) ); ?></div>
		<div class="dfsmtp-stat-label"><?php esc_html_e( 'Total logged', 'dadsfam-email-smtp' ); ?></div>
	</div>
</div>

<div class="dfsmtp-card">
	<div class="dfsmtp-card-title"><?php esc_html_e( '7-Day Delivery Overview', 'dadsfam-email-smtp' ); ?></div>
	<?php if ( $dfsmtp_all_total < 1 ) : ?>
		<p class="dfsmtp-muted-note">
			<?php esc_html_e( 'No delivery data yet.', 'dadsfam-email-smtp' ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=dfsmtp-test' ) ); ?>"><?php esc_html_e( 'Send a test email', 'dadsfam-email-smtp' ); ?></a>
			<?php esc_html_e( 'to get started.', 'dadsfam-email-smtp' ); ?>
		</p>
	<?php else : ?>
		<?php
		$dfsmtp_chart_w = 720;
		$dfsmtp_chart_h = 200;
		$dfsmtp_slot    = (int) floor( $dfsmtp_chart_w / max( 1, count( $dfsmtp_chart ) ) );
		$dfsmtp_bar_w   = max( 8, (int) floor( ( $dfsmtp_slot - 14 ) / 2 ) );
		?>
		<svg viewBox="0 0 <?php echo esc_attr( $dfsmtp_chart_w ); ?> <?php echo esc_attr( $dfsmtp_chart_h + 26 ); ?>" class="dfsmtp-chart" role="img"
			aria-label="<?php esc_attr_e( 'Sent and failed emails over the last seven days', 'dadsfam-email-smtp' ); ?>">
			<?php foreach ( $dfsmtp_chart as $dfsmtp_i => $dfsmtp_d ) : ?>
				<?php
				$dfsmtp_x  = $dfsmtp_i * $dfsmtp_slot + 7;
				$dfsmtp_sh = (int) round( ( (int) $dfsmtp_d['sent'] / $dfsmtp_peak ) * $dfsmtp_chart_h );
				$dfsmtp_fh = (int) round( ( (int) $dfsmtp_d['failed'] / $dfsmtp_peak ) * $dfsmtp_chart_h );
				?>
				<rect x="<?php echo esc_attr( $dfsmtp_x ); ?>" y="<?php echo esc_attr( $dfsmtp_chart_h - $dfsmtp_sh ); ?>"
					width="<?php echo esc_attr( $dfsmtp_bar_w ); ?>" height="<?php echo esc_attr( $dfsmtp_sh ); ?>" rx="3" fill="#10b981">
					<title><?php echo esc_html( $dfsmtp_d['day'] . ': ' . (int) $dfsmtp_d['sent'] . ' sent' ); ?></title>
				</rect>
				<rect x="<?php echo esc_attr( $dfsmtp_x + $dfsmtp_bar_w + 3 ); ?>" y="<?php echo esc_attr( $dfsmtp_chart_h - $dfsmtp_fh ); ?>"
					width="<?php echo esc_attr( $dfsmtp_bar_w ); ?>" height="<?php echo esc_attr( $dfsmtp_fh ); ?>" rx="3" fill="#ef4444">
					<title><?php echo esc_html( $dfsmtp_d['day'] . ': ' . (int) $dfsmtp_d['failed'] . ' failed' ); ?></title>
				</rect>
				<text x="<?php echo esc_attr( $dfsmtp_x + $dfsmtp_bar_w ); ?>" y="<?php echo esc_attr( $dfsmtp_chart_h + 18 ); ?>"
					text-anchor="middle" font-size="11" fill="#64748b"><?php echo esc_html( $dfsmtp_d['day'] ); ?></text>
			<?php endforeach; ?>
		</svg>
		<div class="dfsmtp-legend">
			<span><i class="dfsmtp-swatch dfsmtp-swatch--ok"></i><?php esc_html_e( 'Sent', 'dadsfam-email-smtp' ); ?></span>
			<span><i class="dfsmtp-swatch dfsmtp-swatch--bad"></i><?php esc_html_e( 'Failed', 'dadsfam-email-smtp' ); ?></span>
		</div>
	<?php endif; ?>
</div>

<div class="dfsmtp-card">
	<div class="dfsmtp-card-title"><?php esc_html_e( 'Delivery by Connection', 'dadsfam-email-smtp' ); ?></div>
	<?php if ( empty( $dfsmtp_providers ) ) : ?>
		<p class="dfsmtp-muted-note"><?php esc_html_e( 'Nothing recorded yet.', 'dadsfam-email-smtp' ); ?></p>
	<?php else : ?>
		<table class="dfsmtp-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Connection', 'dadsfam-email-smtp' ); ?></th>
					<th class="dfsmtp-col-center"><?php esc_html_e( 'Total', 'dadsfam-email-smtp' ); ?></th>
					<th class="dfsmtp-col-center"><?php esc_html_e( 'Sent', 'dadsfam-email-smtp' ); ?></th>
					<th class="dfsmtp-col-center"><?php esc_html_e( 'Failed', 'dadsfam-email-smtp' ); ?></th>
					<th><?php esc_html_e( 'Success rate', 'dadsfam-email-smtp' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $dfsmtp_providers as $dfsmtp_p ) : ?>
				<?php
				$dfsmtp_pct = DFSMTP_Logger::rate( (int) $dfsmtp_p->sent, (int) $dfsmtp_p->failed );
				?>
				<tr>
					<td><?php echo esc_html( $dfsmtp_p->provider ? DFSMTP_Mailer::provider_name( (string) $dfsmtp_p->provider ) : __( '(unspecified)', 'dadsfam-email-smtp' ) ); ?></td>
					<td class="dfsmtp-col-center"><?php echo esc_html( number_format_i18n( (int) $dfsmtp_p->total ) ); ?></td>
					<td class="dfsmtp-col-center"><?php echo esc_html( number_format_i18n( (int) $dfsmtp_p->sent ) ); ?></td>
					<td class="dfsmtp-col-center"><?php echo esc_html( number_format_i18n( (int) $dfsmtp_p->failed ) ); ?></td>
					<td>
						<div class="dfsmtp-meter"><div class="dfsmtp-meter-fill" style="width:<?php echo esc_attr( $dfsmtp_pct ); ?>%;"></div></div>
						<span class="dfsmtp-meter-label"><?php echo esc_html( DFSMTP_Logger::rate_text( (int) $dfsmtp_p->sent, (int) $dfsmtp_p->failed ) ); ?></span>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>

<?php
/**
 * Add-ons append analytics panels (open/click rates and similar).
 *
 * @param array $dfsmtp_totals
 */
do_action( 'dfsmtp_analytics_page_end', $dfsmtp_totals );
?>

<?php DFSMTP_Admin::page_footer(); ?>
