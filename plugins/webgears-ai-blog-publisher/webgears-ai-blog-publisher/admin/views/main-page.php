<?php
/**
 * Main page: Overview, Topics, Links, Schedule, History (tabs without reload).
 * The data used by several tabs is prepared here; each tab is a file in views/tabs/.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wgbp_is_pro  = WGBP_Addons::is_pro_active();
$wgbp_options = get_option( 'wgbp_settings', array() );
$wgbp_options = is_array( $wgbp_options ) ? $wgbp_options : array();

global $wpdb;
$wgbp_table = $wpdb->prefix . 'wgbp_topics';
$wgbp_counts = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i GROUP BY status', $wgbp_table ), OBJECT_K ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
$wgbp_pending = isset( $wgbp_counts['pending'] ) ? (int) $wgbp_counts['pending']->n : 0;
$wgbp_used    = isset( $wgbp_counts['used'] ) ? (int) $wgbp_counts['used']->n : 0;
$wgbp_failed  = isset( $wgbp_counts['failed'] ) ? (int) $wgbp_counts['failed']->n : 0;

$wgbp_log_table  = $wpdb->prefix . 'wgbp_publish_log';
$wgbp_log_exists = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wgbp_log_table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

// Schedule.
$wgbp_next_run      = WGBP_Scheduler::get_next_run();
$wgbp_per_day       = WGBP_Scheduler::get_posts_per_day();
$wgbp_schedule_on   = $wgbp_next_run > 0;
$wgbp_days_left     = $wgbp_schedule_on ? (int) ceil( $wgbp_pending / $wgbp_per_day ) : 0;
$wgbp_date_format   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
$wgbp_next_run_text = $wgbp_schedule_on ? wp_date( $wgbp_date_format, $wgbp_next_run ) : __( 'Off', 'webgears-ai-blog-publisher' );

// Topics is the everyday screen and opens by default. Until the AI key is saved and the
// first topic is added, Overview opens instead, because its "Getting started" steps matter more.
// The topic list filters are GET parameters; when one is present Topics always opens.
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$wgbp_filtering   = isset( $_GET['topic_status'] ) || isset( $_GET['s'] ) || isset( $_GET['paged'] );
$wgbp_setup_ready = WGBP_AI::has_key( $wgbp_options ) && ( $wgbp_pending + $wgbp_used + $wgbp_failed ) > 0;
$wgbp_active      = ( $wgbp_filtering || $wgbp_setup_ready ) ? 'topics' : 'overview';
?>

<div class="wrap wgbp-wrap" data-initial-tab="<?php echo esc_attr( $wgbp_active ); ?>">
	<?php WGBP_Admin::render_header( 'main', $wgbp_active ); ?>

	<?php WGBP_Admin::restore_notices(); ?>
	<?php settings_errors( 'wgbp_settings' ); ?>
	<?php settings_errors( 'general' ); ?>

	<?php if ( ! $wgbp_is_pro && $wgbp_used > 0 ) : // Only after the free plugin has already delivered a post. ?>
	<div class="wgbp-upgrade-banner">
		<span>&#x1F680; <?php echo esc_html__( 'Pro adds AI topic ideas, bulk writing, auto-publish, a flexible schedule and more links in every post.', 'webgears-ai-blog-publisher' ); ?></span>
		<a href="<?php echo esc_url( WGBP_Admin::pro_url() ); ?>" class="wgbp-upgrade-buy" target="_blank" rel="noopener"><?php echo esc_html__( 'Get Pro', 'webgears-ai-blog-publisher' ); ?></a>
		<a href="#overview/wgbp-compare" class="wgbp-tab-link"><?php echo esc_html__( 'Compare Free and Pro →', 'webgears-ai-blog-publisher' ); ?></a>
	</div>
	<?php endif; ?>

	<?php foreach ( array_keys( WGBP_Admin::main_tabs() ) as $wgbp_tab ) : ?>
	<section class="wgbp-panel<?php echo $wgbp_tab === $wgbp_active ? ' is-active' : ''; ?>" id="wgbp-tab-<?php echo esc_attr( $wgbp_tab ); ?>">
		<?php include WGBP_PLUGIN_DIR . 'admin/views/tabs/' . $wgbp_tab . '.php'; ?>
	</section>
	<?php endforeach; ?>
</div>
