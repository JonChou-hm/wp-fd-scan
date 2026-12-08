<?php

namespace GTLSS\Admin;

use WP_Post;
use GTLSS\AI\Client;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Metabox {

	private const AJAX_ACTION = 'gtlss_generate_summary';

	public function init(): void {
		add_action( 'add_meta_boxes', [ $this, 'register_metabox' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, [ $this, 'ajax_generate_summary' ] );
	}

	public function register_metabox(): void {
		add_meta_box(
			'gtlss_metabox',
			__( 'AI Summary', 'gtlss' ),
			[ $this, 'render_metabox' ],
			'post',
			'side',
			'high'
		);
	}

	public function enqueue_assets( string $hook_suffix ): void {
		if ( 'post.php' !== $hook_suffix && 'post-new.php' !== $hook_suffix ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->post_type ) {
			return;
		}

		wp_enqueue_script(
			'gtlss-admin-metabox',
			GTLSS_URL . 'assets/admin-metabox.js',
			[ 'jquery' ],
			GTLSS_VERSION,
			true
		);

		wp_localize_script(
			'gtlss-admin-metabox',
			'GTLSSMetabox',
			[
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::AJAX_ACTION,
				'nonce'   => wp_create_nonce( self::AJAX_ACTION ),
				'i18n'    => [
					'generating'  => __( 'Generating…', 'gtlss' ),
					'saving'      => __( 'Saving…', 'gtlss' ),
					'done'        => __( 'Completed.', 'gtlss' ),
					'error'       => __( 'Error during generation.', 'gtlss' ),
					'disabled'    => __( 'Enable opt-in first in settings.', 'gtlss' ),
					'missing_key' => __( 'Enter an API Key in settings.', 'gtlss' ),
					'no_content'  => __( 'Empty article content: cannot generate.', 'gtlss' ),
					'generated'   => __( 'Generated', 'gtlss' ),
					'regenerate'  => __( 'Regenerate', 'gtlss' ),
				],
			]
		);
	}

	public function render_metabox( WP_Post $post ): void {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			echo esc_html__( 'Insufficient permissions.', 'gtlss' );
			return;
		}

		$bullets     = get_post_meta( $post->ID, '_gtlss_ai_bullets', true );
		$updated_at  = (int) get_post_meta( $post->ID, '_gtlss_ai_updated_at', true );
		$stored_hash = (string) get_post_meta( $post->ID, '_gtlss_ai_source_hash', true );
		$last_error  = (string) get_post_meta( $post->ID, '_gtlss_ai_last_error', true );

		$has_summary = is_array( $bullets ) && ! empty( $bullets );
		$is_stale    = $has_summary && '' !== $stored_hash && $stored_hash !== $this->compute_source_hash( $post->post_content );

		if ( $has_summary && ! $is_stale ) {
			$status_label = __( 'Generated', 'gtlss' );
		} elseif ( $is_stale ) {
			$status_label = __( 'Needs regeneration', 'gtlss' );
		} else {
			$status_label = __( 'Not generated', 'gtlss' );
		}

		$button_label = $has_summary ? __( 'Regenerate', 'gtlss' ) : __( 'Generate', 'gtlss' );

		?>
		<div class="gtlss-metabox" data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>">

			<p style="margin:0 0 8px;">
				<strong><?php echo esc_html__( 'Status:', 'gtlss' ); ?></strong>
				<span id="gtlss-status"><?php echo esc_html( $status_label ); ?></span>
			</p>

			<?php if ( $updated_at > 0 ) : ?>
				<p style="margin:0 0 8px;color:#646970;">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s date time */
							__( 'Last generation: %s', 'gtlss' ),
							wp_date( 'Y-m-d H:i', $updated_at )
						)
					);
					?>
				</p>
			<?php endif; ?>

			<p style="margin:0 0 10px;">
				<button type="button" class="button button-primary" id="gtlss-generate">
					<?php echo esc_html( $button_label ); ?>
				</button>
			</p>

			<div id="gtlss-progress-wrap" style="display:none;margin:8px 0 10px;">
				<progress id="gtlss-progress" max="100" value="0" style="width:100%;"></progress>
				<div style="margin-top:6px;">
					<span id="gtlss-progress-text" style="color:#646970;"></span>
				</div>
			</div>

			<div id="gtlss-message" style="display:none;"></div>

			<?php if ( '' !== $last_error ) : ?>
				<div class="notice notice-error inline" style="margin-top:10px;">
					<p>
						<strong><?php echo esc_html__( 'Last error:', 'gtlss' ); ?></strong>
						<?php echo esc_html( $last_error ); ?>
					</p>
				</div>
			<?php endif; ?>

		</div>
		<?php
	}

	public function ajax_generate_summary(): void {
		check_ajax_referer( self::AJAX_ACTION, 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
		if ( $post_id <= 0 ) {
			wp_send_json_error( [ 'message' => __( 'Invalid post ID.', 'gtlss' ) ], 400 );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'gtlss' ) ], 403 );
		}

		if ( ! (bool) get_option( 'gtlss_enabled', false ) ) {
			wp_send_json_error(
				[ 'code' => 'disabled', 'message' => __( 'Enable opt-in first in settings.', 'gtlss' ) ],
				400
			);
		}

		if ( '' === trim( (string) get_option( 'gtlss_api_key', '' ) ) ) {
			wp_send_json_error(
				[ 'code' => 'missing_key', 'message' => __( 'Enter an API Key in settings.', 'gtlss' ) ],
				400
			);
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			wp_send_json_error( [ 'message' => __( 'Post not found.', 'gtlss' ) ], 404 );
		}

		$source = trim( wp_strip_all_tags( (string) $post->post_content ) );
		if ( '' === $source ) {
			wp_send_json_error(
				[ 'code' => 'empty_content', 'message' => __( 'Empty article content: cannot generate.', 'gtlss' ) ],
				400
			);
		}

		$result = ( new Client() )->generate_bullets( $source );

		if ( is_wp_error( $result ) ) {
			update_post_meta( $post_id, '_gtlss_ai_last_error', $result->get_error_message() );
			wp_send_json_error(
				[ 'code' => $result->get_error_code(), 'message' => $result->get_error_message() ],
				500
			);
		}

		// AI\Client already validates and normalises bullets (max 5, trimmed, truncated).
		$bullets = array_values( (array) $result );

		update_post_meta( $post_id, '_gtlss_ai_bullets', $bullets );
		update_post_meta( $post_id, '_gtlss_ai_updated_at', time() );
		update_post_meta( $post_id, '_gtlss_ai_source_hash', $this->compute_source_hash( (string) $post->post_content ) );
		delete_post_meta( $post_id, '_gtlss_ai_last_error' );

		wp_send_json_success(
			[
				'message'    => __( 'Summary generated and saved.', 'gtlss' ),
				'count'      => count( $bullets ),
				'updated_at' => time(),
			],
			200
		);
	}

	private function compute_source_hash( string $content ): string {
		return hash( 'sha256', wp_strip_all_tags( $content ) );
	}
}
