<?php
/**
 * "Rate this plugin" admin notice: manage_options users only, on the plugins screen and this plugin's settings,
 * 14 days after it was first seen; dismissible for good or snoozed for 30 days. No external requests, no tracking.
 */

defined( 'ABSPATH' ) || exit;

define( 'CALCULATE_BMR_REVIEW_DELAY', 14 * DAY_IN_SECONDS );
define( 'CALCULATE_BMR_REVIEW_SNOOZE', 30 * DAY_IN_SECONDS );

/**
 * Remembers when the plugin was first seen; existing installs start counting from the update.
 */
function calculate_bmr_review_since() {
	$since = (int) get_option( 'calculate_bmr_review_since', 0 );
	if ( ! $since ) {
		$since = time();
		update_option( 'calculate_bmr_review_since', $since, false );
	}
	return $since;
}

/**
 * Whether the current user should see the notice on the current screen.
 */
function calculate_bmr_review_due() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'toplevel_page_bmi-and-bmr' ), true ) ) {
		return false;
	}
	$state = get_user_meta( get_current_user_id(), 'calculate_bmr_review_state', true );
	if ( 'done' === $state ) {
		return false;
	}
	if ( is_numeric( $state ) && time() < (int) $state ) {
		return false;
	}
	return time() >= calculate_bmr_review_since() + CALCULATE_BMR_REVIEW_DELAY;
}

function calculate_bmr_review_notice() {
	if ( ! calculate_bmr_review_due() ) {
		return;
	}
	$rate  = 'https://wordpress.org/support/plugin/calculate-bmr/reviews/#new-post';
	$later = wp_nonce_url( admin_url( 'admin-post.php?action=calculate_bmr_review&do=later' ), 'calculate_bmr_review' );
	$done  = wp_nonce_url( admin_url( 'admin-post.php?action=calculate_bmr_review&do=done' ), 'calculate_bmr_review' );
	?>
	<div class="notice notice-info">
		<p>
			<?php
			/* translators: %s: plugin name */
			echo esc_html( sprintf( __( 'Thank you for using %s! If it helps your site, would you rate it on WordPress.org? It takes a minute and helps other people find it.', 'calculate-bmr' ), 'Calculate BMR and BMI' ) );
			?>
		</p>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( $rate ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Rate it', 'calculate-bmr' ); ?></a>
			<a class="button" href="<?php echo esc_url( $later ); ?>"><?php esc_html_e( 'Maybe later', 'calculate-bmr' ); ?></a>
			<a class="button-link" href="<?php echo esc_url( $done ); ?>"><?php esc_html_e( 'I already did', 'calculate-bmr' ); ?></a>
		</p>
	</div>
	<?php
}
add_action( 'admin_notices', 'calculate_bmr_review_notice' );

function calculate_bmr_review_action() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'calculate-bmr' ), 403 );
	}
	check_admin_referer( 'calculate_bmr_review' );
	$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
	update_user_meta( get_current_user_id(), 'calculate_bmr_review_state', 'done' === $do ? 'done' : time() + CALCULATE_BMR_REVIEW_SNOOZE );
	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'plugins.php' ) );
	exit;
}
add_action( 'admin_post_calculate_bmr_review', 'calculate_bmr_review_action' );

add_action( 'admin_init', 'calculate_bmr_review_since' );
