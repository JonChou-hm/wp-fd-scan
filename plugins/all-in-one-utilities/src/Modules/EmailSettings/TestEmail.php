<?php
/**
 * Test email.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\EmailSettings;

use WordTenance\AllInOneUtilities\Admin\Settings\Field;
use WordTenance\AllInOneUtilities\Emails\Email;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings → Emails → Test Email: send a test message to any address and
 * see straight away whether WordPress handed it over, or the error it
 * gave. Sent over AJAX, since the settings screen is itself one form.
 *
 * "Sent" only means the server accepted it: it can still be held back or
 * land in spam, which the result says.
 */
final class TestEmail {

	public const TYPE = 'aiou_test_email';

	private const AJAX = 'aiou_send_test_email';

	/**
	 * The last wp_mail() error in this request.
	 *
	 * @var string
	 */
	private static $error = '';

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'aiou_settings_render_field_' . self::TYPE, array( $this, 'render' ) );
		add_action( 'wp_ajax_' . self::AJAX, array( $this, 'send' ) );
	}

	/**
	 * The section's field.
	 *
	 * @return Field
	 */
	public static function field(): Field {
		return new Field(
			'test',
			__( 'Send a test to', 'all-in-one-utilities' ),
			self::TYPE,
			'',
			array(), // args.
			static function (): string {
				return '';
			},
			null, // doc.
			10
		);
	}

	/**
	 * The address box, button, and result.
	 *
	 * @return void
	 */
	public function render(): void {
		?>
		<div class="aiou-test-email">
			<div class="aiou-test-email__row">
				<input type="email" class="regular-text" id="aiou-test-email-to" value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>" aria-label="<?php esc_attr_e( 'Send a test to', 'all-in-one-utilities' ); ?>" />
				<button type="button" class="button button-primary aiou-test-email__send" id="aiou-test-email-send" title="<?php esc_attr_e( 'Send test email', 'all-in-one-utilities' ); ?>">
					<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path fill="currentColor" d="M2.4 20.4 21.3 12.4a.45.45 0 0 0 0-.8L2.4 3.6a.45.45 0 0 0-.62.53L4.2 11.2 13 12l-8.8.8-2.42 7.07a.45.45 0 0 0 .62.53z"/></svg>
					<span class="screen-reader-text"><?php esc_html_e( 'Send test email', 'all-in-one-utilities' ); ?></span>
				</button>
			</div>
			<p class="aiou-test-email__result" id="aiou-test-email-result" role="status"></p>
		</div>
		<script>
		( function () {
			var button = document.getElementById( 'aiou-test-email-send' );
			var result = document.getElementById( 'aiou-test-email-result' );
			if ( ! button ) { return;
			}
			// Enter in the address box sends too.
			document.getElementById( 'aiou-test-email-to' ).addEventListener( 'keydown', function ( e ) {
				if ( 'Enter' === e.key ) {
					e.preventDefault();
					button.click();
				}
			} );
			button.addEventListener( 'click', function () {
				var data = new FormData();
				data.append( 'action', <?php echo wp_json_encode( self::AJAX ); ?> );
				data.append( 'nonce', <?php echo wp_json_encode( wp_create_nonce( self::AJAX ) ); ?> );
				data.append( 'to', document.getElementById( 'aiou-test-email-to' ).value );
				button.disabled = true;
				result.textContent = <?php echo wp_json_encode( __( 'Sending…', 'all-in-one-utilities' ) ); ?>;
				fetch( ajaxurl, { method: 'POST', credentials: 'same-origin', body: data } )
					.then( function ( r ) { return r.json();
			} )
					.then( function ( r ) {
						result.textContent = r && r.data ? r.data.message : <?php echo wp_json_encode( __( 'Something went wrong.', 'all-in-one-utilities' ) ); ?>;
						result.className = 'aiou-test-email__result ' + ( r && r.success ? 'aiou-test-email__result--ok' : 'aiou-test-email__result--error' );
					} )
					.catch( function () { result.textContent = <?php echo wp_json_encode( __( 'Something went wrong.', 'all-in-one-utilities' ) ); ?>;
			} )
					.finally( function () { button.disabled = false;
			} );
			} );
		}() );
		</script>
		<?php
	}

	/**
	 * Remember a wp_mail() error.
	 *
	 * @param \WP_Error $error Error.
	 * @return void
	 */
	public static function capture_error( $error ): void {
		if ( $error instanceof \WP_Error ) {
			self::$error = $error->get_error_message();
		}
	}

	/**
	 * AJAX: send it.
	 *
	 * @return void
	 */
	public function send(): void {

		check_ajax_referer( self::AJAX, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to do that.', 'all-in-one-utilities' ) ), 403 );
		}

		$to = isset( $_POST['to'] ) ? sanitize_email( wp_unslash( $_POST['to'] ) ) : '';

		if ( ! is_email( $to ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid email address.', 'all-in-one-utilities' ) ) );
		}

		$site = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		/* translators: %s: site name */
		$subject = sprintf( __( '[%s] Test email', 'all-in-one-utilities' ), $site );
		$body    = '<p>' . sprintf(
			/* translators: 1: site name, 2: date and time */
			esc_html__( 'This is a test email from %1$s, sent %2$s. If you can read it, your site can send email.', 'all-in-one-utilities' ),
			esc_html( $site ),
			esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) )
		) . '</p>';

		add_action( 'wp_mail_failed', array( self::class, 'capture_error' ) );

		$sent = wp_mail( $to, $subject, Email::layout( $body, $subject ), array( 'Content-Type: text/html; charset=UTF-8' ) );

		if ( $sent ) {
			wp_send_json_success(
				array(
					/* translators: %s: email address */
					'message' => sprintf( __( 'Sent to %s. If it doesn\'t arrive within a few minutes, check the spam folder; if it\'s not there either, your host may be blocking email, and an SMTP service is the usual fix.', 'all-in-one-utilities' ), $to ),
				)
			);
		}

		wp_send_json_error(
			array(
				/* translators: %s: error message */
				'message' => sprintf( __( 'WordPress couldn\'t send it: %s', 'all-in-one-utilities' ), '' === self::$error ? __( 'no reason given', 'all-in-one-utilities' ) : self::$error ),
			)
		);
	}
}
