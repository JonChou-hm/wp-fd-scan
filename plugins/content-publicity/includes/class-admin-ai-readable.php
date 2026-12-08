<?php
/**
 * Admin AJAX handlers for AI-readable summary generation.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles deliberate admin requests to generate or clear AI-readable summaries.
 */
final class Content_Visibility_Admin_AI_Readable {

	public static function init(): void {
		add_action( 'wp_ajax_content_visibility_ai_readable_start', array( self::class, 'handle_ajax_start' ) );
		add_action( 'wp_ajax_content_visibility_ai_readable_batch', array( self::class, 'handle_ajax_batch' ) );
		add_action( 'wp_ajax_content_visibility_ai_readable_clear', array( self::class, 'handle_ajax_clear' ) );
	}

	public static function handle_ajax_start(): void {
		self::assert_permissions();
		check_ajax_referer( 'content_visibility_ai_readable', 'nonce' );

		$regenerate = isset( $_POST['regenerate'] ) && '1' === sanitize_text_field( wp_unslash( (string) $_POST['regenerate'] ) );
		$batch      = Content_Visibility_AI_Readable_Files::start_batch( $regenerate );

		if ( empty( $batch['post_ids'] ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'No eligible public content was found for AI-readable summaries.', 'content-publicity' ),
					'code'    => 'no_eligible_posts',
				)
			);
		}

		wp_send_json_success(
			array(
				'total'     => (int) ( $batch['total'] ?? 0 ),
				'processed' => 0,
				'complete'  => false,
				'message'   => __( 'Starting AI-readable summary generation…', 'content-publicity' ),
			)
		);
	}

	public static function handle_ajax_batch(): void {
		self::assert_permissions();
		check_ajax_referer( 'content_visibility_ai_readable', 'nonce' );

		$result = Content_Visibility_AI_Readable_Files::process_batch();

		if ( ! empty( $result['complete'] ) ) {
			wp_send_json_success(
				array(
					'complete'  => true,
					'processed' => (int) ( $result['processed'] ?? 0 ),
					'total'     => (int) ( $result['total'] ?? 0 ),
					'generated' => (int) ( $result['generated'] ?? 0 ),
					'message'   => (string) ( $result['message'] ?? '' ),
				)
			);
		}

		wp_send_json_success(
			array(
				'complete'  => false,
				'processed' => (int) ( $result['processed'] ?? 0 ),
				'total'     => (int) ( $result['total'] ?? 0 ),
				'generated' => (int) ( $result['generated'] ?? 0 ),
				'message'   => (string) ( $result['message'] ?? '' ),
			)
		);
	}

	public static function handle_ajax_clear(): void {
		self::assert_permissions();
		check_ajax_referer( 'content_visibility_ai_readable', 'nonce' );

		Content_Visibility_AI_Readable_Files::clear_all_summaries();

		wp_send_json_success(
			array(
				'message' => __( 'AI-readable summaries cleared.', 'content-publicity' ),
			)
		);
	}

	public static function render_dashboard_section(): void {
		$status = Content_Visibility_AI_Readable_Files::get_dashboard_status();
		?>
		<section class="content-visibility-ai-readable-section" aria-labelledby="content-visibility-ai-readable-heading">
			<div class="content-visibility-panel postbox">
				<div class="postbox-header">
					<h2 id="content-visibility-ai-readable-heading" class="hndle">
						<?php esc_html_e( 'AI-Readable Files', 'content-publicity' ); ?>
					</h2>
				</div>
				<div class="inside">
					<p class="description">
						<?php
						esc_html_e(
							'Create public, machine-readable summaries from published WordPress content for AI crawlers and answer engines.',
							'content-publicity'
						);
						?>
					</p>

					<dl class="content-visibility-ai-readable-status">
						<div class="content-visibility-ai-readable-status__row">
							<dt><?php esc_html_e( 'llms.txt', 'content-publicity' ); ?></dt>
							<dd>
								<?php
								echo esc_html(
									! empty( $status['llms_enabled'] )
										? __( 'Enabled', 'content-publicity' )
										: __( 'Disabled', 'content-publicity' )
								);
								?>
							</dd>
						</div>
						<div class="content-visibility-ai-readable-status__row">
							<dt><?php esc_html_e( 'Eligible content', 'content-publicity' ); ?></dt>
							<dd><?php echo esc_html( (string) ( $status['eligible_count'] ?? 0 ) ); ?></dd>
						</div>
						<div class="content-visibility-ai-readable-status__row">
							<dt><?php esc_html_e( 'Generated summaries', 'content-publicity' ); ?></dt>
							<dd><?php echo esc_html( (string) ( $status['generated_count'] ?? 0 ) ); ?></dd>
						</div>
						<?php if ( ! empty( $status['outdated_count'] ) ) : ?>
							<div class="content-visibility-ai-readable-status__row">
								<dt><?php esc_html_e( 'Outdated summaries', 'content-publicity' ); ?></dt>
								<dd><?php echo esc_html( (string) $status['outdated_count'] ); ?></dd>
							</div>
						<?php endif; ?>
					</dl>

					<p class="content-visibility-ai-readable-links">
						<?php if ( ! empty( $status['llms_enabled'] ) ) : ?>
							<a class="button button-secondary" href="<?php echo esc_url( (string) $status['llms_url'] ); ?>" target="_blank" rel="noopener noreferrer">
								<?php esc_html_e( 'View llms.txt', 'content-publicity' ); ?>
							</a>
						<?php endif; ?>
						<?php if ( ! empty( $status['summaries_enabled'] ) && ! empty( $status['generated_count'] ) ) : ?>
							<a class="button button-secondary" href="<?php echo esc_url( (string) $status['index_url'] ); ?>" target="_blank" rel="noopener noreferrer">
								<?php esc_html_e( 'View AI summary index', 'content-publicity' ); ?>
							</a>
						<?php endif; ?>
						<?php if ( ! empty( $status['example_summary_url'] ) ) : ?>
							<a class="button button-secondary" href="<?php echo esc_url( (string) $status['example_summary_url'] ); ?>" target="_blank" rel="noopener noreferrer">
								<?php esc_html_e( 'View example page summary', 'content-publicity' ); ?>
							</a>
						<?php endif; ?>
					</p>

					<div class="content-visibility-ai-readable-progress postbox" hidden>
						<div class="inside">
							<p class="content-visibility-ai-readable-progress__label"></p>
						</div>
					</div>

					<p class="content-visibility-ai-readable-actions">
						<button type="button" class="button button-primary content-visibility-ai-readable-generate">
							<?php esc_html_e( 'Generate AI-Readable Summaries', 'content-publicity' ); ?>
						</button>
						<button type="button" class="button button-secondary content-visibility-ai-readable-regenerate">
							<?php esc_html_e( 'Regenerate Summaries', 'content-publicity' ); ?>
						</button>
						<button type="button" class="button button-secondary content-visibility-ai-readable-clear">
							<?php esc_html_e( 'Clear Generated Summaries', 'content-publicity' ); ?>
						</button>
					</p>
					<p class="description content-visibility-ai-readable-note">
						<?php
						esc_html_e(
							'Summaries are generated locally by default. OpenAI enhancement can produce clearer public summaries when enabled in Settings.',
							'content-publicity'
						);
						?>
					</p>
				</div>
			</div>
		</section>
		<?php
	}

	private static function assert_permissions(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to perform this action.', 'content-publicity' ),
					'code'    => 'forbidden',
				),
				403
			);
		}
	}
}
