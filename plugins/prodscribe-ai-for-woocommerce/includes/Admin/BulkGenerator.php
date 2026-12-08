<?php
namespace ProdScribe_AI\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class BulkGenerator
 *
 * Handles the Bulk Generator page.
 */
class BulkGenerator {
	/**
	 * Init page.
	 */
	public function init() {
		add_action( 'admin_menu', [ $this, 'add_menu_page' ] );
		add_action( 'wp_ajax_prodscribe_ai_get_products_for_bulk', [ $this, 'get_products_for_bulk' ] );
	}
	/**
	 * Add menu page.
	 */
	public function add_menu_page() {
		add_submenu_page(
			'prodscribe-ai-for-woocommerce',
			__( 'Bulk Generator', 'prodscribe-ai-for-woocommerce' ),
			__( 'Bulk Generator', 'prodscribe-ai-for-woocommerce' ),
			'manage_options',
			'ai-pdg-bulk-generator',
			[ $this, 'render_page' ]
		);
	}
	/**
	 * Render page.
	 */
	public function render_page() {
		$categories = get_terms( 'product_cat' );
		?>
		<div class="wrap ai-pdg-wrap">
			<h1><?php esc_html_e( 'Bulk Product Description Generator', 'prodscribe-ai-for-woocommerce' ); ?></h1>
			
			<?php
			$api_key     = get_option( 'prodscribe_ai_api_key', '' );
			$trial_count = (int) get_option( 'prodscribe_ai_trial_count', 0 );
			$is_trial    = empty( $api_key );

			if ( $is_trial ) : ?>
				<div class="trial-status-notice" style="margin-bottom: 20px; padding: 15px; background: #fff; border-left: 4px solid #00a0d2; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
					<?php if ( $trial_count < 10 ) : ?>
						<p style="margin: 0;"><strong><?php esc_html_e( 'Trial Mode:', 'prodscribe-ai-for-woocommerce' ); ?></strong> <?php printf( esc_html__( '%d/10 free prompts used. Bulk generation will count towards this limit.', 'prodscribe-ai-for-woocommerce' ), $trial_count ); ?></p>
					<?php else : ?>
						<p style="margin: 0; color: #d63638;"><strong><?php esc_html_e( 'Trial Exhausted!', 'prodscribe-ai-for-woocommerce' ); ?></strong> <?php printf( esc_html__( 'Please add your own OpenRouter API key in <a href="%s">Settings</a> to use bulk generation.', 'prodscribe-ai-for-woocommerce' ), esc_url( admin_url( 'admin.php?page=prodscribe-ai-for-woocommerce' ) ) ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="ai-pdg-grid">
				<!-- Section 1: Scope -->
				<div class="ai-pdg-card">
					<h2><?php esc_html_e( '1. Product Scope', 'prodscribe-ai-for-woocommerce' ); ?></h2>
					<p>
						<label>
							<input type="checkbox" id="ai-scope-all" value="all" checked>
							<?php esc_html_e( 'Generate for All Products', 'prodscribe-ai-for-woocommerce' ); ?>
						</label>
					</p>
					<p id="ai-category-wrapper" style="display:none;">
						<label><?php esc_html_e( 'Select Categories:', 'prodscribe-ai-for-woocommerce' ); ?></label>
						<div class="ai-category-list" style="max-height: 200px; overflow-y: auto; border: 1px solid #ddd; padding: 10px; background: #fff; margin-top: 5px;">
							<?php if ( ! empty( $categories ) && ! is_wp_error( $categories ) ) : ?>
								<?php foreach ( $categories as $cat ) : ?>
									<label style="display: block; margin-bottom: 5px;">
										<input type="checkbox" name="ai_scope_categories[]" value="<?php echo esc_attr( $cat->term_id ); ?>">
										<?php echo esc_html( $cat->name ); ?> (<?php echo esc_html( $cat->count ); ?>)
									</label>
								<?php endforeach; ?>
							<?php else : ?>
								<p><?php esc_html_e( 'No categories found.', 'prodscribe-ai-for-woocommerce' ); ?></p>
							<?php endif; ?>
						</div>
					</p>
				</div>
				<!-- Section 2: Intent -->
				<div class="ai-pdg-card">
					<h2><?php esc_html_e( '2. Collection / Campaign Intent', 'prodscribe-ai-for-woocommerce' ); ?></h2>
					<p>
						<label><?php esc_html_e( 'Collection Name:', 'prodscribe-ai-for-woocommerce' ); ?></label><br>
						<input type="text" id="ai-coll-name" placeholder="e.g. Summer 2026" class="widefat">
					</p>
					<p>
						<label><?php esc_html_e( 'Climate:', 'prodscribe-ai-for-woocommerce' ); ?></label><br>
						<input type="text" id="ai-coll-climate" placeholder="e.g. Hot & humid" class="widefat">
					</p>
					<p>
						<label><?php esc_html_e( 'Use-case:', 'prodscribe-ai-for-woocommerce' ); ?></label><br>
						<input type="text" id="ai-coll-usecase" placeholder="e.g. Daily wear" class="widefat">
					</p>
				</div>
				<!-- Section 3: Extra Points -->
				<div class="ai-pdg-card">
					<h2><?php esc_html_e( '3. Extra Admin Points', 'prodscribe-ai-for-woocommerce' ); ?></h2>
					<p><?php esc_html_e( 'Appended to prompt. One per line.', 'prodscribe-ai-for-woocommerce' ); ?></p>
					<textarea id="ai-extra-points" rows="4" class="widefat" placeholder="• Emphasize breathability&#10;• Avoid luxury tone"></textarea>
				</div>
				<!-- Section 4: Template -->
				<div class="ai-pdg-card full-width">
					<h2><?php esc_html_e( '4. Prompt Template', 'prodscribe-ai-for-woocommerce' ); ?></h2>
					<textarea id="ai-template" rows="10" class="widefat">You are an expert eCommerce copywriter.
							Write a product description using the following context:
							Product Name:
							{{product_name}}

							Category:
							{{category_path}}

							Product Attributes:
							{{attributes}}

							Product Image:
							{{image_url}}
					</textarea>
					<p class="description"><?php esc_html_e( 'Available placeholders: {{product_name}}, {{category_path}}, {{attributes}}, {{image_url}}', 'prodscribe-ai-for-woocommerce' ); ?></p>
				</div>
			</div>
			<div class="ai-pdg-actions">
				<button type="button" id="ai-start-bulk" class="button button-primary button-large" <?php echo ( $is_trial && $trial_count >= 10 ) ? 'disabled' : ''; ?>><?php esc_html_e( 'Start Bulk Generation', 'prodscribe-ai-for-woocommerce' ); ?></button>
				<div id="ai-bulk-progress" style="margin-top: 20px; display:none;">
					<div class="ai-progress-bar"><div class="ai-progress-fill"></div></div>
					<p><span id="ai-processed-count">0</span> / <span id="ai-total-count">0</span> <?php esc_html_e( 'Processed', 'prodscribe-ai-for-woocommerce' ); ?></p>
					<ul id="ai-bulk-log"></ul>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Get products for bulk via AJAX.
	 */
	public function get_products_for_bulk() {
		check_ajax_referer( 'prodscribe_ai_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error( [ 'message' => 'Permission denied.' ] );
		}
		$scope      = isset( $_POST['scope'] ) ? sanitize_text_field( wp_unslash( $_POST['scope'] ) ) : 'all';
		$categories = isset( $_POST['categories'] ) ? array_map( 'intval', $_POST['categories'] ) : [];
		$args = [
			'post_type'      => 'product',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'post_status'    => 'publish',
		];
		if ( 'category' === $scope && ! empty( $categories ) ) {
			$args['tax_query'] = [
				[
					'taxonomy' => 'product_cat',
					'field'    => 'term_id',
					'terms'    => $categories,
					'operator' => 'IN',
				],
			];
		}
		$ids = get_posts( $args );
		wp_send_json_success( [ 'ids' => $ids ] );
	}
}
