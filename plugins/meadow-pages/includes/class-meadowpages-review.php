<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

/**
 * A single, dismissible review request. It only appears on Meadow Pages admin
 * screens, to editors and above, after a week of use and one published page.
 * "Maybe later" snoozes it for 30 days; "No thanks" ends it for good. Nothing
 * is sent anywhere: the buttons just record the choice locally.
 */
class MeadowPages_Review {

	const INSTALLED_OPTION = 'meadowpages_installed_at';
	const USER_META        = 'meadowpages_review_state';
	const MIN_DAYS         = 7;
	const SNOOZE_DAYS      = 30;
	const REVIEW_URL       = 'https://wordpress.org/support/plugin/meadow-pages/reviews/#new-post';

	public static function init() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_init', array( __CLASS__, 'stamp_install_time' ) );
		add_action( 'admin_notices', array( __CLASS__, 'maybe_show_notice' ) );
		add_action( 'admin_post_meadowpages_review', array( __CLASS__, 'handle_choice' ) );
	}

	public static function stamp_install_time() {
		if ( ! get_option( self::INSTALLED_OPTION ) ) {
			add_option( self::INSTALLED_OPTION, time(), '', false );
		}
	}

	protected static function published_pages() {
		$counts = wp_count_posts( MeadowPages_Post_Type::POST_TYPE );
		return isset( $counts->publish ) ? (int) $counts->publish : 0;
	}

	protected static function is_eligible() {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return false;
		}

		$screen = get_current_screen();
		if ( ! $screen || false === strpos( (string) $screen->id, 'meadowpages' ) ) {
			return false;
		}

		$state = get_user_meta( get_current_user_id(), self::USER_META, true );
		if ( is_array( $state ) ) {
			if ( 'done' === ( $state['status'] ?? '' ) ) {
				return false;
			}
			if ( 'later' === ( $state['status'] ?? '' ) && (int) ( $state['until'] ?? 0 ) > time() ) {
				return false;
			}
		}

		$installed = (int) get_option( self::INSTALLED_OPTION, 0 );
		if ( ! $installed || ( time() - $installed ) < self::MIN_DAYS * DAY_IN_SECONDS ) {
			return false;
		}

		return self::published_pages() >= 1;
	}

	protected static function choice_url( $choice ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'meadowpages_review',
					'choice' => $choice,
				),
				admin_url( 'admin-post.php' )
			),
			'meadowpages_review'
		);
	}

	public static function maybe_show_notice() {
		if ( ! self::is_eligible() ) {
			return;
		}
		?>
		<div class="notice notice-info">
			<p><?php esc_html_e( 'Enjoying Meadow Pages? If it has been useful, a quick review on WordPress.org helps other people find it. Thank you!', 'meadow-pages' ); ?></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( self::choice_url( 'review' ) ); ?>"><?php esc_html_e( 'Leave a review', 'meadow-pages' ); ?></a>
				<a class="button" href="<?php echo esc_url( self::choice_url( 'later' ) ); ?>"><?php esc_html_e( 'Maybe later', 'meadow-pages' ); ?></a>
				<a class="button-link" href="<?php echo esc_url( self::choice_url( 'done' ) ); ?>"><?php esc_html_e( 'No thanks / already did', 'meadow-pages' ); ?></a>
			</p>
		</div>
		<?php
	}

	public static function handle_choice() {
		check_admin_referer( 'meadowpages_review' );

		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'meadow-pages' ), '', array( 'response' => 403 ) );
		}

		$choice = isset( $_GET['choice'] ) ? sanitize_key( wp_unslash( $_GET['choice'] ) ) : '';
		$user   = get_current_user_id();

		if ( 'later' === $choice ) {
			update_user_meta( $user, self::USER_META, array( 'status' => 'later', 'until' => time() + self::SNOOZE_DAYS * DAY_IN_SECONDS ) );
		} else {
			update_user_meta( $user, self::USER_META, array( 'status' => 'done' ) );
		}

		if ( 'review' === $choice ) {
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- fixed wordpress.org URL.
			wp_redirect( self::REVIEW_URL );
			exit;
		}

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=meadowpages' ) );
		exit;
	}
}
