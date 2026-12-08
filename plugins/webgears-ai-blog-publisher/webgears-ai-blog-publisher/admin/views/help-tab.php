<?php
/**
 * Help tab on the Settings page: how it works, system info, external services.
 * The Free vs Pro table lives on the Overview tab.
 *
 * @var bool $wgbp_is_pro
 * @var int  $wgbp_next_run
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $wpdb;
$wgbp_table  = $wpdb->prefix . 'wgbp_topics';
$wgbp_counts = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i GROUP BY status', $wgbp_table ), OBJECT_K ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
$wgbp_count  = function ( $status ) use ( $wgbp_counts ) {
	return isset( $wgbp_counts[ $status ] ) ? (int) $wgbp_counts[ $status ]->n : 0;
};
?>

<div class="wgbp-grid2">
	<div class="wgbp-card">
		<div class="wgbp-card-h"><h2><?php echo esc_html__( 'How it works', 'webgears-ai-blog-publisher' ); ?></h2></div>
		<div class="wgbp-card-b">
			<ol style="margin:0 0 0 18px;">
				<li><?php echo esc_html__( 'In Settings → AI & Writing, choose OpenAI or Google Gemini (has a free tier) and paste the key.', 'webgears-ai-blog-publisher' ); ?></li>
				<li><?php echo esc_html__( 'Optional: add a free Unsplash key in Settings → Images for featured images.', 'webgears-ai-blog-publisher' ); ?></li>
				<li><?php echo esc_html__( 'In the Topics tab, add topics — one per line — and click Generate.', 'webgears-ai-blog-publisher' ); ?></li>
				<li><?php echo esc_html__( 'Optional: in the Schedule tab, turn on one draft a day; in the Links tab, set your key page link.', 'webgears-ai-blog-publisher' ); ?></li>
				<li><?php echo esc_html__( 'Read the drafts in Posts and publish the ones you like.', 'webgears-ai-blog-publisher' ); ?></li>
			</ol>
			<p style="margin-bottom:0;"><a href="<?php echo esc_url( WGBP_Admin::main_url( 'overview', 'wgbp-compare' ) ); ?>"><?php echo esc_html__( 'Free or Pro? See the comparison →', 'webgears-ai-blog-publisher' ); ?></a></p>
		</div>
	</div>

	<div class="wgbp-card">
		<div class="wgbp-card-h"><h2><?php echo esc_html__( 'System info', 'webgears-ai-blog-publisher' ); ?></h2></div>
		<div class="wgbp-card-b">
			<table class="widefat striped">
				<tbody>
					<tr><td><?php echo esc_html__( 'Plugin version', 'webgears-ai-blog-publisher' ); ?></td><td><?php echo esc_html( WGBP_VERSION ); ?></td></tr>
					<tr><td><?php echo esc_html__( 'WordPress / PHP', 'webgears-ai-blog-publisher' ); ?></td><td><?php echo esc_html( get_bloginfo( 'version' ) . ' / ' . PHP_VERSION ); ?></td></tr>
					<tr><td><?php echo esc_html__( 'Pro add-on', 'webgears-ai-blog-publisher' ); ?></td><td><?php echo $wgbp_is_pro ? esc_html__( 'Active', 'webgears-ai-blog-publisher' ) : esc_html__( 'Not installed', 'webgears-ai-blog-publisher' ); ?></td></tr>
					<tr><td><?php echo esc_html__( 'Topics: waiting / written / failed', 'webgears-ai-blog-publisher' ); ?></td><td><?php echo esc_html( $wgbp_count( 'pending' ) . ' / ' . $wgbp_count( 'used' ) . ' / ' . $wgbp_count( 'failed' ) ); ?></td></tr>
					<tr><td><?php echo esc_html__( 'Next automatic post', 'webgears-ai-blog-publisher' ); ?></td><td><?php echo $wgbp_next_run ? esc_html( wp_date( 'Y-m-d H:i', $wgbp_next_run ) ) : esc_html__( 'Not scheduled', 'webgears-ai-blog-publisher' ); ?></td></tr>
					<tr><td><?php echo esc_html__( 'WP-Cron', 'webgears-ai-blog-publisher' ); ?></td><td><?php echo ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ? esc_html__( 'Disabled in wp-config.php — make sure a server cron job runs wp-cron.php', 'webgears-ai-blog-publisher' ) : esc_html__( 'Enabled', 'webgears-ai-blog-publisher' ); ?></td></tr>
				</tbody>
			</table>
		</div>
	</div>
</div>

<div class="wgbp-card">
	<div class="wgbp-card-h"><h2><?php echo esc_html__( 'External services', 'webgears-ai-blog-publisher' ); ?></h2></div>
	<div class="wgbp-card-b">
		<p>
			<strong>OpenAI:</strong>
			<?php echo esc_html__( 'When OpenAI is the chosen AI service, your topic and your instructions are sent to the OpenAI API to write the post.', 'webgears-ai-blog-publisher' ); ?>
			<a href="https://openai.com/policies/privacy-policy" target="_blank" rel="noopener"><?php echo esc_html__( 'Privacy Policy', 'webgears-ai-blog-publisher' ); ?></a> |
			<a href="https://openai.com/policies/terms-of-use" target="_blank" rel="noopener"><?php echo esc_html__( 'Terms of Use', 'webgears-ai-blog-publisher' ); ?></a>
		</p>
		<p>
			<strong>Google Gemini:</strong>
			<?php echo esc_html__( 'When Google Gemini is the chosen AI service, your topic and your instructions are sent to the Gemini API to write the post, and the Settings page asks Google which models your key can use. On the free tier Google may use this content to improve its products.', 'webgears-ai-blog-publisher' ); ?>
			<a href="https://policies.google.com/privacy" target="_blank" rel="noopener"><?php echo esc_html__( 'Privacy Policy', 'webgears-ai-blog-publisher' ); ?></a> |
			<a href="https://ai.google.dev/gemini-api/terms" target="_blank" rel="noopener"><?php echo esc_html__( 'Terms', 'webgears-ai-blog-publisher' ); ?></a>
		</p>
		<p>
			<strong>Unsplash:</strong>
			<?php echo esc_html__( 'When an Unsplash key is set, a search word taken from the topic is sent to the Unsplash API to find a photo.', 'webgears-ai-blog-publisher' ); ?>
			<a href="https://unsplash.com/privacy" target="_blank" rel="noopener"><?php echo esc_html__( 'Privacy Policy', 'webgears-ai-blog-publisher' ); ?></a> |
			<a href="https://unsplash.com/terms" target="_blank" rel="noopener"><?php echo esc_html__( 'Terms', 'webgears-ai-blog-publisher' ); ?></a>
		</p>
		<p style="margin-bottom:0;"><?php echo esc_html__( 'Nothing else leaves your site.', 'webgears-ai-blog-publisher' ); ?></p>
	</div>
</div>
