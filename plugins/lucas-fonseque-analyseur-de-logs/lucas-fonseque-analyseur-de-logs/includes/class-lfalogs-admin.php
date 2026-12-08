<?php
/**
 * Admin page (Tools > Analyseur de logs): connect, state of the sending, a small summary, disconnect.
 * The page only reads what is stored in the options: it never calls the dashboard when it is displayed.
 *
 * @package AnalyseurDeLogs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens.
 */
class LFALOGS_Admin {

	/**
	 * Menu entries under Tools: the dashboard (or the connection page), and the settings of the plugin.
	 */
	public static function menu() {
		add_management_page(
			__( 'Analyseur de logs', 'lucas-fonseque-analyseur-de-logs' ),
			__( 'Analyseur de logs', 'lucas-fonseque-analyseur-de-logs' ),
			'manage_options',
			LFALOGS_Plugin::PAGE,
			array( __CLASS__, 'render' )
		);
		add_management_page(
			__( 'Analyseur de logs settings', 'lucas-fonseque-analyseur-de-logs' ),
			__( 'Analyseur de logs settings', 'lucas-fonseque-analyseur-de-logs' ),
			'manage_options',
			LFALOGS_Plugin::PAGE_SETTINGS,
			array( __CLASS__, 'render_settings' )
		);
	}

	/**
	 * Styles and script of the plugin pages, loaded on these pages only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function assets( $hook_suffix ) {
		if ( 'tools_page_' . LFALOGS_Plugin::PAGE !== $hook_suffix && 'tools_page_' . LFALOGS_Plugin::PAGE_SETTINGS !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style( 'lfalogs-admin', plugins_url( 'assets/admin.css', LFALOGS_FILE ), array(), LFALOGS_VERSION );
		wp_enqueue_script( 'lfalogs-admin', plugins_url( 'assets/admin.js', LFALOGS_FILE ), array(), LFALOGS_VERSION, true );
	}

	/**
	 * A "Settings" link in the plugin list.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( LFALOGS_Plugin::page_url() ) . '">' . esc_html__( 'Open', 'lucas-fonseque-analyseur-de-logs' ) . '</a>',
			'<a href="' . esc_url( LFALOGS_Plugin::settings_url() ) . '">' . esc_html__( 'Settings', 'lucas-fonseque-analyseur-de-logs' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Small form posting to admin-post.php.
	 *
	 * @param string $action  Action name (lfalogs_ is added).
	 * @param string $label   Button text.
	 * @param string $classes Button classes.
	 * @param string $confirm Optional confirmation text (browser dialog).
	 */
	private static function button( $action, $label, $classes = 'button', $confirm = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="lfalogs-inline">';
		echo '<input type="hidden" name="action" value="lfalogs_' . esc_attr( $action ) . '">';
		wp_nonce_field( 'lfalogs_' . $action );
		echo '<button type="submit" class="' . esc_attr( $classes ) . '"';
		if ( '' !== $confirm ) {
			echo ' data-lfalogs-confirm="' . esc_attr( $confirm ) . '"';
		}
		echo '>' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * "Time ago" text.
	 *
	 * @param int $ts Timestamp.
	 * @return string
	 */
	private static function ago( $ts ) {
		/* translators: %s: time span such as "5 minutes". */
		return sprintf( __( '%s ago', 'lucas-fonseque-analyseur-de-logs' ), human_time_diff( (int) $ts, time() ) );
	}

	/**
	 * Message left by the last action, shown once.
	 */
	private static function flash() {
		$notice = get_user_meta( get_current_user_id(), 'lfalogs_notice', true );
		if ( $notice ) {
			delete_user_meta( get_current_user_id(), 'lfalogs_notice' );
		}
		if ( is_array( $notice ) && ! empty( $notice['text'] ) ) {
			$type = in_array( $notice['type'], array( 'success', 'error', 'warning', 'info' ), true ) ? $notice['type'] : 'info';
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $notice['text'] ) . '</p></div>';
		}
	}

	/**
	 * Main page: state of the connection and a few figures once the site is connected, otherwise the connection page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'lucas-fonseque-analyseur-de-logs' ), 403 );
		}
		$conn = LFALOGS_Plugin::connection();
		if ( ! $conn ) {
			self::render_settings();
			return;
		}
		echo '<div class="wrap lfalogs"><h1>' . esc_html__( 'Lucas Fonseque Analyseur de logs', 'lucas-fonseque-analyseur-de-logs' ) . '</h1>';
		self::flash();
		self::connected_box( $conn, false );
		self::summary_box();
		echo '</div>';
	}

	/**
	 * Settings page: connection, state of the sending, logs, and the small summary.
	 */
	public static function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'lucas-fonseque-analyseur-de-logs' ), 403 );
		}
		$conn = LFALOGS_Plugin::connection();
		echo '<div class="wrap lfalogs"><h1>' . esc_html__( 'Lucas Fonseque Analyseur de logs', 'lucas-fonseque-analyseur-de-logs' ) . '</h1>';
		self::flash();
		if ( $conn ) {
			self::connected_box( $conn, true );
			self::logs_box();
			self::log_box();
		} else {
			self::connect_box();
			self::logs_box();
		}
		self::service_box();
		echo '</div>';
	}

	/**
	 * Consent line: a required checkbox with the links to the terms and the privacy policy.
	 *
	 * @param string $id Id of the checkbox.
	 */
	private static function consent_field( $id ) {
		echo '<p><label for="' . esc_attr( $id ) . '"><input type="checkbox" name="lfalogs_consent" id="' . esc_attr( $id ) . '" value="1" required> ';
		echo wp_kses_post(
			sprintf(
				/* translators: 1: link to the terms of use, 2: link to the privacy policy. */
				__( 'I agree to send the access logs of this site to the Analyseur de logs service and I accept its %1$s and its %2$s.', 'lucas-fonseque-analyseur-de-logs' ),
				'<a href="' . esc_url( LFALOGS_TERMS_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'terms of use', 'lucas-fonseque-analyseur-de-logs' ) . '</a>',
				'<a href="' . esc_url( LFALOGS_PRIVACY_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'privacy policy', 'lucas-fonseque-analyseur-de-logs' ) . '</a>'
			)
		);
		echo '</label></p>';
	}

	/**
	 * Not connected: what will be sent, the consent checkbox and one button.
	 */
	private static function connect_box() {
		echo '<div class="lfalogs-card"><h2>' . esc_html__( 'Connect this site', 'lucas-fonseque-analyseur-de-logs' ) . '</h2>';
		echo '<p>' . esc_html__( 'This plugin reads the access logs of your hosting account and sends them to your Analyseur de logs dashboard, which counts the real visitors and shows how search engines and AI crawlers read your site. Nothing is sent until you tick the box below and click the button.', 'lucas-fonseque-analyseur-de-logs' ) . '</p>';
		echo '<p>' . esc_html__( 'What is sent: the lines of this site\'s access log (page addresses, dates, status codes, browser names, referrers and visitor IP addresses). No WordPress content, no user accounts, no database.', 'lucas-fonseque-analyseur-de-logs' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="lfalogs_connect">';
		wp_nonce_field( 'lfalogs_connect' );
		self::consent_field( 'lfalogs_consent_connect' );
		echo '<p><button type="submit" class="button button-primary button-hero">' . esc_html__( 'Connect this site', 'lucas-fonseque-analyseur-de-logs' ) . '</button></p></form>';
		echo '<details class="lfalogs-details"><summary>' . esc_html__( 'The button does not work? Connect with a key', 'lucas-fonseque-analyseur-de-logs' ) . '</summary>';
		echo '<p>' . esc_html__( 'In your dashboard, open the "Connect a site" page, create a key for this site and paste it here.', 'lucas-fonseque-analyseur-de-logs' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="lfalogs_manual_key">';
		wp_nonce_field( 'lfalogs_manual_key' );
		echo '<p><input type="text" name="lfalogs_key" class="regular-text code" autocomplete="off" spellcheck="false" aria-label="' . esc_attr__( 'Key', 'lucas-fonseque-analyseur-de-logs' ) . '"></p>';
		self::consent_field( 'lfalogs_consent_key' );
		echo '<p><button type="submit" class="button">' . esc_html__( 'Connect with this key', 'lucas-fonseque-analyseur-de-logs' ) . '</button></p></form></details>';
		echo '</div>';
	}

	/**
	 * Connected: state of the sending and the buttons.
	 *
	 * @param array $conn        Connection.
	 * @param bool  $on_settings True on the settings page, false on the summary page.
	 */
	private static function connected_box( $conn, $on_settings ) {
		$state = get_option( 'lfalogs_state' );
		$state = is_array( $state ) ? $state : array();
		echo '<div class="lfalogs-card"><h2>' . esc_html__( 'Connected', 'lucas-fonseque-analyseur-de-logs' ) . '</h2>';
		/* translators: %s: site identifier in the dashboard. */
		echo '<p>' . esc_html( sprintf( __( 'This site sends its logs to your dashboard (site: %s). A send runs every hour.', 'lucas-fonseque-analyseur-de-logs' ), $conn['site'] ) ) . '</p>';
		$last = isset( $state['last_ok'] ) ? (int) $state['last_ok'] : 0;
		if ( $last ) {
			/* translators: %s: time span such as "5 minutes ago". */
			echo '<p><span class="lfalogs-dot lfalogs-ok"></span> ' . esc_html( sprintf( __( 'Last successful send: %s.', 'lucas-fonseque-analyseur-de-logs' ), self::ago( $last ) ) ) . '</p>';
		} else {
			echo '<p><span class="lfalogs-dot"></span> ' . esc_html__( 'Nothing has been sent yet. The first send runs within a few minutes, or click "Send now".', 'lucas-fonseque-analyseur-de-logs' ) . '</p>';
		}
		if ( ! empty( $state['lines'] ) ) {
			/* translators: %s: number of log lines. */
			echo '<p>' . esc_html( sprintf( __( 'Log lines sent so far: %s.', 'lucas-fonseque-analyseur-de-logs' ), number_format_i18n( (int) $state['lines'] ) ) ) . '</p>';
		}
		if ( $last && time() - $last > 3 * HOUR_IN_SECONDS ) {
			echo '<p class="lfalogs-warn">' . esc_html__( 'No send for more than three hours. WordPress runs its scheduled tasks when the site is visited: on a quiet or cached site, ask your host to call wp-cron.php every 15 minutes, or click "Send now".', 'lucas-fonseque-analyseur-de-logs' ) . '</p>';
		}
		if ( ! empty( $state['problem'] ) ) {
			$messages = array(
				'dashboard'  => __( 'The last send failed: see the log of the last sends below.', 'lucas-fonseque-analyseur-de-logs' ),
				'basedir'    => __( 'The host does not let WordPress read the server logs: see below.', 'lucas-fonseque-analyseur-de-logs' ),
				'unreadable' => __( 'The server logs cannot be read: see below.', 'lucas-fonseque-analyseur-de-logs' ),
				'nofile'     => __( 'The log file of this site was not found: see below.', 'lucas-fonseque-analyseur-de-logs' ),
				'nodir'      => __( 'The access-logs folder was not found: see below.', 'lucas-fonseque-analyseur-de-logs' ),
			);
			if ( isset( $messages[ $state['problem'] ] ) ) {
				echo '<p class="lfalogs-warn">' . esc_html( $messages[ $state['problem'] ] ) . '</p>';
			}
		}
		echo '<p class="lfalogs-actions">';
		echo '<a class="button button-primary" href="' . esc_url( LFALOGS_Api::url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open my dashboard', 'lucas-fonseque-analyseur-de-logs' ) . '</a> ';
		if ( $on_settings ) {
			echo '<a class="button" href="' . esc_url( LFALOGS_Plugin::page_url() ) . '">' . esc_html__( 'Back to the summary', 'lucas-fonseque-analyseur-de-logs' ) . '</a> ';
		} else {
			echo '<a class="button" href="' . esc_url( LFALOGS_Plugin::settings_url() ) . '">' . esc_html__( 'Settings', 'lucas-fonseque-analyseur-de-logs' ) . '</a> ';
		}
		self::button( 'run', __( 'Send now', 'lucas-fonseque-analyseur-de-logs' ) );
		echo ' ';
		self::button( 'disconnect', __( 'Disconnect', 'lucas-fonseque-analyseur-de-logs' ), 'button button-link-delete', __( 'Disconnect this site? Nothing will be sent any more. Its figures stay in your dashboard account.', 'lucas-fonseque-analyseur-de-logs' ) );
		echo '</p></div>';
	}

	/**
	 * A few figures over seven days, as stored by the last refresh.
	 */
	private static function summary_box() {
		$sum = get_option( 'lfalogs_summary' );
		echo '<div class="lfalogs-card"><h2>' . esc_html__( 'Last 7 days', 'lucas-fonseque-analyseur-de-logs' ) . '</h2>';
		$data = is_array( $sum ) && isset( $sum['data']['periods']['7'] ) ? $sum['data']['periods']['7'] : null;
		if ( is_array( $sum ) && ! empty( $sum['error'] ) ) {
			echo '<p class="lfalogs-warn">' . esc_html( (string) $sum['error'] ) . '</p>';
		}
		if ( ! $data ) {
			echo '<p>' . esc_html__( 'No figures yet. They appear once the dashboard has read the first logs (within a few hours).', 'lucas-fonseque-analyseur-de-logs' ) . '</p>';
		} else {
			$num   = function ( $v ) {
				return number_format_i18n( (int) $v );
			};
			$items = array(
				__( 'Visitors', 'lucas-fonseque-analyseur-de-logs' )                => $num( $data['visitors'] ?? 0 ),
				__( 'Visits', 'lucas-fonseque-analyseur-de-logs' )                  => $num( $data['visits'] ?? 0 ),
				__( 'Pages viewed', 'lucas-fonseque-analyseur-de-logs' )            => $num( $data['pages'] ?? 0 ),
				__( 'Pages read by AI crawlers', 'lucas-fonseque-analyseur-de-logs' ) => $num( $data['ai']['pages'] ?? 0 ),
				__( 'Visits on missing pages (404)', 'lucas-fonseque-analyseur-de-logs' ) => $num( $data['e404']['count'] ?? 0 ),
			);
			echo '<ul class="lfalogs-figures">';
			foreach ( $items as $label => $value ) {
				echo '<li><strong>' . esc_html( $value ) . '</strong><span>' . esc_html( $label ) . '</span></li>';
			}
			echo '</ul>';
			if ( ! empty( $data['from'] ) && ! empty( $data['to'] ) ) {
				/* translators: 1: first day, 2: last day. */
				echo '<p class="description">' . esc_html( sprintf( __( 'From %1$s to %2$s.', 'lucas-fonseque-analyseur-de-logs' ), (string) $data['from'], (string) $data['to'] ) ) . ' ';
				if ( ! empty( $sum['at'] ) ) {
					/* translators: %s: time span such as "5 minutes ago". */
					echo esc_html( sprintf( __( 'Updated %s.', 'lucas-fonseque-analyseur-de-logs' ), self::ago( (int) $sum['at'] ) ) );
				}
				echo '</p>';
			}
		}
		echo '<p>';
		self::button( 'refresh', __( 'Refresh', 'lucas-fonseque-analyseur-de-logs' ) );
		echo '</p></div>';
	}

	/**
	 * Where the logs are, and the fallback when WordPress cannot read them.
	 */
	private static function logs_box() {
		$det = LFALOGS_Logs::detect();
		echo '<div class="lfalogs-card"><h2>' . esc_html__( 'Server logs', 'lucas-fonseque-analyseur-de-logs' ) . '</h2>';
		if ( 'ok' === $det['status'] ) {
			/* translators: 1: file name, 2: size. */
			echo '<p><span class="lfalogs-dot lfalogs-ok"></span> ' . esc_html( sprintf( __( 'Log found: %1$s (%2$s).', 'lucas-fonseque-analyseur-de-logs' ), basename( $det['live'] ), size_format( $det['live_size'] ) ) ) . '</p>';
		} else {
			$messages = array(
				'basedir'    => __( 'The host limits the folders PHP can read (open_basedir), and the logs are outside of them. WordPress cannot read the logs.', 'lucas-fonseque-analyseur-de-logs' ),
				'unreadable' => __( 'The logs folder exists but PHP is not allowed to read it.', 'lucas-fonseque-analyseur-de-logs' ),
				'nofile'     => __( 'The logs folder was found, but no log file matches this site. Pick the right file below.', 'lucas-fonseque-analyseur-de-logs' ),
				'nodir'      => __( 'No access-logs folder was found automatically. Enter the folder of your hosting account below, or ask your host where the server logs are. Developers can also define LFALOGS_LOG_HOME in wp-config.php or use the lfalogs_log_home filter.', 'lucas-fonseque-analyseur-de-logs' ),
			);
			echo '<p><span class="lfalogs-dot lfalogs-ko"></span> ' . esc_html( $messages[ $det['status'] ] ?? '' ) . '</p>';
		}
		$source = '';
		$set    = LFALOGS_Logs::configured_home( $source );
		if ( 'constant' === $source || 'filter' === $source ) {
			/* translators: %s: folder path. */
			echo '<p>' . esc_html( sprintf( __( 'Folder set by LFALOGS_LOG_HOME in wp-config.php or by the lfalogs_log_home filter: %s', 'lucas-fonseque-analyseur-de-logs' ), $set ) ) . '</p>';
		} elseif ( 'ok' !== $det['status'] || 'setting' === $source ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="lfalogs_loghome">';
			wp_nonce_field( 'lfalogs_loghome' );
			echo '<p><label for="lfalogs_loghome">' . esc_html__( 'Hosting account folder', 'lucas-fonseque-analyseur-de-logs' ) . '</label> ';
			echo '<input type="text" class="regular-text" name="lfalogs_loghome" id="lfalogs_loghome" value="' . esc_attr( $set ) . '"> <button type="submit" class="button">' . esc_html__( 'Save', 'lucas-fonseque-analyseur-de-logs' ) . '</button></p>';
			echo '<p class="description">' . esc_html__( 'Full path of the folder that contains the access-logs folder. Leave empty to find it automatically.', 'lucas-fonseque-analyseur-de-logs' ) . '</p></form>';
		}
		if ( 'nofile' === $det['status'] || get_option( 'lfalogs_logname' ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="lfalogs_logname">';
			wp_nonce_field( 'lfalogs_logname' );
			echo '<p><label for="lfalogs_logname">' . esc_html__( 'Log file of this site', 'lucas-fonseque-analyseur-de-logs' ) . '</label> ';
			echo '<select name="lfalogs_logname" id="lfalogs_logname"><option value="">' . esc_html__( 'Find it automatically', 'lucas-fonseque-analyseur-de-logs' ) . '</option>';
			$current = (string) get_option( 'lfalogs_logname', '' );
			foreach ( $det['candidates'] as $name ) {
				echo '<option value="' . esc_attr( $name ) . '"' . selected( $current, $name, false ) . '>' . esc_html( $name ) . '</option>';
			}
			echo '</select> <button type="submit" class="button">' . esc_html__( 'Save', 'lucas-fonseque-analyseur-de-logs' ) . '</button></p></form>';
		}
		echo '</div>';
	}

	/**
	 * Last sends.
	 */
	private static function log_box() {
		$log = get_option( 'lfalogs_log' );
		if ( ! is_array( $log ) || ! $log ) {
			return;
		}
		echo '<div class="lfalogs-card"><h2>' . esc_html__( 'Last sends', 'lucas-fonseque-analyseur-de-logs' ) . '</h2><table class="widefat striped"><tbody>';
		foreach ( $log as $line ) {
			if ( empty( $line['t'] ) || ! isset( $line['m'] ) ) {
				continue;
			}
			echo '<tr><td class="lfalogs-when">' . esc_html( wp_date( 'Y-m-d H:i', (int) $line['t'] ) ) . '</td>';
			echo '<td class="lfalogs-level lfalogs-' . esc_attr( 'error' === $line['l'] ? 'ko' : 'ok' ) . '">' . esc_html( (string) $line['l'] ) . '</td>';
			echo '<td>' . esc_html( (string) $line['m'] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * The external service, said plainly (WordPress.org guideline: a plugin that depends on a service must say so).
	 */
	private static function service_box() {
		echo '<div class="lfalogs-card lfalogs-service"><h2>' . esc_html__( 'About the service', 'lucas-fonseque-analyseur-de-logs' ) . '</h2><p>';
		echo wp_kses_post(
			sprintf(
				/* translators: 1: link to the service, 2: link to the terms, 3: link to the privacy policy. */
				__( 'This plugin is a free connector for the %1$s service operated by Lucas Fonseque. It does nothing without an account on that service. Terms of use: %2$s. Privacy policy: %3$s.', 'lucas-fonseque-analyseur-de-logs' ),
				'<a href="' . esc_url( LFALOGS_SERVICE_URL ) . '" target="_blank" rel="noopener noreferrer">Analyseur de logs</a>',
				'<a href="' . esc_url( LFALOGS_TERMS_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'terms', 'lucas-fonseque-analyseur-de-logs' ) . '</a>',
				'<a href="' . esc_url( LFALOGS_PRIVACY_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'privacy policy', 'lucas-fonseque-analyseur-de-logs' ) . '</a>'
			)
		);
		echo '</p></div>';
	}
}
