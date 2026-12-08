<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Splits the checkout into "Your Details" then "Review & Payment" steps.
 * Pure progressive disclosure over the normal [woocommerce_checkout] markup —
 * the fields, validation, and place-order submission are all still plain
 * WooCommerce; JS only hides/shows DOM the customer already has, so nothing
 * about how the order is actually placed changes.
 */
class Quickout_Multistep_Checkout {

	const OPTION_KEY = 'quickout_multistep_enabled';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_save' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function is_enabled() {
		return (bool) get_option( self::OPTION_KEY, false );
	}

	public static function register_menu() {
		add_submenu_page(
			'edit.php?post_type=quickout_funnel',
			__( 'Multistep Checkout', 'quickout' ),
			__( 'Multistep Checkout (free for now)', 'quickout' ),
			'manage_woocommerce',
			'quickout-multistep',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	public static function handle_save() {
		if ( empty( $_POST['quickout_multistep_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['quickout_multistep_nonce'] ) ), 'quickout_multistep' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		update_option( self::OPTION_KEY, ! empty( $_POST['quickout_multistep_enabled'] ) );
		add_settings_error( 'quickout', 'quickout_multistep_saved', __( 'Multistep checkout setting saved.', 'quickout' ), 'success' );
	}

	public static function render_settings_page() {
		settings_errors( 'quickout' );
		$enabled = self::is_enabled();
		?>
		<div class="wrap quickout-wrap">
			<?php
			Quickout_Admin::render_banner(
				'dashicons-controls-forward',
				__( 'Multistep Checkout', 'quickout' ),
				__( 'Splits the checkout into "Your Details" then "Review & Payment".', 'quickout' ),
				__( 'PRO', 'quickout' )
			);
			?>
			<div class="quickout-layout">
				<div>
					<div class="quickout-card">
						<form method="post">
							<?php wp_nonce_field( 'quickout_multistep', 'quickout_multistep_nonce' ); ?>
							<label class="quickout-toggle">
								<input type="checkbox" name="quickout_multistep_enabled" <?php checked( $enabled ); ?> />
								<span>
									<span class="quickout-toggle-label"><?php esc_html_e( 'Enable multistep checkout', 'quickout' ); ?></span>
									<span class="quickout-toggle-desc"><?php esc_html_e( 'Applies to every Quickout checkout on the site.', 'quickout' ); ?></span>
								</span>
							</label>
							<?php submit_button(); ?>
						</form>
					</div>
				</div>
				<div>
					<?php Quickout_Admin::render_sidebar(); ?>
				</div>
			</div>
		</div>
		<?php
	}

	public static function enqueue() {
		if ( ! self::is_enabled() ) {
			return;
		}
		wp_enqueue_style( 'quickout-multistep', QUICKOUT_URL . 'assets/css/multistep.css', array(), QUICKOUT_VERSION );
		wp_enqueue_script( 'quickout-multistep', QUICKOUT_URL . 'assets/js/multistep.js', array( 'jquery' ), QUICKOUT_VERSION, true );
		wp_localize_script(
			'quickout-multistep',
			'quickoutMultistep',
			array(
				'nextLabel' => __( 'Continue to Payment', 'quickout' ),
				'backLabel' => __( '← Back to Your Details', 'quickout' ),
			)
		);
	}
}
