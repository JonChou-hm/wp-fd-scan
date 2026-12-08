<?php
/**
 * Plugin Name: Conversation Notifier for ElevenLabs Agents
 * Description: Sends email alerts when an ElevenLabs Agent conversation ends. Secure via HMAC or URL token, with logs, rate limiting, and tidy summaries. Not affiliated with ElevenLabs.
 * Author: Fahad Aslam
 * Author URI: https://wpventra.com
 * Version: 0.7.6
 * Requires at least: 6.2
 * Tested up to: 6.8
 * Requires PHP: 7.4
 * Text Domain: conversation-notifier-for-elevenlabs-agents
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// Basic constants (prefixed)
define( 'ELCN_VERSION', '0.7.5' );
define( 'ELCN_PLUGIN_FILE', __FILE__ );
define( 'ELCN_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ELCN_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

final class ELCN_Conversation_Notifier {
	const OPT_KEY      = 'elcn_notifier_opts';
	const REST_NS_MAIN = 'conversation-notifier-for-elevenlabs-agents/v1';
	const REST_ROUTE   = '/post-call';
	const LOG_OPT_KEY  = 'elcn_notifier_logs';

	public function __construct() {
		add_action( 'admin_menu',        [ $this, 'add_settings_page' ] );
		add_action( 'admin_init',        [ $this, 'register_settings' ] );
		add_action( 'rest_api_init',     [ $this, 'register_rest' ] );
		add_action( 'plugins_loaded',    [ $this, 'maybe_generate_secret' ] );
		add_action( 'admin_post_elcn_send_test_email', [ $this, 'handle_test_email' ] );
		add_action( 'admin_post_elcn_rotate_token',    [ $this, 'handle_rotate_token' ] );
		add_action( 'admin_post_elcn_self_test',       [ $this, 'handle_self_test' ] );
		add_action( 'updated_option',                  [ $this, 'maybe_purge_caches' ], 10, 1 );
	}

	/**
	 * Ensure option structure exists; generate an inbound token if missing.
	 */
	public function maybe_generate_secret() {
		$opts = get_option( self::OPT_KEY, [] );
		if ( ! isset( $opts['shared_secret'] ) ) {
			$opts['shared_secret'] = '';
		}
		if ( empty( $opts['inbound_token'] ) ) {
			// 24-char URL-safe token for bearer-style verification
			$opts['inbound_token'] = wp_generate_password( 24, false, false );
		}
		update_option( self::OPT_KEY, $opts );
	}

	public function add_settings_page() {
		add_options_page(
			__( 'Conversation Notifier (ElevenLabs)', 'conversation-notifier-for-elevenlabs-agents' ),
			__( 'Conversation Notifier', 'conversation-notifier-for-elevenlabs-agents' ),
			'manage_options',
			'el-conversation-notifier',
			[ $this, 'render_settings_page' ]
		);
	}

	public function register_settings() {
		// Option group is prefixed
		register_setting( 'elcn_notifier', self::OPT_KEY, [ $this, 'sanitize_opts' ] );

		// Main settings
		add_settings_section(
			'elcn_main',
			__( 'Notification Settings', 'conversation-notifier-for-elevenlabs-agents' ),
			function () {
				echo '<p>' . esc_html__( 'Configure the recipient, subject template, and security options. ElevenLabs does not provide a shared secret; use the URL token below for verification unless another provider supports HMAC.', 'conversation-notifier-for-elevenlabs-agents' ) . '</p>';
			},
			'elcn_notifier'
		);

		add_settings_field(
			'recipient_email',
			__( 'Recipient Email', 'conversation-notifier-for-elevenlabs-agents' ),
			function () {
				$opts = get_option( self::OPT_KEY, [] );
				printf(
					'<input type="email" class="regular-text" name="%1$s[recipient_email]" value="%2$s" placeholder="you@example.com" />',
					esc_attr( self::OPT_KEY ),
					isset( $opts['recipient_email'] ) ? esc_attr( $opts['recipient_email'] ) : esc_attr( get_option( 'admin_email' ) )
				);
			},
			'elcn_notifier',
			'elcn_main'
		);

		add_settings_field(
			'subject_tpl',
			__( 'Subject Template', 'conversation-notifier-for-elevenlabs-agents' ),
			function () {
				$opts  = get_option( self::OPT_KEY, [] );
				$value = $opts['subject_tpl'] ?? 'ElevenLabs conversation ended — {{conversation_id}}';
				printf(
					'<input type="text" class="regular-text" name="%1$s[subject_tpl]" value="%2$s" />',
					esc_attr( self::OPT_KEY ),
					esc_attr( $value )
				);
				echo '<p class="description">' . wp_kses_post( __( 'Available tags: <code>{{conversation_id}}</code> <code>{{agent_name}}</code> <code>{{ended_at}}</code> <code>{{user_name}}</code> <code>{{user_email}}</code>', 'conversation-notifier-for-elevenlabs-agents' ) ) . '</p>';
			},
			'elcn_notifier',
			'elcn_main'
		);

		add_settings_field(
			'send_raw',
			__( 'Include Raw Payload', 'conversation-notifier-for-elevenlabs-agents' ),
			function () {
				$opts = get_option( self::OPT_KEY, [] );
				?>
				<label>
					<input type="checkbox"
						name="<?php echo esc_attr( self::OPT_KEY ); ?>[send_raw]"
						value="1"
						<?php checked( ! empty( $opts['send_raw'] ) ); ?> />
					<?php echo esc_html__( 'Append the JSON payload to the email.', 'conversation-notifier-for-elevenlabs-agents' ); ?>
				</label>
				<?php
			},
			'elcn_notifier',
			'elcn_main'
		);

		add_settings_field(
			'inbound_token',
			__( 'Inbound Token (URL secret)', 'conversation-notifier-for-elevenlabs-agents' ),
			function () {
				$opts  = get_option( self::OPT_KEY, [] );
				$value = $opts['inbound_token'] ?? '';
				?>
				<input type="text" class="regular-text" name="<?php echo esc_attr( self::OPT_KEY ); ?>[inbound_token]" value="<?php echo esc_attr( $value ); ?>" />
				<p class="description">
					<?php echo esc_html__( 'Bearer-style token appended to your webhook URL and/or sent via X-EL-Token header. Rotate if it ever leaks.', 'conversation-notifier-for-elevenlabs-agents' ); ?>
				</p>
				<?php
			},
			'elcn_notifier',
			'elcn_main'
		);

		// Webhook setup section
		add_settings_section(
			'elcn_webhook',
			__( 'Webhook Setup', 'conversation-notifier-for-elevenlabs-agents' ),
			function () {
				$opts      = get_option( self::OPT_KEY, [] );
				$secret    = $opts['shared_secret'] ?? '';
				$endpoint  = rest_url( self::REST_NS_MAIN . self::REST_ROUTE );

				// Append token to URL if no HMAC secret is in use
				$token_qs = '';
				if ( empty( $secret ) ) {
					$tok = $opts['inbound_token'] ?? '';
					if ( $tok ) {
						$token_qs = ( strpos( $endpoint, '?' ) === false ? '?el_token=' : '&el_token=' ) . rawurlencode( $tok );
					}
				}

				echo '<p>' . esc_html__( 'Point your ElevenLabs Agent → Webhooks to this URL:', 'conversation-notifier-for-elevenlabs-agents' ) . '</p>';
				printf(
					'<p><code>%1$s%2$s</code></p>',
					esc_html( $endpoint ),
					esc_html( $token_qs )
				);

				echo '<p style="margin-top:8px;">' . esc_html__( 'Security:', 'conversation-notifier-for-elevenlabs-agents' ) . ' ';
				echo '<br/>' . esc_html__( '• If you set a Shared Secret (with a provider that supports it), HMAC verification will be enforced.', 'conversation-notifier-for-elevenlabs-agents' );
				echo '<br/>' . esc_html__( '• If Shared Secret is blank (e.g., ElevenLabs), a bearer URL token is required and verified.', 'conversation-notifier-for-elevenlabs-agents' );
				echo '<br/>' . esc_html__( '• Basic IP rate limiting applies (20 requests / 5 minutes / IP).', 'conversation-notifier-for-elevenlabs-agents' ) . '</p>';
			},
			'elcn_notifier'
		);
	}

	public function sanitize_opts( $input ) {
		$out = get_option( self::OPT_KEY, [] );

		$out['recipient_email'] = isset( $input['recipient_email'] ) && is_email( $input['recipient_email'] )
			? sanitize_email( $input['recipient_email'] )
			: ( $out['recipient_email'] ?? get_option( 'admin_email' ) );

		$out['subject_tpl'] = isset( $input['subject_tpl'] )
			? sanitize_text_field( $input['subject_tpl'] )
			: ( $out['subject_tpl'] ?? 'ElevenLabs conversation ended — {{conversation_id}}' );

		$out['send_raw'] = ! empty( $input['send_raw'] ) ? 1 : 0;

		// Optional shared secret for providers that support HMAC
		$out['shared_secret'] = isset( $input['shared_secret'] ) ? sanitize_text_field( $input['shared_secret'] ) : ( $out['shared_secret'] ?? '' );

		// Inbound token for bearer-style verification
		$out['inbound_token'] = isset( $input['inbound_token'] )
			? sanitize_text_field( $input['inbound_token'] )
			: ( $out['inbound_token'] ?? '' );

		return $out;
	}

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$logs    = get_option( self::LOG_OPT_KEY, [] );

		// Test email notice (nonce-guarded)
		$elcn_test = '';
		if ( isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'elcn_test_result' ) ) {
			$elcn_test = isset( $_GET['el_test'] ) ? sanitize_key( wp_unslash( $_GET['el_test'] ) ) : '';
		}

		// Rotate token notice (nonce-guarded)
		$elcn_rotated = false;
		if ( isset( $_GET['_wpnonce_rot'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce_rot'] ) ), 'elcn_rotated_notice' ) ) {
			$elcn_rotated = isset( $_GET['el_rotated'] ) ? ( '1' === sanitize_key( wp_unslash( $_GET['el_rotated'] ) ) ) : false;
		}

		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Conversation Notifier for ElevenLabs Agents', 'conversation-notifier-for-elevenlabs-agents' ); ?></h1>

			<?php if ( $elcn_test ) : ?>
				<?php $notice_class = ( $elcn_test === 'ok' ) ? 'success' : 'error'; ?>
				<div class="notice notice-<?php echo esc_attr( $notice_class ); ?> is-dismissible">
					<p><?php echo ( $elcn_test === 'ok' ) ? esc_html__( 'Test email sent successfully.', 'conversation-notifier-for-elevenlabs-agents' ) : esc_html__( 'Failed to send test email.', 'conversation-notifier-for-elevenlabs-agents' ); ?></p>
				</div>
				<?php endif; ?>

				<div class="elcn-layout" style="display:flex;gap:24px;align-items:flex-start;">

			<?php
				// Sidebar: How to connect ElevenLabs (accurate, detailed)
				$__opts      = get_option( self::OPT_KEY, [] );
				$__endpoint  = rest_url( self::REST_NS_MAIN . self::REST_ROUTE );
				$__token     = $__opts['inbound_token'] ?? '';
				$__webhook   = $__endpoint;
				if ( ! empty( $__token ) ) {
					$__webhook = add_query_arg( 'el_token', $__token, $__endpoint );
				}
			?>
			<div class="elcn-help-sidebar" style="order:2;width:340px;max-width:100%;background:#fff;border:1px solid #ccd0d4;padding:16px;box-shadow:0 1px 1px rgba(0,0,0,.04);">
				<h2 style="margin-top:0;"><?php echo esc_html__( 'How to Connect ElevenLabs', 'conversation-notifier-for-elevenlabs-agents' ); ?></h2>
				<p style="margin:0 0 8px; color:#555;"><?php echo esc_html__( 'Follow these steps to deliver conversation summaries to your inbox.', 'conversation-notifier-for-elevenlabs-agents' ); ?></p>
				<label for="elcn_webhook_url" style="display:block;margin:8px 0 4px;"><?php echo esc_html__( 'Your Webhook URL', 'conversation-notifier-for-elevenlabs-agents' ); ?></label>
				<div style="display:flex;gap:8px;align-items:center;">
					<input id="elcn_webhook_url" type="text" readonly value="<?php echo esc_attr( $__webhook ); ?>" style="flex:1;" />
					<button type="button" class="button elcn-copy-url" data-target="elcn_webhook_url"><?php echo esc_html__( 'Copy URL', 'conversation-notifier-for-elevenlabs-agents' ); ?></button>
				</div>
				<ol style="margin:12px 0 0 18px;">
					<li><?php echo esc_html__( 'In ElevenLabs, open Agents and select your Agent.', 'conversation-notifier-for-elevenlabs-agents' ); ?></li>
					<li><?php echo esc_html__( "Go to the Security tab and paste the Webhook URL under 'Post-Call Webhook'.", 'conversation-notifier-for-elevenlabs-agents' ); ?></li>
					<li><?php echo esc_html__( 'Save the webhook. Then use Tools → Run Webhook Self‑Test on this settings page below to verify delivery.', 'conversation-notifier-for-elevenlabs-agents' ); ?></li>
				</ol>
				<p style="margin-top:10px;color:#666;font-size:12px;">
					<?php echo esc_html__( 'Note: ElevenLabs does not currently support custom HMAC secrets in webhooks. This plugin verifies the URL token instead.', 'conversation-notifier-for-elevenlabs-agents' ); ?>
				</p>
			</div>

		<?php if ( $elcn_rotated ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php echo esc_html__( 'Inbound URL token rotated successfully.', 'conversation-notifier-for-elevenlabs-agents' ); ?></p>
				</div>
			<?php endif; ?>

			<?php
			// Self-test notice (nonce-guarded)
			$elcn_selftest = '';
			if ( isset($_GET['_wpnonce_self']) && wp_verify_nonce( sanitize_text_field( wp_unslash($_GET['_wpnonce_self']) ), 'elcn_selftest_result' ) ) {
				$elcn_selftest = isset($_GET['selftest']) ? sanitize_key( wp_unslash($_GET['selftest']) ) : '';
			}
			if ( $elcn_selftest ) {
				$cls = ($elcn_selftest === 'ok') ? 'success' : 'error';
				$msg = ($elcn_selftest === 'ok')
					? __( 'Webhook self-test succeeded. Check your inbox & logs.', 'conversation-notifier-for-elevenlabs-agents' )
					: __( 'Webhook self-test failed. See debug.log or configure SMTP.', 'conversation-notifier-for-elevenlabs-agents' );
				echo '<div class="notice notice-' . esc_attr($cls) . ' is-dismissible"><p>' . esc_html($msg) . '</p></div>';
			}
			?>

			<!-- Main content -->
			<div class="elcn-main" style="order:1;flex:1;">

			<form method="post" action="options.php">
				<?php
					settings_fields( 'elcn_notifier' );
					do_settings_sections( 'elcn_notifier' );
					submit_button( __( 'Save Settings', 'conversation-notifier-for-elevenlabs-agents' ) );
				?>
			</form>

			<hr />

			<h2><?php echo esc_html__( 'Rotate URL Token', 'conversation-notifier-for-elevenlabs-agents' ); ?></h2>
			<p><?php echo esc_html__( 'Regenerate the inbound token. Update your webhook URL/header anywhere it’s used.', 'conversation-notifier-for-elevenlabs-agents' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'elcn_rotate_token' ); ?>
				<input type="hidden" name="action" value="elcn_rotate_token" />
				<?php submit_button( __( 'Rotate Token', 'conversation-notifier-for-elevenlabs-agents' ), 'secondary', 'submit', false ); ?>
			</form>

			<hr />
			<h2><?php echo esc_html__( 'Tools', 'conversation-notifier-for-elevenlabs-agents' ); ?></h2>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:8px;">
			<?php wp_nonce_field( 'elcn_send_test_email' ); ?>
			<input type="hidden" name="action" value="elcn_send_test_email" />
			<label for="test_email_to" style="margin-right:6px;"><?php echo esc_html__( 'Send Test Email to:', 'conversation-notifier-for-elevenlabs-agents' ); ?></label>
			<input id="test_email_to" type="email" name="test_email_to" placeholder="<?php echo esc_attr( get_option('admin_email') ); ?>" />
			<?php submit_button( __( 'Send Test Email', 'conversation-notifier-for-elevenlabs-agents' ), 'secondary', 'submit', false ); ?>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;">
			<?php wp_nonce_field( 'elcn_self_test' ); ?>
			<input type="hidden" name="action" value="elcn_self_test" />
			<?php submit_button( __( 'Run Webhook Self-Test', 'conversation-notifier-for-elevenlabs-agents' ), 'secondary', 'submit', false ); ?>
			</form>

			<p style="margin-top:8px; color:#555;">
				<em><?php esc_html_e( 'Tip: If you use a caching plugin or CDN (e.g. WP Rocket, Cloudflare), clear cache after saving settings so the updated webhook URL/token takes effect.', 'conversation-notifier-for-elevenlabs-agents' ); ?></em>
			</p>

			<h2><?php echo esc_html__( 'Webhook Logs (Last 50)', 'conversation-notifier-for-elevenlabs-agents' ); ?></h2>
			<?php if ( empty( $logs ) ) : ?>
				<p><?php echo esc_html__( 'No webhook calls logged yet.', 'conversation-notifier-for-elevenlabs-agents' ); ?></p>
			<?php else : ?>
				<table class="widefat fixed striped">
					<thead>
						<tr>
							<th><?php echo esc_html__( 'Time', 'conversation-notifier-for-elevenlabs-agents' ); ?></th>
							<th><?php echo esc_html__( 'Status', 'conversation-notifier-for-elevenlabs-agents' ); ?></th>
							<th><?php echo esc_html__( 'Payload', 'conversation-notifier-for-elevenlabs-agents' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( array_reverse( $logs ) as $log ) : ?>
							<tr>
								<td><?php echo esc_html( $log['time'] ); ?></td>
								<td><?php echo esc_html( $log['status'] ); ?></td>
								<td><textarea readonly rows="4" style="width:100%;"><?php echo esc_textarea( wp_json_encode( $log['payload'], JSON_PRETTY_PRINT ) ); ?></textarea></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			</div>
			</div>
		</div>
		<?php
	}

	public function register_rest() {
		$cb = [ $this, 'handle_webhook' ];

		register_rest_route(
			self::REST_NS_MAIN,
			self::REST_ROUTE,
			[
				'methods'             => 'POST',
				'callback'            => $cb,
				'permission_callback' => [ $this, 'verify_webhook' ],
			]
		);
	}

	/**
	 * Verify webhook (HMAC header if shared_secret is set; else URL/header token).
	 */
	public function verify_webhook( WP_REST_Request $request ) {
		$opts   = get_option( self::OPT_KEY, [] );
		$secret = $opts['shared_secret'] ?? '';

		// If shared secret is set, require HMAC.
		if ( ! empty( $secret ) ) {
			$raw             = $request->get_body();
			$header          = (string) $request->get_header( 'elevenlabs-signature' );
			$expected_plain  = hash_hmac( 'sha256', $raw, $secret );
			$expected_sha256 = 'sha256=' . $expected_plain;

			$valid = hash_equals( $expected_plain, $header ) || hash_equals( $expected_sha256, $header );
			if ( ! $valid ) {
				return new WP_Error( 'forbidden', 'Invalid signature', [ 'status' => 401 ] );
			}
			return true;
		}

		// Otherwise, require URL or header token.
		$expected = $opts['inbound_token'] ?? '';
		$got      = $request->get_param( 'el_token' );
		$got      = is_string( $got ) ? sanitize_text_field( wp_unslash( $got ) ) : '';

		if ( ! $got ) {
			$got = sanitize_text_field( (string) $request->get_header( 'x-el-token' ) );
		}

		if ( ! $expected || ! hash_equals( (string) $expected, (string) $got ) ) {
			return new WP_Error( 'forbidden', 'Missing or bad token', [ 'status' => 403 ] );
		}

		return true;
	}

	/**
	 * Persist a short rolling buffer of webhook events.
	 */
	private function log_webhook_event( $status, $payload ) {
		$logs = get_option( self::LOG_OPT_KEY, [] );
		$logs[] = [
			'time'    => current_time( 'mysql' ),
			'status'  => $status ? 'success' : 'fail',
			'payload' => $payload,
		];
		if ( count( $logs ) > 50 ) {
			$logs = array_slice( $logs, -50 );
		}
		update_option( self::LOG_OPT_KEY, $logs );
	}

	public function handle_webhook( WP_REST_Request $request ) {
		$raw  = $request->get_body();
		$opts = get_option( self::OPT_KEY, [] );

		// --- Simple IP rate limit: 20 hits per 5 minutes per IP ---
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0.0.0.0';
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			$ip = '0.0.0.0';
		}
		$key    = 'elcn_notifier_rl_' . md5( $ip );
		$window = 5 * MINUTE_IN_SECONDS;
		$limit  = 20;
		$hits   = (int) get_transient( $key );
		$hits++;
		if ( $hits === 1 ) {
			set_transient( $key, 1, $window );
		} else {
			set_transient( $key, $hits, $window );
		}
		if ( $hits > $limit ) {
			$this->log_webhook_event( false, [ 'error' => 'rate_limited', 'ip' => $ip, 'hits' => $hits ] );
			return new WP_REST_Response( [ 'ok' => false, 'error' => 'rate_limited' ], 429 );
		}

		// --- Parse payload & build email ---
		$payload = json_decode( $raw, true ) ?: [];
		$data    = $payload['data'] ?? [];

		$status      = $data['status'] ?? 'unknown';
		$agent_id    = $data['agent_id'] ?? '';
		$conv_id     = $data['conversation_id'] ?? '';
		$duration    = $data['metadata']['call_duration_secs'] ?? '';
		$ended_at    = $data['conversation_initiation_client_data']['dynamic_variables']['system__time'] ?? current_time( 'mysql' );
		$summary     = $data['analysis']['transcript_summary'] ?? '';
		$title       = $data['analysis']['call_summary_title'] ?? '';
		$term_reason = $data['metadata']['termination_reason'] ?? '';
		$error       = $data['metadata']['error']['reason'] ?? '';
		$transcript  = $data['transcript'] ?? [];

		$lines = [];
		$lines[] = "ElevenLabs Agent Conversation Summary";
		$lines[] = "";
		$lines[] = "Status: $status";
		$lines[] = "Agent ID: $agent_id";
		$lines[] = "Ended: $ended_at";
		$lines[] = "Duration: " . ( $duration !== '' ? "{$duration} seconds" : 'n/a' );
		if ( $summary )     $lines[] = "Summary: $summary";
		if ( $title )       $lines[] = "Title: $title";
		if ( $term_reason ) $lines[] = "Termination Reason: $term_reason";
		if ( $error )       $lines[] = "Error: $error";
		$lines[] = "";
		$lines[] = "Conversation ID: " . ( $conv_id ?: 'n/a' );
		$lines[] = "";

		if ( ! empty( $transcript ) ) {
			$lines[] = "---";
			$lines[] = "Transcript:";
			foreach ( $transcript as $t ) {
				$role = ucfirst( $t['role'] ?? 'unknown' );
				$msg  = $t['message'] ?? '';
				if ( $msg !== '' ) {
					$lines[] = "$role: $msg";
				}
			}
		}

		if ( ! empty( $opts['send_raw'] ) ) {
			$lines[] = "";
			$lines[] = "Raw payload:";
			$lines[] = wp_json_encode( $payload, JSON_PRETTY_PRINT );
		}

		$to            = $opts['recipient_email'] ?? get_option( 'admin_email' );
		$email_body    = implode( "\n", $lines );
		$email_subject = 'ElevenLabs Conversation — ' . ( $title ?: ( $conv_id ?: 'Update' ) );
		$headers       = [ 'Content-Type: text/plain; charset=UTF-8' ];

		// Filters to allow an add-on to modify delivery (HTML, attachments, etc.)
		$email_subject = apply_filters( 'elcn_notifier_email_subject', $email_subject, $payload );
		$email_body    = apply_filters( 'elcn_notifier_email_body_text', $email_body, $payload );
		$is_html       = apply_filters( 'elcn_notifier_email_is_html', false, $payload );
		if ( $is_html ) {
			$headers = [ 'Content-Type: text/html; charset=UTF-8' ];
		}
		$headers     = apply_filters( 'elcn_notifier_email_headers', $headers, $payload );
		$attachments = apply_filters( 'elcn_notifier_email_attachments', [], $payload );

		$sent = wp_mail( $to, $email_subject, $email_body, $headers, $attachments );

		$this->log_webhook_event( $sent, $payload );

		return new WP_REST_Response( [ 'ok' => (bool) $sent, 'delivered_to' => $to ], $sent ? 200 : 500 );
	}

	private function compile_subject( $tpl, array $ctx ) {
		return strtr( $tpl, [
			'{{conversation_id}}' => $ctx['conversation_id'] ?? '',
			'{{agent_name}}'      => $ctx['agent_name'] ?? '',
			'{{ended_at}}'        => $ctx['ended_at'] ?? '',
			'{{user_name}}'       => $ctx['user_name'] ?? '',
			'{{user_email}}'      => $ctx['user_email'] ?? '',
		] );
	}

	public function handle_test_email() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'conversation-notifier-for-elevenlabs-agents' ) );
		}
		check_admin_referer( 'elcn_send_test_email' );

		$opts        = get_option( self::OPT_KEY, [] );
		// Sanitize the POSTed value first to satisfy PHPCS, then validate with is_email().
		$email_input = isset( $_POST['test_email_to'] ) ? sanitize_email( wp_unslash( $_POST['test_email_to'] ) ) : '';
		$to          = is_email( $email_input )
			? $email_input
			: ( $opts['recipient_email'] ?? get_option( 'admin_email' ) );

		$ctx = [
			'conversation_id' => 'TEST-' . substr( wp_generate_password( 8, false ), 0, 8 ),
			'agent_name'      => 'Test Agent',
			'ended_at'        => current_time( 'mysql' ),
			'user_name'       => 'Test User',
			'user_email'      => $to,
		];

		$subject = $this->compile_subject( $opts['subject_tpl'] ?? 'ElevenLabs conversation ended — {{conversation_id}}', $ctx );

		$lines = [
			"This is a test email from Conversation Notifier for ElevenLabs Agents.",
			"Agent: {$ctx['agent_name']}",
			"Ended: {$ctx['ended_at']}",
			"User: {$ctx['user_name']} <{$ctx['user_email']}>",
			"",
			"Conversation ID: {$ctx['conversation_id']}",
		];

		if ( ! empty( $opts['send_raw'] ) ) {
			$lines[] = '';
			$lines[] = 'Raw payload:';
			$lines[] = wp_json_encode( [ 'id' => $ctx['conversation_id'] ], JSON_PRETTY_PRINT );
		}

		$sent = wp_mail( $to, $subject, implode( "\n", $lines ), [ 'Content-Type: text/plain; charset=UTF-8' ] );

		$nonce = wp_create_nonce( 'elcn_test_result' );
		wp_safe_redirect( add_query_arg(
			[
				'page'     => 'el-conversation-notifier',
				'el_test'  => $sent ? 'ok' : 'fail',
				'_wpnonce' => $nonce,
			],
			admin_url( 'options-general.php' )
		) );
		exit;
	}

	public function handle_rotate_token() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'conversation-notifier-for-elevenlabs-agents' ) );
		}
		check_admin_referer( 'elcn_rotate_token' );

		$opts = get_option( self::OPT_KEY, [] );
		$opts['inbound_token'] = wp_generate_password( 24, false, false );
		update_option( self::OPT_KEY, $opts );

		$nonce = wp_create_nonce( 'elcn_rotated_notice' );
		wp_safe_redirect( add_query_arg(
			[
				'page'         => 'el-conversation-notifier',
				'el_rotated'   => '1',
				'_wpnonce_rot' => $nonce,
			],
			admin_url( 'options-general.php' )
		) );
		exit;
	}

	public function handle_self_test() {
		if ( ! current_user_can('manage_options') ) {
			wp_die( esc_html__('Unauthorized', 'conversation-notifier-for-elevenlabs-agents') );
		}
		check_admin_referer( 'elcn_self_test' );

		$opts = get_option( self::OPT_KEY, [] );
		$url  = rest_url( self::REST_NS_MAIN . self::REST_ROUTE );

		// Prefer query token since many UIs can’t set headers
		if ( ! empty($opts['inbound_token']) ) {
			$url = add_query_arg( 'el_token', $opts['inbound_token'], $url );
		}

		$payload = [
			'data' => [
				'status' => 'completed',
				'agent_id' => 'ag_selftest',
				'conversation_id' => 'conv_selftest',
				'metadata' => [
					'call_duration_secs' => 3,
					'termination_reason' => 'completed',
					'error' => [ 'reason' => '' ],
				],
				'conversation_initiation_client_data' => [
					'dynamic_variables' => [ 'system__time' => current_time('mysql') ]
				],
				'analysis' => [
					'transcript_summary' => 'ELCN self-test payload',
					'call_summary_title' => 'ELCN Self-Test'
				],
				'transcript' => [
					[ 'role' => 'agent', 'message' => 'Self-test ping' ]
				]
			]
		];

		$res = wp_remote_post( $url, [
			'headers' => [ 'Content-Type' => 'application/json' ],
			'body'    => wp_json_encode( $payload ),
			'timeout' => 15,
		] );

		$ok = ! is_wp_error($res) && (int) wp_remote_retrieve_response_code($res) < 400;
		$nonce = wp_create_nonce( 'elcn_selftest_result' );
		wp_safe_redirect( add_query_arg(
			[ 'page' => 'el-conversation-notifier', 'selftest' => $ok ? 'ok' : 'fail', '_wpnonce_self' => $nonce ],
			admin_url('options-general.php')
		) );
		exit;
	}

	public function maybe_purge_caches( $option ) {
		if ( $option !== self::OPT_KEY ) return;
		if ( function_exists('rocket_clean_domain') ) { rocket_clean_domain(); }
		if ( function_exists('lite_speed_purge_all') ) { lite_speed_purge_all(); }
		if ( function_exists('w3tc_flush_all') ) { w3tc_flush_all(); }
	}
}

new ELCN_Conversation_Notifier();


add_filter('wp_mail_from', function($email) {
    if (defined('ELCN_SENDING_EMAIL') && ELCN_SENDING_EMAIL) {
        $host = parse_url(home_url(), PHP_URL_HOST);
        return 'notifications@' . ($host ?: 'localhost');
    }
    return $email; // Return the default email if not sending from this plugin
});

add_filter('wp_mail_from_name', function($name) {
    if (defined('ELCN_SENDING_EMAIL') && ELCN_SENDING_EMAIL) {
        return 'ElevenLabs Notifier';
    }
    return $name; // Return the default name if not sending from this plugin
});

// Site Health check (gentle nudge for misconfig)
add_filter('site_status_tests', function($tests){
    $tests['direct']['elcn_notifier'] = [
        'label' => 'Conversation Notifier (ElevenLabs)',
        'test'  => function(){
            $opts = get_option( ELCN_Conversation_Notifier::OPT_KEY, [] );
            if ( empty($opts['recipient_email']) ) {
                return [
                    'label' => 'Recipient email is not set',
                    'status' => 'critical',
                    'badge' => ['label' => 'ElevenLabs', 'color' => 'blue'],
                    'description' => __('Set a Recipient Email in Settings → Conversation Notifier.', 'conversation-notifier-for-elevenlabs-agents'),
                    'actions' => [
                        sprintf('<a href="%s" class="button button-primary">%s</a>',
                          esc_url( admin_url('options-general.php?page=el-conversation-notifier') ),
                          esc_html__('Open Settings', 'conversation-notifier-for-elevenlabs-agents')
                        )
                    ],
                    'test' => 'elcn_notifier',
                ];
            }
            return [
                'label' => 'Notifier is configured',
                'status' => 'good',
                'badge' => ['label' => 'ElevenLabs', 'color' => 'blue'],
                'test' => 'elcn_notifier',
            ];
        }
    ];
    return $tests;
});
