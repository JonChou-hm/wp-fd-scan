<?php
/**
 * Shortcodes & Help screen (presentation only).
 *
 * @var array $codes Rows of: tag, component name, purpose.
 *
 * @package SpindleMarketResearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap cbah-shortcodes-help cbah-utility-screen">
	<h1><?php esc_html_e( 'Shortcodes & Setup Guide', 'spindle-market-research' ); ?></h1>
	<p class="cbah-screen-lead"><?php esc_html_e( 'Copy a shortcode into the WordPress Shortcode block or a shortcode-compatible page-builder widget. Each shortcode works independently.', 'spindle-market-research' ); ?></p>

	<section class="cbah-utility-panel">
		<h2><?php esc_html_e( 'Available Shortcodes', 'spindle-market-research' ); ?></h2>
		<div class="cbah-shortcode-table-scroll">
			<table class="widefat striped cbah-shortcode-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Component', 'spindle-market-research' ); ?></th>
						<th><?php esc_html_e( 'Shortcode', 'spindle-market-research' ); ?></th>
						<th><?php esc_html_e( 'Purpose', 'spindle-market-research' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $codes as $cbah_entry ) : ?>
						<?php $cbah_shortcode = '[' . $cbah_entry[0] . ']'; ?>
						<tr>
							<td><strong><?php echo esc_html( $cbah_entry[1] ); ?></strong></td>
							<td>
								<code><?php echo esc_html( $cbah_shortcode ); ?></code>
								<?php /* translators: %s: component name. */ ?>
								<button type="button" class="button button-small cbah-copy-code" aria-label="<?php echo esc_attr( sprintf( __( 'Copy %s shortcode', 'spindle-market-research' ), $cbah_entry[1] ) ); ?>" data-code="<?php echo esc_attr( $cbah_shortcode ); ?>"><?php esc_html_e( 'Copy', 'spindle-market-research' ); ?></button>
							</td>
							<td><?php echo esc_html( $cbah_entry[2] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<p class="cbah-utility-hint"><?php esc_html_e( 'Use a Shortcode block, or a shortcode-capable widget in your page builder.', 'spindle-market-research' ); ?></p>
	</section>

	<div class="cbah-support-grid">
		<section class="cbah-help-card">
			<h2><?php esc_html_e( 'Publishing workflow', 'spindle-market-research' ); ?></h2>
			<ol>
				<li><?php esc_html_e( 'Add or edit research data under Research Hub. Fixed Income is managed under its own menu, not inside Daily Market Reports.', 'spindle-market-research' ); ?></li>
				<li><?php esc_html_e( 'Publish the research posts you want publicly visible. Each entry is dated by its post date, which you can change before publishing.', 'spindle-market-research' ); ?></li>
				<li><?php esc_html_e( 'Create or edit a WordPress page, paste the shortcode and publish the page.', 'spindle-market-research' ); ?></li>
				<li><?php esc_html_e( 'Configure typography, ticker speed and page sizes under Research Hub → Settings.', 'spindle-market-research' ); ?></li>
			</ol>
		</section>
		<section class="cbah-help-card">
			<h2><?php esc_html_e( 'Historical Fixed Income', 'spindle-market-research' ); ?></h2>
			<p><?php esc_html_e( 'Legacy entries are not deleted. Administrators can migrate older Daily Market data through Research Hub → Data Migration. Always back up your database before processing historical records.', 'spindle-market-research' ); ?></p>
		</section>
	</div>

	<p class="cbah-help-meta cbah-utility-panel"><strong><?php esc_html_e( 'Plugin version:', 'spindle-market-research' ); ?></strong> <?php echo esc_html( CBAH_VERSION ); ?></p>
</div>
