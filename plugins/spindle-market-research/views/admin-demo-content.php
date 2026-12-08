<?php
/**
 * Demo content admin screen (presentation only).
 *
 * @var int    $existing_count Installed demo records that are not in the Trash.
 * @var string $notice         Status key: installed or trashed.
 * @var array  $coverage       Label => number of records.
 *
 * @package SpindleMarketResearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap cbah-demo-screen cbah-utility-screen">
	<h1><?php esc_html_e( 'Demo Content', 'spindle-market-research' ); ?></h1>

	<?php if ( 'installed' === $notice ) : ?>
		<div class="notice notice-success"><p><?php esc_html_e( 'Demo records installed or reused. Existing content was not overwritten.', 'spindle-market-research' ); ?></p></div>
	<?php elseif ( 'trashed' === $notice ) : ?>
		<div class="notice notice-success"><p><?php esc_html_e( 'Marked demo records moved to the Trash.', 'spindle-market-research' ); ?></p></div>
	<?php endif; ?>

	<p class="cbah-screen-lead"><?php esc_html_e( 'Install 50 Nigeria-market-themed sample records across seven research types, including ten gainers and ten losers per Daily Market Report. Company names and NGX tickers are genuine, but prices, results, dates and economic figures are illustrative, not verified historical quotes. Samples start as drafts. Existing non-demo content is never replaced.', 'spindle-market-research' ); ?></p>

	<div class="cbah-demo-overview cbah-utility-panel">
		<span><?php esc_html_e( 'Currently installed demo records', 'spindle-market-research' ); ?></span>
		<strong><?php echo esc_html( (string) $existing_count ); ?></strong>
		<span><?php esc_html_e( 'Across seven research content types', 'spindle-market-research' ); ?></span>
	</div>

	<div class="cbah-demo-coverage cbah-utility-panel">
		<h2><?php esc_html_e( 'Demo dataset coverage', 'spindle-market-research' ); ?></h2>
		<div class="cbah-demo-type-grid">
			<?php foreach ( $coverage as $cbah_label => $cbah_total ) : ?>
				<div><span><?php echo esc_html( $cbah_label ); ?></span><strong><?php echo esc_html( (string) $cbah_total ); ?></strong></div>
			<?php endforeach; ?>
		</div>
	</div>

	<div class="cbah-support-grid">
		<div class="cbah-utility-main">
			<section class="cbah-utility-panel">
				<h2><?php esc_html_e( 'Install test records', 'spindle-market-research' ); ?></h2>
				<p><?php esc_html_e( 'Creates clearly labelled sample drafts with stable identifiers. Existing demo records are reused without modification unless you explicitly select Refresh below. Your real research content is never overwritten.', 'spindle-market-research' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="cbah_demo_install">
					<?php wp_nonce_field( 'cbah_demo_install' ); ?>
					<label><input type="checkbox" name="cbah_demo_publish" value="1"> <?php esc_html_e( 'Publish sample records for frontend testing (STAGING ONLY — illustrative market prices)', 'spindle-market-research' ); ?></label>
					<p><label><input type="checkbox" name="cbah_demo_refresh" value="1"> <?php esc_html_e( 'Update existing marked sample records (overwrites edits to those samples only; regular research posts remain untouched)', 'spindle-market-research' ); ?></label></p>
					<?php submit_button( __( 'Install / Reuse Demo Content', 'spindle-market-research' ) ); ?>
				</form>
			</section>

			<?php if ( $existing_count > 0 ) : ?>
				<section class="cbah-utility-panel cbah-demo-cleanup">
					<h2><?php esc_html_e( 'Manage installed demo content', 'spindle-market-research' ); ?></h2>
					<p><?php esc_html_e( 'Use sample records only for staging. The security symbols and issuer names are real; all market prices, earnings, dividends and forecasts are illustrative.', 'spindle-market-research' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="cbah_demo_trash">
						<?php wp_nonce_field( 'cbah_demo_trash' ); ?>
						<?php submit_button( __( 'Move Demo Content to Trash', 'spindle-market-research' ), 'secondary', 'submit', false ); ?>
					</form>
				</section>
			<?php endif; ?>
		</div>

		<aside class="cbah-utility-panel cbah-utility-checklist">
			<h2><?php esc_html_e( 'Safe testing', 'spindle-market-research' ); ?></h2>
			<ol>
				<li><?php esc_html_e( 'Install drafts first.', 'spindle-market-research' ); ?></li>
				<li><?php esc_html_e( 'Edit demo records in each research type.', 'spindle-market-research' ); ?></li>
				<li><?php esc_html_e( 'Publish only on a staging website to check public tabs.', 'spindle-market-research' ); ?></li>
				<li><?php esc_html_e( 'Move demo records to Trash after testing.', 'spindle-market-research' ); ?></li>
			</ol>
		</aside>
	</div>
</div>
