<?php
/**
 * Admin screen under Tools, plus notices and the reset / open connection actions.
 *
 * @package EmailSendCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screen under Tools, notices and the reset / open-window actions.
 */
final class EmailSendCheck_Admin {

	const SLUG = 'mxora-email-send-check';

	/**
	 * Hook suffix of the Tools screen, so its assets load only there.
	 *
	 * @var string
	 */
	private static $hook_suffix = '';

	/**
	 * Hooks the admin screen, actions, notices and plugin links.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_post_emailsendcheck_reset', array( __CLASS__, 'handle_reset' ) );
		add_action( 'admin_post_emailsendcheck_open_pairing', array( __CLASS__, 'handle_open_pairing' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( EMAILSENDCHECK_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * URL of the Tools > Email Send Check screen.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	public static function page_url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'tools.php' ) );
	}

	/**
	 * Adds the screen under Tools.
	 */
	public static function menu() {
		$hook_suffix = add_management_page(
			__( 'MXora Email Send Check', 'mxora-email-send-check' ),
			__( 'Email Send Check', 'mxora-email-send-check' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);

		self::$hook_suffix = is_string( $hook_suffix ) ? $hook_suffix : '';
	}

	/**
	 * Loads the screen's script and stylesheet, on that screen only.
	 *
	 * @param string $hook_suffix Hook suffix of the current admin screen.
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( '' === self::$hook_suffix || $hook_suffix !== self::$hook_suffix ) {
			return;
		}
		wp_enqueue_style( 'emailsendcheck-admin', plugins_url( 'assets/admin.css', EMAILSENDCHECK_FILE ), array(), EMAILSENDCHECK_VERSION );
		wp_enqueue_script( 'emailsendcheck-admin', plugins_url( 'assets/admin.js', EMAILSENDCHECK_FILE ), array(), EMAILSENDCHECK_VERSION, true );
	}

	/**
	 * Adds a Status link on the Plugins screen.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Status', 'mxora-email-send-check' ) . '</a>' );
		return $links;
	}

	/* ---------- Actions ---------- */

	/**
	 * Handles the Reset connection button.
	 */
	public static function handle_reset() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'mxora-email-send-check' ), 403 );
		}
		check_admin_referer( 'emailsendcheck_reset' );
		EmailSendCheck_State::reset();
		EmailSendCheck_State::log( 'admin', 'reset', 'Connection reset by ' . wp_get_current_user()->user_login . '.' );
		wp_safe_redirect( self::page_url( array( 'emailsendcheck_msg' => 'reset' ) ) );
		exit;
	}

	/**
	 * Handles the Open connection window button.
	 */
	public static function handle_open_pairing() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'mxora-email-send-check' ), 403 );
		}
		check_admin_referer( 'emailsendcheck_open_pairing' );
		if ( ! EmailSendCheck_State::get_binding() ) {
			EmailSendCheck_State::open_pairing();
			EmailSendCheck_State::log( 'admin', 'window_opened', 'Connection window opened by ' . wp_get_current_user()->user_login . '.' );
		}
		wp_safe_redirect( self::page_url( array( 'emailsendcheck_msg' => 'pairing' ) ) );
		exit;
	}

	/* ---------- Notices ---------- */

	/**
	 * Shows setup notices on the Plugins screen.
	 */
	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// Plugins page only: that's where the installer is right after activation,
		// and it keeps notices out of sight of clients on the main Dashboard.
		$screen = get_current_screen();
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}

		if ( ! EmailSendCheck_Config::is_configured() ) {
			printf(
				'<div class="notice notice-error"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'MXora Email Send Check is not configured and cannot receive webhooks.', 'mxora-email-send-check' ),
				esc_url( self::page_url() ),
				esc_html__( 'Details', 'mxora-email-send-check' )
			);
			return;
		}

		if ( ! EmailSendCheck_State::get_binding() && EmailSendCheck_State::pairing_open() ) {
			printf(
				'<div class="notice notice-info"><p>%s <a href="%s">%s</a></p></div>',
				esc_html(
					sprintf(
						/* translators: 1: service name, 2: time remaining */
						__( 'MXora Email Send Check is ready to connect. Add this site in your %1$s dashboard within %2$s.', 'mxora-email-send-check' ),
						EmailSendCheck_Config::SERVICE_NAME,
						human_time_diff( time(), EmailSendCheck_State::pairing_closes_at() )
					)
				),
				esc_url( self::page_url() ),
				esc_html__( 'Status', 'mxora-email-send-check' )
			);
		}
	}

	/* ---------- Page ---------- */

	/**
	 * Formats a timestamp in the site's date and time format.
	 *
	 * @param int $ts Unix timestamp, or 0.
	 * @return string
	 */
	private static function fmt_time( $ts ) {
		return $ts ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts ) : '—';
	}

	/**
	 * Renders the Tools > Email Send Check screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$binding = EmailSendCheck_State::get_binding();
		$msg     = isset( $_GET['emailsendcheck_msg'] ) ? sanitize_key( wp_unslash( $_GET['emailsendcheck_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'MXora Email Send Check', 'mxora-email-send-check' ); ?></h1>

			<?php if ( 'reset' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Connection reset. The site can now be connected again.', 'mxora-email-send-check' ); ?></p></div>
			<?php elseif ( 'pairing' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Connection window opened.', 'mxora-email-send-check' ); ?></p></div>
			<?php endif; ?>

			<?php self::render_config_warnings(); ?>

			<h2><?php esc_html_e( 'Connection', 'mxora-email-send-check' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php if ( $binding ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Status', 'mxora-email-send-check' ); ?></th>
						<td><strong class="emailsendcheck-status-connected"><?php esc_html_e( 'Connected', 'mxora-email-send-check' ); ?></strong></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Connected to', 'mxora-email-send-check' ); ?></th>
						<td><?php echo esc_html( EmailSendCheck_Config::SERVICE_NAME ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Site ID', 'mxora-email-send-check' ); ?></th>
						<td><code><?php echo esc_html( $binding['site_id'] ); ?></code></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Connected since', 'mxora-email-send-check' ); ?></th>
						<td><?php echo esc_html( self::fmt_time( (int) $binding['connected_at'] ) ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Last test email', 'mxora-email-send-check' ); ?></th>
						<td><?php echo esc_html( self::fmt_time( EmailSendCheck_State::last_test() ) ); ?></td>
					</tr>
				<?php elseif ( EmailSendCheck_State::pairing_open() ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Status', 'mxora-email-send-check' ); ?></th>
						<td>
							<strong class="emailsendcheck-status-waiting"><?php esc_html_e( 'Waiting to connect', 'mxora-email-send-check' ); ?></strong>
							<p class="description">
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: service name, 2: time remaining */
										__( 'Add this site in your %1$s dashboard. The connection window closes in %2$s.', 'mxora-email-send-check' ),
										EmailSendCheck_Config::SERVICE_NAME,
										human_time_diff( time(), EmailSendCheck_State::pairing_closes_at() )
									)
								);
								?>
							</p>
						</td>
					</tr>
				<?php else : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Status', 'mxora-email-send-check' ); ?></th>
						<td>
							<strong class="emailsendcheck-status-closed"><?php esc_html_e( 'Not connected — connection window closed', 'mxora-email-send-check' ); ?></strong>
							<?php if ( EmailSendCheck_State::unbound_at() ) : ?>
								<p class="description">
									<?php
									echo esc_html(
										sprintf(
											/* translators: 1: date and time, 2: service name */
											__( 'Disconnected on %1$s: the site was removed from its %2$s account.', 'mxora-email-send-check' ),
											self::fmt_time( EmailSendCheck_State::unbound_at() ),
											EmailSendCheck_Config::SERVICE_NAME
										)
									);
									?>
								</p>
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'Open the connection window, then add this site in the Email Send Check dashboard.', 'mxora-email-send-check' ); ?></p>
						</td>
					</tr>
				<?php endif; ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Webhook URL', 'mxora-email-send-check' ); ?></th>
					<td><input type="text" class="large-text code emailsendcheck-select-on-click" readonly value="<?php echo esc_attr( EmailSendCheck_Webhook::url() ); ?>" /></td>
				</tr>
			</table>

			<?php if ( $binding ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
					data-emailsendcheck-confirm="<?php echo esc_attr__( 'Disconnect this site from Email Send Check? Tests will stop until the site is connected again.', 'mxora-email-send-check' ); ?>">
					<input type="hidden" name="action" value="emailsendcheck_reset" />
					<?php wp_nonce_field( 'emailsendcheck_reset' ); ?>
					<?php submit_button( __( 'Reset connection', 'mxora-email-send-check' ), 'secondary', 'submit', false ); ?>
					<p class="description"><?php esc_html_e( 'Use this if the site moved to a different EmailSendCheck.com account or was connected by mistake. It opens a new connection window.', 'mxora-email-send-check' ); ?></p>
				</form>
			<?php elseif ( ! EmailSendCheck_State::pairing_open() ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="emailsendcheck_open_pairing" />
					<?php wp_nonce_field( 'emailsendcheck_open_pairing' ); ?>
					<?php submit_button( __( 'Open connection window', 'mxora-email-send-check' ), 'primary', 'submit', false ); ?>
				</form>
			<?php endif; ?>

			<h2 class="emailsendcheck-section"><?php esc_html_e( 'Recent activity', 'mxora-email-send-check' ); ?></h2>
			<?php self::render_log(); ?>
		</div>
		<?php
	}

	/**
	 * Lists configuration problems that stop webhooks being received.
	 */
	private static function render_config_warnings() {
		$problems = array();
		if ( ! EmailSendCheck_Config::crypto_available() ) {
			$problems[] = __( 'Signature verification (sodium) is not available on this server.', 'mxora-email-send-check' );
		}
		if ( empty( EmailSendCheck_Config::public_keys() ) ) {
			$problems[] = __( 'No service public key is configured.', 'mxora-email-send-check' );
		}
		if ( empty( EmailSendCheck_Config::recipient_domains() ) ) {
			$problems[] = __( 'No allowed recipient domains are configured.', 'mxora-email-send-check' );
		}
		if ( ! $problems ) {
			return;
		}
		echo '<div class="notice notice-error inline"><p><strong>' . esc_html__( 'The connector cannot receive webhooks:', 'mxora-email-send-check' ) . '</strong></p><ul class="emailsendcheck-problems">';
		foreach ( $problems as $p ) {
			echo '<li>' . esc_html( $p ) . '</li>';
		}
		echo '</ul></div>';
	}

	/**
	 * Shortens test IDs shown in log text. Enough is left to match an entry to a test.
	 *
	 * @param string $text Log text.
	 * @return string
	 */
	private static function mask_test_ids( $text ) {
		return preg_replace_callback(
			'/\bsend_([a-z0-9]{4})[a-z0-9]{3,}([a-z0-9]{3})\b/i',
			function ( $m ) {
				return 'send_' . $m[1] . '…' . $m[2];
			},
			(string) $text
		);
	}

	/**
	 * Renders the recent activity table.
	 */
	private static function render_log() {
		$log = EmailSendCheck_State::get_log();
		if ( ! $log ) {
			echo '<p>' . esc_html__( 'No activity yet.', 'mxora-email-send-check' ) . '</p>';
			return;
		}
		?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Time', 'mxora-email-send-check' ); ?></th>
					<th><?php esc_html_e( 'Type', 'mxora-email-send-check' ); ?></th>
					<th><?php esc_html_e( 'Result', 'mxora-email-send-check' ); ?></th>
					<th><?php esc_html_e( 'Detail', 'mxora-email-send-check' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $log as $row ) : ?>
					<tr>
						<td><?php echo esc_html( self::fmt_time( (int) $row['time'] ) ); ?></td>
						<td><?php echo esc_html( $row['type'] ); ?></td>
						<td><code><?php echo esc_html( $row['result'] ); ?></code></td>
						<td><?php echo esc_html( self::mask_test_ids( $row['detail'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
