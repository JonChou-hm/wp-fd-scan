<?php

namespace WPPilot;

defined( 'ABSPATH' ) || exit;

/**
 * The one admin notice WPPilot shows: "connect this site", until it is.
 *
 * Live, 2026-10-10: a new owner activated the plugin and the "Connect this
 * site to WPPilot" box sat below other plugins' admin notices — licence nags,
 * data-collection prompts — so the one step that makes the plugin do anything
 * was the last thing on the screen. When the activation redirect does not run
 * (bulk activation, activation from another screen, a later visit), there was
 * no prompt at all outside WPPilot's own menu.
 *
 * Shown only:
 *   - to administrators (`manage_options`), on the Plugins screen and the
 *     Dashboard — where an owner lands after activating, and nowhere else;
 *   - while the site is not connected, or connected but not yet linked to a
 *     WPPilot account by the last answer the service gave (no request is made
 *     to decide this — an admin screen never waits on WPPilot);
 *   - until that administrator dismisses it, which is remembered per user.
 *
 * Plain core notice markup and a nonce'd admin-post dismissal: no scripts, no
 * styles, nothing on screens it does not belong to.
 */
class First_Run_Notice {

	/** User meta recording that this administrator dismissed the notice. */
	public const DISMISSED_META = 'wppilot_connect_notice_dismissed';

	/** The admin-post action and nonce for dismissal. */
	public const DISMISS_ACTION = 'wppilot_dismiss_connect_notice';

	/** Screens the notice may appear on. */
	private const SCREENS = array( 'plugins', 'dashboard' );

	private Connection $connection;

	public function __construct( Connection $connection ) {
		$this->connection = $connection;
	}

	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( $this, 'handle_dismiss' ) );
	}

	/**
	 * What the notice asks for on this site now, or null when it has nothing
	 * to ask. Local facts and the last stored summary only.
	 *
	 * @return string|null 'connect' or 'finish'.
	 */
	public function needed(): ?string {
		$local = Connection_State::local(
			$this->connection->is_connected(),
			'' !== $this->connection->get_secret(),
			$this->connection->needs_reconnect()
		);
		if ( Connection_State::NOT_CONNECTED === $local ) {
			return 'connect';
		}
		if ( null !== $local ) {
			// Needs reconnecting: WPPilot's own page says so, with the action.
			return null;
		}
		// Linked is decided by the service's explicit word, as on the page;
		// an answer that never mentioned it is not "unlinked".
		$last = get_option( 'wppilot_last_site_summary', null );
		if ( is_array( $last ) && isset( $last['data'] ) && is_array( $last['data'] )
			&& array_key_exists( 'account_linked', $last['data'] ) && empty( $last['data']['account_linked'] ) ) {
			return 'finish';
		}
		return null;
	}

	/** Whether the notice belongs on the current screen for the current user. */
	public function should_render(): bool {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, self::SCREENS, true ) ) {
			return false;
		}
		if ( get_user_meta( get_current_user_id(), self::DISMISSED_META, true ) ) {
			return false;
		}
		return null !== $this->needed();
	}

	public function render(): void {
		if ( ! $this->should_render() ) {
			return;
		}
		$finish  = 'finish' === $this->needed();
		$dismiss = wp_nonce_url(
			admin_url( 'admin-post.php?action=' . self::DISMISS_ACTION ),
			self::DISMISS_ACTION
		);
		?>
		<div class="notice notice-info wppilot-first-run-notice">
			<p>
				<strong><?php echo esc_html( $finish ? Wppilot_Strings::first_run_notice_finish_title() : Wppilot_Strings::first_run_notice_title() ); ?></strong>
				<?php echo esc_html( $finish ? Wppilot_Strings::first_run_notice_finish_body() : Wppilot_Strings::first_run_notice_body() ); ?>
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=wppilot' ) ); ?>">
					<?php echo esc_html( $finish ? Wppilot_Strings::first_run_notice_finish_button() : Wppilot_Strings::first_run_notice_button() ); ?>
				</a>
				<a class="button-link" href="<?php echo esc_url( $dismiss ); ?>">
					<?php echo esc_html( Wppilot_Strings::first_run_notice_dismiss() ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/** Remember the dismissal for this administrator and go back where they were. */
	public function handle_dismiss(): void {
		check_admin_referer( self::DISMISS_ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( Wppilot_Strings::error_no_permission() ) );
		}
		update_user_meta( get_current_user_id(), self::DISMISSED_META, 1 );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'plugins.php' ) );
		exit;
	}
}
