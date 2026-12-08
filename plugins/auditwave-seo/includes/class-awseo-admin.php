<?php
/**
 * Admin controller for AuditWave SEO.
 *
 * @package AuditWaveSEO
 * @since   1.0.0
 */

namespace Shyhan\AuditWaveSEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin functionality and UI.
 */
class AWSEO_Admin {

	/**
	 * Core instance.
	 *
	 * @var AWSEO_Core
	 */
	protected $core;

	/**
	 * Audit instance.
	 *
	 * @var AWSEO_Audit
	 */
	protected $audit;

	/**
	 * Homepage instance.
	 *
	 * @var AWSEO_Homepage
	 */
	protected $homepage;

	/**
	 * Cache option name.
	 */
	const CACHE_OPTION_NAME = 'awseo_audit_cache';

	/**
	 * Homepage cache option.
	 */
	const HOMEPAGE_CACHE_OPTION = 'awseo_homepage_report';

	/**
	 * Rate limit transient.
	 */
	const RATE_LIMIT_TRANSIENT = 'awseo_ajax_rate_limit';

	/**
	 * Constructor.
	 *
	 * @param AWSEO_Core     $core     Core instance.
	 * @param AWSEO_Audit    $audit    Audit instance.
	 * @param AWSEO_Homepage $homepage Homepage instance.
	 */
	public function __construct( AWSEO_Core $core, AWSEO_Audit $audit, AWSEO_Homepage $homepage ) {
		$this->core     = $core;
		$this->audit    = $audit;
		$this->homepage = $homepage;

		add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
		add_action( 'wp_ajax_awseo_bulk_audit', [ $this, 'ajax_bulk_audit' ] );
		add_action( 'wp_ajax_awseo_homepage_scan', [ $this, 'ajax_homepage_scan' ] );
		add_action( 'wp_ajax_awseo_print_pdf', [ $this, 'ajax_print_pdf' ] );
		add_action( 'save_post', [ $this, 'clear_cache_on_save' ], 10, 3 );
	}

	/**
	 * Add admin menu.
	 */
	public function add_admin_menu() {
		add_menu_page(
			__( 'AuditWave SEO', 'auditwave-seo' ),
			__( 'AuditWave SEO', 'auditwave-seo' ),
			'manage_options',
			'awseo-dashboard',
			[ $this, 'render_dashboard' ],
			'dashicons-chart-area',
			6
		);
	}

	/**
	 * Enqueue admin scripts and styles.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_scripts( $hook ) {
		if ( 'toplevel_page_awseo-dashboard' !== $hook ) {
			return;
		}

		$plugin_url = AWSEO_PLUGIN_URL;

		wp_enqueue_style(
			'awseo-google-fonts',
			'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap',
			[],
			AWSEO_VERSION
		);
		wp_enqueue_style(
			'awseo-admin-style',
			$plugin_url . 'assets/css/admin-style.css',
			[ 'awseo-google-fonts' ],
			AWSEO_VERSION
		);
		wp_enqueue_script(
			'awseo-admin-script',
			$plugin_url . 'assets/js/admin-script.js',
			[ 'jquery' ],
			AWSEO_VERSION,
			true
		);

		wp_localize_script(
			'awseo-admin-script',
			'awseoData',
			[
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'security' => wp_create_nonce( 'awseo-audit-nonce' ),
				'ajaxurl'  => admin_url( 'admin-ajax.php' ),
				'i18n'     => [
					'scanFailed'     => __( 'Scan failed. Please try again.', 'auditwave-seo' ),
					'serverError'    => __( 'Server error while processing.', 'auditwave-seo' ),
					'noPosts'        => __( 'No posts found to scan.', 'auditwave-seo' ),
					'generatingPDF'  => __( 'Preparing report...', 'auditwave-seo' ),
					'scanning'       => __( 'Scanning...', 'auditwave-seo' ),
					'rescan'         => __( 'Rescan All Visible Posts', 'auditwave-seo' ),
					'scanHomepage'   => __( 'Scan Homepage', 'auditwave-seo' ),
					'viewReport'     => __( 'View Details', 'auditwave-seo' ),
					'hideReport'     => __( 'Hide Report', 'auditwave-seo' ),
				],
			]
		);
	}

	/**
	 * Get auditable post IDs.
	 *
	 * @return array
	 */
	private function get_auditable_post_ids() {
		$post_types = $this->core->get_supported_post_types();
		$args       = [
			'post_type'      => $post_types,
			'post_status'    => [ 'publish', 'draft' ],
			'posts_per_page' => AWSEO_Core::SCAN_LIMIT,
			'fields'         => 'ids',
			'orderby'        => 'modified',
			'order'          => 'DESC',
		];
		$q          = new \WP_Query( $args );
		return $q->posts ?: [];
	}

	/**
	 * Get total post count.
	 *
	 * @return int
	 */
	private function get_total_post_count() {
		$post_types = $this->core->get_supported_post_types();
		$total      = 0;
		foreach ( $post_types as $pt ) {
			$counts = (array) wp_count_posts( $pt );
			$total += (int) ( $counts['publish'] ?? 0 );
			$total += (int) ( $counts['draft'] ?? 0 );
		}
		return $total;
	}

	/**
	 * Get cached report for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null
	 */
	private function get_cached_report( $post_id ) {
		$cache = get_option( self::CACHE_OPTION_NAME, [] );
		return isset( $cache[ $post_id ] ) ? $cache[ $post_id ] : null;
	}

	/**
	 * Update cached report for a post.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $report  Report data.
	 */
	private function update_cached_report( $post_id, $report ) {
		$cache             = get_option( self::CACHE_OPTION_NAME, [] );
		$cache[ $post_id ] = $report;
		update_option( self::CACHE_OPTION_NAME, $cache );
	}

	/**
	 * Clear cache when post is saved.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @param bool    $update  Whether this is an update.
	 */
	public function clear_cache_on_save( $post_id, $post, $update ) {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		$supported_types = $this->core->get_supported_post_types();
		if ( ! in_array( $post->post_type, $supported_types, true ) ) {
			return;
		}

		$cache = get_option( self::CACHE_OPTION_NAME, [] );
		if ( isset( $cache[ $post_id ] ) ) {
			unset( $cache[ $post_id ] );
			update_option( self::CACHE_OPTION_NAME, $cache );
		}
	}

	/**
	 * Render dashboard page.
	 */
	public function render_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'auditwave-seo' ) );
		}

		$post_ids        = $this->get_auditable_post_ids();
		$total_posts     = $this->get_total_post_count();
		$homepage_report = $this->get_cached_homepage_report();
		?>
		<div class="wrap awseo-wrap">
			<h1><?php esc_html_e( 'AuditWave SEO Dashboard', 'auditwave-seo' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Audit your homepage and all posts/pages from a single, organized screen.', 'auditwave-seo' ); ?></p>

			<!-- Homepage Scan Section -->
			<div class="awseo-homepage-section">
				<h2><?php esc_html_e( 'Homepage SEO Audit', 'auditwave-seo' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Scan your site\'s homepage for technical SEO, social tags, security, and performance issues.', 'auditwave-seo' ); ?></p>

				<div class="awseo-homepage-actions">
					<button id="awseo-homepage-scan" class="button button-primary button-hero">
						<?php esc_html_e( 'Scan Homepage', 'auditwave-seo' ); ?>
					</button>
					<span id="awseo-homepage-progress" style="margin-left:12px"></span>
				</div>

				<?php if ( $homepage_report && ! isset( $homepage_report['error'] ) ) :
					$hp_score       = (int) ( $homepage_report['score'] ?? 0 );
					$hp_score_class = $this->get_homepage_score_class( $hp_score );
					$hp_score_label = $this->get_homepage_score_label( $hp_score );
					?>
					<div id="awseo-homepage-result" class="awseo-homepage-result">
						<div class="awseo-homepage-score">
							<span class="awseo-score-circle <?php echo esc_attr( $hp_score_class ); ?>"><?php echo esc_html( $hp_score ); ?></span>
							<span class="awseo-score-label"><?php echo esc_html( $hp_score_label ); ?></span>
						</div>
						<div class="awseo-homepage-actions">
								<button class="button awseo-view-homepage-report-btn"><?php esc_html_e( 'View Details', 'auditwave-seo' ); ?></button>
							<button id="awseo-print-homepage-pdf" class="button button-primary">
								<span class="dashicons dashicons-download"></span>
								<?php esc_html_e( 'Download PDF Report', 'auditwave-seo' ); ?>
							</button>
						</div>
						<div id="awseo-homepage-report-details" class="awseo-report-details" style="display:none;">
							<?php $this->render_homepage_report_details( $homepage_report ); ?>
						</div>
					</div>
				<?php else : ?>
					<div id="awseo-homepage-result" class="awseo-homepage-result" style="display:none;"></div>
				<?php endif; ?>
			</div>

			<hr style="margin:30px 0;border-color:#ddd;">

			<!-- Posts & Pages Section -->
			<h2><?php esc_html_e( 'Posts & Pages Audit', 'auditwave-seo' ); ?></h2>

			<div class="awseo-header-actions">
				<button id="awseo-bulk-rescan" class="button button-primary">
					<?php esc_html_e( 'Rescan All Visible Posts', 'auditwave-seo' ); ?>
				</button>
				<span id="awseo-progress" style="margin-left:12px"></span>
			</div>

			<?php if ( $total_posts > AWSEO_Core::SCAN_LIMIT ) : ?>
				<div class="notice notice-info inline" style="margin-bottom:15px;">
					<p>
						<?php
						printf(
							/* translators: %d: scan limit */
							esc_html__( 'Showing the latest %d posts and pages. Full-site scanning may be included in a future update.', 'auditwave-seo' ),
							absint( AWSEO_Core::SCAN_LIMIT )
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<table class="wp-list-table widefat fixed striped awseo-post-list">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Post / Page', 'auditwave-seo' ); ?></th>
						<th><?php esc_html_e( 'Type', 'auditwave-seo' ); ?></th>
						<th><?php esc_html_e( 'SEO Score', 'auditwave-seo' ); ?></th>
						<th><?php esc_html_e( 'Status', 'auditwave-seo' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'auditwave-seo' ); ?></th>
					</tr>
				</thead>
				<tbody id="awseo-audit-table-body">
				<?php if ( empty( $post_ids ) ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'No posts or pages found.', 'auditwave-seo' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $post_ids as $pid ) :
						$post   = get_post( $pid );
						if ( ! $post ) {
							continue;
						}
						$cached       = $this->get_cached_report( $pid ) ?: $this->audit->get_audit_report( $pid );
						$score        = (int) ( $cached['score'] ?? 0 );
						$status_class = $this->core->get_score_class( $score );
						$status_text  = $this->core->get_score_label( $score );
						?>
						<tr class="awseo-audit-row" data-post-id="<?php echo esc_attr( $pid ); ?>">
							<td class="awseo-col-title"><a href="<?php echo esc_url( get_edit_post_link( $pid ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $post->post_title ); ?></a></td>
							<td><?php echo esc_html( ucfirst( $post->post_type ) ); ?></td>
							<td><span class="awseo-score-circle <?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( $score ); ?></span></td>
							<td><span class="awseo-status-text"><?php echo esc_html( $status_text ); ?></span></td>
							<td>
								<button class="button button-small awseo-view-report-btn" data-post-id="<?php echo esc_attr( $pid ); ?>"><?php esc_html_e( 'View Report', 'auditwave-seo' ); ?></button>
										</td>
						</tr>
						<tr class="awseo-report-row" style="display:none"><td colspan="5" class="awseo-report-cell"><?php $this->render_report_details( $pid, $cached ); ?></td></tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * AJAX bulk audit handler.
	 */
	public function ajax_bulk_audit() {
		check_ajax_referer( 'awseo-audit-nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'auditwave-seo' ) ] );
		}

		// Rate limiting.
		$rate_limit = get_transient( self::RATE_LIMIT_TRANSIENT );
		if ( $rate_limit ) {
			wp_send_json_error( [ 'message' => __( 'Please wait before running another scan.', 'auditwave-seo' ) ] );
		}
		set_transient( self::RATE_LIMIT_TRANSIENT, true, 30 );

		// Sanitize input BEFORE processing.
		$raw_input = isset( $_POST['postids'] ) ? sanitize_text_field( wp_unslash( $_POST['postids'] ) ) : '';
		$post_ids  = array_filter( array_map( 'absint', explode( ',', $raw_input ) ) );

		if ( empty( $post_ids ) ) {
			wp_send_json_error( [ 'message' => __( 'No post IDs provided.', 'auditwave-seo' ) ] );
		}

		$results = [];
		foreach ( $post_ids as $pid ) {
			try {
				$report = $this->audit->get_audit_report( $pid );
				$this->update_cached_report( $pid, $report );

				$score       = (int) ( $report['score'] ?? 0 );
				$status_text = $this->core->get_score_label( $score );

				$results[] = [
					'postid' => $pid,
					'score'  => $score,
					'status' => $status_text,
					'html'   => $this->render_report_details( $pid, $report, false ),
				];
			} catch ( \Exception $e ) {
				$results[] = [
					'postid' => $pid,
					'score'  => 0,
					'status' => __( 'Error', 'auditwave-seo' ),
					'html'   => '<p>' . esc_html__( 'Failed to audit this post.', 'auditwave-seo' ) . '</p>',
				];
			}
		}

		wp_send_json_success( [ 'results' => $results ] );
	}

	/**
	 * AJAX homepage scan handler.
	 */
	public function ajax_homepage_scan() {
		check_ajax_referer( 'awseo-audit-nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'auditwave-seo' ) ] );
		}

		try {
			$report = $this->homepage->scan_homepage();
			$this->update_cached_homepage_report( $report );

			$score = (int) ( $report['score'] ?? 0 );

			wp_send_json_success(
				[
					'score'       => $score,
					'status'      => $this->get_homepage_score_label( $score ),
					'score_class' => $this->get_homepage_score_class( $score ),
					'html'        => $this->render_homepage_report_details( $report, false ),
				]
			);
		} catch ( \Exception $e ) {
			wp_send_json_error( [ 'message' => $e->getMessage() ] );
		}
	}

	/**
	 * AJAX print-to-PDF handler.
	 * Opens a clean print-ready page for browser Save-as-PDF.
	 */
	public function ajax_print_pdf() {
		check_ajax_referer( 'awseo-audit-nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'auditwave-seo' ) );
		}

		$type = isset( $_REQUEST['type'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['type'] ) ) : '';
		$mode = isset( $_REQUEST['mode'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['mode'] ) ) : 'view';
		$auto_print = 'download' === $mode;

		if ( 'homepage' === $type ) {
			$report = $this->get_cached_homepage_report();
			if ( ! $report ) {
				wp_die( esc_html__( 'No homepage report available. Please scan first.', 'auditwave-seo' ) );
			}
			$this->render_print_page( 'homepage', $report, 0, $auto_print );
		} elseif ( 'post' === $type ) {
			$post_id = isset( $_REQUEST['post_id'] ) ? absint( $_REQUEST['post_id'] ) : 0;
			if ( ! $post_id ) {
				wp_die( esc_html__( 'Invalid post ID.', 'auditwave-seo' ) );
			}
			$report = $this->get_cached_report( $post_id ) ?: $this->audit->get_audit_report( $post_id );
			$this->render_print_page( 'post', $report, $post_id, $auto_print );
		} else {
			wp_die( esc_html__( 'Invalid PDF type.', 'auditwave-seo' ) );
		}
		exit;
	}

	/**
	 * Render a clean print-ready HTML page.
	 *
	 * @param string $type    'homepage' or 'post'.
	 * @param array  $report  Report data.
	 * @param int    $post_id Post ID (for post type).
	 */
	protected function render_print_page( $type, $report, $post_id = 0, $auto_print = false ) {
		$score       = (int) ( $report['score'] ?? 0 );
		$score_color = $this->get_score_color( $score );
		$score_label = 'homepage' === $type ? $this->get_homepage_score_label( $score ) : $this->core->get_score_label( $score );
		$checks      = $report['checks'] ?? [];
		$suggestions = $report['suggestions'] ?? [];
		$scan_date   = isset( $report['timestamp'] ) ? date_i18n( 'F j, Y g:i A T', $report['timestamp'] ) : '';

		$title = 'homepage' === $type
			? __( 'Homepage SEO Audit Report', 'auditwave-seo' )
			: get_the_title( $post_id );
		$subtitle = 'homepage' === $type
			? esc_html( $report['url'] ?? home_url( '/' ) )
			: esc_html( get_the_permalink( $post_id ) );

		$pass_count = 0;
		$warn_count = 0;
		$fail_count = 0;
		foreach ( $checks as $check ) {
			$s = (int) ( $check['score'] ?? 0 );
			if ( $s >= 90 ) {
				$pass_count++;
			} elseif ( $s >= 60 ) {
				$warn_count++;
			} else {
				$fail_count++;
			}
		}

		$page_checks = array(
			'page3' => array(),
			'page4' => array(),
			'page5' => array(),
			'page6' => array(),
			'page7' => array(),
			'page8' => array(),
		);
		foreach ( $checks as $key => $check ) {
			$normalized = strtolower( str_replace( array( '_', '-' ), ' ', $key ) );

			if ( false !== strpos( $normalized, 'technical' ) ) {
				$page_checks['page3'][ $key ] = $check;
				continue;
			}

			if ( false !== strpos( $normalized, 'title' ) && false === strpos( $normalized, 'meta' ) ) {
				$page_checks['page3'][ $key ] = $check;
				continue;
			}

			if ( false !== strpos( $normalized, 'meta description' ) || ( false !== strpos( $normalized, 'meta' ) && false !== strpos( $normalized, 'description' ) ) ) {
				$page_checks['page3'][ $key ] = $check;
				continue;
			}

			if ( false !== strpos( $normalized, 'heading' ) || false !== strpos( $normalized, 'image' ) || false !== strpos( $normalized, 'link' ) ) {
				$page_checks['page4'][ $key ] = $check;
				continue;
			}

			if ( false !== strpos( $normalized, 'social' ) || false !== strpos( $normalized, 'security' ) ) {
				$page_checks['page5'][ $key ] = $check;
				continue;
			}

			if ( false !== strpos( $normalized, 'performance' ) || false !== strpos( $normalized, 'mobile' ) || false !== strpos( $normalized, 'schema' ) ) {
				$page_checks['page6'][ $key ] = $check;
				continue;
			}

			if ( false !== strpos( $normalized, 'canonical' ) || false !== strpos( $normalized, 'robots' ) || false !== strpos( $normalized, 'language' ) ) {
				$page_checks['page7'][ $key ] = $check;
				continue;
			}

			if ( false !== strpos( $normalized, 'favicon' ) ) {
				$page_checks['page8'][ $key ] = $check;
				continue;
			}
		}

		?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title><?php echo esc_html( $title ); ?> — AuditWave SEO</title>
<style>
@page { size: auto; margin: 10mm; }
html { width: 100%; min-height: 100%; background: #eef2f7; }
body { box-sizing: border-box; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; margin: 0; padding: 16px; color: #333; font-size: 13px; line-height: 1.5; background: #eef2f7; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.report-wrapper { width: 100%; max-width: 960px; margin: 0 auto; padding: 16px; background: #ffffff; border-radius: 18px; box-shadow: 0 16px 48px rgba(15, 52, 96, 0.12); overflow: visible; }
.page { break-after: auto; page-break-inside: auto; break-inside: auto; }
.page:last-child { break-after: auto; }
.page-header-card { padding: 24px; border-radius: 28px; background: linear-gradient(180deg,#eff6ff 0%,#ffffff 100%); box-shadow: inset 0 0 0 1px rgba(96, 165, 250, 0.14); margin-bottom: 24px; page-break-inside: avoid; display: grid; gap: 20px; }
h1 { font-size: 34px; color: #1a1a2e; margin: 0 0 10px 0; }
h2 { font-size: 20px; color: #16213e; margin: 26px 0 12px 0; border-bottom: 2px solid #0f3460; padding-bottom: 6px; page-break-after: avoid; page-break-inside: avoid; }
h3 { font-size: 15px; color: #1a1a2e; margin: 0; }
.header { text-align: center; padding: 20px 18px; border-bottom: 4px solid #0f3460; margin-bottom: 16px; background: #f7faff; border-radius: 22px 22px 0 0; page-break-after: avoid; page-break-inside: avoid; }
.header p { margin: 8px 0; color: #4b5563; font-size: 13px; }
.report-meta { margin-top: 8px; color: #6b7280; font-size: 12px; }
.score-circle { width: 120px; height: 120px; border-radius: 50%; background: <?php echo esc_attr( $score_color ); ?>; color: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: 38px; font-weight: 800; margin: 15px auto 10px auto; line-height: 1; }
.score-label { text-align: center; font-size: 16px; font-weight: 700; color: <?php echo esc_attr( $score_color ); ?>; text-transform: uppercase; margin-bottom: 12px; letter-spacing: 0.08em; }
.score-breakdown { margin: 18px 0 0 0; }
.score-breakdown .breakdown-title { font-size: 12px; color: #e2e8f0; font-weight: 700; margin-bottom: 10px; text-transform: uppercase; letter-spacing: 0.18em; }
.score-bar { height: 20px; background: rgba(255,255,255,0.18); border-radius: 999px; overflow: hidden; }
.score-fill { display: block; height: 100%; background: #3b82f6; width: 0; transition: width 0.4s ease; }
.report-top-grid { display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(0, 0.9fr); gap: 18px; align-items: stretch; margin: 16px 0 14px 0; page-break-inside: avoid; }
@media (max-width: 960px) { .report-top-grid { grid-template-columns: 1fr; } }
.report-overview { display: block; margin: 0; }
.report-info-card { padding: 24px 20px; border-radius: 28px; background: #eff6ff; box-shadow: 0 22px 60px rgba(15, 52, 96, 0.1); border: 1px solid rgba(59, 130, 246, 0.18); page-break-inside: avoid; }
.report-info-card h3 { margin: 0 0 16px 0; font-size: 18px; letter-spacing: 0.16em; text-transform: uppercase; color: #0f3460; }
.info-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
.info-item { padding: 14px 16px; border-radius: 20px; background: #ffffff; border: 1px solid #dbeafe; box-shadow: inset 0 0 0 1px rgba(96, 165, 250, 0.1); }
.info-label { display: block; font-size: 10px; text-transform: uppercase; letter-spacing: 0.12em; color: #3b82f6; margin-bottom: 8px; }
.info-value { font-size: 15px; font-weight: 700; color: #0f172a; line-height: 1.45; word-break: break-word; }
.print-note { text-align: center; margin: 16px auto 22px auto; font-size: 13px; color: #4b5563; max-width: 760px; }
.report-hero-card { padding: 34px 28px; border-radius: 30px; background: linear-gradient(180deg,#0f3460 0%,#122f5e 100%); color: #fff; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; min-height: 300px; page-break-inside: avoid; }
.hero-title { font-size: 13px; letter-spacing: 0.3em; text-transform: uppercase; color: rgba(255,255,255,0.75); margin-bottom: 20px; }
.hero-score-ring { width: 160px; height: 160px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; margin-bottom: 16px; }
.hero-score { width: 120px; height: 120px; border-radius: 50%; background: #fff; color: #0f3460; display: inline-flex; align-items: center; justify-content: center; font-size: 44px; font-weight: 900; box-shadow: 0 20px 40px rgba(15,52,96,0.14); }
.hero-status { font-size: 20px; font-weight: 700; margin-bottom: 12px; color: #f8fafc; }
.hero-subtitle { font-size: 14px; color: rgba(255,255,255,0.85); line-height: 1.6; max-width: 100%; margin: 0 auto 16px auto; word-break: break-word; }
.hero-pill { display: inline-flex; align-items: center; gap: 10px; background: rgba(255,255,255,0.9); color: #0f3460; padding: 12px 20px; border-radius: 999px; font-weight: 700; font-size: 13px; }
.section-title { font-size: 22px; margin-bottom: 18px; color: #0f172a; border-bottom: 2px solid #0f3460; padding-bottom: 8px; page-break-after: avoid; page-break-inside: avoid; }
.section-copy { font-size: 13px; color: #475569; margin: 0 0 18px 0; line-height: 1.7; }
.recommendations { margin-top: 20px; page-break-inside: avoid; }
.rec-list { display: grid; gap: 12px; list-style:none; padding:0; margin:0; }
.rec-list li { background:#f8fafc; padding:16px 18px; border-radius:16px; border:1px solid #dbeafe; color:#0f172a; font-size:14px; line-height:1.6; }
.summary-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 18px; width: 100%; margin: 20px 0 0 0; }
.summary-item { padding: 22px; border-radius: 18px; background: #ffffff; box-shadow: 0 12px 30px rgba(15, 52, 96, 0.08); border: 1px solid #e2e8f0; }
.summary-item .label { font-size: 11px; text-transform: uppercase; color: #64748b; letter-spacing: 0.12em; margin-bottom: 10px; display: block; }
.summary-item .value { font-size: 28px; font-weight: 800; color: #0f3460; }
.summary-note { margin-top: 8px; font-size: 12px; color: #475569; line-height: 1.6; }
.check-card { border: none; padding: 24px; margin: 20px 0; border-radius: 22px; background: #ffffff; box-shadow: 0 14px 40px rgba(15, 52, 96, 0.08); display: grid; gap: 20px; }
.check-card.pass { border-left: 8px solid #22c55e; }
.check-card.warn { border-left: 8px solid #f59e0b; }
.check-card.fail { border-left: 8px solid #ef4444; }
.check-header { display: grid; grid-template-columns: 1fr auto; align-items: center; gap: 18px; }
.check-title { font-size: 16px; font-weight: 700; color: #0f172a; margin: 0; }
.check-score-ring { width: 110px; height: 110px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; background: rgba(229, 231, 235, 0.4); box-shadow: inset 0 0 0 4px rgba(255,255,255,0.75); flex-shrink: 0; }
.check-score-ring .check-score { width: 64px; height: 64px; border-radius: 50%; background: #ffffff; color: #0f172a; display: inline-flex; align-items: center; justify-content: center; font-size: 17px; font-weight: 900; box-shadow: 0 10px 20px rgba(15,52,96,0.14); }
.check-details { margin-top: 16px; font-size: 13px; color: #475569; }
.check-details p { margin: 0 0 10px 0; }
.check-details span { display: block; margin-bottom: 8px; }
.suggestions { background: #f8fafc; padding: 22px; border-radius: 18px; margin-top: 18px; border: 1px solid #dbeafe; }
.suggestions ol { margin: 14px 0 0 18px; padding: 0; }
.suggestions li { margin-bottom: 12px; font-size: 14px; color: #0f172a; }
.footer { text-align: center; margin-top: 32px; padding-top: 18px; border-top: 1px solid #e2e8f0; font-size: 10px; color: #64748b; }
.print-btn { display: block; width: 220px; margin: 18px auto 12px auto; padding: 14px 26px; background: #0f3460; color: #fff; border: none; border-radius: 10px; font-size: 14px; cursor: pointer; text-align: center; }
.print-btn:hover { background: #1a4a8a; }
@media print {
	.print-note, .print-btn { display: none !important; }
	body { display: block; padding: 0; margin: 0; min-height: auto; background: #fff; }
	.report-wrapper { box-shadow: none; width: auto; max-width: 100%; margin: 0; padding: 0; border-radius: 0; overflow: visible; }
	.page { break-after: auto; page-break-inside: auto; break-inside: auto; }
	.page:last-child { break-after: auto; }
	.page-header-card, .header, .report-info-card, .report-hero-card, .section-title, .suggestions, .report-info-card h3 { page-break-inside: avoid; break-inside: avoid-column; }
	.report-top-grid { display: block; }
	.report-top-grid > * { width: 100%; }
	.check-header { display: block; }
	.check-score-ring { margin-top: 12px; }
	.summary-grid { display: grid; grid-template-columns: 1fr; }
	.info-grid { display: grid; grid-template-columns: 1fr; }
	.rec-list { display: block; }
	.summary-item { margin-bottom: 12px; }
}
</style>
</head>
<body>
<div class="report-wrapper">
<button class="print-btn" onclick="window.print();">🖨️ Print / Save as PDF</button>

<div class="page page-1">
	<div class="page-header-card">
		<div class="header">
			<h1><?php esc_html_e( 'AuditWave SEO', 'auditwave-seo' ); ?></h1>
			<p><?php echo esc_html( $title ); ?></p>
			<p class="report-meta"><?php echo esc_html( $subtitle ); ?></p>
			<p class="report-meta"><?php echo esc_html( $scan_date ); ?></p>
		</div>

		<div class="report-top-grid">
			<div class="report-hero-card">
				<div class="hero-title"><?php esc_html_e( 'Audit results for', 'auditwave-seo' ); ?></div>
				<div class="hero-score-ring" style="background: conic-gradient(rgba(56, 189, 248, 0.9) <?php echo esc_attr( max(0, min(100, $score)) ); ?>%, rgba(255,255,255,0.16) 0);">
					<div class="hero-score"><?php echo (int) $score; ?></div>
				</div>
				<div class="hero-status"><?php echo esc_html( $score_label ); ?></div>
				<div class="hero-subtitle"><?php echo esc_html( $subtitle ); ?></div>
				<div class="hero-pill">
					<?php
					/* translators: %d: recommendation count */
					echo esc_html( sprintf( __( '%d recommendations', 'auditwave-seo' ), count( $suggestions ) ) );
					?>
				</div>
			</div>
			<div class="report-info-card">
				<h3><?php esc_html_e( 'Audit details', 'auditwave-seo' ); ?></h3>
				<div class="info-grid">
					<div class="info-item">
						<span class="info-label"><?php esc_html_e( 'Report', 'auditwave-seo' ); ?></span>
						<span class="info-value"><?php echo esc_html( $title ); ?></span>
					</div>
					<div class="info-item">
						<span class="info-label"><?php esc_html_e( 'Website', 'auditwave-seo' ); ?></span>
						<span class="info-value"><?php echo esc_html( $subtitle ); ?></span>
					</div>
					<div class="info-item">
						<span class="info-label"><?php esc_html_e( 'Date', 'auditwave-seo' ); ?></span>
						<span class="info-value"><?php echo esc_html( $scan_date ); ?></span>
					</div>
					<div class="info-item">
						<span class="info-label"><?php esc_html_e( 'Checks', 'auditwave-seo' ); ?></span>
						<span class="info-value"><?php echo (int) count( $checks ); ?></span>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>

<div class="page page-2">
	<div class="recommendations">
		<h2 class="section-title"><?php esc_html_e( 'Recommendations', 'auditwave-seo' ); ?></h2>
		<ol class="rec-list">
			<?php if ( ! empty( $suggestions ) ) : foreach ( $suggestions as $s ) : ?>
				<li><?php echo esc_html( $s ); ?></li>
			<?php endforeach; else : ?>
				<li><?php esc_html_e( 'No recommendations available for this audit.', 'auditwave-seo' ); ?></li>
			<?php endif; ?>
		</ol>
	</div>

	<h2 class="section-title"><?php esc_html_e( 'On-Page SEO Results', 'auditwave-seo' ); ?></h2>
	<p class="section-copy"><?php esc_html_e( 'This section highlights the core on-page SEO performance metrics for the homepage audit and the key areas your site should fix first.', 'auditwave-seo' ); ?></p>
	<div class="summary-grid">
		<div class="summary-item"><div class="label"><?php esc_html_e( 'Total Checks', 'auditwave-seo' ); ?></div><div class="value"><?php echo (int) count( $checks ); ?></div></div>
		<div class="summary-item"><div class="label" style="color:#28a745;"><?php esc_html_e( 'Passed', 'auditwave-seo' ); ?></div><div class="value" style="color:#28a745;"><?php echo (int) $pass_count; ?></div></div>
		<div class="summary-item"><div class="label" style="color:#ffc107;"><?php esc_html_e( 'Warnings', 'auditwave-seo' ); ?></div><div class="value" style="color:#ffc107;"><?php echo (int) $warn_count; ?></div></div>
		<div class="summary-item"><div class="label" style="color:#dc3545;"><?php esc_html_e( 'Failed', 'auditwave-seo' ); ?></div><div class="value" style="color:#dc3545;"><?php echo (int) $fail_count; ?></div></div>
		<div class="summary-item"><div class="label"><?php esc_html_e( 'Suggestions', 'auditwave-seo' ); ?></div><div class="value"><?php echo (int) count( $suggestions ); ?></div><div class="summary-note"><?php esc_html_e( 'Top issues to fix first', 'auditwave-seo' ); ?></div></div>
	</div>
</div>

<div class="page page-3">
	<h2 class="section-title"><?php esc_html_e( 'Detailed Findings', 'auditwave-seo' ); ?></h2>
	<?php foreach ( $page_checks['page3'] as $key => $check ) : echo wp_kses_post( $this->render_print_check_card( $key, $check ) ); endforeach; ?>
</div>

<div class="page page-4">
	<?php foreach ( $page_checks['page4'] as $key => $check ) : echo wp_kses_post( $this->render_print_check_card( $key, $check ) ); endforeach; ?>
</div>

<div class="page page-5">
	<?php foreach ( $page_checks['page5'] as $key => $check ) : echo wp_kses_post( $this->render_print_check_card( $key, $check ) ); endforeach; ?>
</div>

<div class="page page-6">
	<?php foreach ( $page_checks['page6'] as $key => $check ) : echo wp_kses_post( $this->render_print_check_card( $key, $check ) ); endforeach; ?>
</div>

<div class="page page-7">
	<?php foreach ( $page_checks['page7'] as $key => $check ) : echo wp_kses_post( $this->render_print_check_card( $key, $check ) ); endforeach; ?>
</div>

<div class="page page-8">
	<?php foreach ( $page_checks['page8'] as $key => $check ) : echo wp_kses_post( $this->render_print_check_card( $key, $check ) ); endforeach; ?>
	<?php if ( ! empty( $suggestions ) ) : ?>
		<h2 class="section-title"><?php esc_html_e( 'Recommendations', 'auditwave-seo' ); ?></h2>
		<div class="suggestions">
			<ol>
				<?php foreach ( $suggestions as $s ) : ?>
					<li><?php echo esc_html( $s ); ?></li>
				<?php endforeach; ?>
			</ol>
		</div>
	<?php endif; ?>
</div>

<div class="footer">
	<p><?php esc_html_e( 'Generated by AuditWave SEO — WordPress SEO Audit Plugin', 'auditwave-seo' ); ?></p>
</div>
</div>
<?php if ( $auto_print ) : ?>
	<script>
		window.addEventListener('load', function () {
			setTimeout(function () {
				window.print();
			}, 300);
		});
	</script>
<?php endif; ?>
</body>
</html>
		<?php
	}

	/**
	 * Get score color.
	 *
	 * @param int $score Score.
	 * @return string
	 */
	protected function render_print_check_card( $key, $check ) {
		$cscore = (int) ( $check['score'] ?? 0 );
		$cscore_color = $this->get_score_color( $cscore );
		if ( $cscore >= 90 ) {
			$cls = 'pass';
		} elseif ( $cscore >= 60 ) {
			$cls = 'warn';
		} else {
			$cls = 'fail';
		}
		$label = ucwords( str_replace( '_', ' ', $key ) );
		ob_start();
		?>
		<div class="check-card <?php echo esc_attr( $cls ); ?>">
			<div class="check-header">
				<div>
					<h3><?php echo esc_html( $label ); ?></h3>
				</div>
				<div class="check-score-ring" style="background: conic-gradient(<?php echo esc_attr( $cscore_color ); ?> <?php echo esc_attr( max( 0, min( 100, $cscore ) ) ); ?>%, rgba(229, 231, 235, 0.5) 0);">
					<span class="check-score"><?php echo (int) $cscore; ?></span>
				</div>
			</div>
			<div class="check-details">
				<p style="margin:5px 0;"><?php echo esc_html( $check['status'] ?? '' ); ?></p>
				<?php if ( ! empty( $check['details'] ) && is_array( $check['details'] ) ) : ?>
					<?php foreach ( $check['details'] as $dkey => $dval ) : ?>
						<span><strong><?php echo esc_html( ucwords( str_replace( '_', ' ', $dkey ) ) ); ?>:</strong> <?php echo esc_html( is_bool( $dval ) ? ( $dval ? 'Yes' : 'No' ) : (string) $dval ); ?></span>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	protected function get_score_color( $score ) {
		if ( $score >= 90 ) {
			return '#28a745';
		}
		if ( $score >= 70 ) {
			return '#ffc107';
		}
		return '#dc3545';
	}

	/**
	 * Cache homepage report.
	 *
	 * @param array $report Report data.
	 */
	private function update_cached_homepage_report( $report ) {
		update_option( self::HOMEPAGE_CACHE_OPTION, $report, false );
	}

	/**
	 * Get cached homepage report.
	 *
	 * @return array|null
	 */
	private function get_cached_homepage_report() {
		return get_option( self::HOMEPAGE_CACHE_OPTION, null );
	}

	/**
	 * Get homepage score label.
	 *
	 * @param int $score Score.
	 * @return string
	 */
	protected function get_homepage_score_label( $score ) {
		if ( $score >= 76 ) {
			return __( 'Excellent', 'auditwave-seo' );
		}
		if ( $score >= 65 ) {
			return __( 'Great', 'auditwave-seo' );
		}
		if ( $score >= 51 ) {
			return __( 'Could be better', 'auditwave-seo' );
		}
		return __( 'Poor', 'auditwave-seo' );
	}

	/**
	 * Get homepage score CSS class.
	 *
	 * @param int $score Score.
	 * @return string
	 */
	protected function get_homepage_score_class( $score ) {
		if ( $score >= 76 ) {
			return 'awseo-score-good';
		}
		if ( $score >= 65 ) {
			return 'awseo-score-warning';
		}
		return 'awseo-score-bad';
	}

	/**
	 * Render homepage report details.
	 *
	 * @param array $report Report data.
	 * @param bool  $echo   Whether to echo or return.
	 * @return string|void
	 */
	public function render_homepage_report_details( $report, $echo = true ) {
		if ( empty( $report ) || isset( $report['error'] ) ) {
			$msg = isset( $report['error'] ) ? $report['error'] : __( 'No report available. Click Scan to generate a fresh audit.', 'auditwave-seo' );
			$out = '<div class="awseo-report-details"><p>' . esc_html( $msg ) . '</p></div>';
			if ( $echo ) {
				echo wp_kses_post( $out );
				return;
			}
			return $out;
		}

		ob_start();
		$checks      = $report['checks'] ?? [];
		$suggestions = $report['suggestions'] ?? [];
		?>
		<div class="awseo-report-details">
			<div class="awseo-report-grid">
				<?php foreach ( $checks as $key => $check ) :
					$card_title = ucwords( str_replace( '_', ' ', $key ) );
					$cscore     = (int) ( $check['score'] ?? 0 );
					if ( $cscore >= 90 ) {
						$icon         = 'dashicons-yes-alt';
						$status_class = 'awseo-pass';
					} elseif ( $cscore >= 60 ) {
						$icon         = 'dashicons-warning';
						$status_class = 'awseo-warn';
					} else {
						$icon         = 'dashicons-no-alt';
						$status_class = 'awseo-fail';
					}
					?>
					<div class="awseo-report-card <?php echo esc_attr( $status_class ); ?>">
						<div class="awseo-card-head">
							<div class="awseo-card-icon"><span class="dashicons <?php echo esc_attr( $icon ); ?>"></span></div>
							<h4><?php echo esc_html( $card_title ); ?></h4>
							<div class="awseo-card-score"><?php echo esc_html( $cscore ); ?></div>
						</div>
						<div class="awseo-card-body">
							<p class="awseo-card-status"><?php echo esc_html( $check['status'] ?? '' ); ?></p>
							<?php if ( ! empty( $check['details'] ) && is_array( $check['details'] ) ) : ?>
								<ul class="awseo-card-details">
									<?php foreach ( $check['details'] as $dkey => $dval ) :
										$display_val = is_bool( $dval ) ? ( $dval ? __( 'Yes', 'auditwave-seo' ) : __( 'No', 'auditwave-seo' ) ) : (string) $dval;
										?>
										<li><strong><?php echo esc_html( ucwords( str_replace( '_', ' ', $dkey ) ) ); ?></strong> <?php echo esc_html( $display_val ); ?></li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</div>
					</div>
				<?php endforeach; ?>

				<div class="awseo-report-card awseo-suggestions-card">
					<div class="awseo-card-head">
						<div class="awseo-card-icon"><span class="dashicons dashicons-lightbulb"></span></div>
						<h4><?php esc_html_e( 'Suggestions', 'auditwave-seo' ); ?></h4>
						<div class="awseo-card-score suggestions-count"><?php echo esc_html( count( $suggestions ) ); ?></div>
					</div>
					<div class="awseo-card-body">
						<?php if ( ! empty( $suggestions ) ) : ?>
							<ol class="awseo-suggestions-list">
								<?php foreach ( $suggestions as $s ) : ?>
									<li><?php echo esc_html( $s ); ?></li>
								<?php endforeach; ?>
							</ol>
						<?php else : ?>
							<p><?php esc_html_e( 'No specific suggestions — your homepage looks good!', 'auditwave-seo' ); ?></p>
						<?php endif; ?>
					</div>
				</div>
			</div>
			<div class="awseo-report-meta">
				<small><?php esc_html_e( 'Last analyzed', 'auditwave-seo' ); ?>: <?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $report['timestamp'] ?? current_time( 'timestamp' ) ) ) ); ?></small>
			</div>
		</div>
		<?php
		$out = ob_get_clean();
		if ( $echo ) {
			echo wp_kses_post( $out );
			return;
		}
		return $out;
	}

	/**
	 * Render post report details.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $report  Report data.
	 * @param bool  $echo    Whether to echo or return.
	 * @return string|void
	 */
	public function render_report_details( $post_id, $report = null, $echo = true ) {
		if ( ! $report ) {
			$report = $this->get_cached_report( $post_id );
		}
		if ( empty( $report ) ) {
			$out = '<div class="awseo-report-details"><p>' . esc_html__( 'No report available. Click Rescan to generate a fresh audit.', 'auditwave-seo' ) . '</p></div>';
			if ( $echo ) {
				echo wp_kses_post( $out );
				return;
			}
			return $out;
		}

		ob_start();
		$checks      = $report['checks'] ?? [];
		$suggestions = $report['suggestions'] ?? [];
		?>
		<div class="awseo-report-details">
			<div class="awseo-report-grid">
				<?php foreach ( $checks as $key => $check ) :
					$card_title = ucwords( str_replace( '_', ' ', $key ) );
					$cscore     = (int) ( $check['score'] ?? 0 );
					if ( $cscore >= 90 ) {
						$icon         = 'dashicons-yes-alt';
						$status_class = 'awseo-pass';
					} elseif ( $cscore >= 70 ) {
						$icon         = 'dashicons-warning';
						$status_class = 'awseo-warn';
					} else {
						$icon         = 'dashicons-no-alt';
						$status_class = 'awseo-fail';
					}
					?>
					<div class="awseo-report-card <?php echo esc_attr( $status_class ); ?>">
						<div class="awseo-card-head">
							<div class="awseo-card-icon"><span class="dashicons <?php echo esc_attr( $icon ); ?>"></span></div>
							<h4><?php echo esc_html( $card_title ); ?></h4>
							<div class="awseo-card-score"><?php echo esc_html( $cscore ); ?></div>
						</div>
						<div class="awseo-card-body">
							<p class="awseo-card-status"><?php echo esc_html( $check['status'] ?? '' ); ?></p>
							<?php if ( ! empty( $check['details'] ) && is_array( $check['details'] ) ) : ?>
								<ul class="awseo-card-details">
									<?php foreach ( $check['details'] as $dkey => $dval ) : ?>
										<li><strong><?php echo esc_html( ucwords( str_replace( '_', ' ', $dkey ) ) ); ?></strong> <?php echo esc_html( (string) $dval ); ?></li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</div>
					</div>
				<?php endforeach; ?>

				<div class="awseo-report-card awseo-suggestions-card">
					<div class="awseo-card-head">
						<div class="awseo-card-icon"><span class="dashicons dashicons-lightbulb"></span></div>
						<h4><?php esc_html_e( 'Suggestions', 'auditwave-seo' ); ?></h4>
						<div class="awseo-card-score suggestions-count"><?php echo esc_html( count( $suggestions ) ); ?></div>
					</div>
					<div class="awseo-card-body">
						<?php if ( ! empty( $suggestions ) ) : ?>
							<ol class="awseo-suggestions-list">
								<?php foreach ( $suggestions as $s ) : ?>
									<li><?php echo esc_html( $s ); ?></li>
								<?php endforeach; ?>
							</ol>
						<?php else : ?>
							<p><?php esc_html_e( 'No specific suggestions — this post looks good!', 'auditwave-seo' ); ?></p>
						<?php endif; ?>
					</div>
				</div>
			</div>
			<div class="awseo-report-meta">
				<small><?php esc_html_e( 'Last analyzed', 'auditwave-seo' ); ?>: <?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $report['timestamp'] ?? current_time( 'timestamp' ) ) ) ); ?></small>
			</div>
		</div>
		<?php
		$out = ob_get_clean();
		if ( $echo ) {
			echo wp_kses_post( $out );
			return;
		}
		return $out;
	}
}
