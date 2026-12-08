<?php
/**
 * Shared branded header for the plugin admin screens.
 *
 * @package Cookie_Consent_Hub
 */

/**
 * Shared branded header for the plugin's admin screens.
 *
 * Expects $cchub_subtitle to be set by the including view.
 */

defined( 'ABSPATH' ) || exit;

$cchub_subtitle = isset( $cchub_subtitle ) ? $cchub_subtitle : '';
?>
<div class="cchub-brand">
	<img
		class="cchub-brand-mark"
		src="<?php echo esc_url( CCHUB_PLUGIN_URL . 'admin/images/cookie-mark.svg' ); ?>"
		alt=""
		width="36"
		height="36"
	/>
	<div class="cchub-brand-text">
		<?php
		// This is the screen's <h1>. Every wp-admin page is expected to have
		// exactly one, and without it assistive technology has no page title
		// and the heading order starts at <h2>.
		?>
		<h1 class="cchub-brand-name"><?php esc_html_e( 'Cookie Consent Hub', 'cookie-consent-hub' ); ?></h1>
		<?php if ( $cchub_subtitle ) : ?>
			<span class="cchub-brand-sub"><?php echo esc_html( $cchub_subtitle ); ?></span>
		<?php endif; ?>
	</div>
</div>
