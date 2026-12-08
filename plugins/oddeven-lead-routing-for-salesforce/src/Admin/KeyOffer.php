<?php
/**
 * Offers to generate an encryption key from inside the admin.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Admin;

use OddevenLeadRouting\Security\Capabilities;
use OddevenLeadRouting\Security\Encryption;
use OddevenLeadRouting\Security\WpConfigWriter;
use OddevenLeadRouting\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Generates `LBSF_ENCRYPTION_KEY` for an administrator who has wp-admin but no shell.
 *
 * The key has to end up in wp-config.php. Most people running this plugin have a
 * wp-admin login and no hosting access, so this generates the key and, when the web
 * server can write that file, puts it there itself through {@see WpConfigWriter}.
 * When it cannot -- read-only file, FTP-only host, `DISALLOW_FILE_MODS`, or a user
 * who is not an administrator -- it shows the key once with the line to paste and
 * says exactly why it could not do more.
 *
 * **The key is never stored in the database.** It is generated inside the request
 * that asked for it, written to wp-config.php or printed, and forgotten. Writing it
 * to an option or transient, even briefly, would put the key in the same database
 * as the ciphertext it protects, and a key left lying there by an administrator who
 * never finished the job would be a worse outcome than no key at all. Reloading the
 * page therefore shows either nothing, because the constant is now detected, or the
 * button again -- never the key.
 *
 * The request is handled where it lands rather than through admin-post and a
 * redirect: a redirect would need somewhere to carry the key for the backup copy,
 * and there is deliberately nowhere. A re-submitted POST after a successful write is
 * harmless, because the offer is no longer made once the constant exists. Every
 * path carries a nonce and a capability check; the write additionally requires the
 * administrator role's `manage_options`, because changing wp-config.php reaches
 * beyond this plugin's own data.
 */
final class KeyOffer {

	/**
	 * Nonce action.
	 */
	public const ACTION = 'lbsf_generate_key';

	/**
	 * Request field that asks for a key.
	 */
	private const FIELD = 'lbsf_generate_key';

	/**
	 * Encryption, for the key state.
	 *
	 * @var Encryption
	 */
	private $encryption;

	/**
	 * Whether this request is a verified generate request; null until checked.
	 *
	 * @var bool|null
	 */
	private $requested = null;

	/**
	 * Constructor.
	 *
	 * @param Encryption $encryption Encryption service.
	 */
	public function __construct( Encryption $encryption ) {
		$this->encryption = $encryption;
	}

	/**
	 * Whether offering a key would help.
	 *
	 * It helps when the constant is absent, malformed or the wrong length. It does
	 * not help when sodium is missing: a key cannot be used without it, and the fix is
	 * the host's, not the administrator's.
	 *
	 * @return bool
	 */
	public function is_offered(): bool {
		return ! $this->encryption->is_available() && 'sodium_unavailable' !== $this->encryption->get_key_error();
	}

	/**
	 * Whether the current request asks for a key, with a valid nonce and the right
	 * capability.
	 *
	 * Only the screen the form posts to should call this. A request that carries the
	 * field but fails either check ends here, as every admin action does.
	 *
	 * @return bool
	 */
	public function is_requested(): bool {
		if ( null !== $this->requested ) {
			return $this->requested;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only detecting the field; the nonce is verified immediately below before anything happens.
		if ( ! isset( $_POST[ self::FIELD ] ) || ! $this->is_offered() ) {
			$this->requested = false;

			return false;
		}

		if ( ! Capabilities::current_user_can( Capabilities::EDIT_SETTINGS ) ) {
			wp_die(
				esc_html__( 'You do not have permission to generate an encryption key.', 'oddeven-lead-routing-for-salesforce' ),
				'',
				array( 'response' => 403 )
			);
		}

		check_admin_referer( self::ACTION );

		$this->requested = true;

		return true;
	}

	/**
	 * The button, for the status region on every one of our screens.
	 *
	 * Posts to the dashboard, which is the only screen that renders the result.
	 *
	 * @return void
	 */
	public function render_offer(): void {
		if ( ! $this->is_offered() ) {
			return;
		}

		echo '<div id="lbsf-key-offer">';

		if ( ! Capabilities::current_user_can( Capabilities::EDIT_SETTINGS ) ) {
			echo '<p>' . esc_html__( 'Someone with permission to change settings can generate a key from this screen; it then needs adding to wp-config.php.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
			echo '</div>';

			return;
		}

		echo '<p>' . esc_html__( 'You do not need server access. Generate a key here and it is added to wp-config.php for you; if that file cannot be written, you are shown the key to add yourself. Either way it is shown once for you to keep a copy, and this plugin stores it nowhere else.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
		echo '<form method="post" action="' . esc_url( add_query_arg( 'page', DashboardPage::SLUG, admin_url( 'admin.php' ) ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="' . esc_attr( self::FIELD ) . '" value="1">';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Generate a key', 'oddeven-lead-routing-for-salesforce' ) . '</button></p>';
		echo '</form>';
		echo '</div>';
	}

	/**
	 * Generate the key, put it in wp-config.php if that is possible, and show it once.
	 *
	 * Call only after {@see self::is_requested()} returned true.
	 *
	 * @return void
	 */
	public function render_generated(): void {
		if ( true !== $this->requested ) {
			return;
		}

		$key     = Encryption::generate_key();
		$line    = sprintf( "define( '%s', '%s' );", Encryption::KEY_CONSTANT, $key );
		$written = $this->write( $key );

		if ( $written->is_ok() ) {
			echo '<div class="lbsf-status lbsf-status--success" id="lbsf-key-generated">';
			echo '<p><strong>' . esc_html__( 'Done — the key is now in wp-config.php.', 'oddeven-lead-routing-for-salesforce' ) . '</strong></p>';
			echo '<p>' . esc_html__( 'Copy it to your password manager now. It will not be shown again, and without it the Salesforce credentials stored under it cannot be recovered by anyone.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
			$this->render_key_line( $line, __( 'Reload this page: the warning above should be gone.', 'oddeven-lead-routing-for-salesforce' ) );
			echo '</div>';
		} else {
			echo '<div class="lbsf-status lbsf-status--success" id="lbsf-key-generated">';
			echo '<p><strong>' . esc_html__( 'Your new encryption key', 'oddeven-lead-routing-for-salesforce' ) . '</strong></p>';
			echo '<p>' . esc_html( $this->why_not_written( $written->get_error_code(), $written->get_error_message() ) ) . '</p>';
			echo '<p>' . esc_html__( 'Add this line to wp-config.php, above the comment that says "That\'s all, stop editing!":', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
			$this->render_key_line( $line, __( 'Now add it to wp-config.php, then reload this page.', 'oddeven-lead-routing-for-salesforce' ) );
			echo '<p>' . esc_html__( 'Keep a copy in your password manager. Without this key, credentials stored under it cannot be read back, and nobody can recover it. It is shown once and this plugin keeps no copy: if it is lost before it is saved, generate another.', 'oddeven-lead-routing-for-salesforce' ) . '</p>';
			echo '</div>';
		}

		$this->enqueue_copy_script();
	}

	/**
	 * The read-only box holding the line, with the copy control script reveals.
	 *
	 * @param string $line       The define() line.
	 * @param string $after_copy What to say once it has been copied.
	 * @return void
	 */
	private function render_key_line( string $line, string $after_copy ): void {
		echo '<p><textarea readonly id="lbsf-key-line" class="large-text code" rows="2" spellcheck="false">' . esc_textarea( $line ) . '</textarea></p>';
		echo '<p><button type="button" class="button" id="lbsf-key-copy" hidden>' . esc_html__( 'Copy', 'oddeven-lead-routing-for-salesforce' ) . '</button> ';
		echo '<span id="lbsf-key-copied" hidden><strong>' . esc_html__( 'Copied.', 'oddeven-lead-routing-for-salesforce' ) . '</strong> ' . esc_html( $after_copy ) . '</span></p>';
	}

	/**
	 * Try to put the key into wp-config.php.
	 *
	 * `manage_options` is required on top of `lbsf_edit_settings`: the latter permits
	 * changing this plugin's settings, and wp-config.php is not this plugin's.
	 *
	 * @param string $key Base64 key.
	 * @return Result Ok with the path, or fail with a code {@see self::why_not_written()} explains.
	 */
	private function write( string $key ): Result {
		if ( ! current_user_can( 'manage_options' ) ) {
			return Result::fail( 'not_administrator' );
		}

		$writer = WpConfigWriter::for_site();

		if ( ! $writer->is_ok() ) {
			return $writer;
		}

		$instance = $writer->get_value();

		return $instance instanceof WpConfigWriter ? $instance->write_key( $key ) : Result::fail( 'not_direct' );
	}

	/**
	 * Why the key could not be written, in terms of what to do about it.
	 *
	 * @param string $code    Error code from {@see WpConfigWriter}.
	 * @param string $message Error message, for the codes that have no better text.
	 * @return string
	 */
	private function why_not_written( string $code, string $message ): string {
		switch ( $code ) {
			case 'not_administrator':
				return __( 'Only an administrator can change wp-config.php, so it was not written for you. Add the line yourself, or ask an administrator to click Generate a key.', 'oddeven-lead-routing-for-salesforce' );

			case 'file_mods_disallowed':
				return __( 'This site sets DISALLOW_FILE_MODS, which forbids anything in the admin from changing files, so wp-config.php was not written. Add the line yourself.', 'oddeven-lead-routing-for-salesforce' );

			case 'not_found':
				return __( 'wp-config.php was not found in either place WordPress keeps it, so it was not written. Add the line to wherever your host keeps that file.', 'oddeven-lead-routing-for-salesforce' );

			case 'not_direct':
				return __( 'On this host the web server cannot write files without FTP credentials, so wp-config.php was not written. Add the line through your host\'s file manager or SFTP.', 'oddeven-lead-routing-for-salesforce' );

			case 'not_writable':
				return __( 'wp-config.php is read-only for the web server, so it was not written. Add the line through your host\'s file manager or SFTP — or make the file writable, generate again, and set it back afterwards.', 'oddeven-lead-routing-for-salesforce' );

			case 'no_anchor':
				return __( 'wp-config.php does not contain the usual "stop editing" comment, so no safe place to add a line was found and it was not changed. Add the line yourself, above the require of wp-settings.php.', 'oddeven-lead-routing-for-salesforce' );

			default:
				return sprintf(
					/* translators: %s: technical reason. */
					__( 'wp-config.php could not be updated (%s). It was left as it was. Add the line yourself.', 'oddeven-lead-routing-for-salesforce' ),
					'' !== $message ? $message : $code
				);
		}
	}

	/**
	 * Copy-to-clipboard, as an enhancement.
	 *
	 * Without script the key sits in a read-only box to be selected by hand. With
	 * it, one button copies the line and then hides it, so the key is not left on a
	 * screen somebody has walked away from.
	 *
	 * @return void
	 */
	private function enqueue_copy_script(): void {
		$script = <<<'JS'
(function () {
	var line = document.getElementById('lbsf-key-line');
	var copy = document.getElementById('lbsf-key-copy');
	var done = document.getElementById('lbsf-key-copied');
	if (!line || !copy || !done || !navigator.clipboard) {
		return;
	}
	copy.hidden = false;
	copy.addEventListener('click', function () {
		navigator.clipboard.writeText(line.value).then(function () {
			line.hidden = true;
			copy.hidden = true;
			done.hidden = false;
		});
	});
})();
JS;

		wp_register_script( 'lbsf-key-offer', false, array(), LBSF_VERSION, true );
		wp_enqueue_script( 'lbsf-key-offer' );
		wp_add_inline_script( 'lbsf-key-offer', $script );
	}
}
