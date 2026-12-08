<?php
/**
 * First-run setup flow. Three steps, one screen — the stepper is client-side so
 * a mistyped key never costs a page load.
 *
 * @package Cookie_Consent_Hub
 */

defined( 'ABSPATH' ) || exit;

$cchub_connected = (bool) get_option( 'cchub_connected', false );
$cchub_subtitle  = __( 'Setup', 'cookie-consent-hub' );
?>
<div class="wrap cchub-wrap cchub-setup">

	<?php require CCHUB_PLUGIN_DIR . 'admin/views/brand-header.php'; ?>

	<ol class="cchub-steps" id="cchub-steps">
		<li class="cchub-step-pip is-current" data-step="1">
			<span class="cchub-pip"></span>
			<span class="cchub-pip-label"><?php esc_html_e( 'Connect', 'cookie-consent-hub' ); ?></span>
		</li>
		<li class="cchub-step-pip" data-step="2">
			<span class="cchub-pip"></span>
			<span class="cchub-pip-label"><?php esc_html_e( 'Configure', 'cookie-consent-hub' ); ?></span>
		</li>
		<li class="cchub-step-pip" data-step="3">
			<span class="cchub-pip"></span>
			<span class="cchub-pip-label"><?php esc_html_e( 'Verify', 'cookie-consent-hub' ); ?></span>
		</li>
	</ol>

	<!-- ================= STEP 1 — CONNECT ================= -->
	<section class="cchub-panel cchub-step" data-step="1">
		<h2 class="cchub-panel-title"><?php esc_html_e( 'Connect your account', 'cookie-consent-hub' ); ?></h2>
		<p class="cchub-lead">
			<?php esc_html_e( 'Cookie Consent Hub runs your banner from your account, so the plugin needs an API key before it can show anything.', 'cookie-consent-hub' ); ?>
		</p>

		<ol class="cchub-hint-list">
			<li>
				<?php
				printf(
					/* translators: %s: link to the dashboard */
					esc_html__( 'Open %s and choose the site you are setting up.', 'cookie-consent-hub' ),
					'<a href="' . esc_url( CCHUB_API_KEYS_URL ) . '" target="_blank" rel="noopener noreferrer">'
						. esc_html__( 'your CookieConsentHub dashboard', 'cookie-consent-hub' )
						. '</a>'
				);
				?>
			</li>
			<li><?php esc_html_e( 'Go to Integrations, then create an API key.', 'cookie-consent-hub' ); ?></li>
			<li><?php esc_html_e( 'Copy the key and paste it below. It starts with cch_live_.', 'cookie-consent-hub' ); ?></li>
		</ol>

		<div class="cchub-field">
			<label class="cchub-label" for="cchub-key"><?php esc_html_e( 'API key', 'cookie-consent-hub' ); ?></label>
			<div class="cchub-field-row">
				<input
					type="text"
					id="cchub-key"
					class="cchub-input"
					placeholder="cch_live_…"
					autocomplete="off"
					spellcheck="false"
					aria-describedby="cchub-key-msg"
				/>
				<button type="button" class="button button-primary cchub-btn" id="cchub-connect">
					<?php esc_html_e( 'Connect', 'cookie-consent-hub' ); ?>
				</button>
			</div>
			<p class="cchub-msg" id="cchub-key-msg" role="status"></p>
		</div>

		<p class="cchub-footnote">
			<?php esc_html_e( 'The key is stored on your site and sent only to CookieConsentHub. No visitor data passes through this step.', 'cookie-consent-hub' ); ?>
		</p>
	</section>

	<!-- ================= STEP 2 — CONFIGURE ================= -->
	<section class="cchub-panel cchub-step" data-step="2" hidden>
		<h2 class="cchub-panel-title"><?php esc_html_e( 'Choose how the banner behaves', 'cookie-consent-hub' ); ?></h2>
		<p class="cchub-lead">
			<?php esc_html_e( 'These three matter most. Everything else — wording, colours, categories — lives in your dashboard.', 'cookie-consent-hub' ); ?>
		</p>

		<div class="cchub-field">
			<label class="cchub-label" for="cchub-region"><?php esc_html_e( 'Who sees the banner', 'cookie-consent-hub' ); ?></label>
			<select id="cchub-region" class="cchub-select">
				<option value="global"><?php esc_html_e( 'Everyone (recommended)', 'cookie-consent-hub' ); ?></option>
				<option value="eu"><?php esc_html_e( 'EU visitors only', 'cookie-consent-hub' ); ?></option>
				<option value="eea_uk"><?php esc_html_e( 'EEA + UK visitors only', 'cookie-consent-hub' ); ?></option>
				<option value="us"><?php esc_html_e( 'US visitors only', 'cookie-consent-hub' ); ?></option>
				<option value="brazil"><?php esc_html_e( 'Brazil only (LGPD)', 'cookie-consent-hub' ); ?></option>
			</select>
			<p class="cchub-help">
				<?php esc_html_e( 'Restricting by region means visitors elsewhere never get asked — and never get gated. Showing it to everyone is the safest default.', 'cookie-consent-hub' ); ?>
			</p>
		</div>

		<div class="cchub-field">
			<label class="cchub-label" for="cchub-side"><?php esc_html_e( 'Where it sits', 'cookie-consent-hub' ); ?></label>
			<select id="cchub-side" class="cchub-select">
				<option value="bottom-right"><?php esc_html_e( 'Bottom right', 'cookie-consent-hub' ); ?></option>
				<option value="bottom-left"><?php esc_html_e( 'Bottom left', 'cookie-consent-hub' ); ?></option>
				<option value="bottom-center"><?php esc_html_e( 'Bottom centre', 'cookie-consent-hub' ); ?></option>
				<option value="top-right"><?php esc_html_e( 'Top right', 'cookie-consent-hub' ); ?></option>
				<option value="top-left"><?php esc_html_e( 'Top left', 'cookie-consent-hub' ); ?></option>
				<option value="top-center"><?php esc_html_e( 'Top centre', 'cookie-consent-hub' ); ?></option>
			</select>
		</div>

		<div class="cchub-field cchub-switch-row">
			<label class="cchub-toggle">
				<input type="checkbox" id="cchub-blocking" checked />
				<span class="cchub-toggle-slider"></span>
			</label>
			<div>
				<span class="cchub-label cchub-label-inline"><?php esc_html_e( 'Block trackers before consent', 'cookie-consent-hub' ); ?></span>
				<p class="cchub-help">
					<?php esc_html_e( 'Rewrites known analytics and advertising tags server-side so they cannot run until a visitor agrees. Leave this on unless a tag you rely on stops working.', 'cookie-consent-hub' ); ?>
				</p>
			</div>
		</div>

		<p class="cchub-msg" id="cchub-config-msg" role="status"></p>

		<div class="cchub-actions">
			<button type="button" class="button button-primary cchub-btn" id="cchub-save-config">
				<?php esc_html_e( 'Save and continue', 'cookie-consent-hub' ); ?>
			</button>
		</div>
	</section>

	<!-- ================= STEP 3 — VERIFY ================= -->
	<section class="cchub-panel cchub-step" data-step="3" hidden>
		<h2 class="cchub-panel-title"><?php esc_html_e( 'Check it is live', 'cookie-consent-hub' ); ?></h2>
		<p class="cchub-lead">
			<?php esc_html_e( 'We will load your home page the way a visitor would and look for the consent script.', 'cookie-consent-hub' ); ?>
		</p>

		<div class="cchub-result" id="cchub-verify-result" role="status" aria-live="polite">
			<span class="cchub-spinner"></span>
			<span class="cchub-result-text"><?php esc_html_e( 'Checking your site…', 'cookie-consent-hub' ); ?></span>
		</div>

		<ul class="cchub-result-detail" id="cchub-verify-detail" hidden></ul>

		<div class="cchub-actions">
			<button type="button" class="button cchub-btn" id="cchub-recheck">
				<?php esc_html_e( 'Check again', 'cookie-consent-hub' ); ?>
			</button>
			<a href="<?php echo esc_url( admin_url( 'options-general.php?page=cookie-consent-hub' ) ); ?>" class="button button-primary cchub-btn" id="cchub-done">
				<?php esc_html_e( 'Go to settings', 'cookie-consent-hub' ); ?>
			</a>
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="button cchub-btn" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'View site', 'cookie-consent-hub' ); ?>
			</a>
		</div>
	</section>

	<p class="cchub-skip">
		<a href="<?php echo esc_url( admin_url( 'options-general.php?page=cookie-consent-hub' ) ); ?>">
			<?php esc_html_e( 'Skip setup and go to settings', 'cookie-consent-hub' ); ?>
		</a>
	</p>

	<script type="text/template" id="cchub-bootstrap" data-connected="<?php echo $cchub_connected ? '1' : '0'; ?>"></script>
</div>
