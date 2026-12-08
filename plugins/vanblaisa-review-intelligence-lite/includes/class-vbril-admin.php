<?php
/** Commercial-derived Lite administration and renderer-backed builder. */

defined( 'ABSPATH' ) || exit;

final class VBRIL_Admin {
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_vbril_preview', array( __CLASS__, 'preview' ) );
		add_action( 'wp_ajax_vbril_save_builder', array( __CLASS__, 'save_builder' ) );
		add_action( 'admin_post_vbril_save_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_vbril_save_google', array( __CLASS__, 'save_google' ) );
	}

	public static function menu(): void {
		add_menu_page( __( 'VanBlaisa Review Intelligence Lite', 'vanblaisa-review-intelligence-lite' ), __( 'Review Intelligence', 'vanblaisa-review-intelligence-lite' ), 'manage_options', 'vbril', array( __CLASS__, 'dashboard' ), 'dashicons-star-filled', 58 );
		add_submenu_page( 'vbril', __( 'Dashboard', 'vanblaisa-review-intelligence-lite' ), __( 'Dashboard', 'vanblaisa-review-intelligence-lite' ), 'manage_options', 'vbril', array( __CLASS__, 'dashboard' ) );
		add_submenu_page( 'vbril', __( 'Reviews', 'vanblaisa-review-intelligence-lite' ), __( 'Reviews', 'vanblaisa-review-intelligence-lite' ), 'manage_options', 'edit.php?post_type=varm_review' );
		add_submenu_page( 'vbril', __( 'Display Builder', 'vanblaisa-review-intelligence-lite' ), __( 'Display Builder', 'vanblaisa-review-intelligence-lite' ), 'manage_options', 'vbril-builder', array( __CLASS__, 'builder' ) );
		add_submenu_page( 'vbril', __( 'Google Connected Reviews', 'vanblaisa-review-intelligence-lite' ), __( 'Google Reviews', 'vanblaisa-review-intelligence-lite' ), 'manage_options', 'vbril-google', array( __CLASS__, 'google' ) );
		add_submenu_page( 'vbril', __( 'Settings', 'vanblaisa-review-intelligence-lite' ), __( 'Settings', 'vanblaisa-review-intelligence-lite' ), 'manage_options', 'vbril-settings', array( __CLASS__, 'settings' ) );
		add_submenu_page( 'vbril', __( 'Lite versus Pro', 'vanblaisa-review-intelligence-lite' ), __( 'Lite versus Pro', 'vanblaisa-review-intelligence-lite' ), 'manage_options', 'vbril-pro', array( __CLASS__, 'comparison' ) );
	}

	public static function assets( string $hook ): void {
		$screen = get_current_screen();
		if ( $screen && ( str_contains( $hook, 'vbril' ) || VBRIL_Reviews::POST_TYPE === $screen->post_type ) && ! current_user_can( VBRIL_ADMIN_CAPABILITY ) ) {
			return;
		}
		if ( ! str_contains( $hook, 'vbril' ) && ( ! $screen || VBRIL_Reviews::POST_TYPE !== $screen->post_type ) ) {
			return; }
		wp_enqueue_style( 'vbril-admin', VBRIL_URL . 'admin/css/admin-style.css', array(), VBRIL_ASSET_VERSION );
		wp_enqueue_style( 'vbril-overrides', VBRIL_URL . 'admin/css/lite-overrides.css', array( 'vbril-admin' ), VBRIL_ASSET_VERSION );
		wp_enqueue_style( 'vbril-review-workspace', VBRIL_URL . 'admin/css/review-workspace.css', array( 'vbril-overrides' ), VBRIL_ASSET_VERSION );
		wp_enqueue_style( 'vbril-preview-overrides', VBRIL_URL . 'admin/css/preview-overrides.css', array( 'vbril-overrides' ), VBRIL_ASSET_VERSION );
		if ( str_contains( $hook, 'vbril-builder' ) ) {
			wp_enqueue_script( 'vbril-builder', VBRIL_URL . 'assets/js/builder.js', array(), VBRIL_ASSET_VERSION, true );
			wp_localize_script(
				'vbril-builder',
				'vbrilBuilder',
				array(
					'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
					'nonce'         => wp_create_nonce( 'vbril_builder' ),
					'shortcode'     => '[vanblaisa_reviews]',
					'upgradeUrl'    => vbril_upgrade_url(),
					'presets'       => VBRIL_Config::presets(),
					'saved'         => VBRIL_Config::saved(),
					'previewAssets' => array(
						'frontendCss' => add_query_arg( 'ver', VBRIL_ASSET_VERSION, VBRIL_URL . 'assets/css/frontend-style.css' ),
						'controlsCss' => add_query_arg( 'ver', VBRIL_ASSET_VERSION, VBRIL_URL . 'assets/css/lite-frontend.css' ),
						'googleCss'   => add_query_arg( 'ver', VBRIL_ASSET_VERSION, VBRIL_URL . 'assets/css/google-reviews.css' ),
						'frontendJs'  => add_query_arg( 'ver', VBRIL_ASSET_VERSION, VBRIL_URL . 'assets/js/frontend-script.js' ),
						'googleJs'    => add_query_arg( 'ver', VBRIL_ASSET_VERSION, VBRIL_URL . 'assets/js/google-reviews.js' ),
					),
				)
			);
		}
	}

	private static function header( string $title, string $subtitle, array $actions = array() ): void {
		?>
		<div class="varm-admin-header"><div class="varm-header-content"><img src="<?php echo esc_url( VBRIL_URL . 'assets/images/logo.jpg' ); ?>" alt="VanBlaisa" class="varm-logo"><div><h1><?php echo esc_html( $title ); ?></h1><p class="varm-subtitle"><?php echo esc_html( $subtitle ); ?></p></div></div><div class="varm-header-actions">
		<?php
		foreach ( $actions as $action ) :
			?>
			<a class="button <?php echo ! empty( $action['primary'] ) ? 'button-primary' : ''; ?>" href="<?php echo esc_url( $action['url'] ); ?>"><span class="dashicons <?php echo esc_attr( $action['icon'] ); ?>"></span><?php echo esc_html( $action['label'] ); ?></a><?php endforeach; ?></div></div>
		<?php
	}

	private static function nav( string $active ): void {
		$items = array(
			'dashboard' => array( 'Dashboard', 'admin.php?page=vbril' ),
			'reviews'   => array( 'Reviews', 'edit.php?post_type=varm_review' ),
			'builder'   => array( 'Display Builder', 'admin.php?page=vbril-builder' ),
			'google'    => array( 'Google Reviews', 'admin.php?page=vbril-google' ),
			'settings'  => array( 'Settings', 'admin.php?page=vbril-settings' ),
		);
		?>
	<nav class="varm-lite-nav" aria-label="<?php esc_attr_e( 'Review Intelligence navigation', 'vanblaisa-review-intelligence-lite' ); ?>">
		<?php
		foreach ( $items as $key => $item ) :
			?>
	<a class="<?php echo $active === $key ? 'is-active' : ''; ?>" href="<?php echo esc_url( admin_url( $item[1] ) ); ?>"><?php echo esc_html( $item[0] ); ?></a><?php endforeach; ?></nav>
		<?php
	}

	private static function require_admin(): void {
		if ( ! current_user_can( VBRIL_ADMIN_CAPABILITY ) ) {
			wp_die(
				esc_html__( 'You do not have permission to manage review intelligence.', 'vanblaisa-review-intelligence-lite' ),
				esc_html__( 'Permission denied', 'vanblaisa-review-intelligence-lite' ),
				array( 'response' => 403 )
			);
		}
	}

	public static function dashboard(): void {
		self::require_admin();
		$counts    = VBRIL_Reviews::local_counts();
		$published = (int) ( $counts['publish'] ?? 0 );
		$pending   = (int) ( $counts['pending'] ?? 0 );
		$draft     = (int) ( $counts['draft'] ?? 0 );
		$total     = $published + $pending + $draft;
		$settings  = wp_parse_args( get_option( 'varm_settings', array() ), vbril_defaults() );
		$google    = VBRIL_Google::settings();
		$recent    = VBRIL_Reviews::local_posts(
			array(
				'post_status'    => array( 'publish', 'pending', 'draft' ),
				'posts_per_page' => 5,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		?>
		<div class="wrap varm-admin-wrap">
		<?php
		self::header(
			__( 'VanBlaisa Review Intelligence Lite', 'vanblaisa-review-intelligence-lite' ),
			__( 'Local review collection, intelligence and display—with an optional live Google Maps review feed', 'vanblaisa-review-intelligence-lite' ),
			array(
				array(
					'label'   => __( 'Add Review', 'vanblaisa-review-intelligence-lite' ),
					'url'     => admin_url( 'post-new.php?post_type=varm_review' ),
					'icon'    => 'dashicons-plus-alt2',
					'primary' => true,
				),
				array(
					'label' => __( 'Build Display', 'vanblaisa-review-intelligence-lite' ),
					'url'   => admin_url( 'admin.php?page=vbril-builder' ),
					'icon'  => 'dashicons-art',
				),
			)
		);
		self::nav( 'dashboard' );
		?>
		<div class="varm-command-strip"><div><p class="varm-eyebrow"><?php esc_html_e( 'Review command centre', 'vanblaisa-review-intelligence-lite' ); ?></p><h2><?php esc_html_e( 'Collect → Moderate → Design → Publish', 'vanblaisa-review-intelligence-lite' ); ?></h2><p><?php esc_html_e( 'Manage locally owned reviews and display connected Google reviews without storing Google review content in WordPress.', 'vanblaisa-review-intelligence-lite' ); ?></p></div><div class="varm-command-strip__links"><a href="<?php echo esc_url( admin_url( 'admin.php?page=vbril-google' ) ); ?>"><span class="dashicons dashicons-location-alt"></span><?php esc_html_e( 'Display Google Reviews', 'vanblaisa-review-intelligence-lite' ); ?></a><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=varm_review&post_status=pending' ) ); ?>"><span class="dashicons dashicons-visibility"></span><?php esc_html_e( 'Moderate Submissions', 'vanblaisa-review-intelligence-lite' ); ?></a><a href="<?php echo esc_url( admin_url( 'admin.php?page=vbril-builder' ) ); ?>"><span class="dashicons dashicons-art"></span><?php esc_html_e( 'Build Display', 'vanblaisa-review-intelligence-lite' ); ?></a></div></div>
		<div class="varm-stats-grid">
		<?php foreach ( array( array( $total, __( 'Local Reviews', 'vanblaisa-review-intelligence-lite' ), 'dashicons-star-filled', '' ), array( $published, __( 'Published', 'vanblaisa-review-intelligence-lite' ), 'dashicons-yes-alt', ' varm-stat-icon-green' ), array( $pending, __( 'Pending', 'vanblaisa-review-intelligence-lite' ), 'dashicons-clock', ' varm-stat-icon-yellow' ), array( $draft, __( 'Drafts', 'vanblaisa-review-intelligence-lite' ), 'dashicons-edit-large', '' ) ) as $stat ) : ?>
			<div class="varm-stat-card"><div class="varm-stat-icon<?php echo esc_attr( $stat[3] ); ?>"><span class="dashicons <?php echo esc_attr( $stat[2] ); ?>"></span></div><div class="varm-stat-info"><span class="varm-stat-number"><?php echo esc_html( (string) $stat[0] ); ?></span><span class="varm-stat-label"><?php echo esc_html( $stat[1] ); ?></span></div></div>
		<?php endforeach; ?>
		</div>
		<div class="varm-info-grid">
			<div class="varm-info-card"><h3><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e( 'Launch checklist', 'vanblaisa-review-intelligence-lite' ); ?></h3><ul class="varm-lite-checklist"><li class="<?php echo $total ? 'is-done' : ''; ?>"><?php esc_html_e( 'Add locally owned reviews', 'vanblaisa-review-intelligence-lite' ); ?></li><li class="<?php echo $published ? 'is-done' : ''; ?>"><?php esc_html_e( 'Approve customer feedback', 'vanblaisa-review-intelligence-lite' ); ?></li><li><?php esc_html_e( 'Choose Card or Slider in Display Builder', 'vanblaisa-review-intelligence-lite' ); ?></li><li><?php esc_html_e( 'Publish the local or Google shortcode on a page', 'vanblaisa-review-intelligence-lite' ); ?></li></ul></div>
			<div class="varm-info-card"><h3><span class="dashicons dashicons-shortcode"></span><?php esc_html_e( 'Publish your displays', 'vanblaisa-review-intelligence-lite' ); ?></h3><p><?php esc_html_e( 'Local and Google reviews use separate shortcodes and remain separate data sources.', 'vanblaisa-review-intelligence-lite' ); ?></p><code class="varm-shortcode-display">[vanblaisa_reviews]</code><code class="varm-shortcode-display">[vanblaisa_google_reviews]</code><p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=vbril-builder' ) ); ?>"><?php esc_html_e( 'Open Display Builder', 'vanblaisa-review-intelligence-lite' ); ?></a></p></div>
			<div class="varm-info-card"><h3><span class="dashicons dashicons-admin-settings"></span><?php esc_html_e( 'Collection status', 'vanblaisa-review-intelligence-lite' ); ?></h3><table class="varm-info-table"><tr><td><?php esc_html_e( 'Manual reviews', 'vanblaisa-review-intelligence-lite' ); ?></td><td><strong><?php esc_html_e( 'Available', 'vanblaisa-review-intelligence-lite' ); ?></strong></td></tr><tr><td><?php esc_html_e( 'Public form', 'vanblaisa-review-intelligence-lite' ); ?></td><td><strong><?php echo ! empty( $settings['show_website_review_button'] ) ? esc_html__( 'Enabled', 'vanblaisa-review-intelligence-lite' ) : esc_html__( 'Disabled', 'vanblaisa-review-intelligence-lite' ); ?></strong></td></tr><tr><td><?php esc_html_e( 'Google connected feed', 'vanblaisa-review-intelligence-lite' ); ?></td><td><strong><?php echo VBRIL_Google::configured() ? esc_html__( 'Configured', 'vanblaisa-review-intelligence-lite' ) : esc_html__( 'Not configured', 'vanblaisa-review-intelligence-lite' ); ?></strong><br><small><?php echo 'automatic' === $google['load_mode'] ? esc_html__( 'Automatic loading', 'vanblaisa-review-intelligence-lite' ) : esc_html__( 'Click to load', 'vanblaisa-review-intelligence-lite' ); ?></small></td></tr><tr><td><?php esc_html_e( 'Schema', 'vanblaisa-review-intelligence-lite' ); ?></td><td><strong><?php echo VBRIL_Config::review_schema_enabled() ? esc_html__( 'On: published local reviews only', 'vanblaisa-review-intelligence-lite' ) : esc_html__( 'Off', 'vanblaisa-review-intelligence-lite' ); ?></strong></td></tr></table></div>
		</div>
		<?php self::insight_panels( $settings ); ?>
		<div class="varm-recent-reviews"><h2><?php esc_html_e( 'Recent Local Reviews', 'vanblaisa-review-intelligence-lite' ); ?></h2>
		<?php if ( ! $recent ) : ?>
			<div class="varm-launch-empty-state"><span class="dashicons dashicons-star-filled"></span><h3><?php esc_html_e( 'Your local review library is ready', 'vanblaisa-review-intelligence-lite' ); ?></h3><p><?php esc_html_e( 'Add a review manually or enable the moderated public submission form. Google reviews are displayed separately as a live connected feed.', 'vanblaisa-review-intelligence-lite' ); ?></p><div class="varm-launch-empty-actions"><a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=varm_review' ) ); ?>"><?php esc_html_e( 'Add Review', 'vanblaisa-review-intelligence-lite' ); ?></a><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=vbril-google' ) ); ?>"><?php esc_html_e( 'Configure Google Reviews', 'vanblaisa-review-intelligence-lite' ); ?></a></div></div>
		<?php else : ?>
			<div class="varm-lite-recent-grid">
			<?php foreach ( $recent as $review ) : $meta = VBRIL_Reviews::get_meta( $review->ID ); ?>
				<a href="<?php echo esc_url( get_edit_post_link( $review->ID ) ); ?>"><span><?php echo esc_html( str_repeat( '★', $meta['rating'] ) ); ?></span><strong><?php echo esc_html( $meta['reviewer_name'] ? $meta['reviewer_name'] : $review->post_title ); ?></strong><small><?php echo esc_html( wp_trim_words( $review->post_content, 14 ) ); ?></small></a>
			<?php endforeach; ?>
			</div>
		<?php endif; ?></div></div>
		<?php
	}

	private static function insight_panels( array $settings ): void {
		$snapshot = VBRIL_Insights::snapshot( $settings );
		?>
		<div class="varm-info-grid">
			<div class="varm-info-card">
				<h3><span class="dashicons dashicons-chart-area"></span><?php esc_html_e( 'Review Intelligence Snapshot', 'vanblaisa-review-intelligence-lite' ); ?></h3>
				<p class="varm-snapshot-copy"><?php echo esc_html( $snapshot['copy'] ); ?></p>
				<p><strong><?php echo esc_html( sprintf( '%d/100', (int) $snapshot['score'] ) ); ?></strong> <?php echo esc_html( $snapshot['status'] ); ?></p>
				<table class="varm-info-table varm-snapshot-metrics">
					<tr><td><?php esc_html_e( 'Published reviews', 'vanblaisa-review-intelligence-lite' ); ?></td><td><strong><?php echo esc_html( (string) (int) $snapshot['metrics']['published_reviews'] ); ?></strong></td></tr>
					<tr><td><?php esc_html_e( 'Pending reviews', 'vanblaisa-review-intelligence-lite' ); ?></td><td><strong><?php echo esc_html( (string) (int) $snapshot['metrics']['pending_reviews'] ); ?></strong></td></tr>
					<tr><td><?php esc_html_e( 'Draft reviews', 'vanblaisa-review-intelligence-lite' ); ?></td><td><strong><?php echo esc_html( (string) (int) $snapshot['metrics']['draft_reviews'] ); ?></strong></td></tr>
					<tr><td><?php esc_html_e( 'Average rating', 'vanblaisa-review-intelligence-lite' ); ?></td><td><strong><?php echo esc_html( number_format_i18n( (float) ( $snapshot['metrics']['average_rating'] ?? 0 ), 1 ) ); ?></strong></td></tr>
					<tr><td><?php esc_html_e( 'Eligible for display', 'vanblaisa-review-intelligence-lite' ); ?></td><td><strong><?php echo esc_html( (string) (int) $snapshot['metrics']['published_display_eligible'] ); ?></strong></td></tr>
					<tr><td><?php esc_html_e( 'Moderation backlog', 'vanblaisa-review-intelligence-lite' ); ?></td><td><strong><?php echo esc_html( (string) (int) $snapshot['metrics']['moderation_backlog'] ); ?></strong></td></tr>
				</table>
				<ul class="varm-snapshot-highlights">
					<?php
					foreach ( array_slice( $snapshot['strengths'], 0, 4 ) as $item ) :
						?>
						<li><?php echo esc_html( $item ); ?></li>
					<?php endforeach; ?>
				</ul>
				<p class="description"><?php esc_html_e( 'Scores are deterministic and based only on locally stored WordPress data.', 'vanblaisa-review-intelligence-lite' ); ?></p>
				<details class="varm-snapshot-methodology">
					<summary><?php esc_html_e( 'How this score is calculated', 'vanblaisa-review-intelligence-lite' ); ?></summary>
					<div class="varm-snapshot-methodology__body">
						<table class="varm-info-table">
							<?php foreach ( $snapshot['components'] as $component ) : ?>
								<tr><td><?php echo esc_html( $component['label'] ); ?></td><td><strong><?php echo esc_html( sprintf( '%d/%d', (int) $component['score'], (int) $component['max'] ) ); ?></strong><br><span class="description"><?php echo esc_html( $component['rule'] ); ?></span></td></tr>
							<?php endforeach; ?>
						</table>
					</div>
				</details>
				<ul class="varm-snapshot-actions">
					<li><a href="<?php echo esc_url( $snapshot['links']['moderate'] ); ?>"><?php esc_html_e( 'Moderate pending reviews', 'vanblaisa-review-intelligence-lite' ); ?></a></li>
					<li><a href="<?php echo esc_url( $snapshot['links']['add'] ); ?>"><?php esc_html_e( 'Add a review', 'vanblaisa-review-intelligence-lite' ); ?></a></li>
					<li><a href="<?php echo esc_url( $snapshot['links']['google'] ); ?>"><?php esc_html_e( 'Configure live Google reviews', 'vanblaisa-review-intelligence-lite' ); ?></a></li>
					<li><a href="<?php echo esc_url( $snapshot['links']['builder'] ); ?>"><?php esc_html_e( 'Open Display Builder', 'vanblaisa-review-intelligence-lite' ); ?></a></li>
					<li><a href="<?php echo esc_url( $snapshot['links']['schema'] ); ?>"><?php esc_html_e( 'Open schema settings', 'vanblaisa-review-intelligence-lite' ); ?></a></li>
				</ul>
			</div>
			<div class="varm-info-card" id="vbril-schema-safety">
				<h3><span class="dashicons dashicons-shield"></span><?php esc_html_e( 'Schema Safety Inspector', 'vanblaisa-review-intelligence-lite' ); ?></h3>
				<p class="varm-snapshot-copy"><?php esc_html_e( 'Valid schema does not guarantee that search engines will display a rich result.', 'vanblaisa-review-intelligence-lite' ); ?></p>
				<p><strong><?php echo esc_html( $snapshot['schema']['status'] ); ?></strong></p>
				<table class="varm-info-table">
					<tr><td><?php esc_html_e( 'Schema', 'vanblaisa-review-intelligence-lite' ); ?></td><td><strong><?php echo ! empty( $snapshot['schema']['enabled'] ) ? esc_html__( 'Enabled', 'vanblaisa-review-intelligence-lite' ) : esc_html__( 'Disabled', 'vanblaisa-review-intelligence-lite' ); ?></strong></td></tr>
					<tr><td><?php esc_html_e( 'Eligible published reviews', 'vanblaisa-review-intelligence-lite' ); ?></td><td><strong><?php echo esc_html( (string) (int) $snapshot['schema']['eligible_count'] ); ?></strong></td></tr>
					<tr><td><?php esc_html_e( 'Pending reviews excluded', 'vanblaisa-review-intelligence-lite' ); ?></td><td><strong><?php echo esc_html( (string) (int) $snapshot['schema']['pending_excluded'] ); ?></strong></td></tr>
					<tr><td><?php esc_html_e( 'Draft reviews excluded', 'vanblaisa-review-intelligence-lite' ); ?></td><td><strong><?php echo esc_html( (string) (int) $snapshot['schema']['draft_excluded'] ); ?></strong></td></tr>
					<tr><td><?php esc_html_e( 'Trashed reviews excluded', 'vanblaisa-review-intelligence-lite' ); ?></td><td><strong><?php echo esc_html( (string) (int) $snapshot['schema']['trash_excluded'] ); ?></strong></td></tr>
					<tr><td><?php esc_html_e( 'Reviews excluded by invalid rating', 'vanblaisa-review-intelligence-lite' ); ?></td><td><strong><?php echo esc_html( (string) (int) $snapshot['schema']['invalid_rating_excluded'] ); ?></strong></td></tr>
					<tr><td><?php esc_html_e( 'Demonstration reviews excluded', 'vanblaisa-review-intelligence-lite' ); ?></td><td><strong><?php echo esc_html( (string) (int) $snapshot['schema']['demo_excluded'] ); ?></strong></td></tr>
					<tr><td><?php esc_html_e( 'Required context available', 'vanblaisa-review-intelligence-lite' ); ?></td><td><strong><?php echo ! empty( $snapshot['schema']['context_available'] ) ? esc_html__( 'Yes', 'vanblaisa-review-intelligence-lite' ) : esc_html__( 'No', 'vanblaisa-review-intelligence-lite' ); ?></strong></td></tr>
				</table>
				<p class="description"><?php echo esc_html( $snapshot['schema']['message'] ); ?></p>
				<ul class="varm-snapshot-highlights">
					<?php
					foreach ( array_slice( $snapshot['recommendations'], 0, 4 ) as $item ) :
						?>
						<li><?php echo esc_html( $item ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>
		<?php
	}

	private static function presets(): array {
		return VBRIL_Config::presets();
		/* Legacy definition retained as non-executable history during the RC refactor.
		$shared = array(
			'reviews_per_page'           => 6,
			'min_rating_display'         => 1,
			'display_source'             => 'all',
			'display_orderby'            => 'date',
			'show_reviewer_photo'        => true,
			'show_reviewer_name'         => true,
			'show_date'                  => true,
			'show_google_icon'           => true,
			'show_rating'                => true,
			'show_read_more'             => true,
			'review_excerpt_words'       => 55,
			'style_max_width'            => 1200,
			'style_outer_padding'        => 32,
			'style_equal_height'         => true,
			'style_reviewer_image_size'  => 48,
			'style_reviewer_image_shape' => 'circle',
			'style_reviewer_name_size'   => 15,
			'style_review_text_align'    => 'left',
			'style_star_size'            => 18,
		);
		return array(
			'trust-grid'       => array_merge(
				$shared,
				array(
					'layout'                      => 'grid',
					'cards_desktop'               => 3,
					'cards_tablet'                => 2,
					'cards_mobile'                => 1,
					'style_background_color'      => '#07111f',
					'style_card_background_color' => '#111827',
					'style_text_color'            => '#f8fafc',
					'style_review_text_color'     => '#e7eef6',
					'style_reviewer_name_color'   => '#ffffff',
					'style_border_color'          => '#1f3b57',
					'style_star_color'            => '#f5a623',
					'style_card_radius'           => 18,
					'style_card_shadow'           => true,
					'style_card_gap'              => 24,
					'style_card_padding'          => 24,
					'style_border_width'          => 1,
					'show_quote_marks'            => true,
				)
			),
			'clean-cards'      => array_merge(
				$shared,
				array(
					'layout'                      => 'grid',
					'cards_desktop'               => 2,
					'cards_tablet'                => 2,
					'cards_mobile'                => 1,
					'style_background_color'      => '#f1f5f9',
					'style_card_background_color' => '#ffffff',
					'style_text_color'            => '#1e293b',
					'style_review_text_color'     => '#334155',
					'style_reviewer_name_color'   => '#0f172a',
					'style_border_color'          => '#d7e1ea',
					'style_star_color'            => '#e29b20',
					'style_card_radius'           => 12,
					'style_card_shadow'           => false,
					'style_card_gap'              => 18,
					'style_card_padding'          => 22,
					'style_border_width'          => 1,
					'show_quote_marks'            => false,
				)
			),
			'review-spotlight' => array_merge(
				$shared,
				array(
					'layout'                      => 'carousel',
					'cards_desktop'               => 1,
					'cards_tablet'                => 1,
					'cards_mobile'                => 1,
					'style_background_color'      => '#071a2b',
					'style_card_background_color' => '#0d2942',
					'style_text_color'            => '#f8fbff',
					'style_review_text_color'     => '#f2f8fc',
					'style_reviewer_name_color'   => '#ffffff',
					'style_border_color'          => '#16b8dc',
					'style_star_color'            => '#ffd166',
					'style_card_radius'           => 28,
					'style_card_shadow'           => true,
					'style_card_gap'              => 24,
					'style_card_padding'          => 36,
					'style_border_width'          => 1,
					'style_review_font_size'      => 19,
					'show_quote_marks'            => true,
					'slider_navigation'           => true,
				)
			),
			'carousel'         => array_merge(
				$shared,
				array(
					'layout'                      => 'carousel',
					'cards_desktop'               => 3,
					'cards_tablet'                => 2,
					'cards_mobile'                => 1,
					'style_background_color'      => '#eef8fb',
					'style_card_background_color' => '#ffffff',
					'style_text_color'            => '#17324a',
					'style_review_text_color'     => '#36546d',
					'style_reviewer_name_color'   => '#102f49',
					'style_border_color'          => '#b9dce6',
					'style_star_color'            => '#f2a51f',
					'style_card_radius'           => 16,
					'style_card_shadow'           => true,
					'style_card_gap'              => 16,
					'style_card_padding'          => 20,
					'style_border_width'          => 1,
					'show_quote_marks'            => false,
					'slider_navigation'           => true,
				)
			),
		); */
	}

	public static function builder(): void {
		self::require_admin();
		$s = VBRIL_Config::saved();
		?>
		<div class="wrap varm-admin-wrap" id="vbril-builder">
			<?php
			self::header( __( 'Display Builder', 'vanblaisa-review-intelligence-lite' ), __( 'Design with the same commercial-quality renderer used by your public shortcode.', 'vanblaisa-review-intelligence-lite' ) );
			self::nav( 'builder' );
			?>
			<div id="vbril-notice" class="notice inline" role="status" aria-live="polite" hidden></div>
			<div class="varm-display-builder">
				<div class="varm-display-builder__intro"><div><p class="varm-eyebrow"><?php esc_html_e( 'Visual display workspace', 'vanblaisa-review-intelligence-lite' ); ?></p><h2><?php esc_html_e( 'Create a polished trust section', 'vanblaisa-review-intelligence-lite' ); ?></h2><p><?php esc_html_e( 'The saved preset, colours, spacing, typography, responsive columns and slider styling apply to both local and connected Google review displays.', 'vanblaisa-review-intelligence-lite' ); ?></p></div><div class="varm-display-builder__shortcode"><span><?php esc_html_e( 'Public shortcodes', 'vanblaisa-review-intelligence-lite' ); ?></span><code>[vanblaisa_reviews]</code><code>[vanblaisa_google_reviews]</code></div></div>
				<div class="varm-lite-builder-actions"><span id="vbril-dirty" role="status"><?php esc_html_e( 'Saved', 'vanblaisa-review-intelligence-lite' ); ?></span><button type="button" class="button" id="vbril-reset-preset"><?php esc_html_e( 'Reset to Preset', 'vanblaisa-review-intelligence-lite' ); ?></button><button type="button" class="button" id="vbril-reset"><?php esc_html_e( 'Reset to Saved', 'vanblaisa-review-intelligence-lite' ); ?></button><button type="button" class="button" id="vbril-copy"><?php esc_html_e( 'Copy Shortcode', 'vanblaisa-review-intelligence-lite' ); ?></button><button type="button" class="button button-primary" id="vbril-save"><?php esc_html_e( 'Save Display', 'vanblaisa-review-intelligence-lite' ); ?></button></div>
				<div class="varm-display-builder__grid">
					<form id="vbril-controls">
						<?php self::builder_section_start( __( 'Preset and review selection', 'vanblaisa-review-intelligence-lite' ), true ); ?>
						<div class="varm-lite-preset-switch">
						<?php
						foreach ( array(
							'trust-grid'       => array( 'Trust Grid', 'Card' ),
							'clean-cards'      => array( 'Clean Cards', 'Card' ),
							'review-spotlight' => array( 'Review Spotlight', 'Slider' ),
							'carousel'         => array( 'Compact Carousel', 'Slider' ),
						) as $id => $preset ) :
							?>
							<label><input type="radio" name="display_preset" value="<?php echo esc_attr( $id ); ?>" <?php checked( $s['display_preset'], $id ); ?>><span><strong><?php echo esc_html( $preset[0] ); ?></strong><small><?php echo esc_html( $preset[1] ); ?></small></span></label><?php endforeach; ?></div>
						<?php
						self::select(
							'display_source',
							__( 'Review Source', 'vanblaisa-review-intelligence-lite' ),
							array(
								'all'     => 'All sources',
								'manual'  => 'Manual',
								'website' => 'Website submissions',
							),
							$s['display_source']
						);
						self::number( 'reviews_per_page', __( 'Number of Reviews', 'vanblaisa-review-intelligence-lite' ), $s['reviews_per_page'], 1, 100 );
						self::select(
							'min_rating_display',
							__( 'Minimum Rating', 'vanblaisa-review-intelligence-lite' ),
							array(
								1 => '1 star and above',
								2 => '2 stars and above',
								3 => '3 stars and above',
								4 => '4 stars and above',
								5 => '5 stars only',
							),
							$s['min_rating_display']
						);
						self::select(
							'display_orderby',
							__( 'Sort Order', 'vanblaisa-review-intelligence-lite' ),
							array(
								'date'   => 'Newest first',
								'rating' => 'Highest rating',
								'rand'   => 'Random',
							),
							$s['display_orderby']
						);
						self::builder_section_end();
						?>

						<?php self::builder_section_start( __( 'Reviewer and review content', 'vanblaisa-review-intelligence-lite' ) ); ?><div class="varm-toggle-grid">
						<?php
						foreach ( array(
							'show_reviewer_photo' => 'Reviewer image',
							'show_reviewer_name'  => 'Reviewer name',
							'show_date'           => 'Review date',
							'show_google_icon'    => 'Source badge',
							'show_rating'         => 'Star rating',
							'show_read_more'      => 'Read full review',
							'show_quote_marks'    => 'Quote marks',
						) as $key => $label ) :
							?>
							<label><input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="1" <?php checked( ! empty( $s[ $key ] ) ); ?>><?php echo esc_html( $label ); ?></label><?php endforeach; ?></div>
							<?php
							self::number( 'review_excerpt_words', __( 'Review Text Word Limit', 'vanblaisa-review-intelligence-lite' ), $s['review_excerpt_words'], 20, 180 );
							self::number( 'style_reviewer_image_size', __( 'Reviewer Image Size', 'vanblaisa-review-intelligence-lite' ), $s['style_reviewer_image_size'], 32, 96 );
							self::select(
								'style_reviewer_image_shape',
								__( 'Reviewer Image Shape', 'vanblaisa-review-intelligence-lite' ),
								array(
									'circle'  => 'Circle',
									'rounded' => 'Rounded',
									'square'  => 'Square',
								),
								$s['style_reviewer_image_shape']
							);
							?>
							<p class="description"><?php esc_html_e( 'Visual settings apply to both sources. Local-only visibility controls cannot hide Google-required author attribution, source attribution or alter Google review text.', 'vanblaisa-review-intelligence-lite' ); ?></p>
							<?php
							self::builder_section_end();
							?>

						<?php self::builder_section_start( __( 'Container and cards', 'vanblaisa-review-intelligence-lite' ) ); ?><div class="varm-lite-colour-grid">
						<?php
						self::colour( 'style_background_color', __( 'Section Background', 'vanblaisa-review-intelligence-lite' ), $s['style_background_color'] );
						self::colour( 'style_card_background_color', __( 'Card Background', 'vanblaisa-review-intelligence-lite' ), $s['style_card_background_color'] );
						self::colour( 'style_border_color', __( 'Border Colour', 'vanblaisa-review-intelligence-lite' ), $s['style_border_color'] );
						?>
						</div>
						<?php
						self::number( 'style_max_width', __( 'Maximum Content Width', 'vanblaisa-review-intelligence-lite' ), $s['style_max_width'], 320, 1800 );
						self::number( 'style_outer_padding', __( 'Outer Padding', 'vanblaisa-review-intelligence-lite' ), $s['style_outer_padding'], 0, 96 );
						self::number( 'style_card_padding', __( 'Card Padding', 'vanblaisa-review-intelligence-lite' ), $s['style_card_padding'], 12, 64 );
						self::number( 'style_card_gap', __( 'Card Gap', 'vanblaisa-review-intelligence-lite' ), $s['style_card_gap'], 0, 64 );
						self::number( 'style_border_width', __( 'Border Width', 'vanblaisa-review-intelligence-lite' ), $s['style_border_width'], 0, 6 );
						self::number( 'style_card_radius', __( 'Border Radius', 'vanblaisa-review-intelligence-lite' ), $s['style_card_radius'], 0, 48 );
						?>
<div class="varm-toggle-grid"><label><input type="checkbox" name="style_card_shadow" value="1" <?php checked( ! empty( $s['style_card_shadow'] ) ); ?>><?php esc_html_e( 'Card shadow', 'vanblaisa-review-intelligence-lite' ); ?></label><label><input type="checkbox" name="style_equal_height" value="1" <?php checked( ! empty( $s['style_equal_height'] ) ); ?>><?php esc_html_e( 'Equal card heights', 'vanblaisa-review-intelligence-lite' ); ?></label></div><?php self::builder_section_end(); ?>

						<?php
						self::builder_section_start( __( 'Typography and rating', 'vanblaisa-review-intelligence-lite' ) );
						self::number( 'style_reviewer_name_size', __( 'Reviewer Name Size', 'vanblaisa-review-intelligence-lite' ), $s['style_reviewer_name_size'], 12, 24 );
						self::number( 'style_review_font_size', __( 'Review Text Size', 'vanblaisa-review-intelligence-lite' ), $s['style_review_font_size'], 12, 24 );
						self::select(
							'style_review_text_align',
							__( 'Review Text Alignment', 'vanblaisa-review-intelligence-lite' ),
							array(
								'left'   => 'Left',
								'center' => 'Centre',
								'right'  => 'Right',
							),
							$s['style_review_text_align']
						);
						self::number( 'style_star_size', __( 'Star Size', 'vanblaisa-review-intelligence-lite' ), $s['style_star_size'], 12, 32 );
						?>
						<div class="varm-lite-colour-grid">
						<?php
						self::colour( 'style_text_color', __( 'Base Text Colour', 'vanblaisa-review-intelligence-lite' ), $s['style_text_color'] );
						self::colour( 'style_muted_text_color', __( 'Muted Text Colour', 'vanblaisa-review-intelligence-lite' ), $s['style_muted_text_color'] );
						self::colour( 'style_reviewer_name_color', __( 'Reviewer Name Colour', 'vanblaisa-review-intelligence-lite' ), $s['style_reviewer_name_color'] );
						self::colour( 'style_review_text_color', __( 'Review Text Colour', 'vanblaisa-review-intelligence-lite' ), $s['style_review_text_color'] );
						self::colour( 'style_star_color', __( 'Star Colour', 'vanblaisa-review-intelligence-lite' ), $s['style_star_color'] );
						?>
</div><?php self::builder_section_end(); ?>

						<?php
						self::builder_section_start( __( 'Responsive, slider and submission form', 'vanblaisa-review-intelligence-lite' ) );
						self::number( 'cards_desktop', __( 'Desktop Items', 'vanblaisa-review-intelligence-lite' ), $s['cards_desktop'], 1, 6 );
						self::number( 'cards_tablet', __( 'Tablet Items', 'vanblaisa-review-intelligence-lite' ), $s['cards_tablet'], 1, 4 );
						self::number( 'cards_mobile', __( 'Mobile Items', 'vanblaisa-review-intelligence-lite' ), $s['cards_mobile'], 1, 2 );
						?>
						<div class="varm-toggle-grid"><label><input type="checkbox" name="slider_navigation" value="1" <?php checked( ! empty( $s['slider_navigation'] ) ); ?>><?php esc_html_e( 'Slider navigation', 'vanblaisa-review-intelligence-lite' ); ?></label></div>
						<?php
						self::select(
							'review_form_placement',
							__( 'Public Form Placement', 'vanblaisa-review-intelligence-lite' ),
							array(
								'hidden' => 'Hidden',
								'above'  => 'Above reviews',
								'below'  => 'Below reviews',
							),
							$s['review_form_placement']
						);
						self::text( 'website_review_form_heading', __( 'Form Heading', 'vanblaisa-review-intelligence-lite' ), $s['website_review_form_heading'], 120 );
						self::text( 'website_review_form_intro', __( 'Form Introduction', 'vanblaisa-review-intelligence-lite' ), $s['website_review_form_intro'], 300 );
						self::text( 'website_review_field_help_text', __( 'Review Field Helper Text', 'vanblaisa-review-intelligence-lite' ), $s['website_review_field_help_text'] ? $s['website_review_field_help_text'] : __( 'Share your experience below. Your review will be submitted for moderation.', 'vanblaisa-review-intelligence-lite' ), 300 );
						self::text( 'website_review_button_label', __( 'Submit Button Label', 'vanblaisa-review-intelligence-lite' ), $s['website_review_button_label'], 80 );
						?>
						<div class="varm-toggle-grid"><label><input type="checkbox" name="review_form_show_email" value="1" <?php checked( ! empty( $s['review_form_show_email'] ) ); ?>><?php esc_html_e( 'Optional email field', 'vanblaisa-review-intelligence-lite' ); ?></label><label><input type="checkbox" name="review_form_match_display" value="1" <?php checked( ! empty( $s['review_form_match_display'] ) ); ?>><?php esc_html_e( 'Match display styling', 'vanblaisa-review-intelligence-lite' ); ?></label></div><p class="description"><?php esc_html_e( 'The embedded form appears only when public submissions are enabled in Settings.', 'vanblaisa-review-intelligence-lite' ); ?></p><?php self::builder_section_end(); ?>

						<?php
						self::builder_section_start( __( 'Empty review state', 'vanblaisa-review-intelligence-lite' ) );
						self::select(
							'empty_state_mode',
							__( 'When no reviews are available', 'vanblaisa-review-intelligence-lite' ),
							array(
								'message' => __( 'Display a message', 'vanblaisa-review-intelligence-lite' ),
								'button'  => __( 'Display a message and CTA button', 'vanblaisa-review-intelligence-lite' ),
								'form'    => __( 'Display a message and review form', 'vanblaisa-review-intelligence-lite' ),
								'hidden'  => __( 'Hide the empty review block', 'vanblaisa-review-intelligence-lite' ),
							),
							$s['empty_state_mode']
						);
						self::text( 'empty_state_heading', __( 'Empty-state Heading', 'vanblaisa-review-intelligence-lite' ), $s['empty_state_heading'], 120 );
						self::textarea( 'empty_state_message', __( 'Empty-state Message', 'vanblaisa-review-intelligence-lite' ), $s['empty_state_message'], 500 );
						self::text( 'empty_state_button_label', __( 'CTA Button Label', 'vanblaisa-review-intelligence-lite' ), $s['empty_state_button_label'], 80 );
						self::text( 'empty_state_button_url', __( 'CTA Button URL', 'vanblaisa-review-intelligence-lite' ), $s['empty_state_button_url'], 500 );
						?>
						<p class="description"><?php esc_html_e( 'This fallback is used by both the local review shortcode and Google Connected Reviews when no displayable reviews are available. CTA mode requires a full HTTPS URL or a page anchor such as #leave-a-review. Form mode requires the moderated public form to be enabled under Settings.', 'vanblaisa-review-intelligence-lite' ); ?></p>
						<?php self::builder_section_end(); ?>
					</form>
					<aside class="varm-live-preview-panel" aria-label="<?php esc_attr_e( 'Live review design preview', 'vanblaisa-review-intelligence-lite' ); ?>">
						<div class="varm-live-preview-panel__header">
							<div><p class="varm-eyebrow"><?php esc_html_e( 'Isolated frontend renderer', 'vanblaisa-review-intelligence-lite' ); ?></p><h3><?php esc_html_e( 'Live review block', 'vanblaisa-review-intelligence-lite' ); ?></h3></div>
							<div class="varm-lite-preview-tools">
								<label for="vbril-preview-content"><?php esc_html_e( 'Preview content', 'vanblaisa-review-intelligence-lite' ); ?></label>
								<select id="vbril-preview-content">
									<option value="actual"><?php esc_html_e( 'Published local reviews', 'vanblaisa-review-intelligence-lite' ); ?></option>
									<option value="sample"><?php esc_html_e( 'Sample local reviews', 'vanblaisa-review-intelligence-lite' ); ?></option>
									<option value="google"><?php esc_html_e( 'Sample Google reviews', 'vanblaisa-review-intelligence-lite' ); ?></option>
									<option value="empty"><?php esc_html_e( 'Empty state', 'vanblaisa-review-intelligence-lite' ); ?></option>
								</select>
								<div class="varm-lite-devices" role="group" aria-label="<?php esc_attr_e( 'Preview width', 'vanblaisa-review-intelligence-lite' ); ?>"><button type="button" class="button" data-width="desktop" aria-pressed="false" aria-label="<?php esc_attr_e( 'Desktop preview', 'vanblaisa-review-intelligence-lite' ); ?>"><span class="dashicons dashicons-desktop"></span></button><button type="button" class="button" data-width="tablet" aria-pressed="false" aria-label="<?php esc_attr_e( 'Tablet preview', 'vanblaisa-review-intelligence-lite' ); ?>"><span class="dashicons dashicons-tablet"></span></button><button type="button" class="button" data-width="mobile" aria-pressed="false" aria-label="<?php esc_attr_e( 'Mobile preview', 'vanblaisa-review-intelligence-lite' ); ?>"><span class="dashicons dashicons-smartphone"></span></button></div>
							</div>
						</div>
						<p class="varm-preview-parity-note"><?php esc_html_e( 'The preview runs inside an isolated browser frame with the exact public CSS, JavaScript and responsive viewport rules.', 'vanblaisa-review-intelligence-lite' ); ?></p>
						<div class="varm-lite-preview-stage"><iframe id="vbril-preview" title="<?php esc_attr_e( 'Public review display preview', 'vanblaisa-review-intelligence-lite' ); ?>" sandbox="allow-forms allow-same-origin allow-scripts"></iframe></div>
						<template id="vbril-preview-template"><?php echo wp_kses( VBRIL_Frontend::preview( $s, 'actual' ), VBRIL_Frontend::allowed_html() ); ?></template>
					</aside>
				</div>
			</div>
		</div>
		<?php
	}

	private static function builder_section_start( string $title, bool $open = false ): void {

		?>
	<details class="varm-control-card varm-builder-section" <?php echo $open ? 'open' : ''; ?>><summary><?php echo esc_html( $title ); ?></summary><div class="varm-builder-section__body">
		<?php
	}
	private static function builder_section_end(): void {

		?>
	</div></details>
		<?php
	}

	private static function select( string $name, string $label, array $options, mixed $current ): void {

		?>
	<div class="varm-control-row"><label for="vbril-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label><select id="vbril-<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>">
		<?php
		foreach ( $options as $value => $text ) :
			?>
		<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( (string) $current, (string) $value ); ?>><?php echo esc_html( $text ); ?></option><?php endforeach; ?></select></div>
		<?php
	}
	private static function number( string $name, string $label, mixed $value, int $min, int $max ): void {

		?>
	<div class="varm-control-row"><label for="vbril-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label><input id="vbril-<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>" type="number" min="<?php echo esc_attr( (string) $min ); ?>" max="<?php echo esc_attr( (string) $max ); ?>" value="<?php echo esc_attr( (string) $value ); ?>"></div>
		<?php
	}
	private static function colour( string $name, string $label, string $value ): void {

		?>
	<div class="varm-control-row"><label for="vbril-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label><input id="vbril-<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>" type="color" value="<?php echo esc_attr( $value ); ?>"></div>
		<?php
	}
	private static function text( string $name, string $label, string $value, int $maxlength ): void {

		?>
	<div class="varm-control-row"><label for="vbril-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label><input id="vbril-<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>" type="text" maxlength="<?php echo esc_attr( (string) $maxlength ); ?>" value="<?php echo esc_attr( $value ); ?>"></div>
		<?php
	}

	private static function textarea( string $name, string $label, string $value, int $maxlength ): void {

		?>
	<div class="varm-control-row varm-control-row--textarea"><label for="vbril-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label><textarea id="vbril-<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>" maxlength="<?php echo esc_attr( (string) $maxlength ); ?>" rows="4"><?php echo esc_textarea( $value ); ?></textarea></div>
		<?php
	}

	public static function preview(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'vanblaisa-review-intelligence-lite' ) ), 403 );
		}
		check_ajax_referer( 'vbril_builder', 'nonce' );
		$resolved      = VBRIL_Config::preview( self::builder_input( $_POST ) );
		$content_state = sanitize_key( wp_unslash( $_POST['preview_content'] ?? 'actual' ) );
		$content_state = in_array( $content_state, array( 'actual', 'sample', 'google', 'empty' ), true ) ? $content_state : 'actual';
		$html          = 'google' === $content_state
			? VBRIL_Google::preview( $resolved )
			: VBRIL_Frontend::preview( $resolved, $content_state );
		wp_send_json_success( array( 'html' => $html ) ); }
	public static function save_builder(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'vanblaisa-review-intelligence-lite' ) ), 403 );
		}
		check_ajax_referer( 'vbril_builder', 'nonce' );
		$input     = self::builder_input( $_POST );
		$resolved  = VBRIL_Config::preview( $input );
		$persisted = VBRIL_Config::persist( $resolved );
		if ( is_wp_error( $persisted ) ) {
			wp_send_json_error( array( 'message' => $persisted->get_error_message() ), 500 );
		}
		if ( class_exists( 'VBRIL_Insights' ) ) {
			VBRIL_Insights::invalidate();
		}
		wp_send_json_success(
			array(
				'message'   => __( 'Display saved and verified.', 'vanblaisa-review-intelligence-lite' ),
				'config'    => $persisted,
				'persisted' => true,
				'revision'  => VBRIL_Config::revision(),
			)
		); }
	private static function builder_input( array $input ): array {
		$preset         = sanitize_key( wp_unslash( $input['display_preset'] ?? 'trust-grid' ) );
		$preset         = in_array( $preset, array( 'trust-grid', 'clean-cards', 'review-spotlight', 'carousel' ), true ) ? $preset : 'trust-grid';
		$source         = sanitize_key( wp_unslash( $input['display_source'] ?? 'all' ) );
		$order          = sanitize_key( wp_unslash( $input['display_orderby'] ?? 'date' ) );
		$shape          = sanitize_key( wp_unslash( $input['style_reviewer_image_shape'] ?? 'circle' ) );
		$align          = sanitize_key( wp_unslash( $input['style_review_text_align'] ?? 'left' ) );
		$form_placement = sanitize_key( wp_unslash( $input['review_form_placement'] ?? 'hidden' ) );
		$empty_mode     = sanitize_key( wp_unslash( $input['empty_state_mode'] ?? 'message' ) );
		$empty_url_raw  = trim( sanitize_text_field( wp_unslash( $input['empty_state_button_url'] ?? '' ) ) );
		if ( str_starts_with( $empty_url_raw, '#' ) ) {
			$empty_fragment = preg_replace( '/[^A-Za-z0-9_:\-.]/', '', substr( $empty_url_raw, 1 ) );
			$empty_url      = $empty_fragment ? '#' . $empty_fragment : '';
		} else {
			$empty_url = esc_url_raw( $empty_url_raw, array( 'http', 'https' ) );
		}
		$colour         = static fn( string $key, string $fallback ): string => sanitize_hex_color( wp_unslash( $input[ $key ] ?? '' ) ) ? sanitize_hex_color( wp_unslash( $input[ $key ] ?? '' ) ) : $fallback;
		$bounded        = static fn( string $key, int $fallback, int $min, int $max ): int => max( $min, min( $max, absint( $input[ $key ] ?? $fallback ) ) );
		return array(
			'display_preset'              => $preset,
			'layout'                      => in_array( $preset, array( 'review-spotlight', 'carousel' ), true ) ? 'carousel' : 'grid',
			'display_source'              => in_array( $source, array( 'all', 'manual', 'website' ), true ) ? $source : 'all',
			'reviews_per_page'            => $bounded( 'reviews_per_page', 6, 1, 100 ),
			'min_rating_display'          => $bounded( 'min_rating_display', 1, 1, 5 ),
			'display_orderby'             => in_array( $order, array( 'date', 'rating', 'rand' ), true ) ? $order : 'date',
			'show_reviewer_photo'         => ! empty( $input['show_reviewer_photo'] ),
			'show_reviewer_name'          => ! empty( $input['show_reviewer_name'] ),
			'show_date'                   => ! empty( $input['show_date'] ),
			'show_google_icon'            => ! empty( $input['show_google_icon'] ),
			'show_rating'                 => ! empty( $input['show_rating'] ),
			'show_read_more'              => ! empty( $input['show_read_more'] ),
			'show_quote_marks'            => ! empty( $input['show_quote_marks'] ),
			'review_excerpt_words'        => $bounded( 'review_excerpt_words', 55, 20, 180 ),
			'style_background_color'      => $colour( 'style_background_color', '#07111f' ),
			'style_card_background_color' => $colour( 'style_card_background_color', '#111827' ),
			'style_text_color'            => $colour( 'style_text_color', '#f8fafc' ),
			'style_muted_text_color'      => $colour( 'style_muted_text_color', '#94a3b8' ),
			'style_star_color'            => $colour( 'style_star_color', '#f5a623' ),
			'style_border_color'          => $colour( 'style_border_color', '#1f3b57' ),
			'style_reviewer_name_color'   => $colour( 'style_reviewer_name_color', '#f8fafc' ),
			'style_review_text_color'     => $colour( 'style_review_text_color', '#f8fafc' ),
			'style_max_width'             => $bounded( 'style_max_width', 1200, 320, 1800 ),
			'style_outer_padding'         => $bounded( 'style_outer_padding', 32, 0, 96 ),
			'style_card_padding'          => $bounded( 'style_card_padding', 24, 12, 64 ),
			'style_card_gap'              => $bounded( 'style_card_gap', 24, 0, 64 ),
			'style_border_width'          => $bounded( 'style_border_width', 1, 0, 6 ),
			'style_card_radius'           => $bounded( 'style_card_radius', 18, 0, 48 ),
			'style_card_shadow'           => ! empty( $input['style_card_shadow'] ),
			'style_equal_height'          => ! empty( $input['style_equal_height'] ),
			'style_reviewer_image_size'   => $bounded( 'style_reviewer_image_size', 48, 32, 96 ),
			'style_reviewer_image_shape'  => in_array( $shape, array( 'circle', 'rounded', 'square' ), true ) ? $shape : 'circle',
			'style_reviewer_name_size'    => $bounded( 'style_reviewer_name_size', 15, 12, 24 ),
			'style_review_font_size'      => $bounded( 'style_review_font_size', 16, 12, 24 ),
			'style_review_text_align'     => in_array( $align, array( 'left', 'center', 'right' ), true ) ? $align : 'left',
			'style_star_size'             => $bounded( 'style_star_size', 18, 12, 32 ),
			'cards_desktop'               => $bounded( 'cards_desktop', 3, 1, 6 ),
			'cards_tablet'                => $bounded( 'cards_tablet', 2, 1, 4 ),
			'cards_mobile'                => $bounded( 'cards_mobile', 1, 1, 2 ),
			'slider_navigation'           => ! empty( $input['slider_navigation'] ),
			'review_form_placement'       => in_array( $form_placement, array( 'hidden', 'above', 'below' ), true ) ? $form_placement : 'hidden',
			'website_review_form_heading'   => mb_substr( sanitize_text_field( wp_unslash( $input['website_review_form_heading'] ?? '' ) ), 0, 120 ),
			'website_review_form_intro'     => mb_substr( sanitize_text_field( wp_unslash( $input['website_review_form_intro'] ?? '' ) ), 0, 300 ),
			'website_review_field_help_text' => mb_substr( sanitize_text_field( wp_unslash( $input['website_review_field_help_text'] ?? '' ) ), 0, 300 ),
			'website_review_button_label'   => mb_substr( sanitize_text_field( wp_unslash( $input['website_review_button_label'] ?? '' ) ), 0, 80 ),
			'review_form_show_email'      => ! empty( $input['review_form_show_email'] ),
			'review_form_match_display'   => ! empty( $input['review_form_match_display'] ),
			'empty_state_mode'             => in_array( $empty_mode, array( 'hidden', 'message', 'button', 'form' ), true ) ? $empty_mode : 'message',
			'empty_state_heading'          => mb_substr( sanitize_text_field( wp_unslash( $input['empty_state_heading'] ?? '' ) ), 0, 120 ),
			'empty_state_message'          => mb_substr( sanitize_textarea_field( wp_unslash( $input['empty_state_message'] ?? '' ) ), 0, 500 ),
			'empty_state_button_label'     => mb_substr( sanitize_text_field( wp_unslash( $input['empty_state_button_label'] ?? '' ) ), 0, 80 ),
			'empty_state_button_url'       => $empty_url,
		);
	}

	public static function settings(): void {
		self::require_admin();
		$s = wp_parse_args( get_option( 'varm_settings', array() ), vbril_defaults() );
		?>
	<div class="wrap varm-admin-wrap">
		<?php
		self::header( __( 'Review Settings', 'vanblaisa-review-intelligence-lite' ), __( 'Collection, schema and data-retention controls', 'vanblaisa-review-intelligence-lite' ) );
		self::nav( 'settings' );
		?>
		<div class="varm-info-card">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="vbril_save_settings">
				<?php wp_nonce_field( 'vbril_save_settings' ); ?>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Public review form', 'vanblaisa-review-intelligence-lite' ); ?></th>
						<td>
							<label><input type="checkbox" name="public_form" value="1" <?php checked( $s['show_website_review_button'] ); ?>><?php esc_html_e( 'Enable the moderated public form', 'vanblaisa-review-intelligence-lite' ); ?></label>
							<p class="description"><?php esc_html_e( 'Disabled by default. Accepted submissions remain pending until an administrator approves them.', 'vanblaisa-review-intelligence-lite' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Schema Safety', 'vanblaisa-review-intelligence-lite' ); ?></th>
						<td>
							<?php $schema = VBRIL_Insights::snapshot( $s )['schema']; ?>
							<div class="varm-schema-safety">
								<label class="varm-schema-safety__toggle" for="vbril-review-schema"><input type="checkbox" id="vbril-review-schema" name="schema" value="1" aria-describedby="vbril-review-schema-help" <?php checked( ! empty( $schema['enabled'] ) ); ?>><?php esc_html_e( 'Output review structured data (JSON-LD) for published local reviews', 'vanblaisa-review-intelligence-lite' ); ?></label>
								<p class="description" id="vbril-review-schema-help"><?php esc_html_e( 'Off by default on new installations. When on, Lite adds Review markup for your own published, moderated reviews where they are displayed. It helps search engines read the reviews on your page. Google generally does not show review stars for reviews a business publishes about itself, so turning this on does not make your site eligible for star ratings in search results. Google reviews and demonstration reviews are never included.', 'vanblaisa-review-intelligence-lite' ); ?></p>
								<div class="varm-schema-safety__grid">
									<div><span><?php esc_html_e( 'Current schema status', 'vanblaisa-review-intelligence-lite' ); ?></span><strong><?php echo esc_html( $schema['status'] ); ?></strong></div>
									<div><span><?php esc_html_e( 'Eligible published reviews', 'vanblaisa-review-intelligence-lite' ); ?></span><strong><?php echo esc_html( (string) (int) $schema['eligible_count'] ); ?></strong></div>
									<div><span><?php esc_html_e( 'Pending review exclusions', 'vanblaisa-review-intelligence-lite' ); ?></span><strong><?php echo esc_html( (string) (int) $schema['pending_excluded'] ); ?></strong></div>
									<div><span><?php esc_html_e( 'Draft review exclusions', 'vanblaisa-review-intelligence-lite' ); ?></span><strong><?php echo esc_html( (string) (int) $schema['draft_excluded'] ); ?></strong></div>
									<div><span><?php esc_html_e( 'Trashed review exclusions', 'vanblaisa-review-intelligence-lite' ); ?></span><strong><?php echo esc_html( (string) (int) $schema['trash_excluded'] ); ?></strong></div>
									<div><span><?php esc_html_e( 'Invalid-rating exclusions', 'vanblaisa-review-intelligence-lite' ); ?></span><strong><?php echo esc_html( (string) (int) $schema['invalid_rating_excluded'] ); ?></strong></div>
								</div>
								<p class="description"><?php esc_html_e( 'Valid schema does not guarantee that search engines will display a rich result.', 'vanblaisa-review-intelligence-lite' ); ?></p>
								<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=vbril#vbril-schema-safety' ) ); ?>"><?php esc_html_e( 'View Schema Safety Inspector', 'vanblaisa-review-intelligence-lite' ); ?></a></p>
								<p class="description"><?php esc_html_e( 'Output review JSON-LD only when real published reviews are rendered.', 'vanblaisa-review-intelligence-lite' ); ?></p>
							</div>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Delete data on uninstall', 'vanblaisa-review-intelligence-lite' ); ?></th>
						<td><label><input type="checkbox" name="delete_data" value="1" <?php checked( $s['delete_data_on_uninstall'] ); ?>><?php esc_html_e( 'Permanently delete Lite-owned local reviews and Lite settings only when Lite is uninstalled', 'vanblaisa-review-intelligence-lite' ); ?></label></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div></div>
		<?php
	}
	public static function save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'vanblaisa-review-intelligence-lite' ) );
		} check_admin_referer( 'vbril_save_settings' );
		$s                                     = get_option( 'varm_settings', array() );
		$s                                     = is_array( $s ) ? $s : array();
		$s['show_website_review_button']       = ! empty( $_POST['public_form'] );
		$s['website_reviews_require_approval'] = true;
		$s['delete_data_on_uninstall']         = ! empty( $_POST['delete_data'] );
		update_option( 'varm_settings', $s );
		// Lite-owned switch; the shared `schema_mode` is left for the Pro edition's business schema.
		VBRIL_Config::set_review_schema( ! empty( $_POST['schema'] ) );
		if ( class_exists( 'VBRIL_Insights' ) ) {
			VBRIL_Insights::invalidate();
		}
		wp_safe_redirect( admin_url( 'admin.php?page=vbril-settings&updated=1' ) );
		exit; }
	public static function save_google(): void {
		if ( ! current_user_can( VBRIL_ADMIN_CAPABILITY ) ) {
			wp_die( esc_html__( 'Permission denied.', 'vanblaisa-review-intelligence-lite' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'vbril_save_google' );
		$current = VBRIL_Google::settings();
		$key     = sanitize_text_field( wp_unslash( $_POST['browser_api_key'] ?? '' ) );
		if ( ! empty( $_POST['clear_browser_api_key'] ) ) {
			$key = '';
		} elseif ( '' === $key ) {
			$key = (string) $current['browser_api_key'];
		}
		$input = array(
			'enabled'                  => ! empty( $_POST['enabled'] ),
			'browser_api_key'          => $key,
			'place_id'                 => sanitize_text_field( wp_unslash( $_POST['place_id'] ?? '' ) ),
			'load_mode'                => sanitize_key( wp_unslash( $_POST['load_mode'] ?? 'click' ) ),
			'automatic_load_confirmed' => ! empty( $_POST['automatic_load_confirmed'] ),
			'local_label'              => sanitize_text_field( wp_unslash( $_POST['local_label'] ?? '' ) ),
		);
		$settings = VBRIL_Google::sanitize_settings( $input, false );
		update_option( VBRIL_Google::OPTION, $settings, false );
		self::flash( 'google_saved', 1 );
		wp_safe_redirect( admin_url( 'admin.php?page=vbril-google' ) );
		exit;
	}

	/** Store a one-time admin notice value for the current user. */
	public static function flash( string $key, $value ): void {
		set_transient( 'vbril_flash_' . get_current_user_id() . '_' . sanitize_key( $key ), $value, 5 * MINUTE_IN_SECONDS );
	}

	/** Read and clear a one-time admin notice value for the current user. Returns null when absent. */
	private static function take_flash( string $key ) {
		$name  = 'vbril_flash_' . get_current_user_id() . '_' . sanitize_key( $key );
		$value = get_transient( $name );
		if ( false === $value ) {
			return null;
		}
		delete_transient( $name );
		return $value;
	}

	public static function google(): void {
		self::require_admin();
		$s            = VBRIL_Google::settings();
		$legacy_count = VBRIL_Google::legacy_count();
		?>
		<div class="wrap varm-admin-wrap">
		<?php
		self::header( __( 'Google Connected Reviews', 'vanblaisa-review-intelligence-lite' ), __( 'Display Google Maps reviews live without importing or storing the review payload in WordPress', 'vanblaisa-review-intelligence-lite' ) );
		self::nav( 'google' );
		if ( self::take_flash( 'google_saved' ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Google Connected Reviews settings saved.', 'vanblaisa-review-intelligence-lite' ) . '</p></div>';
		}
		$purged = self::take_flash( 'legacy_purged' );
		if ( null !== $purged ) {
			$purged = absint( $purged );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( /* translators: %d: number of deleted records. */ _n( '%d legacy Lite Google record permanently deleted.', '%d legacy Lite Google records permanently deleted.', $purged, 'vanblaisa-review-intelligence-lite' ), $purged ) ) . '</p></div>';
		}
		?>
		<div class="varm-info-grid">
			<div class="varm-info-card">
				<h3><?php esc_html_e( 'Live Google review display', 'vanblaisa-review-intelligence-lite' ); ?></h3>
				<div class="notice notice-info inline"><p><?php esc_html_e( 'This feature retrieves reviews directly in the visitor’s browser through Google Maps. WordPress stores only your configuration and Place ID—not Google review text, ratings, authors, dates, links or response payloads.', 'vanblaisa-review-intelligence-lite' ); ?></p></div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="vbril_save_google">
					<?php wp_nonce_field( 'vbril_save_google' ); ?>
					<p><label><input type="checkbox" name="enabled" value="1" <?php checked( ! empty( $s['enabled'] ) ); ?>> <?php esc_html_e( 'Enable Google Connected Reviews', 'vanblaisa-review-intelligence-lite' ); ?></label></p>
					<div class="varm-control-row"><label for="vbril-google-key"><?php esc_html_e( 'Google Maps browser API key', 'vanblaisa-review-intelligence-lite' ); ?></label><input id="vbril-google-key" name="browser_api_key" type="password" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( empty( $s['browser_api_key'] ) ? __( 'Not saved', 'vanblaisa-review-intelligence-lite' ) : __( 'Saved — leave blank to keep', 'vanblaisa-review-intelligence-lite' ) ); ?>"><p class="description"><?php esc_html_e( 'This browser key is included in the page markup on pages containing the configured shortcode and is used only if Google reviews are loaded. Restrict it to this site’s authorised HTTP referrers and only the Google APIs required for Maps JavaScript Places.', 'vanblaisa-review-intelligence-lite' ); ?></p></div>
					<p><label><input type="checkbox" name="clear_browser_api_key" value="1"> <?php esc_html_e( 'Remove saved browser key', 'vanblaisa-review-intelligence-lite' ); ?></label></p>
					<div class="varm-control-row"><label for="vbril-place-id"><?php esc_html_e( 'Google Place ID', 'vanblaisa-review-intelligence-lite' ); ?></label><input id="vbril-place-id" name="place_id" maxlength="255" value="<?php echo esc_attr( $s['place_id'] ); ?>"></div>
					<div class="varm-control-row"><label for="vbril-google-label"><?php esc_html_e( 'Local display heading', 'vanblaisa-review-intelligence-lite' ); ?></label><input id="vbril-google-label" name="local_label" maxlength="120" value="<?php echo esc_attr( $s['local_label'] ); ?>"><p class="description"><?php esc_html_e( 'This heading is entered by you. Google-supplied place names are not stored.', 'vanblaisa-review-intelligence-lite' ); ?></p></div>
					<div class="varm-control-row"><label for="vbril-load-mode"><?php esc_html_e( 'Privacy loading mode', 'vanblaisa-review-intelligence-lite' ); ?></label><select id="vbril-load-mode" name="load_mode"><option value="click" <?php selected( $s['load_mode'], 'click' ); ?>><?php esc_html_e( 'Click to load (recommended default)', 'vanblaisa-review-intelligence-lite' ); ?></option><option value="automatic" <?php selected( $s['load_mode'], 'automatic' ); ?>><?php esc_html_e( 'Automatic loading', 'vanblaisa-review-intelligence-lite' ); ?></option></select></div>
					<p><label><input type="checkbox" name="automatic_load_confirmed" value="1" <?php checked( ! empty( $s['automatic_load_confirmed'] ) ); ?>> <?php esc_html_e( 'I understand that automatic loading sends the visitor’s browser/IP and ordinary request information to Google when the display loads.', 'vanblaisa-review-intelligence-lite' ); ?></label></p>
					<?php submit_button( __( 'Save Google Review Display', 'vanblaisa-review-intelligence-lite' ) ); ?>
				</form>
			</div>
			<div class="varm-info-card">
				<h3><?php esc_html_e( 'Publish and test', 'vanblaisa-review-intelligence-lite' ); ?></h3>
				<div class="notice notice-warning inline"><p><strong><?php esc_html_e( 'Important:', 'vanblaisa-review-intelligence-lite' ); ?></strong> <?php esc_html_e( 'The standard [vanblaisa_reviews] shortcode displays locally owned reviews only. To display Google reviews, add the separate [vanblaisa_google_reviews] shortcode to the page.', 'vanblaisa-review-intelligence-lite' ); ?></p></div>
				<p><?php esc_html_e( 'Google reviews remain separate from the local review library, intelligence score, moderation, aggregate rating and schema.', 'vanblaisa-review-intelligence-lite' ); ?></p>
				<code class="varm-shortcode-display">[vanblaisa_google_reviews]</code>
				<p><strong><?php esc_html_e( 'Required Google setup:', 'vanblaisa-review-intelligence-lite' ); ?></strong></p>
				<ul class="varm-lite-checklist"><li><?php esc_html_e( 'Enable Maps JavaScript API, Places API and Places API (New) for the Google Cloud project.', 'vanblaisa-review-intelligence-lite' ); ?></li><li><?php esc_html_e( 'Use a browser key restricted by authorised HTTP referrers—not a server key restricted by IP address.', 'vanblaisa-review-intelligence-lite' ); ?></li><li><?php esc_html_e( 'Include both the exact site origin and the appropriate wildcard path in the authorised referrers.', 'vanblaisa-review-intelligence-lite' ); ?></li><li><?php esc_html_e( 'Restrict the key to Maps JavaScript API, Places API and Places API (New).', 'vanblaisa-review-intelligence-lite' ); ?></li><li><?php esc_html_e( 'Confirm billing and quota access for the project.', 'vanblaisa-review-intelligence-lite' ); ?></li></ul>
				<p><a href="https://cloud.google.com/maps-platform/terms" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Google Maps Platform Terms', 'vanblaisa-review-intelligence-lite' ); ?></a> · <a href="https://developers.google.com/maps/documentation/places/web-service/policies" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Google Places display and attribution policies', 'vanblaisa-review-intelligence-lite' ); ?></a> · <a href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Google Privacy Policy', 'vanblaisa-review-intelligence-lite' ); ?></a></p>
				<?php if ( VBRIL_Google::configured() ) : ?>
					<hr><h4><?php esc_html_e( 'Live browser test', 'vanblaisa-review-intelligence-lite' ); ?></h4><p class="description"><?php esc_html_e( 'Clicking the button below runs the same live browser-only display used on the frontend. The returned review data is not posted back to WordPress or saved.', 'vanblaisa-review-intelligence-lite' ); ?></p>
					<?php echo wp_kses( VBRIL_Google::shortcode( array( 'label' => __( 'Google review test', 'vanblaisa-review-intelligence-lite' ), 'load' => 'click' ) ), VBRIL_Frontend::allowed_html() ); ?>
				<?php else : ?>
					<div class="notice notice-warning inline"><p><?php esc_html_e( 'Save a valid browser key and Place ID, then enable the feature to run the live test.', 'vanblaisa-review-intelligence-lite' ); ?></p></div>
				<?php endif; ?>
			</div>
		</div>
		<?php if ( $legacy_count > 0 ) : ?>
			<div class="varm-info-card"><h3><?php esc_html_e( 'Legacy pre-release Google records', 'vanblaisa-review-intelligence-lite' ); ?></h3><p><?php echo esc_html( sprintf( /* translators: %d: number of legacy records found. */ _n( '%d record created by the former Lite importer was detected. It is excluded from Lite displays, intelligence and schema.', '%d records created by the former Lite importer were detected. They are excluded from Lite displays, intelligence and schema.', $legacy_count, 'vanblaisa-review-intelligence-lite' ), $legacy_count ) ); ?></p><p><?php esc_html_e( 'Only records with the exact former Lite SHA-256 import marker are eligible. Pro and ambiguous records are never selected.', 'vanblaisa-review-intelligence-lite' ); ?></p><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Permanently delete the identified legacy Lite Google records?', 'vanblaisa-review-intelligence-lite' ) ); ?>');"><input type="hidden" name="action" value="vbril_purge_legacy_google"><?php wp_nonce_field( 'vbril_purge_legacy_google' ); ?><?php submit_button( __( 'Permanently delete legacy Lite Google records', 'vanblaisa-review-intelligence-lite' ), 'delete' ); ?></form></div>
		<?php endif; ?>
		</div>
		<?php
	}

	public static function comparison(): void {
		self::require_admin();
		?>
		<div class="wrap varm-admin-wrap">
		<?php self::header( __( 'VanBlaisa Review Intelligence Lite versus Pro', 'vanblaisa-review-intelligence-lite' ), __( 'A permanently useful local review system with a clear path to managed Google Business Profile workflows', 'vanblaisa-review-intelligence-lite' ) ); ?>
		<div class="varm-info-grid"><div class="varm-info-card"><h3><?php esc_html_e( 'Included forever in Lite', 'vanblaisa-review-intelligence-lite' ); ?></h3><ul><li><?php esc_html_e( 'Unlimited local manual reviews and administrator moderation', 'vanblaisa-review-intelligence-lite' ); ?></li><li><?php esc_html_e( 'Live Google Maps review display for one Place ID without permanent Google review storage', 'vanblaisa-review-intelligence-lite' ); ?></li><li><?php esc_html_e( 'Card and Slider displays for local reviews', 'vanblaisa-review-intelligence-lite' ); ?></li><li><?php esc_html_e( 'Public submissions, local intelligence and optional local-review schema', 'vanblaisa-review-intelligence-lite' ); ?></li></ul></div><div class="varm-info-card"><h3><?php esc_html_e( 'Advance with Pro', 'vanblaisa-review-intelligence-lite' ); ?></h3><p><?php esc_html_e( 'Add optional AI review intelligence and AI reply drafts for your own reviews, a Google Business Profile reply workflow, more display presets, smart calls to action and a VanBlaisa Intelligence Engine connection. Google reviews are never sent to AI.', 'vanblaisa-review-intelligence-lite' ); ?></p><a class="button button-primary" href="<?php echo esc_url( vbril_upgrade_url() ); ?>"><?php esc_html_e( 'Explore the VanBlaisa Pro edition', 'vanblaisa-review-intelligence-lite' ); ?></a></div></div></div>
		<?php
	}

}
