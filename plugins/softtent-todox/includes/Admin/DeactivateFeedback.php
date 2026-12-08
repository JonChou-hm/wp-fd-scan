<?php

namespace SoftTent\TodoX\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin deactivation feedback modal.
 *
 * Shows a feedback modal when the user deactivates the plugin
 * from the plugins list and emails the response to contact@softtent.com.
 *
 * @since 0.1.0
 */
class DeactivateFeedback {

	/**
	 * Plugin basename used to target its row on plugins.php.
	 *
	 * @var string
	 */
	private string $plugin_basename;

	public function __construct() {
		$this->plugin_basename = plugin_basename( \ST_TODOX_FILE );

		add_action( 'admin_footer-plugins.php', [ $this, 'render_modal' ] );
		add_action( 'wp_ajax_todox_deactivate_feedback', [ $this, 'handle_feedback' ] );
	}

	/**
	 * Render the deactivation feedback modal markup and assets.
	 *
	 * @since 0.1.0
	 */
	public function render_modal(): void {
		$nonce   = wp_create_nonce( 'todox_deactivate_feedback' );
		$reasons = $this->get_reasons();
		?>
		<div id="todox-deactivate-modal" style="display:none;">
			<div class="todox-deactivate-overlay"></div>
			<div class="todox-deactivate-dialog">
				<button type="button" id="todox-deactivate-close" class="todox-deactivate-close" aria-label="<?php esc_attr_e( 'Close', 'softtent-todox' ); ?>">
					<svg width="20" height="20" viewBox="0 0 20 20" fill="none"><path d="M15 5L5 15M5 5l10 10" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
				</button>

				<div class="todox-deactivate-header">
					<h3><?php esc_html_e( 'Quick Feedback', 'softtent-todox' ); ?></h3>
					<p><?php esc_html_e( 'We\'d love to know why you\'re deactivating so we can improve TodoX.', 'softtent-todox' ); ?></p>
				</div>

				<form id="todox-deactivate-form">
					<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>">

					<div class="todox-deactivate-reasons">
						<?php foreach ( $reasons as $key => $label ) : ?>
							<label class="todox-deactivate-reason" data-reason="<?php echo esc_attr( $key ); ?>">
								<span class="todox-radio-custom"></span>
								<input type="radio" name="reason" value="<?php echo esc_attr( $key ); ?>">
								<span class="todox-reason-text"><?php echo esc_html( $label ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>

					<div id="todox-deactivate-details-wrap" class="todox-deactivate-details-wrap">
						<textarea
							id="todox-deactivate-details"
							name="details"
							rows="3"
							placeholder="<?php esc_attr_e( 'Share any additional details or suggestions…', 'softtent-todox' ); ?>"
						></textarea>
					</div>

				</form>

				<div class="todox-deactivate-actions">
					<button type="button" id="todox-deactivate-skip" class="todox-btn-skip">
						<?php esc_html_e( 'Skip & Deactivate', 'softtent-todox' ); ?>
					</button>
					<button type="button" id="todox-deactivate-submit" class="todox-btn-submit" disabled>
						<span class="todox-btn-text"><?php esc_html_e( 'Submit & Deactivate', 'softtent-todox' ); ?></span>
						<svg class="todox-btn-spinner" width="16" height="16" viewBox="0 0 16 16" fill="none" style="display:none;"><circle cx="8" cy="8" r="6" stroke="currentColor" stroke-width="2" stroke-dasharray="30" stroke-linecap="round"><animateTransform attributeName="transform" type="rotate" from="0 8 8" to="360 8 8" dur=".8s" repeatCount="indefinite"/></circle></svg>
					</button>
				</div>
			</div>
		</div>

		<style>
			#todox-deactivate-modal *,
			#todox-deactivate-modal *::before,
			#todox-deactivate-modal *::after {
				box-sizing: border-box;
			}

			.todox-deactivate-overlay {
				position: fixed;
				inset: 0;
				background: rgba(15, 23, 42, .45);
				backdrop-filter: blur(4px);
				z-index: 100000;
				opacity: 0;
				transition: opacity .2s ease;
			}
			#todox-deactivate-modal.is-visible .todox-deactivate-overlay {
				opacity: 1;
			}

			.todox-deactivate-dialog {
				position: fixed;
				top: 50%;
				left: 50%;
				transform: translate(-50%, -50%) scale(.96);
				background: #fff;
				padding: 0;
				border-radius: 16px;
				width: 500px;
				max-width: 92vw;
				max-height: 88vh;
				display: flex;
				flex-direction: column;
				z-index: 100001;
				box-shadow:
					0 0 0 1px rgba(0, 0, 0, .04),
					0 8px 40px rgba(15, 23, 42, .18),
					0 2px 8px rgba(15, 23, 42, .08);
				opacity: 0;
				transition: opacity .25s ease, transform .25s ease;
			}
			#todox-deactivate-modal.is-visible .todox-deactivate-dialog {
				opacity: 1;
				transform: translate(-50%, -50%) scale(1);
			}

			.todox-deactivate-close {
				position: absolute;
				top: 16px;
				right: 16px;
				background: none;
				border: none;
				color: #94a3b8;
				cursor: pointer;
				padding: 4px;
				border-radius: 6px;
				line-height: 0;
				transition: color .15s, background .15s;
				z-index: 1;
			}
			.todox-deactivate-close:hover {
				color: #334155;
				background: #f1f5f9;
			}

			.todox-deactivate-header {
				padding: 24px 32px 0;
				text-align: center;
				flex-shrink: 0;
			}
			.todox-deactivate-dialog h3 {
				margin: 0 0 6px;
				font-size: 18px;
				font-weight: 600;
				color: #1e293b;
				line-height: 1.3;
			}
			.todox-deactivate-dialog p {
				margin: 0;
				font-size: 13.5px;
				color: #64748b;
				line-height: 1.5;
			}

			#todox-deactivate-form {
				padding: 16px 32px;
				overflow-y: auto;
				flex: 1 1 auto;
				min-height: 0;
			}

			.todox-deactivate-reasons {
				display: flex;
				flex-direction: column;
				gap: 6px;
			}
			.todox-deactivate-reason {
				display: flex;
				align-items: center;
				gap: 10px;
				padding: 10px 14px;
				border: 1.5px solid #e2e8f0;
				border-radius: 10px;
				cursor: pointer;
				transition: border-color .15s, background .15s, box-shadow .15s;
				position: relative;
			}
			.todox-deactivate-reason:hover {
				border-color: #c7d2fe;
				background: #f8faff;
			}
			.todox-deactivate-reason.is-selected {
				border-color: #6366f1;
				background: #eef2ff;
				box-shadow: 0 0 0 3px rgba(99, 102, 241, .1);
			}
			.todox-deactivate-reason input[type="radio"] {
				position: absolute;
				opacity: 0;
				width: 0;
				height: 0;
			}
			.todox-radio-custom {
				flex-shrink: 0;
				width: 18px;
				height: 18px;
				border: 2px solid #cbd5e1;
				border-radius: 50%;
				transition: border-color .15s, background .15s;
				position: relative;
			}
			.todox-radio-custom::after {
				content: '';
				position: absolute;
				top: 50%;
				left: 50%;
				width: 8px;
				height: 8px;
				background: #6366f1;
				border-radius: 50%;
				transform: translate(-50%, -50%) scale(0);
				transition: transform .15s ease;
			}
			.todox-deactivate-reason.is-selected .todox-radio-custom {
				border-color: #6366f1;
			}
			.todox-deactivate-reason.is-selected .todox-radio-custom::after {
				transform: translate(-50%, -50%) scale(1);
			}
			.todox-reason-text {
				font-size: 13.5px;
				color: #334155;
				line-height: 1.4;
			}

			.todox-deactivate-details-wrap {
				max-height: 0;
				overflow: hidden;
				opacity: 0;
				transition: max-height .3s ease, opacity .2s ease, margin .3s ease;
				margin-top: 0;
			}
			.todox-deactivate-details-wrap.is-visible {
				max-height: 120px;
				opacity: 1;
				margin-top: 14px;
			}
			#todox-deactivate-details {
				width: 100%;
				border: 1.5px solid #e2e8f0;
				border-radius: 10px;
				padding: 10px 14px;
				font-size: 13.5px;
				font-family: inherit;
				color: #334155;
				resize: vertical;
				transition: border-color .15s, box-shadow .15s;
				outline: none;
			}
			#todox-deactivate-details:focus {
				border-color: #6366f1;
				box-shadow: 0 0 0 3px rgba(99, 102, 241, .1);
			}
			#todox-deactivate-details::placeholder {
				color: #94a3b8;
			}

			.todox-deactivate-actions {
				padding: 16px 32px;
				border-top: 1px solid #f1f5f9;
				background: #fff;
				border-radius: 0 0 16px 16px;
				display: flex;
				gap: 10px;
				justify-content: flex-end;
				flex-shrink: 0;
			}
			.todox-btn-skip {
				padding: 9px 18px;
				font-size: 13px;
				font-weight: 500;
				color: #64748b;
				background: none;
				border: 1.5px solid #e2e8f0;
				border-radius: 8px;
				cursor: pointer;
				transition: color .15s, border-color .15s, background .15s;
			}
			.todox-btn-skip:hover {
				color: #334155;
				border-color: #cbd5e1;
				background: #f8fafc;
			}
			.todox-btn-submit {
				display: inline-flex;
				align-items: center;
				gap: 6px;
				padding: 9px 20px;
				font-size: 13px;
				font-weight: 500;
				color: #fff;
				background: #6366f1;
				border: none;
				border-radius: 8px;
				cursor: pointer;
				transition: background .15s, opacity .15s, transform .1s;
			}
			.todox-btn-submit:hover:not(:disabled) {
				background: #4f46e5;
			}
			.todox-btn-submit:active:not(:disabled) {
				transform: scale(.98);
			}
			.todox-btn-submit:disabled {
				opacity: .45;
				cursor: not-allowed;
			}
			.todox-btn-submit.is-loading {
				pointer-events: none;
			}
			.todox-btn-spinner {
				color: #fff;
			}
		</style>

		<script>
		(function () {
			var pluginSlug   = <?php echo wp_json_encode( $this->plugin_basename ); ?>;
			var modal        = document.getElementById('todox-deactivate-modal');
			var form         = document.getElementById('todox-deactivate-form');
			var submitBtn    = document.getElementById('todox-deactivate-submit');
			var skipBtn      = document.getElementById('todox-deactivate-skip');
			var closeBtn     = document.getElementById('todox-deactivate-close');
			var detailsWrap  = document.getElementById('todox-deactivate-details-wrap');
			var detailsField = document.getElementById('todox-deactivate-details');
			var reasons      = form.querySelectorAll('.todox-deactivate-reason');
			var deactivateUrl = '';

			// Intercept the deactivate link click.
			var row = document.querySelector('tr[data-plugin="' + pluginSlug + '"]');
			if (!row) return;

			var deactivateLink = row.querySelector('.deactivate a');
			if (!deactivateLink) return;

			function openModal() {
				modal.style.display = 'block';
				// Trigger reflow then add class for CSS transition.
				modal.offsetHeight;
				modal.classList.add('is-visible');
			}

			function closeModal() {
				modal.classList.remove('is-visible');
				setTimeout(function () {
					modal.style.display = 'none';
					resetForm();
				}, 250);
			}

			function resetForm() {
				form.reset();
				reasons.forEach(function (r) { r.classList.remove('is-selected'); });
				detailsWrap.classList.remove('is-visible');
				submitBtn.disabled = true;
				submitBtn.classList.remove('is-loading');
				submitBtn.querySelector('.todox-btn-text').style.display = '';
				submitBtn.querySelector('.todox-btn-spinner').style.display = 'none';
			}

			deactivateLink.addEventListener('click', function (e) {
				e.preventDefault();
				deactivateUrl = this.href;
				openModal();
			});

			// Custom radio selection.
			reasons.forEach(function (label) {
				label.addEventListener('click', function () {
					reasons.forEach(function (r) { r.classList.remove('is-selected'); });
					label.classList.add('is-selected');
					label.querySelector('input[type="radio"]').checked = true;
					submitBtn.disabled = false;
					detailsWrap.classList.add('is-visible');
				});
			});

			// Close handlers.
			closeBtn.addEventListener('click', closeModal);
			modal.querySelector('.todox-deactivate-overlay').addEventListener('click', closeModal);
			document.addEventListener('keydown', function (e) {
				if (e.key === 'Escape' && modal.style.display === 'block') {
					closeModal();
				}
			});

			// Skip — deactivate without feedback.
			skipBtn.addEventListener('click', function () {
				window.location.href = deactivateUrl;
			});

			// Submit feedback then deactivate.
			submitBtn.addEventListener('click', function () {
				submitBtn.disabled = true;
				submitBtn.classList.add('is-loading');
				submitBtn.querySelector('.todox-btn-text').textContent = '<?php echo esc_js( __( 'Submitting…', 'softtent-todox' ) ); ?>';
				submitBtn.querySelector('.todox-btn-spinner').style.display = '';

				var reason  = form.querySelector('input[name="reason"]:checked');
				var details = detailsField.value;

				var data = new FormData();
				data.append('action', 'todox_deactivate_feedback');
				data.append('nonce', form.querySelector('input[name="nonce"]').value);
				data.append('reason', reason ? reason.value : '');
				data.append('details', details);

				fetch(ajaxurl, { method: 'POST', body: data })
					.finally(function () {
						window.location.href = deactivateUrl;
					});
			});
		})();
		</script>
		<?php
	}

	/**
	 * Handle the AJAX feedback submission and send email.
	 *
	 * @since 0.1.0
	 */
	public function handle_feedback(): void {
		check_ajax_referer( 'todox_deactivate_feedback', 'nonce' );

		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_send_json_error( 'Unauthorized', 403 );
		}

		$reason_key = isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reason'] ) ) : '';
		$details    = isset( $_POST['details'] ) ? sanitize_textarea_field( wp_unslash( $_POST['details'] ) ) : '';
		$reasons    = $this->get_reasons();
		$reason     = isset( $reasons[ $reason_key ] ) ? $reasons[ $reason_key ] : $reason_key;

		$site_url = home_url();
		$subject  = sprintf( 'TodoX Deactivation Feedback — %s', wp_parse_url( $site_url, PHP_URL_HOST ) );

		$body = "Reason: {$reason}\n\n";
		if ( $details ) {
			$body .= "Details: {$details}\n\n";
		}
		$body .= "Site: {$site_url}\n";
		$body .= 'WordPress: ' . get_bloginfo( 'version' ) . "\n";
		$body .= 'TodoX: ' . \ST_TODOX_VERSION . "\n";
		$body .= 'PHP: ' . phpversion() . "\n";

		wp_mail( 'contact@softtent.com', $subject, $body );

		wp_send_json_success();
	}

	/**
	 * Deactivation reason options.
	 *
	 * @since 0.1.0
	 *
	 * @return array<string, string>
	 */
	private function get_reasons(): array {
		return [
			'no_longer_needed'    => esc_html__( 'I no longer need the plugin', 'softtent-todox' ),
			'found_better'        => esc_html__( 'I found a better plugin', 'softtent-todox' ),
			'not_working'         => esc_html__( 'The plugin is not working', 'softtent-todox' ),
			'temporary'           => esc_html__( 'It\'s a temporary deactivation', 'softtent-todox' ),
			'missing_feature'     => esc_html__( 'Missing a specific feature', 'softtent-todox' ),
			'compatibility_issue' => esc_html__( 'Compatibility issue', 'softtent-todox' ),
			'other'               => esc_html__( 'Other', 'softtent-todox' ),
		];
	}
}
