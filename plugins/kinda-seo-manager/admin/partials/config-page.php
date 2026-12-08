<?php
/**
 * Configuration Page: API connection tokens and Onboarding Guide.
 * Styling lives in assets/css/admin.css (SEOkinda brand theme).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$options   = get_option( 'kinda_seo_config_settings', array() );
$api_token = isset( $options['token'] ) && ! empty( trim( $options['token'] ) ) ? trim( $options['token'] ) : '';
$api_url   = isset( $options['api_url'] ) && ! empty( trim( $options['api_url'] ) ) ? trim( $options['api_url'] ) : 'https://api.seokinda.com/api';
$is_active = ! empty( $api_token );

$ks_toast_message = '';
$ks_toast_type    = 'info';
if ( isset( $_GET['settings-updated'] ) && 'true' === $_GET['settings-updated'] ) {
	$ks_toast_message = esc_html__( 'Configuration settings saved successfully!', 'kinda-seo-manager' );
	$ks_toast_type    = 'success';
}
?>
<div class="wrap ks-page ks-config kinda-seo-config-wrap">

	<!-- Floating Toast Notification Container -->
	<div id="kinda-seo-toast-container" class="ks-toast-container" aria-live="polite" <?php if ( ! empty( $ks_toast_message ) ) : ?>data-init-msg="<?php echo esc_attr( $ks_toast_message ); ?>" data-init-type="<?php echo esc_attr( $ks_toast_type ); ?>"<?php endif; ?>></div>

	<!-- Header Banner -->
	<div class="ks-hero">
		<div class="ks-hero__gear">
			<span class="dashicons dashicons-admin-generic"></span>
		</div>
		<div class="ks-hero__row">
			<div>
				<div class="ks-pill ks-pill--brand">
					<span class="dashicons dashicons-rest-api"></span>
					<?php esc_html_e( 'API & AI Engine Integration', 'kinda-seo-manager' ); ?>
				</div>
				<h1 class="ks-hero__title"><?php esc_html_e( 'Kinda SEO Manager - Configuration', 'kinda-seo-manager' ); ?></h1>
				<p class="ks-hero__desc"><?php esc_html_e( 'Connect your website to the SEO AI Engine to automate meta titles, descriptions, schema markups, image alt tags, and keyword analysis.', 'kinda-seo-manager' ); ?></p>
			</div>
			<div>
				<a href="https://seokinda.com/" target="_blank" rel="noopener noreferrer" class="ks-btn ks-btn--primary">
					<span><?php esc_html_e( 'Open SEO Kinda Dashboard', 'kinda-seo-manager' ); ?></span>
					<span class="dashicons dashicons-external"></span>
				</a>
			</div>
		</div>
	</div>

	<!-- Step by Step Guide Card -->
	<div class="ks-card ks-card--pad">
		<div class="ks-card__head">
			<div>
				<h2 class="ks-card__title"><?php esc_html_e( 'How to Get Your API Token & Sync Your Website', 'kinda-seo-manager' ); ?></h2>
				<p class="ks-card__sub"><?php esc_html_e( 'Follow these 4 simple steps to generate your authentication key and activate AI optimizations.', 'kinda-seo-manager' ); ?></p>
			</div>
		</div>

		<!-- 4 Steps Grid -->
		<div class="ks-steps">

			<!-- Step 1 -->
			<div class="ks-step">
				<div class="ks-step__top">
					<span class="ks-step__num">1</span>
					<span class="dashicons dashicons-admin-site-alt3 ks-step__icon"></span>
				</div>
				<h3 class="ks-step__title"><?php esc_html_e( '1. Contact & Onboard', 'kinda-seo-manager' ); ?></h3>
				<p class="ks-step__text"><?php esc_html_e( 'Visit the SEO AI platform and reach out to onboard your brand/website.', 'kinda-seo-manager' ); ?></p>
				<a href="https://seokinda.com/" target="_blank" rel="noopener noreferrer" class="ks-step__link">
					seokinda.com &rarr;
				</a>
			</div>

			<!-- Step 2 -->
			<div class="ks-step">
				<div class="ks-step__top">
					<span class="ks-step__num">2</span>
					<span class="dashicons dashicons-id ks-step__icon"></span>
				</div>
				<h3 class="ks-step__title"><?php esc_html_e( '2. Register Your Brand', 'kinda-seo-manager' ); ?></h3>
				<p class="ks-step__text"><?php esc_html_e( 'Log in with your credentials and submit your website. The AI engine begins crawling your pages.', 'kinda-seo-manager' ); ?></p>
				<span class="ks-tag-warn">
					<?php esc_html_e( 'Takes ~half day to analyze', 'kinda-seo-manager' ); ?>
				</span>
			</div>

			<!-- Step 3 -->
			<div class="ks-step">
				<div class="ks-step__top">
					<span class="ks-step__num">3</span>
					<span class="dashicons dashicons-key ks-step__icon"></span>
				</div>
				<h3 class="ks-step__title"><?php esc_html_e( '3. Generate Token', 'kinda-seo-manager' ); ?></h3>
				<p class="ks-step__text"><?php esc_html_e( 'In the portal sidebar, navigate to the WordPress Plugin section and generate your unique API Token.', 'kinda-seo-manager' ); ?></p>
			</div>

			<!-- Step 4 -->
			<div class="ks-step">
				<div class="ks-step__top">
					<span class="ks-step__num ks-step__num--done">4</span>
					<span class="dashicons dashicons-saved ks-step__icon ks-step__icon--done"></span>
				</div>
				<h3 class="ks-step__title"><?php esc_html_e( '4. Connect & Sync', 'kinda-seo-manager' ); ?></h3>
				<p class="ks-step__text"><?php esc_html_e( 'Paste the token in the form below, save, and head to Magic Integration to apply AI optimizations.', 'kinda-seo-manager' ); ?></p>
			</div>

		</div>
	</div>

	<!-- Token Settings Form Card -->
	<div class="ks-card ks-card--pad">
		<div class="ks-card__head">
			<div>
				<h2 class="ks-card__title"><?php esc_html_e( 'API Connection Token', 'kinda-seo-manager' ); ?></h2>
				<p class="ks-card__sub"><?php esc_html_e( 'Your token secures communication between your WordPress site and the SEO AI analysis engine.', 'kinda-seo-manager' ); ?></p>
			</div>
			<div>
				<?php if ( $is_active ) : ?>
					<span class="ks-pill ks-pill--ok">
						<span class="ks-dot"></span>
						<?php esc_html_e( 'Token Connected', 'kinda-seo-manager' ); ?>
					</span>
				<?php else : ?>
					<span class="ks-pill ks-pill--off">
						<span class="ks-dot"></span>
						<?php esc_html_e( 'Not Connected', 'kinda-seo-manager' ); ?>
					</span>
				<?php endif; ?>
			</div>
		</div>

		<form method="post" action="options.php">
			<?php
			settings_fields( 'kinda_seo_config_group' );
			?>

			<input type="hidden" id="kinda_seo_api_url_input" name="kinda_seo_config_settings[api_url]" value="<?php echo esc_attr( $api_url ); ?>" />

			<div>
				<label for="kinda_seo_token_input" class="ks-label">
					<?php esc_html_e( 'API Secret Token', 'kinda-seo-manager' ); ?> <span class="ks-req">*</span>
				</label>
				<div class="ks-token-row">
					<input
						type="text"
						id="kinda_seo_token_input"
						name="kinda_seo_config_settings[token]"
						value="<?php echo esc_attr( $api_token ); ?>"
						placeholder="<?php esc_attr_e( 'Paste your API token here (e.g. kinda_sec_...)', 'kinda-seo-manager' ); ?>"
						class="large-text ks-input ks-input--lg ks-input--mono"
					/>
				</div>
				<p class="ks-help">
					<?php esc_html_e( 'Keep this token private. It grants access to your brand data and AI metadata suggestions.', 'kinda-seo-manager' ); ?>
				</p>
			</div>

			<div class="ks-form-actions">
				<button type="submit" class="ks-btn ks-btn--primary">
					<?php esc_html_e( 'Save Token', 'kinda-seo-manager' ); ?>
				</button>

				<?php if ( $is_active ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Kinda_SEO_Manager_Admin::MENU_SLUG . '-magic' ) ); ?>" class="ks-btn ks-btn--secondary">
						<span class="dashicons dashicons-superhero"></span>
						<?php esc_html_e( 'Go to Magic Integration &rarr;', 'kinda-seo-manager' ); ?>
					</a>
				<?php endif; ?>
			</div>
		</form>
	</div>

</div>
