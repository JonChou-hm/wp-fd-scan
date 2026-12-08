<?php
/**
 * Content Visibility admin dashboard.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and renders the plugin admin dashboard.
 */
final class Content_Visibility_Admin_Dashboard {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Registered admin page hook suffix.
	 *
	 * @var string
	 */
	private string $page_hook = '';

	/**
	 * Returns the dashboard singleton.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor.
	 */
	private function __construct() {}

	/**
	 * Registers dashboard hooks.
	 */
	public function init(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Registers the top-level admin menu page.
	 */
	public function register_menu(): void {
		$this->page_hook = add_menu_page(
			__( 'Content Visibility', 'content-publicity' ),
			Content_Visibility_Admin_Status::get_menu_title(),
			'manage_options',
			'content-publicity',
			array( $this, 'render_dashboard' ),
			'dashicons-visibility',
			58
		);
	}

	/**
	 * Enqueues dashboard assets for the plugin admin page.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( $hook_suffix !== $this->page_hook ) {
			return;
		}

		wp_enqueue_style(
			'content-visibility-admin',
			CONTENT_VISIBILITY_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			(string) filemtime( CONTENT_VISIBILITY_PLUGIN_DIR . 'assets/css/admin.css' )
		);

		wp_enqueue_script(
			'content-visibility-admin',
			CONTENT_VISIBILITY_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			CONTENT_VISIBILITY_VERSION,
			true
		);

		$estimate = Content_Visibility_Scanner::get_scan_estimate();

		wp_localize_script(
			'content-visibility-admin',
			'contentVisibilityAdmin',
			array(
				'ajaxUrl'               => admin_url( 'admin-ajax.php' ),
				'nonce'                 => wp_create_nonce( 'content_visibility_scan' ),
				'batchDelayMs'          => Content_Visibility_Scanner::get_batch_delay_ms(),
				'isLargeSite'           => ! empty( $estimate['is_large_site'] ),
				'runScanLabel'          => __( 'Run full-site scan', 'content-publicity' ),
				'runningScanLabel'      => __( 'Scanning site…', 'content-publicity' ),
				'startingScanLabel'     => __( 'Starting full-site scan…', 'content-publicity' ),
				'continuingScanLabel'   => __( 'Continuing scan…', 'content-publicity' ),
				'restartingScanLabel'   => __( 'Restarting scan…', 'content-publicity' ),
				'cancellingScanLabel'   => __( 'Cancelling scan…', 'content-publicity' ),
				'scanFailedLabel'       => __( 'The scan request failed. Progress was saved where possible — use Continue scan to resume, or Cancel scan to stop.', 'content-publicity' ),
				'restartConfirmLabel'   => __( 'Restarting will discard saved scan progress. Start a fresh full-site scan?', 'content-publicity' ),
				'cancelConfirmLabel'    => __( 'Cancel the running scan? Progress will be discarded. Your last completed report will be kept.', 'content-publicity' ),
				'largeSiteConfirmLabel' => __(
					'This is a large site. The scan runs in batches and may take several minutes. You can continue or cancel at any time.',
					'content-publicity'
				),
				'scanRunning'           => Content_Visibility_Scan_State::is_running(),
				'aiPlanNonce'           => wp_create_nonce( 'content_visibility_ai_plan' ),
				'generateConfirmLabel'  => __(
					'This will send a compact summary of your latest scan findings to OpenAI to generate an improvement plan. Continue?',
					'content-publicity'
				),
				'generatingLabel'       => __( 'Generating AI Improvement Plan…', 'content-publicity' ),
				'generateFailedLabel'   => __( 'Could not generate an AI Improvement Plan. Please try again.', 'content-publicity' ),
				'aiReadableNonce'       => wp_create_nonce( 'content_visibility_ai_readable' ),
				'aiReadableStartingLabel' => __( 'Starting AI-readable summary generation…', 'content-publicity' ),
				'aiReadableRunningLabel'  => __( 'Generating AI-readable summaries…', 'content-publicity' ),
				'aiReadableFailedLabel'   => __( 'Could not generate AI-readable summaries. Please try again.', 'content-publicity' ),
				'aiReadableClearConfirm'  => __( 'Clear all generated AI-readable summaries?', 'content-publicity' ),
			)
		);
	}

	/**
	 * Renders the main dashboard screen.
	 */
	public function render_dashboard(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'content-publicity' ) );
		}

		$this->render_admin_notices();

		$scan_state          = Content_Visibility_Scan_State::get();
		$scan_status         = Content_Visibility_Scanner::get_status();
		$scan_running        = Content_Visibility_Scan_State::is_running();
		$scan_stale          = $scan_running && Content_Visibility_Scan_State::is_stale( $scan_state );
		$scan_estimate       = Content_Visibility_Scanner::get_scan_estimate();
		$report              = Content_Visibility_Scan_Results::get();
		$summary             = Content_Visibility_Scan_Results::get_summary();
		$findings            = Content_Visibility_Scan_Results::get_findings();
		$flags               = Content_Visibility_Scan_Results::get_flags();
		$woocommerce_active  = Content_Visibility_Scan_Signals::is_woocommerce_active();
		$recommendation_view = Content_Visibility_Recommendations::evaluate_toolkit_view( $flags, $woocommerce_active );
		$grouped_findings    = $this->group_findings( $findings );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only finding pagination.
		$selected_finding = isset( $_GET['cv_finding'] ) && is_string( $_GET['cv_finding'] ) ? sanitize_key( wp_unslash( $_GET['cv_finding'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only finding pagination.
		$items_page = isset( $_GET['cv_items_page'] ) && is_string( $_GET['cv_items_page'] ) ? absint( wp_unslash( $_GET['cv_items_page'] ) ) : 1;
		$status_snapshot     = Content_Visibility_Admin_Status::get_snapshot();
		$hero_status         = $this->get_hero_status_view( $status_snapshot, $summary );

		?>
		<div class="wrap content-visibility-dashboard">
			<?php $this->render_hero_section( $hero_status ); ?>

			<section class="content-visibility-scan-actions" aria-label="<?php esc_attr_e( 'Scan actions', 'content-publicity' ); ?>">
				<div class="content-visibility-scan-progress postbox" <?php echo $scan_running ? '' : 'hidden'; ?>>
					<div class="inside">
						<label class="content-visibility-scan-progress__label" for="content-visibility-scan-progress-bar">
							<?php echo esc_html( (string) ( $scan_status['label'] ?? '' ) ); ?>
						</label>
						<progress
							id="content-visibility-scan-progress-bar"
							class="content-visibility-scan-progress__bar"
							value="<?php echo esc_attr( (string) ( $scan_status['percent'] ?? 0 ) ); ?>"
							max="100"
						></progress>
					</div>
				</div>

				<div class="content-visibility-toolbar postbox">
					<div class="inside">
						<?php if ( ! $scan_running ) : ?>
							<form method="post" action="#" class="content-visibility-scan-form" data-action="start">
								<?php submit_button( __( 'Run full-site scan', 'content-publicity' ), 'primary', 'submit', false ); ?>
							</form>
						<?php else : ?>
							<div class="content-visibility-scan-actions__buttons">
								<button type="button" class="button button-primary content-visibility-scan-continue">
									<?php esc_html_e( 'Continue scan', 'content-publicity' ); ?>
								</button>
								<button type="button" class="button button-secondary content-visibility-scan-cancel">
									<?php esc_html_e( 'Cancel scan', 'content-publicity' ); ?>
								</button>
								<button type="button" class="button button-secondary content-visibility-scan-restart">
									<?php esc_html_e( 'Restart scan', 'content-publicity' ); ?>
								</button>
							</div>
						<?php endif; ?>

						<?php if ( ! Content_Visibility_Settings::ai_readable_llms_enabled() ) : ?>
							<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=content-publicity-settings#cv-llms-section' ) ); ?>"><?php esc_html_e( 'Preview and enable /llms.txt', 'content-publicity' ); ?></a>
						<?php endif; ?>
						<?php if ( ! Content_Visibility_Settings::has_openai_api_key() ) : ?>
							<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=content-publicity-settings#cv-openai-api-key' ) ); ?>"><?php esc_html_e( 'Connect OpenAI', 'content-publicity' ); ?></a>
						<?php endif; ?>
						<?php if ( null !== $report ) : ?>
							<div class="content-visibility-toolbar__secondary">
								<a class="button button-secondary" href="#content-visibility-findings-heading"><?php esc_html_e( 'View findings', 'content-publicity' ); ?></a>
								<a
									class="button button-secondary"
									href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=content_visibility_export_report&format=json' ), 'content_visibility_export_report' ) ); ?>"
								>
									<?php esc_html_e( 'Export JSON', 'content-publicity' ); ?>
								</a>
								<a
									class="button button-secondary"
									href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=content_visibility_export_report&format=csv' ), 'content_visibility_export_report' ) ); ?>"
								>
									<?php esc_html_e( 'Export CSV', 'content-publicity' ); ?>
								</a>
							</div>
						<?php endif; ?>
					</div>
				</div>
			</section>

			<?php $this->render_toolkit_section( $recommendation_view ); ?>

			<?php Content_Visibility_Admin_AI_Readable::render_dashboard_section(); ?>

			<section class="content-visibility-status-cards" aria-label="<?php esc_attr_e( 'Current scan status', 'content-publicity' ); ?>">
				<?php $this->render_status_cards( $status_snapshot, $summary, $report ); ?>
			</section>

			<?php Content_Visibility_Admin_User_Guide::render_dashboard_link(); ?>

			<section class="content-visibility-findings-section" aria-labelledby="content-visibility-findings-heading">
				<div class="content-visibility-panel postbox">
					<div class="postbox-header">
						<h2 id="content-visibility-findings-heading" class="hndle"><?php esc_html_e( 'Scan findings', 'content-publicity' ); ?></h2>
					</div>
					<div class="inside">
						<?php if ( null === $report ) : ?>
							<p class="content-visibility-findings-empty">
								<?php
								echo esc_html__(
									'No scan has been run yet. Start with a content scan to generate findings and contextual recommendations.',
									'content-publicity'
								);
								?>
							</p>
						<?php elseif ( empty( $findings ) ) : ?>
							<p class="content-visibility-findings-empty">
								<?php
								echo esc_html__(
									'The latest full-site scan did not detect any visibility issues.',
									'content-publicity'
								);
								?>
							</p>
						<?php else : ?>
							<?php foreach ( $grouped_findings as $category => $items ) : ?>
								<div class="content-visibility-findings-group">
									<h3><?php echo esc_html( Content_Visibility_Scan_Signals::get_category_labels()[ $category ] ?? $category ); ?></h3>
									<ul class="content-visibility-findings-list">
										<?php foreach ( $items as $finding ) : ?>
											<?php $finding_id = sanitize_key( (string) ( $finding['id'] ?? '' ) ); ?>
											<li id="<?php echo esc_attr( 'cv-finding-' . $finding_id ); ?>" class="content-visibility-finding content-visibility-finding--<?php echo esc_attr( (string) ( $finding['severity'] ?? 'medium' ) ); ?>">
												<p class="content-visibility-finding__title">
													<strong><?php echo esc_html( (string) ( $finding['title'] ?? '' ) ); ?></strong>
													<span class="content-visibility-finding__flag">
														<?php echo esc_html( Content_Visibility_Scan_Signals::get_flag_label( (string) ( $finding['flag'] ?? '' ) ) ); ?>
													</span>
												</p>
												<p class="content-visibility-finding__description">
														<?php echo esc_html( (string) ( $finding['description'] ?? '' ) ); ?>
													</p>
													<?php $this->render_finding_details( $finding, $finding_id, $finding_id === $selected_finding ? max( 1, $items_page ) : 1, $finding_id === $selected_finding ); ?>
											</li>
										<?php endforeach; ?>
									</ul>
								</div>
							<?php endforeach; ?>
						<?php endif; ?>
					</div>
				</div>
			</section>

			<?php if ( null !== $report && ! $scan_running ) : ?>
				<?php $this->render_review_invitation( $findings ); ?>
			<?php endif; ?>
			<?php Content_Visibility_AI_Improvement_Plan::render_dashboard_section( $report ); ?>

			<?php Content_Visibility_Admin_External_AI_Ranking::render_dashboard_section(); ?>

			<section class="content-visibility-secondary-details" aria-label="<?php esc_attr_e( 'Scan estimate and details', 'content-publicity' ); ?>">
				<?php $this->render_secondary_scan_details( $scan_estimate, $scan_status, $scan_running, $scan_stale ); ?>
			</section>
		</div>
		<?php
	}

	/** Show affected posts or the next step for a site-wide finding. */
	private function render_finding_details( array $finding, string $id, int $page, bool $expanded ): void {
		$meta     = is_array( $finding['meta'] ?? null ) ? $finding['meta'] : array();
		$recorded = $meta['affected_ids'] ?? array( $meta['post_id'] ?? 0 );
		$ids      = array_values( array_filter( array_map( 'absint', (array) $recorded ) ) );
		$flag     = (string) ( $finding['flag'] ?? '' );

		if ( ! $ids ) {
			$actions = array(
				'missing_faqs'             => __( 'Add answers to common customer questions on the pages where visitors need them.', 'content-publicity' ),
				'weak_support_content'     => __( 'Create a contact or support page with clear instructions for getting help.', 'content-publicity' ),
				'repeated_buyer_questions' => __( 'Review recurring questions in Comments and answer them on the relevant pages.', 'content-publicity' ),
				'performance_visibility'   => __( 'Review the individual performance findings above and start with the pages that matter most.', 'content-publicity' ),
				'render_blocking_assets'    => __( 'Measure a representative page and check which scripts delay its first render.', 'content-publicity' ),
			);
			if ( isset( $actions[ $flag ] ) ) {
				echo '<p class="content-visibility-finding__next">' . esc_html( $actions[ $flag ] ) . '</p>';
			}
			return;
		}

		$total   = count( $ids );
		$last    = (int) ceil( $total / 10 );
		$page    = min( $page, $last );
		$items   = get_posts(
			array(
				'post_type'      => array_values( get_post_types( array( 'public' => true ) ) ),
				'post_status'    => array( 'publish', 'inherit' ),
				'post__in'       => array_slice( $ids, ( $page - 1 ) * 10, 10 ),
				'orderby'        => 'post__in',
				'posts_per_page' => 10,
			)
		);
		$target  = admin_url( 'admin.php?page=content-publicity' );
		$args    = array( 'cv_finding' => $id );
		$reason  = match ( $flag ) {
			'heavy_pages'                     => __( 'Long content or unusually large stored markup.', 'content-publicity' ),
			'slow_content'                    => __( 'Contains many images or embedded media items.', 'content-publicity' ),
			'large_media'                     => __( 'File exceeds the configured size threshold.', 'content-publicity' ),
			'render_blocking_assets'          => __( 'Contains multiple inline scripts.', 'content-publicity' ),
			'crawl_accessibility_page_weight' => __( 'Long content with no excerpt.', 'content-publicity' ),
			'weak_support_content'            => __( 'Support or contact content is below the configured word threshold.', 'content-publicity' ),
			'visitor_answer_gaps'             => __( 'Has visitor comments and little on-page content.', 'content-publicity' ),
			'product_questions'               => __( 'Contains questions without a recognizable FAQ.', 'content-publicity' ),
			'product_faqs_detected'           => __( 'Contains recognizable FAQ wording.', 'content-publicity' ),
			'store_content_gaps'              => __( 'Product content is below the configured word threshold.', 'content-publicity' ),
			default                           => Content_Visibility_Scan_Signals::get_flag_label( $flag ),
		};
		?>
		<details class="content-visibility-finding__items" <?php if ( $expanded ) { echo 'open'; } ?>>
			<summary><?php printf( /* translators: %s: number of affected items. */ esc_html( _n( '%s affected item', '%s affected items', $total, 'content-publicity' ) ), esc_html( number_format_i18n( $total ) ) ); ?></summary>
			<?php if ( ! $items ) : ?>
				<p><?php esc_html_e( 'These items are no longer available. Run a new scan to update the report.', 'content-publicity' ); ?></p>
			<?php endif; ?>
			<ul>
				<?php foreach ( $items as $item ) : ?>
					<?php $edit = get_edit_post_link( $item->ID ); ?>
					<li>
						<strong><?php echo esc_html( get_the_title( $item ) ?: __( 'Untitled', 'content-publicity' ) ); ?></strong>
						<span><?php echo esc_html( $reason ); ?></span>
						<?php if ( $edit ) : ?>
							<a href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Edit', 'content-publicity' ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( $last > 1 ) : ?>
				<div class="content-visibility-finding__pagination">
					<?php if ( $page > 1 ) : ?>
						<a class="button" href="<?php echo esc_url( add_query_arg( $args + array( 'cv_items_page' => $page - 1 ), $target ) . '#cv-finding-' . $id ); ?>"><?php esc_html_e( 'Previous', 'content-publicity' ); ?></a>
					<?php endif; ?>
					<span><?php echo esc_html( sprintf( /* translators: 1: current page, 2: total pages. */ __( 'Page %1$d of %2$d', 'content-publicity' ), $page, $last ) ); ?></span>
					<?php if ( $page < $last ) : ?>
						<a class="button" href="<?php echo esc_url( add_query_arg( $args + array( 'cv_items_page' => $page + 1 ), $target ) . '#cv-finding-' . $id ); ?>"><?php esc_html_e( 'Next', 'content-publicity' ); ?></a>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</details>
		<?php
	}

	/** Offer one optional review invitation per admin after a useful scan. */
	private function render_review_invitation( array $findings ): void {
		$user_id = get_current_user_id();
		$seen    = 'content_visibility_review_invitation_seen';
		if ( get_user_meta( $user_id, $seen, true ) ) {
			return;
		}
		foreach ( $findings as $finding ) {
			if ( in_array( $finding['severity'] ?? '', array( 'low', 'medium', 'high', 'critical' ), true ) ) {
				if ( add_user_meta( $user_id, $seen, 1, true ) ) {
					?>
					<aside class="postbox content-visibility-review" aria-label="<?php esc_attr_e( 'Review Content Visibility', 'content-publicity' ); ?>">
						<div class="inside">
							<p><?php esc_html_e( 'Have feedback about Content Visibility? Share your experience on WordPress.org.', 'content-publicity' ); ?></p>
							<a class="button" href="https://wordpress.org/support/plugin/content-publicity/reviews/#new-post" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Leave a review', 'content-publicity' ); ?></a>
							<button type="button" class="button-link content-visibility-dismiss-review"><?php esc_html_e( 'Dismiss', 'content-publicity' ); ?></button>
						</div>
					</aside>
					<?php
				}
				return;
			}
		}
	}

	/**
	 * Builds hero status copy from the lightweight status snapshot.
	 *
	 * @param array<string, mixed>      $snapshot Admin status snapshot.
	 * @param array<string, mixed>|null $summary  Latest scan summary.
	 * @return array{modifier: string, label: string, detail: string}
	 */
	private function get_hero_status_view( array $snapshot, ?array $summary ): array {
		$state = (string) ( $snapshot['state'] ?? Content_Visibility_Admin_Status::STATE_NEEDS_SCAN );

		if ( Content_Visibility_Admin_Status::STATE_RUNNING === $state ) {
			return array(
				'modifier' => 'running',
				'label'    => sprintf(
					/* translators: %d: scan progress percentage */
					__( 'Scanning %d%%', 'content-publicity' ),
					(int) ( $snapshot['percent'] ?? 0 )
				),
				'detail'   => __( 'The scan runs in batches. You can continue or cancel at any time.', 'content-publicity' ),
			);
		}

		if ( Content_Visibility_Admin_Status::STATE_PAUSED === $state ) {
			return array(
				'modifier' => 'paused',
				'label'    => __( 'Scan paused', 'content-publicity' ),
				'detail'   => __( 'A previous scan was interrupted. Continue, cancel, or restart below.', 'content-publicity' ),
			);
		}

		if ( Content_Visibility_Admin_Status::STATE_NEEDS_SCAN === $state ) {
			return array(
				'modifier' => 'needs-scan',
				'label'    => __( 'Needs scan', 'content-publicity' ),
				'detail'   => __( 'Run a full-site scan to review published content and surface visibility issues.', 'content-publicity' ),
			);
		}

		$findings_count = (int) ( $summary['findings_count'] ?? $snapshot['findings_count'] ?? 0 );

		if ( 0 === $findings_count ) {
			return array(
				'modifier' => 'clear',
				'label'    => __( 'No issues found', 'content-publicity' ),
				'detail'   => __( 'Your latest scan completed without visibility findings.', 'content-publicity' ),
			);
		}

		return array(
			'modifier' => 'issues',
			'label'    => sprintf(
				/* translators: %d: number of scan findings */
				_n( '%d finding', '%d findings', $findings_count, 'content-publicity' ),
				$findings_count
			),
			'detail'   => __( 'Review findings below and address the highest-impact items first.', 'content-publicity' ),
		);
	}

	/**
	 * Renders the dashboard hero with primary status indicator.
	 *
	 * @param array{modifier: string, label: string, detail: string} $hero_status Hero status view model.
	 */
	private function render_hero_section( array $hero_status ): void {
		?>
		<header class="content-visibility-hero">
			<h1 class="content-visibility-hero__title">
				<?php esc_html_e( 'Content Visibility - Generative Engine Optimization', 'content-publicity' ); ?>
			</h1>

			<div class="content-visibility-hero__media-row">
				<div class="content-visibility-hero__image-wrap">
					<img
						class="content-visibility-hero__image"
						src="<?php echo esc_url( CONTENT_VISIBILITY_PLUGIN_URL . 'assets/img/content-visibility-dashboard-hero.jpg' ); ?>"
						alt="<?php esc_attr_e( 'Content Visibility dashboard preview', 'content-publicity' ); ?>"
						loading="lazy"
						decoding="async"
					/>
				</div>

				<div
					class="content-visibility-hero__status content-visibility-hero__status--<?php echo esc_attr( $hero_status['modifier'] ); ?>"
					role="status"
				>
					<span class="content-visibility-hero__status-icon dashicons dashicons-visibility" aria-hidden="true"></span>
					<p class="content-visibility-hero__status-label"><?php echo esc_html( $hero_status['label'] ); ?></p>
					<p class="content-visibility-hero__status-detail"><?php echo esc_html( $hero_status['detail'] ); ?></p>
				</div>
			</div>
		</header>
		<?php
	}

	/**
	 * Renders the current status metric cards.
	 *
	 * @param array<string, mixed>           $snapshot Status snapshot.
	 * @param array<string, mixed>|null      $summary  Latest scan summary.
	 * @param array<string, mixed>|null      $report   Latest scan report.
	 */
	private function render_status_cards( array $snapshot, ?array $summary, ?array $report ): void {
		$state_labels = array(
			Content_Visibility_Admin_Status::STATE_NEEDS_SCAN => __( 'Needs scan', 'content-publicity' ),
			Content_Visibility_Admin_Status::STATE_RUNNING    => __( 'Running', 'content-publicity' ),
			Content_Visibility_Admin_Status::STATE_PAUSED    => __( 'Paused', 'content-publicity' ),
			Content_Visibility_Admin_Status::STATE_COMPLETE   => __( 'Complete', 'content-publicity' ),
		);

		$state         = (string) ( $snapshot['state'] ?? Content_Visibility_Admin_Status::STATE_NEEDS_SCAN );
		$state_label   = $state_labels[ $state ] ?? $state_labels[ Content_Visibility_Admin_Status::STATE_NEEDS_SCAN ];
		$has_api_key   = Content_Visibility_Settings::has_openai_api_key();
		$settings_url  = admin_url( 'admin.php?page=content-publicity-settings' );
		$cards         = array(
			array(
				'label' => __( 'Status', 'content-publicity' ),
				'value' => $state_label,
				'icon'  => 'dashicons-update',
			),
			array(
				'label' => __( 'Findings', 'content-publicity' ),
				'value' => null !== $report ? (string) (int) ( $summary['findings_count'] ?? 0 ) : '—',
				'icon'  => 'dashicons-flag',
				'show_optimization_notice' => ! $has_api_key,
			),
			array(
				'label' => __( 'Posts scanned', 'content-publicity' ),
				'value' => null !== $report ? (string) (int) ( $summary['posts_scanned'] ?? 0 ) : '—',
				'icon'  => 'dashicons-admin-post',
			),
			array(
				'label' => __( 'Last scan', 'content-publicity' ),
				'value' => null !== $report
					? wp_date( get_option( 'date_format' ), Content_Visibility_Scan_Results::get_scanned_at() ?? time() )
					: '—',
				'icon'  => 'dashicons-calendar-alt',
			),
		);
		?>
		<div class="content-visibility-status-cards__grid">
			<?php foreach ( $cards as $card ) : ?>
				<article class="content-visibility-status-card postbox">
					<div class="inside">
						<span class="content-visibility-status-card__icon dashicons <?php echo esc_attr( (string) $card['icon'] ); ?>" aria-hidden="true"></span>
						<p class="content-visibility-status-card__label"><?php echo esc_html( (string) $card['label'] ); ?></p>
						<p class="content-visibility-status-card__value"><?php echo esc_html( (string) $card['value'] ); ?></p>
						<?php if ( ! empty( $card['show_optimization_notice'] ) ) : ?>
							<div class="content-visibility-status-card__optimization-notice notice notice-info inline">
								<p class="content-visibility-status-card__optimization-title">
									<strong><?php esc_html_e( 'Get Your AI Improvement Plan', 'content-publicity' ); ?></strong>
								</p>
								<p>
									<?php
									esc_html_e(
										'Turn your scan findings into a prioritized list of improvements for your WordPress site. Add an OpenAI API key, then select Generate AI Improvement Plan once your scan is complete.',
										'content-publicity'
									);
									?>
								</p>
								<p class="content-visibility-status-card__optimization-note">
									<?php
									esc_html_e(
										'OpenAI bills API usage directly. Your local scan runs without an API key.',
										'content-publicity'
									);
									?>
								</p>
								<p>
									<a class="button button-secondary" href="<?php echo esc_url( $settings_url ); ?>">
										<?php esc_html_e( 'Connect OpenAI', 'content-publicity' ); ?>
									</a>
									<a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Create an OpenAI API key', 'content-publicity' ); ?></a>
								</p>
							</div>
						<?php endif; ?>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Renders secondary scan estimate and progress details in a collapsible panel.
	 *
	 * @param array<string, mixed>      $scan_estimate Pre-scan estimate data.
	 * @param array<string, mixed>|null $scan_status Saved scan status snapshot.
	 * @param bool                      $scan_running  Whether a scan is running.
	 * @param bool                      $scan_stale    Whether the running scan is stale.
	 */
	private function render_secondary_scan_details( array $scan_estimate, ?array $scan_status, bool $scan_running, bool $scan_stale ): void {
		$details_open = $scan_running || ! empty( $scan_estimate['is_large_site'] );
		?>
		<details class="content-visibility-details" <?php echo $details_open ? 'open' : ''; ?>>
			<summary class="content-visibility-details__summary">
				<?php esc_html_e( 'Scan estimate & details', 'content-publicity' ); ?>
			</summary>
			<div class="content-visibility-details__body">
				<?php if ( ! $scan_running ) : ?>
					<?php $this->render_scan_estimate_panel( $scan_estimate ); ?>
				<?php else : ?>
					<?php $this->render_scan_status_panel( $scan_status, $scan_running, $scan_stale ); ?>
				<?php endif; ?>
			</div>
		</details>
		<?php
	}

	/**
	 * Renders the pre-scan estimate panel.
	 *
	 * @param array<string, mixed> $estimate Pre-scan estimate data.
	 */
	private function render_scan_estimate_panel( array $estimate ): void {
		?>
		<div class="content-visibility-scan-estimate postbox content-visibility-scan-estimate--secondary">
			<div class="postbox-header">
				<h3 class="hndle"><?php esc_html_e( 'Scan estimate', 'content-publicity' ); ?></h3>
			</div>
			<div class="inside">
				<?php if ( ! empty( $estimate['is_large_site'] ) ) : ?>
					<div class="notice notice-warning inline">
						<p>
							<?php
							esc_html_e(
								'This is a large site. The scan runs in batches and may take several minutes. You can continue or cancel at any time.',
								'content-publicity'
							);
							?>
						</p>
					</div>
				<?php endif; ?>

				<dl class="content-visibility-scan-status__list">
					<div class="content-visibility-scan-status__row">
						<dt><?php esc_html_e( 'Total posts', 'content-publicity' ); ?></dt>
						<dd><?php echo esc_html( (string) $estimate['total_posts'] ); ?></dd>
					</div>
					<div class="content-visibility-scan-status__row">
						<dt><?php esc_html_e( 'Total media', 'content-publicity' ); ?></dt>
						<dd>
							<?php
							echo esc_html(
								! empty( $estimate['scan_media'] )
									? (string) $estimate['total_media']
									: __( 'Skipped (disabled in settings)', 'content-publicity' )
							);
							?>
						</dd>
					</div>
					<div class="content-visibility-scan-status__row">
						<dt><?php esc_html_e( 'Batch size', 'content-publicity' ); ?></dt>
						<dd><?php echo esc_html( (string) $estimate['batch_size'] ); ?></dd>
					</div>
					<div class="content-visibility-scan-status__row">
						<dt><?php esc_html_e( 'Estimated batches', 'content-publicity' ); ?></dt>
						<dd><?php echo esc_html( (string) $estimate['estimated_batches'] ); ?></dd>
					</div>
				</dl>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the scan progress panel while a scan is running.
	 *
	 * @param array<string, mixed>|null $scan_status Saved scan status snapshot.
	 * @param bool                      $scan_running Whether a scan is running.
	 * @param bool                      $scan_stale   Whether the running scan is stale.
	 */
	private function render_scan_status_panel( ?array $scan_status, bool $scan_running, bool $scan_stale ): void {
		if ( ! $scan_running || null === $scan_status ) {
			return;
		}

		?>
		<div class="content-visibility-scan-status postbox content-visibility-scan-status--secondary">
			<div class="postbox-header">
				<h3 class="hndle"><?php esc_html_e( 'Scan progress details', 'content-publicity' ); ?></h3>
			</div>
			<div class="inside">
				<?php if ( $scan_stale ) : ?>
					<div class="notice notice-warning inline">
						<p><?php esc_html_e( 'A previous scan was interrupted. Continue, cancel, or restart?', 'content-publicity' ); ?></p>
					</div>
				<?php endif; ?>

				<dl class="content-visibility-scan-status__list">
					<div class="content-visibility-scan-status__row">
						<dt><?php esc_html_e( 'Status', 'content-publicity' ); ?></dt>
						<dd><?php esc_html_e( 'Running', 'content-publicity' ); ?></dd>
					</div>
					<div class="content-visibility-scan-status__row">
						<dt><?php esc_html_e( 'Current phase', 'content-publicity' ); ?></dt>
						<dd class="content-visibility-scan-status__phase"><?php echo esc_html( (string) ( $scan_status['phase_label'] ?? '' ) ); ?></dd>
					</div>
					<div class="content-visibility-scan-status__row">
						<dt><?php esc_html_e( 'Posts scanned', 'content-publicity' ); ?></dt>
						<dd class="content-visibility-scan-status__posts">
							<?php
							echo esc_html(
								sprintf(
									'%1$d / %2$d',
									min( (int) ( $scan_status['post_offset'] ?? 0 ), (int) ( $scan_status['total_posts'] ?? 0 ) ),
									(int) ( $scan_status['total_posts'] ?? 0 )
								)
							);
							?>
						</dd>
					</div>
					<div class="content-visibility-scan-status__row">
						<dt><?php esc_html_e( 'Media scanned', 'content-publicity' ); ?></dt>
						<dd class="content-visibility-scan-status__media">
							<?php
							echo esc_html(
								sprintf(
									'%1$d / %2$d',
									min( (int) ( $scan_status['media_offset'] ?? 0 ), (int) ( $scan_status['total_media'] ?? 0 ) ),
									(int) ( $scan_status['total_media'] ?? 0 )
								)
							);
							?>
						</dd>
					</div>
					<div class="content-visibility-scan-status__row">
						<dt><?php esc_html_e( 'Last updated', 'content-publicity' ); ?></dt>
						<dd class="content-visibility-scan-status__updated-at"><?php echo esc_html( (string) ( $scan_status['updated_at_formatted'] ?? '' ) ); ?></dd>
					</div>
				</dl>
			</div>
		</div>
		<?php
	}

	/**
	 * Outputs dashboard admin notices from stored settings errors.
	 */
	private function render_admin_notices(): void {
		$stored_errors = get_transient( 'content_visibility_settings_errors' );
		if ( is_array( $stored_errors ) ) {
			foreach ( $stored_errors as $error ) {
				if ( ! is_array( $error ) ) {
					continue;
				}

				add_settings_error(
					(string) ( $error['setting'] ?? 'content_visibility' ),
					(string) ( $error['code'] ?? 'content_visibility' ),
					(string) ( $error['message'] ?? '' ),
					(string) ( $error['type'] ?? 'error' )
				);
			}

			delete_transient( 'content_visibility_settings_errors' );
		}

		settings_errors( 'content_visibility' );
	}

	/**
	 * Groups findings by category.
	 *
	 * @param list<array<string, mixed>> $findings Scan findings.
	 * @return array<string, list<array<string, mixed>>>
	 */
	private function group_findings( array $findings ): array {
		$groups = array(
			'content'     => array(),
			'performance' => array(),
			'store'       => array(),
		);

		foreach ( $findings as $finding ) {
			$category = isset( $finding['category'] ) ? (string) $finding['category'] : 'content';
			if ( ! isset( $groups[ $category ] ) ) {
				$groups[ $category ] = array();
			}
			$groups[ $category ][] = $finding;
		}

		return array_filter(
			$groups,
			static fn( array $items ): bool => ! empty( $items )
		);
	}

	/**
	 * Renders the Sitetrail Visibility Toolkit ecosystem strip.
	 *
	 * @param array<string, mixed> $view Toolkit view model.
	 */
	private function render_toolkit_section( array $view ): void {
		?>
		<section
			class="content-visibility-toolkit"
			aria-labelledby="content-visibility-toolkit-heading"
		>
			<header class="content-visibility-toolkit__header">
				<h2 id="content-visibility-toolkit-heading" class="content-visibility-toolkit__heading">
					<?php echo esc_html( (string) ( $view['heading'] ?? '' ) ); ?>
				</h2>
				<p class="content-visibility-toolkit__subtitle">
					<?php echo esc_html( (string) ( $view['subtitle'] ?? '' ) ); ?>
				</p>
				<p class="content-visibility-toolkit__disclaimer">
					<?php echo esc_html( (string) ( $view['disclaimer'] ?? '' ) ); ?>
				</p>
			</header>

			<div class="content-visibility-toolkit__grid">
				<?php foreach ( (array) ( $view['cards'] ?? array() ) as $card ) : ?>
					<?php
					$card_classes = array( 'content-visibility-toolkit__card' );
					if ( ! empty( $card['badge'] ) ) {
						$card_classes[] = 'content-visibility-toolkit__card--highlighted';
						$card_classes[] = 'content-visibility-toolkit__card--' . sanitize_html_class( (string) $card['badge'] );
					}
					?>
					<article class="<?php echo esc_attr( implode( ' ', $card_classes ) ); ?>">
						<div class="inside">
							<?php if ( ! empty( $card['badge_label'] ) ) : ?>
								<p class="content-visibility-toolkit__badge">
									<?php echo esc_html( (string) $card['badge_label'] ); ?>
								</p>
							<?php endif; ?>

							<span
								class="content-visibility-toolkit__icon dashicons <?php echo esc_attr( (string) ( $card['icon'] ?? 'dashicons-admin-plugins' ) ); ?>"
								aria-hidden="true"
							></span>

							<h3 class="content-visibility-toolkit__card-title">
								<?php echo esc_html( (string) ( $card['title'] ?? '' ) ); ?>
							</h3>

							<p class="content-visibility-toolkit__card-description">
								<?php echo esc_html( (string) ( $card['description'] ?? '' ) ); ?>
							</p>

							<p class="content-visibility-toolkit__card-action">
								<a
									class="button button-secondary"
									href="<?php echo esc_url( (string) ( $card['url'] ?? '' ) ); ?>"
									target="_blank"
									rel="noopener noreferrer"
								>
									<?php echo esc_html( (string) ( $card['button_text'] ?? '' ) ); ?>
									<span class="screen-reader-text">
										<?php esc_html_e( '(opens in a new tab)', 'content-publicity' ); ?>
									</span>
								</a>
								<?php if ( ! empty( $card['video_url'] ) ) : ?>
									<a class="content-visibility-toolkit__demo" href="<?php echo esc_url( $card['video_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Watch the Studio demo', 'content-publicity' ); ?></a>
								<?php endif; ?>
							</p>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
		</section>
		<?php
	}
}
