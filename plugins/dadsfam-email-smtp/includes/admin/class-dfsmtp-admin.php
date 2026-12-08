<?php
/**
 * DFSMTP_Admin — admin screens, assets and AJAX endpoints.
 *
 * The few direct $wpdb calls below read this plugin's own custom log table,
 * which has no core API equivalent. They are deliberately uncached so the
 * dashboard and health score reflect the live state of the log.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
 * phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
 *
 * @package DadsFam_SMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DFSMTP_Admin {

	const PARENT_SLUG = 'dfsmtp-settings';

	private static ?DFSMTP_Admin $instance = null;

	public static function instance(): self {
		return self::$instance ??= new self();
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'register_dashboard_widget' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );

		add_action( 'wp_ajax_dfsmtp_save_settings', array( $this, 'ajax_save_settings' ) );
		add_action( 'wp_ajax_dfsmtp_run_wizard', array( $this, 'ajax_run_wizard' ) );
		add_action( 'wp_ajax_dfsmtp_check_dns', array( $this, 'ajax_check_dns' ) );
		add_action( 'wp_ajax_dfsmtp_health_score', array( $this, 'ajax_health_score' ) );
		add_action( 'wp_ajax_dfsmtp_export_config', array( $this, 'ajax_export_config' ) );
		add_action( 'wp_ajax_dfsmtp_import_config', array( $this, 'ajax_import_config' ) );
		add_action( 'wp_ajax_dfsmtp_test_connection', array( $this, 'ajax_test_connection' ) );
		add_action( 'wp_ajax_dfsmtp_clear_logs', array( $this, 'ajax_clear_logs' ) );
		add_action( 'wp_ajax_dfsmtp_delete_log', array( $this, 'ajax_delete_log' ) );
		add_action( 'wp_ajax_dfsmtp_view_log', array( $this, 'ajax_view_log' ) );
		add_action( 'wp_ajax_dfsmtp_export_csv', array( $this, 'ajax_export_csv' ) );
		add_action( 'wp_ajax_dfsmtp_get_preset', array( $this, 'ajax_get_preset' ) );
		add_action( 'wp_ajax_dfsmtp_get_analytics', array( $this, 'ajax_get_analytics' ) );
	}

	/**
	 * Cosmetic only. An add-on may report itself as active so the header
	 * badge reads PRO. No feature in this plugin is gated on it.
	 */
	public static function is_pro(): bool {
		return (bool) apply_filters( 'dfsmtp_is_pro', false );
	}

	// ── Menu ─────────────────────────────────────────────────────────────────
	/**
	 * The menu's top page: DadsFam AI, or Settings when the Brain is off.
	 *
	 * @since 2.2.0
	 *
	 * @return string
	 */
	public static function parent_slug(): string {
		return DFSMTP_Brain::disabled() ? self::PARENT_SLUG : 'dfsmtp-brain';
	}

	public function register_menu(): void {
		$parent = self::parent_slug();
		$brain  = 'dfsmtp-brain' === $parent;

		add_menu_page(
			__( 'DadsFam SMTP', 'dadsfam-email-smtp' ),
			__( 'DadsFam SMTP', 'dadsfam-email-smtp' ),
			'manage_options',
			$parent,
			$brain ? array( 'DFSMTP_Brain_Admin', 'render' ) : array( $this, 'render_settings' ),
			'dashicons-email-alt',
			75
		);

		$pages = array(
			array( 'Settings', __( 'Settings', 'dadsfam-email-smtp' ), 'dfsmtp-settings', 'render_settings' ),
			array( 'Email Logs', __( 'Email Logs', 'dadsfam-email-smtp' ), 'dfsmtp-logs', 'render_logs' ),
			array( 'Analytics', __( 'Analytics', 'dadsfam-email-smtp' ), 'dfsmtp-analytics', 'render_analytics' ),
			array( 'Send Test', __( 'Send Test', 'dadsfam-email-smtp' ), 'dfsmtp-test', 'render_test' ),
			array( 'Add-ons', __( 'Add-ons', 'dadsfam-email-smtp' ), 'dfsmtp-addons', 'render_addons' ),
			array( 'Changelog', __( 'Changelog', 'dadsfam-email-smtp' ), 'dfsmtp-changelog', 'render_changelog' ),
		);

		if ( $brain ) {
			add_submenu_page( $parent, __( 'DadsFam AI', 'dadsfam-email-smtp' ), __( 'DadsFam AI', 'dadsfam-email-smtp' ), 'manage_options', 'dfsmtp-brain', array( 'DFSMTP_Brain_Admin', 'render' ) );
		}
		foreach ( $pages as $p ) {
			add_submenu_page( $parent, $p[0], $p[1], 'manage_options', $p[2], array( $this, $p[3] ) );
		}

		/**
		 * Lets add-ons register their own submenu pages under this menu.
		 *
		 * @param string $parent_slug
		 */
		do_action( 'dfsmtp_admin_menu', $parent );
	}

	// ── Assets ───────────────────────────────────────────────────────────────
	public function enqueue_assets( $hook ): void {
		if ( false === strpos( (string) $hook, 'dfsmtp' ) && 'index.php' !== $hook ) {
			return;
		}

		wp_enqueue_style( 'dfsmtp-admin', DFSMTP_URL . 'assets/css/admin.css', array(), DFSMTP_VERSION );

		if ( 'index.php' === $hook ) {
			return; // Dashboard widget needs styles only.
		}

		wp_enqueue_script( 'dfsmtp-admin', DFSMTP_URL . 'assets/js/admin.js', array( 'jquery' ), DFSMTP_VERSION, true );

		$data = array(
			'ajaxurl'   => admin_url( 'admin-ajax.php' ),
			'nonce'     => wp_create_nonce( 'dfsmtp_admin_nonce' ),
			'providers' => DFSMTP_Mailer::$providers,
			'i18n'      => array(
				'confirm_clear'     => __( 'Delete all email logs? This cannot be undone. Emails DadsFam AI is holding for you stay, until you send or delete them.', 'dadsfam-email-smtp' ),
				'confirm_delete'    => __( 'Delete this log entry?', 'dadsfam-email-smtp' ),
				'saving'            => __( 'Saving…', 'dadsfam-email-smtp' ),
				'viewer_title'      => __( 'Email', 'dadsfam-email-smtp' ),
				'viewer_loading'    => __( 'Loading this email…', 'dadsfam-email-smtp' ),
				'viewer_frame'      => __( 'Email preview', 'dadsfam-email-smtp' ),
				'viewer_no_subject' => __( '(no subject)', 'dadsfam-email-smtp' ),
				'viewer_no_body'    => __( 'No message was stored for this email, so there is nothing to show.', 'dadsfam-email-smtp' ),
				'viewer_to'         => __( 'To', 'dadsfam-email-smtp' ),
				'viewer_from'       => __( 'From', 'dadsfam-email-smtp' ),
				'viewer_reply_to'   => __( 'Reply-To', 'dadsfam-email-smtp' ),
				'viewer_status'     => __( 'Status', 'dadsfam-email-smtp' ),
				'viewer_connection' => __( 'Connection', 'dadsfam-email-smtp' ),
				'viewer_sent_at'    => __( 'Sent at', 'dadsfam-email-smtp' ),
				'viewer_error'      => __( 'Error', 'dadsfam-email-smtp' ),
				'viewer_retry'      => __( 'Try again', 'dadsfam-email-smtp' ),
				'viewer_reload'     => __( 'Reload the page', 'dadsfam-email-smtp' ),
				'viewer_close'      => __( 'Close', 'dadsfam-email-smtp' ),
				'viewer_expired'    => __( 'This page has been open too long. Reload it, then open the email again.', 'dadsfam-email-smtp' ),
				'viewer_session'    => __( 'Your login has timed out. Reload the page, sign in again if asked, then open the email again.', 'dadsfam-email-smtp' ),
				'viewer_timeout'    => __( 'The website took too long to answer. Try again.', 'dadsfam-email-smtp' ),
				'viewer_offline'    => __( 'The website could not be reached. Check your internet connection, then try again.', 'dadsfam-email-smtp' ),
				'viewer_server'     => __( 'The website had a problem opening this email. Try again in a moment.', 'dadsfam-email-smtp' ),
			),
		);

		/**
		 * Add-ons can append their own data to the shared DFSMTP JS object.
		 *
		 * @param array $data
		 */
		wp_localize_script( 'dfsmtp-admin', 'DFSMTP', apply_filters( 'dfsmtp_localize_admin', $data ) );

		do_action( 'dfsmtp_admin_enqueue', $hook );
	}

	// ── Non-AJAX actions ─────────────────────────────────────────────────────
	public function handle_actions(): void {
		if ( empty( $_GET['dfsmtp_action'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'dfsmtp_action' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'dadsfam-email-smtp' ) );
		}
		if ( 'export_csv' === sanitize_key( wp_unslash( $_GET['dfsmtp_action'] ) ) ) {
			DFSMTP_Logger::export_csv();
		}
	}

	// ── AJAX: save settings ──────────────────────────────────────────────────
	public function ajax_save_settings(): void {
		check_ajax_referer( 'dfsmtp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized.' );
		}

		$existing = get_option( 'dfsmtp_settings', array() );

		$encryption = sanitize_key( wp_unslash( $_POST['encryption'] ?? 'tls' ) );
		if ( ! in_array( $encryption, array( 'tls', 'ssl', 'none' ), true ) ) {
			$encryption = 'tls';
		}

		$new = array(
			'provider'               => sanitize_key( wp_unslash( $_POST['provider'] ?? 'smtp' ) ),
			'host'                   => sanitize_text_field( wp_unslash( $_POST['host'] ?? '' ) ),
			'port'                   => min( 65535, absint( wp_unslash( $_POST['port'] ?? 587 ) ) ),
			'encryption'             => $encryption,
			'auth'                   => ! empty( $_POST['auth'] ),
			'username'               => sanitize_text_field( wp_unslash( $_POST['username'] ?? '' ) ),
			'from_name'              => sanitize_text_field( wp_unslash( $_POST['from_name'] ?? '' ) ),
			'from_email'             => sanitize_email( wp_unslash( $_POST['from_email'] ?? '' ) ),
			'reply_to'               => sanitize_email( wp_unslash( $_POST['reply_to'] ?? '' ) ),
			'return_path'            => sanitize_email( wp_unslash( $_POST['return_path'] ?? '' ) ),
			'log_enabled'            => ! empty( $_POST['log_enabled'] ),
			'log_retention_days'     => min( 3650, absint( wp_unslash( $_POST['log_retention_days'] ?? 0 ) ) ),
			'failure_alert'          => ! empty( $_POST['failure_alert'] ),
			'blocking_mode'          => ! empty( $_POST['blocking_mode'] ),
			'suppression_list'       => sanitize_textarea_field( wp_unslash( $_POST['suppression_list'] ?? '' ) ),
			'dkim_selector'          => sanitize_key( wp_unslash( $_POST['dkim_selector'] ?? 'default' ) ),
			'keep_data_on_uninstall' => ! empty( $_POST['keep_data_on_uninstall'] ),
		);

		// Password: only replace when a new value was actually supplied.
		// wp_unslash() is essential — WordPress adds slashes to $_POST, so a
		// password containing a quote or backslash would otherwise be stored
		// with an extra slash and fail authentication. It is deliberately not
		// passed through a sanitiser, which would strip valid password characters.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw = (string) wp_unslash( $_POST['password'] ?? '' );
		if ( '' !== $raw && '••••••••' !== $raw ) {
			$encrypted = DFSMTP_Encryption::encrypt( $raw );
			// encrypt() returns an empty string only when the server genuinely
			// cannot encrypt. Refuse the save rather than storing a blank or
			// unencrypted password, which would break sending silently.
			if ( '' === $encrypted ) {
				wp_send_json_error( __( 'This server cannot encrypt the password (OpenSSL with AES-256-GCM is unavailable). The settings were not saved. Please contact your host.', 'dadsfam-email-smtp' ) );
			}
			$new['password'] = $encrypted;
		} else {
			$new['password'] = $existing['password'] ?? '';
		}

		/**
		 * Add-ons sanitise and merge their own settings here.
		 *
		 * @param array $new      Sanitised free settings.
		 * @param array $existing Previously stored settings.
		 */
		$new = apply_filters( 'dfsmtp_save_settings', $new, $existing );

		// Never lose add-on keys that were not submitted with this request.
		$merged = array_merge( $existing, $new );

		update_option( 'dfsmtp_settings', $merged );
		DFSMTP_Mailer::instance()->flush_settings_cache();

		wp_send_json_success( __( 'Settings saved successfully.', 'dadsfam-email-smtp' ) );
	}

	// ── AJAX: setup wizard ───────────────────────────────────────────────────
	public function ajax_run_wizard(): void {
		check_ajax_referer( 'dfsmtp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized.' );
		}

		$existing = get_option( 'dfsmtp_settings', array() );
		$new      = array_merge(
			$existing,
			array(
				'provider'      => sanitize_key( wp_unslash( $_POST['provider'] ?? 'smtp' ) ),
				'host'          => sanitize_text_field( wp_unslash( $_POST['host'] ?? '' ) ),
				'port'          => min( 65535, absint( wp_unslash( $_POST['port'] ?? 587 ) ) ),
				'encryption'    => sanitize_key( wp_unslash( $_POST['encryption'] ?? 'tls' ) ),
				'auth'          => true,
				'username'      => sanitize_text_field( wp_unslash( $_POST['username'] ?? '' ) ),
				'from_name'     => sanitize_text_field( wp_unslash( $_POST['from_name'] ?? get_bloginfo( 'name' ) ) ),
				'from_email'    => sanitize_email( wp_unslash( $_POST['from_email'] ?? '' ) ),
				'log_enabled'   => true,
				'failure_alert' => true,
			)
		);

		// See ajax_save_settings() for why this is unslashed but not sanitised.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw = (string) wp_unslash( $_POST['password'] ?? '' );
		if ( '' !== $raw && '••••••••' !== $raw ) {
			$encrypted = DFSMTP_Encryption::encrypt( $raw );
			if ( '' === $encrypted ) {
				wp_send_json_error( __( 'This server cannot encrypt the password (OpenSSL with AES-256-GCM is unavailable). The settings were not saved.', 'dadsfam-email-smtp' ) );
			}
			$new['password'] = $encrypted;
		}

		update_option( 'dfsmtp_settings', $new );
		update_option( 'dfsmtp_wizard_done', 1 );
		DFSMTP_Mailer::instance()->flush_settings_cache();

		wp_send_json_success( __( 'Setup complete. Send a test email to confirm.', 'dadsfam-email-smtp' ) );
	}

	// ── AJAX: log helpers ────────────────────────────────────────────────────
	public function ajax_clear_logs(): void {
		check_ajax_referer( 'dfsmtp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized.' );
		}
		DFSMTP_Logger::instance()->clear_all( true );
		wp_send_json_success( __( 'All logs cleared.', 'dadsfam-email-smtp' ) );
	}

	public function ajax_delete_log(): void {
		check_ajax_referer( 'dfsmtp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized.' );
		}
		$id = absint( wp_unslash( $_POST['log_id'] ?? 0 ) );
		if ( 0 < $id ) {
			DFSMTP_Logger::instance()->delete_log( $id );
		}
		wp_send_json_success( __( 'Deleted.', 'dadsfam-email-smtp' ) );
	}

	public function ajax_view_log(): void {
		check_ajax_referer( 'dfsmtp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Only administrators can open email logs.', 'dadsfam-email-smtp' ) );
		}
		$row = DFSMTP_Logger::instance()->get_log( absint( wp_unslash( $_POST['log_id'] ?? 0 ) ) );
		if ( ! $row ) {
			wp_send_json_error( __( 'This email is no longer in the log. It may have been deleted or cleared.', 'dadsfam-email-smtp' ) );
		}
		wp_send_json_success(
			array(
				'subject'     => esc_html( $row->subject ),
				'to_email'    => esc_html( $row->to_email ),
				'from_email'  => esc_html( $row->from_email ),
				'reply_to'    => esc_html( $row->reply_to ?? '' ),
				'sent_at'     => esc_html( (string) wp_date( 'j M Y, H:i:s', DFSMTP_Brain::db_time( (string) $row->sent_at ) ) ),
				'status'      => esc_html( $row->status ),
				'provider'    => esc_html( DFSMTP_Mailer::provider_name( (string) $row->provider ) ),
				'error_msg'   => esc_html( $row->error_msg ?? '' ),
				'open_count'  => (int) ( $row->open_count ?? 0 ),
				'click_count' => (int) ( $row->click_count ?? 0 ),
				'retry_count' => (int) ( $row->retry_count ?? 0 ),
				'preview'     => self::preview_html( (string) ( $row->body ?? '' ) ),
			)
		);
	}

	/**
	 * The stored email, made safe to look at in the log viewer.
	 *
	 * It is the email exactly as it was sent, with these changes so that
	 * opening it in the log cannot change anything:
	 *  - the open-tracking image is taken out, so viewing is not counted as an open;
	 *  - links open in a new tab, and a link that is not an ordinary web, email
	 *    or phone link is switched off;
	 *  - an automatic redirect in the email is switched off.
	 * A plain-text email is shown as text, with its line breaks kept.
	 *
	 * @param string $body Message body as stored in the log.
	 * @return string HTML for the preview frame, or '' when nothing was stored.
	 */
	public static function preview_html( string $body ): string {
		if ( '' === trim( $body ) ) {
			return '';
		}

		if ( ! self::looks_like_html( $body ) ) {
			$html = '<!DOCTYPE html><html><head><meta charset="utf-8"><base target="_blank"></head>'
				. '<body style="margin:0;padding:18px 20px;background:#fff;">'
				. '<pre style="margin:0;white-space:pre-wrap;overflow-wrap:anywhere;font:14px/1.6 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;color:#1e293b;">'
				. esc_html( $body )
				. '</pre></body></html>';
		} else {
			$html = $body;

			// 1. The open-tracking image added by the PRO add-on.
			$html = self::preg_keep( '#<img\b[^>]*?\ssrc\s*=\s*(["\']?)[^"\'\s>]*dfsmtp/v1/track/[^>]*>#i', '', $html );

			// 2. Every link: anything that is not an ordinary link is switched off.
			$html = self::preg_keep_cb(
				'#([\s:]href\s*=\s*)(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))#i',
				array( __CLASS__, 'preview_link' ),
				$html
			);

			// 3. A refresh tag would move the preview away from the email.
			$html = self::preg_keep( '#<meta\b[^>]*http-equiv\s*=\s*(["\']?)refresh\1[^>]*>#i', '', $html );

			// 4. Links open in a new tab rather than inside the small preview.
			if ( ! preg_match( '#<base\b[^>]*\starget\s*=#i', $html ) ) {
				$base = '<base target="_blank">';
				if ( preg_match( '#<head\b[^>]*>#i', $html ) ) {
					$html = self::preg_keep( '#<head\b[^>]*>#i', '$0' . $base, $html, 1 );
				} elseif ( preg_match( '#<html\b[^>]*>#i', $html ) ) {
					$html = self::preg_keep( '#<html\b[^>]*>#i', '$0<head>' . $base . '</head>', $html, 1 );
				} elseif ( preg_match( '#<!doctype\b[^>]*>#i', $html ) ) {
					$html = self::preg_keep( '#<!doctype\b[^>]*>#i', '$0' . $base, $html, 1 );
				} else {
					$html = $base . $html;
				}
			}
		}

		/**
		 * Filters the HTML shown in the email log viewer.
		 *
		 * @param string $html Preview HTML.
		 * @param string $body Message body as stored in the log.
		 */
		return (string) apply_filters( 'dfsmtp_log_preview_body', $html, $body );
	}

	/**
	 * One href in the preview. Anything esc_url() refuses (javascript: and the
	 * like) is removed, so the link does nothing; everything else is kept.
	 *
	 * @param array $m Regex match: 1 = text before the value, 2/3/4 = the value.
	 */
	private static function preview_link( array $m ): string {
		$raw = $m[2] ?? '';
		if ( '' === $raw ) {
			$raw = $m[3] ?? '';
		}
		if ( '' === $raw ) {
			$raw = $m[4] ?? '';
		}

		$safe = esc_url( html_entity_decode( $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $safe ) {
			return substr( $m[1], 0, 1 ) . 'data-dfsmtp-link-removed="1"';
		}
		return $m[1] . '"' . $safe . '"';
	}

	/**
	 * Whether a stored body is HTML rather than plain text.
	 */
	private static function looks_like_html( string $body ): bool {
		return 1 === preg_match( '#<(?:!doctype|html|head|body|div|p|br|table|tr|td|span|a|img|h[1-6]|ul|ol|li|strong|em|b|i|u|font|center|style)\b#i', $body );
	}

	/**
	 * preg_replace() that hands back the input unchanged if PCRE gives up,
	 * so a very large email can never turn into a blank preview.
	 */
	private static function preg_keep( string $pattern, string $replacement, string $subject, int $limit = -1 ): string {
		$out = preg_replace( $pattern, $replacement, $subject, $limit );
		return is_string( $out ) ? $out : $subject;
	}

	/**
	 * preg_replace_callback() with the same fallback as preg_keep().
	 */
	private static function preg_keep_cb( string $pattern, callable $callback, string $subject ): string {
		$out = preg_replace_callback( $pattern, $callback, $subject );
		return is_string( $out ) ? $out : $subject;
	}

	public function ajax_export_csv(): void {
		check_ajax_referer( 'dfsmtp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized.' );
		}
		wp_send_json_success( wp_nonce_url( admin_url( 'admin.php?dfsmtp_action=export_csv' ), 'dfsmtp_action' ) );
	}

	public function ajax_get_preset(): void {
		check_ajax_referer( 'dfsmtp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized.' );
		}
		wp_send_json_success( DFSMTP_Mailer::get_provider_preset( sanitize_key( wp_unslash( $_POST['provider'] ?? 'smtp' ) ) ) );
	}

	public function ajax_get_analytics(): void {
		check_ajax_referer( 'dfsmtp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized.' );
		}
		$logger = DFSMTP_Logger::instance();
		wp_send_json_success(
			array(
				'chart'     => $logger->get_7day_stats(),
				'totals'    => $logger->get_totals(),
				'providers' => $logger->get_provider_stats(),
			)
		);
	}

	// ── AJAX: TCP reachability test ──────────────────────────────────────────
	public function ajax_test_connection(): void {
		check_ajax_referer( 'dfsmtp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized.' );
		}

		$host = sanitize_text_field( wp_unslash( $_POST['host'] ?? '' ) );
		$port = min( 65535, absint( wp_unslash( $_POST['port'] ?? 587 ) ) );
		if ( '' === $host ) {
			wp_send_json_error( 'No host provided.' );
		}

		$errno  = 0;
		$errstr = '';
		/*
		 * A raw socket is the point of this check: it confirms the SMTP host and
		 * port are reachable without sending mail, which no WordPress HTTP or
		 * filesystem API can do. A refused connection is an expected outcome
		 * reported back through $errstr, so the warning is suppressed rather
		 * than surfaced as a PHP notice.
		 */
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fsockopen -- deliberate TCP reachability test for an SMTP host; not a filesystem operation.
		$conn = @fsockopen( $host, $port, $errno, $errstr, 10 );
		if ( $conn ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closing the socket opened above.
			fclose( $conn );
			wp_send_json_success( sprintf( 'TCP connection to %s:%d succeeded.', $host, $port ) );
		}
		wp_send_json_error( sprintf( 'Cannot reach %s:%d — %s (errno %d).', $host, $port, $errstr, $errno ) );
	}

	// ── AJAX: deliverability DNS check ───────────────────────────────────────
	public function ajax_check_dns(): void {
		check_ajax_referer( 'dfsmtp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized.' );
		}

		$s      = get_option( 'dfsmtp_settings', array() );
		$domain = self::sender_domain( $s );
		$sel    = sanitize_key( wp_unslash( $_POST['dkim_selector'] ?? 'default' ) );
		if ( '' === $sel ) {
			$sel = 'default';
		}

		$results = array();

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$mx = @dns_get_record( $domain, DNS_MX );
		if ( $mx ) {
			$hosts         = array_map( fn( $r ) => $r['target'] . ' (pri ' . $r['pri'] . ')', $mx );
			$results['mx'] = array(
				'pass'   => true,
				'label'  => 'MX Records',
				'detail' => implode( ', ', array_slice( $hosts, 0, 3 ) ),
			);
		} else {
			$results['mx'] = array(
				'pass'   => false,
				'label'  => 'MX Records',
				'detail' => sprintf( 'No MX records found for %s — receiving mail will fail.', $domain ),
			);
		}

		$spf            = self::find_txt( $domain, 'v=spf1', true );
		$results['spf'] = $spf
			? array(
				'pass'   => true,
				'label'  => 'SPF',
				'detail' => esc_html( substr( $spf, 0, 140 ) ),
			)
			: array(
				'pass'   => false,
				'label'  => 'SPF',
				'detail' => sprintf( 'No SPF record. Add a TXT record such as: v=spf1 a mx include:%s ~all', $domain ),
			);

		$dkim_host       = "{$sel}._domainkey.{$domain}";
		$dkim            = self::find_txt_either( $dkim_host, array( 'v=DKIM1', 'k=rsa' ) );
		$results['dkim'] = $dkim
			? array(
				'pass'   => true,
				'label'  => "DKIM ({$sel})",
				'detail' => 'Valid DKIM key published at ' . $dkim_host,
			)
			: array(
				'pass'   => false,
				'label'  => "DKIM ({$sel})",
				'detail' => sprintf( 'No DKIM record at %s. Common selectors: default, mail, dkim, selector1 (Microsoft 365), google (Workspace), s1 (SendGrid).', $dkim_host ),
			);

		$dmarc            = self::find_txt( "_dmarc.{$domain}", 'v=DMARC1', true );
		$results['dmarc'] = $dmarc
			? array(
				'pass'   => true,
				'label'  => 'DMARC',
				'detail' => esc_html( substr( $dmarc, 0, 140 ) ),
			)
			: array(
				'pass'   => false,
				'label'  => 'DMARC',
				'detail' => sprintf( 'No DMARC record. Add a TXT record at _dmarc.%1$s: v=DMARC1; p=none; rua=mailto:postmaster@%1$s', $domain ),
			);

		$passed = count( array_filter( $results, fn( $r ) => $r['pass'] ) );

		wp_send_json_success(
			array(
				'domain'  => $domain,
				'results' => array_values( $results ),
				'summary' => sprintf( '%d/4 checks passed for %s', $passed, $domain ),
			)
		);
	}

	/**
	 * Resolve the domain used for outgoing mail.
	 */
	public static function sender_domain( array $s ): string {
		$from = ! empty( $s['from_email'] ) ? $s['from_email'] : get_option( 'admin_email' );
		$at   = strrchr( (string) $from, '@' );
		$dom  = $at ? substr( $at, 1 ) : '';
		return '' !== $dom ? $dom : (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/**
	 * Look up a TXT record containing (or starting with) a needle.
	 */
	public static function find_txt( string $host, string $needle, bool $must_start ): string {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		foreach ( (array) @dns_get_record( $host, DNS_TXT ) as $r ) {
			$txt = $r['txt'] ?? '';
			if ( '' === $txt ) {
				continue;
			}
			$hit = $must_start ? ( 0 === stripos( $txt, $needle ) ) : ( false !== stripos( $txt, $needle ) );
			if ( $hit ) {
				return $txt;
			}
		}
		return '';
	}

	/**
	 * True when a TXT record at $host contains any of the given needles.
	 */
	public static function find_txt_either( string $host, array $needles ): bool {
		foreach ( $needles as $needle ) {
			if ( '' !== self::find_txt( $host, $needle, false ) ) {
				return true;
			}
		}
		return false;
	}

	// ── AJAX: email health score ─────────────────────────────────────────────
	public function ajax_health_score(): void {
		check_ajax_referer( 'dfsmtp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized.' );
		}

		$s      = get_option( 'dfsmtp_settings', array() );
		$domain = self::sender_domain( $s );
		$sel    = sanitize_key( $s['dkim_selector'] ?? 'default' );
		if ( '' === $sel ) {
			$sel = 'default';
		}

		$score = 0;
		$max   = 0;
		$items = array();

		$max += 20;
		if ( ! empty( $s['host'] ) && ! empty( $s['from_email'] ) ) {
			$score  += 20;
			$items[] = array(
				'pass'  => true,
				'label' => 'SMTP configured',
				'pts'   => 20,
				'max'   => 20,
			);
		} else {
			$items[] = array(
				'pass'  => false,
				'label' => 'SMTP not fully configured',
				'pts'   => 0,
				'max'   => 20,
			);
		}

		$checks = array(
			'SPF record'           => (bool) self::find_txt( $domain, 'v=spf1', true ),
			"DKIM record ({$sel})" => self::find_txt_either( "{$sel}._domainkey.{$domain}", array( 'v=DKIM1', 'k=rsa' ) ),
			'DMARC record'         => (bool) self::find_txt( "_dmarc.{$domain}", 'v=DMARC1', true ),
		);
		foreach ( $checks as $label => $pass ) {
			$max    += 15;
			$score  += $pass ? 15 : 0;
			$items[] = array(
				'pass'  => $pass,
				'label' => $label,
				'pts'   => $pass ? 15 : 0,
				'max'   => 15,
			);
		}

		$max   += 20;
		$totals = DFSMTP_Logger::instance()->get_totals();
		global $wpdb;
		$table  = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		$sent   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status='sent'" );
		$failed = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status='failed'" );
		$tot    = $sent + $failed;

		if ( 0 < $tot ) {
			$rate    = $sent / $tot;
			$pts     = (int) round( $rate * 20 );
			$score  += $pts;
			$items[] = array(
				'pass'  => 0.95 <= $rate,
				'label' => DFSMTP_Logger::rate_text( $sent, $failed ) . ' send success rate',
				'pts'   => $pts,
				'max'   => 20,
			);
		} else {
			$score  += 20;
			$items[] = array(
				'pass'  => true,
				'label' => 'No failed sends recorded',
				'pts'   => 20,
				'max'   => 20,
			);
		}

		$final = $max > 0 ? (int) round( ( $score / $max ) * 100 ) : 0;
		$grade = 90 <= $final ? 'Excellent' : ( 70 <= $final ? 'Good' : ( 50 <= $final ? 'Fair' : 'Needs work' ) );
		$color = 90 <= $final ? '#10b981' : ( 70 <= $final ? '#2563eb' : ( 50 <= $final ? '#f59e0b' : '#ef4444' ) );

		wp_send_json_success(
			array(
				'score'  => $final,
				'grade'  => $grade,
				'color'  => $color,
				'items'  => $items,
				'domain' => $domain,
			)
		);
	}

	// ── AJAX: config export / import ─────────────────────────────────────────
	public function ajax_export_config(): void {
		check_ajax_referer( 'dfsmtp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized.' );
		}

		$settings = get_option( 'dfsmtp_settings', array() );
		foreach ( array_keys( $settings ) as $k ) {
			if ( false !== strpos( (string) $k, 'password' ) ) {
				unset( $settings[ $k ] );
			}
		}

		$export = array(
			'_dfsmtp_export' => true,
			'_version'       => DFSMTP_VERSION,
			'_exported'      => current_time( 'mysql' ),
			'_site'          => home_url(),
			'settings'       => $settings,
		);

		/**
		 * Add-ons attach their own exportable data.
		 *
		 * @param array $export
		 */
		$export = apply_filters( 'dfsmtp_export_config', $export );

		wp_send_json_success(
			array(
				'json'     => wp_json_encode( $export, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ),
				'filename' => 'dadsfam-email-smtp-config-' . gmdate( 'Y-m-d' ) . '.json',
			)
		);
	}

	/**
	 * Clean the settings block of an imported configuration file.
	 *
	 * Allow-list by design: a key that is not listed here is discarded, so a
	 * hand-edited export cannot write options this plugin does not own.
	 *
	 * @param array $in Raw decoded settings.
	 * @return array Only known keys, each cleaned for its own type.
	 */
	private static function sanitize_imported_settings( array $in ): array {
		// The presets this version actually has (2.3.1). The list used to be
		// written out by hand and had drifted: Custom SMTP, cPanel and
		// Hostinger were dropped on import. The old names are still accepted.
		$providers  = array_merge(
			array_keys( DFSMTP_Mailer::all_providers() ),
			array( 'custom', 'smtp2go', 'fastmail', 'mailjet', 'elastic' )
		);
		$encryption = array( 'none', 'ssl', 'tls' );

		$out = array();

		foreach ( array(
			'provider'   => $providers,
			'encryption' => $encryption,
		) as $key => $allowed ) {
			if ( isset( $in[ $key ] ) ) {
				$value = sanitize_key( (string) $in[ $key ] );
				if ( in_array( $value, $allowed, true ) ) {
					$out[ $key ] = $value;
				}
			}
		}

		// Host: a hostname only. Anything carrying a scheme, path or space is refused.
		if ( isset( $in['host'] ) ) {
			$host = strtolower( trim( sanitize_text_field( (string) $in['host'] ) ) );
			if ( '' === $host || preg_match( '/^[a-z0-9.-]+$/', $host ) ) {
				$out['host'] = $host;
			}
		}

		if ( isset( $in['port'] ) ) {
			$out['port'] = min( 65535, max( 1, absint( $in['port'] ) ) );
		}

		if ( isset( $in['log_retention_days'] ) ) {
			$out['log_retention_days'] = min( 3650, max( 0, absint( $in['log_retention_days'] ) ) );
		}

		foreach ( array( 'from_email', 'reply_to', 'return_path' ) as $key ) {
			if ( isset( $in[ $key ] ) ) {
				$email = sanitize_email( (string) $in[ $key ] );
				if ( '' === trim( (string) $in[ $key ] ) || is_email( $email ) ) {
					$out[ $key ] = $email;
				}
			}
		}

		foreach ( array( 'username', 'from_name', 'dkim_selector' ) as $key ) {
			if ( isset( $in[ $key ] ) ) {
				$out[ $key ] = sanitize_text_field( (string) $in[ $key ] );
			}
		}

		if ( isset( $in['suppression_list'] ) ) {
			$out['suppression_list'] = sanitize_textarea_field( (string) $in['suppression_list'] );
		}

		foreach ( array( 'auth', 'log_enabled', 'failure_alert', 'blocking_mode', 'keep_data_on_uninstall' ) as $key ) {
			if ( isset( $in[ $key ] ) ) {
				$out[ $key ] = ! empty( $in[ $key ] ) ? 1 : 0;
			}
		}

		return $out;
	}

	public function ajax_import_config(): void {
		check_ajax_referer( 'dfsmtp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized.' );
		}

		/*
		 * json_decode() parses; it does not sanitize. Everything that comes out
		 * of an imported file is untrusted: only keys this plugin actually owns
		 * are accepted, and each is cleaned for what that setting may contain.
		 * Anything unrecognised is dropped rather than merged, so a hand-edited
		 * export cannot introduce options the plugin does not own.
		 */
		$raw  = sanitize_textarea_field( wp_unslash( $_POST['config'] ?? '' ) );
		$data = json_decode( (string) $raw, true );

		if ( ! is_array( $data ) || empty( $data['_dfsmtp_export'] ) ) {
			wp_send_json_error( __( 'Invalid configuration file. Use a file exported from DadsFam SMTP.', 'dadsfam-email-smtp' ) );
		}

		if ( isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
			$existing = (array) get_option( 'dfsmtp_settings', array() );
			$merged   = array_merge( $existing, self::sanitize_imported_settings( $data['settings'] ) );
			// Passwords are never exported, so always keep the stored ones.
			foreach ( array_keys( $existing ) as $k ) {
				if ( false !== strpos( (string) $k, 'password' ) ) {
					$merged[ $k ] = $existing[ $k ];
				}
			}
			update_option( 'dfsmtp_settings', $merged );
		}

		do_action( 'dfsmtp_import_config', $data );

		DFSMTP_Mailer::instance()->flush_settings_cache();

		wp_send_json_success( __( 'Configuration imported. SMTP passwords are never exported — re-enter them on the Settings page.', 'dadsfam-email-smtp' ) );
	}

	// ── Dashboard widget ─────────────────────────────────────────────────────
	public function register_dashboard_widget(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! DFSMTP_Brain::disabled() ) {
			wp_add_dashboard_widget(
				'dfsmtp_dashboard_widget',
				__( 'DadsFam AI — your email', 'dadsfam-email-smtp' ),
				array( 'DFSMTP_Brain_Admin', 'render_widget' )
			);
			return;
		}
		wp_add_dashboard_widget(
			'dfsmtp_dashboard_widget',
			__( 'DadsFam SMTP — Email Stats', 'dadsfam-email-smtp' ),
			array( $this, 'render_dashboard_widget' )
		);
	}

	public function render_dashboard_widget(): void {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );

		$exists = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = %s AND table_name = %s',
				DB_NAME,
				$table
			)
		);

		$sent  = 0;
		$fail  = 0;
		$today = 0;
		if ( $exists ) {
			$sent  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'sent'" );
			$fail  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'failed'" );
			$today = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE DATE(sent_at) = CURDATE()" );
		}

		$rate       = DFSMTP_Logger::rate( $sent, $fail );
		$settings   = get_option( 'dfsmtp_settings', array() );
		$configured = ! empty( $settings['host'] );
		?>
		<div class="dfsmtp-dash">
			<?php if ( ! $configured ) : ?>
				<p class="dfsmtp-dash-warn">
					<?php esc_html_e( 'SMTP is not configured yet.', 'dadsfam-email-smtp' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=dfsmtp-settings' ) ); ?>"><?php esc_html_e( 'Set it up', 'dadsfam-email-smtp' ); ?></a>
				</p>
			<?php endif; ?>
			<div class="dfsmtp-dash-grid">
				<div class="dfsmtp-dash-stat"><div class="dfsmtp-dash-num"><?php echo esc_html( number_format_i18n( $sent ) ); ?></div><div class="dfsmtp-dash-lbl"><?php esc_html_e( 'Sent', 'dadsfam-email-smtp' ); ?></div></div>
				<div class="dfsmtp-dash-stat"><div class="dfsmtp-dash-num<?php echo $fail > 0 ? ' is-bad' : ''; ?>"><?php echo esc_html( number_format_i18n( $fail ) ); ?></div><div class="dfsmtp-dash-lbl"><?php esc_html_e( 'Failed', 'dadsfam-email-smtp' ); ?></div></div>
				<div class="dfsmtp-dash-stat"><div class="dfsmtp-dash-num"><?php echo esc_html( number_format_i18n( $today ) ); ?></div><div class="dfsmtp-dash-lbl"><?php esc_html_e( 'Today', 'dadsfam-email-smtp' ); ?></div></div>
				<div class="dfsmtp-dash-stat"><div class="dfsmtp-dash-num"><?php echo esc_html( DFSMTP_Logger::rate_text( $sent, $fail ) ); ?></div><div class="dfsmtp-dash-lbl"><?php esc_html_e( 'Success', 'dadsfam-email-smtp' ); ?></div></div>
			</div>
			<div class="dfsmtp-dash-bar"><div class="dfsmtp-dash-fill" style="width:<?php echo esc_attr( $rate ); ?>%;"></div></div>
			<p class="dfsmtp-dash-links">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=dfsmtp-logs' ) ); ?>"><?php esc_html_e( 'View logs', 'dadsfam-email-smtp' ); ?></a> &middot;
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=dfsmtp-analytics' ) ); ?>"><?php esc_html_e( 'Analytics', 'dadsfam-email-smtp' ); ?></a> &middot;
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=dfsmtp-test' ) ); ?>"><?php esc_html_e( 'Send test', 'dadsfam-email-smtp' ); ?></a>
			</p>
		</div>
		<?php
	}

	// ── Shared page chrome ───────────────────────────────────────────────────
	public static function page_header( string $title, string $sub = '' ): void {
		$current = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'dfsmtp-settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_pro  = self::is_pro();

		$pages = array();
		if ( ! DFSMTP_Brain::disabled() ) {
			$pages['dfsmtp-brain'] = __( 'DadsFam AI', 'dadsfam-email-smtp' );
		}
		$pages += array(
			'dfsmtp-settings'  => __( 'Settings', 'dadsfam-email-smtp' ),
			'dfsmtp-logs'      => __( 'Logs', 'dadsfam-email-smtp' ),
			'dfsmtp-analytics' => __( 'Analytics', 'dadsfam-email-smtp' ),
			'dfsmtp-test'      => __( 'Test & Tools', 'dadsfam-email-smtp' ),
			'dfsmtp-addons'    => __( 'Add-ons', 'dadsfam-email-smtp' ),
			'dfsmtp-changelog' => __( 'Changelog', 'dadsfam-email-smtp' ),
		);

		/**
		 * Add-ons insert their own nav pills.
		 *
		 * @param array $pages slug => label
		 */
		$pages = apply_filters( 'dfsmtp_nav_pages', $pages );
		?>
		<div class="dfsmtp-wrap">
			<div class="dfsmtp-header">
				<div>
					<h1><?php echo esc_html( $title ); ?>
						<?php
						if ( $sub ) :
							?>
							<span class="dfsmtp-header-sub">/ <?php echo esc_html( $sub ); ?></span><?php endif; ?>
					</h1>
					<p class="dfsmtp-header-tagline"><?php echo esc_html( get_bloginfo( 'name' ) ); ?> &middot; <?php echo esc_html( home_url() ); ?></p>
				</div>
				<div class="dfsmtp-header-badges">
					<span class="dfsmtp-badge <?php echo $is_pro ? 'dfsmtp-badge-pro' : 'dfsmtp-badge-free'; ?>"><?php echo $is_pro ? 'PRO' : 'CORE'; ?></span>
					<span class="dfsmtp-badge">v<?php echo esc_html( DFSMTP_VERSION ); ?></span>
				</div>
			</div>
			<div class="dfsmtp-nav">
				<?php foreach ( $pages as $slug => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>"
						class="dfsmtp-nav-item<?php echo $current === $slug ? ' dfsmtp-nav-item--active' : ''; ?><?php echo 'dfsmtp-brain' === $slug ? ' dfsmtp-nav-item--ai' : ''; ?>">
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</div>
			<div class="dfsmtp-body">
			<div id="dfsmtp-notice-area"></div>
		<?php
	}

	public static function page_footer(): void {
		?>
			</div>
			<div class="dfsmtp-footer">
				<strong>DadsFam SMTP</strong> v<?php echo esc_html( DFSMTP_VERSION ); ?>
				&middot; <a href="https://www.dadsfam.co.za" target="_blank" rel="noopener noreferrer">dadsfam.co.za</a>
				&middot; <a href="mailto:support@dadsfam.co.za">support@dadsfam.co.za</a>
			</div>
		</div>
		<?php
	}

	// ── Page renderers ───────────────────────────────────────────────────────
	private function render_page( string $file ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'dadsfam-email-smtp' ) );
		}
		require DFSMTP_DIR . 'includes/admin/pages/' . $file;
	}

	public function render_settings(): void {
		$this->render_page( 'page-settings.php' );
	}
	public function render_logs(): void {
		$this->render_page( 'page-logs.php' );
	}
	public function render_analytics(): void {
		$this->render_page( 'page-analytics.php' );
	}
	public function render_test(): void {
		$this->render_page( 'page-test.php' );
	}
	public function render_addons(): void {
		$this->render_page( 'page-addons.php' );
	}
	public function render_changelog(): void {
		$this->render_page( 'page-changelog.php' );
	}
}
