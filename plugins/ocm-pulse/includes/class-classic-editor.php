<?php

namespace OCMPulse;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ClassicEditor {

	public function init() {
		add_action( 'add_meta_boxes', array( $this, 'register_metabox' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	// -------------------------------------------------------------------------
	// Metabox registration
	// -------------------------------------------------------------------------

	public function register_metabox() {
		if ( $this->is_block_editor() ) {
			return;
		}

		if ( ! current_user_can( 'publish_posts' ) ) {
			return;
		}

		foreach ( array( 'post', 'page' ) as $post_type ) {
			add_meta_box(
				'ocm-pulse-notification',
				__( 'OCM Pulse — Push Notification', 'ocm-pulse' ),
				array( $this, 'render' ),
				$post_type,
				'side',
				'default'
			);
		}
	}

	// -------------------------------------------------------------------------
	// Asset enqueuing
	// -------------------------------------------------------------------------

	public function enqueue_assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		if ( $this->is_block_editor() ) {
			return;
		}

		wp_enqueue_script(
			'ocm-pulse-metabox',
			OCM_PULSE_URL . 'assets/js/metabox.js',
			array( 'jquery' ),
			OCM_PULSE_VERSION,
			true
		);

		wp_localize_script(
			'ocm-pulse-metabox',
			'ocmPulse',
			array(
				'restUrl' => rest_url( 'ocm-pulse/v1/' ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'    => array(
					'sending'          => __( 'Sending…', 'ocm-pulse' ),
					'scheduling'       => __( 'Scheduling…', 'ocm-pulse' ),
					'send'             => __( 'Send Push Notification', 'ocm-pulse' ),
					'schedule'         => __( 'Schedule Push Notification', 'ocm-pulse' ),
					'successMsg'       => __( 'Notification sent successfully.', 'ocm-pulse' ),
					'scheduledMsg'     => __( 'Notification scheduled successfully.', 'ocm-pulse' ),
					'validationError'      => __( 'Title, body, and URL are required.', 'ocm-pulse' ),
					'scheduleDateRequired' => __( 'Please select a date and time before scheduling.', 'ocm-pulse' ),
					'refreshOptions'       => __( 'Refresh Options', 'ocm-pulse' ),
					'refreshing'           => __( 'Refreshing…', 'ocm-pulse' ),
					'refreshDone'          => __( 'Options refreshed. Reload the page to see updated categories and segments.', 'ocm-pulse' ),
				),
			)
		);

		wp_enqueue_style(
			'ocm-pulse-metabox',
			OCM_PULSE_URL . 'assets/css/metabox.css',
			array(),
			OCM_PULSE_VERSION
		);
	}

	// -------------------------------------------------------------------------
	// Render
	// -------------------------------------------------------------------------

	public function render( \WP_Post $post ) {
		$title     = $post->post_title;
		$body      = $post->post_excerpt;
		$url       = get_permalink( $post->ID );
		$image_url = get_the_post_thumbnail_url( $post->ID, 'full' );

		$categories = $this->get_cached_categories();
		$segments   = $this->get_cached_segments();

		wp_nonce_field( 'ocm_pulse_send', 'ocm_pulse_nonce' );
		?>
		<div id="ocm-pulse-metabox">

			<p class="ocm-pulse-field">
				<label for="ocm_pulse_title">
					<?php esc_html_e( 'Title', 'ocm-pulse' ); ?>
					<span class="ocm-pulse-required" aria-hidden="true">*</span>
				</label>
				<input
					type="text"
					id="ocm_pulse_title"
					name="ocm_pulse_title"
					value="<?php echo esc_attr( $title ); ?>"
					maxlength="255"
					class="widefat"
				/>
				<span class="ocm-pulse-counter" data-field="ocm_pulse_title" data-max="255">
					<?php echo esc_html( mb_strlen( $title ) ); ?> / 255
				</span>
			</p>

			<p class="ocm-pulse-field">
				<label for="ocm_pulse_body">
					<?php esc_html_e( 'Body', 'ocm-pulse' ); ?>
					<span class="ocm-pulse-required" aria-hidden="true">*</span>
				</label>
				<textarea
					id="ocm_pulse_body"
					name="ocm_pulse_body"
					maxlength="255"
					rows="3"
					class="widefat"
				><?php echo esc_textarea( $body ); ?></textarea>
				<span class="ocm-pulse-counter" data-field="ocm_pulse_body" data-max="255">
					<?php echo esc_html( mb_strlen( $body ) ); ?> / 255
				</span>
			</p>

			<p class="ocm-pulse-field">
				<label for="ocm_pulse_url">
					<?php esc_html_e( 'URL', 'ocm-pulse' ); ?>
					<span class="ocm-pulse-required" aria-hidden="true">*</span>
				</label>
				<input
					type="url"
					id="ocm_pulse_url"
					name="ocm_pulse_url"
					value="<?php echo esc_attr( $url ); ?>"
					class="widefat"
				/>
			</p>

			<p class="ocm-pulse-field">
				<label for="ocm_pulse_image_url"><?php esc_html_e( 'Image URL', 'ocm-pulse' ); ?></label>
				<input
					type="url"
					id="ocm_pulse_image_url"
					name="ocm_pulse_image_url"
					value="<?php echo esc_attr( $image_url ? $image_url : '' ); ?>"
					class="widefat"
				/>
			</p>

			<?php if ( ! empty( $categories ) ) : ?>
			<p class="ocm-pulse-field">
				<label for="ocm_pulse_category"><?php esc_html_e( 'Category', 'ocm-pulse' ); ?></label>
				<select id="ocm_pulse_category" name="ocm_pulse_category" class="widefat">
					<option value=""><?php esc_html_e( '— No category —', 'ocm-pulse' ); ?></option>
					<?php foreach ( $categories as $cat ) : ?>
						<option value="<?php echo esc_attr( $cat['id'] ); ?>">
							<?php echo esc_html( $cat['name'] ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</p>
			<?php endif; ?>

			<?php if ( ! empty( $segments ) ) : ?>
			<p class="ocm-pulse-field">
				<label for="ocm_pulse_segment"><?php esc_html_e( 'Segment', 'ocm-pulse' ); ?></label>
				<select id="ocm_pulse_segment" name="ocm_pulse_segment" class="widefat">
					<option value=""><?php esc_html_e( '— All subscribers —', 'ocm-pulse' ); ?></option>
					<?php foreach ( $segments as $seg ) : ?>
						<option value="<?php echo esc_attr( $seg['id'] ); ?>">
							<?php echo esc_html( $seg['name'] ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</p>
			<?php endif; ?>

			<p class="ocm-pulse-field ocm-pulse-toggle-row">
				<label class="ocm-pulse-toggle-label">
					<input
						type="checkbox"
						id="ocm-pulse-schedule-toggle"
						class="ocm-pulse-toggle-checkbox"
					/>
					<span class="ocm-pulse-toggle-track">
						<span class="ocm-pulse-toggle-thumb"></span>
					</span>
					<?php esc_html_e( 'Schedule for later', 'ocm-pulse' ); ?>
				</label>
			</p>

			<div id="ocm-pulse-schedule-row" class="ocm-pulse-field">
				<label for="ocm_pulse_scheduled_at"><?php esc_html_e( 'Send at', 'ocm-pulse' ); ?></label>
				<input
					type="datetime-local"
					id="ocm_pulse_scheduled_at"
					name="ocm_pulse_scheduled_at"
					class="widefat"
				/>
			</div>

			<div id="ocm-pulse-status" class="ocm-pulse-status" aria-live="polite"></div>

			<p class="ocm-pulse-actions">
				<button
					type="button"
					id="ocm-pulse-refresh"
					class="button"
					title="<?php esc_attr_e( 'Refresh categories and segments', 'ocm-pulse' ); ?>"
				>
					<?php esc_html_e( 'Refresh Options', 'ocm-pulse' ); ?>
				</button>
				<button
					type="button"
					id="ocm-pulse-send"
					class="button button-primary"
				>
					<?php esc_html_e( 'Send Push Notification', 'ocm-pulse' ); ?>
				</button>
				<span id="ocm-pulse-spinner" class="spinner" style="float:none; visibility:hidden;"></span>
			</p>

		</div>
		<?php
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Returns true when the current admin screen is using the block editor.
	 * Falls back to false on older WordPress versions that lack is_block_editor().
	 *
	 * @return bool
	 */
	private function is_block_editor() {
		$screen = get_current_screen();
		return $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor();
	}

	// -------------------------------------------------------------------------
	// Cached API helpers
	// -------------------------------------------------------------------------

	/**
	 * Returns categories with a 10-minute transient cache.
	 * Caching lives in OcmApi so the Gutenberg config endpoint shares it.
	 *
	 * @return array
	 */
	private function get_cached_categories() {
		return ( new OcmApi() )->get_categories_cached();
	}

	/**
	 * Returns segments with a 10-minute transient cache.
	 *
	 * @return array
	 */
	private function get_cached_segments() {
		return ( new OcmApi() )->get_segments_cached();
	}
}
