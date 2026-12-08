<?php
/**
 * Indexing screen (R2, F2.6): a client-side-tabbed React screen — Sitemap
 * this build step, Robots.txt next. Same pattern as
 * admin/partials/search-appearance-page.php: the tab bar itself only ever
 * renders tabs the server says are ready (see
 * ABDS_SEO_Admin::enqueue_assets()'s abdsSeoIndexing.tabs), so a
 * mid-development state can never show an empty/dead tab (§104).
 *
 * Below the tab screen: a card for the Pro "Google index status" panel
 * (M7 Pro, URL Inspection). The tab screen's own root can't host it --
 * React already owns that div via createRoot(), so Pro mounting into it
 * would be a double root -- hence a separate root of its own, the same
 * "free prints the root, Pro mounts into it when unlocked" pattern the
 * Reports and Settings screens already use.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Locked state: the real panel needs the Pro add-on AND a licence that
// allows Google Search Console (URL Inspection reads through that
// connection). Evaluated server-side so a locked site sees an honest
// teaser instead of an empty box that never fills in.
$abds_seo_index_status_unlocked = ABDS_SEO_License_Accessor::gate()->allows( ABDS_SEO_Feature_Map::FEATURE_GSC );
$abds_seo_index_status_buy_url  = 'https://license.abds-seo.com/buy/?tier=pro&period=monthly&currency=usd&utm_source=plugin&utm_medium=software&utm_content=indexing-index-status';

?>
<div class="wrap abds-seo-wrap">
	<h1><?php esc_html_e( 'ABDS SEO — Indexing', 'abds-seo' ); ?></h1>
	<div id="abds-seo-indexing-root"></div>

	<section class="abds-seo-bento-card abds-seo-bento-card--full">
		<h2 class="abds-seo-bento-card__title"><?php esc_html_e( 'Google index status', 'abds-seo' ); ?></h2>
		<p class="abds-seo-bento-card__desc">
			<?php esc_html_e( 'Which of your pages Google has actually indexed, checked through the Search Console URL Inspection API within a daily budget you control. Google learns about pages through your sitemap; other search engines are notified through IndexNow.', 'abds-seo' ); ?>
		</p>
		<?php if ( $abds_seo_index_status_unlocked ) : ?>
			<div id="abds-seo-index-status-root">
				<p class="description"><?php esc_html_e( 'This section requires JavaScript.', 'abds-seo' ); ?></p>
			</div>
		<?php else : ?>
			<p class="description">
				<?php esc_html_e( 'Index-status checks are a Pro feature: they need Search Console connected and a Pro plan.', 'abds-seo' ); ?>
			</p>
			<a class="components-button is-primary" href="<?php echo esc_url( $abds_seo_index_status_buy_url ); ?>">
				<?php esc_html_e( 'Upgrade plan', 'abds-seo' ); ?>
			</a>
		<?php endif; ?>
	</section>
</div>
