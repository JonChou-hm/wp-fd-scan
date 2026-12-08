<?php
/**
 * R3 (Audit 2.0) "Site Audit" screen: a React app that starts a full-site
 * audit run and shows its live progress (D4) plus the resulting grouped
 * issue list (mockup Screen 3, "Аудит як видимий процес") — every number it
 * shows comes from GET /audit/runs/{id}[/issues], not this page's own PHP.
 *
 * The `abds-seo-audit-started` flag is set by
 * ABDS_SEO_Admin::handle_run_audit()'s admin-post redirect, the non-JS
 * fallback path — the React app itself starts polling immediately without
 * ever needing this flag (it calls POST /audit/runs directly), so this is
 * only shown when JS never loaded the bundle in time to catch the click.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>
<div class="wrap abds-seo-wrap">
	<h1><?php esc_html_e( 'ABDS SEO — Site Audit', 'abds-seo' ); ?></h1>
	<?php if ( isset( $_GET['abds-seo-audit-started'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only post-redirect flash flag, not used for any state change. ?>
		<div class="notice notice-success inline">
			<p><?php esc_html_e( 'Audit started — this page will show live progress once the app loads.', 'abds-seo' ); ?></p>
		</div>
	<?php endif; ?>
	<div id="abds-seo-audit-root"></div>
</div>
