<?php
/**
 * "Finish setup": connect Google and Bing from the dashboard.
 *
 * Shown only while something is still to do. Each row says what the connection
 * gives you, and the button does it, so nobody has to find the right place in
 * Settings first. Included from dashboard.php, which defines the variables.
 *
 * @var bool  $gsc_ready  Search Console is available on this plan and server.
 * @var bool  $gsc_done   Search Console is connected.
 * @var bool  $bing_done  Bing is connected.
 * @var array $bing_oauth One-click Bing: { available, connected }.
 * @var bool  $push_done  IndexNow (instant updates to Bing) is on.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from inside a method, so these are local variables, not globals.
?>
<section class="smseo-card smseo-setup">
	<h2><?php esc_html_e( 'Finish setup', 'studiometa-seo-audit-fix' ); ?></h2>
	<p class="smseo-muted">
		<?php esc_html_e( 'A few minutes, once. It lets the plugin see whether each change helped, and tell search engines about it.', 'studiometa-seo-audit-fix' ); ?>
	</p>

	<ul class="smseo-setup-list">
		<?php if ( $gsc_ready ) : ?>
			<li>
				<div>
					<strong><?php esc_html_e( 'Google Search Console', 'studiometa-seo-audit-fix' ); ?></strong>
					<span class="smseo-muted"><?php esc_html_e( 'Shows which pages are losing traffic and whether each change helped. Read-only. The site must already be added in your Search Console.', 'studiometa-seo-audit-fix' ); ?></span>
				</div>
				<?php if ( $gsc_done ) : ?>
					<span class="smseo-badge smseo-badge-ok"><?php esc_html_e( 'Connected', 'studiometa-seo-audit-fix' ); ?></span>
				<?php else : ?>
					<button type="button" id="smseo-gsc-connect" class="smseo-brand-btn"><?php echo smseo_brand_logo( 'google', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed inline SVG. ?><span><?php esc_html_e( 'Connect with Google', 'studiometa-seo-audit-fix' ); ?></span></button>
				<?php endif; ?>
			</li>
		<?php endif; ?>

		<li>
			<div>
				<strong><?php esc_html_e( 'Instant updates to Bing', 'studiometa-seo-audit-fix' ); ?></strong>
				<span class="smseo-muted"><?php esc_html_e( 'Bing, Yandex and others re-read a page within minutes of a change. No account needed. Only the page address is sent.', 'studiometa-seo-audit-fix' ); ?></span>
			</div>
			<?php if ( $push_done ) : ?>
				<span class="smseo-badge smseo-badge-ok"><?php esc_html_e( 'On', 'studiometa-seo-audit-fix' ); ?></span>
			<?php else : ?>
				<button type="button" id="smseo-indexnow-on" class="smseo-brand-btn"><?php echo smseo_brand_logo( 'microsoft', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed inline SVG. ?><span><?php esc_html_e( 'Turn on', 'studiometa-seo-audit-fix' ); ?></span></button>
			<?php endif; ?>
		</li>

		<li>
			<div>
				<strong><?php esc_html_e( 'Bing Webmaster Tools', 'studiometa-seo-audit-fix' ); ?></strong>
				<span class="smseo-muted"><?php esc_html_e( 'Your Bing traffic in the weekly report, and your sitemap sent to Bing. Optional.', 'studiometa-seo-audit-fix' ); ?></span>
			</div>
			<?php if ( $bing_done ) : ?>
				<span class="smseo-badge smseo-badge-ok"><?php esc_html_e( 'Connected', 'studiometa-seo-audit-fix' ); ?></span>
			<?php elseif ( $bing_oauth['available'] ) : ?>
				<button type="button" id="smseo-bing-oauth" class="smseo-brand-btn"><?php echo smseo_brand_logo( 'microsoft', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed inline SVG. ?><span><?php esc_html_e( 'Connect with Microsoft', 'studiometa-seo-audit-fix' ); ?></span></button>
			<?php else : ?>
				<a class="smseo-btn smseo-btn-sm" href="<?php echo esc_url( admin_url( 'admin.php?page=smseo&tab=settings' ) ); ?>"><?php esc_html_e( 'Set up in Settings', 'studiometa-seo-audit-fix' ); ?></a>
			<?php endif; ?>
		</li>
	</ul>

	<p id="smseo-setup-message" class="smseo-message" aria-live="polite"></p>
	<p id="smseo-gsc-message" class="smseo-message" aria-live="polite"></p>
</section>
