<?php
/**
 * First-run setup notice.
 *
 * @package Product_Safety_Info_GPSR
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tells a new store owner what to do next, until the store defaults are filled in. The notice shows only on the Plugins
 * screen, only to users who can manage WooCommerce, and can be dismissed for good per user.
 */
final class PSIGPSR_Onboarding {

	/**
	 * User meta key that stores a dismissal.
	 */
	const DISMISS_META = 'psigpsr_dismissed_setup';

	/**
	 * Admin-post action for the dismiss link.
	 */
	const DISMISS_ACTION = 'psigpsr_dismiss_setup';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'render_notice' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( __CLASS__, 'handle_dismiss' ) );
		add_action( 'wp_ajax_' . self::DISMISS_ACTION, array( __CLASS__, 'ajax_dismiss' ) );
	}

	/**
	 * Whether at least one store default has been filled in.
	 *
	 * @return bool
	 */
	public static function is_configured() {
		foreach ( PSIGPSR_Fields::get_defaultable_keys() as $key ) {
			if ( '' !== PSIGPSR_Data::get_default( $key ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the current screen is one where the notice belongs: the Plugins screen only.
	 *
	 * @return bool
	 */
	private static function is_notice_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && 'plugins' === $screen->id;
	}

	/**
	 * Whether the notice should be printed for the current user on the current screen.
	 *
	 * @return bool
	 */
	private static function should_show() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}
		if ( get_user_meta( get_current_user_id(), self::DISMISS_META, true ) ) {
			return false;
		}
		return self::is_notice_screen() && ! self::is_configured();
	}

	/**
	 * Link to edit the newest simple product, or to add one.
	 *
	 * @return array{0: string, 1: string} URL and link text.
	 */
	private static function product_link() {
		$ids = wc_get_products(
			array(
				'limit'   => 1,
				'type'    => 'simple',
				'status'  => array( 'publish', 'draft', 'private' ),
				'orderby' => 'date',
				'order'   => 'DESC',
				'return'  => 'ids',
			)
		);
		if ( $ids ) {
			return array(
				admin_url( 'post.php?post=' . absint( $ids[0] ) . '&action=edit' ),
				__( 'Edit your newest product', 'sim0-product-safety-info-for-woocommerce' ),
			);
		}
		return array(
			admin_url( 'post-new.php?post_type=product' ),
			__( 'Add a product', 'sim0-product-safety-info-for-woocommerce' ),
		);
	}

	/**
	 * Print the notice.
	 *
	 * @return void
	 */
	public static function render_notice() {
		if ( ! self::should_show() ) {
			return;
		}

		list( $product_url, $product_text ) = self::product_link();

		$dismiss_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=' . self::DISMISS_ACTION ),
			self::DISMISS_ACTION
		);

		echo '<div class="notice notice-info is-dismissible psigpsr-setup-notice" data-nonce="' . esc_attr( wp_create_nonce( self::DISMISS_ACTION ) ) . '"><p><strong>' . esc_html__( 'Sim0 GPSR Product Safety Info is active, but your shoppers do not see anything yet.', 'sim0-product-safety-info-for-woocommerce' ) . '</strong></p>';
		echo '<p>' . esc_html__( 'Enter your manufacturer and EU responsible person details once. They then appear in a Product safety tab on every product page.', 'sim0-product-safety-info-for-woocommerce' ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( PSIGPSR_Settings::url() ) . '">' . esc_html__( 'Add your store details', 'sim0-product-safety-info-for-woocommerce' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( $product_url ) . '">' . esc_html( $product_text ) . '</a> ';
		echo '<a href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'Dismiss this notice', 'sim0-product-safety-info-for-woocommerce' ) . '</a></p></div>';
	}

	/**
	 * Small script that saves the dismissal when the notice's close button is used. Loaded only with the notice.
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( ! self::should_show() ) {
			return;
		}
		$js = '(function(){document.addEventListener("click",function(e){var b=e.target.closest(".psigpsr-setup-notice .notice-dismiss");if(!b){return;}var n=b.closest(".psigpsr-setup-notice");var d=new FormData();d.append("action",' . wp_json_encode( self::DISMISS_ACTION ) . ');d.append("_ajax_nonce",n.getAttribute("data-nonce"));fetch(' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ',{method:"POST",credentials:"same-origin",body:d});});})();';
		wp_register_script( 'psigpsr-dismiss', false, array(), PSIGPSR_VERSION, true );
		wp_enqueue_script( 'psigpsr-dismiss' );
		wp_add_inline_script( 'psigpsr-dismiss', $js );
	}

	/**
	 * Remember that the current user dismissed the notice.
	 *
	 * @return void
	 */
	private static function save_dismissal() {
		update_user_meta( get_current_user_id(), self::DISMISS_META, 1 );
	}

	/**
	 * Dismiss from the notice's close button (admin-ajax).
	 *
	 * @return void
	 */
	public static function ajax_dismiss() {
		check_ajax_referer( self::DISMISS_ACTION );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( null, 403 );
		}
		self::save_dismissal();
		wp_send_json_success();
	}

	/**
	 * Dismiss from the "Dismiss this notice" link (works without JavaScript), then go back.
	 *
	 * @return void
	 */
	public static function handle_dismiss() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'sim0-product-safety-info-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::DISMISS_ACTION );

		self::save_dismissal();

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'plugins.php' ) );
		exit;
	}
}
