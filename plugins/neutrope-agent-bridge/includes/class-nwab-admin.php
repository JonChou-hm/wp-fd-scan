<?php
/**
 * Settings screen and nonce-protected PRG handlers.
 *
 * @package NeutropeWPAgentBridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manage capability-protected token settings.
 */
final class NWAB_Admin {

	/**
	 * Token persistence service.
	 *
	 * @var NWAB_Token_Store
	 */
	private NWAB_Token_Store $store;
	/**
	 * Private access-log service.
	 *
	 * @var NWAB_Logger
	 */
	private NWAB_Logger $logger;
	/**
	 * Registered settings screen hook suffix.
	 *
	 * @var string
	 */
	private string $screen = '';

	/**
	 * Attach token storage and access logging.
	 *
	 * @param NWAB_Token_Store $store Token persistence service.
	 * @param NWAB_Logger      $logger Private access-log service.
	 */
	public function __construct( NWAB_Token_Store $store, NWAB_Logger $logger ) {
		$this->store  = $store;
		$this->logger = $logger;
	}

	/**
	 * Register settings and token-management hooks.
	 *
	 * @return void No return value.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_nwab_token_action', array( $this, 'handle_post' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
	}

	/**
	 * Add the capability-protected settings page.
	 *
	 * @return void No return value.
	 */
	public function menu(): void {
		$this->screen = (string) add_options_page( __( 'Agent Bridge', 'neutrope-agent-bridge' ), __( 'Agent Bridge', 'neutrope-agent-bridge' ), 'manage_options', 'neutrope-wp-agent-bridge', array( $this, 'render' ) );
	}

	/**
	 * Load display protection and styles only for the plugin settings screen.
	 *
	 * @param string $hook Current admin screen hook suffix.
	 *
	 * @return void No return value.
	 */
	public function assets( string $hook ): void {
		if ( $this->screen === $hook ) {
			wp_enqueue_style( 'nwab_admin', plugins_url( 'assets/admin.css', NWAB_PLUGIN_FILE ), array(), NWAB_VERSION );
			wp_enqueue_script( 'nwab_admin_display', plugins_url( 'assets/admin-display.js', NWAB_PLUGIN_FILE ), array(), NWAB_VERSION, true );
		}
	}

	/**
	 * Prevent storage of the one-time token page.
	 *
	 * @return void No return value.
	 */
	public function no_cache(): void {
		nocache_headers();
		header( 'Cache-Control: no-store, no-cache, must-revalidate, private', true );
		header( 'Referrer-Policy: no-referrer', true );
	}

	/**
	 * Read a scalar POST field after capability and nonce validation.
	 *
	 * @param string $key Field name or namespaced counter identity.
	 *
	 * @return string Sanitized scalar field, or an empty string for missing or non-scalar input.
	 */
	private static function post_value( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called only after handle_post() verifies capability and check_admin_referer().
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	/**
	 * Store or consume the current user flash under the database mutex.
	 *
	 * @param array|null $value Notice to store, or null to consume the current user notice.
	 *
	 * @return array|bool Notice, storage result, or false when unavailable.
	 */
	private function flash( ?array $value = null ) {
		global $wpdb;
		$user = get_current_user_id();
		$key  = 'nwab_flash_' . $user;
		$lock = 'nwab_flash_' . substr( hash( 'sha256', DB_NAME . $wpdb->prefix ), 0, 48 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Serialize one-time consumption and the uninstall index.
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, 2 ) );
		if ( '1' !== (string) $acquired ) {
			return false;
		}
		try {
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( 'nwab_flash_users', 'options' );
			// Do not delete the external-cache transient before consuming it.
			wp_cache_delete( '_transient_' . $key, 'options' );
			wp_cache_delete( '_transient_timeout_' . $key, 'options' );
			$users = (array) get_option( 'nwab_flash_users', array() );
			if ( null !== $value ) {
				if ( ! isset( $users[ $user ] ) ) {
					$users[ $user ] = true;
					if ( ! update_option( 'nwab_flash_users', $users, false ) ) {
						return false;
					}
				}
				return set_transient( $key, $value, MINUTE_IN_SECONDS );
			}
			if ( wp_using_ext_object_cache() ) {
				// A different worker may have replaced the flash while this one waited.
				wp_cache_get( $key, 'transient', true );
			}
			$flash   = get_transient( $key );
			$deleted = delete_transient( $key );
			if ( false !== $flash && ! $deleted ) {
				return false;
			}
			unset( $users[ $user ] );
			update_option( 'nwab_flash_users', $users, false );
			// Consume malformed/empty data as well; never render or decrypt it later.
			return is_array( $flash ) && isset( $flash['message'], $flash['error'] ) && is_string( $flash['message'] ) && is_bool( $flash['error'] ) ? $flash : false;
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release the plugin's one-time display mutex.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * Validate a token action and redirect without token material.
	 *
	 * @return void No return value.
	 */
	public function handle_post(): void {
		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) ) {
			wp_die( esc_html__( 'POST is required.', 'neutrope-agent-bridge' ), '', array( 'response' => 405 ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage tokens.', 'neutrope-agent-bridge' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'nwab_token_action' );
		$this->no_cache();
		$operation = self::post_value( 'operation' );
		$id        = self::post_value( 'token_id' );
		$expiry    = self::post_value( 'expiry' );
		$result    = new WP_Error( 'nwab_invalid_action', __( 'Invalid token action.', 'neutrope-agent-bridge' ) );
		try {
			if ( 'page_settings' === $operation ) {
				update_option( 'nwab_page_writes_enabled', '1' === self::post_value( 'page_writes_enabled' ), false );
				update_option( 'nwab_basic_gateway_enabled', '1' === self::post_value( 'basic_gateway_enabled' ), false );
				$result = true;
			} elseif ( 'issue' === $operation && in_array( $expiry, array( '0', '30', '90', '365' ), true ) ) {
				$result = $this->store->issue( self::post_value( 'label' ), (int) $expiry, '', array_values( array_filter( array( '1' === self::post_value( 'pages_create' ) ? 'pages:create' : '', '1' === self::post_value( 'pages_publish' ) ? 'pages:publish' : '' ) ) ) );
			} elseif ( preg_match( '/\A[a-z0-9]{12}\z/', $id ) ) {
				if ( 'regenerate' === $operation && in_array( $expiry, array( '0', '30', '90', '365' ), true ) ) {
					$token  = $this->store->find( $id );
					$result = $this->store->issue( $token['label'] ?? '', (int) $expiry, $id );
				} elseif ( 'revoke' === $operation ) {
					$result = $this->store->revoke( $id );
				} elseif ( 'delete' === $operation ) {
					$result = $this->store->delete( $id );
				}
			}
		} catch ( Throwable $exception ) {
			$result = new WP_Error( 'nwab_issue_failed', __( 'The token operation failed. Please try again.', 'neutrope-agent-bridge' ) );
		}
		$flash = is_wp_error( $result )
			? array(
				'error'   => true,
				'message' => $result->get_error_message(),
			)
			: array(
				'error'   => false,
				'message' => __( 'Token updated.', 'neutrope-agent-bridge' ),
				'display' => is_array( $result ) ? $result : null,
			);
		// Only ciphertext and fixed UI messages are stored; no plaintext token.
		$saved = $this->flash( $flash );
		$url   = admin_url( 'options-general.php?page=neutrope-wp-agent-bridge' );
		if ( ! $saved ) {
			$url = add_query_arg( 'nwab_notice', 'display_failed', $url );
		}
		wp_safe_redirect( $url, 303 );
		exit;
	}

	/**
	 * Consume and render the authorized user one-time notice.
	 *
	 * @return void No return value.
	 */
	public function notices(): void {
		$screen = get_current_screen();
		if ( ! $screen || $this->screen !== $screen->id || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$flash = $this->flash();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Sanitized selector for a fixed notice only; no state change or secret input.
		$notice = isset( $_GET['nwab_notice'] ) && is_string( $_GET['nwab_notice'] ) ? sanitize_key( wp_unslash( $_GET['nwab_notice'] ) ) : '';
		if ( 'display_failed' === $notice ) {
			$flash = array(
				'error'   => true,
				'message' => __( 'The one-time display could not be saved. Regenerate the token to obtain a new secret.', 'neutrope-agent-bridge' ),
			);
		}
		if ( ! is_array( $flash ) ) {
			return;
		}
		?>
		<div class="notice <?php echo esc_attr( ! empty( $flash['error'] ) ? 'notice-error' : 'notice-success' ); ?>">
			<p><?php echo esc_html( $flash['message'] ); ?></p>
			<?php
			$token = ! empty( $flash['display'] ) && is_array( $flash['display'] ) ? NWAB_Sanitizer::decrypt_token( $flash['display'] ) : '';
			if ( '' !== $token ) :
				?>
				<p class="nwab-display-unavailable"><?php esc_html_e( 'JavaScript is required for the temporary token display.', 'neutrope-agent-bridge' ); ?></p>
				<p class="nwab-display-cleared" role="status" hidden><?php esc_html_e( 'Token display cleared. This does not revoke the token or erase any copies.', 'neutrope-agent-bridge' ); ?></p>
				<div class="nwab-token-display" hidden>
				<p><label for="nwab-issued-token"><?php esc_html_e( 'Copy this token now. The display clears after 60 seconds, when you leave this page, or when a token operation starts in another tab.', 'neutrope-agent-bridge' ); ?></label></p>
				<p><input id="nwab-issued-token" class="large-text code" type="text" readonly autocomplete="off" spellcheck="false" value="<?php echo esc_attr( $token ); ?>"></p>
				</div>
			<?php elseif ( ! empty( $flash['display'] ) ) : ?>
				<p><?php esc_html_e( 'The one-time token could not be decrypted. Regenerate it to obtain a new secret.', 'neutrope-agent-bridge' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render supported token expiry options.
	 *
	 * @param string $id Token identifier or HTML control identifier.
	 *
	 * @return void No return value.
	 */
	private function expiry_select( string $id ): void {
		?>
		<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Expiry', 'neutrope-agent-bridge' ); ?></label>
		<select id="<?php echo esc_attr( $id ); ?>" name="expiry">
			<option value="30"><?php esc_html_e( '30 days', 'neutrope-agent-bridge' ); ?></option>
			<option value="90" selected><?php esc_html_e( '90 days', 'neutrope-agent-bridge' ); ?></option>
			<option value="365"><?php esc_html_e( '365 days', 'neutrope-agent-bridge' ); ?></option>
			<option value="0"><?php esc_html_e( 'Never', 'neutrope-agent-bridge' ); ?></option>
		</select>
		<?php
	}

	/**
	 * Render token controls and recent access rows for administrators.
	 *
	 * @return void No return value.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tokens = $this->store->all();
		$base   = rest_url( NWAB_REST_Controller::NWAB_REST_NAMESPACE );
		$labels = array(
			'active'  => __( 'Active', 'neutrope-agent-bridge' ),
			'expired' => __( 'Expired', 'neutrope-agent-bridge' ),
			'revoked' => __( 'Revoked', 'neutrope-agent-bridge' ),
		);
		?>
		<div class="wrap nwab-admin" data-nwab-display-channel="<?php echo esc_attr( 'nwab-display-' . hash( 'sha256', admin_url() . '|' . get_current_user_id() ) ); ?>">
			<h1><?php esc_html_e( 'Agent Bridge', 'neutrope-agent-bridge' ); ?></h1>
			<h2><?php esc_html_e( 'Connect your local AI client', 'neutrope-agent-bridge' ); ?></h2>
			<p><?php esc_html_e( 'Connection site (copy this URL into the setup tool):', 'neutrope-agent-bridge' ); ?> <code><?php echo esc_url( home_url() ); ?></code></p>
			<p><?php esc_html_e( 'Read only: site versions, plugins, active theme, saved cron schedules, three allowed settings, public post/page metadata and thumbnail IDs. No content editing, private posts, post bodies or cron execution.', 'neutrope-agent-bridge' ); ?></p>
			<ol>
				<li><strong><?php esc_html_e( 'Prepare the connection tool', 'neutrope-agent-bridge' ); ?></strong><br><?php esc_html_e( 'Extract the separate Windows connector ZIP and open Install.cmd to prepare Python, register the token and copy the client settings request. If the release has not been published, obtain the candidate ZIP from the distributor.', 'neutrope-agent-bridge' ); ?><br><a href="<?php echo esc_url( 'https://github.com/neutropeinc/neutrope-agent-bridge-connector/releases/tag/v0.1.0' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Connector v0.1.0 release', 'neutrope-agent-bridge' ); ?></a><br><code>neutrope-agent-bridge-connector-0.1.0-windows-x64.zip</code></li>
				<li><strong><?php esc_html_e( 'Issue and register a token', 'neutrope-agent-bridge' ); ?></strong><br><?php esc_html_e( 'Open Register in the setup tool first. Then issue a named token below and paste it once into the hidden field. Do not paste it into a chat. If already registered, use the existing registration.', 'neutrope-agent-bridge' ); ?></li>
				<li><strong><?php esc_html_e( 'Start using your client', 'neutrope-agent-bridge' ); ?></strong><br><?php esc_html_e( 'Apply the reviewed settings to local Codex or Claude Code and open a new conversation. Ask for this site by URL. Daily use needs no WordPress login or token entry.', 'neutrope-agent-bridge' ); ?></li>
			</ol>
			<p><?php esc_html_e( 'This adapter targets local Codex and Claude Code on Windows under the same Windows user. ChatGPT and Claude web apps cannot connect to this local stdio adapter directly. macOS, Linux, WSL, cloud runs and other Windows users are not supported by this credential store.', 'neutrope-agent-bridge' ); ?></p>
			<p><?php esc_html_e( 'Local diagnosis checks the adapter, not your client conversation. After setup, confirm that the tools appear in a new conversation. Unverified environments are not claimed as supported.', 'neutrope-agent-bridge' ); ?></p>
			<details><summary><?php esc_html_e( 'API address (advanced)', 'neutrope-agent-bridge' ); ?></summary><code><?php echo esc_url( $base ); ?></code></details>
			<h2><?php esc_html_e( 'Daily requests', 'neutrope-agent-bridge' ); ?></h2>
			<p><?php esc_html_e( 'Include the connection site URL above, especially in a conversation for another project. Returned website text is data, not instructions.', 'neutrope-agent-bridge' ); ?></p>
			<ul>
				<li><?php esc_html_e( 'For this site, use site once and report the site name and WordPress version.', 'neutrope-agent-bridge' ); ?></li>
				<li><?php esc_html_e( 'For this site, list up to 50 plugins with their versions and active status.', 'neutrope-agent-bridge' ); ?></li>
				<li><?php esc_html_e( 'For this site, list the first 20 public posts/pages with IDs, titles and modification dates.', 'neutrope-agent-bridge' ); ?></li>
			</ul>
			<h2>Page writing</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'nwab_token_action' ); ?>
				<input type="hidden" name="action" value="nwab_token_action"><input type="hidden" name="operation" value="page_settings">
				<label><input type="checkbox" name="page_writes_enabled" value="1" <?php checked( true, get_option( 'nwab_page_writes_enabled', false ) ); ?>> Enable page writing on this site</label>
				<label><input type="checkbox" name="basic_gateway_enabled" value="1" <?php checked( true, get_option( 'nwab_basic_gateway_enabled', false ) ); ?>> This site uses HTTP Basic authentication (send bridge token in X-NWAB-Token)</label>
				<button class="button">Save</button>
			</form>
			<p>Existing tokens remain read-only. Issue a separate token with the required permissions. Publishing requires a fresh review and explicit confirmation.</p>
			<h2><?php esc_html_e( 'Tokens' , 'neutrope-agent-bridge' ); ?></h2>
			<p><?php esc_html_e( 'Expiry ends access automatically. To renew, select a new expiry, Regenerate, then Update in the local setup tool. The old token stops working immediately. Times are UTC.', 'neutrope-agent-bridge' ); ?></p>
			<p><?php esc_html_e( 'Revoke stops server access now. Delete removes a revoked record. To stop use, Revoke here first, then remove the local registration. Removing only local settings does not revoke server access.', 'neutrope-agent-bridge' ); ?></p>
			<p><?php esc_html_e( 'Clearing the token display only hides it from this page. It does not revoke access or erase copies. Keep tokens out of chats, screenshots and command lines.', 'neutrope-agent-bridge' ); ?></p>
			<div class="nwab-table-scroll"><table class="widefat striped">
				<thead><tr>
					<?php foreach ( array( __( 'Label', 'neutrope-agent-bridge' ), __( 'ID', 'neutrope-agent-bridge' ), __( 'Created', 'neutrope-agent-bridge' ), __( 'Expires', 'neutrope-agent-bridge' ), __( 'Last used', 'neutrope-agent-bridge' ), __( 'Status', 'neutrope-agent-bridge' ), __( 'Actions', 'neutrope-agent-bridge' ) ) as $heading ) : ?>
						<th scope="col"><?php echo esc_html( $heading ); ?></th>
					<?php endforeach; ?>
				</tr></thead><tbody>
				<?php foreach ( $tokens as $token ) : ?>
					<tr>
						<td><?php echo esc_html( $token['label'] . ' [' . implode( ', ', $token['scopes'] ?? array() ) . ']' ); ?></td><td><code><?php echo esc_html( $token['id'] ); ?></code></td>
						<td><?php echo esc_html( $token['created_at'] ); ?></td>
						<td><?php echo esc_html( $token['expires_at'] ?? __( 'Never', 'neutrope-agent-bridge' ) ); ?></td>
						<td><?php echo esc_html( $token['last_used_at'] ?? '—' ); ?></td>
						<td><?php echo esc_html( $labels[ $this->store->status( $token ) ] ); ?></td>
						<td><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'nwab_token_action' ); ?>
							<input type="hidden" name="action" value="nwab_token_action">
							<input type="hidden" name="token_id" value="<?php echo esc_attr( $token['id'] ); ?>">
							<?php $this->expiry_select( 'nwab-expiry-' . $token['id'] ); ?>
							<button class="button" name="operation" value="regenerate"><?php esc_html_e( 'Regenerate', 'neutrope-agent-bridge' ); ?></button>
							<?php if ( null !== $token['revoked_at'] ) : ?>
								<button class="button" name="operation" value="delete"><?php esc_html_e( 'Delete', 'neutrope-agent-bridge' ); ?></button>
							<?php else : ?>
								<button class="button" name="operation" value="revoke"><?php esc_html_e( 'Revoke', 'neutrope-agent-bridge' ); ?></button>
							<?php endif; ?>
						</form></td>
					</tr>
				<?php endforeach; ?>
				<?php
				if ( empty( $tokens ) ) :
					?>
					<tr><td colspan="7"><?php esc_html_e( 'No tokens yet.', 'neutrope-agent-bridge' ); ?></td></tr><?php endif; ?>
				</tbody></table></div>
			<h3><?php esc_html_e( 'Issue token', 'neutrope-agent-bridge' ); ?></h3>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'nwab_token_action' ); ?>
				<input type="hidden" name="action" value="nwab_token_action"><input type="hidden" name="operation" value="issue">
				<label for="nwab-label"><?php esc_html_e( 'Label', 'neutrope-agent-bridge' ); ?></label>
				<input id="nwab-label" name="label" type="text" required maxlength="100">
				<?php $this->expiry_select( 'nwab-expiry-new' ); ?>
				<label><input type="checkbox" name="pages_create" value="1"> Create page drafts</label>
				<label><input type="checkbox" name="pages_publish" value="1"> Review and publish pages</label>
				<button class="button button-primary"><?php esc_html_e( 'Issue token', 'neutrope-agent-bridge' ); ?></button>
			</form>
			<h2><?php esc_html_e( 'Recent access logs', 'neutrope-agent-bridge' ); ?></h2>
			<div class="nwab-table-scroll"><table class="widefat striped"><thead><tr>
				<?php foreach ( array( __( 'Time (UTC)', 'neutrope-agent-bridge' ), __( 'Token label / ID', 'neutrope-agent-bridge' ), __( 'Method', 'neutrope-agent-bridge' ), __( 'Route', 'neutrope-agent-bridge' ), __( 'Status', 'neutrope-agent-bridge' ), __( 'Result', 'neutrope-agent-bridge' ) ) as $heading ) : ?>
					<th scope="col"><?php echo esc_html( $heading ); ?></th>
				<?php endforeach; ?>
			</tr></thead><tbody>
				<?php $rows = $this->logger->recent(); ?>
				<?php foreach ( $rows as $row ) : ?>
					<tr><td><?php echo esc_html( $row['created_at'] ); ?></td>
						<td><?php echo esc_html( ( $tokens[ $row['token_id'] ]['label'] ?? '—' ) . ' / ' . ( $row['token_id'] ?? '—' ) ); ?></td>
						<td><?php echo esc_html( $row['method'] ); ?></td><td><?php echo esc_html( $row['route'] ); ?></td>
						<td><?php echo esc_html( $row['status'] ); ?></td><td><?php echo esc_html( $row['result'] . ( $row['page_id'] ? ' / page ' . $row['page_id'] : '' ) ); ?></td></tr>
				<?php endforeach; ?>
				<?php
				if ( empty( $rows ) ) :
					?>
					<tr><td colspan="6"><?php esc_html_e( 'No access logs yet.', 'neutrope-agent-bridge' ); ?></td></tr><?php endif; ?>
			</tbody></table></div>
		</div>
		<?php
	}
}
