<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Admin UI — Tools → NonStop Content Exporter.
 *
 * Free version: exports published Pages and Posts as clean HTML or plain text.
 * Custom post types, WooCommerce products, Markdown, clipboard copy, and
 * section exclusion are part of the separate Pro version and are NOT present
 * in this codebase — the Pro card below is a static upgrade promotion only.
 */
class WPEXPC_Admin {

	const NONCE_ACTION = 'wpexpc_export';
	const NONCE_FIELD  = 'wpexpc_nonce';
	const AJAX_NONCE   = 'wpexpc_ajax';

	public function __construct() {
		add_action( 'admin_menu',               [ $this, 'add_menu' ] );
		add_action( 'admin_post_wpexpc_export',  [ $this, 'handle_export' ] );
		add_action( 'wp_ajax_wpexpc_get_posts',  [ $this, 'ajax_get_posts' ] );
	}

	// =========================================================================
	// Menu
	// =========================================================================

	public function add_menu(): void {
		add_management_page(
			__( 'NonStop Content Exporter', 'nonstop-content-exporter' ),
			__( 'NonStop Content Exporter', 'nonstop-content-exporter' ),
			'edit_posts',
			WPEXPC_SLUG,
			[ $this, 'render_page' ]
		);
	}

	// =========================================================================
	// Main admin page
	// =========================================================================

	public function render_page(): void {
		$pages          = get_pages( [ 'sort_column' => 'menu_order', 'sort_order' => 'ASC', 'post_status' => 'publish' ] );
		$default_format = WPEXPC_Settings::get( 'default_format', 'html' );
		$upgrade_url    = WPEXPC_Plugin::upgrade_url();
		$requested_tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'export'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch, no state change.
		$current_tab    = in_array( $requested_tab, [ 'export', 'settings', 'pro' ], true ) ? $requested_tab : 'export';
		$base_url       = admin_url( 'tools.php?page=' . WPEXPC_SLUG );
		?>
		<div class="wrap wpexpc-wrap">

			<div class="wpexpc-header">
				<h1><?php esc_html_e( 'NonStop Content Exporter', 'nonstop-content-exporter' ); ?></h1>
				<p class="wpexpc-tagline">
					<?php esc_html_e( 'Export clean page and post content — no page builder code, no noise.', 'nonstop-content-exporter' ); ?>
					<a href="<?php echo esc_url( WPEXPC_PRO_URL ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Documentation ↗', 'nonstop-content-exporter' ); ?>
					</a>
				</p>
			</div>

			<nav class="nav-tab-wrapper wpexpc-nav-tabs" aria-label="<?php esc_attr_e( 'Plugin sections', 'nonstop-content-exporter' ); ?>">
				<a href="<?php echo esc_url( $base_url ); ?>"
					class="nav-tab <?php echo 'export' === $current_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Export', 'nonstop-content-exporter' ); ?>
				</a>
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'settings', $base_url ) ); ?>"
					class="nav-tab <?php echo 'settings' === $current_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Settings', 'nonstop-content-exporter' ); ?>
				</a>
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'pro', $base_url ) ); ?>"
					class="nav-tab wpexpc-nav-pro <?php echo 'pro' === $current_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Go Pro', 'nonstop-content-exporter' ); ?>
				</a>
			</nav>

			<?php if ( 'settings' === $current_tab ) : ?>

				<div class="wpexpc-tab-panel wpexpc-settings-panel">
					<div class="wpexpc-card">
						<h2 class="wpexpc-card-heading">
							<?php esc_html_e( 'Export Settings', 'nonstop-content-exporter' ); ?>
							<span class="wpexpc-card-subheading">
								<?php esc_html_e( 'Defaults applied across every export.', 'nonstop-content-exporter' ); ?>
							</span>
						</h2>
						<?php ( new WPEXPC_Settings() )->render_form(); ?>
					</div>
				</div>

			<?php elseif ( 'pro' === $current_tab ) : ?>

				<?php $this->render_pro_tab( $upgrade_url ); ?>

			<?php else : ?>

				<?php $this->render_error_notice(); ?>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="wpexpc-form">
					<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
					<input type="hidden" name="action" value="wpexpc_export">

					<!-- ── Content Picker ──────────────────────────────────────── -->
					<div class="wpexpc-card">
						<div class="wpexpc-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Content type', 'nonstop-content-exporter' ); ?>">

							<button type="button" class="wpexpc-tab is-active" data-post-type="page"
								role="tab" aria-selected="true" aria-controls="wpexpc-content-list">
								<?php esc_html_e( 'Pages', 'nonstop-content-exporter' ); ?>
								<span class="wpexpc-tab-count"><?php echo (int) count( $pages ); ?></span>
							</button>

							<button type="button" class="wpexpc-tab" data-post-type="post"
								role="tab" aria-selected="false" aria-controls="wpexpc-content-list">
								<?php esc_html_e( 'Posts', 'nonstop-content-exporter' ); ?>
								<span class="wpexpc-tab-count"><?php echo (int) $this->published_count( 'post' ); ?></span>
							</button>
						</div>

						<div class="wpexpc-list-toolbar">
							<label class="wpexpc-select-all-label">
								<input type="checkbox" id="wpexpc-select-all" aria-label="<?php esc_attr_e( 'Select all', 'nonstop-content-exporter' ); ?>">
								<?php esc_html_e( 'Select all', 'nonstop-content-exporter' ); ?>
							</label>
							<span class="wpexpc-selection-count" aria-live="polite" aria-atomic="true"></span>
						</div>

						<div id="wpexpc-content-list" class="wpexpc-content-list" role="group"
							aria-label="<?php esc_attr_e( 'Content to export', 'nonstop-content-exporter' ); ?>">
							<?php foreach ( $pages as $page ) : ?>
							<label class="wpexpc-item">
								<input type="checkbox" name="page_ids[]" value="<?php echo esc_attr( $page->ID ); ?>">
								<span class="wpexpc-item-title"><?php echo esc_html( $page->post_title ); ?></span>
								<span class="wpexpc-item-status"><?php echo esc_html( ucfirst( $page->post_status ) ); ?></span>
							</label>
							<?php endforeach; ?>
						</div>
					</div>

					<!-- ── Format ──────────────────────────────────────────────── -->
					<div class="wpexpc-card">
						<h2 class="wpexpc-card-heading"><?php esc_html_e( 'Export Format', 'nonstop-content-exporter' ); ?></h2>
						<div class="wpexpc-format-grid">

							<label class="wpexpc-format-option">
								<input type="radio" name="format" value="html" <?php checked( $default_format, 'html' ); ?>>
								<span class="wpexpc-format-card">
									<strong><?php esc_html_e( 'Clean HTML', 'nonstop-content-exporter' ); ?></strong>
									<span><?php esc_html_e( 'Paste into Google Docs or Word via "Paste as HTML"', 'nonstop-content-exporter' ); ?></span>
								</span>
							</label>

							<label class="wpexpc-format-option">
								<input type="radio" name="format" value="text" <?php checked( $default_format, 'text' ); ?>>
								<span class="wpexpc-format-card">
									<strong><?php esc_html_e( 'Plain Text', 'nonstop-content-exporter' ); ?></strong>
									<span><?php esc_html_e( 'Headings and paragraphs only, no markup', 'nonstop-content-exporter' ); ?></span>
								</span>
							</label>
						</div>
					</div>

					<!-- ── Actions ─────────────────────────────────────────────── -->
					<div class="wpexpc-actions">
						<button type="submit" class="button button-primary wpexpc-btn-export">
							<?php esc_html_e( 'Export Selected', 'nonstop-content-exporter' ); ?>
						</button>
					</div>

				</form>

			<?php endif; // tab ?>
		</div>
		<?php
	}

	// =========================================================================
	// "Go Pro" tab — static upgrade page (no locked functionality)
	// =========================================================================

	private function render_pro_tab( string $upgrade_url ): void {
		$features = [
			[ 'icon' => 'screenoptions', 'title' => __( 'Custom post types', 'nonstop-content-exporter' ),    'desc' => __( 'Export any public post type, not just pages and posts.', 'nonstop-content-exporter' ) ],
			[ 'icon' => 'cart',          'title' => __( 'WooCommerce products', 'nonstop-content-exporter' ), 'desc' => __( 'Clean product descriptions, exported the same way.', 'nonstop-content-exporter' ) ],
			[ 'icon' => 'editor-code',   'title' => __( 'Markdown export', 'nonstop-content-exporter' ),      'desc' => __( 'GitHub-flavoured .md for Notion, Obsidian & more.', 'nonstop-content-exporter' ) ],
			[ 'icon' => 'clipboard',     'title' => __( 'Copy to clipboard', 'nonstop-content-exporter' ),    'desc' => __( 'Paste clean content instantly — no file download.', 'nonstop-content-exporter' ) ],
			[ 'icon' => 'filter',        'title' => __( 'Section exclusion', 'nonstop-content-exporter' ),     'desc' => __( 'Skip individual sections by heading before exporting.', 'nonstop-content-exporter' ) ],
			[ 'icon' => 'sos',           'title' => __( 'Priority support', 'nonstop-content-exporter' ),      'desc' => __( 'Direct email support from the NonStop Dev team.', 'nonstop-content-exporter' ) ],
		];
		?>
		<div class="wpexpc-tab-panel wpexpc-pro-panel">

			<div class="wpexpc-hero">
				<div class="wpexpc-hero-text">
					<span class="wpexpc-hero-badge"><?php esc_html_e( 'Pro Edition', 'nonstop-content-exporter' ); ?></span>
					<p class="wpexpc-hero-kicker"><?php esc_html_e( 'NonStop Content Exporter', 'nonstop-content-exporter' ); ?></p>
					<h2><?php esc_html_e( 'Unlock every content type.', 'nonstop-content-exporter' ); ?></h2>
					<p class="wpexpc-hero-sub"><?php esc_html_e( 'Pages and posts are free forever. Go Pro to export custom post types, WooCommerce products, Markdown, and more.', 'nonstop-content-exporter' ); ?></p>
					<p class="wpexpc-hero-actions">
						<a href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary button-hero">
							<?php esc_html_e( 'Get NonStop Content Exporter Pro', 'nonstop-content-exporter' ); ?>
						</a>
						<a href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-hero wpexpc-btn-ghost">
							<?php esc_html_e( 'Learn more', 'nonstop-content-exporter' ); ?>
						</a>
					</p>
				</div>
				<div class="wpexpc-hero-media">
					<img src="<?php echo esc_url( WPEXPC_URL . 'assets/img/pro-upsell.webp' ); ?>"
						alt="<?php esc_attr_e( 'NonStop Content Exporter Pro', 'nonstop-content-exporter' ); ?>" loading="lazy">
				</div>
			</div>

			<h2 class="wpexpc-toolkit-heading"><?php esc_html_e( 'What Pro unlocks', 'nonstop-content-exporter' ); ?></h2>
			<div class="wpexpc-toolkit">
				<?php foreach ( $features as $f ) : ?>
				<div class="wpexpc-card wpexpc-toolkit-card">
					<span class="wpexpc-toolkit-icon" aria-hidden="true"><span class="dashicons dashicons-<?php echo esc_attr( $f['icon'] ); ?>"></span></span>
					<h3><?php echo esc_html( $f['title'] ); ?></h3>
					<p><?php echo esc_html( $f['desc'] ); ?></p>
					<a class="wpexpc-toolkit-link" href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Unlock →', 'nonstop-content-exporter' ); ?></a>
				</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	// =========================================================================
	// Form handler — export selected Pages/Posts
	// =========================================================================

	public function handle_export(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'nonstop-content-exporter' ) );
		}
		check_admin_referer( self::NONCE_ACTION, self::NONCE_FIELD );

		$ids    = isset( $_POST['page_ids'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['page_ids'] ) ) : [];
		$format = isset( $_POST['format'] )   ? sanitize_key( wp_unslash( $_POST['format'] ) ) : 'html';

		if ( ! in_array( $format, [ 'html', 'text' ], true ) ) {
			$format = 'html';
		}

		// Only allow published Pages and Posts to be exported.
		$ids = array_values( array_filter( $ids, [ $this, 'is_exportable' ] ) );

		if ( empty( $ids ) ) {
			wp_safe_redirect( add_query_arg( 'wpexpc_error', 'no_selection', admin_url( 'tools.php?page=' . WPEXPC_SLUG ) ) );
			exit;
		}

		// Discard any stray output from plugins that print before headers (e.g. Gravity Forms JS).
		if ( ob_get_length() ) {
			ob_end_clean();
		}

		$exporter = new WPEXPC_Exporter();

		if ( 'text' === $format ) {
			$exporter->export_text( $ids );
		} else {
			$exporter->export_html( $ids );
		}
	}

	// =========================================================================
	// AJAX: load published Posts for the Posts tab
	// =========================================================================

	public function ajax_get_posts(): void {
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}

		$post_type = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : '';

		// Free version handles Pages and Posts only.
		if ( ! in_array( $post_type, [ 'page', 'post' ], true ) ) {
			wp_send_json_error( 'invalid_post_type', 400 );
		}

		$posts = get_posts( [
			'post_type'      => $post_type,
			'post_status'    => 'publish',
			'posts_per_page' => 500,
			'orderby'        => 'title',
			'order'          => 'ASC',
		] );

		wp_send_json_success( [
			'items' => array_map(
				fn( $p ) => [ 'id' => (int) $p->ID, 'title' => $p->post_title ],
				$posts
			),
			'count' => count( $posts ),
		] );
	}

	// =========================================================================
	// Helpers
	// =========================================================================

	private function render_error_notice(): void {
		// Read-only display flag from a post-export redirect; no state change, so a nonce is not required.
		if ( empty( $_GET['wpexpc_error'] ) ) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$error = sanitize_key( wp_unslash( $_GET['wpexpc_error'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg   = 'no_selection' === $error
			? __( 'Please select at least one item before exporting.', 'nonstop-content-exporter' )
			: __( 'An error occurred. Please try again.', 'nonstop-content-exporter' );
		echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
	}

	/** True when the ID is a published Page or Post (the only exportable free types). */
	private function is_exportable( int $id ): bool {
		$post = get_post( $id );
		return $post
			&& 'publish' === $post->post_status
			&& in_array( $post->post_type, [ 'page', 'post' ], true );
	}

	/** Number of published items for a post type (used for tab count badges). */
	private function published_count( string $post_type ): int {
		$counts = wp_count_posts( $post_type );
		return isset( $counts->publish ) ? (int) $counts->publish : 0;
	}
}
