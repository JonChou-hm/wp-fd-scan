<?php
/**
 * Free build: Pro is not bundled here.
 *
 * This is the WordPress.org edition of the importer: a complete, unlimited tool
 * that imports every published post in a Substack export with its photos, cleans
 * out Substack widgets, files posts into categories and can keep the Substack
 * canonical. It has no license checks, no caps and no locked features.
 *
 * TopoSEO Pro is a separate product sold on toposeo.com that adds extra SEO and
 * automation features (301 redirect map, AI alt text, AI SEO meta descriptions,
 * AI category suggestions). None of that code is bundled here; the "Upgrade" tab
 * below only describes those features and links to the store.
 *
 * @package toposeo-importer-for-substack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'toposub_render_pro_tab' ) ) {
	/**
	 * The Upgrade tab: a short, tasteful summary of what Pro adds and a link to buy.
	 * No license-key entry — the free build has no licensing.
	 */
	function toposub_render_pro_tab() {
		$checkout = 'https://checkout.freemius.com/plugin/40770/plan/70554/';
		?>
		<div class="tsi-card tsi-card--narrow tsi-card--clip">
			<div class="tsi-card-body">
				<div class="tsi-lock-head">
					<h2 class="tsi-h2 tsi-h2--display"><?php esc_html_e( 'Upgrade to Pro', 'toposeo-importer-for-substack' ); ?></h2>
				</div>
				<p class="tsi-p"><?php esc_html_e( 'The free importer brings in your posts and photos, strips Substack widgets, files posts into categories and can keep Substack canonical. Pro adds SEO and automation on top:', 'toposeo-importer-for-substack' ); ?></p>
				<ul class="tsi-features">
					<li><?php echo toposub_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'The 301 redirect map', 'toposeo-importer-for-substack' ); ?></li>
					<li><?php echo toposub_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'AI alt text', 'toposeo-importer-for-substack' ); ?></li>
					<li><?php echo toposub_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'AI SEO meta descriptions', 'toposeo-importer-for-substack' ); ?></li>
					<li><?php echo toposub_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'AI category suggestions', 'toposeo-importer-for-substack' ); ?></li>
					<li><?php echo toposub_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php esc_html_e( 'Selective import', 'toposeo-importer-for-substack' ); ?></li>
				</ul>
				<p class="tsi-hint" style="margin-top:14px"><?php esc_html_e( 'One-time purchase — no subscription. The free importer keeps working either way.', 'toposeo-importer-for-substack' ); ?></p>
			</div>
			<div class="tsi-card-foot">
				<a class="tsi-btn tsi-btn--primary" href="<?php echo esc_url( $checkout ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get Pro — $59 once', 'toposeo-importer-for-substack' ); ?></a>
			</div>
		</div>
		<?php
	}
}
