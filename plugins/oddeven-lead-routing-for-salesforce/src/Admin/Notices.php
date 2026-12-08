<?php
/**
 * Administrator notices.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Admin;

use OddevenLeadRouting\Security\Capabilities;
use OddevenLeadRouting\Security\Encryption;

defined( 'ABSPATH' ) || exit;

/**
 * Surfaces encryption key problems, on three surfaces with three different rules.
 *
 * The zero-nag policy governs the `admin_notices` hook and anything rendered outside
 * our own screens. A permanently undismissable global banner is how plugins earn
 * one-star reviews, so there is exactly one global notice and it is
 * dismissible-permanently.
 *
 * A status region is a different thing and is not governed by that policy: it
 * describes present state inside our own screens and disappears by itself when the
 * state clears. It does not interrupt, so it does not need dismissing.
 *
 * - **Global (`admin_notices`)** — shown once after activation, dismissible for good.
 * - **Our own screens** — {@see self::render_status_region()}, non-dismissible while
 *   the problem exists, gone the moment it is fixed.
 * - **Site Health** — a critical test, see {@see SiteHealth}. The WordPress-native
 *   home for "your configuration is unsafe", which costs the user nothing until they
 *   go looking.
 */
final class Notices {

	/**
	 * Identifier of the encryption key notice.
	 */
	public const NOTICE_ENCRYPTION_KEY = 'encryption-key';

	/**
	 * Option set on activation, so the global notice appears once and only once.
	 */
	public const OPTION_PENDING = 'lbsf_activation_notice_pending';

	/**
	 * Action name used by the admin-post dismissal handler.
	 */
	private const DISMISS_ACTION = 'lbsf_dismiss_notice';

	/**
	 * Prefix of the user meta key recording a dismissal.
	 */
	private const META_PREFIX = 'lbsf_dismissed_notice_';

	/**
	 * Encryption service, queried for its key state.
	 *
	 * @var Encryption
	 */
	private $encryption;

	/**
	 * The offer to generate a key, shown with the status region.
	 *
	 * @var KeyOffer
	 */
	private $key_offer;

	/**
	 * Constructor.
	 *
	 * @param Encryption $encryption Encryption service.
	 * @param KeyOffer   $key_offer  Key generation offer.
	 */
	public function __construct( Encryption $encryption, KeyOffer $key_offer ) {
		$this->encryption = $encryption;
		$this->key_offer  = $key_offer;
	}

	/**
	 * Hook the notices into the admin.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( $this, 'handle_dismiss' ) );
	}

	/**
	 * Print the one global notice, if it is still owed.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! Capabilities::current_user_can( Capabilities::READ_SETTINGS ) ) {
			return;
		}

		// Our own screens already carry the status region, which says the same thing
		// and says it permanently. Printing both stacks one sentence on top of itself,
		// which is what a fresh install showed: the first thing a new administrator
		// sees was the same warning twice. The global notice exists to catch somebody
		// who never opens our screens, so this is exactly where it is not needed.
		if ( $this->is_own_screen() ) {
			return;
		}

		if ( '' === (string) get_option( self::OPTION_PENDING, '' ) ) {
			return;
		}

		if ( self::is_dismissed( self::NOTICE_ENCRYPTION_KEY ) ) {
			return;
		}

		$problem = $this->current_problem();

		if ( null === $problem ) {
			// Resolved before anyone saw it. Stop owing the notice.
			delete_option( self::OPTION_PENDING );

			return;
		}

		printf(
			'<div class="notice notice-%1$s lbsf-notice"><p><strong>%2$s</strong> %3$s</p><p><a href="%4$s">%5$s</a></p></div>',
			esc_attr( $problem['level'] ),
			esc_html( $problem['title'] ),
			esc_html( $problem['message'] ),
			esc_url( $this->dismiss_url( self::NOTICE_ENCRYPTION_KEY ) ),
			esc_html__( 'Dismiss', 'oddeven-lead-routing-for-salesforce' )
		);
	}

	/**
	 * Whether the current screen is one of Oddeven Lead Routing's own.
	 *
	 * Matched on the page request rather than on `get_current_screen()`, which is not
	 * reliably populated for every screen that fires `admin_notices`.
	 *
	 * @return bool
	 */
	private function is_own_screen(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reading which screen is being viewed, to decide whether to draw a notice.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return '' !== $page && 0 === strpos( $page, DashboardPage::SLUG );
	}

	/**
	 * Print the status region shown inside Oddeven Lead Routing's own screens.
	 *
	 * Not dismissible: it reports a condition that is actively wrong, and it removes
	 * itself as soon as the condition clears.
	 *
	 * The region names the fix, and where the fix is a key that can be generated
	 * without server access, it offers to generate one right there.
	 *
	 * @param bool $with_offer Whether to include the generate-a-key offer. The
	 *                         dashboard passes false while it is showing a key it has
	 *                         just generated, so the two do not appear together.
	 * @return void
	 */
	public function render_status_region( bool $with_offer = true ): void {
		$problem = $this->current_problem();

		if ( null === $problem ) {
			return;
		}

		printf(
			'<div class="lbsf-status lbsf-status--%1$s"><p><strong>%2$s</strong></p><p>%3$s</p>',
			esc_attr( $problem['level'] ),
			esc_html( $problem['title'] ),
			esc_html( $problem['message'] )
		);

		if ( $with_offer ) {
			$this->key_offer->render_offer();
		}

		echo '</div>';
	}

	/**
	 * Handle a dismissal request.
	 *
	 * @return void
	 */
	public function handle_dismiss(): void {
		if ( ! Capabilities::current_user_can( Capabilities::READ_SETTINGS ) ) {
			wp_die(
				esc_html__( 'You do not have permission to manage Oddeven Lead Routing.', 'oddeven-lead-routing-for-salesforce' ),
				'',
				array( 'response' => 403 )
			);
		}

		check_admin_referer( self::DISMISS_ACTION );

		$notice_id = isset( $_GET['notice'] ) && is_string( $_GET['notice'] )
			? sanitize_key( wp_unslash( $_GET['notice'] ) )
			: '';
		$user_id   = get_current_user_id();

		if ( '' !== $notice_id && 0 !== $user_id ) {
			update_user_meta( $user_id, self::META_PREFIX . $notice_id, 1 );
		}

		$referer = wp_get_referer();

		wp_safe_redirect( false === $referer ? admin_url() : $referer );
		exit;
	}

	/**
	 * Whether a user has already dismissed a notice.
	 *
	 * @param string   $notice_id Notice identifier.
	 * @param int|null $user_id   User to check, defaults to the current user.
	 * @return bool
	 */
	public static function is_dismissed( string $notice_id, ?int $user_id = null ): bool {
		$user_id = null === $user_id ? get_current_user_id() : $user_id;

		if ( 0 === $user_id ) {
			return false;
		}

		$dismissed = get_user_meta( $user_id, self::META_PREFIX . $notice_id, true );

		return is_scalar( $dismissed ) && '' !== (string) $dismissed;
	}

	/**
	 * Describe the current encryption key problem, if there is one.
	 *
	 * The distinctions matter: "you have not set a key", "your key is not base64" and
	 * "your key is the wrong length" need three different instructions, and a single
	 * generic message would leave an administrator guessing at all three.
	 *
	 * @return array{level: string, title: string, message: string}|null
	 */
	private function current_problem(): ?array {
		if ( ! $this->encryption->is_available() ) {
			$messages = array(
				'sodium_unavailable' => __( 'The PHP sodium extension is not installed. Ask your host to enable it; Salesforce credentials cannot be stored without it.', 'oddeven-lead-routing-for-salesforce' ),
				'malformed'          => __( 'LBSF_ENCRYPTION_KEY is defined but is not valid base64. Click Generate a key on the Oddeven Lead Routing dashboard to replace it, or use: wp oddeven-lead-routing key:generate', 'oddeven-lead-routing-for-salesforce' ),
				'wrong_length'       => __( 'LBSF_ENCRYPTION_KEY is valid base64 but does not decode to 32 bytes. Click Generate a key on the Oddeven Lead Routing dashboard to replace it, or use: wp oddeven-lead-routing key:generate', 'oddeven-lead-routing-for-salesforce' ),
				'missing'            => __( 'LBSF_ENCRYPTION_KEY is not defined in wp-config.php. Click Generate a key on the Oddeven Lead Routing dashboard: it is added to wp-config.php for you, with no server access needed.', 'oddeven-lead-routing-for-salesforce' ),
			);

			$error = $this->encryption->get_key_error();

			return array(
				'level'   => 'error',
				'title'   => __( 'Oddeven Lead Routing cannot encrypt Salesforce credentials.', 'oddeven-lead-routing-for-salesforce' ),
				'message' => $messages[ $error ] ?? $messages['missing'],
			);
		}

		return null;
	}

	/**
	 * Nonced dismissal url for one notice.
	 *
	 * @param string $notice_id Notice identifier.
	 * @return string
	 */
	private function dismiss_url( string $notice_id ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::DISMISS_ACTION,
					'notice' => $notice_id,
				),
				admin_url( 'admin-post.php' )
			),
			self::DISMISS_ACTION
		);
	}
}
