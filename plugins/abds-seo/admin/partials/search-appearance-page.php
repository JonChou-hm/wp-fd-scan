<?php
/**
 * Search Appearance screen (R2, F2.1): a client-side-tabbed React screen —
 * Global (F2.2) / Content Types (F2.3) / Taxonomies (F2.3) / Archives (F2.4).
 * Each tab ships complete (backend + REST + UI) as its own build step; the
 * tab bar itself only ever renders tabs the server says are ready (see
 * ABDS_SEO_Admin::enqueue_assets()'s abdsSeoSearchAppearance.tabs), so a
 * mid-development state can never show an empty/dead tab (§104).
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>
<div class="wrap abds-seo-wrap">
	<h1><?php esc_html_e( 'ABDS SEO — Search Appearance', 'abds-seo' ); ?></h1>
	<div id="abds-seo-search-appearance-root"></div>
</div>
