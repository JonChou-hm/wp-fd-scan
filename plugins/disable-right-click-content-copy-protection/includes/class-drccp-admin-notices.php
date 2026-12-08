<?php
/**
 * Admin Review Notice for Disable Right Click & Content Copy Protection
 *
 * Displays a review request notice after 8 days of use.
 *
 * @package Disable_Right_Click_Content_Copy_Protection
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * DRCCP_Admin_Notices class
 */
class DRCCP_Admin_Notices {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_notices', array( $this, 'display_review_notice' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'wp_ajax_drccp_dismiss_review_notice', array( $this, 'dismiss_review_notice' ) );
	}

	/**
	 * Register scripts and styles for the notice.
	 */
	public function enqueue_scripts() {
		wp_register_script(
			'drccp-admin-notices',
			DRCCP_PLUGIN_URL . 'assets/js/admin-notices.js',
			array( 'jquery' ),
			DRCCP_VERSION,
			true
		);

		wp_localize_script(
			'drccp-admin-notices',
			'drccpAdminNoticesData',
			array(
				'nonce'   => wp_create_nonce( 'drccp-dismiss-notice-nonce' ),
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
			)
		);
	}

	/**
	 * Display the review request notice after 8 days.
	 */
	public function display_review_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Skip on our own settings page.
		$screen = get_current_screen();
		if ( $screen && 'settings_page_drccp-settings' === $screen->id ) {
			return;
		}

		if ( get_option( 'drccp_review_notice_dismissed', false ) ) {
			return;
		}

		$activation_date = get_option( 'drccp_activation_date', false );
		if ( false === $activation_date || ( time() - $activation_date ) < ( 8 * DAY_IN_SECONDS ) ) {
			return;
		}

		wp_enqueue_style(
			'drccp-admin-notices',
			DRCCP_PLUGIN_URL . 'assets/css/admin-notices.css',
			array(),
			DRCCP_VERSION
		);
		wp_enqueue_script( 'drccp-admin-notices' );

		$review_url  = 'https://wordpress.org/support/plugin/disable-right-click-content-copy-protection/reviews/#new-post';
		$support_url = 'https://wordpress.org/support/plugin/disable-right-click-content-copy-protection/#new-topic-0';
		?>
		<div class="drccp-review-notice" id="drccp-review-notice" role="alert">

			<div class="drccp-review-notice__icon" aria-hidden="true">
				<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
					<rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
					<line x1="8" y1="21" x2="16" y2="21"></line>
					<line x1="12" y1="17" x2="12" y2="21"></line>
				</svg>
				<div class="drccp-review-notice__stars" aria-label="<?php esc_attr_e( '5 stars', 'disable-right-click-content-copy-protection' ); ?>">
					<?php for ( $i = 0; $i < 5; $i++ ) : ?>
						<svg viewBox="0 0 24 24" fill="currentColor" width="14" height="14" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
					<?php endfor; ?>
				</div>
			</div>

			<div class="drccp-review-notice__content">

				<!-- Initial state -->
				<div class="drccp-notice-state drccp-state--initial">
					<p class="drccp-review-notice__title">
						<?php esc_html_e( 'Enjoying Disable Right Click & Content Copy Protection?', 'disable-right-click-content-copy-protection' ); ?>
					</p>
					<p class="drccp-review-notice__text">
						<?php esc_html_e( "You've been using the plugin for over a week — we'd love to hear how it's going for you!", 'disable-right-click-content-copy-protection' ); ?>
					</p>
					<div class="drccp-review-notice__actions">
						<button type="button" class="drccp-btn drccp-btn--primary drccp-js-happy">
							<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><line x1="9" y1="9" x2="9.01" y2="9"/><line x1="15" y1="9" x2="15.01" y2="9"/></svg>
							<?php esc_html_e( "Yes, I'm happy!", 'disable-right-click-content-copy-protection' ); ?>
						</button>
						<button type="button" class="drccp-btn drccp-btn--outline drccp-js-unhappy">
							<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
							<?php esc_html_e( 'Not really', 'disable-right-click-content-copy-protection' ); ?>
						</button>
					</div>
				</div>

				<!-- Review state -->
				<div class="drccp-notice-state drccp-state--review" style="display:none;">
					<p class="drccp-review-notice__title">
						<?php esc_html_e( 'Wonderful! Would you mind leaving a quick review?', 'disable-right-click-content-copy-protection' ); ?>
					</p>
					<p class="drccp-review-notice__text">
						<?php esc_html_e( 'A 5-star review on WordPress.org means a lot to us and helps the plugin reach more people.', 'disable-right-click-content-copy-protection' ); ?>
					</p>
					<div class="drccp-review-notice__actions">
						<a
							href="<?php echo esc_url( $review_url ); ?>"
							target="_blank"
							rel="noopener noreferrer"
							class="drccp-btn drccp-btn--primary drccp-js-dismiss"
							data-reason="leave_review_clicked"
						>
							<svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
							<?php esc_html_e( "Sure, I'd love to!", 'disable-right-click-content-copy-protection' ); ?>
						</a>
						<button type="button" class="drccp-btn drccp-btn--ghost drccp-js-dismiss" data-reason="already_reviewed">
							<?php esc_html_e( 'I already did', 'disable-right-click-content-copy-protection' ); ?>
						</button>
					</div>
				</div>

				<!-- Support state -->
				<div class="drccp-notice-state drccp-state--support" style="display:none;">
					<p class="drccp-review-notice__title">
						<?php esc_html_e( "We're here to help!", 'disable-right-click-content-copy-protection' ); ?>
					</p>
					<p class="drccp-review-notice__text">
						<?php esc_html_e( 'Open a support ticket on WordPress.org and our team will get back to you as quickly as possible.', 'disable-right-click-content-copy-protection' ); ?>
					</p>
					<div class="drccp-review-notice__actions">
						<a
							href="<?php echo esc_url( $support_url ); ?>"
							target="_blank"
							rel="noopener noreferrer"
							class="drccp-btn drccp-btn--primary drccp-js-dismiss"
							data-reason="needs_help_clicked"
						>
							<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
							<?php esc_html_e( 'Open a Support Ticket', 'disable-right-click-content-copy-protection' ); ?>
						</a>
						<button type="button" class="drccp-btn drccp-btn--ghost drccp-js-dismiss" data-reason="needs_help_dismissed">
							<?php esc_html_e( 'No thanks', 'disable-right-click-content-copy-protection' ); ?>
						</button>
					</div>
				</div>

			</div>

			<button
				type="button"
				class="drccp-review-notice__close drccp-js-dismiss-icon"
				aria-label="<?php esc_attr_e( 'Dismiss this notice', 'disable-right-click-content-copy-protection' ); ?>"
			>
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
			</button>

		</div>
		<?php
	}

	/**
	 * AJAX handler to permanently dismiss the review notice.
	 */
	public function dismiss_review_notice() {
		check_ajax_referer( 'drccp-dismiss-notice-nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ) );
		}

		update_option( 'drccp_review_notice_dismissed', true );

		if ( isset( $_POST['dismiss_reason'] ) ) {
			$dismiss_reason = sanitize_text_field( wp_unslash( $_POST['dismiss_reason'] ) );
			if ( in_array( $dismiss_reason, array( 'already_reviewed', 'leave_review_clicked' ), true ) ) {
				update_option( 'drccp_user_already_reviewed', true );
			} elseif ( in_array( $dismiss_reason, array( 'needs_help_dismissed', 'needs_help_clicked' ), true ) ) {
				update_option( 'drccp_user_needs_help', true );
			}
		}

		wp_send_json_success();
	}
}
