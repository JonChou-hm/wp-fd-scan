<?php
/**
 * "Also from StudioMeta": the Voice AI plugin, at the foot of the Dashboard.
 *
 * Inside this plugin's own screen only, never on the site's pages or across
 * wp-admin (wordpress.org guideline 11), and not shown once Voice AI is
 * installed or the administrator closed it. "Install" opens WordPress's own
 * plugin page for it; nothing is installed from here.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! SMSEO_Admin::show_voice_card() ) {
	return;
}
?>
<aside class="smseo-card smseo-family" aria-label="<?php esc_attr_e( 'Also from StudioMeta', 'studiometa-seo-audit-fix' ); ?>">
	<img src="<?php echo esc_url( SMSEO_URL . 'assets/img/studiometa-mark.png' ); ?>" alt="" width="44" height="44" />
	<div class="smseo-family-text">
		<span class="smseo-family-kicker"><?php esc_html_e( 'Also from StudioMeta', 'studiometa-seo-audit-fix' ); ?></span>
		<strong><?php esc_html_e( 'Voice AI: a receptionist for your website', 'studiometa-seo-audit-fix' ); ?></strong>
		<span class="smseo-muted"><?php esc_html_e( 'Visitors talk or type, and an AI agent trained on your own pages answers them day and night, in their language. Free to try.', 'studiometa-seo-audit-fix' ); ?></span>
	</div>
	<div class="smseo-family-actions">
		<?php if ( current_user_can( 'install_plugins' ) ) : ?>
			<a class="smseo-btn smseo-btn-primary smseo-btn-sm" href="<?php echo esc_url( admin_url( 'plugin-install.php?s=studiometa-voice-ai&tab=search&type=term' ) ); ?>"><?php esc_html_e( 'See it', 'studiometa-seo-audit-fix' ); ?></a>
		<?php else : ?>
			<a class="smseo-btn smseo-btn-primary smseo-btn-sm" href="https://wordpress.org/plugins/studiometa-voice-ai/" target="_blank" rel="noopener"><?php esc_html_e( 'See it', 'studiometa-seo-audit-fix' ); ?></a>
		<?php endif; ?>
		<a class="smseo-family-close" href="<?php echo esc_url( SMSEO_Admin::hide_voice_card_url() ); ?>"><?php esc_html_e( 'Hide', 'studiometa-seo-audit-fix' ); ?></a>
	</div>
</aside>
