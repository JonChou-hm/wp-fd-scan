<?php
/**
 * A single, dismissible request for a review on WordPress.org, shown as a card at
 * the top of the plugin's own Dashboard (never as a site-wide notice, never as a
 * pop-up that blocks the screen).
 *
 * Shown only to administrators, only once the plugin has been installed for two
 * weeks and has actually recorded AI activity (so it is asked of people who have
 * seen it work). Three ways out: "Rate us" (opens the review page and hides the
 * card for good), "Maybe later" (hides it for two weeks; the second time it hides
 * it for good) and "No thanks" (hides it for good). Nothing in the plugin is tied
 * to a rating, and everyone who qualifies is asked the same way.
 *
 * @package AI_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FOCUAIVI_Review_Notice {

	const OPTION_INSTALLED = 'focuaivi_installed_at';
	const USER_META        = 'focuaivi_review_dismissed';
	const USER_META_LATER  = 'focuaivi_review_later';
	const ACTION           = 'focuaivi_dismiss_review';
	const MIN_DAYS         = 14;
	const SNOOZE_DAYS      = 14;
	const PAGE             = 'focusweb-ai-visibility';
	const REVIEW_URL       = 'https://wordpress.org/support/plugin/focusweb-ai-visibility/reviews/#new-post';

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'record_install_time' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_dismiss' ) );
	}

	/**
	 * Remember when the plugin was first seen (existing installs start their
	 * two weeks from the first admin load after this version).
	 */
	public static function record_install_time() {
		if ( false === get_option( self::OPTION_INSTALLED, false ) ) {
			add_option( self::OPTION_INSTALLED, time(), '', false );
		}
	}

	/**
	 * Whether the current screen is the plugin's own Dashboard.
	 *
	 * @return bool
	 */
	private static function on_dashboard() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading the page slug only, to decide where to show a card.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return self::PAGE === $page;
	}

	/**
	 * Whether the card should be shown to the current user right now.
	 *
	 * @return bool
	 */
	public static function should_show() {
		if ( ! current_user_can( 'manage_options' ) || ! self::on_dashboard() ) {
			return false;
		}
		$user_id = get_current_user_id();
		if ( get_user_meta( $user_id, self::USER_META, true ) ) {
			return false;
		}
		$later = get_user_meta( $user_id, self::USER_META_LATER, true );
		if ( is_array( $later ) && isset( $later['until'] ) && (int) $later['until'] > time() ) {
			return false;
		}
		$installed = (int) get_option( self::OPTION_INSTALLED, 0 );
		if ( $installed <= 0 || ( time() - $installed ) < self::MIN_DAYS * DAY_IN_SECONDS ) {
			return false;
		}
		// Only ask people who have seen the plugin work.
		$days = FOCUAIVI_FREE_LOG_RETENTION_DAYS;
		return FOCUAIVI_Agent_Log::count_event( 'llms', $days ) > 0 || FOCUAIVI_Agent_Log::count_event( 'page', $days ) > 0;
	}

	/**
	 * Handle the three buttons. "done" and "no" hide the card for good; "later"
	 * hides it for two weeks, and for good the second time.
	 */
	public static function maybe_dismiss() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is verified on the next line.
		if ( ! isset( $_GET[ self::ACTION ] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( self::ACTION );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified just above.
		$choice  = sanitize_key( wp_unslash( $_GET[ self::ACTION ] ) );
		$user_id = get_current_user_id();

		if ( 'later' === $choice ) {
			$later = get_user_meta( $user_id, self::USER_META_LATER, true );
			$count = ( is_array( $later ) && isset( $later['count'] ) ? (int) $later['count'] : 0 ) + 1;
			update_user_meta( $user_id, self::USER_META_LATER, array( 'until' => time() + self::SNOOZE_DAYS * DAY_IN_SECONDS, 'count' => $count ) );
			if ( $count >= 2 ) {
				update_user_meta( $user_id, self::USER_META, time() );
			}
		} else {
			update_user_meta( $user_id, self::USER_META, time() );
		}

		if ( 'done' === $choice ) {
			// A fixed address on wordpress.org, never taken from the request.
			wp_redirect( self::REVIEW_URL ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- constant URL, not user input.
			exit;
		}
		wp_safe_redirect( remove_query_arg( array( self::ACTION, '_wpnonce' ) ) );
		exit;
	}

	/**
	 * URL of one of the buttons (carries a nonce).
	 *
	 * @param string $choice done | later | no.
	 * @return string
	 */
	private static function action_url( $choice ) {
		return wp_nonce_url( add_query_arg( self::ACTION, $choice ), self::ACTION );
	}

	/**
	 * The card, printed at the top of the Dashboard. Prints nothing unless it is due.
	 */
	public static function render_card() {
		if ( ! self::should_show() ) {
			return;
		}
		?>
		<div class="focuaivi-review-card" style="max-width:760px;margin:12px 0 16px;padding:14px 18px;background:#fff;border:1px solid #dcdcde;border-inline-start:4px solid #2271b1;border-radius:4px">
			<p style="margin:0 0 4px;font-size:15px;font-weight:600"><?php esc_html_e( 'Enjoying AI Visibility?', 'focusweb-ai-visibility' ); ?></p>
			<p style="margin:0 0 10px">
				<?php esc_html_e( 'AI Visibility has been recording AI activity on your site. If it is useful to you, a short review on WordPress.org helps other site owners find it — thank you!', 'focusweb-ai-visibility' ); ?>
			</p>
			<p style="margin:0">
				<a class="button button-primary" href="<?php echo esc_url( self::action_url( 'done' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Rate us', 'focusweb-ai-visibility' ); ?></a>
				<a class="button" href="<?php echo esc_url( self::action_url( 'later' ) ); ?>"><?php esc_html_e( 'Maybe later', 'focusweb-ai-visibility' ); ?></a>
				<a class="button-link" style="margin-inline-start:8px" href="<?php echo esc_url( self::action_url( 'no' ) ); ?>"><?php esc_html_e( 'No thanks', 'focusweb-ai-visibility' ); ?></a>
			</p>
		</div>
		<?php
	}
}
