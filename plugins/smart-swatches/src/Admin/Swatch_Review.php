<?php
/**
 * The admin review notice.
 *
 * @since        1.0.2
 * @version      1.0.2
 *
 * @package    smart-swatches
 * @subpackage smart-swatches/admin
 * @author     ShapedPlugin<support@shapedplugin.com>
 */

namespace ShapedPlugin\SmartSwatches\Admin;

use ShapedPlugin\SmartSwatches\Core\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Cannot access directly.

/**
 * Admin review notice class.
 */
class Swatch_Review {

	/**
	 * Notice styles.
	 */
	const CSS = '#sp_swatches-review-notice{padding:18px 15px 18px 0;background-color:#fff;border-radius:5px;margin:20px 20px 20px 0;box-shadow:0 0 20px 0 rgba(36,39,50,.08);clear:both}#sp_swatches-review-notice .sp_swatches-plugin-icon{float:left;line-height:90px;text-align:center;width:125px;margin-right:6px}#sp_swatches-review-notice .sp_swatches-plugin-icon img{max-width:94px;vertical-align:middle;margin-left:10px}#sp_swatches-review-notice .sp_swatches-notice-text{overflow:hidden}#sp_swatches-review-notice .sp_swatches-notice-text h3{font-size:24px;margin:0 0 5px;font-weight:400;line-height:1}#sp_swatches-review-notice .sp_swatches-notice-text p{margin:10px 0;font-size:13px}#sp_swatches-review-notice .sp_swatches-notice-text p.sp_swatches-review-actions{margin:10px 0 2px}#sp_swatches-review-notice .sp_swatches-review-actions a{text-decoration:none;margin-right:8px;color:#63a37b;display:inline-block;position:relative}#sp_swatches-review-notice .sp_swatches-review-actions a span{padding-right:2px}#sp_swatches-review-notice .sp_swatches-review-actions a.button{color:#fff}';

	/**
	 * Constructor
	 *
	 * @since 1.0.2
	 */
	public function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_notices', array( $this, 'display_admin_notice' ) );
		add_action( 'wp_ajax_sp-swatches-never-show-review-notice', array( $this, 'dismiss_review_notice' ) );
	}

	/**
	 * Whether the notice shows now (three days after it was first seen, until it is dismissed). The
	 * first check starts the three days.
	 *
	 * @return bool
	 */
	private function due() {
		// Show only to Admins.
		if ( ! current_user_can( Capabilities::filtered( 'manage_options' ) ) ) {
			return false;
		}

		$review = get_option( 'sp_swatches_review_notice_dismiss' );
		$time   = time();

		if ( ! $review || ! is_array( $review ) ) {
			update_option(
				'sp_swatches_review_notice_dismiss',
				array(
					'time'      => $time,
					'dismissed' => false,
				)
			);
			return false;
		}
		return isset( $review['dismissed'], $review['time'] ) && ! $review['dismissed'] && ( (int) $review['time'] + ( DAY_IN_SECONDS * 3 ) ) <= $time;
	}

	/**
	 * Styles and dismiss script of the notice, only on screens that show it.
	 *
	 * @return void
	 */
	public function enqueue() {
		if ( ! $this->due() ) {
			return;
		}
		wp_register_style( 'smart-swatches-review-notice', false, array(), SMART_SWATCHES_VERSION );
		wp_enqueue_style( 'smart-swatches-review-notice' );
		wp_add_inline_style( 'smart-swatches-review-notice', self::CSS );

		wp_register_script( 'smart-swatches-review-notice', false, array( 'jquery' ), SMART_SWATCHES_VERSION, true );
		wp_enqueue_script( 'smart-swatches-review-notice' );
		wp_add_inline_script(
			'smart-swatches-review-notice',
			'(function($){$(document).on("click","#sp_swatches-review-notice.sp_swatches-review-notice .notice-dismissed",function(event){'
			. 'var $link=$(this),value=$link.hasClass("rate-swatches")?"1":($link.hasClass("remind-me-later")?"2":"3");'
			. 'if(!$link.hasClass("rate-swatches")){event.preventDefault();}'
			. '$.post(ajaxurl,{action:"sp-swatches-never-show-review-notice",notice_dismissed_data:value,nonce:' . wp_json_encode( wp_create_nonce( 'sp_swatch_review_notice' ) ) . '});'
			. '$("#sp_swatches-review-notice.sp_swatches-review-notice").hide();});})(jQuery);'
		);
	}

	/**
	 * Display admin notice.
	 *
	 * @return void
	 */
	public function display_admin_notice() {
		// The decision enqueue() made on this screen (admin_enqueue_scripts runs first).
		if ( ! wp_script_is( 'smart-swatches-review-notice', 'enqueued' ) ) {
			return;
		}
		?>
		<div id="sp_swatches-review-notice" class="sp_swatches-review-notice">
			<div class="sp_swatches-plugin-icon">
				<img src="<?php echo esc_url( SMART_SWATCHES_URL . 'Admin/assets/images/smart_swatches.svg' ); ?>" alt="<?php esc_attr_e( 'Smart Swatches', 'smart-swatches' ); ?>">
			</div>
			<div class="sp_swatches-notice-text">
				<h3>
				<?php
				/* translators: %s: plugin name. */
				echo wp_kses_post( sprintf( __( 'Enjoying %s?', 'smart-swatches' ), '<strong>Smart Swatches</strong>' ) );
				?>
				</h3>
				<p>
				<?php
				echo wp_kses_post(
					sprintf(
						/* translators: 1: plugin name, 2: WordPress.org reviews link. */
						__( 'We hope you had a wonderful experience using %1$s. Please take a moment to leave a review on %2$s? Your positive review will help us improve. Thank you! 😊', 'smart-swatches' ),
						'<strong>Smart Swatches</strong>',
						'<a href="https://wordpress.org/support/plugin/smart-swatches/reviews/" target="_blank" rel="noopener noreferrer"><strong>WordPress.org</strong></a>'
					)
				);
				?>
				</p>

				<p class="sp_swatches-review-actions">
					<a href="https://wordpress.org/support/plugin/smart-swatches/reviews/" target="_blank" rel="noopener noreferrer" class="button button-primary notice-dismissed rate-swatches"><?php esc_html_e( 'Ok, you deserve ★★★★★', 'smart-swatches' ); ?></a>
					<a href="#" class="notice-dismissed remind-me-later"><span class="dashicons dashicons-clock"></span><?php esc_html_e( 'Nope, maybe later', 'smart-swatches' ); ?></a>
					<a href="#" class="notice-dismissed never-show-again"><span class="dashicons dashicons-dismiss"></span><?php esc_html_e( 'Never show again', 'smart-swatches' ); ?></a>
				</p>
			</div>
		</div>

		<?php
	}

	/**
	 * Dismiss review notice
	 *
	 * @since  2.1.5
	 *
	 * @return void
	 **/
	public function dismiss_review_notice() {
		// Ensure the user has the required capability to dismiss the banner FIRST.
		if ( ! current_user_can( Capabilities::filtered( 'manage_options' ) ) ) {
			wp_send_json_error( null, 403 );
		}

		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'sp_swatch_review_notice' ) ) {
			wp_send_json_error( null, 403 );
		}
		// Variable default value.
		$review = get_option( 'sp_swatches_review_notice_dismiss' );

		if ( ! $review || ! is_array( $review ) ) {
			$review = array();
		}

		$dismiss_status = isset( $_POST['notice_dismissed_data'] ) ? sanitize_key( wp_unslash( $_POST['notice_dismissed_data'] ) ) : '';

		switch ( $dismiss_status ) {
			case '1':
				$review['time']      = time();
				$review['dismissed'] = true;
				break;
			case '2':
				$review['time']      = time();
				$review['dismissed'] = false;
				break;
			case '3':
				$review['time']      = time();
				$review['dismissed'] = true;
				break;
		}
		update_option( 'sp_swatches_review_notice_dismiss', $review );
		wp_send_json_success();
	}
}
