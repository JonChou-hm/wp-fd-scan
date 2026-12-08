<?php
/**
 * WooCommerce → DisputeGuard settings page.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Admin;

use DisputeGuard\WooCommerce\Config;
use DisputeGuard\WooCommerce\Connect\ConnectController;
use DisputeGuard\WooCommerce\Logger;
use DisputeGuard\WooCommerce\Settings;
use DisputeGuard\WooCommerce\Sync\Backfill;

defined( 'ABSPATH' ) || exit;

/**
 * Connection status, connect/disconnect, data-collection toggles, backfill and error log.
 */
class SettingsPage {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Connect controller.
	 *
	 * @var ConnectController
	 */
	private $connect;

	/**
	 * Backfill.
	 *
	 * @var Backfill
	 */
	private $backfill;

	/**
	 * Logger.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Notices.
	 *
	 * @var Notices
	 */
	private $notices;

	/**
	 * Page hook suffix.
	 *
	 * @var string
	 */
	private $hook_suffix = '';

	/**
	 * Constructor.
	 *
	 * @param Settings          $settings Settings.
	 * @param ConnectController $connect  Connect controller.
	 * @param Backfill          $backfill Backfill.
	 * @param Logger            $logger   Logger.
	 * @param Notices           $notices  Notices.
	 */
	public function __construct( Settings $settings, ConnectController $connect, Backfill $backfill, Logger $logger, Notices $notices ) {
		$this->settings = $settings;
		$this->connect  = $connect;
		$this->backfill = $backfill;
		$this->logger   = $logger;
		$this->notices  = $notices;
	}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_disputeguard_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_disputeguard_backfill_start', array( $this, 'start_backfill' ) );
		add_action( 'admin_post_disputeguard_backfill_cancel', array( $this, 'cancel_backfill' ) );
		add_action( 'admin_post_disputeguard_clear_log', array( $this, 'clear_log' ) );
		add_action( 'admin_post_disputeguard_refresh_status', array( $this, 'refresh_status' ) );
		add_action( 'wp_ajax_disputeguard_backfill_status', array( $this, 'ajax_backfill_status' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( DISPUTEGUARD_WC_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * WooCommerce → DisputeGuard submenu.
	 */
	public function add_menu(): void {
		$this->hook_suffix = (string) add_submenu_page(
			'woocommerce',
			__( 'DisputeGuard', 'disputeguard' ),
			__( 'DisputeGuard', 'disputeguard' ),
			Config::CAPABILITY,
			Config::ADMIN_PAGE_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( Config::settings_url() ), esc_html__( 'Settings', 'disputeguard' ) )
		);
		return $links;
	}

	/**
	 * Assets for the settings page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue( $hook_suffix ): void {
		if ( '' === $this->hook_suffix || $hook_suffix !== $this->hook_suffix ) {
			return;
		}
		wp_enqueue_style( 'disputeguard-admin', DISPUTEGUARD_WC_URL . 'assets/css/admin.css', array(), Config::version() );
		wp_enqueue_script( 'disputeguard-admin', DISPUTEGUARD_WC_URL . 'assets/js/admin.js', array(), Config::version(), true );
		wp_localize_script(
			'disputeguard-admin',
			'disputeguardAdmin',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'disputeguard_backfill_status' ),
				'progress' => $this->backfill->progress(),
				'i18n'     => array(
					'confirmDisconnect' => __( 'Disconnect this store from DisputeGuard? Orders and activity will stop syncing and runtime evidence requests will fail.', 'disputeguard' ),
					/* translators: 1: processed orders, 2: total orders, 3: failed orders. */
					'progress'          => __( '%1$d of %2$d orders synced (%3$d failed)', 'disputeguard' ),
					'completed'         => __( 'Backfill complete.', 'disputeguard' ),
				),
			)
		);
	}

	/**
	 * Render the page.
	 */
	public function render(): void {
		if ( ! current_user_can( Config::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'disputeguard' ) );
		}
		?>
		<div class="wrap disputeguard-wrap">
			<h1><?php esc_html_e( 'DisputeGuard', 'disputeguard' ); ?></h1>
			<p class="description"><?php esc_html_e( 'DisputeGuard fights chargebacks with evidence from your store: orders, checkout signals, logins, downloads, shipments and customer communication.', 'disputeguard' ); ?></p>
			<?php
			$this->render_connection();
			if ( $this->settings->is_connected() ) {
				$this->render_backfill();
			}
			$this->render_toggles();
			$this->render_log();
			$this->render_diagnostics();
			?>
		</div>
		<?php
	}

	/**
	 * Connection card.
	 */
	private function render_connection(): void {
		$connected = $this->settings->is_connected();
		?>
		<div class="disputeguard-card">
			<h2><?php esc_html_e( 'Connection', 'disputeguard' ); ?></h2>
			<?php if ( $connected ) : ?>
				<?php
				$status = $this->connect->status();
				$source = $status['source'];
				?>
				<?php if ( $status['ok'] ) : ?>
					<p><span class="disputeguard-badge is-ok"><?php esc_html_e( 'Connected', 'disputeguard' ); ?></span></p>
				<?php else : ?>
					<p>
						<span class="disputeguard-badge is-error"><?php esc_html_e( 'Connection problem', 'disputeguard' ); ?></span>
						<?php echo esc_html( $status['error'] ); ?>
					</p>
				<?php endif; ?>
				<table class="form-table disputeguard-table" role="presentation">
					<?php if ( ! empty( $source['account']['name'] ) ) : ?>
						<tr><th scope="row"><?php esc_html_e( 'Account', 'disputeguard' ); ?></th><td><?php echo esc_html( (string) $source['account']['name'] ); ?></td></tr>
					<?php endif; ?>
					<?php if ( ! empty( $source['name'] ) ) : ?>
						<tr><th scope="row"><?php esc_html_e( 'Source', 'disputeguard' ); ?></th><td><?php echo esc_html( (string) $source['name'] ); ?> <code><?php echo esc_html( isset( $source['id'] ) ? (string) $source['id'] : '' ); ?></code></td></tr>
					<?php endif; ?>
					<?php if ( ! empty( $source['status'] ) ) : ?>
						<tr><th scope="row"><?php esc_html_e( 'Source status', 'disputeguard' ); ?></th><td><?php echo esc_html( (string) $source['status'] ); ?></td></tr>
					<?php endif; ?>
					<tr><th scope="row"><?php esc_html_e( 'Token', 'disputeguard' ); ?></th><td><code><?php echo esc_html( Settings::mask( $this->settings->token() ) ); ?></code></td></tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Callback URL', 'disputeguard' ); ?></th>
						<td>
							<code><?php echo esc_html( Config::callback_url() ); ?></code>
							<?php if ( $status['ok'] && ( empty( $source['callback_url'] ) || Config::callback_url() !== $source['callback_url'] ) ) : ?>
								<br /><span class="disputeguard-warning"><?php esc_html_e( 'DisputeGuard has a different callback URL on file. Click "Refresh status" to update it.', 'disputeguard' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
					<?php if ( ! empty( $source['last_seen_at'] ) ) : ?>
						<tr><th scope="row"><?php esc_html_e( 'Last seen', 'disputeguard' ); ?></th><td><?php echo esc_html( self::format_date( (string) $source['last_seen_at'] ) ); ?></td></tr>
					<?php endif; ?>
				</table>
				<p class="disputeguard-actions">
					<a class="button button-primary" href="<?php echo esc_url( Config::app_url() . '/disputes' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open DisputeGuard dashboard', 'disputeguard' ); ?></a>
				</p>
				<div class="disputeguard-inline-forms">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="disputeguard_refresh_status" />
						<?php wp_nonce_field( 'disputeguard_refresh_status' ); ?>
						<?php submit_button( __( 'Refresh status', 'disputeguard' ), 'secondary', 'submit', false ); ?>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="disputeguard-disconnect-form">
						<input type="hidden" name="action" value="disputeguard_disconnect" />
						<?php wp_nonce_field( 'disputeguard_disconnect' ); ?>
						<?php submit_button( __( 'Disconnect', 'disputeguard' ), 'delete', 'submit', false ); ?>
					</form>
				</div>
			<?php else : ?>
				<p><?php esc_html_e( 'Connect this store to your DisputeGuard account. You will be asked to sign in (or create an account) and approve the connection.', 'disputeguard' ); ?></p>
				<?php $this->render_consent(); ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="disputeguard_connect" />
					<?php wp_nonce_field( 'disputeguard_connect' ); ?>
					<?php self::render_consent_checkbox( 'disputeguard_consent' ); ?>
					<?php submit_button( __( 'Connect to DisputeGuard', 'disputeguard' ), 'primary', 'submit', false ); ?>
				</form>
				<details class="disputeguard-advanced">
					<summary><?php esc_html_e( 'Advanced: paste API token and signing secret manually', 'disputeguard' ); ?></summary>
					<p class="description"><?php esc_html_e( 'Create a source in the DisputeGuard dashboard (Sources → New source) and paste its credentials here.', 'disputeguard' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="disputeguard_manual_connect" />
						<?php wp_nonce_field( 'disputeguard_manual_connect' ); ?>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="disputeguard_token"><?php esc_html_e( 'Source token', 'disputeguard' ); ?></label></th>
								<td><input type="password" class="regular-text code" id="disputeguard_token" name="disputeguard_token" autocomplete="off" placeholder="dg_live_…" required /></td>
							</tr>
							<tr>
								<th scope="row"><label for="disputeguard_signing_secret"><?php esc_html_e( 'Signing secret', 'disputeguard' ); ?></label></th>
								<td><input type="password" class="regular-text code" id="disputeguard_signing_secret" name="disputeguard_signing_secret" autocomplete="off" placeholder="whsec_…" required /></td>
							</tr>
						</table>
						<?php self::render_consent_checkbox( 'disputeguard_consent_manual' ); ?>
						<?php submit_button( __( 'Save credentials', 'disputeguard' ), 'secondary', 'submit', false ); ?>
					</form>
				</details>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * What DisputeGuard receives, shown before the store connects (wordpress.org guideline 7).
	 */
	private function render_consent(): void {
		$items = array(
			array(
				__( 'Orders:', 'disputeguard' ),
				__( 'number, status, dates, amounts, items, the customer\'s name, email, phone and addresses, payment method and the processor\'s payment IDs (never card numbers), refunds, shipping and subscriptions.', 'disputeguard' ),
			),
			array(
				__( 'Checkout and account activity:', 'disputeguard' ),
				__( 'IP address, browser, language and a device ID cookie at checkout, terms acceptance, logins, downloads and customer-facing order notes. Private order notes are never sent.', 'disputeguard' ),
			),
			array(
				__( 'Evidence for a dispute:', 'disputeguard' ),
				__( 'when a dispute arrives, the disputed order, its timeline, the customer\'s earlier orders, and your refund policy and terms pages.', 'disputeguard' ),
			),
			array(
				__( 'Your store:', 'disputeguard' ),
				__( 'its name and address, the address DisputeGuard sends evidence requests to, and the WooCommerce and plugin versions.', 'disputeguard' ),
			),
		);
		?>
		<div class="disputeguard-consent" id="disputeguard-consent-list">
			<h3><?php esc_html_e( 'What DisputeGuard receives when you connect', 'disputeguard' ); ?></h3>
			<ul>
				<?php foreach ( $items as $item ) : ?>
					<li><strong><?php echo esc_html( $item[0] ); ?></strong> <?php echo esc_html( $item[1] ); ?></li>
				<?php endforeach; ?>
			</ul>
			<p>
				<?php
				printf(
					/* translators: 1: app host, 2: Terms of Service link, 3: Privacy Policy link. */
					esc_html__( 'It goes to %1$s over HTTPS and is used only to fight your disputes, under DisputeGuard\'s %2$s and %3$s.', 'disputeguard' ),
					'<code>' . esc_html( Config::app_host() ) . '</code>',
					'<a href="' . esc_url( 'https://disputeguard.com/terms' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Terms of Service', 'disputeguard' ) . '</a>',
					'<a href="' . esc_url( 'https://disputeguard.com/privacy' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Privacy Policy', 'disputeguard' ) . '</a>'
				);
				?>
			</p>
			<p><?php esc_html_e( 'You can switch off device data, login tracking, order notes and the refund policy under Data collection, and disconnect at any time.', 'disputeguard' ); ?></p>
		</div>
		<?php
	}

	/**
	 * The required consent checkbox for a connect form.
	 *
	 * @param string $id Element id (unique on the page).
	 */
	private static function render_consent_checkbox( string $id ): void {
		?>
		<p class="disputeguard-consent-check">
			<label for="<?php echo esc_attr( $id ); ?>">
				<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="disputeguard_consent" value="1" aria-describedby="disputeguard-consent-list" required />
				<?php esc_html_e( 'I agree to send this store\'s order, customer and activity data to DisputeGuard as described above.', 'disputeguard' ); ?>
			</label>
		</p>
		<?php
	}

	/**
	 * Backfill card.
	 */
	private function render_backfill(): void {
		$progress = $this->backfill->progress();
		$running  = 'running' === $progress['status'];
		?>
		<div class="disputeguard-card" id="disputeguard-backfill" data-status="<?php echo esc_attr( $progress['status'] ); ?>">
			<h2><?php esc_html_e( 'Historical orders', 'disputeguard' ); ?></h2>
			<p><?php echo esc_html( sprintf( /* translators: %d: number of days. */ __( 'Sync orders from the last %d days so disputes on older orders can be matched and fought.', 'disputeguard' ), Backfill::DAYS ) ); ?></p>
			<div class="disputeguard-progress" <?php echo 'idle' === $progress['status'] ? 'hidden' : ''; ?>>
				<progress max="100" value="<?php echo esc_attr( (string) $progress['percent'] ); ?>"></progress>
				<span class="disputeguard-progress-label">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: processed orders, 2: total orders, 3: failed orders. */
							__( '%1$d of %2$d orders synced (%3$d failed)', 'disputeguard' ),
							$progress['processed'],
							$progress['total'],
							$progress['failed']
						)
					);
					?>
				</span>
				<span class="disputeguard-progress-status"><?php echo esc_html( self::backfill_status_label( $progress['status'] ) ); ?></span>
				<?php if ( '' !== $progress['last_error'] && 'completed' !== $progress['status'] ) : ?>
					<br /><span class="disputeguard-warning"><?php echo esc_html( $progress['last_error'] ); ?></span>
				<?php endif; ?>
			</div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php if ( $running ) : ?>
					<input type="hidden" name="action" value="disputeguard_backfill_cancel" />
					<?php wp_nonce_field( 'disputeguard_backfill_cancel' ); ?>
					<?php submit_button( __( 'Cancel backfill', 'disputeguard' ), 'secondary', 'submit', false ); ?>
				<?php else : ?>
					<input type="hidden" name="action" value="disputeguard_backfill_start" />
					<?php wp_nonce_field( 'disputeguard_backfill_start' ); ?>
					<?php submit_button( 'idle' === $progress['status'] ? __( 'Sync last 180 days', 'disputeguard' ) : __( 'Run backfill again', 'disputeguard' ), 'secondary', 'submit', false ); ?>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Data collection toggles.
	 */
	private function render_toggles(): void {
		$toggles = $this->settings->toggles();
		$labels  = array(
			Settings::TOGGLE_DEVICE_DATA    => array(
				__( 'Device data', 'disputeguard' ),
				__( 'Set a first-party device id cookie (dg_device_id) on cart, checkout and account pages, and record IP, browser and language at checkout.', 'disputeguard' ),
			),
			Settings::TOGGLE_LOGIN_TRACKING => array(
				__( 'Login tracking', 'disputeguard' ),
				__( 'Record customer logins (last 25 per customer) as evidence the cardholder used their account.', 'disputeguard' ),
			),
			Settings::TOGGLE_ORDER_NOTES    => array(
				__( 'Include order notes', 'disputeguard' ),
				__( 'Send customer-facing order notes and the customer\'s checkout note as communication evidence. Private notes are never sent.', 'disputeguard' ),
			),
			Settings::TOGGLE_REFUND_POLICY  => array(
				__( 'Refund policy', 'disputeguard' ),
				__( 'Include the text of your Refund and Returns page as refund policy disclosure.', 'disputeguard' ),
			),
		);
		?>
		<div class="disputeguard-card">
			<h2><?php esc_html_e( 'Data collection', 'disputeguard' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="disputeguard_save_settings" />
				<?php wp_nonce_field( 'disputeguard_save_settings' ); ?>
				<fieldset>
					<?php foreach ( $labels as $key => $label ) : ?>
						<p>
							<label for="<?php echo esc_attr( 'disputeguard_' . $key ); ?>">
								<input type="checkbox" id="<?php echo esc_attr( 'disputeguard_' . $key ); ?>" name="<?php echo esc_attr( 'disputeguard_settings[' . $key . ']' ); ?>" value="1" <?php checked( ! empty( $toggles[ $key ] ) ); ?> />
								<strong><?php echo esc_html( $label[0] ); ?></strong>
							</label>
							<br /><span class="description"><?php echo esc_html( $label[1] ); ?></span>
						</p>
					<?php endforeach; ?>
				</fieldset>
				<?php submit_button( __( 'Save settings', 'disputeguard' ), 'primary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Recent sync errors.
	 */
	private function render_log(): void {
		$entries = $this->logger->entries();
		?>
		<div class="disputeguard-card">
			<h2><?php esc_html_e( 'Recent sync errors', 'disputeguard' ); ?></h2>
			<?php if ( empty( $entries ) ) : ?>
				<p><?php esc_html_e( 'No errors. Everything is syncing normally.', 'disputeguard' ); ?></p>
			<?php else : ?>
				<table class="widefat striped disputeguard-log">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Time', 'disputeguard' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Level', 'disputeguard' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Message', 'disputeguard' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( array_slice( $entries, 0, 20 ) as $entry ) : ?>
							<tr>
								<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $entry['time'] ) ); ?></td>
								<td><?php echo esc_html( (string) $entry['level'] ); ?></td>
								<td><?php echo esc_html( (string) $entry['message'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="disputeguard_clear_log" />
					<?php wp_nonce_field( 'disputeguard_clear_log' ); ?>
					<?php submit_button( __( 'Clear log', 'disputeguard' ), 'secondary small', 'submit', false ); ?>
				</form>
			<?php endif; ?>
			<p class="description">
				<?php
				printf(
					/* translators: 1: WooCommerce logs link, 2: Action Scheduler link. */
					esc_html__( 'Full logs are in %1$s (source "disputeguard"); background jobs are in %2$s (group "disputeguard").', 'disputeguard' ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=wc-status&tab=logs' ) ) . '">' . esc_html__( 'WooCommerce → Status → Logs', 'disputeguard' ) . '</a>',
					'<a href="' . esc_url( admin_url( 'admin.php?page=wc-status&tab=action-scheduler&s=disputeguard' ) ) . '">' . esc_html__( 'Scheduled Actions', 'disputeguard' ) . '</a>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Diagnostics.
	 */
	private function render_diagnostics(): void {
		?>
		<div class="disputeguard-card">
			<h2><?php esc_html_e( 'Diagnostics', 'disputeguard' ); ?></h2>
			<table class="form-table disputeguard-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'App URL', 'disputeguard' ); ?></th>
					<td>
						<code><?php echo esc_html( Config::app_url() ); ?></code>
						<?php if ( defined( 'DISPUTEGUARD_APP_URL' ) ) : ?>
							<span class="description"><?php esc_html_e( '(set by the DISPUTEGUARD_APP_URL constant)', 'disputeguard' ); ?></span>
						<?php endif; ?>
					</td>
				</tr>
				<tr><th scope="row"><?php esc_html_e( 'Plugin version', 'disputeguard' ); ?></th><td><?php echo esc_html( Config::version() ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'WooCommerce version', 'disputeguard' ); ?></th><td><?php echo esc_html( defined( 'WC_VERSION' ) ? WC_VERSION : '' ); ?></td></tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Save toggles.
	 */
	public function save_settings(): void {
		$this->guard( 'disputeguard_save_settings' );

		// Each value is sanitized below; only '1' switches a toggle on.
		$raw    = isset( $_POST['disputeguard_settings'] ) && is_array( $_POST['disputeguard_settings'] ) ? wp_unslash( $_POST['disputeguard_settings'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified in guard().
		$values = array();
		foreach ( array_keys( Settings::defaults() ) as $key ) {
			$values[ $key ] = isset( $raw[ $key ] ) && '1' === sanitize_text_field( (string) $raw[ $key ] );
		}
		$this->settings->save_toggles( $values );

		$this->notices->add( 'success', __( 'Settings saved.', 'disputeguard' ) );
		$this->redirect();
	}

	/**
	 * Start a backfill.
	 */
	public function start_backfill(): void {
		$this->guard( 'disputeguard_backfill_start' );

		if ( $this->backfill->start() ) {
			$this->notices->add( 'success', __( 'Backfill started. It runs in the background; you can leave this page.', 'disputeguard' ) );
		} else {
			$this->notices->add( 'error', __( 'The backfill could not be started. Make sure the store is connected and WooCommerce\'s Action Scheduler is running.', 'disputeguard' ) );
		}
		$this->redirect();
	}

	/**
	 * Cancel a backfill.
	 */
	public function cancel_backfill(): void {
		$this->guard( 'disputeguard_backfill_cancel' );
		$this->backfill->cancel();
		$this->notices->add( 'info', __( 'Backfill cancelled.', 'disputeguard' ) );
		$this->redirect();
	}

	/**
	 * Clear the error log.
	 */
	public function clear_log(): void {
		$this->guard( 'disputeguard_clear_log' );
		$this->logger->clear();
		$this->redirect();
	}

	/**
	 * Re-register the source and refresh the cached status.
	 */
	public function refresh_status(): void {
		$this->guard( 'disputeguard_refresh_status' );

		$response = $this->connect->register_source();
		$status   = $this->connect->status( true );
		if ( $response->ok() && $status['ok'] ) {
			$this->notices->add( 'success', __( 'Connection verified and callback URL updated.', 'disputeguard' ) );
		} else {
			/* translators: %s: error. */
			$this->notices->add( 'error', sprintf( __( 'DisputeGuard could not be reached: %s', 'disputeguard' ), $response->ok() ? $status['error'] : $response->summary() ) );
		}
		$this->redirect();
	}

	/**
	 * AJAX: backfill progress.
	 */
	public function ajax_backfill_status(): void {
		check_ajax_referer( 'disputeguard_backfill_status' );
		if ( ! current_user_can( Config::CAPABILITY ) ) {
			wp_send_json_error( null, 403 );
		}
		wp_send_json_success( $this->backfill->progress() );
	}

	/**
	 * Human label for a backfill status.
	 *
	 * @param string $status Status.
	 */
	private static function backfill_status_label( string $status ): string {
		$labels = array(
			'running'   => __( 'Running…', 'disputeguard' ),
			'completed' => __( 'Complete', 'disputeguard' ),
			'failed'    => __( 'Failed', 'disputeguard' ),
			'cancelled' => __( 'Cancelled', 'disputeguard' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : '';
	}

	/**
	 * Localised date for an ISO timestamp.
	 *
	 * @param string $iso ISO-8601.
	 */
	public static function format_date( string $iso ): string {
		$timestamp = strtotime( $iso );
		if ( false === $timestamp ) {
			return $iso;
		}
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	/**
	 * Capability + nonce guard.
	 *
	 * @param string $action Nonce action.
	 */
	private function guard( string $action ): void {
		if ( ! current_user_can( Config::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to manage DisputeGuard.', 'disputeguard' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Back to the settings page.
	 */
	private function redirect(): void {
		wp_safe_redirect( Config::settings_url() );
		exit;
	}
}
