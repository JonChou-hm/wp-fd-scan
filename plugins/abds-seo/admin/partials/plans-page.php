<?php
/**
 * Plans screen (F1.2). Hosts the tier/upgrade/feature-catalog React panels
 * that used to live at the top of Settings — every "Upgrade plan" CTA in
 * the plugin lands here now. Purely a relocation: the three root divs and
 * their mount logic in src/admin.js are unchanged, only which PHP partial
 * prints them moved.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>
<div class="wrap abds-seo-wrap">
	<h1><?php esc_html_e( 'ABDS SEO — Plans', 'abds-seo' ); ?></h1>

	<?php // Current-tier badge with a link to license management (React). ?>
	<div id="abds-seo-tier-indicator-root"></div>

	<?php // Tier comparison + prices + Buy link — every "Upgrade plan" CTA in the plugin lands here (React). ?>
	<div id="abds-seo-upgrade-root"></div>

	<?php // Full feature catalog (Stage 9.6, Block 3.3): what the Free tier already includes, alongside every Pro feature — not just a wall of upsells with no context for what's already unlocked (React). ?>
	<div id="abds-seo-feature-catalog-root"></div>
</div>
