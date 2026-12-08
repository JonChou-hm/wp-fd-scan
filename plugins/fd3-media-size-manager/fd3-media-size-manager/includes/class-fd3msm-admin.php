<?php
/**
 * Admin UI and Page Renderer
 *
 * @package FD3MediaSizeManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FD3MSM_Admin {

	/**
	 * Settings instance.
	 *
	 * @var FD3MSM_Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param FD3MSM_Settings $settings
	 */
	public function __construct( FD3MSM_Settings $settings ) {
		$this->settings = $settings;

		add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_filter( 'plugin_action_links_' . FD3MSM_PLUGIN_BASENAME, array( $this, 'add_plugin_action_links' ) );
	}

	/**
	 * Register submenu under Media.
	 */
	public function register_admin_menu() {
		add_submenu_page(
			'upload.php',
			esc_html__( 'Media Size Manager', 'fd3-media-size-manager' ),
			esc_html__( 'Media Sizes', 'fd3-media-size-manager' ),
			'upload_files',
			'fd3-media-size-manager',
			array( $this, 'render_admin_page' )
		);
	}

	/**
	 * Add Settings shortcut link on Plugins list page.
	 *
	 * @param array $links
	 * @return array
	 */
	public function add_plugin_action_links( $links ) {
		$settings_link = '<a href="' . esc_url( admin_url( 'upload.php?page=fd3-media-size-manager&tab=sizes' ) ) . '">' . esc_html__( 'Size Controls', 'fd3-media-size-manager' ) . '</a>';
		$library_link  = '<a href="' . esc_url( admin_url( 'upload.php?page=fd3-media-size-manager' ) ) . '">' . esc_html__( 'Size Audit', 'fd3-media-size-manager' ) . '</a>';
		array_unshift( $links, $settings_link );
		array_unshift( $links, $library_link );
		return $links;
	}

	/**
	 * Enqueue CSS and JS assets on the plugin admin page only.
	 *
	 * @param string $hook
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( $hook !== 'media_page_fd3-media-size-manager' ) {
			return;
		}

		// WordPress native media scripts for the in-place attachment modal
		wp_enqueue_media();

		// Enqueue bundled local DataTables
		wp_enqueue_style(
			'fd3msm-datatables-css',
			FD3MSM_PLUGIN_URL . 'assets/css/dataTables.dataTables.min.css',
			array(),
			'3.1.6'
		);

		wp_enqueue_script(
			'fd3msm-datatables-js',
			FD3MSM_PLUGIN_URL . 'assets/js/vendor/dataTables.min.js',
			array( 'jquery' ),
			'3.1.6',
			true
		);

		// Enqueue plugin stylesheet
		wp_enqueue_style(
			'fd3msm-admin-css',
			FD3MSM_PLUGIN_URL . 'assets/css/fd3-media-size-manager.css',
			array( 'fd3msm-datatables-css' ),
			FD3MSM_VERSION
		);

		// Enqueue plugin script
		wp_enqueue_script(
			'fd3msm-admin-js',
			FD3MSM_PLUGIN_URL . 'assets/js/fd3-media-size-manager.js',
			array( 'jquery', 'fd3msm-datatables-js' ),
			FD3MSM_VERSION,
			true
		);

		// Strings are escaped in the script when they are inserted, so they are passed raw here.
		wp_localize_script(
			'fd3msm-admin-js',
			'fd3msm_vars',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'fd3msm_ajax_nonce' ),
				'edit_url' => admin_url( 'post.php' ),
				'i18n'     => array(
					'loading'         => __( 'Loading...', 'fd3-media-size-manager' ),
					'errorLoading'    => __( 'Failed to load details. Please refresh the page and try again.', 'fd3-media-size-manager' ),
					'search'          => __( 'Search media files...', 'fd3-media-size-manager' ),
					'lengthMenu'      => __( 'Show _MENU_ items', 'fd3-media-size-manager' ),
					'info'            => __( 'Showing _START_ to _END_ of _TOTAL_ files', 'fd3-media-size-manager' ),
					'infoEmpty'       => __( 'No files found', 'fd3-media-size-manager' ),
					'infoFiltered'    => __( '(filtered from _MAX_ total)', 'fd3-media-size-manager' ),
					'all'             => __( 'All', 'fd3-media-size-manager' ),
					'subsizesTitle'   => __( 'Generated Sub-Sizes Breakdown', 'fd3-media-size-manager' ),
					'colPreview'      => __( 'Preview', 'fd3-media-size-manager' ),
					'colSizeName'     => __( 'Size Name', 'fd3-media-size-manager' ),
					'colDimensions'   => __( 'Dimensions', 'fd3-media-size-manager' ),
					'colFileSize'     => __( 'File Size', 'fd3-media-size-manager' ),
					'colFileName'     => __( 'File Name', 'fd3-media-size-manager' ),
					'colActions'      => __( 'Actions', 'fd3-media-size-manager' ),
					'original'        => __( 'Original', 'fd3-media-size-manager' ),
					'openFile'        => __( 'Open file in new tab', 'fd3-media-size-manager' ),
					/* translators: 1: total size, 2: number of generated files. */
					'subsizesSummary' => __( 'Total disk usage: %1$s (original + %2$s generated files)', 'fd3-media-size-manager' ),
					'dimensions'      => __( 'Dimensions:', 'fd3-media-size-manager' ),
					'totalDisk'       => __( 'Total Disk:', 'fd3-media-size-manager' ),
					'ratio'           => __( 'Ratio:', 'fd3-media-size-manager' ),
					'editTitle'       => __( 'Edit Media Attachment Details', 'fd3-media-size-manager' ),
					'done'            => __( 'Done', 'fd3-media-size-manager' ),
					'copied'          => __( 'Copied file URL to clipboard!', 'fd3-media-size-manager' ),
					'usageTitle'      => __( 'Where Is This Used?', 'fd3-media-size-manager' ),
					'usageNone'       => __( 'No uses found. This file looks unused.', 'fd3-media-size-manager' ),
					'usageNoneHelp'   => __( 'Checked post and page content, featured images, page builder layouts (Beaver Builder, Elementor), custom fields, product galleries, category images, widgets, site logo and icon. It can\'t see images used in theme files, CSS or other websites, so double-check before deleting.', 'fd3-media-size-manager' ),
					'usageCountOne'   => __( 'Used in 1 place', 'fd3-media-size-manager' ),
					/* translators: %s: number of places (2 or more). */
					'usageCount'      => __( 'Used in %s places', 'fd3-media-size-manager' ),
					'usageColWhere'   => __( 'Used In', 'fd3-media-size-manager' ),
					'usageColHow'     => __( 'How', 'fd3-media-size-manager' ),
					'edit'            => __( 'Edit', 'fd3-media-size-manager' ),
					'view'            => __( 'View', 'fd3-media-size-manager' ),
					'uploadedTo'      => __( 'Originally uploaded to:', 'fd3-media-size-manager' ),
					'uploadedToHelp'  => __( '(where it was first added; it may no longer be used there)', 'fd3-media-size-manager' ),
					/* translators: %s: number of places. */
					'usedPlaces'      => __( '%s places', 'fd3-media-size-manager' ),
					'usedOne'         => __( '1 place', 'fd3-media-size-manager' ),
					'unused'          => __( 'Possibly unused', 'fd3-media-size-manager' ),
					'scanning'        => __( 'Scanning…', 'fd3-media-size-manager' ),
					/* translators: 1: files scanned so far, 2: total files. */
					'scanProgress'    => __( 'Scanning %1$s of %2$s files…', 'fd3-media-size-manager' ),
					'scanDone'        => __( 'Scan complete. Reloading…', 'fd3-media-size-manager' ),
					'scanFailed'      => __( 'The scan stopped because of an error. Click the button to continue where it left off.', 'fd3-media-size-manager' ),
					'deleteHint'      => __( 'To delete it, open Edit and use "Delete permanently".', 'fd3-media-size-manager' ),
				),
			)
		);
	}

	/**
	 * Render the main admin page.
	 */
	public function render_admin_page() {
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'fd3-media-size-manager' ) );
		}

		// Reading which tab to show; no data is changed.
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'library'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap fd3msm-wrap">
			<header class="fd3msm-header">
				<div class="fd3msm-header-left">
					<div class="fd3msm-logo-icon">
						<span class="dashicons dashicons-format-gallery"></span>
					</div>
					<div>
						<h1 class="wp-heading-inline"><?php esc_html_e( 'Media Size Manager', 'fd3-media-size-manager' ); ?></h1>
						<span class="fd3msm-version-tag">v<?php echo esc_html( FD3MSM_VERSION ); ?></span>
						<p class="fd3msm-subtitle"><?php esc_html_e( 'Audit disk space, find unused files, inspect generated sizes, and prevent media bloat.', 'fd3-media-size-manager' ); ?></p>
					</div>
				</div>
			</header>

			<nav class="nav-tab-wrapper fd3msm-nav-tabs">
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'library', admin_url( 'upload.php?page=fd3-media-size-manager' ) ) ); ?>" 
					class="nav-tab <?php echo $active_tab === 'library' ? 'nav-tab-active' : ''; ?>">
					<span class="dashicons dashicons-database"></span>
					<?php esc_html_e( 'Media Library & Size Audit', 'fd3-media-size-manager' ); ?>
				</a>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'sizes', admin_url( 'upload.php?page=fd3-media-size-manager' ) ) ); ?>" 
					class="nav-tab <?php echo $active_tab === 'sizes' ? 'nav-tab-active' : ''; ?>">
					<span class="dashicons dashicons-admin-settings"></span>
					<?php esc_html_e( 'Image Size Generation Controls', 'fd3-media-size-manager' ); ?>
				</a>
				<?php endif; ?>
			</nav>

			<div class="fd3msm-tab-content">
				<?php
				if ( $active_tab === 'sizes' ) {
					$this->render_sizes_tab();
				} else {
					$this->render_library_tab();
				}
				?>
			</div>
		</div>

		<!-- Sub-Sizes Modal Container -->
		<div id="fd3msm-subsizes-modal" class="fd3msm-modal-overlay" style="display: none;">
			<div class="fd3msm-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="fd3msm-modal-title">
				<div class="fd3msm-modal-header">
					<div class="fd3msm-modal-title-group">
						<h2 id="fd3msm-modal-title" class="fd3msm-modal-title"></h2>
						<span id="fd3msm-modal-filename" class="fd3msm-modal-subtitle"></span>
					</div>
					<button type="button" class="fd3msm-modal-close" aria-label="<?php esc_attr_e( 'Close modal', 'fd3-media-size-manager' ); ?>">&times;</button>
				</div>
				<div class="fd3msm-modal-body" id="fd3msm-modal-content">
					<div class="fd3msm-loading-state">
						<span class="spinner is-active"></span>
						<p><?php esc_html_e( 'Loading...', 'fd3-media-size-manager' ); ?></p>
					</div>
				</div>
				<div class="fd3msm-modal-footer">
					<div class="fd3msm-modal-summary" id="fd3msm-modal-footer-summary"></div>
					<button type="button" class="button button-primary fd3msm-modal-close"><?php esc_html_e( 'Done', 'fd3-media-size-manager' ); ?></button>
				</div>
			</div>
		</div>

		<!-- Zero-CDN Lightbox Container -->
		<div id="fd3msm-lightbox" class="fd3msm-lightbox-overlay" style="display: none;">
			<div class="fd3msm-lightbox-container">
				<div class="fd3msm-lightbox-topbar">
					<span class="fd3msm-lightbox-caption" id="fd3msm-lightbox-caption"></span>
					<div class="fd3msm-lightbox-controls">
						<a id="fd3msm-lightbox-copy-btn" href="#" class="button button-secondary fd3msm-lightbox-btn fd3msm-lightbox-btn-secondary" title="<?php esc_attr_e( 'Copy Image URL', 'fd3-media-size-manager' ); ?>">
							<span class="dashicons dashicons-clipboard"></span> <?php esc_html_e( 'Copy URL', 'fd3-media-size-manager' ); ?>
						</a>
						<a id="fd3msm-lightbox-edit-btn" href="#" class="button button-primary fd3msm-lightbox-btn fd3msm-lightbox-btn-primary" title="<?php esc_attr_e( 'Edit in WordPress', 'fd3-media-size-manager' ); ?>">
							<span class="dashicons dashicons-edit"></span> <?php esc_html_e( 'Edit Details', 'fd3-media-size-manager' ); ?>
						</a>
						<button type="button" class="fd3msm-lightbox-close" aria-label="<?php esc_attr_e( 'Close lightbox', 'fd3-media-size-manager' ); ?>">&times;</button>
					</div>
				</div>
				<div class="fd3msm-lightbox-stage">
					<img id="fd3msm-lightbox-img" src="" alt="" />
				</div>
				<div class="fd3msm-lightbox-infobar">
					<span id="fd3msm-lightbox-dimensions" class="fd3msm-pill"></span>
					<span id="fd3msm-lightbox-size" class="fd3msm-pill"></span>
					<span id="fd3msm-lightbox-ratio" class="fd3msm-pill"></span>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the Media Library tab.
	 */
	private function render_library_tab() {
		$library     = FD3MSM_Media_Data::get_library_data();
		$stats       = $library['stats'];
		$media_items = $library['items'];
		?>
		<!-- Summary KPI Cards -->
		<div class="fd3msm-kpi-grid">
			<div class="fd3msm-kpi-card fd3msm-kpi-total">
				<div class="fd3msm-kpi-icon"><span class="dashicons dashicons-admin-media"></span></div>
				<div class="fd3msm-kpi-details">
					<div class="fd3msm-kpi-label"><?php esc_html_e( 'Total Media Files', 'fd3-media-size-manager' ); ?></div>
					<div class="fd3msm-kpi-value"><?php echo esc_html( number_format_i18n( $stats['total_files'] ) ); ?></div>
					<div class="fd3msm-kpi-sub">
						<?php
						/* translators: %s: total size, e.g. "13.5 MB". */
						printf( esc_html__( '%s total disk footprint', 'fd3-media-size-manager' ), '<strong>' . esc_html( size_format( $stats['total_disk_bytes'], 1 ) ) . '</strong>' );
						?>
					</div>
				</div>
			</div>

			<div class="fd3msm-kpi-card fd3msm-kpi-images">
				<div class="fd3msm-kpi-icon"><span class="dashicons dashicons-format-image"></span></div>
				<div class="fd3msm-kpi-details">
					<div class="fd3msm-kpi-label"><?php esc_html_e( 'Images & Sub-Sizes', 'fd3-media-size-manager' ); ?></div>
					<div class="fd3msm-kpi-value"><?php echo esc_html( number_format_i18n( $stats['images_count'] ) ); ?></div>
					<div class="fd3msm-kpi-sub">
						<?php
						/* translators: %s: total size of images, e.g. "13.5 MB". */
						printf( esc_html__( '%s image storage used', 'fd3-media-size-manager' ), '<strong>' . esc_html( size_format( $stats['images_disk_bytes'], 1 ) ) . '</strong>' );
						?>
					</div>
				</div>
			</div>

			<div class="fd3msm-kpi-card fd3msm-kpi-types">
				<div class="fd3msm-kpi-icon"><span class="dashicons dashicons-category"></span></div>
				<div class="fd3msm-kpi-details">
					<div class="fd3msm-kpi-label"><?php esc_html_e( 'Other Media Assets', 'fd3-media-size-manager' ); ?></div>
					<div class="fd3msm-kpi-value"><?php echo esc_html( number_format_i18n( $stats['videos_count'] + $stats['audio_count'] + $stats['documents_count'] ) ); ?></div>
					<div class="fd3msm-kpi-sub">
						<?php
						/* translators: 1: number of documents, 2: number of videos, 3: number of audio files. */
						printf( esc_html__( '%1$s docs · %2$s videos · %3$s audio', 'fd3-media-size-manager' ), esc_html( number_format_i18n( $stats['documents_count'] ) ), esc_html( number_format_i18n( $stats['videos_count'] ) ), esc_html( number_format_i18n( $stats['audio_count'] ) ) );
						?>
					</div>
				</div>
			</div>

			<div class="fd3msm-kpi-card fd3msm-kpi-oversized <?php echo $stats['oversized_count'] > 0 ? 'fd3msm-has-oversized' : ''; ?>">
				<div class="fd3msm-kpi-icon"><span class="dashicons dashicons-warning"></span></div>
				<div class="fd3msm-kpi-details">
					<div class="fd3msm-kpi-label"><?php esc_html_e( 'Oversized Files (> 1 MB)', 'fd3-media-size-manager' ); ?></div>
					<div class="fd3msm-kpi-value"><?php echo esc_html( number_format_i18n( $stats['oversized_count'] ) ); ?></div>
					<div class="fd3msm-kpi-sub">
						<?php if ( $stats['oversized_count'] > 0 ) : ?>
							<button type="button" class="button button-small fd3msm-quick-filter-btn" data-filter="oversized">
								<?php esc_html_e( 'Show Oversized Only', 'fd3-media-size-manager' ); ?>
							</button>
						<?php else : ?>
							<?php esc_html_e( 'All files well optimized', 'fd3-media-size-manager' ); ?>
						<?php endif; ?>
					</div>
				</div>
			</div>

			<div class="fd3msm-kpi-card fd3msm-kpi-unused <?php echo $stats['unused_count'] > 0 ? 'fd3msm-has-unused' : ''; ?>">
				<div class="fd3msm-kpi-icon"><span class="dashicons dashicons-location"></span></div>
				<div class="fd3msm-kpi-details">
					<div class="fd3msm-kpi-label"><?php esc_html_e( 'Possibly Unused', 'fd3-media-size-manager' ); ?></div>
					<?php if ( $stats['scanned_count'] > 0 ) : ?>
						<div class="fd3msm-kpi-value"><?php echo esc_html( number_format_i18n( $stats['unused_count'] ) ); ?></div>
						<div class="fd3msm-kpi-sub">
							<?php if ( $stats['unused_count'] > 0 ) : ?>
								<button type="button" class="button button-small fd3msm-quick-usage-btn" data-filter="unused">
									<?php
									/* translators: %s: total size, e.g. "4.2 MB". */
									printf( esc_html__( 'Show them (%s)', 'fd3-media-size-manager' ), esc_html( size_format( $stats['unused_bytes'], 1 ) ) );
									?>
								</button>
							<?php else : ?>
								<?php esc_html_e( 'Every scanned file is in use', 'fd3-media-size-manager' ); ?>
							<?php endif; ?>
						</div>
					<?php else : ?>
						<div class="fd3msm-kpi-value">—</div>
						<div class="fd3msm-kpi-sub"><?php esc_html_e( 'Run a usage scan to find out', 'fd3-media-size-manager' ); ?></div>
					<?php endif; ?>
				</div>
			</div>
		</div>

		<!-- Filter & Search Toolbar -->
		<div class="fd3msm-toolbar">
			<div class="fd3msm-toolbar-left">
				<div class="fd3msm-filter-group">
					<label for="fd3msm-filter-type" class="screen-reader-text"><?php esc_html_e( 'Filter by type', 'fd3-media-size-manager' ); ?></label>
					<select id="fd3msm-filter-type" class="fd3msm-select">
						<option value=""><?php esc_html_e( 'All Media Types', 'fd3-media-size-manager' ); ?></option>
						<option value="image"><?php esc_html_e( 'Images', 'fd3-media-size-manager' ); ?></option>
						<option value="document"><?php esc_html_e( 'Documents', 'fd3-media-size-manager' ); ?></option>
						<option value="video"><?php esc_html_e( 'Videos', 'fd3-media-size-manager' ); ?></option>
						<option value="audio"><?php esc_html_e( 'Audio', 'fd3-media-size-manager' ); ?></option>
						<option value="archive"><?php esc_html_e( 'Archives / ZIP', 'fd3-media-size-manager' ); ?></option>
					</select>
				</div>

				<div class="fd3msm-filter-group">
					<label for="fd3msm-filter-size" class="screen-reader-text"><?php esc_html_e( 'Filter by file size', 'fd3-media-size-manager' ); ?></label>
					<select id="fd3msm-filter-size" class="fd3msm-select">
						<option value=""><?php esc_html_e( 'All File Sizes', 'fd3-media-size-manager' ); ?></option>
						<option value="oversized"><?php esc_html_e( 'Oversized (> 1 MB)', 'fd3-media-size-manager' ); ?></option>
						<option value="large"><?php esc_html_e( 'Large (500 KB - 1 MB)', 'fd3-media-size-manager' ); ?></option>
						<option value="medium"><?php esc_html_e( 'Medium (100 KB - 500 KB)', 'fd3-media-size-manager' ); ?></option>
						<option value="small"><?php esc_html_e( 'Optimized (< 100 KB)', 'fd3-media-size-manager' ); ?></option>
					</select>
				</div>

				<div class="fd3msm-filter-group">
					<label for="fd3msm-filter-usage" class="screen-reader-text"><?php esc_html_e( 'Filter by usage', 'fd3-media-size-manager' ); ?></label>
					<select id="fd3msm-filter-usage" class="fd3msm-select">
						<option value=""><?php esc_html_e( 'Any Usage', 'fd3-media-size-manager' ); ?></option>
						<option value="unused"><?php esc_html_e( 'Possibly Unused', 'fd3-media-size-manager' ); ?></option>
						<option value="used"><?php esc_html_e( 'In Use', 'fd3-media-size-manager' ); ?></option>
						<option value="unscanned"><?php esc_html_e( 'Not Scanned Yet', 'fd3-media-size-manager' ); ?></option>
					</select>
				</div>

				<button type="button" id="fd3msm-reset-filters" class="button button-secondary">
					<span class="dashicons dashicons-image-rotate"></span> <?php esc_html_e( 'Reset Filters', 'fd3-media-size-manager' ); ?>
				</button>
			</div>
			
			<div class="fd3msm-toolbar-right">
				<button type="button" id="fd3msm-scan-usage" class="button button-primary">
					<span class="dashicons dashicons-search"></span>
					<?php $stats['scanned_count'] > 0 ? esc_html_e( 'Re-scan Usage', 'fd3-media-size-manager' ) : esc_html_e( 'Scan for Unused Media', 'fd3-media-size-manager' ); ?>
				</button>
			</div>
		</div>

		<div class="fd3msm-scan-status" id="fd3msm-scan-status">
			<span class="dashicons <?php echo $stats['last_scan'] ? 'dashicons-clock' : 'dashicons-info-outline'; ?>"></span>
			<span id="fd3msm-scan-text" aria-live="polite">
				<?php
				if ( $stats['last_scan'] ) {
					/* translators: 1: how long ago, e.g. "2 hours", 2: number of files scanned. */
					printf( esc_html__( 'Usage last scanned %1$s ago (%2$s files). Results can change as you edit content; "Where used" always checks live.', 'fd3-media-size-manager' ), esc_html( human_time_diff( $stats['last_scan'] ) ), esc_html( number_format_i18n( $stats['scanned_count'] ) ) );
				} else {
					esc_html_e( 'Scan the library to see which files are used and which look abandoned. Nothing is changed or deleted.', 'fd3-media-size-manager' );
				}
				?>
			</span>
			<div class="fd3msm-scan-progress" id="fd3msm-scan-progress" hidden><div class="fd3msm-scan-progress-bar"></div></div>
		</div>

		<!-- Main Media Audit Table -->
		<table id="fd3msm-media-table" class="display fd3msm-table" style="width:100%">
			<thead>
				<tr>
					<th class="fd3msm-col-thumb"><?php esc_html_e( 'Preview', 'fd3-media-size-manager' ); ?></th>
					<th class="fd3msm-col-name"><?php esc_html_e( 'File & Title', 'fd3-media-size-manager' ); ?></th>
					<th class="fd3msm-col-type"><?php esc_html_e( 'Format', 'fd3-media-size-manager' ); ?></th>
					<th class="fd3msm-col-dim"><?php esc_html_e( 'Dimensions & Ratio', 'fd3-media-size-manager' ); ?></th>
					<th class="fd3msm-col-size"><?php esc_html_e( 'Main Size', 'fd3-media-size-manager' ); ?></th>
					<th class="fd3msm-col-total"><?php esc_html_e( 'Total Disk Usage', 'fd3-media-size-manager' ); ?></th>
					<th class="fd3msm-col-usage"><?php esc_html_e( 'Used In', 'fd3-media-size-manager' ); ?></th>
					<th class="fd3msm-col-date"><?php esc_html_e( 'Upload Date', 'fd3-media-size-manager' ); ?></th>
					<th class="fd3msm-col-actions no-sort"><?php esc_html_e( 'Actions', 'fd3-media-size-manager' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( $media_items as $item ) :
					$thumb_html  = wp_get_attachment_image( $item['id'], array( 60, 60 ), true, array( 'class' => 'fd3msm-thumb-img' ) );
					$usage_state = 'unscanned';
					if ( null !== $item['usage'] ) {
						$usage_state = $item['usage']['count'] > 0 ? 'used' : 'unused';
					}
					$size_badge_class = 'fd3msm-badge-success';
					if ( $item['total_size'] > MB_IN_BYTES ) {
						$size_badge_class = 'fd3msm-badge-danger';
					} elseif ( $item['total_size'] > ( 300 * 1024 ) ) {
						$size_badge_class = 'fd3msm-badge-warning';
					}
					?>
				<tr data-file-type="<?php echo esc_attr( $item['type_group'] ); ?>" 
					data-bytes="<?php echo esc_attr( $item['total_size'] ); ?>"
					data-id="<?php echo esc_attr( $item['id'] ); ?>"
					data-usage="<?php echo esc_attr( $usage_state ); ?>"
					class="<?php echo ! $item['file_exists'] ? 'fd3msm-row-missing' : ''; ?>">
					
					<!-- Preview -->
					<td class="fd3msm-col-thumb">
						<?php if ( $item['is_image'] && $item['file_exists'] ) : ?>
							<a href="<?php echo esc_url( $item['file_url'] ); ?>" 
								class="fd3msm-lightbox-trigger"
								data-caption="<?php echo esc_attr( $item['title'] ? $item['title'] : $item['filename'] ); ?>"
								data-dimensions="<?php echo esc_attr( $item['dimensions'] ); ?>"
								data-size="<?php echo esc_attr( $item['formatted_total'] ); ?>"
								data-ratio="<?php echo esc_attr( $item['aspect_ratio'] ); ?>"
								data-id="<?php echo esc_attr( $item['id'] ); ?>">
								<?php echo wp_kses_post( $thumb_html ); ?>
								<span class="fd3msm-thumb-zoom-icon"><span class="dashicons dashicons-search"></span></span>
							</a>
						<?php else : ?>
							<div class="fd3msm-thumb-placeholder">
								<?php echo wp_kses_post( $thumb_html ); ?>
							</div>
						<?php endif; ?>
					</td>

					<!-- File & Title -->
					<td class="fd3msm-col-name">
						<div class="fd3msm-filename-wrap">
							<strong class="fd3msm-file-title"><?php echo esc_html( $item['title'] ? $item['title'] : $item['filename'] ); ?></strong>
							<span class="fd3msm-filename-code" title="<?php echo esc_attr( $item['filename'] ); ?>">
								<?php echo esc_html( $item['filename'] ); ?>
							</span>
							<?php if ( ! $item['file_exists'] ) : ?>
								<span class="fd3msm-badge fd3msm-badge-missing"><?php esc_html_e( 'File Missing on Disk', 'fd3-media-size-manager' ); ?></span>
							<?php endif; ?>
						</div>
					</td>

					<!-- Format -->
					<td class="fd3msm-col-type">
						<span class="fd3msm-badge fd3msm-badge-format">
							<?php echo esc_html( $item['extension'] ? strtoupper( $item['extension'] ) : strtoupper( $item['type_group'] ) ); ?>
						</span>
					</td>

					<!-- Dimensions & Ratio -->
					<td class="fd3msm-col-dim">
						<?php if ( $item['dimensions'] ) : ?>
							<div class="fd3msm-dim-wrap">
								<span class="fd3msm-dim-text"><?php echo esc_html( $item['dimensions'] ); ?></span>
								<?php if ( $item['aspect_ratio'] ) : ?>
									<span class="fd3msm-ratio-pill"><?php echo esc_html( $item['aspect_ratio'] ); ?></span>
								<?php endif; ?>
							</div>
						<?php else : ?>
							<span class="fd3msm-dim-na">—</span>
						<?php endif; ?>
					</td>

					<!-- Main Size -->
					<td class="fd3msm-col-size" data-order="<?php echo esc_attr( $item['main_size'] ); ?>">
						<span class="fd3msm-size-text"><?php echo esc_html( $item['formatted_main'] ); ?></span>
					</td>

					<!-- Total Disk Usage & Sub-Sizes -->
					<td class="fd3msm-col-total" data-order="<?php echo esc_attr( $item['total_size'] ); ?>">
						<div class="fd3msm-total-size-wrap">
							<span class="fd3msm-badge <?php echo esc_attr( $size_badge_class ); ?>">
								<?php echo esc_html( $item['formatted_total'] ); ?>
							</span>
							
							<?php if ( $item['is_image'] && $item['subsizes_count'] > 0 ) : ?>
								<button type="button" 
										class="fd3msm-btn-view-subsizes" 
										data-id="<?php echo esc_attr( $item['id'] ); ?>"
										title="<?php esc_attr_e( 'Inspect generated intermediate thumbnails', 'fd3-media-size-manager' ); ?>">
									<span class="dashicons dashicons-images-alt2"></span>
									<?php
									/* translators: %s: number of generated image files. */
									printf( esc_html( _n( '%s sub-size', '%s sub-sizes', $item['subsizes_count'], 'fd3-media-size-manager' ) ), esc_html( number_format_i18n( $item['subsizes_count'] ) ) );
									?>
								</button>
							<?php endif; ?>
							<?php if ( $item['missing_subsizes'] > 0 ) : ?>
								<span class="fd3msm-subsize-missing">
									<?php
									/* translators: %s: number of missing files. */
									printf( esc_html( _n( '%s size missing on disk', '%s sizes missing on disk', $item['missing_subsizes'], 'fd3-media-size-manager' ) ), esc_html( number_format_i18n( $item['missing_subsizes'] ) ) );
									?>
								</span>
							<?php endif; ?>
						</div>
					</td>

					<!-- Usage -->
					<td class="fd3msm-col-usage" data-order="<?php echo esc_attr( null === $item['usage'] ? -1 : $item['usage']['count'] ); ?>">
						<button type="button" class="fd3msm-usage-pill fd3msm-usage-<?php echo esc_attr( $usage_state ); ?> fd3msm-btn-usage" data-id="<?php echo esc_attr( $item['id'] ); ?>">
							<?php
							if ( 'unscanned' === $usage_state ) {
								esc_html_e( 'Check', 'fd3-media-size-manager' );
							} elseif ( 'unused' === $usage_state ) {
								esc_html_e( 'Possibly unused', 'fd3-media-size-manager' );
							} else {
								/* translators: %s: number of places the file is used. */
								printf( esc_html( _n( '%s place', '%s places', $item['usage']['count'], 'fd3-media-size-manager' ) ), esc_html( number_format_i18n( $item['usage']['count'] ) ) );
							}
							?>
						</button>
					</td>

					<!-- Date -->
					<td class="fd3msm-col-date" data-order="<?php echo esc_attr( $item['date'] ); ?>">
						<?php echo esc_html( $item['formatted_date'] ); ?>
					</td>

					<!-- Actions -->
					<td class="fd3msm-col-actions">
						<div class="fd3msm-action-buttons">
							<?php if ( $item['is_image'] && $item['file_exists'] ) : ?>
								<button type="button" 
										class="button button-small fd3msm-action-btn fd3msm-btn-preview" 
										data-url="<?php echo esc_url( $item['file_url'] ); ?>"
										data-caption="<?php echo esc_attr( $item['title'] ? $item['title'] : $item['filename'] ); ?>"
										data-dimensions="<?php echo esc_attr( $item['dimensions'] ); ?>"
										data-size="<?php echo esc_attr( $item['formatted_total'] ); ?>"
										data-ratio="<?php echo esc_attr( $item['aspect_ratio'] ); ?>"
										data-id="<?php echo esc_attr( $item['id'] ); ?>"
										title="<?php esc_attr_e( 'Quick Preview', 'fd3-media-size-manager' ); ?>">
									<span class="dashicons dashicons-visibility"></span>
								</button>
							<?php endif; ?>

							<button type="button"
									class="button button-small fd3msm-action-btn fd3msm-btn-usage"
									data-id="<?php echo esc_attr( $item['id'] ); ?>"
									title="<?php esc_attr_e( 'Where is this used?', 'fd3-media-size-manager' ); ?>"
									aria-label="<?php esc_attr_e( 'Where is this used?', 'fd3-media-size-manager' ); ?>">
								<span class="dashicons dashicons-location"></span>
							</button>

							<!-- Native WordPress wp.media details modal opener -->
							<button type="button" 
									class="button button-small fd3msm-action-btn fd3msm-btn-edit-modal" 
									data-id="<?php echo esc_attr( $item['id'] ); ?>"
									title="<?php esc_attr_e( 'Edit details in native WordPress modal', 'fd3-media-size-manager' ); ?>">
								<span class="dashicons dashicons-edit"></span>
							</button>

							<!-- One-click Copy URL -->
							<button type="button" 
									class="button button-small fd3msm-action-btn fd3msm-btn-copy" 
									data-url="<?php echo esc_url( $item['file_url'] ); ?>"
									title="<?php esc_attr_e( 'Copy File URL', 'fd3-media-size-manager' ); ?>">
								<span class="dashicons dashicons-admin-links"></span>
							</button>
						</div>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Render the Image Size Generation Controls tab.
	 */
	private function render_sizes_tab() {
		if ( ! current_user_can( 'manage_options' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'You do not have permission to modify image size settings.', 'fd3-media-size-manager' ) . '</p></div>';
			return;
		}

		$all_sizes          = $this->settings->get_registered_image_sizes();
		$disabled_sizes     = $this->settings->get_disabled_sizes();
		$big_image_disabled = $this->settings->is_big_image_threshold_disabled();

		// Only shows a notice after the nonce-checked save redirect; no data is changed here.
		if ( isset( $_GET['updated'] ) && '1' === sanitize_key( wp_unslash( $_GET['updated'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Image size generation settings saved successfully. Future image uploads will respect your preferences.', 'fd3-media-size-manager' ) . '</p></div>';
		}
		?>
		<div class="fd3msm-settings-container">
			<div class="fd3msm-settings-card">
				<div class="fd3msm-card-header">
					<h2><?php esc_html_e( 'Control WordPress Automatic Image Generation', 'fd3-media-size-manager' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'Every time an image is uploaded, WordPress automatically crops and saves multiple copies for every registered image size. If your theme or site does not use certain sizes, disabling them here stops WordPress from creating them on future uploads, saving significant disk space and backup bandwidth.', 'fd3-media-size-manager' ); ?>
					</p>
				</div>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="fd3msm_save_settings" />
					<?php wp_nonce_field( 'fd3msm_save_settings_nonce', 'fd3msm_nonce' ); ?>

					<table class="wp-list-table widefat fixed striped fd3msm-settings-table">
						<thead>
							<tr>
								<th class="check-column"><span class="screen-reader-text"><?php esc_html_e( 'Enable / Disable', 'fd3-media-size-manager' ); ?></span></th>
								<th><?php esc_html_e( 'Size Name / Handle', 'fd3-media-size-manager' ); ?></th>
								<th><?php esc_html_e( 'Target Dimensions', 'fd3-media-size-manager' ); ?></th>
								<th><?php esc_html_e( 'Crop Behavior', 'fd3-media-size-manager' ); ?></th>
								<th><?php esc_html_e( 'Registered By', 'fd3-media-size-manager' ); ?></th>
								<th><?php esc_html_e( 'Status', 'fd3-media-size-manager' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php
							foreach ( $all_sizes as $key => $size ) :
								$is_disabled = in_array( $key, $disabled_sizes, true );
								?>
							<tr class="<?php echo $is_disabled ? 'fd3msm-row-disabled' : ''; ?>">
								<td class="check-column">
									<label class="fd3msm-toggle-switch">
										<input type="checkbox" 
												name="fd3msm_disabled_sizes[]" 
												value="<?php echo esc_attr( $key ); ?>" 
												<?php checked( $is_disabled, true ); ?> />
										<span class="fd3msm-slider"></span>
									</label>
								</td>
								<td>
									<strong><?php echo esc_html( $size['name'] ); ?></strong>
									<code><?php echo esc_html( $key ); ?></code>
								</td>
								<td>
									<?php
									if ( $size['width'] > 0 && $size['height'] > 0 ) {
										/* translators: 1: width in pixels, 2: height in pixels. */
										printf( esc_html__( '%1$s × %2$s px', 'fd3-media-size-manager' ), esc_html( number_format_i18n( $size['width'] ) ), esc_html( number_format_i18n( $size['height'] ) ) );
									} elseif ( $size['width'] > 0 ) {
										/* translators: %s: width in pixels. */
										printf( esc_html__( '%s px width (proportional)', 'fd3-media-size-manager' ), esc_html( number_format_i18n( $size['width'] ) ) );
									} elseif ( $size['height'] > 0 ) {
										/* translators: %s: height in pixels. */
										printf( esc_html__( '%s px height (proportional)', 'fd3-media-size-manager' ), esc_html( number_format_i18n( $size['height'] ) ) );
									} else {
										esc_html_e( 'Flexible', 'fd3-media-size-manager' );
									}
									?>
								</td>
								<td>
									<?php echo $size['crop'] ? esc_html__( 'Hard Crop (Exact)', 'fd3-media-size-manager' ) : esc_html__( 'Proportional (Fit)', 'fd3-media-size-manager' ); ?>
								</td>
								<td>
									<span class="fd3msm-badge fd3msm-badge-source"><?php echo esc_html( $size['source'] ); ?></span>
								</td>
								<td>
									<?php if ( $is_disabled ) : ?>
										<span class="fd3msm-status-disabled"><span class="dashicons dashicons-no-alt"></span> <?php esc_html_e( 'Disabled (Will not generate)', 'fd3-media-size-manager' ); ?></span>
									<?php else : ?>
										<span class="fd3msm-status-enabled"><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e( 'Active (Generates on upload)', 'fd3-media-size-manager' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<?php endforeach; ?>
						</tbody>
					</table>

					<div class="fd3msm-settings-section fd3msm-big-image-section">
						<h3><?php esc_html_e( 'WordPress Big Image Threshold (-scaled.jpg)', 'fd3-media-size-manager' ); ?></h3>
						<p class="description">
							<?php esc_html_e( 'Starting in WordPress 5.3, any uploaded image larger than 2560px is automatically duplicated into a new "-scaled.jpg" file while keeping the massive original untouched. This effectively doubles the storage space for high-resolution uploads.', 'fd3-media-size-manager' ); ?>
						</p>
						<label class="fd3msm-checkbox-label">
							<input type="checkbox" name="fd3msm_disable_big_image" value="1" <?php checked( $big_image_disabled, true ); ?> />
							<strong><?php esc_html_e( 'Disable the 2560px "-scaled" image generator', 'fd3-media-size-manager' ); ?></strong>
							<span class="fd3msm-label-subtext"><?php esc_html_e( 'Check this box if you want WordPress to keep your uploaded full-resolution image directly without generating an extra duplicate scaled file.', 'fd3-media-size-manager' ); ?></span>
						</label>
					</div>

					<div class="fd3msm-submit-wrap">
						<?php submit_button( esc_html__( 'Save Size Generation Preferences', 'fd3-media-size-manager' ), 'primary', 'submit', false ); ?>
					</div>
				</form>
			</div>
		</div>
		<?php
	}
}
