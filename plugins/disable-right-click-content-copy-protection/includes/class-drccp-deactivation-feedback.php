<?php
/**
 * Deactivation Feedback Handler for Disable Right Click & Content Copy Protection
 *
 * Shows a modal on the Plugins page when the user clicks Deactivate,
 * collects optional feedback, and sends it to Netlify before redirecting.
 *
 * @package Disable_Right_Click_Content_Copy_Protection
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * DRCCP_Deactivation_Feedback class
 */
class DRCCP_Deactivation_Feedback {

	/**
	 * Plugin URL.
	 *
	 * @var string
	 */
	private $plugin_url;

	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Constructor.
	 *
	 * @param string $plugin_url Plugin URL.
	 * @param string $version    Plugin version.
	 */
	public function __construct( $plugin_url, $version ) {
		$this->plugin_url = $plugin_url;
		$this->version    = $version;

		$this->init();
	}

	/**
	 * Initialize hooks.
	 */
	public function init() {
		if ( ! is_admin() ) {
			return;
		}

		add_action(
			'current_screen',
			function () {
				if ( ! $this->is_plugins_screen() ) {
					return;
				}
				add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
			}
		);

		add_action( 'wp_ajax_drccp_deactivate_feedback', array( $this, 'ajax_handle_feedback' ) );
	}

	/**
	 * Check if we are on the Plugins screen.
	 *
	 * @return bool
	 */
	private function is_plugins_screen() {
		return in_array( get_current_screen()->id, array( 'plugins', 'plugins-network' ), true );
	}

	/**
	 * Enqueue scripts and styles, and print the modal HTML in the footer.
	 */
	public function enqueue_scripts() {
		add_action( 'admin_footer', array( $this, 'print_modal_html' ) );

		wp_register_script(
			'drccp-deactivation-feedback',
			$this->plugin_url . 'assets/js/deactivation-feedback.js',
			array( 'jquery' ),
			$this->version,
			true
		);

		wp_localize_script(
			'drccp-deactivation-feedback',
			'drccpDeactivationData',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'drccp_deactivate_feedback_nonce' ),
				'i18n'    => array(
					'select_reason' => esc_html__( 'Please select a reason before submitting.', 'disable-right-click-content-copy-protection' ),
					'provide_email' => esc_html__( 'Please enter a valid email address so we can reach you.', 'disable-right-click-content-copy-protection' ),
					'submitting'    => esc_html__( 'Submitting…', 'disable-right-click-content-copy-protection' ),
					'submit_btn'    => esc_html__( 'Submit & Deactivate', 'disable-right-click-content-copy-protection' ),
					'thank_you'     => esc_html__( 'Thank you!', 'disable-right-click-content-copy-protection' ),
					'error'         => esc_html__( 'Something went wrong. Please try again.', 'disable-right-click-content-copy-protection' ),
					'network_error' => esc_html__( 'Network error — please check your connection.', 'disable-right-click-content-copy-protection' ),
				),
			)
		);

		wp_enqueue_script( 'drccp-deactivation-feedback' );

		wp_register_style(
			'drccp-deactivation-feedback',
			$this->plugin_url . 'assets/css/deactivation-feedback.css',
			array(),
			$this->version
		);

		wp_enqueue_style( 'drccp-deactivation-feedback' );
	}

	/**
	 * Output the deactivation feedback modal HTML.
	 */
	public function print_modal_html() {
		$reasons = array(
			'no_longer_needed'       => array(
				'label'       => esc_html__( 'No longer needed', 'disable-right-click-content-copy-protection' ),
				'placeholder' => '',
				'icon'        => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>',
			),
			'found_better_plugin'    => array(
				'label'       => esc_html__( 'Found a better plugin', 'disable-right-click-content-copy-protection' ),
				'placeholder' => esc_attr__( 'Which plugin?', 'disable-right-click-content-copy-protection' ),
				'icon'        => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>',
			),
			'couldnt_get_to_work'    => array(
				'label'       => esc_html__( "Couldn't get it to work", 'disable-right-click-content-copy-protection' ),
				'placeholder' => esc_attr__( 'What went wrong?', 'disable-right-click-content-copy-protection' ),
				'icon'        => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14M4.93 4.93a10 10 0 0 0 0 14.14"/></svg>',
			),
			'temporary_deactivation' => array(
				'label'       => esc_html__( 'Temporary deactivation', 'disable-right-click-content-copy-protection' ),
				'placeholder' => '',
				'icon'        => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="10" y1="15" x2="10" y2="9"/><line x1="14" y1="15" x2="14" y2="9"/></svg>',
			),
			'missing_feature'        => array(
				'label'       => esc_html__( 'Missing a feature', 'disable-right-click-content-copy-protection' ),
				'placeholder' => esc_attr__( 'What feature would you like?', 'disable-right-click-content-copy-protection' ),
				'icon'        => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>',
			),
			'other'                  => array(
				'label'       => esc_html__( 'Other reason', 'disable-right-click-content-copy-protection' ),
				'placeholder' => esc_attr__( 'Tell us more…', 'disable-right-click-content-copy-protection' ),
				'icon'        => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>',
			),
		);
		?>
		<div id="drccp-deactivation-modal-overlay" class="drccp-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="drccp-modal-title">
			<div class="drccp-modal">

				<!-- Modal Header -->
				<div class="drccp-modal__header">
					<div class="drccp-modal__header-icon" aria-hidden="true">
						<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M8 14s1.5-2 4-2 4 2 4 2"/><line x1="9" y1="9" x2="9.01" y2="9"/><line x1="15" y1="9" x2="15.01" y2="9"/></svg>
					</div>
					<div>
						<h2 id="drccp-modal-title" class="drccp-modal__title">
							<?php esc_html_e( 'Before you go…', 'disable-right-click-content-copy-protection' ); ?>
						</h2>
						<p class="drccp-modal__subtitle">
							<?php esc_html_e( 'Quick feedback helps us improve. What is the reason for deactivating?', 'disable-right-click-content-copy-protection' ); ?>
						</p>
					</div>
					<button
						type="button"
						class="drccp-modal__close drccp-js-close"
						aria-label="<?php esc_attr_e( 'Close', 'disable-right-click-content-copy-protection' ); ?>"
					>&times;</button>
				</div>

				<!-- Modal Body -->
				<form id="drccp-deactivation-form" method="post" novalidate>

					<div class="drccp-modal__body">

						<!-- Reason Cards -->
						<div class="drccp-reason-grid" role="radiogroup" aria-label="<?php esc_attr_e( 'Deactivation reason', 'disable-right-click-content-copy-protection' ); ?>">
							<?php foreach ( $reasons as $key => $reason ) : ?>
								<label
									class="drccp-reason-card"
									for="drccp-reason-<?php echo esc_attr( $key ); ?>"
									title="<?php echo esc_attr( $reason['label'] ); ?>"
								>
									<input
										type="radio"
										id="drccp-reason-<?php echo esc_attr( $key ); ?>"
										name="reason_key"
										value="<?php echo esc_attr( $key ); ?>"
										class="drccp-reason-card__input"
									/>
									<span class="drccp-reason-card__icon" aria-hidden="true">
										<?php echo $reason['icon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									</span>
									<span class="drccp-reason-card__label"><?php echo esc_html( $reason['label'] ); ?></span>
								</label>
							<?php endforeach; ?>
						</div>

						<!-- Contextual Textareas -->
						<?php foreach ( $reasons as $key => $reason ) : ?>
							<?php if ( ! empty( $reason['placeholder'] ) ) : ?>
								<textarea
									class="drccp-reason-textarea"
									id="drccp-textarea-<?php echo esc_attr( $key ); ?>"
									name="reason_<?php echo esc_attr( $key ); ?>"
									placeholder="<?php echo esc_attr( $reason['placeholder'] ); ?>"
									rows="3"
									style="display:none;"
								></textarea>
							<?php endif; ?>
						<?php endforeach; ?>

						<!-- Contact Section -->
						<div class="drccp-contact-section">
							<label class="drccp-contact-toggle">
								<input
									type="checkbox"
									id="drccp-contact-consent"
									name="contact_consent"
									value="1"
									checked
								/>
								<span><?php esc_html_e( 'You may contact me to help resolve the issue', 'disable-right-click-content-copy-protection' ); ?></span>
							</label>
							<div id="drccp-email-wrapper" class="drccp-email-wrapper">
								<input
									type="email"
									name="contact_email"
									class="drccp-email-input"
									value="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>"
									placeholder="<?php esc_attr_e( 'Your email address', 'disable-right-click-content-copy-protection' ); ?>"
								/>
							</div>
						</div>

						<!-- Error Message -->
						<div class="drccp-form-error" id="drccp-form-error" role="alert"></div>

					</div>

					<!-- Modal Footer -->
					<div class="drccp-modal__footer">
						<button type="submit" class="drccp-modal__submit">
							<?php esc_html_e( 'Submit & Deactivate', 'disable-right-click-content-copy-protection' ); ?>
						</button>
						<a href="#" class="drccp-modal__skip drccp-js-skip">
							<?php esc_html_e( 'Skip & Deactivate', 'disable-right-click-content-copy-protection' ); ?>
						</a>
						<p class="drccp-modal__privacy">
							<?php
							printf(
								/* translators: %1$s: opening link tag, %2$s: closing link tag */
								esc_html__( 'Feedback is optional. %1$sPrivacy Policy%2$s', 'disable-right-click-content-copy-protection' ),
								'<a href="https://startling-malasada-45aa0d.netlify.app/privacy" target="_blank" rel="noopener noreferrer">',
								'</a>'
							);
							?>
						</p>
					</div>

				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * AJAX handler: validate, process, and store the feedback.
	 */
	public function ajax_handle_feedback() {
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';

		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'drccp_deactivate_feedback_nonce' ) ) {
			wp_send_json_error( esc_html__( 'Security check failed.', 'disable-right-click-content-copy-protection' ) );
			wp_die();
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( esc_html__( 'Insufficient permissions.', 'disable-right-click-content-copy-protection' ) );
			wp_die();
		}

		$reason_key = isset( $_POST['reason_key'] ) ? sanitize_text_field( wp_unslash( $_POST['reason_key'] ) ) : '';

		if ( empty( $reason_key ) ) {
			wp_send_json_error( esc_html__( 'Please select a reason.', 'disable-right-click-content-copy-protection' ) );
		}

		$wants_contact = isset( $_POST['contact_consent'] ) && '1' === $_POST['contact_consent'];
		$contact_email = isset( $_POST['contact_email'] ) ? sanitize_email( wp_unslash( $_POST['contact_email'] ) ) : '';

		if ( $wants_contact && ! is_email( $contact_email ) ) {
			wp_send_json_error( esc_html__( 'Please provide a valid email address.', 'disable-right-click-content-copy-protection' ) );
		}

		$reason_labels = array(
			'no_longer_needed'       => 'No longer needed',
			'found_better_plugin'    => 'Found a better plugin',
			'couldnt_get_to_work'    => "Couldn't get it to work",
			'temporary_deactivation' => 'Temporary deactivation',
			'missing_feature'        => 'Missing a feature',
			'other'                  => 'Other reason',
		);

		if ( ! array_key_exists( $reason_key, $reason_labels ) ) {
			wp_send_json_error( esc_html__( 'Invalid reason selected.', 'disable-right-click-content-copy-protection' ) );
		}

		$reason_label = $reason_labels[ $reason_key ];
		$reason_text  = isset( $_POST[ 'reason_' . $reason_key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ 'reason_' . $reason_key ] ) ) : '';

		$payload = array(
			'plugin_name'       => 'Disable Right Click & Content Copy Protection',
			'reason_key'        => $reason_key,
			'reason_label'      => $reason_label,
			'reason_text'       => $reason_text,
			'site_name'         => get_bloginfo( 'name' ) ?: 'Unknown',
			'site_url'          => get_site_url() ?: 'Unknown',
			'wp_version'        => get_bloginfo( 'version' ) ?: 'Unknown',
			'plugin_version'    => $this->version ?: 'Unknown',
			'contact_requested' => ( $wants_contact && $contact_email ) ? 'Yes' : 'No',
			'contact_email'     => $contact_email,
		);

		wp_remote_post(
			'https://startling-malasada-45aa0d.netlify.app/.netlify/functions/feedback',
			array(
				'headers' => array(
					'Content-Type'   => 'application/json',
					'X-Relay-Secret' => DRCCP_RELAY_SECRET,
				),
				'body'    => wp_json_encode( $payload ),
				'timeout' => 15,
			)
		);

		wp_send_json_success( esc_html__( 'Thank you for your feedback!', 'disable-right-click-content-copy-protection' ) );

		wp_die();
	}
}
