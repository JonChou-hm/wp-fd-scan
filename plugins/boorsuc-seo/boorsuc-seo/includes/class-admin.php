<?php
/**
 * Admin screens and actions.
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

class Admin {

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'load-toplevel_page_boorsuc-seo', array( $this, 'audit_screen_options' ) );
		add_action( 'load-admin_page_boorsuc-seo-issues', array( $this, 'set_issues_page_title' ) );
		add_filter( 'set_screen_option_boorsuc_seo_audit_per_page', array( $this, 'set_audit_screen_option' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_menu_icon_style' ) );
		add_action( 'wp_ajax_boorsuc_seo_start_audit', array( $this, 'ajax_start_audit' ) );
		add_action( 'wp_ajax_boorsuc_seo_run_audit_batch', array( $this, 'ajax_run_audit_batch' ) );
		add_action( 'wp_ajax_boorsuc_seo_get_audit_progress', array( $this, 'ajax_get_audit_progress' ) );
		add_action( 'wp_ajax_boorsuc_seo_ai_suggest_fix', array( $this, 'ajax_ai_suggest_fix' ) );
		add_action( 'wp_ajax_boorsuc_seo_ai_apply_fix', array( $this, 'ajax_ai_apply_fix' ) );
		add_action( 'admin_notices', array( $this, 'maybe_notice_install_pro' ) );
		add_action( 'admin_post_boorsuc_seo_run_audit', array( $this, 'handle_run_audit' ) );
		add_action( 'admin_post_boorsuc_seo_run_audit_post', array( $this, 'handle_run_audit_post' ) );
		add_action( 'admin_post_boorsuc_seo_issue_status', array( $this, 'handle_issue_status' ) );
		add_action( 'admin_post_boorsuc_seo_clear_history', array( $this, 'handle_clear_history' ) );
	}

	public function audit_screen_options(): void {
		add_screen_option(
			'per_page',
			array(
				'label'   => __( 'Audit rows per page', 'boorsuc-seo' ),
				'default' => 20,
				'option'  => 'boorsuc_seo_audit_per_page',
			)
		);
	}

	/**
	 * Hidden issues screen: WordPress cannot resolve a title for parentless submenu pages.
	 */
	public function set_issues_page_title(): void {
		global $title;

		$title = __( 'Post issues', 'boorsuc-seo' );
	}

	/**
	 * @param mixed  $status Screen option save status.
	 * @param string $option Option name.
	 * @param mixed  $value  New value.
	 * @return mixed
	 */
	public function set_audit_screen_option( $status, $option, $value ) {
		unset( $status, $option );

		return max( 1, min( 100, (int) $value ) );
	}

	/**
	 * Logo + plugin name shown at the top of admin screens.
	 */
	private function render_plugin_branding(): void {
		$logo_url = $this->get_brand_logo_url();
		?>
		<div class="boorsuc-seo-brand">
			<?php if ( '' !== $logo_url ) : ?>
				<img
					src="<?php echo esc_url( $logo_url ); ?>"
					alt=""
					class="boorsuc-seo-brand__logo"
					width="auto"
					height="60"
					decoding="async"
				/>
			<?php endif; ?>
			<!-- <span class="boorsuc-seo-brand__name"><?php esc_html_e( 'Boorsuc SEO', 'boorsuc-seo' ); ?></span> -->
		</div>
		<?php
	}

	private function get_brand_logo_url(): string {
		$relative = 'assets/images/bursuc-wide.png';
		$path     = BOORSUC_SEO_PATH . $relative;

		if ( is_readable( $path ) ) {
			return BOORSUC_SEO_URL . $relative . '?ver=' . rawurlencode( BOORSUC_SEO_VERSION );
		}

		/**
		 * Brand logo URL when the bundled file is not present.
		 *
		 * @param string $url Empty by default.
		 */
		$filtered = apply_filters( 'boorsuc_seo_brand_logo_url', '' );

		return is_string( $filtered ) ? esc_url( $filtered ) : '';
	}

	/**
	 * Small logo used for the left-hand WordPress admin menu item.
	 */
	private function get_menu_icon_url(): string {
		$relative = 'assets/images/bursuc-menu-icon.png';
		$path     = BOORSUC_SEO_PATH . $relative;

		if ( is_readable( $path ) ) {
			return BOORSUC_SEO_URL . $relative . '?ver=' . rawurlencode( BOORSUC_SEO_VERSION );
		}

		/**
		 * Admin menu icon URL when the bundled file is not present.
		 *
		 * @param string $url Empty by default.
		 */
		$filtered = apply_filters( 'boorsuc_seo_menu_icon_url', '' );

		return is_string( $filtered ) ? esc_url( $filtered ) : '';
	}

	public function register_menu(): void {
		$menu_icon = $this->get_menu_icon_url();
		if ( '' === $menu_icon ) {
			$menu_icon = 'dashicons-search';
		}

		add_menu_page(
			__( 'Boorsuc SEO', 'boorsuc-seo' ),
			__( 'Boorsuc SEO', 'boorsuc-seo' ),
			'manage_options',
			'boorsuc-seo',
			array( $this, 'render_audit_page' ),
			$menu_icon,
			59
		);

		add_submenu_page(
			'boorsuc-seo',
			__( 'Content audit', 'boorsuc-seo' ),
			__( 'Content audit', 'boorsuc-seo' ),
			'manage_options',
			'boorsuc-seo',
			array( $this, 'render_audit_page' )
		);

		add_submenu_page(
			'boorsuc-seo',
			__( 'Settings', 'boorsuc-seo' ),
			__( 'Settings', 'boorsuc-seo' ),
			'manage_options',
			'boorsuc-settings',
			array( $this, 'render_settings_page' )
		);

		add_submenu_page(
			'boorsuc-seo',
			__( 'Audit history', 'boorsuc-seo' ),
			__( 'Audit history', 'boorsuc-seo' ),
			'manage_options',
			'boorsuc-seo-history',
			array( $this, 'render_history_page' )
		);

		add_submenu_page(
			'',
			__( 'Post issues', 'boorsuc-seo' ),
			__( 'Post issues', 'boorsuc-seo' ),
			'manage_options',
			'boorsuc-seo-issues',
			array( $this, 'render_issues_page' )
		);
	}

	/**
	 * Styles for the custom admin sidebar icon (loads on all admin screens).
	 */
	public function enqueue_menu_icon_style(): void {
		if ( '' === $this->get_menu_icon_url() ) {
			return;
		}

		$css = '#adminmenu #toplevel_page_boorsuc-seo .wp-menu-image img {
	width: 20px;
	height: 20px;
	object-fit: contain;
	padding: 7px 0 0;
	opacity: 0.85;
}
#adminmenu #toplevel_page_boorsuc-seo:hover .wp-menu-image img,
#adminmenu #toplevel_page_boorsuc-seo.wp-has-current-submenu .wp-menu-image img,
#adminmenu #toplevel_page_boorsuc-seo.current .wp-menu-image img {
	opacity: 1;
}';

		wp_register_style( 'boorsuc-seo-menu-icon', false, array(), BOORSUC_SEO_VERSION );
		wp_enqueue_style( 'boorsuc-seo-menu-icon' );
		wp_add_inline_style( 'boorsuc-seo-menu-icon', $css );
	}

	/**
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$allowed_hooks = array(
			'toplevel_page_boorsuc-seo',
			'boorsuc-seo_page_boorsuc-settings',
			'boorsuc-seo_page_boorsuc-seo-history',
			'admin_page_boorsuc-seo-issues',
		);

		$allowed_pages = array( 'boorsuc-seo', 'boorsuc-settings', 'boorsuc-seo-history', 'boorsuc-seo-issues' );

		if ( ! in_array( $hook_suffix, $allowed_hooks, true ) && ! in_array( $page, $allowed_pages, true ) ) {
			return;
		}

		wp_enqueue_style(
			'boorsuc-seo-admin',
			BOORSUC_SEO_URL . 'assets/css/admin.css',
			array( 'list-tables' ),
			BOORSUC_SEO_VERSION
		);

		wp_enqueue_script(
			'boorsuc-seo-admin',
			BOORSUC_SEO_URL . 'assets/js/admin.js',
			array(),
			BOORSUC_SEO_VERSION,
			true
		);

		wp_localize_script(
			'boorsuc-seo-admin',
			'BoorsucSEOAdmin',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'boorsuc_seo_audit_ajax' ),
				'auditPage'  => admin_url( 'admin.php?page=boorsuc-seo' ),
				'autoAudit'  => isset( $_GET['boorsuc_auto_audit'] ) && '1' === sanitize_text_field( wp_unslash( (string) $_GET['boorsuc_auto_audit'] ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'strings'    => array(
					'runningTitle' => __( 'Running audit...', 'boorsuc-seo' ),
					'runningBody'  => __( 'Please keep this tab open. Large sites can take several minutes — audits run in batches.', 'boorsuc-seo' ),
					'starting'     => __( 'Starting audit...', 'boorsuc-seo' ),
					'completed'    => __( 'Audit complete. Loading report...', 'boorsuc-seo' ),
					'failed'           => __( 'Audit failed. Please try again.', 'boorsuc-seo' ),
					'invalidResponse'  => __( 'Server returned an invalid response (not JSON). Check PHP error logs or disable plugins that print notices during AJAX.', 'boorsuc-seo' ),
					/* translators: 1: current item number, 2: total items, 3: percent complete */
					'processing'   => __( 'Processing %1$d of %2$d items (%3$d%%)', 'boorsuc-seo' ),
					'aiGenerate'   => __( 'Generate AI suggestion', 'boorsuc-seo' ),
					'aiApply'      => __( 'Apply suggestion', 'boorsuc-seo' ),
					'aiWorking'    => __( 'Working...', 'boorsuc-seo' ),
					'aiError'      => __( 'AI request failed. Please try again.', 'boorsuc-seo' ),
					'aiConfirmReplace' => __( 'Replace full content will overwrite the current page content. Continue?', 'boorsuc-seo' ),
					'aiHeadingSkipHint'  => __( 'Skipped heading level (e.g. H2 then H4). Click Prepare fix, then Apply — no AI text is needed. Levels are adjusted in your page content or Elementor headings where supported.', 'boorsuc-seo' ),
					'aiHeadingSkipReady' => __( 'Ready. Click Apply suggestion to fix consecutive heading levels automatically.', 'boorsuc-seo' ),
					'aiStaleReady'       => __( 'Ready. Click Apply suggestion to refresh the modified date on this post.', 'boorsuc-seo' ),
					'aiJsonLdReady'      => __( 'Ready. Click Apply suggestion to enable JSON-LD in Boorsuc SEO settings.', 'boorsuc-seo' ),
					'aiFaqSuggestHint'   => __( 'Generate FAQ ideas from your page content. Copy them into your page builder — suggestions are not applied automatically.', 'boorsuc-seo' ),
					'aiFaqSchemaHint'    => __( 'Generate FAQPage schema from the questions and answers already on this page, then Apply. Page content is not changed.', 'boorsuc-seo' ),
					'aiFaqSuggestOnly'   => __( 'Copy these questions and answers into your page builder. This plugin does not insert FAQs for you.', 'boorsuc-seo' ),
					'aiFaqSchemaReady'   => __( 'Review the FAQ pairs below, edit if needed, then Apply to output FAQPage JSON-LD.', 'boorsuc-seo' ),
					'aiInternalLinksReady'    => __( 'Phrases already in your content, matched to related pages: anchor text | /internal-path. Edit if needed, then Apply.', 'boorsuc-seo' ),
					'aiInternalLinksFallback' => __( 'Matched linkable phrases from your content to site pages (AI was off or unavailable). Edit lines (anchor text | /path), then Apply.', 'boorsuc-seo' ),
					'historyBulkSelectNone'   => __( 'Select at least one audit snapshot to delete.', 'boorsuc-seo' ),
					'historyBulkConfirm'      => __( 'Remove the selected audit runs from history? This cannot be undone.', 'boorsuc-seo' ),
					'historyClearConfirm'     => __( 'Clear the latest audit summary? This cannot be undone.', 'boorsuc-seo' ),
				),
				'isPro' => Pro::is_active(),
			)
		);
	}

	public function render_audit_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'boorsuc-seo' ) );
		}

		$audit  = Audit_Store::get();
		$items  = is_array( $audit['items'] ?? null ) ? $audit['items'] : array();
		$table  = new Audit_List_Table();
		$table->set_items( $items );
		$table->prepare_items();

		$summary     = is_array( $audit['summary'] ?? null ) ? $audit['summary'] : array();
		$completed   = ( is_array( $audit ) && ! empty( $audit['completed_at'] ) ) ? (int) $audit['completed_at'] : 0;
		$settings    = Settings::get();
		$issue_filter = isset( $_GET['issue_filter'] ) ? sanitize_key( wp_unslash( (string) $_GET['issue_filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$issue_code   = isset( $_GET['issue_code'] ) ? sanitize_key( wp_unslash( (string) $_GET['issue_code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! Issue_Display::is_issue_code( $issue_code ) ) {
			$issue_code = '';
		}
		if ( isset( $_GET['audited'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>';
			echo esc_html(
				sprintf(
					/* translators: %d: number of posts scanned */
					__( 'Audit complete. Scanned %d published posts/pages.', 'boorsuc-seo' ),
					isset( $_GET['count'] ) ? absint( wp_unslash( $_GET['count'] ) ) : count( $items ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				)
			);
			echo '</p></div>';
		}

		?>
		<div class="wrap boorsuc-seo-wrap">
			<?php $this->render_plugin_branding(); ?>
			<div class="boorsuc-seo-content-and-toolbar">
				<div>
					<h1><?php esc_html_e( 'Content audit', 'boorsuc-seo' ); ?></h1>
					<p class="description boorsuc-seo-page-tagline">
						<?php esc_html_e( 'Audit, fix, and track content health over time.', 'boorsuc-seo' ); ?>
					</p>
					<p class="description">
						<?php esc_html_e( 'Find stale content, thin pages, heading issues, and broken external links across your site.', 'boorsuc-seo' ); ?>
					</p>

					<div class="boorsuc-seo-toolbar">
						<button type="button" class="button button-primary boorsuc-seo-run-audit" data-boorsuc-run-audit="1">
							<?php esc_html_e( 'Run audit', 'boorsuc-seo' ); ?>
						</button>
						<?php if ( ! empty( $items ) ) : ?>
							<?php
							/**
							 * Pro add-on may print a working Export CSV control and return true.
							 * Free never ships the export handler — only this upsell teaser.
							 *
							 * @param bool $rendered Whether Pro already rendered the button.
							 */
							$pro_export = (bool) apply_filters( 'boorsuc_seo_render_export_csv_button', false );
							if ( ! $pro_export ) :
								?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=boorsuc-settings' ) ); ?>" class="button" title="<?php esc_attr_e( 'CSV export is included with Boorsuc SEO Pro.', 'boorsuc-seo' ); ?>">
									<?php esc_html_e( 'Export CSV (Pro)', 'boorsuc-seo' ); ?>
								</a>
							<?php endif; ?>
						<?php endif; ?>
					</div>
					<p>
							<strong><?php esc_html_e( 'Last run:', 'boorsuc-seo' ); ?></strong>
							<?php
							if ( $completed > 0 ) {
								echo esc_html(
									wp_date(
										get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
										$completed
									)
								);
							} else {
								esc_html_e( 'Never', 'boorsuc-seo' );
							}
							?>
						</p>
						<ul class="boorsuc-seo-summary-stats">
							<li>
								<?php
								echo esc_html(
									sprintf(
										/* translators: %d: post count */
										__( '%d posts scanned', 'boorsuc-seo' ),
										(int) ( $summary['total_posts'] ?? 0 )
									)
								);
								?>
							</li>
							<li>
								<?php
								echo esc_html(
									sprintf(
										/* translators: %d: posts with issues */
										__( '%d with open issues', 'boorsuc-seo' ),
										(int) ( $summary['with_issues'] ?? 0 )
									)
								);
								?>
							</li>
							<?php
							$tier_counts = is_array( $summary['tier_counts'] ?? null ) ? $summary['tier_counts'] : array();
							$tier_labels = Health_Score::tier_labels();
							foreach ( Health_Score::tier_order() as $tier ) :
								$tc = (int) ( $tier_counts[ $tier ] ?? 0 );
								if ( $tc <= 0 ) {
									continue;
								}
								?>
								<li class="boorsuc-seo-stat--tier boorsuc-seo-stat--tier-<?php echo esc_attr( $tier ); ?>">
									<?php
									echo esc_html(
										sprintf(
											/* translators: 1: tier label, 2: count */
											__( '%1$s: %2$d', 'boorsuc-seo' ),
											$tier_labels[ $tier ] ?? $tier,
											$tc
										)
									);
									?>
								</li>
							<?php endforeach; ?>
						</ul>
						<?php
						$by_code       = is_array( $summary['by_code'] ?? null ) ? $summary['by_code'] : array();
						$posts_by_code = is_array( $summary['posts_by_code'] ?? null ) ? $summary['posts_by_code'] : array();
						if ( ! empty( $by_code ) ) :
							?>
							<div class="boorsuc-seo-issue-type-summary">
								<p class="boorsuc-seo-issue-type-summary__label">
									<?php esc_html_e( 'By issue type', 'boorsuc-seo' ); ?>
								</p>
								<ul class="boorsuc-seo-issue-type-chips">
									<?php foreach ( $by_code as $code => $count ) :
										$code  = sanitize_key( (string) $code );
										$count = (int) $count;
										if ( ! Issue_Display::is_issue_code( $code ) || $count <= 0 ) {
											continue;
										}
										$posts_n   = (int) ( $posts_by_code[ $code ] ?? 0 );
										$is_active = $issue_code === $code;
										$chip_url  = Audit_List_Table::filter_url(
											array(
												'issue_code'   => $code,
												'issue_filter' => false,
												'paged'        => false,
											)
										);
										$title_attr = sprintf(
											/* translators: 1: issue count, 2: posts affected */
											__( '%1$d findings on %2$d posts', 'boorsuc-seo' ),
											$count,
											$posts_n
										);
										?>
										<li>
											<a
												href="<?php echo esc_url( $chip_url ); ?>"
												class="boorsuc-seo-issue-chip<?php echo $is_active ? ' is-active' : ''; ?> boorsuc-seo-issue-chip--<?php echo esc_attr( Health_Score::tier_for_code( $code ) ); ?>"
												title="<?php echo esc_attr( $title_attr ); ?>"
											>
												<span class="boorsuc-seo-issue-chip__label"><?php echo esc_html( Issue_Display::code_label( $code ) ); ?></span>
												<span class="boorsuc-seo-issue-chip__count"><?php echo esc_html( (string) $count ); ?></span>
												<?php if ( $posts_n > 0 ) : ?>
													<span class="boorsuc-seo-issue-chip__posts">
														<?php
														echo esc_html(
															sprintf(
																/* translators: %d: number of posts */
																_n( '%d post', '%d posts', $posts_n, 'boorsuc-seo' ),
																$posts_n
															)
														);
														?>
													</span>
												<?php endif; ?>
											</a>
										</li>
									<?php endforeach; ?>
								</ul>
							</div>
						<?php endif; ?>
				</div>
				<?php if ( $completed > 0 ) : ?>
					<div class="boorsuc-seo-summary">
						<?php
						$site_health = (int) ( $summary['site_health_score'] ?? Health_Score::site_average( $items ) );
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Issue_Display::health_score_card()
						echo Issue_Display::health_score_card( $site_health, array(), true );
						?>
					</div>
				<?php else : ?>
					<div class="boorsuc-seo-onboarding">
						<h2 class="boorsuc-seo-onboarding__title"><?php esc_html_e( 'Run your first audit', 'boorsuc-seo' ); ?></h2>
						<p class="boorsuc-seo-onboarding__text">
							<?php esc_html_e( 'Scan published posts and pages to get a health score, open issues per URL, and your latest audit summary.', 'boorsuc-seo' ); ?>
						</p>
						<button type="button" class="button button-primary button-hero boorsuc-seo-run-audit" data-boorsuc-run-audit="1">
							<?php esc_html_e( 'Run your first audit', 'boorsuc-seo' ); ?>
						</button>
						<p class="boorsuc-seo-onboarding__hint description">
							<?php esc_html_e( 'Large sites run in batches — keep this tab open until the progress bar finishes.', 'boorsuc-seo' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=boorsuc-settings#boorsuc-seo-performance' ) ); ?>">
								<?php esc_html_e( 'Performance tips', 'boorsuc-seo' ); ?>
							</a>
						</p>
					</div>
				<?php endif; ?>
			</div>
			<?php if ( ! empty( $items ) ) : ?>
				<div class="boorsuc-seo-audit-table-wrap">
					<div class="boorsuc-seo-audit-controls">
						<ul class="subsubsub">
							<li>
								<a href="<?php echo esc_url( Audit_List_Table::filter_url( array( 'issue_filter' => false, 'issue_code' => false, 'paged' => false ) ) ); ?>" <?php echo ( '' === $issue_filter && '' === $issue_code ) ? 'class="current"' : ''; ?>>
									<?php esc_html_e( 'All', 'boorsuc-seo' ); ?>
								</a> |
							</li>
							<li>
								<a href="<?php echo esc_url( Audit_List_Table::filter_url( array( 'issue_filter' => 'with_issues', 'issue_code' => false, 'paged' => false ) ) ); ?>" <?php echo ( 'with_issues' === $issue_filter && '' === $issue_code ) ? 'class="current"' : ''; ?>>
									<?php esc_html_e( 'With issues', 'boorsuc-seo' ); ?>
								</a> |
							</li>
							<li>
								<a href="<?php echo esc_url( Audit_List_Table::filter_url( array( 'issue_filter' => 'clean', 'issue_code' => false, 'paged' => false ) ) ); ?>" <?php echo ( 'clean' === $issue_filter && '' === $issue_code ) ? 'class="current"' : ''; ?>>
									<?php esc_html_e( 'No issues', 'boorsuc-seo' ); ?>
								</a>
								<?php if ( '' !== $issue_code ) : ?>
									|
								<?php endif; ?>
							</li>
							<?php if ( '' !== $issue_code ) : ?>
								<li>
									<a href="<?php echo esc_url( Audit_List_Table::filter_url( array( 'issue_code' => $issue_code, 'issue_filter' => false, 'paged' => false ) ) ); ?>" class="current">
										<?php echo esc_html( Issue_Display::code_label( $issue_code ) ); ?>
									</a>
								</li>
							<?php endif; ?>
						</ul>

						<?php
						$filtered_total = $table->get_filtered_total();
						$audit_total    = $table->get_audit_total();
						if ( $filtered_total !== $audit_total || isset( $_REQUEST['s'] ) || isset( $_GET['post_type_filter'] ) || '' !== $issue_code ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended
							?>
							<p class="boorsuc-seo-list-count description">
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: filtered count, 2: total audited posts */
										__( 'Showing %1$d of %2$d posts.', 'boorsuc-seo' ),
										$filtered_total,
										$audit_total
									)
								);
								?>
							</p>
						<?php endif; ?>
					</div>

					<form method="get">
						<input type="hidden" name="page" value="boorsuc-seo" />
						<?php if ( '' !== $issue_filter && '' === $issue_code ) : ?>
							<input type="hidden" name="issue_filter" value="<?php echo esc_attr( $issue_filter ); ?>" />
						<?php endif; ?>
						<?php
						$table->display();
						?>
					</form>
				</div>
			<?php endif; ?>

			<p class="description">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: stale days setting */
						__( 'Stale threshold: %d days. Broken link checks are limited per post to keep audits fast.', 'boorsuc-seo' ),
						(int) ( $settings['stale_days'] ?? 365 )
					)
				);
				?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=boorsuc-settings' ) ); ?>">
					<?php esc_html_e( 'Change settings', 'boorsuc-seo' ); ?>
				</a>
				|
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=boorsuc-settings#boorsuc-seo-performance' ) ); ?>">
					<?php esc_html_e( 'Performance & large sites', 'boorsuc-seo' ); ?>
				</a>
			</p>
		</div>
		<div class="boorsuc-seo-audit-overlay" aria-hidden="true">
			<div class="boorsuc-seo-audit-overlay__panel">
				<h2 class="boorsuc-seo-audit-overlay__title"><?php esc_html_e( 'Running audit...', 'boorsuc-seo' ); ?></h2>
				<p class="boorsuc-seo-audit-overlay__message">
					<?php esc_html_e( 'Please keep this tab open. Large sites can take several minutes — audits run in batches.', 'boorsuc-seo' ); ?>
				</p>
				<div class="boorsuc-seo-audit-overlay__progress">
					<div class="boorsuc-seo-audit-overlay__bar" style="width:0%"></div>
				</div>
				<p class="boorsuc-seo-audit-overlay__status"><?php esc_html_e( 'Starting audit...', 'boorsuc-seo' ); ?></p>
			</div>
		</div>
		<?php
	}

	public function render_issues_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'boorsuc-seo' ) );
		}

		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $post_id <= 0 ) {
			wp_safe_redirect( admin_url( 'admin.php?page=boorsuc-seo' ) );
			exit;
		}

		$item = Audit_Store::get_item_for_post( $post_id );

		if ( null === $item ) {
			wp_die(
				esc_html__( 'No audit data for this post. Run a content audit first.', 'boorsuc-seo' ),
				esc_html__( 'Boorsuc SEO', 'boorsuc-seo' ),
				array( 'back_link' => true )
			);
		}

		$issues_raw   = is_array( $item['issues'] ?? null ) ? $item['issues'] : array();
		$status_map   = Issue_Status::get_map( $post_id );
		$issues         = Issue_Status::with_status( $issues_raw, $status_map );
		$open_issues    = Issue_Status::open_only( $issues );
		$score_issues   = Issue_Status::affects_score( $issues );
		$health         = Health_Score::calculate( $score_issues );
		$sorted_issues  = Health_Score::sort_issues_by_tier( $issues );
		$type         = (string) ( $item['post_type'] ?? '' );
		$type_obj   = get_post_type_object( $type );
		$type_label = $type_obj->labels->singular_name ?? $type;
		$modified   = (string) ( $item['modified'] ?? '' );
		$view_link  = (string) ( $item['view_link'] ?? '' );
		$edit_link  = Audit_Runner::edit_link_for_post( $post_id, $type );
		if ( '' === $edit_link ) {
			$edit_link = (string) ( $item['edit_link'] ?? '' );
		}
		$list_url   = admin_url( 'admin.php?page=boorsuc-seo' );
		$rerun_url  = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'boorsuc_seo_run_audit_post',
					'post_id' => $post_id,
				),
				admin_url( 'admin-post.php' )
			),
			'boorsuc_seo_run_audit_post'
		);

		?>
		<div class="wrap boorsuc-seo-wrap boorsuc-seo-wrap--issues">
			<?php $this->render_plugin_branding(); ?>
			<p>
				<a href="<?php echo esc_url( $list_url ); ?>" style="color: #0aad1a;font-size: 14px;font-weight: 500;
    text-transform: none; text-decoration: none;">&larr; <?php esc_html_e( 'Back to content audit', 'boorsuc-seo' ); ?></a>
			</p>
			<div class="boorsuc-seo-post-header">
				<h1><?php echo esc_html( (string) ( $item['title'] ?? __( '(no title)', 'boorsuc-seo' ) ) ); ?></h1>

				<div class="boorsuc-seo-post-meta">
					<span><?php echo esc_html( $type_label ); ?></span>
					<?php if ( '' !== $modified ) : ?>
						<span>&middot; <?php esc_html_e( 'Updated', 'boorsuc-seo' ); ?> <?php echo esc_html( mysql2date( get_option( 'date_format' ), $modified ) ); ?></span>
					<?php endif; ?>
					<span>&middot; <?php
					echo esc_html(
						sprintf(
							/* translators: %d: number of issues */
							_n( '%d issue', '%d issues', count( $score_issues ), 'boorsuc-seo' ),
							count( $score_issues )
						)
					);
					?></span>
					<?php if ( count( $open_issues ) < count( $score_issues ) ) : ?>
						<span>&middot; <?php
						$left_unsolved = count( $score_issues ) - count( $open_issues );
						echo esc_html(
							sprintf(
								/* translators: %d: number of issues left unsolved */
								_n( '%d left unsolved', '%d left unsolved', $left_unsolved, 'boorsuc-seo' ),
								$left_unsolved
							)
						);
						?></span>
					<?php endif; ?>
				</div>

				<?php
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Issue_Display::health_score_card()
				echo Issue_Display::health_score_card( (int) $health['score'], $health['deductions'] );
				?>

				<p class="boorsuc-seo-post-links">
					<?php if ( '' !== $view_link ) : ?>
						<a href="<?php echo esc_url( $view_link ); ?>" class="button" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View page', 'boorsuc-seo' ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $edit_link ) : ?>
						<a href="<?php echo esc_url( $edit_link ); ?>" class="button"><?php esc_html_e( 'Edit page', 'boorsuc-seo' ); ?></a>
					<?php endif; ?>
					<a href="<?php echo esc_url( $rerun_url ); ?>" class="button"><?php esc_html_e( 'Run audit again', 'boorsuc-seo' ); ?></a>
				</p>
			</div>
			<?php if ( empty( $issues ) ) : ?>
				<div class="notice notice-success inline">
					<p><?php esc_html_e( 'No issues were found for this post in the last audit.', 'boorsuc-seo' ); ?></p>
				</div>
			<?php else : ?>
				<?php if ( empty( $score_issues ) && ! empty( $issues ) ) : ?>
					<div class="notice notice-info inline">
						<p><?php esc_html_e( 'All issues are marked resolved. SEO Health is 100 until new findings appear on the next audit.', 'boorsuc-seo' ); ?></p>
					</div>
				<?php endif; ?>
				<div class="boorsuc-seo-issues-table-wrap">
				<table class="widefat striped boorsuc-seo-issues-table">
					<thead>
						<tr>
							<th class="col-severity"><?php esc_html_e( 'Priority', 'boorsuc-seo' ); ?></th>
							<th class="col-finding"><?php esc_html_e( 'Finding', 'boorsuc-seo' ); ?></th>
							<th class="col-actions"><?php esc_html_e( 'Actions', 'boorsuc-seo' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $sorted_issues as $issue ) : ?>
							<?php
							if ( ! is_array( $issue ) ) {
								continue;
							}
							$message  = (string) ( $issue['message'] ?? '' );
							$code     = (string) ( $issue['code'] ?? '' );
							$status   = (string) ( $issue['status'] ?? Issue_Status::STATUS_OPEN );

							$base_args = array(
								'action'  => 'boorsuc_seo_issue_status',
								'post_id' => $post_id,
								'code'    => $code,
							);

							$dismiss_url = wp_nonce_url(
								add_query_arg( array_merge( $base_args, array( 'status' => Issue_Status::STATUS_DISMISSED ) ), admin_url( 'admin-post.php' ) ),
								'boorsuc_seo_issue_status'
							);
							$activate_url = wp_nonce_url(
								add_query_arg( array_merge( $base_args, array( 'status' => Issue_Status::STATUS_OPEN ) ), admin_url( 'admin-post.php' ) ),
								'boorsuc_seo_issue_status'
							);

							$is_inactive  = Issue_Status::STATUS_OPEN !== $status;
							$issue_meta   = is_array( $issue['meta'] ?? null ) ? $issue['meta'] : array();
							$issue_url    = esc_url( (string) ( $issue_meta['url'] ?? '' ) );
							?>
							<tr<?php echo $is_inactive ? ' class="boorsuc-seo-issue-row--inactive"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
								<td class="col-severity">
									<?php echo Issue_Display::tier_badge_for_issue( $issue ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</td>
								<td class="col-finding">
									<p class="boorsuc-seo-issue-message"><?php echo esc_html( $message ); ?></p>
									<?php if ( '' !== $code ) : ?>
										<p class="boorsuc-seo-issue-code"><strong><?php esc_html_e( 'SEO issue code:', 'boorsuc-seo' ); ?></strong><code><?php echo esc_html( $code ); ?></code></p>
									<?php endif; ?>
									<p class="boorsuc-seo-issue-status"><strong><?php esc_html_e( 'Status:', 'boorsuc-seo' ); ?></strong>
										<?php
										if ( Issue_Status::STATUS_DISMISSED === $status ) {
											esc_html_e( 'Left unsolved', 'boorsuc-seo' );
										} elseif ( Issue_Status::STATUS_RESOLVED === $status ) {
											esc_html_e( 'Resolved', 'boorsuc-seo' );
										} else {
											esc_html_e( 'Open', 'boorsuc-seo' );
										}
										?>
									</p>
									<h3><?php esc_html_e( 'Hints:', 'boorsuc-seo' ); ?></h3>
									<?php
									$hint    = Issue_Display::resolve_hint( $code, $post_id );
									$impact  = Issue_Display::search_impact( $code );
									$extra   = Issue_Display::resolve_extra_html( $issue );
									if ( '' !== $hint || '' !== $impact || '' !== $extra ) :
										?>
										<div class="boorsuc-seo-resolve-hint">
											<?php if ( '' !== $impact ) : ?>
												<p class="boorsuc-seo-search-impact">
													<strong><?php esc_html_e( 'Why it matters for search:', 'boorsuc-seo' ); ?></strong>
													<?php echo esc_html( $impact ); ?>
												</p>
											<?php endif; ?>
											<?php if ( '' !== $hint ) : ?>
												<p class="boorsuc-seo-resolve-hint__text">
													<strong><?php esc_html_e( 'How to resolve:', 'boorsuc-seo' ); ?></strong>
													<?php echo esc_html( $hint ); ?>
												</p>
											<?php endif; ?>
											<?php
											if ( '' !== $extra ) {
												// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Issue_Display::resolve_extra_html()
												echo $extra;
											}
											?>
										</div>
									<?php endif; ?>
								</td>
								<td class="col-actions">
									<div class="boorsuc-seo-issue-actions">
										<?php if ( ! $is_inactive ) : ?>
											<a class="button button-small" href="<?php echo esc_url( $dismiss_url ); ?>">
												<?php esc_html_e( 'Leave unsolved', 'boorsuc-seo' ); ?>
											</a>
											<?php if ( '' !== $edit_link ) : ?>
												<a class="button button-small button-primary" href="<?php echo esc_url( $edit_link ); ?>">
													<?php esc_html_e( 'Resolve', 'boorsuc-seo' ); ?>
												</a>
											<?php endif; ?>

											<button
												type="button"
												class="button button-small boorsuc-seo-ai-resolve"
												data-ai-post-id="<?php echo esc_attr( (string) $post_id ); ?>"
												data-ai-issue-code="<?php echo esc_attr( $code ); ?>"
												data-ai-issue-message="<?php echo esc_attr( $message ); ?>"
												<?php if ( '' !== $issue_url ) : ?>
													data-ai-issue-url="<?php echo esc_attr( $issue_url ); ?>"
												<?php endif; ?>
											>
												<?php esc_html_e( 'Resolve with AI', 'boorsuc-seo' ); ?>
											</button>
										<?php else : ?>
											<a class="button button-small" href="<?php echo esc_url( $activate_url ); ?>">
												<?php esc_html_e( 'Activate issue', 'boorsuc-seo' ); ?>
											</a>
										<?php endif; ?>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				</div>

				<div class="boorsuc-seo-ai-modal" aria-hidden="true">
					<div class="boorsuc-seo-ai-modal__panel" role="dialog" aria-modal="true" aria-labelledby="boorsuc-seo-ai-title">
						<h2 id="boorsuc-seo-ai-title"><?php esc_html_e( 'Resolve with AI (Test)', 'boorsuc-seo' ); ?></h2>
						<p class="boorsuc-seo-ai-modal__message"><?php esc_html_e( 'Generate one suggestion, edit it if needed, then apply manually.', 'boorsuc-seo' ); ?></p>
						<p class="boorsuc-seo-ai-modal__status"></p>
						<textarea class="boorsuc-seo-ai-modal__editor" rows="12" placeholder="<?php echo esc_attr__( 'AI suggestion appears here...', 'boorsuc-seo' ); ?>"></textarea>
						<div class="boorsuc-seo-ai-modal__meta"></div>
						<div class="boorsuc-seo-ai-modal__strategy">
							<label for="boorsuc-seo-ai-apply-strategy"><?php esc_html_e( 'Content apply mode', 'boorsuc-seo' ); ?></label>
							<select id="boorsuc-seo-ai-apply-strategy" class="boorsuc-seo-ai-apply-strategy">
								<option value="append"><?php esc_html_e( 'Append to existing content (safer)', 'boorsuc-seo' ); ?></option>
								<option value="replace"><?php esc_html_e( 'Replace full content', 'boorsuc-seo' ); ?></option>
							</select>
						</div>
						<div class="boorsuc-seo-ai-modal__actions">
							<button type="button" class="button button-secondary boorsuc-seo-ai-generate"><?php esc_html_e( 'Generate AI suggestion', 'boorsuc-seo' ); ?></button>
							<button type="button" class="button button-primary boorsuc-seo-ai-apply"><?php esc_html_e( 'Apply suggestion', 'boorsuc-seo' ); ?></button>
							<button type="button" class="button boorsuc-seo-ai-close"><?php esc_html_e( 'Close', 'boorsuc-seo' ); ?></button>
						</div>
					</div>
				</div>
				<p class="description boorsuc-seo-pro-note">
					<?php esc_html_e( 'AI test mode supports all issue codes and always requires manual approval before apply.', 'boorsuc-seo' ); ?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	public function handle_issue_status(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to update issues.', 'boorsuc-seo' ) );
		}

		check_admin_referer( 'boorsuc_seo_issue_status' );

		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code    = isset( $_GET['code'] ) ? sanitize_key( wp_unslash( (string) $_GET['code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status  = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( (string) $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $post_id > 0 && '' !== $code ) {
			$previous = Issue_Status::get_map( $post_id );
			$prev     = $previous[ $code ] ?? Issue_Status::STATUS_OPEN;

			Issue_Status::set( $post_id, $code, $status );

			$normalized = Issue_Status::normalize_status( $status );
			if ( Issue_Status::STATUS_DISMISSED === $normalized ) {
				do_action( 'boorsuc_seo_history_event', 'dismissed', $post_id, $code );
			} elseif ( Issue_Status::STATUS_RESOLVED === $normalized ) {
				do_action( 'boorsuc_seo_history_event', 'resolved_manual', $post_id, $code );
			} elseif ( Issue_Status::STATUS_OPEN === $normalized && Issue_Status::STATUS_OPEN !== $prev ) {
				do_action( 'boorsuc_seo_history_event', 'reopened', $post_id, $code );
			}
		}

		wp_safe_redirect( Issue_Display::issues_url( $post_id ) );
		exit;
	}

	public function render_history_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'boorsuc-seo' ) );
		}

		/**
		 * Pro add-on may render the full history page and return true.
		 *
		 * @param bool $rendered Default false.
		 */
		if ( true === apply_filters( 'boorsuc_seo_render_pro_history', false ) ) {
			return;
		}

		if ( isset( $_GET['history_cleared'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Latest audit summary cleared.', 'boorsuc-seo' ) . '</p></div>';
		}

		$latest = $this->get_free_latest_audit_summary();
		$clear_url = wp_nonce_url( admin_url( 'admin-post.php?action=boorsuc_seo_clear_history' ), 'boorsuc_seo_clear_history' );

		?>
		<div class="wrap boorsuc-seo-wrap">
			<?php $this->render_plugin_branding(); ?>
			<h1><?php esc_html_e( 'Audit history', 'boorsuc-seo' ); ?></h1>
			<p class="description boorsuc-seo-page-tagline">
				<?php esc_html_e( 'Audit, fix, and track content health over time.', 'boorsuc-seo' ); ?>
			</p>
			<p class="description">
				<?php esc_html_e( 'Summary of your latest completed audit. Boorsuc SEO Pro adds multi-run history, trends, activity log, CSV export, and scheduled audits as separate add-on features.', 'boorsuc-seo' ); ?>
			</p>

			<?php if ( null === $latest ) : ?>
				<div class="boorsuc-seo-onboarding">
					<h2 class="boorsuc-seo-onboarding__title"><?php esc_html_e( 'No audit yet', 'boorsuc-seo' ); ?></h2>
					<p class="boorsuc-seo-onboarding__text">
						<?php esc_html_e( 'Run a content audit to see a summary of open issues for your latest scan.', 'boorsuc-seo' ); ?>
					</p>
					<a
						class="button button-primary button-hero"
						href="<?php echo esc_url( admin_url( 'admin.php?page=boorsuc-seo&boorsuc_auto_audit=1' ) ); ?>"
					>
						<?php esc_html_e( 'Run your first audit', 'boorsuc-seo' ); ?>
					</a>
					<p class="boorsuc-seo-onboarding__hint description">
						<?php esc_html_e( 'You can also start from Content audit anytime.', 'boorsuc-seo' ); ?>
					</p>
				</div>
			<?php else : ?>
				<p class="boorsuc-seo-history-export">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=boorsuc-settings' ) ); ?>" class="button" title="<?php esc_attr_e( 'CSV export is included with Boorsuc SEO Pro.', 'boorsuc-seo' ); ?>">
						<?php esc_html_e( 'Export CSV (Pro)', 'boorsuc-seo' ); ?>
					</a>
					<a
						href="<?php echo esc_url( $clear_url ); ?>"
						class="button button-link-delete boorsuc-seo-history-clear"
					>
						<?php esc_html_e( 'Clear latest summary', 'boorsuc-seo' ); ?>
					</a>
				</p>

				<div class="boorsuc-seo-history-cards">
					<div class="boorsuc-seo-history-card">
						<span class="boorsuc-seo-history-card__label"><?php esc_html_e( 'Open issues (latest audit)', 'boorsuc-seo' ); ?></span>
						<strong class="boorsuc-seo-history-card__value"><?php echo esc_html( (string) (int) ( $latest['open_issues'] ?? 0 ) ); ?></strong>
						<span class="boorsuc-seo-history-card__meta">
							<?php
							echo esc_html(
								wp_date(
									get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
									(int) ( $latest['completed_at'] ?? 0 )
								)
							);
							?>
						</span>
					</div>
					<div class="boorsuc-seo-history-card">
						<span class="boorsuc-seo-history-card__label"><?php esc_html_e( 'Left unsolved (latest)', 'boorsuc-seo' ); ?></span>
						<strong class="boorsuc-seo-history-card__value"><?php echo esc_html( (string) (int) ( $latest['dismissed_issues'] ?? 0 ) ); ?></strong>
					</div>
					<div class="boorsuc-seo-history-card">
						<span class="boorsuc-seo-history-card__label"><?php esc_html_e( 'Marked resolved (latest)', 'boorsuc-seo' ); ?></span>
						<strong class="boorsuc-seo-history-card__value"><?php echo esc_html( (string) (int) ( $latest['resolved_marked'] ?? 0 ) ); ?></strong>
					</div>
					<div class="boorsuc-seo-history-card">
						<span class="boorsuc-seo-history-card__label"><?php esc_html_e( 'Posts scanned (latest)', 'boorsuc-seo' ); ?></span>
						<strong class="boorsuc-seo-history-card__value"><?php echo esc_html( (string) (int) ( $latest['total_posts'] ?? 0 ) ); ?></strong>
					</div>
				</div>
			<?php endif; ?>

			<?php Pro::render_history_teaser_cards(); ?>
		</div>
		<?php
	}

	/**
	 * Latest audit summary for the free history page (Audit_Store only).
	 *
	 * @return array<string, mixed>|null
	 */
	private function get_free_latest_audit_summary(): ?array {
		$audit = Audit_Store::get();
		if ( ! is_array( $audit ) ) {
			return null;
		}

		$items   = is_array( $audit['items'] ?? null ) ? $audit['items'] : array();
		$summary = is_array( $audit['summary'] ?? null ) ? $audit['summary'] : array();
		if ( empty( $items ) && empty( $summary ) ) {
			return null;
		}

		$open_issues      = 0;
		$dismissed_issues = 0;
		$resolved_marked  = 0;

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$post_id    = (int) ( $item['post_id'] ?? 0 );
			$status_map = $post_id > 0 ? Issue_Status::get_map( $post_id ) : array();
			$issues     = is_array( $item['issues'] ?? null ) ? $item['issues'] : array();

			foreach ( $issues as $issue ) {
				if ( ! is_array( $issue ) ) {
					continue;
				}

				$code   = sanitize_key( (string) ( $issue['code'] ?? '' ) );
				$status = $status_map[ $code ] ?? Issue_Status::STATUS_OPEN;

				if ( Issue_Status::STATUS_DISMISSED === $status ) {
					++$dismissed_issues;
					continue;
				}

				if ( Issue_Status::STATUS_RESOLVED === $status ) {
					++$resolved_marked;
					continue;
				}

				++$open_issues;
			}
		}

		if ( empty( $items ) ) {
			$open_issues = (int) ( $summary['issue_counts']['error'] ?? 0 )
				+ (int) ( $summary['issue_counts']['warning'] ?? 0 )
				+ (int) ( $summary['issue_counts']['info'] ?? 0 );
		}

		return array(
			'completed_at'     => (int) ( $audit['completed_at'] ?? time() ),
			'total_posts'      => ! empty( $items ) ? count( $items ) : (int) ( $summary['total_posts'] ?? 0 ),
			'open_issues'      => $open_issues,
			'dismissed_issues' => $dismissed_issues,
			'resolved_marked'  => $resolved_marked,
		);
	}

	public function handle_clear_history(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage audit history.', 'boorsuc-seo' ) );
		}

		check_admin_referer( 'boorsuc_seo_clear_history' );

		$redirect_to = isset( $_GET['redirect_to'] ) ? sanitize_key( wp_unslash( (string) $_GET['redirect_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// Settings "Clear all history" (Pro) keeps the latest Audit_Store row; free history clear wipes it.
		if ( 'settings' !== $redirect_to ) {
			Audit_Store::clear();
		}

		/**
		 * Pro add-on clears multi-run snapshots and activity events.
		 */
		do_action( 'boorsuc_seo_clear_history' );

		// Free-only leftover cleanup when Pro history class is not loaded.
		if ( ! class_exists( __NAMESPACE__ . '\\Audit_History' ) ) {
			delete_option( 'boorsuc_seo_audit_snapshots' );
			delete_option( 'boorsuc_seo_audit_events' );
		}

		if ( 'settings' === $redirect_to ) {
			wp_safe_redirect( admin_url( 'admin.php?page=boorsuc-settings&history_cleared=1#boorsuc-seo-history-retention' ) );
		} else {
			wp_safe_redirect( admin_url( 'admin.php?page=boorsuc-seo-history&history_cleared=1' ) );
		}
		exit;
	}

	public function handle_run_audit_post(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to run audits.', 'boorsuc-seo' ) );
		}

		check_admin_referer( 'boorsuc_seo_run_audit_post' );

		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $post_id > 0 ) {
			Audit_Runner::run_for_post( $post_id );
		}

		wp_safe_redirect( add_query_arg( array( 'reran' => '1' ), Issue_Display::issues_url( $post_id ) ) );
		exit;
	}

	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'boorsuc-seo' ) );
		}

		if ( isset( $_GET['history_cleared'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Latest audit summary cleared.', 'boorsuc-seo' ) . '</p></div>';
		}

		if ( isset( $_POST['boorsuc_seo_settings_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['boorsuc_seo_settings_nonce'] ) ), 'boorsuc_seo_save_settings' ) ) {
			$input = array(
				'stale_days'           => isset( $_POST['stale_days'] ) ? (int) $_POST['stale_days'] : 365,
				'thin_content_words'   => isset( $_POST['thin_content_words'] ) ? (int) $_POST['thin_content_words'] : 300,
				'title_min_length'     => isset( $_POST['title_min_length'] ) ? (int) $_POST['title_min_length'] : 30,
				'title_max_length'     => isset( $_POST['title_max_length'] ) ? (int) $_POST['title_max_length'] : 60,
				'title_min_words'      => isset( $_POST['title_min_words'] ) ? (int) $_POST['title_min_words'] : 4,
				'meta_min_length'      => isset( $_POST['meta_min_length'] ) ? (int) $_POST['meta_min_length'] : 50,
				'meta_max_length'      => isset( $_POST['meta_max_length'] ) ? (int) $_POST['meta_max_length'] : 160,
				'check_broken_links'   => ! empty( $_POST['check_broken_links'] ),
				'max_links_per_post'   => isset( $_POST['max_links_per_post'] ) ? (int) $_POST['max_links_per_post'] : 15,
				'post_types'           => isset( $_POST['post_types'] ) && is_array( $_POST['post_types'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['post_types'] ) ) : array(),
				'auto_meta_description' => ! empty( $_POST['auto_meta_description'] ),
				'auto_jsonld'           => ! empty( $_POST['auto_jsonld'] ),
				'ai_enabled'            => ! empty( $_POST['ai_enabled'] ),
				'ai_api_base_url'       => isset( $_POST['ai_api_base_url'] ) ? sanitize_text_field( wp_unslash( $_POST['ai_api_base_url'] ) ) : '',
				'ai_model'              => isset( $_POST['ai_model'] ) ? sanitize_text_field( wp_unslash( $_POST['ai_model'] ) ) : '',
				'ai_api_key'            => isset( $_POST['ai_api_key'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['ai_api_key'] ) ) : '',
				'ai_api_key_clear'      => ! empty( $_POST['ai_api_key_clear'] ),
			);
			/**
			 * Pro add-on persists schedule_* / alert_* / history_retention_days to its own option.
			 * Only sanitized expected keys are passed — never raw $_POST. Free Settings::save ignores Pro keys.
			 *
			 * @param array<string, mixed> $input    Free settings input.
			 * @param array<string, mixed> $pro_post Sanitized Pro-related POST fields.
			 */
			$pro_post = array(
				'schedule_enabled'       => ! empty( $_POST['schedule_enabled'] ),
				'schedule_frequency'     => isset( $_POST['schedule_frequency'] ) ? sanitize_key( wp_unslash( (string) $_POST['schedule_frequency'] ) ) : '',
				'alert_enabled'          => ! empty( $_POST['alert_enabled'] ),
				'alert_email'            => isset( $_POST['alert_email'] ) ? sanitize_email( wp_unslash( (string) $_POST['alert_email'] ) ) : '',
				'alert_on_new_issues'    => ! empty( $_POST['alert_on_new_issues'] ),
				'alert_on_score_drop'    => ! empty( $_POST['alert_on_score_drop'] ),
				'alert_score_drop_min'   => isset( $_POST['alert_score_drop_min'] ) ? absint( $_POST['alert_score_drop_min'] ) : 5,
				'history_retention_days' => isset( $_POST['history_retention_days'] ) ? absint( $_POST['history_retention_days'] ) : 365,
			);
			$input = apply_filters( 'boorsuc_seo_save_pro_settings', $input, $pro_post );
			Settings::save( $input );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'boorsuc-seo' ) . '</p></div>';
		}

		$settings  = Settings::get();
		$all_types = get_post_types( array( 'public' => true ), 'objects' );
		$selected  = $settings['post_types'] ?? array( 'post', 'page' );

		?>
		<div class="wrap boorsuc-seo-wrap">
			<?php $this->render_plugin_branding(); ?>
			<h1><?php esc_html_e( 'Settings', 'boorsuc-seo' ); ?></h1>
			<p class="description boorsuc-seo-page-tagline">
				<?php esc_html_e( 'Audit, fix, and track content health over time.', 'boorsuc-seo' ); ?>
			</p>

			<?php $this->render_license_panel(); ?>

			<p class="description">
				<?php esc_html_e( 'Thresholds below are practical SEO heuristics for snippets, quality, and crawl health. They are not secret Google ranking formulas — fixing issues improves relevance, clicks, and trust, which supports rankings over time.', 'boorsuc-seo' ); ?>
			</p>

			<form method="post" action="">
				<?php wp_nonce_field( 'boorsuc_seo_save_settings', 'boorsuc_seo_settings_nonce' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="stale_days"><?php esc_html_e( 'Stale content (days)', 'boorsuc-seo' ); ?></label>
						</th>
						<td>
							<input name="stale_days" id="stale_days" type="number" min="30" max="3650" value="<?php echo esc_attr( (string) (int) $settings['stale_days'] ); ?>" class="small-text" />
							<p class="description"><?php esc_html_e( 'Flags old pages so you can refresh outdated facts and links — freshness matters for competitive, time-sensitive topics.', 'boorsuc-seo' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="thin_content_words"><?php esc_html_e( 'Thin content (words)', 'boorsuc-seo' ); ?></label>
						</th>
						<td>
							<input name="thin_content_words" id="thin_content_words" type="number" min="50" max="5000" value="<?php echo esc_attr( (string) (int) $settings['thin_content_words'] ); ?>" class="small-text" />
							<p class="description"><?php esc_html_e( 'Minimum word count hint for substantive pages. Thin pages rarely match search intent or earn strong engagement.', 'boorsuc-seo' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Title (SEO)', 'boorsuc-seo' ); ?></th>
						<td>
							<label for="title_min_length"><?php esc_html_e( 'Min chars', 'boorsuc-seo' ); ?></label>
							<input name="title_min_length" id="title_min_length" type="number" min="10" max="100" value="<?php echo esc_attr( (string) (int) $settings['title_min_length'] ); ?>" class="small-text" />
							<label for="title_min_words"><?php esc_html_e( 'Min words', 'boorsuc-seo' ); ?></label>
							<input name="title_min_words" id="title_min_words" type="number" min="2" max="12" value="<?php echo esc_attr( (string) (int) ( $settings['title_min_words'] ?? 4 ) ); ?>" class="small-text" />
							<label for="title_max_length"><?php esc_html_e( 'Max chars (SERP)', 'boorsuc-seo' ); ?></label>
							<input name="title_max_length" id="title_max_length" type="number" min="30" max="120" value="<?php echo esc_attr( (string) (int) $settings['title_max_length'] ); ?>" class="small-text" />
							<p class="description"><?php esc_html_e( 'Title tag: main blue link in Google. Checks topic clarity (not generic labels), uniqueness, H1 match, and SERP length. title_generic uses AI to rewrite from page content.', 'boorsuc-seo' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Broken links', 'boorsuc-seo' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="check_broken_links" value="1" <?php checked( ! empty( $settings['check_broken_links'] ) ); ?> />
								<?php esc_html_e( 'Check external links during audit (slower)', 'boorsuc-seo' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'Broken external and media links hurt UX and crawl quality. Fixing them protects trust and link equity.', 'boorsuc-seo' ); ?>
								<?php
								echo ' ';
								printf(
									/* translators: %s: link to performance section */
									wp_kses_post( __( 'This is the slowest part of a full audit on large sites — see <a href="#boorsuc-seo-performance">Performance &amp; large sites</a>.', 'boorsuc-seo' ) )
								);
								?>
							</p>
							<p>
								<label for="max_links_per_post"><?php esc_html_e( 'Max links per post', 'boorsuc-seo' ); ?></label>
								<input name="max_links_per_post" id="max_links_per_post" type="number" min="1" max="50" value="<?php echo esc_attr( (string) (int) $settings['max_links_per_post'] ); ?>" class="small-text" />
							</p>
							<p class="description">
								<?php esc_html_e( 'Cap HTTP checks per post (default 15). Use 5–10 on large catalogs if audits feel too slow.', 'boorsuc-seo' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Meta description', 'boorsuc-seo' ); ?></th>
						<td>
							<label for="meta_min_length"><?php esc_html_e( 'Min length', 'boorsuc-seo' ); ?></label>
							<input name="meta_min_length" id="meta_min_length" type="number" min="0" max="320" value="<?php echo esc_attr( (string) (int) ( $settings['meta_min_length'] ?? 50 ) ); ?>" class="small-text" />
							<label for="meta_max_length"><?php esc_html_e( 'Max length', 'boorsuc-seo' ); ?></label>
							<input name="meta_max_length" id="meta_max_length" type="number" min="50" max="320" value="<?php echo esc_attr( (string) (int) ( $settings['meta_max_length'] ?? 160 ) ); ?>" class="small-text" />
							<p class="description"><?php esc_html_e( 'Controls the gray snippet under the title in search results. Strong for CTR; write unique copy per page (~150–160 characters).', 'boorsuc-seo' ); ?></p>
							<p>
								<label>
									<input type="checkbox" name="auto_meta_description" value="1" <?php checked( ! empty( $settings['auto_meta_description'] ) ); ?> />
									<?php esc_html_e( 'Output a meta description automatically if your theme/SEO plugin doesn’t.', 'boorsuc-seo' ); ?>
								</label>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Structured data (JSON-LD)', 'boorsuc-seo' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="auto_jsonld" value="1" <?php checked( ! empty( $settings['auto_jsonld'] ) ); ?> />
								<?php esc_html_e( 'Output basic JSON-LD (Article/BlogPosting + Organization) on singular pages.', 'boorsuc-seo' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Helps Google understand page type and site entity; may support rich results. Not a ranking guarantee.', 'boorsuc-seo' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Post types', 'boorsuc-seo' ); ?></th>
						<td>
							<?php foreach ( $all_types as $post_type ) : ?>
								<?php if ( ! $post_type instanceof \WP_Post_Type ) { continue; } ?>
								<label style="display:block;margin-bottom:4px;">
									<input type="checkbox" name="post_types[]" value="<?php echo esc_attr( $post_type->name ); ?>" <?php checked( in_array( $post_type->name, $selected, true ) ); ?> />
									<?php echo esc_html( $post_type->labels->name ?? $post_type->name ); ?>
								</label>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'AI', 'boorsuc-seo' ); ?></th>
						<td>
							<p class="description" style="margin-top:0;">
								<?php
								if ( Settings::should_use_ai_proxy() ) {
									esc_html_e( 'Included Boorsuc AI is active — no key needed. Paste your own OpenRouter key below only for paid models (your key overrides included AI).', 'boorsuc-seo' );
								} elseif ( Settings::has_ai_api_key() ) {
									esc_html_e( 'Using your OpenRouter API key. Check Remove saved key to fall back to included Boorsuc AI.', 'boorsuc-seo' );
								} else {
									esc_html_e( 'AI is unavailable. Check that the Boorsuc AI proxy is online, or paste an OpenRouter API key.', 'boorsuc-seo' );
								}
								?>
							</p>
							<p>
								<label>
									<input type="checkbox" name="ai_enabled" value="1" <?php checked( ! empty( $settings['ai_enabled'] ) ); ?> />
									<?php esc_html_e( 'Enable AI suggestions for testing on all issue codes.', 'boorsuc-seo' ); ?>
								</label>
							</p>
							<p>
								<label for="ai_api_base_url"><?php esc_html_e( 'API base URL', 'boorsuc-seo' ); ?></label><br />
								<input name="ai_api_base_url" id="ai_api_base_url" type="url" value="<?php echo esc_attr( (string) ( $settings['ai_api_base_url'] ?? '' ) ); ?>" class="regular-text code" autocomplete="off" data-1p-ignore="true" data-lpignore="true" />
							</p>
							<p class="description" style="margin-top:0;">
								<?php esc_html_e( 'HTTPS only. Allowed hosts: openrouter.ai, api.openai.com.', 'boorsuc-seo' ); ?>
							</p>
							<p>
								<label for="ai_model"><?php esc_html_e( 'Model', 'boorsuc-seo' ); ?></label><br />
								<input name="ai_model" id="ai_model" type="text" value="<?php echo esc_attr( (string) ( $settings['ai_model'] ?? '' ) ); ?>" class="regular-text code" autocomplete="off" data-1p-ignore="true" data-lpignore="true" />
							</p>
							<p class="description" style="margin-top:0;">
								<?php esc_html_e( 'Preferred model — tried first. If it is missing, rate-limited, or no longer free, the plugin automatically tries other free models.', 'boorsuc-seo' ); ?>
							</p>
							<p>
								<label for="ai_api_key"><?php esc_html_e( 'OpenRouter API key', 'boorsuc-seo' ); ?></label><br />
								<input name="ai_api_key" id="ai_api_key" type="password" value="<?php echo esc_attr( Settings::secret_input_value( Settings::get_stored_ai_api_key() ) ); ?>" class="regular-text code" autocomplete="new-password" data-1p-ignore="true" data-lpignore="true" placeholder="<?php echo esc_attr__( 'Paste your OpenRouter API key', 'boorsuc-seo' ); ?>" <?php disabled( Settings::uses_constant_ai_api_key() ); ?> />
							</p>
							<p>
								<label>
									<input type="checkbox" name="ai_api_key_clear" value="1" <?php disabled( Settings::uses_constant_ai_api_key() ); ?> />
									<?php esc_html_e( 'Remove saved key', 'boorsuc-seo' ); ?>
								</label>
							</p>
							<p class="description" style="margin-top:0;">
								<?php
								if ( Settings::uses_constant_ai_api_key() ) {
									esc_html_e( 'Using a key from wp-config.php (this field is locked).', 'boorsuc-seo' );
								} elseif ( '' !== Settings::get_stored_ai_api_key() ) {
									esc_html_e( 'Key saved (shown as dots). Paste a new key to replace it, or check Remove to delete it.', 'boorsuc-seo' );
								} else {
									esc_html_e( 'Optional — leave empty to use included Boorsuc AI. Paste a key only for your own OpenRouter account / paid models.', 'boorsuc-seo' );
								}
								?>
							</p>
						</td>
					</tr>
				</table>

				<h2 id="boorsuc-seo-performance" style="margin-top:24px;"><?php esc_html_e( 'Performance & large sites', 'boorsuc-seo' ); ?></h2>
				<div class="boorsuc-seo-performance-panel">
					<p>
						<?php esc_html_e( 'Full-site audits scan every published post in your selected post types. Work runs in resumable batches so PHP timeouts are less likely, but large catalogs still take time and server resources.', 'boorsuc-seo' ); ?>
					</p>
					<ul class="boorsuc-seo-performance-panel__list">
						<li>
							<?php esc_html_e( 'Rough guide: ~100 posts is quick; 500+ may take several minutes; 1,000+ can take much longer — keep the browser tab open until the progress bar finishes.', 'boorsuc-seo' ); ?>
						</li>
						<li>
							<?php esc_html_e( 'Broken link checks issue HTTP requests (up to “max links per post” on each URL) — usually the heaviest step.', 'boorsuc-seo' ); ?>
						</li>
						<li>
							<?php esc_html_e( 'ACF, Elementor, and WPBakery pages need extra parsing per post; batched audits avoid full front-end rendering for stability.', 'boorsuc-seo' ); ?>
						</li>
						<li>
							<?php esc_html_e( 'Pro scheduled audits: prefer weekly on sites with hundreds of posts. Daily can overlap with traffic and stress CPU, memory, and outbound HTTP.', 'boorsuc-seo' ); ?>
						</li>
					</ul>
					<p><strong><?php esc_html_e( 'Tips for faster runs', 'boorsuc-seo' ); ?></strong></p>
					<ul class="boorsuc-seo-performance-panel__list">
						<li><?php esc_html_e( 'Lower “max links per post” or disable broken link checks if audits are too slow.', 'boorsuc-seo' ); ?></li>
						<li><?php esc_html_e( 'Run the first full audit during a quiet period; avoid re-scanning constantly on large sites.', 'boorsuc-seo' ); ?></li>
						<li><?php esc_html_e( 'Keep this tab open until batched audits finish; pause other heavy admin work while a run is in progress.', 'boorsuc-seo' ); ?></li>
					</ul>
				</div>

				<?php
				/**
				 * Pro add-on injects scheduled audits, alerts, and retention fields.
				 *
				 * @param array<string, mixed> $settings Current settings.
				 */
				do_action( 'boorsuc_seo_settings_pro_sections', $settings );
				if ( ! Pro::is_active() ) {
					Pro::render_settings_schedule_teaser();
				}
				?>

				<?php submit_button( __( 'Save settings', 'boorsuc-seo' ) ); ?>
			</form>

			<?php Privacy::render_settings_panel(); ?>

			<hr />
			<h2><?php esc_html_e( 'Free vs Pro', 'boorsuc-seo' ); ?></h2>
			<p class="description">
				<?php
				printf(
					/* translators: %s: monthly Pro price */
					esc_html__( 'Core audits and fixes stay free. Boorsuc SEO Pro (%s) is a separate add-on from boorsuc.com that adds long-term tracking and automation.', 'boorsuc-seo' ),
					esc_html( Pro::upsell_price_label() )
				);
				?>
			</p>
			<table class="widefat striped boorsuc-seo-free-pro-table" style="max-width:720px;margin-top:12px;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Feature', 'boorsuc-seo' ); ?></th>
						<th><?php esc_html_e( 'Free', 'boorsuc-seo' ); ?></th>
						<th><?php esc_html_e( 'Pro', 'boorsuc-seo' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr>
						<td><?php esc_html_e( 'Site audit & health scores', 'boorsuc-seo' ); ?></td>
						<td><?php esc_html_e( 'Yes', 'boorsuc-seo' ); ?></td>
						<td><?php esc_html_e( 'Yes', 'boorsuc-seo' ); ?></td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'CSV export', 'boorsuc-seo' ); ?></td>
						<td><?php esc_html_e( '—', 'boorsuc-seo' ); ?></td>
						<td><?php esc_html_e( 'Yes (Pro add-on)', 'boorsuc-seo' ); ?></td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'Per-issue resolve, dismiss, BYOK AI test mode', 'boorsuc-seo' ); ?></td>
						<td><?php esc_html_e( 'Yes', 'boorsuc-seo' ); ?></td>
						<td><?php esc_html_e( 'Yes', 'boorsuc-seo' ); ?></td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'Audit history retention', 'boorsuc-seo' ); ?></td>
						<td><?php esc_html_e( 'Latest snapshot kept', 'boorsuc-seo' ); ?></td>
						<td><?php esc_html_e( 'Configurable retention (Pro add-on)', 'boorsuc-seo' ); ?></td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'Audit history & trends', 'boorsuc-seo' ); ?></td>
						<td><?php esc_html_e( 'Latest run only', 'boorsuc-seo' ); ?></td>
						<td><?php esc_html_e( 'Full history & trends (Pro add-on)', 'boorsuc-seo' ); ?></td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'Activity log (resolve / dismiss / AI)', 'boorsuc-seo' ); ?></td>
						<td><?php esc_html_e( '—', 'boorsuc-seo' ); ?></td>
						<td><?php esc_html_e( 'Full log with retention controls', 'boorsuc-seo' ); ?></td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'Scheduled audits & alerts', 'boorsuc-seo' ); ?></td>
						<td><?php esc_html_e( '—', 'boorsuc-seo' ); ?></td>
						<td><?php esc_html_e( 'Daily, weekly, or monthly (Pro add-on)', 'boorsuc-seo' ); ?></td>
					</tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	public function handle_run_audit(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to run audits.', 'boorsuc-seo' ) );
		}

		check_admin_referer( 'boorsuc_seo_run_audit' );

		// Legacy bookmarked URL: redirect to batched AJAX audit (never one-shot scan).
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'               => 'boorsuc-seo',
					'boorsuc_auto_audit' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public function ajax_start_audit(): void {
		check_ajax_referer( 'boorsuc_seo_audit_ajax', 'nonce' );
		$this->assert_audit_ajax_capability();

		Content_Extractor::enable_audit_mode();

		$buffer_level = ob_get_level();
		ob_start();

		try {
			$job = Audit_Runner::start_job();
		} catch ( \Throwable $e ) {
			$this->discard_output_buffers_above( $buffer_level );
			Content_Extractor::disable_audit_mode();
			wp_send_json_error(
				array(
					'message' => __( 'Could not start audit.', 'boorsuc-seo' ),
				)
			);
		}

		$this->discard_output_buffers_above( $buffer_level );
		Content_Extractor::disable_audit_mode();

		wp_send_json_success(
			array(
				'job_id'    => (string) ( $job['job_id'] ?? '' ),
				'total'     => (int) ( $job['total'] ?? 0 ),
				'processed' => (int) ( $job['processed'] ?? 0 ),
				'status'    => (string) ( $job['status'] ?? 'running' ),
			)
		);
	}

	public function ajax_run_audit_batch(): void {
		check_ajax_referer( 'boorsuc_seo_audit_ajax', 'nonce' );
		$this->assert_audit_ajax_capability();

		Content_Extractor::enable_audit_mode();

		$buffer_level = ob_get_level();
		ob_start();

		try {
			$job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['job_id'] ) ) : '';
			$result = Audit_Runner::run_job_batch( $job_id );
		} catch ( \Throwable $e ) {
			$this->discard_output_buffers_above( $buffer_level );
			Content_Extractor::disable_audit_mode();
			wp_send_json_error(
				array(
					'message' => __( 'Audit batch failed unexpectedly.', 'boorsuc-seo' ),
				)
			);
		}

		$this->discard_output_buffers_above( $buffer_level );
		Content_Extractor::disable_audit_mode();

		if ( empty( $result['ok'] ) ) {
			wp_send_json_error(
				array(
					'message' => (string) ( $result['error'] ?? __( 'Audit batch failed.', 'boorsuc-seo' ) ),
				)
			);
		}

		$job = is_array( $result['job'] ?? null ) ? $result['job'] : array();

		wp_send_json_success(
			array(
				'job_id'      => (string) ( $job['job_id'] ?? '' ),
				'status'      => (string) ( $job['status'] ?? 'running' ),
				'total'       => (int) ( $job['total'] ?? 0 ),
				'processed'   => (int) ( $job['processed'] ?? 0 ),
				'completed_at'=> (int) ( $job['completed_at'] ?? 0 ),
			)
		);
	}

	public function ajax_get_audit_progress(): void {
		check_ajax_referer( 'boorsuc_seo_audit_ajax', 'nonce' );
		$this->assert_audit_ajax_capability();

		$job = Audit_Runner::get_job();
		if ( ! is_array( $job ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'No active audit job.', 'boorsuc-seo' ),
				)
			);
		}

		wp_send_json_success(
			array(
				'job_id'      => (string) ( $job['job_id'] ?? '' ),
				'status'      => (string) ( $job['status'] ?? '' ),
				'total'       => (int) ( $job['total'] ?? 0 ),
				'processed'   => (int) ( $job['processed'] ?? 0 ),
				'completed_at'=> (int) ( $job['completed_at'] ?? 0 ),
			)
		);
	}

	public function ajax_ai_suggest_fix(): void {
		check_ajax_referer( 'boorsuc_seo_audit_ajax', 'nonce' );
		$this->assert_audit_ajax_capability();

		$post_id    = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$issue_code = isset( $_POST['issue_code'] ) ? sanitize_key( wp_unslash( (string) $_POST['issue_code'] ) ) : '';
		$issue_url  = isset( $_POST['issue_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['issue_url'] ) ) : '';

		Content_Extractor::clear_post_cache( $post_id );
		Content_Extractor::enable_heavy_render();

		try {
			$result = AI_Fixer::suggest_for_issue( $post_id, $issue_code, $issue_url );
		} finally {
			Content_Extractor::disable_heavy_render();
			Content_Extractor::clear_post_cache( $post_id );
		}

		if ( empty( $result['ok'] ) ) {
			$payload = array(
				'message' => (string) ( $result['error'] ?? __( 'Could not generate suggestion.', 'boorsuc-seo' ) ),
			);
			if ( ! empty( $result['draft_text'] ) ) {
				$payload['draft_text'] = (string) $result['draft_text'];
			}
			wp_send_json_error( $payload );
		}

		wp_send_json_success(
			array(
				'issue_code'           => (string) ( $result['issue_code'] ?? '' ),
				'apply_mode'           => (string) ( $result['apply_mode'] ?? '' ),
				'text'                 => (string) ( $result['text'] ?? '' ),
				'source'               => (string) ( $result['source'] ?? '' ),
				'current_word_count'   => (int) ( $result['current_word_count'] ?? 0 ),
				'suggested_word_count' => (int) ( $result['suggested_word_count'] ?? 0 ),
				'minimum_word_target'  => (int) ( $result['minimum_word_target'] ?? 300 ),
			)
		);
	}

	public function ajax_ai_apply_fix(): void {
		check_ajax_referer( 'boorsuc_seo_audit_ajax', 'nonce' );
		$this->assert_audit_ajax_capability();

		$post_id    = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$issue_code = isset( $_POST['issue_code'] ) ? sanitize_key( wp_unslash( (string) $_POST['issue_code'] ) ) : '';
		$issue_url  = isset( $_POST['issue_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['issue_url'] ) ) : '';
		// Sanitize on read (wp_kses_post keeps plain image-alt lines and safe HTML for content applies).
		$content  = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( (string) $_POST['content'] ) ) : '';
		$strategy = isset( $_POST['apply_strategy'] ) ? sanitize_key( wp_unslash( (string) $_POST['apply_strategy'] ) ) : 'append';

		if ( $post_id <= 0 || '' === $issue_code ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid apply request.', 'boorsuc-seo' ),
				)
			);
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to edit this content.', 'boorsuc-seo' ),
				),
				403
			);
		}

		Content_Extractor::clear_post_cache( $post_id );
		Content_Extractor::enable_heavy_render();

		try {
			$result = AI_Fixer::apply_for_issue( $post_id, $issue_code, $content, $strategy, $issue_url );
		} finally {
			Content_Extractor::disable_heavy_render();
			Content_Extractor::clear_post_cache( $post_id );
		}

		if ( empty( $result['ok'] ) ) {
			wp_send_json_error(
				array(
					'message' => (string) ( $result['error'] ?? __( 'Could not apply AI suggestion.', 'boorsuc-seo' ) ),
				)
			);
		}

		do_action( 'boorsuc_seo_history_event', 'resolved_ai', $post_id, $issue_code );

		wp_send_json_success(
			array(
				'message' => __( 'AI suggestion applied and audit rerun.', 'boorsuc-seo' ),
				'url'     => (string) ( $result['url'] ?? Issue_Display::issues_url( $post_id ) ),
			)
		);
	}

	/**
	 * Capability gate for audit AJAX (nonce must be checked in the calling method first).
	 */
	private function assert_audit_ajax_capability(): void {
		if ( ! Settings::current_user_can_manage() ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to run audits.', 'boorsuc-seo' ),
				),
				403
			);
		}
	}

	/**
	 * Encourage installing the Pro add-on when a legacy license key is still stored.
	 */
	public function maybe_notice_install_pro(): void {
		if ( ! current_user_can( 'manage_options' ) || Pro::is_active() || Pro::is_pro_plugin_active() ) {
			return;
		}

		$stored = get_option( 'boorsuc_seo_license', array() );
		if ( ! is_array( $stored ) || '' === (string) ( $stored['license_key'] ?? '' ) ) {
			return;
		}

		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $page, array( 'boorsuc-seo', 'boorsuc-settings', 'boorsuc-seo-history' ), true ) ) {
			return;
		}

		$download = Pro::pro_plugin_download_url();
		echo '<div class="notice notice-warning is-dismissible"><p>';
		echo esc_html__( 'Boorsuc SEO Pro is now a separate add-on. Your license key is still saved — install and activate Boorsuc SEO Pro to keep Pro features.', 'boorsuc-seo' );
		if ( '' !== $download ) {
			echo ' <a href="' . esc_url( $download ) . '">' . esc_html__( 'Download Pro plugin', 'boorsuc-seo' ) . '</a>';
		}
		echo '</p></div>';
	}

	/**
	 * Free upsell + optional Pro add-on license panel hook.
	 */
	private function render_license_panel(): void {
		if ( ! Pro::is_active() ) {
			Pro::render_free_upsell_panel();
		}

		/**
		 * Boorsuc SEO Pro add-on renders the license activation / Manage subscription UI here.
		 */
		do_action( 'boorsuc_seo_render_license_panel' );

		Privacy::render_disclaimer_note();
	}

	/**
	 * Discard nested output buffers (e.g. echoed HTML from the_content during audit).
	 *
	 * @param int $keep_above_level Keep buffers at or below this level.
	 */
	private function discard_output_buffers_above( int $keep_above_level ): void {
		while ( ob_get_level() > $keep_above_level ) {
			ob_end_clean();
		}
	}

}
