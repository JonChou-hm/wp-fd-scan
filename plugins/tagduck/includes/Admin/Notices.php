<?php
/**
 * Admin notices: unreadable/rejected key, forced update, recommended update. Problem notices appear only on the
 * screens listed in NoticeScreens and never carry a dismiss button: they disappear once the problem is fixed.
 *
 * @package TagDuck
 */

namespace TagDuck\Admin;

use TagDuck\Links;
use TagDuck\Options;
use TagDuck\Security\KeyStore;
use TagDuck\Site;
use TagDuck\Version\ClientStatus;

defined( 'ABSPATH' ) || exit;

/**
 * Notices. Network admin is intentionally not covered (per-site config).
 */
class Notices {

	private const DISMISS_ACTION = 'tagduck_dismiss_update';

	/**
	 * Constructor.
	 *
	 * @param KeyStore|null $keys Key store.
	 */
	public function __construct( private ?KeyStore $keys = null ) {
		$this->keys = $keys ?? new KeyStore();
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( $this, 'handle_dismiss' ) );
	}

	/**
	 * Prints the notices the current user should see.
	 *
	 * @return void
	 */
	public function render(): void {
		// The screen check comes first: the one-time notices below delete their option when they are printed.
		if ( ! $this->can_see() || ! NoticeScreens::allowed() ) {
			return;
		}

		// Key notices concern credentials: administrators only. The settings page needs the same capability,
		// so people who can only update plugins get no link to it.
		$can_manage    = current_user_can( 'manage_options' );
		$settings_link = $can_manage
			? sprintf( '<a href="%s">%s</a>', esc_url( SettingsPage::url() ), esc_html__( 'TagDuck → Settings', 'tagduck' ) )
			: '';
		$plugins_link  = sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'plugins.php' ) ), esc_html__( 'Go to Plugins', 'tagduck' ) );

		if ( $can_manage && KeyStore::STATUS_UNREADABLE === $this->keys->status() ) {
			$this->print_notice(
				'error',
				esc_html__( 'TagDuck: re-enter your API key (the site security keys changed).', 'tagduck' ) . ' ' . $settings_link
			);
		}

		$rejected = get_option( Options::KEY_REJECTED, '' );
		if ( $can_manage && is_string( $rejected ) && '' !== $rejected && KeyStore::STATUS_OK === $this->keys->status() ) {
			if ( 'account_disabled' === $rejected ) {
				// The settings cannot help with a disabled account, so the only way out is the support page.
				$text = sprintf(
					/* translators: %s: link to the TagDuck contact page, labelled "TagDuck support". */
					esc_html__( 'TagDuck: your TagDuck account is disabled. Please contact %s.', 'tagduck' ),
					$this->support_link()
				);
			} elseif ( 'site_mismatch' === $rejected ) {
				$text = sprintf(
					/* translators: %s: this site's address. */
					esc_html__( 'TagDuck: your API key belongs to a different site than this one (%s). Create a TagDuck API key for exactly this address and replace the key.', 'tagduck' ),
					esc_html( Site::url() )
				) . ' ' . $settings_link;
			} elseif ( 'site_header_required' === $rejected ) {
				$text = sprintf(
					/* translators: 1: this site's address, 2: link to the TagDuck contact page, labelled "TagDuck support". */
					esc_html__( 'TagDuck did not receive this site\'s address (%1$s). Please update the plugin or contact %2$s.', 'tagduck' ),
					esc_html( Site::url() ),
					$this->support_link()
				) . ' ' . $this->link_pair( $plugins_link, $settings_link );
			} else {
				$text = esc_html__( 'TagDuck: your API key was rejected or revoked. Please reconnect with a valid key.', 'tagduck' ) . ' ' . $settings_link;
			}
			$this->print_notice( 'error', $text );
		}

		if ( $can_manage ) {
			$this->maybe_print_key_change();
			$this->maybe_print_imports_left_behind();
		}

		if ( ClientStatus::is_blocked() ) {
			$this->print_notice(
				'error',
				esc_html__( 'TagDuck: this plugin version is no longer supported and TagDuck features are disabled. Please update the plugin.', 'tagduck' )
				. ' ' . $this->link_pair( $plugins_link, $settings_link )
			);
			return;
		}

		$this->maybe_print_recommended();
	}

	/**
	 * One-time notice: the key was replaced or removed while images were in flight.
	 * Shown once to an administrator, then forgotten.
	 *
	 * @return void
	 */
	private function maybe_print_key_change(): void {
		$count = (int) get_option( Options::KEY_CHANGE_NOTICE, 0 );
		if ( $count < 1 ) {
			return;
		}
		delete_option( Options::KEY_CHANGE_NOTICE );
		$this->print_notice(
			'warning',
			esc_html(
				sprintf(
					/* translators: %d: number of images. */
					_n(
						'TagDuck: the API key was replaced or removed while %d image was still being processed. That image is back in the queue and may use your TagDuck quota again when it is sent.',
						'TagDuck: the API key was replaced or removed while %d images were still being processed. Those images are back in the queue and may use your TagDuck quota again when they are sent.',
						$count,
						'tagduck'
					),
					$count
				)
			)
		);
	}

	/**
	 * One-time notice: the key was replaced or removed while imports were open or had photos not added yet.
	 * Shown once to an administrator, then forgotten.
	 *
	 * @return void
	 */
	private function maybe_print_imports_left_behind(): void {
		$left = get_option( Options::KEY_CHANGE_IMPORTS, array() );
		if ( ! is_array( $left ) || (int) ( $left['imports'] ?? 0 ) < 1 ) {
			return;
		}
		delete_option( Options::KEY_CHANGE_IMPORTS );
		$imports = (int) $left['imports'];
		$photos  = (int) ( $left['photos'] ?? 0 );
		$this->print_notice(
			'warning',
			esc_html(
				sprintf(
					/* translators: 1: number of imports, 2: number of photos. */
					__( 'TagDuck: the API key was replaced or removed while imports were still open. Imports affected: %1$d. Photos not yet added to the Media Library: %2$d. Results from the previous API key can no longer be fetched.', 'tagduck' ),
					$imports,
					$photos
				)
			)
		);
	}

	/**
	 * Dismissible "update recommended" notice, TagDuck screens only.
	 *
	 * @return void
	 */
	private function maybe_print_recommended(): void {
		$cached = ClientStatus::cached();
		if ( null === $cached || ClientStatus::STATUS_RECOMMENDED !== $cached['status'] || ! $this->on_tagduck_screen() ) {
			return;
		}
		// Without a known latest version the dismissal is keyed to a constant token.
		$token = '' !== (string) $cached['latest'] ? (string) $cached['latest'] : 'unknown';
		if ( get_user_meta( get_current_user_id(), Options::DISMISSED_UPDATE, true ) === $token ) {
			return;
		}

		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DISMISS_ACTION . '&version=' . rawurlencode( $token ) ), self::DISMISS_ACTION );
		$text    = '' !== $cached['message'] ? esc_html( $cached['message'] ) : esc_html__( 'A new version of TagDuck is available. Please update the plugin.', 'tagduck' );
		$this->print_notice(
			'warning',
			$text . ' <a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Go to Plugins', 'tagduck' ) . '</a> | <a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'tagduck' ) . '</a>'
		);
	}

	/**
	 * Stores the dismissal for the current user.
	 *
	 * @return void
	 */
	public function handle_dismiss(): void {
		if ( ! $this->can_see() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'tagduck' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::DISMISS_ACTION );

		$version = isset( $_GET['version'] ) ? sanitize_text_field( wp_unslash( $_GET['version'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified by check_admin_referer().
		if ( '' !== $version ) {
			update_user_meta( get_current_user_id(), Options::DISMISSED_UPDATE, $version );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Site administrators and anyone who can update plugins.
	 *
	 * @return bool
	 */
	private function can_see(): bool {
		return current_user_can( 'manage_options' ) || current_user_can( 'update_plugins' );
	}

	/**
	 * "TagDuck support" link to the contact page (new tab).
	 *
	 * @return string HTML.
	 */
	private function support_link(): string {
		return sprintf(
			'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
			esc_url( Links::contact() ),
			esc_html__( 'TagDuck support', 'tagduck' )
		);
	}

	/**
	 * Two action links side by side; the second is empty for people who cannot open the settings.
	 *
	 * @param string $first  First link (HTML).
	 * @param string $second Second link (HTML) or ''.
	 * @return string
	 */
	private function link_pair( string $first, string $second ): string {
		if ( '' === $second ) {
			return $first;
		}

		/* translators: 1: first action link, 2: second action link. */
		return sprintf( __( '%1$s | %2$s', 'tagduck' ), $first, $second );
	}

	/**
	 * Whether the current screen is a TagDuck screen.
	 *
	 * @return bool
	 */
	private function on_tagduck_screen(): bool {
		return NoticeScreens::is_tagduck();
	}

	/**
	 * Prints a notice. $html must already be escaped.
	 *
	 * @param string $type error|warning|success|info.
	 * @param string $html Escaped HTML.
	 * @return void
	 */
	private function print_notice( string $type, string $html ): void {
		printf( '<div class="notice notice-%1$s"><p>%2$s</p></div>', esc_attr( $type ), wp_kses_post( $html ) );
	}
}
