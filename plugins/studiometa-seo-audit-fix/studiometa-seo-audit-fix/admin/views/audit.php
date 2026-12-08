<?php
/**
 * Audit table.
 *
 * One of the five island mounts. The table is virtualised and filtered
 * client-side against a paged server query, because an Agency site can hold
 * 2,500 pages and neither shipping them all to the browser nor re-rendering
 * the DOM on every keystroke is viable in jQuery.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! SMSEO_License::is_connected() ) {
	smseo_connect_notice( __( 'The service crawls your published pages and scores them; the results are listed here.', 'studiometa-seo-audit-fix' ) );
	return;
}
?>
<div id="smseo-audit-table"
	class="smseo-island"
	data-locales="<?php echo esc_attr( wp_json_encode( SMSEO_I18n::site_locales() ) ); ?>">
	<div class="smseo-island-fallback">
		<div class="smseo-skeleton-rows" aria-hidden="true">
			<span></span><span></span><span></span><span></span><span></span>
		</div>
		<noscript>
			<p><?php esc_html_e( 'The audit table needs JavaScript. Your audit results are still available through the REST API.', 'studiometa-seo-audit-fix' ); ?></p>
		</noscript>
	</div>
</div>
