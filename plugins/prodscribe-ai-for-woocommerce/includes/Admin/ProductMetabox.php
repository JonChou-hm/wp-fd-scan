<?php
namespace ProdScribe_AI\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ProductMetabox
 *
 * Handles the metabox for AI Product Description Generator in the product edit screen.
 */
class ProductMetabox {

	/**
	 * Init metabox.
	 */
	public function init() {
		add_action( 'add_meta_boxes', [ $this, 'add_metabox' ] );
	}

	/**
	 * Register the metabox.
	 */
	public function add_metabox() {
		add_meta_box(
			'ai_product_des_generator_metabox',
			__( 'AI Product Description', 'prodscribe-ai-for-woocommerce' ),
			[ $this, 'render_metabox' ],
			'product',
			'normal',
			'high'
		);
	}

	/**
	 * Render the metabox content.
	 *
	 * @param \WP_Post $post Current post object.
	 */
	public function render_metabox( $post ) {
		// Nonce field for security.
		wp_nonce_field( 'prodscribe_ai_save', 'prodscribe_ai_nonce' );

		$api_key     = get_option( 'prodscribe_ai_api_key', '' );
		$trial_count = (int) get_option( 'prodscribe_ai_trial_count', 0 );
		$is_trial    = empty( $api_key );

		?>
		<div class="prodscribe-ai-for-woocommerce-container">
			<?php if ( $is_trial ) : ?>
				<div class="trial-status-notice" style="margin-bottom: 15px; padding: 10px; background: #f0f0f1; border-left: 4px solid #00a0d2;">
					<?php if ( $trial_count < 10 ) : ?>
						<p style="margin: 0;"><strong><?php esc_html_e( 'Trial Mode:', 'prodscribe-ai-for-woocommerce' ); ?></strong> <?php printf( esc_html__( '%d/10 free prompts used.', 'prodscribe-ai-for-woocommerce' ), $trial_count ); ?></p>
					<?php else : ?>
						<p style="margin: 0; color: #d63638;"><strong><?php esc_html_e( 'Trial Exhausted!', 'prodscribe-ai-for-woocommerce' ); ?></strong> <?php printf( esc_html__( 'Please add your own OpenRouter API key in <a href="%s">Settings</a>.', 'prodscribe-ai-for-woocommerce' ), esc_url( admin_url( 'admin.php?page=prodscribe-ai-for-woocommerce' ) ) ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<p>
				<button type="button" id="ai-generate-desc-btn" class="button button-primary button-large" <?php echo ( $is_trial && $trial_count >= 10 ) ? 'disabled' : ''; ?>>
					<?php esc_html_e( 'Generate Description with AI', 'prodscribe-ai-for-woocommerce' ); ?>
				</button>
				<span class="spinner" id="ai-spinner"></span>
			</p>
			<div id="ai-feedback"></div>
		</div>
		<?php
	}
}
