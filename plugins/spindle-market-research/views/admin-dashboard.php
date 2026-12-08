<?php
/**
 * Admin dashboard view (presentation only).
 *
 * Variables provided by CBAH_Admin_Dashboard::render():
 *
 * @var string   $site_title          Dashboard heading.
 * @var string   $subtitle            Greeting line.
 * @var array    $tv_symbols          Ticker symbols (empty when no market data exists).
 * @var array    $categories          Research types: title, icon, desc, published.
 * @var int      $published_this_week Items with a post date in the last 7 days.
 * @var WP_Query $recent_posts        Recently modified research items.
 *
 * @package SpindleMarketResearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cbah_is_admin = current_user_can( 'manage_options' );
$cbah_quick    = array(
	array( 'cbah-settings', 'dashicons-admin-settings', __( 'Settings', 'spindle-market-research' ), __( 'Appearance, ticker and pagination', 'spindle-market-research' ), true ),
	array( 'cbah-shortcodes', 'dashicons-editor-code', __( 'Shortcodes & Help', 'spindle-market-research' ), __( 'Copy shortcodes and publishing guidance', 'spindle-market-research' ), false ),
	array( 'cbah-fi-migration', 'dashicons-database', __( 'Data Migration', 'spindle-market-research' ), __( 'Review and migrate historical Fixed Income', 'spindle-market-research' ), true ),
	array( 'cbah-demo-content', 'dashicons-database-add', __( 'Demo Content', 'spindle-market-research' ), __( 'Install sample drafts for testing', 'spindle-market-research' ), true ),
);
?>
<div class="wrap cbah-dashboard-wrap">

	<header class="cbah-dashboard-header">
		<h1 class="cbah-dashboard-title"><?php echo esc_html( $site_title ); ?></h1>
		<p class="cbah-dashboard-subtitle"><?php echo esc_html( $subtitle ); ?></p>
	</header>

	<section class="cbah-dashboard-section cbah-ticker-panel" aria-label="<?php esc_attr_e( 'Market ticker', 'spindle-market-research' ); ?>">
		<?php if ( ! $ticker_enabled ) : ?>
			<div class="cbah-ticker-empty cbah-ticker-off">
				<span class="dashicons dashicons-hidden" aria-hidden="true"></span>
				<p><strong><?php esc_html_e( 'The TradingView ticker is turned off.', 'spindle-market-research' ); ?></strong></p>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=cbah-settings' ) ); ?>"><?php esc_html_e( 'Turn it on in Settings', 'spindle-market-research' ); ?></a></p>
				<?php endif; ?>
			</div>
		<?php elseif ( ! empty( $tv_symbols ) ) : ?>
			<div class="tradingview-widget-container">
				<div class="tradingview-widget-container__widget"></div>
			</div>
		<?php else : ?>
			<div class="cbah-ticker-empty">
				<span class="dashicons dashicons-chart-line" aria-hidden="true"></span>
				<p><strong><?php esc_html_e( 'No market data available yet.', 'spindle-market-research' ); ?></strong></p>
				<p><?php esc_html_e( 'Publish a Daily Market Report to activate the live NGX ticker.', 'spindle-market-research' ); ?></p>
			</div>
		<?php endif; ?>
	</section>

	<section class="cbah-dashboard-section">
		<h2 class="cbah-section-title"><?php esc_html_e( 'Administration', 'spindle-market-research' ); ?></h2>
		<nav class="cbah-dashboard-quick" aria-label="<?php esc_attr_e( 'Research administration', 'spindle-market-research' ); ?>">
			<?php foreach ( $cbah_quick as $cbah_item ) : ?>
				<?php if ( $cbah_item[4] && ! $cbah_is_admin ) { continue; } ?>
				<a class="cbah-quick-card" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $cbah_item[0] ) ); ?>">
					<span class="dashicons <?php echo esc_attr( $cbah_item[1] ); ?>" aria-hidden="true"></span>
					<span><strong><?php echo esc_html( $cbah_item[2] ); ?></strong><small><?php echo esc_html( $cbah_item[3] ); ?></small></span>
				</a>
			<?php endforeach; ?>
		</nav>
	</section>

	<section class="cbah-dashboard-section">
		<h2 class="cbah-section-title"><?php esc_html_e( 'Research Categories', 'spindle-market-research' ); ?></h2>
		<div class="cbah-category-grid">
			<?php foreach ( $categories as $cbah_type => $cbah_category ) : ?>
				<article class="cbah-category-card">
					<div class="cbah-category-head">
						<span class="dashicons <?php echo esc_attr( $cbah_category['icon'] ); ?>" aria-hidden="true"></span>
						<h3><?php echo esc_html( $cbah_category['title'] ); ?></h3>
					</div>
					<p class="cbah-category-count">
						<strong><?php echo esc_html( number_format_i18n( $cbah_category['published'] ) ); ?></strong>
						<span><?php esc_html_e( 'published', 'spindle-market-research' ); ?></span>
					</p>
					<p class="cbah-category-desc"><?php echo esc_html( $cbah_category['desc'] ); ?></p>
					<div class="cbah-category-actions">
						<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . $cbah_type ) ); ?>"><?php esc_html_e( 'View All', 'spindle-market-research' ); ?></a>
						<a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . $cbah_type ) ); ?>"><?php esc_html_e( 'Add New', 'spindle-market-research' ); ?></a>
					</div>
				</article>
			<?php endforeach; ?>
			<article class="cbah-category-card cbah-category-stat">
				<div class="cbah-category-head">
					<span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>
					<h3><?php esc_html_e( 'Published This Week', 'spindle-market-research' ); ?></h3>
				</div>
				<p class="cbah-category-count">
					<strong><?php echo esc_html( number_format_i18n( $published_this_week ) ); ?></strong>
					<span><?php esc_html_e( 'in the last 7 days', 'spindle-market-research' ); ?></span>
				</p>
				<p class="cbah-category-desc"><?php esc_html_e( 'Counts every research type by its post date.', 'spindle-market-research' ); ?></p>
			</article>
		</div>
	</section>

	<section class="cbah-dashboard-section">
		<h2 class="cbah-section-title"><?php esc_html_e( 'Recent Activity', 'spindle-market-research' ); ?></h2>
		<?php if ( $recent_posts->have_posts() ) : ?>
			<ul class="cbah-activity-list">
				<?php
				while ( $recent_posts->have_posts() ) :
					$recent_posts->the_post();
					$cbah_type_object = get_post_type_object( get_post_type() );
					?>
					<li>
						<a href="<?php echo esc_url( (string) get_edit_post_link() ); ?>"><?php echo esc_html( get_the_title() ); ?></a>
						<span><?php echo esc_html( $cbah_type_object ? $cbah_type_object->labels->singular_name : '' ); ?> &bull; <?php echo esc_html( get_the_modified_date() ); ?></span>
					</li>
				<?php endwhile; ?>
				<?php wp_reset_postdata(); ?>
			</ul>
		<?php else : ?>
			<p class="cbah-activity-empty"><?php esc_html_e( 'No research has been added yet. Recent uploads will appear here.', 'spindle-market-research' ); ?></p>
		<?php endif; ?>
	</section>

</div>
