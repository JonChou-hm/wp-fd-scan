<?php
/**
 * Connect Google and Microsoft: the screen right after "Start free".
 *
 * The Dashboard's "Finish setup" card offered the same connections as one more
 * card among many, and a new owner went straight past it: without Search
 * Console the plugin cannot see which searches find the site or whether a
 * change helped. So the first thing after starting is this, with each button
 * showing the company it goes to. Everything here can be skipped and done
 * later from the Dashboard.
 *
 * @var SMSEO_Plugin $plugin
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from inside a method, so these are local variables, not globals.

$setup     = SMSEO_Admin::setup_state();
$latest    = $plugin->api->get( '/plugin/audit/latest' );
$has_audit = $latest['ok'] && ! empty( $latest['data']['audit'] );
$dashboard = admin_url( 'admin.php?page=' . SMSEO_Admin::MENU_SLUG );
$check     = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5 9-10"/></svg>';

if ( ! SMSEO_License::is_connected() ) {
	smseo_connect_notice( __( 'Search Console and the one-click Microsoft sign-in go through the service. Instant updates and a Bing API key work without it.', 'studiometa-seo-audit-fix' ) );
}
?>
<section class="smseo-connect">
	<p class="smseo-connect-lead">
		<?php esc_html_e( 'One last step. Connect your site to the two search engines, so SEO Audit & Fix can see how people find it and tell you whether each change helped. It only reads: nothing in your Google or Microsoft account is changed.', 'studiometa-seo-audit-fix' ); ?>
	</p>

	<div class="smseo-connect-grid">
		<article class="smseo-connect-card<?php echo $setup['gsc_done'] ? ' is-done' : ''; ?>">
			<header>
				<?php echo smseo_brand_logo( 'google', 36 ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed inline SVG. ?>
				<div>
					<h2><?php esc_html_e( 'Google Search Console', 'studiometa-seo-audit-fix' ); ?></h2>
					<span class="smseo-connect-tag"><?php esc_html_e( 'Recommended', 'studiometa-seo-audit-fix' ); ?></span>
				</div>
			</header>
			<ul class="smseo-connect-gives">
				<li><?php esc_html_e( 'The searches that bring people to each page', 'studiometa-seo-audit-fix' ); ?></li>
				<li><?php esc_html_e( 'Whether each change helped, measured on Google', 'studiometa-seo-audit-fix' ); ?></li>
				<li><?php esc_html_e( 'Pages that are losing visitors', 'studiometa-seo-audit-fix' ); ?></li>
			</ul>
			<?php if ( $setup['gsc_done'] ) : ?>
				<p class="smseo-connect-done"><?php echo $check; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed inline SVG. ?> <?php esc_html_e( 'Connected', 'studiometa-seo-audit-fix' ); ?></p>
			<?php elseif ( $setup['gsc_ready'] ) : ?>
				<button type="button" id="smseo-gsc-connect" class="smseo-brand-btn">
					<?php echo smseo_brand_logo( 'google', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed inline SVG. ?>
					<span><?php esc_html_e( 'Connect with Google', 'studiometa-seo-audit-fix' ); ?></span>
				</button>
				<p class="smseo-muted smseo-connect-note"><?php esc_html_e( 'Google opens in a new tab. Choose the account that has this site in Search Console.', 'studiometa-seo-audit-fix' ); ?></p>
			<?php else : ?>
				<p class="smseo-muted"><?php esc_html_e( 'Not available right now. You can connect it later from the Dashboard.', 'studiometa-seo-audit-fix' ); ?></p>
			<?php endif; ?>
			<p id="smseo-gsc-message" class="smseo-message" aria-live="polite"></p>
		</article>

		<article class="smseo-connect-card<?php echo ( $setup['push_done'] && $setup['bing_done'] ) ? ' is-done' : ''; ?>">
			<header>
				<?php echo smseo_brand_logo( 'microsoft', 36 ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed inline SVG. ?>
				<div>
					<h2><?php esc_html_e( 'Microsoft Bing', 'studiometa-seo-audit-fix' ); ?></h2>
					<span class="smseo-connect-tag"><?php esc_html_e( 'Also feeds Yahoo and DuckDuckGo', 'studiometa-seo-audit-fix' ); ?></span>
				</div>
			</header>

			<div class="smseo-connect-row">
				<div>
					<strong><?php esc_html_e( 'Instant updates', 'studiometa-seo-audit-fix' ); ?></strong>
					<span class="smseo-muted"><?php esc_html_e( 'Bing re-reads a page within minutes of a change. No account needed; only the page address is sent.', 'studiometa-seo-audit-fix' ); ?></span>
				</div>
				<?php if ( $setup['push_done'] ) : ?>
					<p class="smseo-connect-done"><?php echo $check; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed inline SVG. ?> <?php esc_html_e( 'On', 'studiometa-seo-audit-fix' ); ?></p>
				<?php else : ?>
					<button type="button" id="smseo-indexnow-on" class="smseo-brand-btn">
						<?php echo smseo_brand_logo( 'microsoft', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed inline SVG. ?>
						<span><?php esc_html_e( 'Turn on', 'studiometa-seo-audit-fix' ); ?></span>
					</button>
				<?php endif; ?>
			</div>

			<div class="smseo-connect-row">
				<div>
					<strong><?php esc_html_e( 'Bing Webmaster Tools', 'studiometa-seo-audit-fix' ); ?></strong>
					<span class="smseo-muted"><?php esc_html_e( 'Your Bing visitors in the weekly report, and your sitemap sent to Bing. Optional.', 'studiometa-seo-audit-fix' ); ?></span>
				</div>
				<?php if ( $setup['bing_done'] ) : ?>
					<p class="smseo-connect-done"><?php echo $check; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed inline SVG. ?> <?php esc_html_e( 'Connected', 'studiometa-seo-audit-fix' ); ?></p>
				<?php elseif ( $setup['bing_oauth']['available'] ) : ?>
					<button type="button" id="smseo-bing-oauth" class="smseo-brand-btn">
						<?php echo smseo_brand_logo( 'microsoft', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed inline SVG. ?>
						<span><?php esc_html_e( 'Connect with Microsoft', 'studiometa-seo-audit-fix' ); ?></span>
					</button>
				<?php else : ?>
					<a class="smseo-btn smseo-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=' . SMSEO_Admin::MENU_SLUG . '&tab=settings' ) ); ?>"><?php esc_html_e( 'Set up in Settings', 'studiometa-seo-audit-fix' ); ?></a>
				<?php endif; ?>
			</div>
			<p id="smseo-setup-message" class="smseo-message" aria-live="polite"></p>
		</article>
	</div>

	<footer class="smseo-connect-next">
		<?php if ( $has_audit || ! SMSEO_License::is_connected() ) : ?>
			<a class="smseo-btn smseo-btn-primary smseo-btn-lg" href="<?php echo esc_url( $dashboard ); ?>"><?php esc_html_e( 'Go to the Dashboard', 'studiometa-seo-audit-fix' ); ?></a>
		<?php else : ?>
			<a class="smseo-btn smseo-btn-primary smseo-btn-lg" href="#smseo-run"><?php esc_html_e( 'Run the first audit', 'studiometa-seo-audit-fix' ); ?></a>
			<a class="smseo-connect-skip" href="<?php echo esc_url( $dashboard ); ?>"><?php esc_html_e( 'Skip for now', 'studiometa-seo-audit-fix' ); ?></a>
		<?php endif; ?>
	</footer>
</section>
