<?php
/**
 * Admin screen root. The app (assets/js/app.js) renders into #smc-app.
 *
 * @package SafeMediaCleaner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap smc-wrap">
	<?php // Admin notices from WordPress and other plugins are placed here, above the app. ?>
	<hr class="wp-header-end">
	<div id="smc-app" class="smc-app" aria-busy="true">
		<header class="smc-header">
			<div class="smc-header__title">
				<p class="smc-title" aria-hidden="true"><?php esc_html_e( 'Rapid Media Reclaim', 'rapid-media-reclaim' ); ?></p>
			</div>
		</header>
		<div class="smc-boot" aria-hidden="true">
			<div class="smc-skel smc-skel--block"></div>
		</div>
		<noscript>
			<div class="notice notice-warning inline">
				<p><?php esc_html_e( 'Rapid Media Reclaim needs JavaScript to scan and review your media. Please enable JavaScript in your browser and reload this page.', 'rapid-media-reclaim' ); ?></p>
			</div>
		</noscript>
	</div>
</div>
