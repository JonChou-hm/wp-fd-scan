<?php
/**
 * Plugin Name:       Livingston Enquiry CC & Webhooks
 * Description:       CC / BCC every enquiry email from Elementor Pro and Gravity Forms to extra addresses, and send each submission to Zapier (or any webhook URL).
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Livingston Market Agency
 * Author URI:        https://livingstonmarketagency.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       livingston-enquiry-cc-webhooks
 *
 * @package LivingstonEnquiryCCWebhooks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ECCW_VERSION', '1.0.0' );
define( 'ECCW_FILE', __FILE__ );

/**
 * Main plugin class.
 */
final class ECCW_Plugin {

	const OPTION     = 'eccw_settings';
	const LOG_OPTION = 'eccw_last_webhook';
	const MARKER     = 'X-ECCW-Enquiry: elementor';

	/**
	 * Email addresses the visitor typed into the current Elementor submission.
	 *
	 * @var string[]
	 */
	private static $visitor_emails = array();

	/**
	 * Wire up hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_eccw_test_email', array( __CLASS__, 'send_test_email' ) );
		add_action( 'admin_post_eccw_test_webhook', array( __CLASS__, 'send_test_webhook' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ECCW_FILE ), array( __CLASS__, 'action_links' ) );

		// Elementor Pro.
		add_action( 'elementor_pro/forms/process', array( __CLASS__, 'elementor_capture_record' ), 1 );
		add_filter( 'elementor_pro/forms/wp_mail_headers', array( __CLASS__, 'elementor_headers' ), 20 );
		add_filter( 'wp_mail', array( __CLASS__, 'wp_mail_filter' ), 20 );
		add_action( 'elementor_pro/forms/new_record', array( __CLASS__, 'elementor_webhook' ), 20, 2 );

		// Gravity Forms.
		add_filter( 'gform_notification', array( __CLASS__, 'gravity_notification' ), 20, 3 );
		add_action( 'gform_after_submission', array( __CLASS__, 'gravity_webhook' ), 20, 2 );
	}

	/**
	 * On activation, import settings from the earlier client-only build if present.
	 */
	public static function activate() {
		if ( false !== get_option( self::OPTION ) ) {
			return;
		}
		$legacy = get_option( 'sc_enquiry_cc_settings' );
		if ( is_array( $legacy ) ) {
			update_option( self::OPTION, wp_parse_args( $legacy, self::defaults() ) );
		}
	}

	/* ------------------------------------------------------------------ *
	 * Settings
	 * ------------------------------------------------------------------ */

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'cc'                => '',
			'bcc'               => '',
			'elementor'         => 1,
			'gravity'           => 1,
			'skip_confirmation' => 1,
			'webhooks'          => '',
			'webhook_meta'      => 0,
		);
	}

	/**
	 * Saved settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		return wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
	}

	/**
	 * Turn "a@x.com, b@y.com; c@z.com" into a clean, de-duplicated array of valid emails.
	 *
	 * @param string $raw Raw input.
	 * @return string[]
	 */
	public static function parse_emails( $raw ) {
		$parts = preg_split( '/[\s,;]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY );
		$out   = array();
		foreach ( $parts as $p ) {
			$p = sanitize_email( $p );
			if ( $p && is_email( $p ) ) {
				$out[ strtolower( $p ) ] = $p;
			}
		}
		return array_values( $out );
	}

	/**
	 * One URL per line → array of valid http(s) URLs.
	 *
	 * @param string $raw Raw input.
	 * @return string[]
	 */
	public static function parse_urls( $raw ) {
		$parts = preg_split( '/[\r\n]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY );
		$out   = array();
		foreach ( $parts as $p ) {
			$p = esc_url_raw( trim( $p ), array( 'https', 'http' ) );
			if ( $p && wp_http_validate_url( $p ) ) {
				$out[ $p ] = $p;
			}
		}
		return array_values( $out );
	}

	/**
	 * Register the option.
	 */
	public static function register_settings() {
		register_setting(
			'eccw',
			self::OPTION,
			array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) )
		);
	}

	/**
	 * Sanitize settings.
	 *
	 * @param mixed $in Submitted values.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$in = (array) $in;
		return array(
			'cc'                => implode( ', ', self::parse_emails( $in['cc'] ?? '' ) ),
			'bcc'               => implode( ', ', self::parse_emails( $in['bcc'] ?? '' ) ),
			'elementor'         => empty( $in['elementor'] ) ? 0 : 1,
			'gravity'           => empty( $in['gravity'] ) ? 0 : 1,
			'skip_confirmation' => empty( $in['skip_confirmation'] ) ? 0 : 1,
			'webhooks'          => implode( "\n", self::parse_urls( $in['webhooks'] ?? '' ) ),
			'webhook_meta'      => empty( $in['webhook_meta'] ) ? 0 : 1,
		);
	}

	/**
	 * Add the settings page.
	 */
	public static function admin_menu() {
		add_options_page(
			__( 'Livingston Enquiry CC & Webhooks', 'livingston-enquiry-cc-webhooks' ),
			__( 'Livingston Enquiry CC & Webhooks', 'livingston-enquiry-cc-webhooks' ),
			'manage_options',
			'livingston-enquiry-cc-webhooks',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'options-general.php?page=livingston-enquiry-cc-webhooks' ) ) . '">' . esc_html__( 'Settings', 'livingston-enquiry-cc-webhooks' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Render the settings page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s         = self::get();
		$name      = self::OPTION;
		$elementor = defined( 'ELEMENTOR_PRO_VERSION' );
		$gravity   = class_exists( 'GFForms' );
		$last      = get_option( self::LOG_OPTION );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag set by our own redirect.
		$notice  = isset( $_GET['eccw_notice'] ) ? sanitize_key( wp_unslash( $_GET['eccw_notice'] ) ) : '';
		$notices = array(
			'email_ok'   => array( 'success', __( 'Test email sent. Check the CC / BCC inboxes (and spam).', 'livingston-enquiry-cc-webhooks' ) ),
			'email_fail' => array( 'error', __( 'Test email failed. Check your site\'s mail / SMTP setup.', 'livingston-enquiry-cc-webhooks' ) ),
			'hook_ok'    => array( 'success', __( 'Test data sent to your webhook(s). In Zapier, click "Test trigger" to see it.', 'livingston-enquiry-cc-webhooks' ) ),
			'hook_fail'  => array( 'error', __( 'At least one webhook did not accept the test. See "Last webhook delivery" below.', 'livingston-enquiry-cc-webhooks' ) ),
			'hook_none'  => array( 'warning', __( 'Add and save a webhook URL first.', 'livingston-enquiry-cc-webhooks' ) ),
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Livingston Enquiry CC & Webhooks', 'livingston-enquiry-cc-webhooks' ); ?></h1>

			<?php if ( isset( $notices[ $notice ] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notices[ $notice ][0] ); ?> is-dismissible"><p><?php echo esc_html( $notices[ $notice ][1] ); ?></p></div>
			<?php endif; ?>

			<p>
				<?php esc_html_e( 'Elementor Pro:', 'livingston-enquiry-cc-webhooks' ); ?>
				<strong style="color:<?php echo $elementor ? '#00a32a' : '#b32d2e'; ?>"><?php echo $elementor ? esc_html__( 'detected', 'livingston-enquiry-cc-webhooks' ) : esc_html__( 'not active', 'livingston-enquiry-cc-webhooks' ); ?></strong>
				&nbsp;|&nbsp;
				<?php esc_html_e( 'Gravity Forms:', 'livingston-enquiry-cc-webhooks' ); ?>
				<strong style="color:<?php echo $gravity ? '#00a32a' : '#b32d2e'; ?>"><?php echo $gravity ? esc_html__( 'detected', 'livingston-enquiry-cc-webhooks' ) : esc_html__( 'not active', 'livingston-enquiry-cc-webhooks' ); ?></strong>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( 'eccw' ); ?>

				<h2><?php esc_html_e( 'Email copies', 'livingston-enquiry-cc-webhooks' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="eccw-cc"><?php esc_html_e( 'CC addresses', 'livingston-enquiry-cc-webhooks' ); ?></label></th>
						<td>
							<input type="text" id="eccw-cc" class="large-text" name="<?php echo esc_attr( $name ); ?>[cc]" value="<?php echo esc_attr( $s['cc'] ); ?>" placeholder="office@example.com, sales@example.com">
							<p class="description"><?php esc_html_e( 'Separate multiple addresses with commas. Visible to other recipients.', 'livingston-enquiry-cc-webhooks' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="eccw-bcc"><?php esc_html_e( 'BCC addresses', 'livingston-enquiry-cc-webhooks' ); ?></label></th>
						<td>
							<input type="text" id="eccw-bcc" class="large-text" name="<?php echo esc_attr( $name ); ?>[bcc]" value="<?php echo esc_attr( $s['bcc'] ); ?>" placeholder="leads@example.com">
							<p class="description"><?php esc_html_e( 'Optional hidden copy. Recipients will not see these addresses.', 'livingston-enquiry-cc-webhooks' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Apply to', 'livingston-enquiry-cc-webhooks' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[elementor]" value="1" <?php checked( $s['elementor'] ); ?>> <?php esc_html_e( 'Elementor Pro forms', 'livingston-enquiry-cc-webhooks' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[gravity]" value="1" <?php checked( $s['gravity'] ); ?>> <?php esc_html_e( 'Gravity Forms', 'livingston-enquiry-cc-webhooks' ); ?></label>
							<p class="description"><?php esc_html_e( 'Controls both the email copies and the webhook.', 'livingston-enquiry-cc-webhooks' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Customer confirmations', 'livingston-enquiry-cc-webhooks' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[skip_confirmation]" value="1" <?php checked( $s['skip_confirmation'] ); ?>> <?php esc_html_e( 'Do not CC the auto-reply that goes to the visitor', 'livingston-enquiry-cc-webhooks' ); ?></label>
							<p class="description"><?php esc_html_e( 'Skips Elementor emails addressed to the email the visitor entered (usually "Email 2") and Gravity Forms notifications whose "Send To" is a form field.', 'livingston-enquiry-cc-webhooks' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Zapier / webhook', 'livingston-enquiry-cc-webhooks' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="eccw-hooks"><?php esc_html_e( 'Webhook URLs', 'livingston-enquiry-cc-webhooks' ); ?></label></th>
						<td>
							<textarea id="eccw-hooks" class="large-text code" rows="3" name="<?php echo esc_attr( $name ); ?>[webhooks]" placeholder="https://hooks.zapier.com/hooks/catch/123456/abcdef/"><?php echo esc_textarea( $s['webhooks'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One URL per line. Every submission is sent as JSON (POST). In Zapier, use the "Webhooks by Zapier → Catch Hook" trigger and paste its URL here. Works with Make, n8n, GoHighLevel inbound webhooks and similar tools too.', 'livingston-enquiry-cc-webhooks' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Extra data', 'livingston-enquiry-cc-webhooks' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[webhook_meta]" value="1" <?php checked( $s['webhook_meta'] ); ?>> <?php esc_html_e( 'Include visitor IP address and browser (user agent)', 'livingston-enquiry-cc-webhooks' ); ?></label>
							<p class="description"><?php esc_html_e( 'Off by default. This is personal data, so mention it in your privacy policy if you turn it on.', 'livingston-enquiry-cc-webhooks' ); ?></p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<hr>
			<h2><?php esc_html_e( 'Tests', 'livingston-enquiry-cc-webhooks' ); ?></h2>
			<p>
				<?php
				/* translators: %s: site admin email address. */
				printf( esc_html__( 'The test email goes to the site admin address (%s) with your saved CC / BCC. The test webhook sends sample data to your saved URLs.', 'livingston-enquiry-cc-webhooks' ), esc_html( get_option( 'admin_email' ) ) );
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:8px">
				<input type="hidden" name="action" value="eccw_test_email">
				<?php wp_nonce_field( 'eccw_test_email' ); ?>
				<?php submit_button( __( 'Send test email', 'livingston-enquiry-cc-webhooks' ), 'secondary', 'submit', false ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block">
				<input type="hidden" name="action" value="eccw_test_webhook">
				<?php wp_nonce_field( 'eccw_test_webhook' ); ?>
				<?php submit_button( __( 'Send test webhook', 'livingston-enquiry-cc-webhooks' ), 'secondary', 'submit', false ); ?>
			</form>

			<?php if ( is_array( $last ) ) : ?>
				<h3><?php esc_html_e( 'Last webhook delivery', 'livingston-enquiry-cc-webhooks' ); ?></h3>
				<p>
					<?php echo esc_html( $last['time'] ?? '' ); ?> —
					<code><?php echo esc_html( $last['url'] ?? '' ); ?></code> —
					<strong><?php echo esc_html( $last['result'] ?? '' ); ?></strong>
				</p>
			<?php endif; ?>

			<hr>
			<p class="description">
				<?php
				printf(
					/* translators: %s: link to agency website. */
					esc_html__( 'Built by %s.', 'livingston-enquiry-cc-webhooks' ),
					'<a href="https://livingstonmarketagency.com/" target="_blank" rel="noopener">Livingston Market Agency</a>' // Static, safe markup.
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Admin-post handler: test email.
	 */
	public static function send_test_email() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'livingston-enquiry-cc-webhooks' ) );
		}
		check_admin_referer( 'eccw_test_email' );

		$s       = self::get();
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		foreach ( self::parse_emails( $s['cc'] ) as $e ) {
			$headers[] = 'Cc: ' . $e;
		}
		foreach ( self::parse_emails( $s['bcc'] ) as $e ) {
			$headers[] = 'Bcc: ' . $e;
		}
		$ok = wp_mail(
			get_option( 'admin_email' ),
			'[' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '] ' . __( 'Enquiry CC test', 'livingston-enquiry-cc-webhooks' ),
			'<p>' . esc_html__( 'This is a test from the Livingston Enquiry CC & Webhooks plugin. If you received it as a CC or BCC, it is working.', 'livingston-enquiry-cc-webhooks' ) . '</p>',
			$headers
		);

		self::redirect( $ok ? 'email_ok' : 'email_fail' );
	}

	/**
	 * Admin-post handler: test webhook.
	 */
	public static function send_test_webhook() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'livingston-enquiry-cc-webhooks' ) );
		}
		check_admin_referer( 'eccw_test_webhook' );

		$urls = self::parse_urls( self::get()['webhooks'] );
		if ( ! $urls ) {
			self::redirect( 'hook_none' );
		}

		$payload = self::build_payload(
			'test',
			'Test form',
			'0',
			array(
				'Name'    => 'Test Person',
				'Email'   => 'test@example.com',
				'Phone'   => '07700 900000',
				'Message' => 'This is a test submission from Livingston Enquiry CC & Webhooks.',
			),
			home_url( '/' )
		);

		$all_ok = true;
		foreach ( $urls as $url ) {
			$all_ok = self::post( $url, $payload, true ) && $all_ok;
		}
		self::redirect( $all_ok ? 'hook_ok' : 'hook_fail' );
	}

	/**
	 * Redirect back to the settings page with a notice.
	 *
	 * @param string $notice Notice key.
	 */
	private static function redirect( $notice ) {
		wp_safe_redirect( admin_url( 'options-general.php?page=livingston-enquiry-cc-webhooks&eccw_notice=' . $notice ) );
		exit;
	}

	/* ------------------------------------------------------------------ *
	 * Email: Elementor Pro
	 * ------------------------------------------------------------------ */

	/**
	 * Runs after validation, before Elementor's actions (Email, Email 2…) fire.
	 *
	 * @param object $record Elementor form record.
	 */
	public static function elementor_capture_record( $record ) {
		self::$visitor_emails = array();
		foreach ( self::elementor_raw_fields( $record ) as $field ) {
			$val = isset( $field['value'] ) ? trim( (string) $field['value'] ) : '';
			if ( $val && is_email( $val ) ) {
				self::$visitor_emails[] = strtolower( $val );
			}
		}
	}

	/**
	 * Tag Elementor form emails so the wp_mail filter knows which ones to CC.
	 *
	 * @param string|array $headers Mail headers.
	 * @return string|array
	 */
	public static function elementor_headers( $headers ) {
		if ( ! self::get()['elementor'] ) {
			return $headers;
		}
		if ( is_array( $headers ) ) {
			$headers[] = self::MARKER;
			return $headers;
		}
		$headers = (string) $headers;
		if ( '' !== $headers && "\n" !== substr( $headers, -1 ) ) {
			$headers .= "\r\n";
		}
		return $headers . self::MARKER . "\r\n";
	}

	/**
	 * Add CC / BCC to tagged Elementor emails, skipping the visitor's own auto-reply if set.
	 *
	 * @param array $args wp_mail() arguments.
	 * @return array
	 */
	public static function wp_mail_filter( $args ) {
		$headers = $args['headers'] ?? '';
		$is_arr  = is_array( $headers );
		$lines   = $is_arr ? $headers : preg_split( "/\r\n|\n/", (string) $headers );

		$found = false;
		$clean = array();
		foreach ( $lines as $line ) {
			if ( 0 === stripos( trim( $line ), 'X-ECCW-Enquiry:' ) ) {
				$found = true;
				continue;
			}
			if ( '' !== trim( $line ) ) {
				$clean[] = $line;
			}
		}
		if ( ! $found ) {
			return $args;
		}

		$s               = self::get();
		$to              = is_array( $args['to'] ) ? $args['to'] : explode( ',', (string) $args['to'] );
		$to              = array_filter(
			array_map(
				static function ( $t ) {
					if ( preg_match( '/<([^>]+)>/', $t, $m ) ) {
						$t = $m[1];
					}
					return strtolower( trim( $t ) );
				},
				$to
			)
		);
		$is_confirmation = $to && self::$visitor_emails && ! array_diff( $to, self::$visitor_emails );

		if ( ! ( $is_confirmation && $s['skip_confirmation'] ) ) {
			foreach ( self::parse_emails( $s['cc'] ) as $e ) {
				$clean[] = 'Cc: ' . $e;
			}
			foreach ( self::parse_emails( $s['bcc'] ) as $e ) {
				$clean[] = 'Bcc: ' . $e;
			}
		}

		$args['headers'] = $is_arr ? $clean : implode( "\r\n", $clean );
		return $args;
	}

	/* ------------------------------------------------------------------ *
	 * Email: Gravity Forms
	 * ------------------------------------------------------------------ */

	/**
	 * Add CC / BCC to Gravity Forms notifications.
	 *
	 * @param array $notification Notification config.
	 * @param array $form         Form.
	 * @param array $entry        Entry.
	 * @return array
	 */
	public static function gravity_notification( $notification, $form, $entry ) {
		$s = self::get();
		if ( ! $s['gravity'] ) {
			return $notification;
		}
		if ( $s['skip_confirmation'] && isset( $notification['toType'] ) && 'field' === $notification['toType'] ) {
			return $notification;
		}

		foreach ( array( 'cc', 'bcc' ) as $key ) {
			$add = self::parse_emails( $s[ $key ] );
			if ( $add ) {
				$existing             = isset( $notification[ $key ] ) ? trim( (string) $notification[ $key ] ) : '';
				$notification[ $key ] = trim( $existing . ( $existing ? ', ' : '' ) . implode( ', ', $add ), ', ' );
			}
		}
		return $notification;
	}

	/* ------------------------------------------------------------------ *
	 * Webhooks
	 * ------------------------------------------------------------------ */

	/**
	 * Raw Elementor fields array.
	 *
	 * @param object $record Elementor form record.
	 * @return array
	 */
	private static function elementor_raw_fields( $record ) {
		if ( ! is_object( $record ) || ! method_exists( $record, 'get' ) ) {
			return array();
		}
		return (array) $record->get( 'fields' );
	}

	/**
	 * Elementor submission → webhook.
	 *
	 * @param object $record  Elementor form record.
	 * @param object $handler Ajax handler.
	 */
	public static function elementor_webhook( $record, $handler = null ) {
		$s = self::get();
		if ( ! $s['elementor'] || ! self::parse_urls( $s['webhooks'] ) ) {
			return;
		}

		$fields = array();
		foreach ( self::elementor_raw_fields( $record ) as $id => $field ) {
			$label = ! empty( $field['title'] ) ? $field['title'] : ( $field['id'] ?? $id );
			$value = $field['value'] ?? '';
			if ( is_array( $value ) ) {
				$value = implode( ', ', $value );
			}
			$fields[ self::unique_key( $fields, (string) $label ) ] = (string) $value;
		}

		$form_name = (string) $record->get_form_settings( 'form_name' );
		$form_id   = (string) $record->get_form_settings( 'id' );
		$meta      = (array) $record->get( 'meta' );
		$page_url  = isset( $meta['page_url']['value'] ) ? (string) $meta['page_url']['value'] : '';

		self::dispatch( self::build_payload( 'elementor', $form_name, $form_id, $fields, $page_url ) );
	}

	/**
	 * Gravity Forms submission → webhook.
	 *
	 * @param array $entry Entry.
	 * @param array $form  Form.
	 */
	public static function gravity_webhook( $entry, $form ) {
		$s = self::get();
		if ( ! $s['gravity'] || ! self::parse_urls( $s['webhooks'] ) ) {
			return;
		}
		if ( isset( $entry['status'] ) && 'spam' === $entry['status'] ) {
			return;
		}

		$skip   = array( 'html', 'section', 'page', 'captcha', 'password' );
		$fields = array();
		foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
			$type = is_object( $field ) ? $field->type : ( $field['type'] ?? '' );
			if ( in_array( $type, $skip, true ) ) {
				continue;
			}
			$label = is_object( $field ) ? $field->label : ( $field['label'] ?? '' );
			$fid   = is_object( $field ) ? $field->id : ( $field['id'] ?? '' );

			if ( is_object( $field ) && method_exists( $field, 'get_value_export' ) ) {
				$value = $field->get_value_export( $entry, $fid, true );
			} else {
				$value = $entry[ (string) $fid ] ?? '';
			}
			$label = '' !== (string) $label ? $label : 'field_' . $fid;
			$fields[ self::unique_key( $fields, (string) $label ) ] = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
		}

		self::dispatch(
			self::build_payload(
				'gravity_forms',
				(string) ( $form['title'] ?? '' ),
				(string) ( $form['id'] ?? '' ),
				$fields,
				(string) ( $entry['source_url'] ?? '' ),
				(string) ( $entry['id'] ?? '' )
			)
		);
	}

	/**
	 * Avoid overwriting fields that share a label.
	 *
	 * @param array  $fields Existing fields.
	 * @param string $label  Desired key.
	 * @return string
	 */
	private static function unique_key( $fields, $label ) {
		$key = $label;
		$n   = 2;
		while ( array_key_exists( $key, $fields ) ) {
			$key = $label . ' ' . $n;
			++$n;
		}
		return $key;
	}

	/**
	 * Build the JSON payload.
	 *
	 * @param string $source   elementor | gravity_forms | test.
	 * @param string $form     Form name.
	 * @param string $form_id  Form ID.
	 * @param array  $fields   Label => value.
	 * @param string $page_url Page the form was submitted from.
	 * @param string $entry_id Gravity Forms entry ID.
	 * @return array
	 */
	private static function build_payload( $source, $form, $form_id, $fields, $page_url = '', $entry_id = '' ) {
		$payload = array(
			'source'       => $source,
			'form_name'    => $form,
			'form_id'      => $form_id,
			'entry_id'     => $entry_id,
			'site_name'    => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'site_url'     => home_url( '/' ),
			'page_url'     => $page_url,
			'submitted_at' => wp_date( 'c' ),
			'fields'       => $fields,
		);

		if ( self::get()['webhook_meta'] ) {
			$payload['ip_address'] = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
			$payload['user_agent'] = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		}

		/**
		 * Filter the webhook payload before it is sent.
		 *
		 * @param array  $payload Payload.
		 * @param string $source  elementor | gravity_forms | test.
		 */
		return apply_filters( 'eccw_webhook_payload', $payload, $source );
	}

	/**
	 * Send a payload to every saved webhook URL (non-blocking so forms stay fast).
	 *
	 * @param array $payload Payload.
	 */
	private static function dispatch( $payload ) {
		foreach ( self::parse_urls( self::get()['webhooks'] ) as $url ) {
			self::post( $url, $payload, false );
		}
	}

	/**
	 * POST JSON to a URL.
	 *
	 * @param string $url      URL.
	 * @param array  $payload  Payload.
	 * @param bool   $blocking Wait for the response (used for tests).
	 * @return bool
	 */
	private static function post( $url, $payload, $blocking ) {
		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout'  => $blocking ? 15 : 5,
				'blocking' => $blocking,
				'headers'  => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'     => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			$ok     = false;
			$result = $response->get_error_message();
		} elseif ( ! $blocking ) {
			$ok     = true;
			$result = __( 'sent (not waiting for reply)', 'livingston-enquiry-cc-webhooks' );
		} else {
			$code   = (int) wp_remote_retrieve_response_code( $response );
			$ok     = $code >= 200 && $code < 300;
			$result = 'HTTP ' . $code;
		}

		update_option(
			self::LOG_OPTION,
			array(
				'time'   => wp_date( 'Y-m-d H:i:s' ),
				'url'    => preg_replace( '#^(https?://[^/]+/).*$#', '$1…', $url ),
				'result' => $result,
			),
			false
		);

		return $ok;
	}
}

register_activation_hook( __FILE__, array( 'ECCW_Plugin', 'activate' ) );
ECCW_Plugin::init();
