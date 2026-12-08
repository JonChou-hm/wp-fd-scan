<?php

namespace OCMPulse;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Settings {

	public function init() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_init', array( $this, 'handle_request' ) );
		add_action( 'admin_notices', array( $this, 'show_notice' ) );
	}

	public function add_page() {
		add_menu_page(
			__( 'OCM Pulse', 'ocm-pulse' ),
			__( 'OCM Pulse', 'ocm-pulse' ),
			'manage_options',
			'ocm-pulse',
			array( $this, 'render' ),
			'dashicons-bell',
			80
		);
	}

	/**
	 * Enqueue the settings page stylesheet, only on the OCM Pulse admin screen.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public function enqueue_assets( $hook ) {
		if ( 'toplevel_page_ocm-pulse' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'ocm-pulse-settings',
			OCM_PULSE_URL . 'assets/css/settings.css',
			array(),
			OCM_PULSE_VERSION
		);
	}

	/**
	 * Route all incoming requests for this settings page.
	 * Handles: OAuth callback (GET), save URL (POST), OAuth init (POST), disconnect (POST).
	 */
	public function handle_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only; each handler below verifies its own nonce before acting.
		if ( empty( $_GET['page'] ) || 'ocm-pulse' !== $_GET['page'] ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// OAuth callback arrives as a GET with ?oauth=callback.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only; the callback verifies OAuth "state" itself.
		if ( isset( $_GET['oauth'] ) && 'callback' === $_GET['oauth'] ) {
			$this->handle_oauth_callback();
			return;
		}

		if ( empty( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- routing only; each handler below verifies its own nonce before acting.
		if ( ! empty( $_POST['ocm_pulse_save_url'] ) ) {
			$this->handle_save_url();
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- routing only; each handler below verifies its own nonce before acting.
		} elseif ( ! empty( $_POST['ocm_pulse_oauth_init'] ) ) {
			$this->handle_oauth_init();
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- routing only; each handler below verifies its own nonce before acting.
		} elseif ( ! empty( $_POST['ocm_pulse_disconnect'] ) ) {
			$this->handle_disconnect();
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- routing only; each handler below verifies its own nonce before acting.
		} elseif ( isset( $_POST['ocm_pulse_save_sdk'] ) ) {
			$this->handle_save_sdk();
		}
	}

	public function show_notice() {
		$screen = get_current_screen();
		if ( ! $screen || 'toplevel_page_ocm-pulse' !== $screen->id ) {
			return;
		}

		$notice = get_transient( 'ocm_pulse_admin_notice_' . get_current_user_id() );
		if ( ! $notice ) {
			return;
		}

		delete_transient( 'ocm_pulse_admin_notice_' . get_current_user_id() );

		printf(
			'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
			esc_attr( $notice['type'] ),
			esc_html( $notice['message'] )
		);
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$api_url   = get_option( 'ocm_pulse_api_url', 'https://pulse.orangeclickmedia.com/' );
		$connected = (bool) get_option( 'ocm_pulse_api_token', '' );
		$org_name  = get_option( 'ocm_pulse_org_name', '' );
		$app_id    = get_option( 'ocm_pulse_app_id', '' );
		$app_name  = get_option( 'ocm_pulse_app_name', '' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'OCM Pulse', 'ocm-pulse' ); ?></h1>

			<h2 class="title"><?php esc_html_e( 'Server', 'ocm-pulse' ); ?></h2>
			<form method="post">
				<?php wp_nonce_field( 'ocm_pulse_settings', 'ocm_pulse_nonce' ); ?>
				<input type="hidden" name="ocm_pulse_save_url" value="1" />
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="ocm_pulse_api_url">
								<?php esc_html_e( 'OCM Pulse API URL', 'ocm-pulse' ); ?>
							</label>
						</th>
						<td>
							<input
								type="url"
								id="ocm_pulse_api_url"
								name="ocm_pulse_api_url"
								value="<?php echo esc_attr( $api_url ); ?>"
								class="regular-text"
								placeholder="https://pulse.orangeclickmedia.com"
								required
							/>
							<p class="description">
								<?php esc_html_e( 'Base URL of the OCM Pulse server.', 'ocm-pulse' ); ?>
							</p>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save URL', 'ocm-pulse' ), 'secondary', 'submit', false ); ?>
			</form>

			<hr />

			<h2 class="title"><?php esc_html_e( 'Connection', 'ocm-pulse' ); ?></h2>

			<?php if ( $connected ) : ?>

				<div class="ocm-pulse-card is-connected">
					<div class="ocm-pulse-status">
						<span class="ocm-pulse-dot"></span>
						<?php esc_html_e( 'Connected', 'ocm-pulse' ); ?>
					</div>
					<table class="ocm-pulse-meta">
						<?php if ( $org_name ) : ?>
						<tr>
							<td><?php esc_html_e( 'Organisation', 'ocm-pulse' ); ?></td>
							<td><?php echo esc_html( $org_name ); ?></td>
						</tr>
						<?php endif; ?>
						<tr>
							<td><?php esc_html_e( 'App', 'ocm-pulse' ); ?></td>
							<td>
								<?php if ( $app_name ) : ?>
									<?php echo esc_html( $app_name ); ?>
									<?php if ( $app_id ) : ?>
										<br><span class="ocm-app-id"><?php echo esc_html( $app_id ); ?></span>
									<?php endif; ?>
								<?php elseif ( $app_id ) : ?>
									<span class="ocm-app-id"><?php echo esc_html( $app_id ); ?></span>
								<?php else : ?>
									&mdash;
								<?php endif; ?>
							</td>
						</tr>
					</table>
					<form method="post">
						<?php wp_nonce_field( 'ocm_pulse_disconnect', 'ocm_pulse_nonce' ); ?>
						<input type="hidden" name="ocm_pulse_disconnect" value="1" />
						<?php submit_button( __( 'Disconnect', 'ocm-pulse' ), 'delete', 'submit', false ); ?>
					</form>
				</div>

			<?php elseif ( $api_url ) : ?>

				<div class="ocm-pulse-card is-disconnected">
					<p style="margin: 0 0 14px; color: #646970;">
						<?php esc_html_e( 'Log in to your OCM Pulse account to authorise this site.', 'ocm-pulse' ); ?>
					</p>
					<?php $callback_host = (string) wp_parse_url( admin_url(), PHP_URL_HOST ); ?>
					<p style="margin: 0 0 14px; color: #646970;">
						<?php
						printf(
							/* translators: %s: this WordPress site's host name */
							esc_html__( 'Before connecting, make sure an OCM Pulse app exists with its site domain set to %s. Connecting will be rejected otherwise.', 'ocm-pulse' ),
							'<code>' . esc_html( $callback_host ) . '</code>'
						);
						?>
					</p>
					<form method="post">
						<?php wp_nonce_field( 'ocm_pulse_oauth_init', 'ocm_pulse_nonce' ); ?>
						<input type="hidden" name="ocm_pulse_oauth_init" value="1" />
						<?php submit_button( __( 'Connect to OCM Pulse', 'ocm-pulse' ), 'primary', 'submit', false ); ?>
					</form>
				</div>

			<?php else : ?>

				<p class="description"><?php esc_html_e( 'Save the API URL above to connect this site.', 'ocm-pulse' ); ?></p>

			<?php endif; ?>

			<?php if ( $connected ) : ?>

				<hr />

				<h2 class="title"><?php esc_html_e( 'SDK', 'ocm-pulse' ); ?></h2>

				<div class="ocm-pulse-card" style="border-left-color: #2271b1;">
					<form method="post">
						<?php
						$inject_sdk   = Sdk::inject_enabled();
						$skip_consent = (bool) get_option( 'ocm_pulse_sdk_skip_consent', false );
						wp_nonce_field( 'ocm_pulse_sdk', 'ocm_pulse_nonce' );
						?>
						<input type="hidden" name="ocm_pulse_save_sdk" value="1" />

						<div class="ocm-sdk-row">
							<span class="ocm-sdk-label">
								<?php esc_html_e( 'Inject SDK script and service worker into this site', 'ocm-pulse' ); ?>
							</span>
							<label class="ocm-toggle" title="<?php esc_attr_e( 'Inject SDK script and service worker', 'ocm-pulse' ); ?>">
								<input type="checkbox" name="ocm_pulse_inject_sdk" value="1" <?php checked( $inject_sdk ); ?> />
								<span class="ocm-toggle-track"></span>
							</label>
						</div>

						<div class="ocm-sdk-row">
							<span class="ocm-sdk-label">
								<?php esc_html_e( 'Skip consent check', 'ocm-pulse' ); ?>
							</span>
							<label class="ocm-toggle" title="<?php esc_attr_e( 'Skip consent check', 'ocm-pulse' ); ?>">
								<input type="checkbox" name="ocm_pulse_sdk_skip_consent" value="1" <?php checked( $skip_consent ); ?> />
								<span class="ocm-toggle-track"></span>
							</label>
						</div>

						<div class="ocm-sdk-footer">
							<?php submit_button( __( 'Save', 'ocm-pulse' ), 'primary', 'submit', false ); ?>
						</div>
					</form>

					<?php if ( $inject_sdk ) : ?>
						<?php $this->render_worker_status(); ?>
					<?php endif; ?>
				</div>

			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Report whether the service worker URL actually serves the worker.
	 *
	 * Without this, a host that answers *.js from the web server instead of
	 * PHP leaves push silently dead: the SDK loads, registration fails on a
	 * 404, and nothing in wp-admin says so.
	 */
	private function render_worker_status() {
		$worker = ( new Sdk() )->worker_status();

		if ( true === $worker['reachable'] ) {
			$colour = '#00a32a';
			$label  = __( 'Service worker is being served correctly.', 'ocm-pulse' );
			$hint   = '';
		} elseif ( null === $worker['reachable'] ) {
			$colour = '#dba617';
			$label  = __( 'Service worker status is unknown.', 'ocm-pulse' );
			$hint   = $worker['detail'];
		} else {
			$colour = '#d63638';
			$label  = __( 'Service worker is not being served — push notifications will not work.', 'ocm-pulse' );
			$hint   = $worker['detail'] . ' ' . (
				$worker['installed']
					? __( 'The file exists on disk, so the request is most likely being answered by a CDN, a page cache, or a host rule before it reaches the file. Purge the site and CDN caches; if it persists, ask the host to stop rewriting or blocking this path.', 'ocm-pulse' )
					: __( 'The file is not installed at the site root. Re-save the settings above; if that fails, the site root is not writable by WordPress and the file has to be uploaded manually.', 'ocm-pulse' )
			);
		}
		?>
		<p style="margin: 14px 0 0; padding-top: 12px; border-top: 1px solid #dcdcde;">
			<strong style="color: <?php echo esc_attr( $colour ); ?>;">&#9679;</strong>
			<?php echo esc_html( $label ); ?><br />
			<code><?php echo esc_html( $worker['url'] ); ?></code>
			<?php if ( $hint ) : ?>
				<br /><span class="description"><?php echo esc_html( trim( $hint ) ); ?></span>
			<?php endif; ?>
		</p>
		<?php
	}

	// -------------------------------------------------------------------------
	// Action handlers
	// -------------------------------------------------------------------------

	private function handle_save_url() {
		check_admin_referer( 'ocm_pulse_settings', 'ocm_pulse_nonce' );

		$url = esc_url_raw( wp_unslash( $_POST['ocm_pulse_api_url'] ?? '' ) );

		if ( empty( $url ) || ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
			$this->set_notice( 'error', __( 'Please enter a valid URL.', 'ocm-pulse' ) );
			$this->redirect_back();
		}

		$existing_url  = get_option( 'ocm_pulse_api_url', '' );
		$was_connected = (bool) get_option( 'ocm_pulse_api_token', '' );

		update_option( 'ocm_pulse_api_url', $url );

		// Changing the URL invalidates the existing connection — the token was issued by a
		// different server. Compare normalized (trailing slash + case ignored) so re-saving
		// the same server in a slightly different form does not needlessly disconnect.
		if ( $was_connected && $this->normalize_url( $url ) !== $this->normalize_url( $existing_url ) ) {
			$this->clear_connection();
			$this->set_notice( 'warning', __( 'API URL updated. Please reconnect to OCM Pulse.', 'ocm-pulse' ) );
			$this->redirect_back();
		}

		// The installed worker file points at the server URL, so keep it in step.
		if ( Sdk::inject_enabled() ) {
			( new Sdk() )->install_worker_file();
		}

		$this->set_notice( 'success', __( 'API URL saved.', 'ocm-pulse' ) );
		$this->redirect_back();
	}

	private function handle_oauth_init() {
		check_admin_referer( 'ocm_pulse_oauth_init', 'ocm_pulse_nonce' );

		$api_url = get_option( 'ocm_pulse_api_url', '' );
		if ( empty( $api_url ) ) {
			$this->set_notice( 'error', __( 'Please save the OCM Pulse API URL before connecting.', 'ocm-pulse' ) );
			$this->redirect_back();
		}

		$redirect_uri = admin_url( 'admin.php?page=ocm-pulse&oauth=callback' );

		// The OCM server rejects non-HTTPS redirect URIs at the consent step (except for
		// local hosts), which would strand the user on a raw server error with no way back.
		// Catch it here while we still control the flow.
		if ( ! $this->is_valid_callback_scheme( $redirect_uri ) ) {
			$this->set_notice(
				'error',
				__( 'This site must be served over HTTPS to connect to OCM Pulse. Update your WordPress Address (Settings → General) to use https://, then try again.', 'ocm-pulse' )
			);
			$this->redirect_back();
		}

		$code_verifier  = $this->generate_code_verifier();
		$code_challenge = $this->generate_code_challenge( $code_verifier );
		$state          = wp_generate_password( 32, false );

		// Key by state so concurrent/retried flows never overwrite each other.
		// The callback proves authenticity by looking up this exact key.
		set_transient(
			'ocm_pulse_oauth_' . $state,
			array(
				'user_id'       => get_current_user_id(),
				'code_verifier' => $code_verifier,
			),
			600 // 10 minutes.
		);

		$auth_url = trailingslashit( $api_url ) . 'oauth/authorize?' . http_build_query(
			array(
				'client_id'             => OCM_PULSE_OAUTH_CLIENT_ID,
				'redirect_uri'          => $redirect_uri,
				'response_type'         => 'code',
				'scope'                 => 'apps:read deliveries:read deliveries:write',
				'state'                 => $state,
				'code_challenge'        => $code_challenge,
				'code_challenge_method' => 'S256',
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);

		$ocm_host = wp_parse_url( $api_url, PHP_URL_HOST );
		add_filter(
			'allowed_redirect_hosts',
			function ( $hosts ) use ( $ocm_host ) {
				$hosts[] = $ocm_host;
				return $hosts;
			}
		);

		wp_safe_redirect( $auth_url );
		exit;
	}

	private function handle_oauth_callback() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- this is an OAuth redirect from an external server, not a WP form; the "state" param verified below is the CSRF protection for this flow.
		$returned_state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';

		if ( empty( $returned_state ) ) {
			$this->set_notice( 'error', __( 'Connection failed: missing state. Please try again.', 'ocm-pulse' ) );
			$this->redirect_back();
		}

		// Look up by state — finding the transient proves we initiated this exact flow.
		$transient_key = 'ocm_pulse_oauth_' . $returned_state;
		$stored        = get_transient( $transient_key );
		delete_transient( $transient_key ); // Single-use regardless of outcome.

		if ( empty( $stored ) ) {
			$this->set_notice( 'error', __( 'Connection failed: state expired or not found. Please try again.', 'ocm-pulse' ) );
			$this->redirect_back();
		}

		// Ensure the callback is claimed by the user who started the flow.
		if ( (int) $stored['user_id'] !== get_current_user_id() ) {
			$this->set_notice( 'error', __( 'Connection failed: user mismatch. Please try again.', 'ocm-pulse' ) );
			$this->redirect_back();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- state already verified above.
		if ( isset( $_GET['error'] ) ) {
			$this->set_notice( 'error', __( 'Authorisation was denied. Please try again.', 'ocm-pulse' ) );
			$this->redirect_back();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- state already verified above.
		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		if ( empty( $code ) ) {
			$this->set_notice( 'error', __( 'No authorisation code received. Please try again.', 'ocm-pulse' ) );
			$this->redirect_back();
		}

		$api_url      = get_option( 'ocm_pulse_api_url', '' );
		$redirect_uri = admin_url( 'admin.php?page=ocm-pulse&oauth=callback' );

		$response = wp_remote_post(
			trailingslashit( $api_url ) . 'oauth/token',
			array(
				'headers'   => array(
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json',
				),
				'body'      => wp_json_encode(
					array(
						'grant_type'    => 'authorization_code',
						'client_id'     => OCM_PULSE_OAUTH_CLIENT_ID,
						'redirect_uri'  => $redirect_uri,
						'code_verifier' => $stored['code_verifier'],
						'code'          => $code,
					)
				),
				'timeout'   => 15,
				'sslverify' => $this->sslverify(),
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->set_notice(
				'error',
				sprintf(
					/* translators: %s: error message */
					__( 'Connection failed: %s', 'ocm-pulse' ),
					$response->get_error_message()
				)
			);
			$this->redirect_back();
		}

		$http_code = (int) wp_remote_retrieve_response_code( $response );
		$body      = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $http_code || empty( $body['token'] ) || empty( $body['app_id'] ) ) {
			$message = isset( $body['message'] ) ? $body['message'] : __( 'Token exchange failed. Please try again.', 'ocm-pulse' );
			$this->set_notice( 'error', $message );
			$this->redirect_back();
		}

		update_option( 'ocm_pulse_api_token', sanitize_text_field( $body['token'] ) );
		update_option( 'ocm_pulse_app_id', sanitize_text_field( $body['app_id'] ) );

		if ( ! empty( $body['api_url'] ) ) {
			update_option( 'ocm_pulse_api_url', esc_url_raw( $body['api_url'] ) );
		}

		// Token + URL are now persisted, so OcmApi reads them directly. A single app
		// fetch yields both display values (organisation + app name) — best-effort, non-fatal.
		$app_data = ( new OcmApi() )->get_app();
		$ok       = ! is_wp_error( $app_data );

		$org      = ( $ok && ! empty( $app_data['organization_name'] ) ) ? sanitize_text_field( $app_data['organization_name'] ) : '';
		$app_name = ( $ok && ! empty( $app_data['name'] ) )              ? sanitize_text_field( $app_data['name'] )              : '';

		update_option( 'ocm_pulse_org_name', $org );
		update_option( 'ocm_pulse_app_name', $app_name );

		$message = $org
			? sprintf(
				/* translators: %s: organisation name */
				__( 'Connected to %s.', 'ocm-pulse' ),
				$org
			)
			: __( 'Connected successfully.', 'ocm-pulse' );

		$this->set_notice( 'success', $message );
		$this->redirect_back();
	}

	private function handle_disconnect() {
		check_admin_referer( 'ocm_pulse_disconnect', 'ocm_pulse_nonce' );
		$this->clear_connection();
		$this->set_notice( 'success', __( 'Disconnected from OCM Pulse.', 'ocm-pulse' ) );
		$this->redirect_back();
	}

	private function handle_save_sdk() {
		check_admin_referer( 'ocm_pulse_sdk', 'ocm_pulse_nonce' );

		$inject = ! empty( $_POST['ocm_pulse_inject_sdk'] );

		// Always written, never deleted: a stored false is what makes an explicit
		// opt-out survive against the on-by-default read in Sdk::inject_enabled().
		update_option( Sdk::INJECT_OPTION, $inject );
		update_option( 'ocm_pulse_sdk_skip_consent', ! empty( $_POST['ocm_pulse_sdk_skip_consent'] ) );

		// The service worker has to exist as a real file at the site root: many
		// hosts answer *.js from the web server and never hand the request to
		// PHP, so an in-request fallback alone leaves the URL 404ing.
		$sdk = new Sdk();

		if ( ! $inject ) {
			$sdk->remove_worker_file();
			$this->set_notice( 'success', __( 'SDK settings saved.', 'ocm-pulse' ) );
			$this->redirect_back();
		}

		$installed = $sdk->install_worker_file();

		if ( is_wp_error( $installed ) ) {
			$this->set_notice(
				'warning',
				sprintf(
					/* translators: %s: reason the file could not be written */
					__( 'SDK settings saved, but the service worker file could not be installed: %s', 'ocm-pulse' ),
					$installed->get_error_message()
				)
			);
			$this->redirect_back();
		}

		$this->set_notice( 'success', __( 'SDK settings saved.', 'ocm-pulse' ) );
		$this->redirect_back();
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Remove all stored connection credentials and flush related caches.
	 */
	private function clear_connection() {
		// Before the options go, while the API URL is still readable — the worker
		// file is only ever deleted if this plugin wrote it.
		( new Sdk() )->remove_worker_file();

		delete_option( 'ocm_pulse_api_token' );
		delete_option( 'ocm_pulse_app_id' );
		delete_option( 'ocm_pulse_app_name' );
		delete_option( 'ocm_pulse_org_name' );
		delete_option( Sdk::URL_OPTION );
		delete_option( 'ocm_pulse_inject_sdk' );
		delete_option( 'ocm_pulse_sdk_skip_consent' );
		delete_transient( Sdk::URL_REFRESH_BACKOFF_TRANSIENT );
		delete_transient( 'ocm_pulse_categories' );
		delete_transient( 'ocm_pulse_segments' );
		delete_transient( 'ocm_pulse_has_rss' );
	}

	/**
	 * Normalize a URL for equivalence comparison: trim, lowercase, drop trailing slash.
	 * Used so re-saving the same server URL in a slightly different form is not treated
	 * as a server change (which would force a disconnect).
	 *
	 * @param string $url
	 * @return string
	 */
	private function normalize_url( $url ) {
		return untrailingslashit( strtolower( trim( (string) $url ) ) );
	}

	/**
	 * Whether the OAuth callback URL uses a scheme the OCM server will accept.
	 * HTTPS is required except for local development hosts (mirrors the server's
	 * allowlist: localhost, 127.0.0.1, [::1], *.test, *.local).
	 *
	 * @param string $url
	 * @return bool
	 */
	private function is_valid_callback_scheme( $url ) {
		if ( 'https' === strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ) ) {
			return true;
		}

		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

		return in_array( $host, array( 'localhost', '127.0.0.1', '[::1]', '::1' ), true )
			|| ( substr( $host, -5 ) === '.test' )
			|| ( substr( $host, -6 ) === '.local' );
	}

	/**
	 * Generate a PKCE code_verifier: 32 random bytes encoded as URL-safe base64 (43 chars).
	 *
	 * @return string
	 */
	private function generate_code_verifier() {
		return rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
	}

	/**
	 * Derive the PKCE code_challenge from the verifier using S256 method.
	 *
	 * @param string $verifier
	 * @return string
	 */
	private function generate_code_challenge( $verifier ) {
		return rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
	}

	private function sslverify() {
		return (bool) OCM_PULSE_SSLVERIFY;
	}

	private function set_notice( $type, $message ) {
		set_transient(
			'ocm_pulse_admin_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			60
		);
	}

	private function redirect_back() {
		wp_safe_redirect( admin_url( 'admin.php?page=ocm-pulse' ) );
		exit;
	}
}
