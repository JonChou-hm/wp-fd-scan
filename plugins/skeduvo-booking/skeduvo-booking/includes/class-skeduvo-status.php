<?php
/**
 * Connection status card and its "Test connection" action.
 *
 * The result is cached per user for an hour so the settings screen does not
 * call the API on every page load.
 *
 * @package Skeduvo_Booking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Skeduvo_Status
 */
class Skeduvo_Status {

	/**
	 * Singleton instance.
	 *
	 * @var Skeduvo_Status|null
	 */
	private static $instance = null;

	/**
	 * Transient prefix; the user id is appended.
	 */
	const TRANSIENT_PREFIX = 'skeduvo_conn_status_';

	/**
	 * Get the singleton.
	 *
	 * @return Skeduvo_Status
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'admin_post_skeduvo_test_connection', array( $this, 'handle_test' ) );
	}

	/**
	 * Run the connection test and bounce back to the settings screen.
	 */
	public function handle_test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'skeduvo-booking' ) );
		}
		check_admin_referer( 'skeduvo_test_connection' );

		$result = Skeduvo_Api::from_settings()->get_tenant();

		if ( is_wp_error( $result ) ) {
			$status = array(
				'ok'         => false,
				'message'    => $result->get_error_message(),
				'checked_at' => time(),
			);
		} else {
			$tenant = is_array( $result['data'] ) ? $result['data'] : array();
			$status = array(
				'ok'         => true,
				'message'    => __( 'Connected', 'skeduvo-booking' ),
				'name'       => isset( $tenant['name'] ) ? (string) $tenant['name'] : '',
				'slug'       => isset( $tenant['slug'] ) ? (string) $tenant['slug'] : '',
				'plan'       => isset( $tenant['plan'] ) ? (string) $tenant['plan'] : '',
				'expires_at' => isset( $tenant['planExpiresAt'] ) ? (string) $tenant['planExpiresAt'] : '',
				'checked_at' => time(),
			);

			// The workspace slug is never typed by hand: a successful test fills it in.
			$this->store_slug( $status['slug'] );

			// Auto-whitelist this WordPress site so the embed widget is allowed.
			$status['whitelist_note'] = $this->ensure_site_in_whitelist( Skeduvo_Api::from_settings(), $tenant );
		}

		$this->save( $status );

		wp_safe_redirect( add_query_arg( 'page', 'skeduvo-booking', admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Persist the workspace slug returned by the API.
	 *
	 * @param string $slug Raw slug from the tenant payload.
	 */
	private function store_slug( $slug ) {
		$slug = sanitize_title( (string) $slug );
		if ( '' === $slug ) {
			return;
		}

		$settings = get_option( SKEDUVO_BOOKING_OPTION, array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		if ( isset( $settings['slug'] ) && $slug === $settings['slug'] ) {
			return;
		}

		$settings['slug'] = $slug;
		update_option( SKEDUVO_BOOKING_OPTION, $settings );
	}

	/**
	 * Add this WordPress site to the tenant's embed allow-list.
	 *
	 * The backend now treats an empty allow-list as "no embedding allowed", so
	 * every new tenant must have at least one domain before any external site
	 * can embed the booking page. The Skeduvo SPA domain is always allowed by
	 * the CSP header, so the dashboard preview keeps working.
	 *
	 * Wildcard entries ("*") are skipped — they mean "allow all" and make the
	 * per-site quota irrelevant.
	 *
	 * @param Skeduvo_Api $api    Ready-to-use API client.
	 * @param array       $tenant Tenant payload from GET /settings.
	 * @return string Empty on success, or a note explaining a non-fatal issue.
	 */
	private function ensure_site_in_whitelist( $api, $tenant ) {
		$raw = isset( $tenant['embedAllowedOrigins'] ) ? (string) $tenant['embedAllowedOrigins'] : '';

		// Parse existing entries (same split as the backend: commas, semicolons, whitespace).
		$entries = array();
		if ( '' !== $raw ) {
			foreach ( preg_split( '/[,;\s]+/', $raw ) as $token ) {
				$token = trim( $token );
				if ( '' !== $token ) {
					$entries[] = $token;
				}
			}
		}

		// A wildcard entry means "allow all" — per-site quota does not apply.
		if ( in_array( '*', $entries, true ) ) {
			return '';
		}

		// Build the candidate origin: scheme + host of this WordPress site.
		$site_url = site_url();
		$origin   = $this->normalize_origin( $site_url );
		if ( '' === $origin ) {
			return '';
		}

		// Already listed? Done.
		foreach ( $entries as $existing ) {
			if ( $this->origin_matches( $origin, $existing ) ) {
				return '';
			}
		}

		// Append and PUT back. The backend validates and enforces plan limits.
		$entries[] = $origin;
		$body      = array( 'embedAllowedOrigins' => implode( "\n", $entries ) );

		$result = $api->request( 'PUT', '/api/tenant/settings', $body );

		if ( is_wp_error( $result ) ) {
			$code = $result->get_error_code();
			if ( 'skeduvo_api_403' === $code ) {
				// Plan limit hit — non-fatal, the connection itself works.
				return __( 'Connected. Could not add this site to the embed allow-list because the plan has reached its domain limit.', 'skeduvo-booking' );
			}
			// Any other error: surface the message so the user can act.
			return sprintf(
				/* translators: %s: error message from the API. */
				__( 'Connected. Could not add this site to the embed allow-list: %s', 'skeduvo-booking' ),
				$result->get_error_message()
			);
		}

		return sprintf(
			/* translators: %s: origin URL added to the allow-list. */
			__( 'Connected. Added %s to the embed allow-list.', 'skeduvo-booking' ),
			$origin
		);
	}

	/**
	 * Build a "scheme + host" origin string from a full URL, e.g. https://example.com.
	 *
	 * @param string $url Full site URL.
	 * @return string Normalized origin, or empty on failure.
	 */
	private function normalize_origin( $url ) {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		$origin = $parts['scheme'] . '://' . strtolower( $parts['host'] );
		if ( ! empty( $parts['port'] ) ) {
			$origin .= ':' . (int) $parts['port'];
		}
		return $origin;
	}

	/**
	 * Check whether an origin matches a stored allow-list entry.
	 *
	 * Supports wildcard entries like *.example.com and plain host entries.
	 *
	 * @param string $origin The concrete origin (scheme + host).
	 * @param string $entry  A stored allow-list entry.
	 * @return bool
	 */
	private function origin_matches( $origin, $entry ) {
		// Normalize the entry to scheme + host for comparison.
		$entry_parts = wp_parse_url( $entry );
		$entry_host  = is_array( $entry_parts ) && ! empty( $entry_parts['host'] )
			? $entry_parts['host']
			: strtolower( trim( $entry ) );

		$origin_parts = wp_parse_url( $origin );
		if ( ! is_array( $origin_parts ) || empty( $origin_parts['host'] ) ) {
			return false;
		}
		$host = strtolower( $origin_parts['host'] );

		// Wildcard: *.example.com matches example.com and sub.example.com.
		if ( 0 === strpos( $entry_host, '*.' ) ) {
			$apex   = substr( $entry_host, 2 );
			$suffix = substr( $entry_host, 1 ); // ".example.com"
			return strtolower( $host ) === $apex || false !== stripos( strtolower( $host ), $suffix );
		}

		return strtolower( $host ) === $entry_host;
	}

	/**
	 * Render the status card.
	 */
	public function render() {
		$status = $this->get();
		?>
		<div class="skeduvo-card skeduvo-status">
			<h2><?php esc_html_e( 'Connection status', 'skeduvo-booking' ); ?></h2>

			<?php if ( ! $status ) : ?>
				<p class="skeduvo-muted"><?php esc_html_e( 'Not tested yet. Save your API key, then run a test.', 'skeduvo-booking' ); ?></p>
			<?php elseif ( ! empty( $status['ok'] ) ) : ?>
				<p><span class="skeduvo-badge skeduvo-badge-ok"><?php esc_html_e( 'Connected', 'skeduvo-booking' ); ?></span></p>
				<ul class="skeduvo-facts">
					<li>
						<strong><?php esc_html_e( 'Workspace', 'skeduvo-booking' ); ?>:</strong>
						<?php echo esc_html( $this->field( $status, 'name' ) ); ?>
					</li>
					<li>
						<strong><?php esc_html_e( 'Slug', 'skeduvo-booking' ); ?>:</strong>
						<code><?php echo esc_html( $this->field( $status, 'slug' ) ); ?></code>
					</li>
					<li>
						<strong><?php esc_html_e( 'Plan', 'skeduvo-booking' ); ?>:</strong>
						<?php echo esc_html( $this->field( $status, 'plan' ) ); ?>
						<?php if ( '' !== $this->field( $status, 'expires_at' ) ) : ?>
							<span class="skeduvo-muted">
								<?php
								printf(
									/* translators: %s: expiry date. */
									esc_html__( 'expires %s', 'skeduvo-booking' ),
									esc_html( $this->field( $status, 'expires_at' ) )
								);
								?>
							</span>
						<?php endif; ?>
					</li>
				</ul>
				<?php if ( ! empty( $status['whitelist_note'] ) ) : ?>
					<p class="skeduvo-muted"><?php echo esc_html( $status['whitelist_note'] ); ?></p>
				<?php endif; ?>
			<?php else : ?>
				<p><span class="skeduvo-badge skeduvo-badge-error"><?php esc_html_e( 'Not connected', 'skeduvo-booking' ); ?></span></p>
				<p class="skeduvo-error"><?php echo esc_html( $this->field( $status, 'message' ) ); ?></p>
			<?php endif; ?>

			<p class="skeduvo-actions">
				<a class="button button-secondary" href="<?php echo esc_url( $this->test_url() ); ?>">
					<?php esc_html_e( 'Test connection', 'skeduvo-booking' ); ?>
				</a>
				<?php if ( $status && ! empty( $status['checked_at'] ) ) : ?>
					<span class="skeduvo-muted">
						<?php
						printf(
							/* translators: %s: human readable time difference. */
							esc_html__( 'Last checked %s ago', 'skeduvo-booking' ),
							esc_html( human_time_diff( (int) $status['checked_at'], time() ) )
						);
						?>
					</span>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Build the nonced test URL.
	 *
	 * @return string
	 */
	private function test_url() {
		$url = add_query_arg(
			array(
				'action' => 'skeduvo_test_connection',
			),
			admin_url( 'admin-post.php' )
		);

		return wp_nonce_url( $url, 'skeduvo_test_connection' );
	}

	/**
	 * Read the cached status for the current user.
	 *
	 * @return array|false
	 */
	public function get() {
		$status = get_transient( $this->key() );
		return is_array( $status ) ? $status : false;
	}

	/**
	 * Cache a status for the current user.
	 *
	 * @param array $status Status payload.
	 */
	private function save( $status ) {
		set_transient( $this->key(), $status, HOUR_IN_SECONDS );
	}

	/**
	 * Drop the cached status, e.g. after the settings changed.
	 */
	public function clear() {
		delete_transient( $this->key() );
	}

	/**
	 * Per-user transient key.
	 *
	 * @return string
	 */
	private function key() {
		return self::TRANSIENT_PREFIX . get_current_user_id();
	}

	/**
	 * Read a string field safely.
	 *
	 * @param array  $status Status payload.
	 * @param string $field  Field name.
	 * @return string
	 */
	private function field( $status, $field ) {
		return isset( $status[ $field ] ) ? (string) $status[ $field ] : '';
	}
}
