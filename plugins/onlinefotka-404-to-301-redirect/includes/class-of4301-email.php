<?php
defined( 'ABSPATH' ) || exit;

class OF4301_Email {

	public static function maybe_notify( string $url ): void {
		// Check threshold.
		global $wpdb;
		$threshold = (int) get_option( 'of4301_email_threshold', 10 );
		if ( $threshold > 1 ) {
			$today_count = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT SUM(hit_count) FROM {$wpdb->prefix}of4301_logs WHERE url = %s AND DATE(created_at) = CURDATE()",
					$url
				)
			);
			if ( $today_count < $threshold ) {
				return;
			}
		}

		// Digest mode: do not send individual mails.
		if ( get_option( 'of4301_email_digest', 'none' ) !== 'none' ) {
			return;
		}

		// Cooldown check (transient).
		$cooldown_key = 'of4301_email_cooldown_' . md5( $url );
		if ( get_transient( $cooldown_key ) ) {
			return;
		}

		$minutes = max( 1, (int) get_option( 'of4301_email_cooldown', 60 ) );
		set_transient( $cooldown_key, 1, $minutes * MINUTE_IN_SECONDS );

		self::send_single( $url );
	}

	public static function send_single( string $url ): void {
		$to      = get_option( 'of4301_email_address', get_option( 'admin_email' ) );
		$subject = sprintf(
			/* translators: %s: 404 URL */
			__( '[404 Alert] %s', 'onlinefotka-404-to-301-redirect' ),
			wp_parse_url( $url, PHP_URL_PATH )
		);

		$referrer  = sanitize_text_field( $_SERVER['HTTP_REFERER'] ?? '' );
		$ua        = sanitize_text_field( $_SERVER['HTTP_USER_AGENT'] ?? '' );
		$site_name = get_bloginfo( 'name' );
		$site_url  = get_bloginfo( 'url' );

		$body = self::html_template( [
			'title'    => __( '404 Error Detected', 'onlinefotka-404-to-301-redirect' ),
			'intro'    => sprintf(
				/* translators: %s: site name */
				__( 'A 404 error was detected on <strong>%s</strong>.', 'onlinefotka-404-to-301-redirect' ),
				esc_html( $site_name )
			),
			'rows'     => [
				__( 'Requested URL', 'onlinefotka-404-to-301-redirect' ) => esc_html( $url ),
				__( 'Referrer',      'onlinefotka-404-to-301-redirect' ) => $referrer ?: __( '(direct)', 'onlinefotka-404-to-301-redirect' ),
				__( 'User Agent',    'onlinefotka-404-to-301-redirect' ) => esc_html( $ua ),
				__( 'Time',          'onlinefotka-404-to-301-redirect' ) => current_time( 'Y-m-d H:i:s' ),
			],
			'action_label' => __( 'View Error Logs', 'onlinefotka-404-to-301-redirect' ),
			'action_url'   => admin_url( 'admin.php?page=of4301-logs' ),
		] );

		add_filter( 'wp_mail_content_type', static fn() => 'text/html' );
		wp_mail( $to, $subject, $body );
		remove_filter( 'wp_mail_content_type', static fn() => 'text/html' );
	}

	public static function send_digest(): void {
		$digest = get_option( 'of4301_email_digest', 'none' );
		if ( $digest === 'none' ) {
			return;
		}

		$stats = OF4301_Logger::get_stats();
		$to    = get_option( 'of4301_email_address', get_option( 'admin_email' ) );

		$period = $digest === 'weekly'
			? __( 'Weekly', 'onlinefotka-404-to-301-redirect' )
			: __( 'Daily', 'onlinefotka-404-to-301-redirect' );

		$subject = sprintf(
			/* translators: %s: period (Daily/Weekly) */
			__( '[%s 404 Digest] %s', 'onlinefotka-404-to-301-redirect' ),
			$period,
			get_bloginfo( 'name' )
		);

		$top_rows = '';
		foreach ( $stats['top_urls'] as $row ) {
			$top_rows .= '<tr><td style="padding:4px 8px;border-bottom:1px solid #e5e7eb;">'
				. esc_html( $row['url'] )
				. '</td><td style="padding:4px 8px;border-bottom:1px solid #e5e7eb;text-align:right;">'
				. esc_html( $row['hits'] )
				. '</td></tr>';
		}

		$body = self::html_template( [
			'title' => sprintf( __( '%s 404 Digest', 'onlinefotka-404-to-301-redirect' ), $period ),
			'intro' => sprintf(
				__( 'Here is your %s 404 error summary for <strong>%s</strong>.', 'onlinefotka-404-to-301-redirect' ),
				strtolower( $period ),
				esc_html( get_bloginfo( 'name' ) )
			),
			'rows'  => [
				__( 'Total 404 hits', 'onlinefotka-404-to-301-redirect' ) => number_format_i18n( $stats['total'] ),
				__( 'Today',         'onlinefotka-404-to-301-redirect' ) => number_format_i18n( $stats['today'] ),
				__( 'Last 7 days',   'onlinefotka-404-to-301-redirect' ) => number_format_i18n( $stats['this_week'] ),
			],
			'extra'        => $top_rows ? '<h3 style="margin:24px 0 8px;font-size:14px;">Top 404 URLs</h3><table width="100%" style="border-collapse:collapse;font-size:13px;"><thead><tr><th style="text-align:left;padding:4px 8px;background:#f3f4f6;">' . __( 'URL', 'onlinefotka-404-to-301-redirect' ) . '</th><th style="text-align:right;padding:4px 8px;background:#f3f4f6;">' . __( 'Hits', 'onlinefotka-404-to-301-redirect' ) . '</th></tr></thead><tbody>' . $top_rows . '</tbody></table>' : '',
			'action_label' => __( 'Open Dashboard', 'onlinefotka-404-to-301-redirect' ),
			'action_url'   => admin_url( 'admin.php?page=of4301' ),
		] );

		add_filter( 'wp_mail_content_type', static fn() => 'text/html' );
		wp_mail( $to, $subject, $body );
		remove_filter( 'wp_mail_content_type', static fn() => 'text/html' );
	}

	private static function html_template( array $data ): string {
		$rows_html = '';
		foreach ( $data['rows'] ?? [] as $label => $value ) {
			$rows_html .= '<tr><td style="padding:8px 12px;background:#f9fafb;border-bottom:1px solid #e5e7eb;font-weight:600;width:160px;vertical-align:top;">' . esc_html( $label ) . '</td><td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;word-break:break-all;">' . esc_html( $value ) . '</td></tr>';
		}

		return '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="margin:0;padding:0;background:#f3f4f6;font-family:system-ui,-apple-system,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;padding:32px 16px;">
<tr><td align="center">
<table width="600" cellpadding="0" cellspacing="0" style="background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 1px 4px rgba(0,0,0,.08);">
  <tr><td style="background:#1e40af;padding:24px 32px;">
    <span style="color:#fff;font-size:20px;font-weight:700;">🔄 Onlinefotka 404 to 301</span>
    <p style="color:#bfdbfe;margin:4px 0 0;font-size:13px;">' . esc_html( get_bloginfo( 'url' ) ) . '</p>
  </td></tr>
  <tr><td style="padding:28px 32px 16px;">
    <h2 style="margin:0 0 8px;font-size:18px;color:#1e293b;">' . esc_html( $data['title'] ?? '' ) . '</h2>
    <p style="margin:0 0 20px;color:#64748b;font-size:14px;">' . ( $data['intro'] ?? '' ) . '</p>
    <table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e5e7eb;border-radius:6px;overflow:hidden;font-size:13px;">' . $rows_html . '</table>
    ' . ( $data['extra'] ?? '' ) . '
  </td></tr>
  <tr><td style="padding:0 32px 28px;">
    <a href="' . esc_url( $data['action_url'] ?? admin_url() ) . '" style="display:inline-block;background:#1e40af;color:#fff;text-decoration:none;padding:10px 20px;border-radius:6px;font-size:13px;font-weight:600;">' . esc_html( $data['action_label'] ?? '' ) . '</a>
  </td></tr>
  <tr><td style="background:#f9fafb;padding:16px 32px;text-align:center;font-size:11px;color:#94a3b8;border-top:1px solid #e5e7eb;">
    ' . esc_html__( 'Sent by Onlinefotka 404 to 301 Redirect', 'onlinefotka-404-to-301-redirect' ) . ' • <a href="' . esc_url( admin_url( 'admin.php?page=of4301-settings' ) ) . '" style="color:#94a3b8;">' . esc_html__( 'Manage notifications', 'onlinefotka-404-to-301-redirect' ) . '</a>
  </td></tr>
</table>
</td></tr>
</table></body></html>';
	}
}
