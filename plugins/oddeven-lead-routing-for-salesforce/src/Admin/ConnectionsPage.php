<?php
/**
 * Connections screen.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Admin;

use OddevenLeadRouting\Data\ConnectionRepository;
use OddevenLeadRouting\DTO\Connection;
use OddevenLeadRouting\Salesforce\ApiVersionDiscovery;
use OddevenLeadRouting\Salesforce\AuthorizationCodeFlow;
use OddevenLeadRouting\Salesforce\AuthorizationSession;
use OddevenLeadRouting\Salesforce\AuthProviderRegistry;
use OddevenLeadRouting\Salesforce\ConnectionErrorExplainer;
use OddevenLeadRouting\Security\Capabilities;
use OddevenLeadRouting\Support\Logger;
use OddevenLeadRouting\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Create, edit, test and delete Salesforce connections.
 *
 * Three things this screen is careful about:
 *
 * - **Secrets are write-only.** A stored client secret is never rendered back into
 *   the form, not even masked, because a masked value in a password field is still a
 *   value the browser will autofill and a screenshot will capture. Leaving the field
 *   blank keeps what is already stored.
 * - **Testing is a real exchange.** "Test connection" performs an actual token
 *   request, because that is the only thing that proves the credentials work *and*
 *   that client credentials are enabled on the External Client App.
 * - **Reading and editing are separate capabilities.** Seeing that a connection
 *   exists is not the same as being trusted with its credentials.
 */
final class ConnectionsPage {

	/**
	 * Menu slug.
	 */
	public const SLUG = 'oddeven-lead-routing-connections';

	/**
	 * Action name used by the admin-post save handler.
	 */
	private const ACTION_SAVE = 'lbsf_save_connection';

	/**
	 * Action name used by the admin-post test handler.
	 */
	private const ACTION_TEST = 'lbsf_test_connection';

	/**
	 * Action name used by the admin-post delete handler.
	 */
	private const ACTION_DELETE = 'lbsf_delete_connection';

	/**
	 * Action that sends an administrator to Salesforce to approve access.
	 */
	private const ACTION_CONNECT = 'lbsf_authorize_connection';

	/**
	 * Connection store.
	 *
	 * @var ConnectionRepository
	 */
	private $connections;

	/**
	 * Auth providers, used to test a connection.
	 *
	 * @var AuthProviderRegistry
	 */
	private $providers;

	/**
	 * API version discovery, run at connect time.
	 *
	 * @var ApiVersionDiscovery
	 */
	private $versions;

	/**
	 * Logger, for recording a fallback to the bundled API version.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Browser half of the web server OAuth flow.
	 *
	 * @var AuthorizationCodeFlow
	 */
	private $oauth;

	/**
	 * Health report assembler.
	 *
	 * @var ConnectionHealth
	 */
	private $health;

	/**
	 * Constructor.
	 *
	 * @param ConnectionRepository  $connections Connection store.
	 * @param AuthProviderRegistry  $providers   Auth provider lookup.
	 * @param ApiVersionDiscovery   $versions    API version discovery.
	 * @param Logger                $logger      Logger.
	 * @param AuthorizationCodeFlow $oauth       Browser half of the web server flow.
	 * @param ConnectionHealth      $health      Health report assembler.
	 */
	public function __construct(
		ConnectionRepository $connections,
		AuthProviderRegistry $providers,
		ApiVersionDiscovery $versions,
		Logger $logger,
		AuthorizationCodeFlow $oauth,
		ConnectionHealth $health
	) {
		$this->connections = $connections;
		$this->providers   = $providers;
		$this->versions    = $versions;
		$this->logger      = $logger;
		$this->oauth       = $oauth;
		$this->health      = $health;
	}

	/**
	 * Hook the screen into the admin.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_' . self::ACTION_SAVE, array( $this, 'handle_save' ) );
		add_action( 'admin_post_' . self::ACTION_TEST, array( $this, 'handle_test' ) );
		add_action( 'admin_post_' . self::ACTION_DELETE, array( $this, 'handle_delete' ) );
		add_action( 'admin_post_' . self::ACTION_CONNECT, array( $this, 'handle_connect' ) );
		add_action( 'admin_post_' . AuthorizationCodeFlow::CALLBACK_ACTION, array( $this, 'handle_oauth_callback' ) );
	}

	/**
	 * Register the submenu page.
	 *
	 * @return void
	 */
	public function add_menu(): void {
		add_submenu_page(
			DashboardPage::SLUG,
			__( 'Connections', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Connections', 'oddeven-lead-routing-for-salesforce' ),
			Capabilities::READ_CONNECTIONS,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Render the list and the editor.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! Capabilities::current_user_can( Capabilities::READ_CONNECTIONS ) ) {
			wp_die( esc_html__( 'You do not have permission to view connections.', 'oddeven-lead-routing-for-salesforce' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Choosing a step or a row to edit changes nothing.
		$edit_id = isset( $_GET['connection'] ) && is_numeric( $_GET['connection'] ) ? (int) $_GET['connection'] : 0;
		$step    = isset( $_GET['step'] ) && is_string( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : '';
		$method  = isset( $_GET['method'] ) && is_string( $_GET['method'] ) ? sanitize_key( wp_unslash( $_GET['method'] ) ) : '';
		$editing = $edit_id > 0 ? $this->connections->find( $edit_id ) : null;
		$view    = isset( $_GET['action'] ) && is_string( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		echo '<div class="wrap">';

		if ( 'health' === $view && $edit_id > 0 ) {
			$this->render_health( $edit_id );
			echo '</div>';

			return;
		}

		if ( '' !== $step && Capabilities::current_user_can( Capabilities::EDIT_CONNECTIONS ) ) {
			echo '<h1>' . esc_html__( 'Connect Salesforce', 'oddeven-lead-routing-for-salesforce' ) . '</h1>';
			$this->render_wizard( $step, $method, $edit_id );
			echo '</div>';

			return;
		}

		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Salesforce connections', 'oddeven-lead-routing-for-salesforce' ) . '</h1>';

		if ( Capabilities::current_user_can( Capabilities::EDIT_CONNECTIONS ) ) {
			printf(
				' <a class="page-title-action" href="%1$s">%2$s</a>',
				esc_url( $this->step_url( 'method' ) ),
				esc_html__( 'Add connection', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		echo '<hr class="wp-header-end">';

		$this->render_result_notice();
		$this->render_list();

		if ( null !== $editing && Capabilities::current_user_can( Capabilities::EDIT_CONNECTIONS ) ) {
			$this->render_form( $editing );
		}

		echo '</div>';
	}

	/**
	 * Save a connection.
	 *
	 * @return void
	 */
	public function handle_save(): void {
		$this->require_edit_capability();
		check_admin_referer( self::ACTION_SAVE );

		$id       = isset( $_POST['id'] ) && is_numeric( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		$existing = $id > 0 ? $this->connections->get( $id ) : null;
		$current  = null !== $existing && $existing->is_ok() && $existing->get_value() instanceof Connection
			? $existing->get_value()
			: null;

		// Editing a connection must not change how it authenticates. A form that omits
		// the field means "unchanged", not "use the primary path": silently downgrading a
		// signed-in connection to client credentials discards its grant, which cannot be
		// recovered without sending the administrator back to Salesforce.
		$flow = self::chosen_flow(
			$this->post_text( 'auth_flow' ),
			null === $current ? Connection::FLOW_CLIENT_CREDENTIALS : $current->get_auth_flow()
		);

		$attributes = array(
			'label'        => $this->post_text( 'label' ),
			'environment'  => Connection::ENVIRONMENT_SANDBOX === $this->post_text( 'environment' )
				? Connection::ENVIRONMENT_SANDBOX
				: Connection::ENVIRONMENT_PRODUCTION,
			'instance_url' => esc_url_raw( $this->post_text( 'instance_url' ) ),
			'api_version'  => $this->post_text( 'api_version' ),
			// The flow is a real choice rather than a constant: Web-to-Lead connections
			// carry no credentials, and the signed-in flow carries a grant instead of a
			// secret. Anything unrecognised falls back to the primary path rather than
			// being trusted -- this value arrives from a form.
			'auth_flow'    => $flow,
			'app_type'     => self::app_type_for( $flow ),
			'client_id'    => $this->post_text( 'client_id' ),
			'org_id'       => $this->post_text( 'org_id' ),
			'notify_email' => sanitize_email( $this->post_text( 'notify_email' ) ),
			'status'       => Connection::STATUS_UNVERIFIED,
		);

		if ( null !== $current ) {
			$attributes['id']          = $current->get_id();
			$attributes['external_id'] = $current->get_external_id();
			$attributes['created_at']  = $current->get_created_at();
			// For a credentialed connection the org id is discovered from Salesforce on
			// verification and is not a thing to type. A Web-to-Lead connection has no
			// verification, so its org id is typed, and can be corrected here.
			$posted_org_id        = $this->post_text( 'org_id' );
			$attributes['org_id'] = Connection::FLOW_WEB_TO_LEAD === $flow && '' !== $posted_org_id
				? $posted_org_id
				: $current->get_org_id();

			$attributes['last_verified_at'] = $current->get_last_verified_at();

			// An empty secret field means "leave it alone", because the stored one
			// is never rendered back for the browser to resubmit.
			$attributes['client_secret'] = $current->get_client_secret();

			// Nor is the grant on the form, so it has to be carried explicitly. Without
			// this an edit writes empty tokens over a working connection, and for the
			// signed-in flow the refresh token is the whole connection.
			$attributes['access_token']     = $current->get_access_token();
			$attributes['refresh_token']    = $current->get_refresh_token();
			$attributes['token_expires_at'] = $current->get_token_expires_at();
		}

		$secret = $this->post_text( 'client_secret' );

		if ( '' !== $secret ) {
			$attributes['client_secret'] = $secret;
		}

		// A different host is a different org, and the stored secret and grant belong
		// to the old one. Carrying them to the new host would post the old org's
		// credentials to whatever the new address is -- so they are dropped, and the
		// client credentials flow asks for the secret again. This is what makes "the
		// secret is never displayed again" true for whoever edits the connection, not
		// only for bystanders.
		if ( null !== $current && self::host_changed( $current->get_instance_url(), (string) $attributes['instance_url'] ) ) {
			$attributes['access_token']     = '';
			$attributes['refresh_token']    = '';
			$attributes['token_expires_at'] = null;

			if ( '' === $secret ) {
				$attributes['client_secret'] = '';

				if ( Connection::FLOW_CLIENT_CREDENTIALS === $flow ) {
					$this->redirect( 'host_changed_needs_secret' );

					return;
				}
			}
		}

		// Web-to-Lead identifies the org by its id and nothing else, and feeds take
		// that id from the connection, so a Web-to-Lead connection without one can
		// deliver nothing. Refused here rather than discovered per submission.
		if ( Connection::FLOW_WEB_TO_LEAD === $flow && '' === trim( (string) $attributes['org_id'] ) ) {
			$this->redirect( 'web_to_lead_needs_org_id' );

			return;
		}

		$saved = $this->connections->save( new Connection( $attributes ) );

		// In the wizard, saving is not the end of anything: the next question is
		// whether Salesforce accepts it, and leaving somebody on a list to work out
		// that testing is a separate action they have to find is how a setup gets
		// abandoned half configured.
		if ( isset( $_POST['wizard'] ) && $saved->is_ok() ) {
			wp_safe_redirect(
				$this->step_url(
					'test',
					array( 'connection' => (int) $saved->get_value() )
				)
			);
			exit;
		}

		$this->redirect( $saved->is_ok() ? 'saved' : $saved->get_error_code() );
	}

	/**
	 * Test a connection against Salesforce.
	 *
	 * @return void
	 */
	public function handle_test(): void {
		$this->require_edit_capability();
		check_admin_referer( self::ACTION_TEST );

		$id     = isset( $_POST['connection'] ) && is_numeric( $_POST['connection'] ) ? (int) $_POST['connection'] : 0;
		$loaded = $this->connections->get( $id );

		if ( $loaded->is_error() ) {
			$this->redirect( $loaded->get_error_code() );

			return;
		}

		$connection = $loaded->get_value();

		if ( ! $connection instanceof Connection ) {
			$this->redirect( 'not_found' );

			return;
		}

		$provider = $this->providers->for_connection( $connection );

		if ( null === $provider ) {
			$this->redirect( 'auth_flow_unsupported' );

			return;
		}

		$verified = $provider->verify( $connection );

		if ( $verified->is_error() ) {
			$this->connections->set_status( $id, Connection::STATUS_ERROR );

			if ( isset( $_POST['wizard'] ) ) {
				$context = $verified->get_context();

				wp_safe_redirect(
					$this->step_url(
						'test',
						array(
							'connection' => $id,
							'result'     => $verified->get_error_code(),
							// The verbatim description is what distinguishes causes that
							// share an error code, so it travels to the screen that has
							// to tell them apart.
							'detail'     => isset( $context['error_description'] ) && is_string( $context['error_description'] )
								? $context['error_description']
								: $verified->get_error_message(),
						)
					)
				);
				exit;
			}

			$this->redirect( $verified->get_error_code(), $verified->get_error_message() );

			return;
		}

		$details = $verified->get_value();
		$org_id  = is_array( $details ) && isset( $details['org_id'] ) && is_string( $details['org_id'] )
			? $details['org_id']
			: null;

		$this->connections->set_status( $id, Connection::STATUS_ACTIVE, $org_id );

		$this->discover_api_version( $id );

		if ( isset( $_POST['wizard'] ) ) {
			wp_safe_redirect(
				$this->step_url(
					'test',
					array(
						'connection' => $id,
						'result'     => 'verified',
					)
				)
			);
			exit;
		}

		$this->redirect( 'verified' );
	}

	/**
	 * Send an administrator to Salesforce to approve access.
	 *
	 * The cookie is set here rather than inside the flow because writing a cookie is a
	 * header side effect, and keeping it out of the flow is what makes the whole
	 * exchange testable without a browser.
	 *
	 * @return void
	 */
	public function handle_connect(): void {
		$this->require_edit_capability();
		check_admin_referer( self::ACTION_CONNECT );

		$id = isset( $_POST['connection'] ) && is_numeric( $_POST['connection'] ) ? (int) $_POST['connection'] : 0;

		// Salesforce will not redirect to a plain http callback, and neither should we
		// send a grant over one. Saying so here beats a rejection from Salesforce that
		// names nothing an administrator can act on.
		if ( ! is_ssl() ) {
			$this->redirect( 'insecure_site' );

			return;
		}

		$loaded = $this->connections->get( $id );

		if ( $loaded->is_error() ) {
			$this->redirect( $loaded->get_error_code() );

			return;
		}

		$connection = $loaded->get_value();

		if ( ! $connection instanceof Connection ) {
			$this->redirect( 'not_found' );

			return;
		}

		$started = $this->oauth->authorize_url( $connection, self::callback_url() );

		if ( $started->is_error() ) {
			$this->redirect( $started->get_error_code(), $started->get_error_message() );

			return;
		}

		$session = $started->get_value();

		self::write_session_cookie( (string) $session['key'] );

		// Deliberately wp_redirect() and not wp_safe_redirect(): the destination is
		// Salesforce, which is by definition not a host on our allowlist. It is built
		// from the connection's own stored address, not from request input.
		wp_redirect( $session['url'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- External by design; see above.
		exit;
	}

	/**
	 * Receive the callback from Salesforce and finish the exchange.
	 *
	 * **On the missing nonce.** Every other admin action here checks one. This request
	 * is issued by Salesforce, to a callback address registered on the External Client
	 * App, so we cannot put a nonce in it -- a per-request URL would not match the
	 * registered address. The `state` parameter does that job instead: it is generated
	 * from `random_bytes(32)`, held server-side, tied to an HttpOnly cookie, compared
	 * with `hash_equals()` and destroyed on first use. That is what the OAuth spec
	 * requires it for and it is strictly stronger than a nonce here, because it also
	 * proves the response belongs to the request that started it.
	 *
	 * The capability check is unchanged and still applies.
	 *
	 * @return void
	 */
	public function handle_oauth_callback(): void {
		$this->require_edit_capability();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- See the note above: the OAuth state parameter is the CSRF control for this request, checked in handle_callback().
		$query = array(
			'code'              => isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '',
			'state'             => isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '',
			'error'             => isset( $_GET['error'] ) ? sanitize_text_field( wp_unslash( $_GET['error'] ) ) : '',
			'error_description' => isset( $_GET['error_description'] ) ? sanitize_text_field( wp_unslash( $_GET['error_description'] ) ) : '',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$cookie = isset( $_COOKIE[ AuthorizationSession::COOKIE ] )
			? sanitize_text_field( wp_unslash( $_COOKIE[ AuthorizationSession::COOKIE ] ) )
			: null;

		$result = $this->oauth->handle_callback( $query, $cookie );

		self::clear_session_cookie();

		if ( $result->is_error() ) {
			wp_safe_redirect(
				$this->step_url(
					'test',
					array(
						'result' => $result->get_error_code(),
						'detail' => $result->get_error_message(),
					)
				)
			);
			exit;
		}

		$connection = $result->get_value();
		$id         = $connection instanceof Connection ? (int) $connection->get_id() : 0;

		if ( $id > 0 ) {
			$this->discover_api_version( $id );
		}

		wp_safe_redirect(
			$this->step_url(
				'test',
				array(
					'connection' => $id,
					'result'     => 'verified',
				)
			)
		);
		exit;
	}

	/**
	 * Ask the org which API versions it supports, and store the highest.
	 *
	 * Connect time is the only moment we are certain to hold a working token and the
	 * administrator is watching, so it is where the question gets asked. A failure
	 * here is not a connection failure -- the credentials just worked -- so it falls
	 * back to the constant, loudly, rather than failing the connection.
	 *
	 * The connection is re-fetched through `get()` rather than `find()` because
	 * discovery needs a token, a token needs the client secret, and `find()`
	 * deliberately does not decrypt. That distinction has caught this codebase before.
	 *
	 * @param int $id Connection id.
	 * @return void
	 */
	private function discover_api_version( int $id ): void {
		$loaded = $this->connections->get( $id );

		if ( $loaded->is_error() ) {
			return;
		}

		$connection = $loaded->get_value();

		if ( ! $connection instanceof Connection ) {
			return;
		}

		$provider = $this->providers->for_connection( $connection );

		if ( null === $provider ) {
			return;
		}

		$discovered = $this->versions->highest( $connection, $provider );

		if ( $discovered->is_ok() ) {
			$this->connections->store_api_version( $id, (string) $discovered->get_value() );

			return;
		}

		$this->logger->warning(
			'Could not discover the Salesforce API version; falling back to the bundled default.',
			array(
				'connection_id' => $id,
				'code'          => $discovered->get_error_code(),
				'fallback'      => defined( 'LBSF_DEFAULT_API_VERSION' ) ? (string) constant( 'LBSF_DEFAULT_API_VERSION' ) : '',
			)
		);
	}

	/**
	 * Which kind of Salesforce app a connection on this flow was built against.
	 *
	 * Recorded, never detected. Salesforce sends nothing that distinguishes a
	 * Connected App from an External Client App, so the only honest source for this
	 * is what Oddeven Lead Routing itself just walked somebody through.
	 *
	 * @param string $flow One of the Connection::FLOW_* constants.
	 * @return string One of the Connection::APP_* constants.
	 */
	private static function app_type_for( string $flow ): string {
		if ( Connection::FLOW_WEB_TO_LEAD === $flow ) {
			return Connection::APP_NONE;
		}

		// Recorded, not detected. The wizard's walkthrough builds an External Client
		// App, so a connection created through it is one -- that is a fact about what
		// Oddeven Lead Routing just told somebody to do, not an inference from Salesforce, which
		// says nothing on the subject.
		return Connection::APP_EXTERNAL_CLIENT;
	}

	/**
	 * Resolve a posted auth flow against the flows that exist.
	 *
	 * An allowlist, not a cast. `auth_flow` decides which provider authenticates a
	 * connection and therefore what credentials are read, so an unrecognised value
	 * falls back to the primary path rather than being stored and acted on.
	 *
	 * @param string $posted   Value from the form.
	 * @param string $fallback Flow to keep when the form posted nothing usable.
	 * @return string One of the Connection::FLOW_* constants.
	 */
	private static function chosen_flow( string $posted, string $fallback = Connection::FLOW_CLIENT_CREDENTIALS ): string {
		$known = array(
			Connection::FLOW_WEB_TO_LEAD,
			Connection::FLOW_WEB_SERVER,
			Connection::FLOW_CLIENT_CREDENTIALS,
		);

		return in_array( $posted, $known, true ) ? $posted : $fallback;
	}

	/**
	 * The callback address registered on the External Client App.
	 *
	 * @return string
	 */
	public static function callback_url(): string {
		return admin_url( 'admin-post.php?action=' . AuthorizationCodeFlow::CALLBACK_ACTION );
	}

	/**
	 * Store the in-flight session key in a short-lived, script-inaccessible cookie.
	 *
	 * @param string $key Transient key.
	 * @return void
	 */
	private static function write_session_cookie( string $key ): void {
		if ( headers_sent() ) {
			return;
		}

		setcookie(
			AuthorizationSession::COOKIE,
			$key,
			array(
				'expires'  => time() + AuthorizationSession::TTL,
				'path'     => wp_parse_url( admin_url(), PHP_URL_PATH ),
				'secure'   => true,
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Remove the session cookie, whatever the outcome was.
	 *
	 * @return void
	 */
	private static function clear_session_cookie(): void {
		if ( headers_sent() ) {
			return;
		}

		setcookie(
			AuthorizationSession::COOKIE,
			'',
			array(
				'expires'  => time() - 3600,
				'path'     => wp_parse_url( admin_url(), PHP_URL_PATH ),
				'secure'   => true,
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Delete a connection.
	 *
	 * @return void
	 */
	public function handle_delete(): void {
		$this->require_edit_capability();
		check_admin_referer( self::ACTION_DELETE );

		$id = isset( $_POST['connection'] ) && is_numeric( $_POST['connection'] ) ? (int) $_POST['connection'] : 0;

		if ( $id > 0 ) {
			$this->connections->delete( $id );
		}

		$this->redirect( 'deleted' );
	}

	/**
	 * A URL for one step of the wizard.
	 *
	 * @param string               $step   Step key.
	 * @param array<string, mixed> $extra Additional query arguments.
	 * @return string
	 */
	private function step_url( string $step, array $extra = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::SLUG,
					'step' => $step,
				),
				$extra
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * The wizard.
	 *
	 * One decision per screen, in the order somebody actually makes them: what kind of
	 * connection, then its details, then does it work. The previous version asked for
	 * all of it on one form including a choice between two integration architectures,
	 * which is a reasonable question to put to a developer and an unreasonable one to
	 * put to whoever runs the marketing site.
	 *
	 * Every step is a real URL and a real form post, so the whole thing works with
	 * script disabled and the browser back button behaves.
	 *
	 * @param string $step    Current step.
	 * @param string $method  Chosen method.
	 * @param int    $test_id Connection being tested, at the test step.
	 * @return void
	 */
	private function render_wizard( string $step, string $method, int $test_id ): void {
		$this->render_steps( $step );

		switch ( $step ) {
			case 'details':
				$this->render_step_details( $method );
				break;

			case 'test':
				$this->render_step_test( $test_id );
				break;

			case 'method':
			default:
				$this->render_step_method();
				break;
		}
	}

	/**
	 * Where we are in the sequence.
	 *
	 * @param string $current Current step.
	 * @return void
	 */
	private function render_steps( string $current ): void {
		$steps = array(
			'method'  => __( 'Choose a method', 'oddeven-lead-routing-for-salesforce' ),
			'details' => __( 'Enter details', 'oddeven-lead-routing-for-salesforce' ),
			'test'    => __( 'Test it', 'oddeven-lead-routing-for-salesforce' ),
		);

		$position = array_search( $current, array_keys( $steps ), true );
		$position = false === $position ? 0 : (int) $position;
		$index    = 0;

		echo '<ol style="display:flex;gap:2em;list-style:none;margin:1em 0 2em;padding:0">';

		foreach ( $steps as $key => $label ) {
			$state = $index < $position
				? __( 'done', 'oddeven-lead-routing-for-salesforce' )
				: ( $index === $position ? __( 'current step', 'oddeven-lead-routing-for-salesforce' ) : __( 'to do', 'oddeven-lead-routing-for-salesforce' ) );

			printf(
				'<li%1$s>%2$d. %3$s <span class="screen-reader-text">(%4$s)</span></li>',
				$index === $position ? ' style="font-weight:600"' : ' style="color:#646970"',
				(int) $index + 1,
				esc_html( $label ),
				esc_html( $state )
			);

			++$index;
		}

		echo '</ol>';
	}

	/**
	 * Step one: what kind of connection.
	 *
	 * Framed by what each one gets you, not by which OAuth flow it uses. The trade-off
	 * is stated plainly, including the part that costs us the sale -- Web-to-Lead cannot
	 * confirm anything -- because someone choosing it should know that before their
	 * leads depend on it, not afterwards.
	 *
	 * @return void
	 */
	private function render_step_method(): void {
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';
		echo '<input type="hidden" name="step" value="details">';

		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Connection method', 'oddeven-lead-routing-for-salesforce' ) . '</legend>';

		echo '<div class="card" style="max-width:44em;margin:0 0 1em"><label style="display:block;cursor:pointer">';
		echo '<input type="radio" name="method" value="full" checked> ';
		echo '<strong>' . esc_html__( 'Full integration', 'oddeven-lead-routing-for-salesforce' ) . '</strong> ';
		echo '<span class="description">' . esc_html__( '(recommended)', 'oddeven-lead-routing-for-salesforce' ) . '</span>';
		echo '<p style="margin:.5em 0 0">' . esc_html__( 'Send to any Salesforce object, including your own custom ones. Salesforce confirms each record it creates, so this screen can show you the record and tell you when something did not arrive.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
		echo '<p class="description" style="margin:.5em 0 0">' . esc_html__( 'Needs a Salesforce administrator to create an External Client App. About ten minutes, and the next screen walks through it.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
		echo '</label></div>';

		echo '<div class="card" style="max-width:44em;margin:0 0 1em"><label style="display:block;cursor:pointer">';
		echo '<input type="radio" name="method" value="signin"> ';
		echo '<strong>' . esc_html__( 'Full integration, signed in as you', 'oddeven-lead-routing-for-salesforce' ) . '</strong>';
		echo '<p style="margin:.5em 0 0">' . esc_html__( 'The same reach as the recommended method — any object, and Salesforce confirms every record — but you approve it by signing in to Salesforce yourself instead of an administrator setting up a dedicated user.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
		echo '<p class="description" style="margin:.5em 0 0">' . esc_html__( 'The trade: your forms send data as you. If your Salesforce account is deactivated, or you change your password where the org requires it, delivery stops until somebody signs in again. A dedicated user does not have that problem, which is why the first option is the recommended one.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
		echo '</label></div>';

		echo '<div class="card" style="max-width:44em;margin:0 0 1em"><label style="display:block;cursor:pointer">';
		echo '<input type="radio" name="method" value="basic"> ';
		echo '<strong>' . esc_html__( 'Basic', 'oddeven-lead-routing-for-salesforce' ) . '</strong>';
		echo '<p style="margin:.5em 0 0">' . esc_html__( 'Leads only, and no Salesforce administrator needed — you only need your organisation id.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
		echo '<p class="description" style="margin:.5em 0 0">' . esc_html__( 'Salesforce accepts these submissions without saying whether it created anything, so Oddeven Lead Routing cannot confirm delivery and will never claim to. If a record is rejected, the only way to find out is the failure notification email set up on the next screen.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
		echo '</label></div>';

		echo '</fieldset>';

		submit_button( __( 'Continue', 'oddeven-lead-routing-for-salesforce' ), 'primary', '', false );
		printf(
			' <a class="button" href="%1$s">%2$s</a>',
			esc_url( add_query_arg( 'page', self::SLUG, admin_url( 'admin.php' ) ) ),
			esc_html__( 'Cancel', 'oddeven-lead-routing-for-salesforce' )
		);

		echo '</form>';
	}

	/**
	 * Step two: the details, which differ entirely by method.
	 *
	 * @param string $method Chosen method.
	 * @return void
	 */
	private function render_step_details( string $method ): void {
		$basic  = 'basic' === $method;
		$signin = 'signin' === $method;

		if ( $signin ) {
			$flow = Connection::FLOW_WEB_SERVER;
		} elseif ( $basic ) {
			$flow = Connection::FLOW_WEB_TO_LEAD;
		} else {
			$flow = Connection::FLOW_CLIENT_CREDENTIALS;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION_SAVE );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_SAVE ) . '">';
		echo '<input type="hidden" name="wizard" value="1">';
		echo '<input type="hidden" name="auth_flow" value="' . esc_attr( $flow ) . '">';

		echo '<table class="form-table"><tbody>';

		$this->render_text_row( 'label', __( 'Name this connection', 'oddeven-lead-routing-for-salesforce' ), '', __( 'Anything that will mean something to you later, like "Marketing Salesforce".', 'oddeven-lead-routing-for-salesforce' ) );
		$this->render_environment_row( Connection::ENVIRONMENT_PRODUCTION );

		if ( $basic ) {
			$this->render_text_row(
				'org_id',
				__( 'Salesforce organisation id', 'oddeven-lead-routing-for-salesforce' ),
				'',
				__( 'In Salesforce: Setup → Company Information → Organization ID. It starts with 00D.', 'oddeven-lead-routing-for-salesforce' )
			);
			$this->render_text_row(
				'notify_email',
				__( 'Salesforce failure notifications', 'oddeven-lead-routing-for-salesforce' ),
				(string) get_option( 'admin_email', '' ),
				__( 'Salesforce never reports back on this method, so an address here is the only way to learn that it rejected something: Salesforce emails a report of every post to it, successes as well as rejections, and the lead is still created. Leave blank to switch it off.', 'oddeven-lead-routing-for-salesforce' )
			);
		} else {
			$this->render_text_row(
				'instance_url',
				__( 'Your Salesforce address', 'oddeven-lead-routing-for-salesforce' ),
				'',
				__( 'The address in your browser when you are signed in, like https://yourcompany.my.salesforce.com — not login.salesforce.com.', 'oddeven-lead-routing-for-salesforce' )
			);
			$this->render_text_row( 'client_id', __( 'Consumer key', 'oddeven-lead-routing-for-salesforce' ), '' );

			echo '<tr><th scope="row"><label for="lbsf-client-secret">' . esc_html__( 'Consumer secret', 'oddeven-lead-routing-for-salesforce' ) . '</label></th><td>';
			echo '<input type="password" class="regular-text" id="lbsf-client-secret" name="client_secret" autocomplete="new-password" value="">';
			echo '<p class="description">' . esc_html__( 'Stored encrypted, and never shown again.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
			echo '</td></tr>';

			if ( $signin ) {
				echo '<tr><th scope="row">' . esc_html__( 'Callback address', 'oddeven-lead-routing-for-salesforce' ) . '</th><td>';
				echo '<code style="user-select:all">' . esc_html( self::callback_url() ) . '</code>';
				echo '<p class="description">' . esc_html__( 'Paste this into the External Client App under OAuth Settings, as the Callback URL. Salesforce refuses the sign-in if it does not match exactly.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
				echo '</td></tr>';
			}
		}

		echo '</tbody></table>';

		if ( ! $basic ) {
			$this->render_setup_help( $signin );
		}

		submit_button( __( 'Save and test', 'oddeven-lead-routing-for-salesforce' ), 'primary', '', false );
		printf(
			' <a class="button" href="%1$s">%2$s</a>',
			esc_url( $this->step_url( 'method' ) ),
			esc_html__( 'Back', 'oddeven-lead-routing-for-salesforce' )
		);

		echo '</form>';
	}

	/**
	 * The setup walkthrough, inline and expandable.
	 *
	 * Inline rather than a link, because a link to documentation is a link somebody
	 * loses at the moment they need it. Every step here corresponds to a failure that
	 * actually happened while connecting a real org, in the order they happened.
	 *
	 * **The two methods need differently configured apps, so they get different
	 * instructions.** One list served both until somebody walked it: it told the
	 * sign-in path to point the callback at https://localhost, contradicting the
	 * callback address printed directly above it, and to enable a flow that path never
	 * uses. Following it could not produce a working connection.
	 *
	 * @param bool $signin Whether this is the browser sign-in method.
	 * @return void
	 */
	private function render_setup_help( bool $signin ): void {
		$steps = $signin ? self::signin_setup_steps() : self::client_credentials_setup_steps();

		echo '<details style="max-width:46em;margin:1em 0;padding:1em;border:1px solid #c3c4c7;background:#fff">';
		echo '<summary style="cursor:pointer;font-weight:600">' . esc_html__( 'How to create the External Client App in Salesforce', 'oddeven-lead-routing-for-salesforce' ) . '</summary>';

		echo '<ol style="margin:1em 0 0 1.5em">';

		foreach ( $steps as $line ) {
			echo '<li style="margin-bottom:.6em">' . esc_html( $line ) . '</li>';
		}

		echo '</ol></details>';
	}

	/**
	 * Steps for the recommended method, where the app authenticates as itself.
	 *
	 * @return array<int, string>
	 */
	private static function client_credentials_setup_steps(): array {
		return array(
			__( 'Setup → External Client App Manager → New External Client App. Give it a name and your email.', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Under Settings → OAuth Settings, enable OAuth. Set the callback URL to https://localhost — the client credentials flow never uses it, but the field is required.', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Add the scope "Manage user data via APIs (api)". That one is enough.', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Still under Settings, tick "Enable Client Credentials Flow". Save, then reload the page and check it is still ticked.', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Go to the Policies tab, edit it, and tick "Enable Client Credentials Flow" there as well. Enabling it in only one of the two places is the single most common reason connections fail.', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Set "Run As" to the user Salesforce should act as. This field wants the Salesforce username, not the email address — they usually look identical, and a username that does not exist is reported as "Enter a valid execution user".', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Give that user permission to create the records you need, through a permission set. Check the permission set is assigned to them; adding it to the app is a separate step from assigning it.', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Set IP Relaxation to "Relax IP restrictions", unless you can guarantee this site’s outbound IP address never changes.', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Copy the Consumer Key and Consumer Secret from Settings → OAuth Settings, and wait two to ten minutes before testing. Salesforce caches app changes, so an immediate test can fail on a correct setup.', 'oddeven-lead-routing-for-salesforce' ),
		);
	}

	/**
	 * Steps for the browser sign-in method.
	 *
	 * Three of these have no counterpart in the recommended method, and each one stops
	 * delivery if it is missed: the callback has to match exactly, the refresh_token
	 * scope is what makes the grant outlive the browser session, and the org's refresh
	 * token policy can expire that grant on a schedule nothing in WordPress can see.
	 *
	 * @return array<int, string>
	 */
	private static function signin_setup_steps(): array {
		return array(
			__( 'Setup → External Client App Manager → New External Client App. Give it a name and your email.', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Under Settings → OAuth Settings, enable OAuth. Set the callback URL to the callback address shown above, exactly as it appears — Salesforce compares it character for character and refuses the sign-in on any difference.', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Add two scopes: "Manage user data via APIs (api)", and "Perform requests at any time (refresh_token, offline_access)". Without the second, signing in appears to work and delivery stops as soon as the first token expires.', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Leave "Enable Client Credentials Flow" switched off, and ignore the "Run As" field. This method acts as the person who signs in, so there is no dedicated user to nominate.', 'oddeven-lead-routing-for-salesforce' ),
			__( 'On the Policies tab, check the refresh token policy. "Immediately expire refresh token" stops delivery the moment the browser session ends, and "Expire refresh token if not used for" needs a window longer than your quietest period, or a slow fortnight disconnects it.', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Make sure the Salesforce account you sign in with can create the records you need. Delivery acts as that person, so their permissions are the ones that apply — not yours, if they differ.', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Set IP Relaxation to "Relax IP restrictions", unless you can guarantee this site’s outbound IP address never changes.', 'oddeven-lead-routing-for-salesforce' ),
			__( 'Copy the Consumer Key and Consumer Secret from Settings → OAuth Settings, and wait two to ten minutes before signing in. Salesforce caches app changes, so an immediate attempt can fail on a correct setup.', 'oddeven-lead-routing-for-salesforce' ),
		);
	}

	/**
	 * Step three: does it work.
	 *
	 * @param int $id Connection id.
	 * @return void
	 */
	private function render_step_test( int $id ): void {
		$connection = $id > 0 ? $this->connections->find( $id ) : null;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading the outcome of the sign-in that was just refused.
		$outcome = isset( $_GET['result'] ) && is_string( $_GET['result'] ) ? sanitize_key( wp_unslash( $_GET['result'] ) ) : '';

		if ( null === $connection ) {
			// A refused sign-in cannot always name its connection. The id lives in the
			// short-lived record that the session cookie keys, so a callback arriving
			// without that cookie has no way to say which connection was being authorized.
			// Reporting the refusal is the useful thing; reporting that a connection has
			// vanished is both alarming and untrue, and sends the reader to the wrong screen.
			if ( '' !== $outcome ) {
				$this->render_test_failure();

				printf(
					'<p><a class="button button-secondary" href="%1$s">%2$s</a></p>',
					esc_url( add_query_arg( 'page', self::SLUG, admin_url( 'admin.php' ) ) ),
					esc_html__( 'Back to connections', 'oddeven-lead-routing-for-salesforce' )
				);

				return;
			}

			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'That connection no longer exists.', 'oddeven-lead-routing-for-salesforce' ) . '</p></div>';

			return;
		}

		if ( $connection->is_credential_free() ) {
			echo '<div class="notice notice-success inline" style="padding:1em 1.5em"><p><strong>';
			esc_html_e( 'Connection saved.', 'oddeven-lead-routing-for-salesforce' );
			echo '</strong></p><p>';
			esc_html_e( 'There is nothing to test on this method: Salesforce accepts submissions without signing in, and answers the same way whether or not it created a record. Connect a form, put it in Test Mode, and check the payload before going live.', 'oddeven-lead-routing-for-salesforce' );
			echo '</p></div>';

			$this->render_wizard_done();

			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading the outcome of the test that was just run.
		$result = isset( $_GET['result'] ) && is_string( $_GET['result'] ) ? sanitize_key( wp_unslash( $_GET['result'] ) ) : '';

		if ( 'verified' === $result ) {
			echo '<div class="notice notice-success inline" style="padding:1em 1.5em"><p><strong>';
			esc_html_e( 'Salesforce accepted these credentials. The connection is working.', 'oddeven-lead-routing-for-salesforce' );
			echo '</strong></p></div>';

			$this->render_wizard_done();

			return;
		}

		if ( '' !== $result ) {
			$this->render_test_failure();
		}

		if ( Connection::FLOW_WEB_SERVER === $connection->get_auth_flow() ) {
			$this->render_signin_prompt( $id );

			return;
		}

		echo '<p>' . esc_html__( 'The connection is saved. Test it now to check Salesforce accepts it.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION_TEST );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_TEST ) . '">';
		echo '<input type="hidden" name="connection" value="' . esc_attr( (string) $id ) . '">';
		echo '<input type="hidden" name="wizard" value="1">';
		submit_button( __( 'Test connection', 'oddeven-lead-routing-for-salesforce' ), 'primary', '', false );
		echo '</form>';
	}

	/**
	 * Ask the administrator to approve access in Salesforce.
	 *
	 * A form post rather than a link, because this starts a state-changing exchange
	 * and therefore needs a nonce, and because it must work with script disabled.
	 *
	 * @param int $id Connection id.
	 * @return void
	 */
	private function render_signin_prompt( int $id ): void {
		echo '<p>' . esc_html__( 'The connection is saved. The last step is to sign in to Salesforce and approve access.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';

		if ( ! is_ssl() ) {
			echo '<div class="notice notice-error inline" style="padding:1em 1.5em"><p><strong>';
			esc_html_e( 'This site is not served over https, so Salesforce will not sign in to it.', 'oddeven-lead-routing-for-salesforce' );
			echo '</strong></p><p>';
			esc_html_e( 'Salesforce refuses to return a grant to a plain http address. Serve the admin over https, or use the recommended method instead, which needs no browser sign-in.', 'oddeven-lead-routing-for-salesforce' );
			echo '</p></div>';

			return;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION_CONNECT );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_CONNECT ) . '">';
		echo '<input type="hidden" name="connection" value="' . esc_attr( (string) $id ) . '">';
		submit_button( __( 'Sign in to Salesforce', 'oddeven-lead-routing-for-salesforce' ), 'primary', '', false );
		echo '</form>';

		echo '<p class="description" style="max-width:44em">';
		esc_html_e( 'You will be sent to Salesforce to sign in and approve access, then returned here. Oddeven Lead Routing stores the resulting grant encrypted and never sees your password.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p>';
	}

	/**
	 * Explain a failed test in the wizard.
	 *
	 * @return void
	 */
	private function render_test_failure(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Rendering the outcome of a test already performed.
		$code   = isset( $_GET['result'] ) && is_string( $_GET['result'] ) ? sanitize_key( wp_unslash( $_GET['result'] ) ) : '';
		$detail = isset( $_GET['detail'] ) && is_string( $_GET['detail'] ) ? sanitize_text_field( wp_unslash( $_GET['detail'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$explained = ConnectionErrorExplainer::explain(
			Result::fail( $code, $detail, array( 'error_description' => $detail ) )
		);

		echo '<div class="notice notice-error inline" style="padding:1em 1.5em"><p><strong>';
		echo esc_html( (string) $explained['title'] );
		echo '</strong></p><p>' . esc_html( (string) $explained['detail'] ) . '</p>';

		// Only quote Salesforce when Salesforce spoke. For a refusal we made ourselves
		// the detail is our own sentence, so attributing it would both repeat the line
		// above and put our words in the mouth of an org that was never asked.
		if ( '' !== $detail && empty( $explained['local'] ) ) {
			echo '<p class="description">';
			printf(
				/* translators: %s: verbatim message from Salesforce. */
				esc_html__( 'Salesforce said: %s', 'oddeven-lead-routing-for-salesforce' ),
				esc_html( $detail )
			);
			echo '</p>';
		}

		echo '</div>';
	}

	/**
	 * What to do once a connection works.
	 *
	 * @return void
	 */
	private function render_wizard_done(): void {
		echo '<p>';
		printf(
			'<a class="button button-primary" href="%1$s">%2$s</a> ',
			esc_url(
				add_query_arg(
					array(
						'page'   => FeedsPage::SLUG,
						'action' => 'new',
					),
					admin_url( 'admin.php' )
				)
			),
			esc_html__( 'Connect a form', 'oddeven-lead-routing-for-salesforce' )
		);
		printf(
			'<a class="button" href="%1$s">%2$s</a>',
			esc_url( add_query_arg( 'page', self::SLUG, admin_url( 'admin.php' ) ) ),
			esc_html__( 'Back to connections', 'oddeven-lead-routing-for-salesforce' )
		);
		echo '</p>';
	}

	/**
	 * The health view for one connection.
	 *
	 * Reading it needs `lbsf_read_connections` and no more. It exposes no secret, and
	 * the person who watches whether leads are arriving is routinely not the person
	 * trusted with the client secret -- which is the whole reason those are separate
	 * capabilities.
	 *
	 * @param int $id Connection id.
	 * @return void
	 */
	private function render_health( int $id ): void {
		$loaded = $this->connections->get( $id );

		$connection = $loaded->is_ok() ? $loaded->get_value() : null;

		if ( ! $connection instanceof Connection ) {
			echo '<h1>' . esc_html__( 'Connection health', 'oddeven-lead-routing-for-salesforce' ) . '</h1>';
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'That connection no longer exists.', 'oddeven-lead-routing-for-salesforce' ) . '</p></div>';

			return;
		}

		echo '<h1 class="wp-heading-inline">';
		printf(
			/* translators: %s: connection label. */
			esc_html__( 'Health: %s', 'oddeven-lead-routing-for-salesforce' ),
			esc_html( $connection->get_label() )
		);
		echo '</h1>';

		printf(
			' <a class="page-title-action" href="%1$s">%2$s</a>',
			esc_url( add_query_arg( 'page', self::SLUG, admin_url( 'admin.php' ) ) ),
			esc_html__( 'Back to connections', 'oddeven-lead-routing-for-salesforce' )
		);

		echo '<hr class="wp-header-end">';

		$report = $this->health->report( $connection );

		echo '<table class="widefat striped" style="max-width:56em"><tbody>';

		$this->render_health_row( __( 'Sign-in method', 'oddeven-lead-routing-for-salesforce' ), $report['flow'] );
		$this->render_health_row( __( 'Salesforce app', 'oddeven-lead-routing-for-salesforce' ), $report['app'] );
		$this->render_health_row( __( 'Access token', 'oddeven-lead-routing-for-salesforce' ), $report['token'] );
		$this->render_health_row( __( 'Last delivery', 'oddeven-lead-routing-for-salesforce' ), $report['last_delivery'] );
		$this->render_health_row( __( 'API version', 'oddeven-lead-routing-for-salesforce' ), $report['api_version'] );
		$this->render_health_row( __( 'Credential encryption', 'oddeven-lead-routing-for-salesforce' ), $report['key'] );
		$this->render_org_row( $report['org'] );

		echo '</tbody></table>';

		$this->render_deprecations( $report['org'] );

		if ( Capabilities::current_user_can( Capabilities::EDIT_CONNECTIONS ) && ! $connection->is_credential_free() ) {
			echo '<h2>' . esc_html__( 'Check it now', 'oddeven-lead-routing-for-salesforce' ) . '</h2>';
			echo '<p>' . esc_html__( 'Asks Salesforce for a fresh token and then describes the org. That proves the credentials still work, which a stored token does not.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';

			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( self::ACTION_TEST );
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_TEST ) . '">';
			echo '<input type="hidden" name="connection" value="' . esc_attr( (string) $id ) . '">';
			submit_button( __( 'Test connection', 'oddeven-lead-routing-for-salesforce' ), 'secondary', '', false );
			echo '</form>';

			// This screen is where somebody lands when they are working out why delivery
			// stopped, so the cure belongs here rather than only on the list behind it.
			if ( Connection::FLOW_WEB_SERVER === $connection->get_auth_flow() ) {
				echo '<h2>' . esc_html__( 'Reconnect', 'oddeven-lead-routing-for-salesforce' ) . '</h2>';
				echo '<p>' . esc_html__( 'A Salesforce grant can be revoked, or expire under the policy set on the org. Signing in again replaces it and keeps this connection, its settings and every form pointing at it.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';

				printf(
					'<a class="button button-secondary" href="%1$s">%2$s</a>',
					esc_url( $this->step_url( 'test', array( 'connection' => $id ) ) ),
					esc_html__( 'Sign in to Salesforce again', 'oddeven-lead-routing-for-salesforce' )
				);
			}
		}
	}

	/**
	 * One row of the health table.
	 *
	 * The state word carries the meaning and the colour only repeats it, because a
	 * reader who cannot use the colour must lose nothing.
	 *
	 * @param string               $label Row label.
	 * @param array<string, mixed> $item  Reported item.
	 * @return void
	 */
	private function render_health_row( string $label, array $item ): void {
		$state = isset( $item['state'] ) ? (string) $item['state'] : ConnectionHealth::UNKNOWN;

		echo '<tr><th scope="row" style="width:14em">' . esc_html( $label ) . '</th><td>';
		echo '<strong style="color:' . esc_attr( self::state_colour( $state ) ) . '">';
		echo esc_html( self::state_word( $state ) );
		echo '</strong> ' . esc_html( (string) ( $item['label'] ?? '' ) );

		if ( '' !== (string) ( $item['detail'] ?? '' ) ) {
			echo '<p class="description" style="margin:.35em 0 0">' . esc_html( (string) $item['detail'] ) . '</p>';
		}

		echo '</td></tr>';
	}

	/**
	 * The org row, which carries a link to Trust when the instance is known.
	 *
	 * @param array<string, mixed> $org Reported org.
	 * @return void
	 */
	private function render_org_row( array $org ): void {
		$state = isset( $org['state'] ) ? (string) $org['state'] : ConnectionHealth::UNKNOWN;

		echo '<tr><th scope="row">' . esc_html__( 'Salesforce organisation', 'oddeven-lead-routing-for-salesforce' ) . '</th><td>';
		echo '<strong style="color:' . esc_attr( self::state_colour( $state ) ) . '">';
		echo esc_html( self::state_word( $state ) );
		echo '</strong> ' . esc_html( (string) ( $org['label'] ?? '' ) );

		if ( ! empty( $org['sandbox'] ) ) {
			echo ' <span class="description">' . esc_html__( '(sandbox)', 'oddeven-lead-routing-for-salesforce' ) . '</span>';
		}

		if ( ! empty( $org['instance'] ) ) {
			echo '<p style="margin:.35em 0 0">';
			printf(
				/* translators: %s: Salesforce instance name, for example EU45. */
				esc_html__( 'Instance %s.', 'oddeven-lead-routing-for-salesforce' ),
				'<code>' . esc_html( (string) $org['instance'] ) . '</code>'
			);

			if ( ! empty( $org['trust_url'] ) ) {
				printf(
					' <a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
					esc_url( (string) $org['trust_url'] ),
					esc_html__( 'See this organisation&#8217;s maintenance and release schedule on Salesforce Trust', 'oddeven-lead-routing-for-salesforce' )
				);
			}

			echo '</p>';
		}

		if ( '' !== (string) ( $org['detail'] ?? '' ) ) {
			echo '<p class="description" style="margin:.35em 0 0">' . esc_html( (string) $org['detail'] ) . '</p>';
		}

		echo '</td></tr>';
	}

	/**
	 * What Salesforce is retiring, and whether it affects this site.
	 *
	 * The date that matters is per-org and Salesforce moves them, so the org's own
	 * upgrade date is a link to Trust rather than a number printed here. A number
	 * printed here would be wrong for most readers and stale for the rest.
	 *
	 * This panel is about the org and not about Oddeven Lead Routing, which uses neither of the
	 * mechanisms below. That is worth saying plainly: an administrator reading a
	 * retirement notice needs to know whether to act, and here the answer is that other
	 * integrations may need attention and this one does not.
	 *
	 * @param array<string, mixed> $org Reported org.
	 * @return void
	 */
	private function render_deprecations( array $org ): void {
		echo '<h2>' . esc_html__( 'What Salesforce is retiring', 'oddeven-lead-routing-for-salesforce' ) . '</h2>';

		echo '<table class="widefat striped" style="max-width:56em"><tbody>';

		echo '<tr><th scope="row" style="width:14em">' . esc_html__( 'Username-password sign-in', 'oddeven-lead-routing-for-salesforce' ) . '</th><td>';
		echo esc_html__( 'Salesforce switches this off when this organisation is upgraded to Winter &#8217;27. Oddeven Lead Routing has never used it, so this connection is unaffected — but any other integration that signs in with a username, password and security token stops working that day.', 'oddeven-lead-routing-for-salesforce' );
		echo '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'SOAP login()', 'oddeven-lead-routing-for-salesforce' ) . '</th><td>';
		echo esc_html__( 'Retired on 1 June 2027, as announced by Salesforce. Oddeven Lead Routing does not use the SOAP API.', 'oddeven-lead-routing-for-salesforce' );
		echo '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'This organisation&#8217;s upgrade date', 'oddeven-lead-routing-for-salesforce' ) . '</th><td>';

		if ( ! empty( $org['trust_url'] ) ) {
			printf(
				'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
				esc_url( (string) $org['trust_url'] ),
				esc_html__( 'Look it up on Salesforce Trust', 'oddeven-lead-routing-for-salesforce' )
			);
			echo '<p class="description" style="margin:.35em 0 0">' . esc_html__( 'Every organisation upgrades on its own date and Salesforce moves them, so this is a link rather than a date printed here.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
		} else {
			echo esc_html__( 'Oddeven Lead Routing could not determine which Salesforce instance this organisation runs on, so it cannot link to the right schedule. Salesforce Trust lists every instance.', 'oddeven-lead-routing-for-salesforce' );
		}

		echo '</td></tr>';

		echo '</tbody></table>';
	}

	/**
	 * The word that carries a state's meaning.
	 *
	 * @param string $state One of the ConnectionHealth constants.
	 * @return string
	 */
	private static function state_word( string $state ): string {
		$words = array(
			ConnectionHealth::OK      => __( 'OK', 'oddeven-lead-routing-for-salesforce' ),
			ConnectionHealth::WARNING => __( 'Check', 'oddeven-lead-routing-for-salesforce' ),
			ConnectionHealth::PROBLEM => __( 'Problem', 'oddeven-lead-routing-for-salesforce' ),
			ConnectionHealth::UNKNOWN => __( 'Unknown', 'oddeven-lead-routing-for-salesforce' ),
		);

		return $words[ $state ] ?? $words[ ConnectionHealth::UNKNOWN ];
	}

	/**
	 * The colour that repeats a state, never one that carries it alone.
	 *
	 * @param string $state One of the ConnectionHealth constants.
	 * @return string
	 */
	private static function state_colour( string $state ): string {
		$colours = array(
			ConnectionHealth::OK      => '#008a20',
			ConnectionHealth::WARNING => '#996800',
			ConnectionHealth::PROBLEM => '#d63638',
			ConnectionHealth::UNKNOWN => '#646970',
		);

		return $colours[ $state ] ?? $colours[ ConnectionHealth::UNKNOWN ];
	}

	/**
	 * Render the connection list.
	 *
	 * @return void
	 */
	private function render_list(): void {
		$connections = $this->connections->find_all( array( 'limit' => 100 ) );

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Label', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th>' . esc_html__( 'Environment', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th>' . esc_html__( 'Instance', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th>' . esc_html__( 'Key', 'oddeven-lead-routing-for-salesforce' ) . '</th>';
		echo '<th></th></tr></thead><tbody>';

		if ( array() === $connections ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No connections yet. Add one below.', 'oddeven-lead-routing-for-salesforce' ) . '</td></tr>';
		}

		foreach ( $connections as $connection ) {
			$this->render_list_row( $connection );
		}

		echo '</tbody></table>';
	}

	/**
	 * Render one row of the connection list.
	 *
	 * @param Connection $connection Connection to render.
	 * @return void
	 */
	private function render_list_row( Connection $connection ): void {
		$id       = (int) $connection->get_id();
		$can_edit = Capabilities::current_user_can( Capabilities::EDIT_CONNECTIONS );

		echo '<tr>';
		echo '<td><strong>' . esc_html( $connection->get_label() ) . '</strong></td>';
		echo '<td>' . esc_html( $connection->get_environment() ) . '</td>';
		echo '<td>' . esc_html( $connection->get_instance_url() ) . '</td>';
		echo '<td>' . esc_html( $connection->get_status() ) . '</td>';

		echo '<td>';

		echo '<code>' . esc_html( (string) $connection->get_key_fingerprint() ) . '</code>';

		echo '</td><td>';

		// Health first, and available to anyone who can read connections. It is the
		// answer to "is this working", which is the question people arrive with.
		printf(
			'<a class="button button-small" href="%1$s">%2$s</a> ',
			esc_url(
				add_query_arg(
					array(
						'page'       => self::SLUG,
						'action'     => 'health',
						'connection' => $id,
					),
					admin_url( 'admin.php' )
				)
			),
			esc_html__( 'Health', 'oddeven-lead-routing-for-salesforce' )
		);

		if ( $can_edit ) {
			printf(
				'<a class="button button-small" href="%1$s">%2$s</a> ',
				esc_url( add_query_arg( 'connection', $id, admin_url( 'admin.php?page=' . self::SLUG ) ) ),
				esc_html__( 'Edit', 'oddeven-lead-routing-for-salesforce' )
			);

			// A signed-in connection's grant is the part that expires, and the only cure is
			// going back to Salesforce. The failure message says to do exactly that, so the
			// screen has to offer it -- otherwise the only route back is deleting the
			// connection, which changes its external id and orphans every feed using it.
			if ( Connection::FLOW_WEB_SERVER === $connection->get_auth_flow() ) {
				printf(
					'<a class="button button-small" href="%1$s">%2$s</a> ',
					esc_url( $this->step_url( 'test', array( 'connection' => $id ) ) ),
					esc_html__( 'Reconnect', 'oddeven-lead-routing-for-salesforce' )
				);
			}

			$this->render_post_button( self::ACTION_TEST, $id, __( 'Test connection', 'oddeven-lead-routing-for-salesforce' ) );
			$this->render_post_button( self::ACTION_DELETE, $id, __( 'Delete', 'oddeven-lead-routing-for-salesforce' ), true );
		}

		echo '</td></tr>';
	}

	/**
	 * Render a small nonced POST button.
	 *
	 * @param string $action  admin-post action.
	 * @param int    $id      Connection id.
	 * @param string $label   Button label.
	 * @param bool   $confirm Whether to confirm first.
	 * @return void
	 */
	private function render_post_button( string $action, int $id, string $label, bool $confirm = false ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
		wp_nonce_field( $action );
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="connection" value="' . esc_attr( (string) $id ) . '">';
		printf(
			'<button type="submit" class="button button-small"%1$s>%2$s</button> ',
			$confirm ? ' onclick="return confirm(\'' . esc_js( __( 'Delete this connection?', 'oddeven-lead-routing-for-salesforce' ) ) . '\')"' : '',
			esc_html( $label )
		);
		echo '</form>';
	}

	/**
	 * Render the add or edit form.
	 *
	 * @param Connection|null $connection Connection being edited, or null to add.
	 * @return void
	 */
	private function render_form( ?Connection $connection ): void {
		$is_edit = $connection instanceof Connection;

		echo '<h2>' . esc_html( $is_edit ? __( 'Edit connection', 'oddeven-lead-routing-for-salesforce' ) : __( 'Add a connection', 'oddeven-lead-routing-for-salesforce' ) ) . '</h2>';

		$flow = $is_edit ? $connection->get_auth_flow() : Connection::FLOW_CLIENT_CREDENTIALS;

		echo '<p class="description">';

		if ( Connection::FLOW_WEB_SERVER === $flow ) {
			esc_html_e(
				'This connection signs in as you. Saving these details does not sign in again -- the existing Salesforce grant is kept. Use Reconnect if Salesforce has stopped accepting it.',
				'oddeven-lead-routing-for-salesforce'
			);
		} else {
			esc_html_e(
				'In Salesforce, go to External Client App Manager and create a New External Client App. Enable the client credentials flow in BOTH the Settings and the Policies sections, and set a Run As integration user. Enabling it in only one place is the step most setups miss.',
				'oddeven-lead-routing-for-salesforce'
			);
		}

		echo '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION_SAVE );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION_SAVE ) . '">';

		if ( $is_edit ) {
			echo '<input type="hidden" name="id" value="' . esc_attr( (string) $connection->get_id() ) . '">';

			// Without this the save reads no flow and falls back to the primary one, which
			// would rewrite how an existing connection authenticates as a side effect of
			// renaming it. The handler defends against its absence; this states it anyway.
			echo '<input type="hidden" name="auth_flow" value="' . esc_attr( $flow ) . '">';
		}

		echo '<table class="form-table"><tbody>';

		$this->render_text_row( 'label', __( 'Label', 'oddeven-lead-routing-for-salesforce' ), $is_edit ? $connection->get_label() : '' );
		$this->render_environment_row( $is_edit ? $connection->get_environment() : Connection::ENVIRONMENT_PRODUCTION );

		if ( $is_edit && $connection->is_credential_free() ) {
			// The one connection whose org id is typed rather than discovered, so it
			// is the one whose org id can be corrected here. Every Web-to-Lead feed on
			// this connection posts to it.
			$this->render_text_row(
				'org_id',
				__( 'Salesforce organisation id', 'oddeven-lead-routing-for-salesforce' ),
				(string) $connection->get_org_id(),
				__( 'In Salesforce: Setup → Company Information → Organization ID. It starts with 00D. Every Web-to-Lead form on this connection posts to this org.', 'oddeven-lead-routing-for-salesforce' )
			);
		}

		$this->render_text_row(
			'instance_url',
			__( 'Instance url', 'oddeven-lead-routing-for-salesforce' ),
			$is_edit ? $connection->get_instance_url() : '',
			__( 'For example https://acme.my.salesforce.com', 'oddeven-lead-routing-for-salesforce' )
		);
		$this->render_text_row(
			'api_version',
			__( 'API version', 'oddeven-lead-routing-for-salesforce' ),
			$is_edit ? $connection->get_api_version() : ( defined( 'LBSF_DEFAULT_API_VERSION' ) ? (string) constant( 'LBSF_DEFAULT_API_VERSION' ) : '' )
		);
		$this->render_text_row( 'client_id', __( 'Consumer key', 'oddeven-lead-routing-for-salesforce' ), $is_edit ? $connection->get_client_id() : '' );

		echo '<tr><th scope="row"><label for="lbsf-client-secret">' . esc_html__( 'Consumer secret', 'oddeven-lead-routing-for-salesforce' ) . '</label></th><td>';
		echo '<input type="password" class="regular-text" id="lbsf-client-secret" name="client_secret" autocomplete="new-password" value="">';
		echo '<p class="description">';
		esc_html_e( 'Stored encrypted. It is never displayed again; leave this blank to keep the current secret.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p></td></tr>';

		echo '</tbody></table>';

		submit_button( $is_edit ? __( 'Update connection', 'oddeven-lead-routing-for-salesforce' ) : __( 'Add connection', 'oddeven-lead-routing-for-salesforce' ) );
		echo '</form>';
	}

	/**
	 * Render one text input row.
	 *
	 * @param string $name        Field name.
	 * @param string $label       Field label.
	 * @param string $value       Current value.
	 * @param string $description Optional help text.
	 * @return void
	 */
	private function render_text_row( string $name, string $label, string $value, string $description = '' ): void {
		printf(
			'<tr><th scope="row"><label for="lbsf-%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="lbsf-%1$s" name="%1$s" value="%3$s">',
			esc_attr( $name ),
			esc_html( $label ),
			esc_attr( $value )
		);

		if ( '' !== $description ) {
			echo '<p class="description">' . esc_html( $description ) . '</p>';
		}

		echo '</td></tr>';
	}

	/**
	 * Render the environment selector.
	 *
	 * @param string $current Current environment.
	 * @return void
	 */
	private function render_environment_row( string $current ): void {
		echo '<tr><th scope="row"><label for="lbsf-environment">' . esc_html__( 'Environment', 'oddeven-lead-routing-for-salesforce' ) . '</label></th><td>';
		echo '<select id="lbsf-environment" name="environment">';

		foreach ( array(
			Connection::ENVIRONMENT_PRODUCTION => __( 'Production', 'oddeven-lead-routing-for-salesforce' ),
			Connection::ENVIRONMENT_SANDBOX    => __( 'Sandbox', 'oddeven-lead-routing-for-salesforce' ),
		) as $value => $label ) {
			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( $value ),
				selected( $current, $value, false ),
				esc_html( $label )
			);
		}

		echo '</select><p class="description">';
		esc_html_e( 'Used when importing feed configuration between sites, so the same feed can point at a sandbox on staging and production on live.', 'oddeven-lead-routing-for-salesforce' );
		echo '</p></td></tr>';
	}

	/**
	 * Show the outcome of the last action.
	 *
	 * @return void
	 */
	private function render_result_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Displaying the outcome of a request that was itself nonce checked.
		$code = isset( $_GET['lbsf_result'] ) && is_string( $_GET['lbsf_result'] ) ? sanitize_key( wp_unslash( $_GET['lbsf_result'] ) ) : '';

		if ( '' === $code ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
		$detail = isset( $_GET['lbsf_detail'] ) ? sanitize_text_field( wp_unslash( $_GET['lbsf_detail'] ) ) : '';

		$success = in_array( $code, array( 'saved', 'verified', 'deleted' ), true );

		$messages = array(
			'saved'                     => __( 'Connection saved.', 'oddeven-lead-routing-for-salesforce' ),
			'host_changed_needs_secret' => __( 'Not saved. The Salesforce address points at a different host, which means a different org, and the stored secret belongs to the old one. Enter the consumer secret for the new org along with the new address.', 'oddeven-lead-routing-for-salesforce' ),
			'web_to_lead_needs_org_id'  => __( 'Not saved. A Web-to-Lead connection needs the Salesforce organisation id — it starts with 00D and is under Setup → Company Information — because that is the only thing Web-to-Lead uses to find your org.', 'oddeven-lead-routing-for-salesforce' ),
			'verified'                  => __( 'Salesforce accepted these credentials. The connection is active.', 'oddeven-lead-routing-for-salesforce' ),
			'deleted'                   => __( 'Connection deleted.', 'oddeven-lead-routing-for-salesforce' ),
		);

		$message = $messages[ $code ] ?? sprintf(
			/* translators: %s: machine readable error code. */
			__( 'That did not work (%s).', 'oddeven-lead-routing-for-salesforce' ),
			$code
		);

		printf(
			'<div class="notice notice-%1$s"><p>%2$s%3$s</p></div>',
			$success ? 'success' : 'error',
			esc_html( $message ),
			'' !== $detail ? ' ' . esc_html( $detail ) : ''
		);
	}

	/**
	 * Read a sanitised text field from the request.
	 *
	 * @param string $name Field name.
	 * @return string
	 */
	private function post_text( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Every caller checks the nonce before reading input.
		if ( ! isset( $_POST[ $name ] ) || ! is_string( $_POST[ $name ] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- As above.
		return sanitize_text_field( wp_unslash( $_POST[ $name ] ) );
	}

	/**
	 * Stop unless the current user may edit connections.
	 *
	 * @return void
	 */
	private function require_edit_capability(): void {
		if ( ! Capabilities::current_user_can( Capabilities::EDIT_CONNECTIONS ) ) {
			wp_die(
				esc_html__( 'You do not have permission to change connections.', 'oddeven-lead-routing-for-salesforce' ),
				'',
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Whether an edit moves the connection to a different host.
	 *
	 * Compared by host only, so a trailing slash, a scheme change or a path do not
	 * count as moving org. A blank previous address never counts either: there is
	 * nothing stored under it to protect.
	 *
	 * @param string $before Stored instance url.
	 * @param string $after  Posted instance url.
	 * @return bool
	 */
	private static function host_changed( string $before, string $after ): bool {
		$old = strtolower( (string) wp_parse_url( $before, PHP_URL_HOST ) );
		$new = strtolower( (string) wp_parse_url( $after, PHP_URL_HOST ) );

		return '' !== $old && $old !== $new;
	}

	/**
	 * Redirect back to the screen with a result code.
	 *
	 * @param string $code   Result code.
	 * @param string $detail Optional detail.
	 * @return void
	 */
	private function redirect( string $code, string $detail = '' ): void {
		$args = array( 'lbsf_result' => $code );

		if ( '' !== $detail ) {
			$args['lbsf_detail'] = $detail;
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}
}
