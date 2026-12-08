<?php
/**
 * AEO Metabox class.
 *
 * Adds AI Engine Optimization fields to the post editor
 * for controlling how AI search engines interpret content.
 *
 * @package Amplest_Autopilot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AEO Metabox handler.
 */
class Amplest_AEO_Metabox {

	/**
	 * License manager instance.
	 *
	 * @var Amplest_License_Manager
	 */
	private $license;

	/**
	 * Constructor.
	 *
	 * @param Amplest_License_Manager $license License manager instance.
	 */
	public function __construct( Amplest_License_Manager $license ) {
		// $license is available for plan detection but the AEO metabox —
		// registration, rendering, and saving — is unconditionally enabled
		// for all plans including Free.
		$this->license = $license;

		add_action( 'add_meta_boxes', array( $this, 'register_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_meta_box' ), 10, 2 );
	}

	/**
	 * Register the AEO meta box.
	 */
	public function register_meta_box() {
		if ( ! get_option( 'amplest_enable_aeo_metabox', true ) ) {
			return;
		}

		$post_types = array( 'post', 'page' );

		foreach ( $post_types as $post_type ) {
			add_meta_box(
				'amplest_aeo_metabox',
				__( 'Amplest AEO Settings', 'amplest-autopilot' ),
				array( $this, 'render_meta_box' ),
				$post_type,
				'normal',
				'high'
			);
		}
	}

	/**
	 * Render the AEO meta box.
	 *
	 * @param WP_Post $post Current post object.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'amplest_aeo_metabox', 'amplest_aeo_nonce' );

		$ai_summary = get_post_meta( $post->ID, '_amplest_ai_summary', true );
		$keywords   = get_post_meta( $post->ID, '_amplest_keywords', true );
		$faq_items  = get_post_meta( $post->ID, '_amplest_faq', true );
		$llms_skip  = get_post_meta( $post->ID, '_amplest_llms_exclude', true );

		if ( ! is_array( $faq_items ) ) {
			$faq_items = array();
		}
		?>
		<div class="amplest-metabox-content">
			<!-- llms.txt inclusion -->
			<div class="amplest-field-group">
				<label>
					<input type="checkbox" name="amplest_llms_exclude" value="1" <?php checked( '1', $llms_skip ); ?> />
					<strong><?php esc_html_e( 'Exclude from llms.txt', 'amplest-autopilot' ); ?></strong>
				</label>
				<p class="description">
					<?php esc_html_e( 'Keep low-priority pages (privacy policy, disclaimers, application forms) out of llms.txt so the main pages stand out.', 'amplest-autopilot' ); ?>
				</p>
			</div>

			<!-- AI Summary -->
			<div class="amplest-field-group">
				<label for="amplest-ai-summary">
					<strong><?php esc_html_e( 'AI Summary', 'amplest-autopilot' ); ?></strong>
				</label>
				<p class="description">
					<?php esc_html_e( 'Write a concise summary of this content for AI to cite (max 300 characters)', 'amplest-autopilot' ); ?>
				</p>
				<textarea
					id="amplest-ai-summary"
					name="amplest_ai_summary"
					rows="4"
					maxlength="300"
					class="large-text"
					placeholder="<?php esc_attr_e( 'Write a summary for AI...', 'amplest-autopilot' ); ?>"
				><?php echo esc_textarea( $ai_summary ); ?></textarea>
				<span class="amplest-char-count">
					<span id="amplest-summary-count"><?php echo esc_html( mb_strlen( $ai_summary ) ); ?></span>/300
				</span>
			</div>

			<!-- Keywords -->
			<div class="amplest-field-group">
				<label for="amplest-keywords">
					<strong><?php esc_html_e( 'Main Keywords', 'amplest-autopilot' ); ?></strong>
				</label>
				<p class="description">
					<?php esc_html_e( 'Enter keywords separated by commas', 'amplest-autopilot' ); ?>
				</p>
				<input
					type="text"
					id="amplest-keywords"
					name="amplest_keywords"
					value="<?php echo esc_attr( $keywords ); ?>"
					class="large-text"
					placeholder="<?php esc_attr_e( 'AI optimization, structured data, LLM citation', 'amplest-autopilot' ); ?>"
				/>
			</div>

			<!-- FAQ Repeater -->
			<div class="amplest-field-group">
				<label>
					<strong><?php esc_html_e( 'Add FAQ', 'amplest-autopilot' ); ?></strong>
				</label>
				<p class="description">
					<?php esc_html_e( 'Add questions and answers to be output as FAQPage structured data', 'amplest-autopilot' ); ?>
				</p>

				<div id="amplest-faq-repeater" class="amplest-faq-repeater">
					<?php if ( ! empty( $faq_items ) ) : ?>
						<?php foreach ( $faq_items as $index => $item ) : ?>
							<div class="amplest-faq-item" data-index="<?php echo esc_attr( $index ); ?>">
								<div class="amplest-faq-item-header">
									<span class="amplest-faq-number"><?php echo esc_html( $index + 1 ); ?></span>
									<button type="button" class="amplest-faq-remove button-link-delete">
										<?php esc_html_e( 'Remove', 'amplest-autopilot' ); ?>
									</button>
								</div>
								<div class="amplest-faq-fields">
									<input
										type="text"
										name="amplest_faq[<?php echo esc_attr( $index ); ?>][question]"
										value="<?php echo esc_attr( isset( $item['question'] ) ? $item['question'] : '' ); ?>"
										class="large-text"
										placeholder="<?php esc_attr_e( 'Enter a question...', 'amplest-autopilot' ); ?>"
									/>
									<textarea
										name="amplest_faq[<?php echo esc_attr( $index ); ?>][answer]"
										rows="3"
										class="large-text"
										placeholder="<?php esc_attr_e( 'Enter an answer...', 'amplest-autopilot' ); ?>"
									><?php echo esc_textarea( isset( $item['answer'] ) ? $item['answer'] : '' ); ?></textarea>
								</div>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>

				<button type="button" id="amplest-faq-add" class="button">
					<?php esc_html_e( '+ Add FAQ item', 'amplest-autopilot' ); ?>
				</button>
			</div>
		</div>
		<?php
	}

	/**
	 * Save meta box data.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function save_meta_box( $post_id, $post ) {
		// Verify nonce.
		if (
			! isset( $_POST['amplest_aeo_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['amplest_aeo_nonce'] ) ), 'amplest_aeo_metabox' )
		) {
			return;
		}

		// Check permissions.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Skip autosaves and revisions.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		// llms.txt からの除外。チェックが外れたときに消せるよう、常に見る。
		if ( ! empty( $_POST['amplest_llms_exclude'] ) ) {
			update_post_meta( $post_id, '_amplest_llms_exclude', '1' );
		} else {
			delete_post_meta( $post_id, '_amplest_llms_exclude' );
		}

		// AI Summary.
		if ( isset( $_POST['amplest_ai_summary'] ) ) {
			$summary = sanitize_textarea_field( wp_unslash( $_POST['amplest_ai_summary'] ) );
			$summary = mb_substr( $summary, 0, 300 );
			update_post_meta( $post_id, '_amplest_ai_summary', $summary );
		}

		// Keywords.
		if ( isset( $_POST['amplest_keywords'] ) ) {
			$keywords = sanitize_text_field( wp_unslash( $_POST['amplest_keywords'] ) );
			update_post_meta( $post_id, '_amplest_keywords', $keywords );
		}

		// FAQ items.
		if ( isset( $_POST['amplest_faq'] ) && is_array( $_POST['amplest_faq'] ) ) {
			$faq_items = array();
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below per field.
			$raw_faq = wp_unslash( $_POST['amplest_faq'] );
			foreach ( $raw_faq as $item ) {
				if ( ! empty( $item['question'] ) && ! empty( $item['answer'] ) ) {
					$faq_items[] = array(
						'question' => sanitize_text_field( $item['question'] ),
						'answer'   => wp_kses_post( $item['answer'] ),
					);
				}
			}
			update_post_meta( $post_id, '_amplest_faq', $faq_items );
		} else {
			delete_post_meta( $post_id, '_amplest_faq' );
		}
	}
}
