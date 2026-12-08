<?php
/**
 * Admin screen and asset loading.
 *
 * @package Auditwright
 */

namespace Auditwright;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the dashboard and boots the browser-side scanner.
 */
class Admin {

	const PAGE_SLUG = 'auditwright';

	/**
	 * Hook registration.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'init', array( $this, 'prepare_scan_frame' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Report branding. An agency handing this to a client needs their own name
	 * on it, not ours.
	 */
	public function register_settings() {
		register_setting(
			'auditwright_settings',
			'auditwright_agency_name',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);
	}

	/**
	 * A page loaded inside the scan iframe must render as a visitor sees it.
	 *
	 * Without this the logged-in admin bar renders into the frame and axe
	 * reports its issues as the site's own, which is noise the site owner
	 * cannot act on.
	 */
	public function prepare_scan_frame() {
		if ( is_admin() || empty( $_GET['auditwright_scan'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		add_filter( 'show_admin_bar', '__return_false' );
	}

	/**
	 * Register the menu entry.
	 */
	public function add_menu() {
		add_menu_page(
			__( 'Auditwright', 'auditwright-wcag-accessibility-scanner' ),
			__( 'Accessibility', 'auditwright-wcag-accessibility-scanner' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render' ),
			'dashicons-universal-access-alt',
			80
		);
	}

	/**
	 * Load the scanner only on our screen.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue( $hook ) {
		$is_dashboard = 'toplevel_page_' . self::PAGE_SLUG === $hook;

		// The statement screen shares the styling but has no business loading
		// axe-core or the scan runner.
		$is_ours = $is_dashboard || false !== strpos( $hook, '_page_' . Statement::PAGE_SLUG );

		if ( ! $is_ours ) {
			return;
		}

		wp_enqueue_style(
			'auditwright-admin',
			AUDITWRIGHT_URL . 'assets/css/admin.css',
			array(),
			VERSION
		);

		if ( ! $is_dashboard ) {
			return;
		}

		wp_enqueue_script(
			'auditwright-scanner',
			AUDITWRIGHT_URL . 'assets/js/scanner.js',
			array( 'wp-api-fetch' ),
			VERSION,
			true
		);

		wp_enqueue_script(
			'auditwright-copy-prompt',
			AUDITWRIGHT_URL . 'assets/js/copy-prompt.js',
			array(),
			VERSION,
			true
		);

		wp_localize_script(
			'auditwright-copy-prompt',
			'AuditwrightCopy',
			array(
				'copied' => __( 'Copied', 'auditwright-wcag-accessibility-scanner' ),
				'failed' => __( 'Press Cmd+C', 'auditwright-wcag-accessibility-scanner' ),
			)
		);

		wp_enqueue_script(
			'auditwright-ignore',
			AUDITWRIGHT_URL . 'assets/js/ignore.js',
			array(),
			VERSION,
			true
		);

		wp_localize_script(
			'auditwright-ignore',
			'AuditwrightIgnore',
			array(
				'restRoot' => esc_url_raw( rest_url( Rest::NAMESPACE ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'i18n'     => array(
					'notePrompt' => __( 'Why is this being accepted rather than fixed? This line appears in the audit report next to the barrier.', 'auditwright-wcag-accessibility-scanner' ),
					'working'    => __( 'Saving…', 'auditwright-wcag-accessibility-scanner' ),
					'failed'     => __( 'That did not save. Reload and try again.', 'auditwright-wcag-accessibility-scanner' ),
				),
			)
		);

		wp_localize_script(
			'auditwright-scanner',
			'Auditwright',
			array(
				'axeSrc'    => AUDITWRIGHT_URL . 'assets/vendor/axe.min.js',
				'restRoot'  => esc_url_raw( rest_url( Rest::NAMESPACE ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'adminUrl'  => admin_url(),
				/**
				 * Selectors removed from the scan.
				 *
				 * Scanning happens in a logged-in administrator's browser, so
				 * WordPress renders chrome a visitor never sees. Testing it
				 * would report problems nobody can encounter, which is the
				 * same false-positive class this plugin exists to avoid.
				 *
				 * @param string[] $selectors CSS selectors to exclude.
				 */
				'exclude'   => array_values(
					array_filter(
						array_map(
							'strval',
							(array) apply_filters(
								'auditwright_scan_exclude',
								array( '#wpadminbar', '.logged-in-as' )
							)
						)
					)
				),
				'i18n'      => array(
					'idle'       => __( 'Ready to scan.', 'auditwright-wcag-accessibility-scanner' ),
					'scanning'   => __( 'Scanning', 'auditwright-wcag-accessibility-scanner' ),
					'done'       => __( 'Scan complete.', 'auditwright-wcag-accessibility-scanner' ),
					'failed'     => __( 'Could not load', 'auditwright-wcag-accessibility-scanner' ),
					'noTargets'  => __( 'No published posts or pages found.', 'auditwright-wcag-accessibility-scanner' ),
				),
			)
		);
	}

	/**
	 * Route between the site dashboard and a single page's detail view.
	 */
	public function render() {
		// phpcs:ignore WordPress.Security.NonceVerification -- read-only view switch.
		$post_id = isset( $_GET['auditwright_post'] ) ? absint( $_GET['auditwright_post'] ) : 0;

		if ( $post_id ) {
			$this->render_detail( $post_id );
			return;
		}

		$this->render_dashboard();
	}

	/**
	 * Per-page breakdown: what failed, where, and how to fix it.
	 *
	 * A site owner cannot act on "6 issues". They need the element.
	 *
	 * @param int $post_id Post ID.
	 */
	public function render_detail( $post_id ) {
		$all   = Database::get_issues_by_post( $post_id );
		$title = get_the_title( $post_id );

		// Set-aside findings are kept on the page, below the working list.
		// Hiding them completely is how the leading plugin's ignore log became
		// something users stopped trusting.
		$issues     = array();
		$set_aside  = array();

		foreach ( $all as $issue ) {
			if ( '' === $issue['ignore_reason'] ) {
				$issues[] = $issue;
			} else {
				$set_aside[] = $issue;
			}
		}
		?>
		<div class="wrap auditwright">
			<h1><?php echo esc_html( $title ? $title : __( 'Page', 'auditwright-wcag-accessibility-scanner' ) ); ?></h1>

			<p class="auditwright-backlinks">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ); ?>">
					&larr; <?php esc_html_e( 'All pages', 'auditwright-wcag-accessibility-scanner' ); ?>
				</a>
				<a href="<?php echo esc_url( (string) get_edit_post_link( $post_id ) ); ?>"><?php esc_html_e( 'Edit this page', 'auditwright-wcag-accessibility-scanner' ); ?></a>
				<a href="<?php echo esc_url( (string) get_permalink( $post_id ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View page', 'auditwright-wcag-accessibility-scanner' ); ?></a>
			</p>

			<?php if ( empty( $issues ) ) : ?>
				<div class="auditwright-empty">
					<p><?php esc_html_e( 'No automated issues found on this page.', 'auditwright-wcag-accessibility-scanner' ); ?></p>
					<p class="description"><?php esc_html_e( 'This is not a conformance claim. Manual testing is still required.', 'auditwright-wcag-accessibility-scanner' ); ?></p>
				</div>
			<?php else : ?>
				<p class="auditwright-lede">
					<?php
					printf(
						/* translators: %d: number of issues. */
						esc_html( _n( '%d issue found on this page.', '%d issues found on this page.', count( $issues ), 'auditwright-wcag-accessibility-scanner' ) ),
						count( $issues )
					);
					?>
				</p>

				<?php
				$totals    = Remediation::effort_totals( $issues );
				$permalink = (string) get_permalink( $post_id );
				?>
				<p class="auditwright-effort-summary">
					<?php esc_html_e( 'Estimated work:', 'auditwright-wcag-accessibility-scanner' ); ?>
					<span class="auditwright-effort is-easy"><?php echo esc_html( $totals['easy'] ); ?> <?php esc_html_e( 'easy', 'auditwright-wcag-accessibility-scanner' ); ?></span>
					<span class="auditwright-effort is-medium"><?php echo esc_html( $totals['medium'] ); ?> <?php esc_html_e( 'medium', 'auditwright-wcag-accessibility-scanner' ); ?></span>
					<span class="auditwright-effort is-complex"><?php echo esc_html( $totals['complex'] ); ?> <?php esc_html_e( 'complex', 'auditwright-wcag-accessibility-scanner' ); ?></span>
				</p>

				<ol class="auditwright-issues">
					<?php foreach ( $issues as $issue ) : ?>
						<?php
						$effort = Remediation::effort( $issue['rule_id'] );
						$prompt = Remediation::build_prompt( $issue, $title, $permalink );
						?>
						<li class="auditwright-issue<?php echo ! empty( $issue['needs_review'] ) ? ' is-review' : ''; ?>">
							<div class="auditwright-issue-head">
								<?php if ( ! empty( $issue['needs_review'] ) ) : ?>
									<span class="auditwright-impact is-review"><?php esc_html_e( 'needs review', 'auditwright-wcag-accessibility-scanner' ); ?></span>
								<?php else : ?>
									<span class="auditwright-impact is-<?php echo esc_attr( $issue['impact'] ); ?>">
										<?php echo esc_html( $issue['impact'] ); ?>
									</span>
									<span class="auditwright-effort is-<?php echo esc_attr( $effort ); ?>">
										<?php echo esc_html( Remediation::effort_label( $effort ) ); ?>
									</span>
								<?php endif; ?>
								<strong><?php echo esc_html( $issue['help'] ); ?></strong>
							</div>

							<dl class="auditwright-issue-body">
								<dt><?php esc_html_e( 'Element', 'auditwright-wcag-accessibility-scanner' ); ?></dt>
								<dd><code><?php echo esc_html( $issue['html'] ); ?></code></dd>

								<dt><?php esc_html_e( 'Location', 'auditwright-wcag-accessibility-scanner' ); ?></dt>
								<dd><code><?php echo esc_html( $issue['target'] ); ?></code></dd>

								<?php if ( ! empty( $issue['wcag_tags'] ) ) : ?>
									<dt><?php esc_html_e( 'Criteria', 'auditwright-wcag-accessibility-scanner' ); ?></dt>
									<dd><?php echo esc_html( str_replace( ',', ', ', $issue['wcag_tags'] ) ); ?></dd>
								<?php endif; ?>
							</dl>

							<p class="auditwright-issue-fix">
								<?php if ( ! empty( $issue['help_url'] ) ) : ?>
									<a href="<?php echo esc_url( $issue['help_url'] ); ?>" target="_blank" rel="noopener noreferrer">
										<?php esc_html_e( 'How to fix this', 'auditwright-wcag-accessibility-scanner' ); ?> &rarr;
									</a>
								<?php endif; ?>
								<button
									type="button"
									class="button button-small auditwright-copy"
									data-prompt="<?php echo esc_attr( $prompt ); ?>">
									<?php esc_html_e( 'Copy prompt for AI', 'auditwright-wcag-accessibility-scanner' ); ?>
								</button>
								<code class="auditwright-rule"><?php echo esc_html( $issue['rule_id'] ); ?></code>
							</p>

							<?php $this->render_ignore_controls( $issue ); ?>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>

			<?php $this->render_set_aside( $set_aside ); ?>
		</div>
		<?php
	}

	/**
	 * The two ways to set a finding aside.
	 *
	 * Two buttons rather than one, because the difference matters downstream. A
	 * false positive leaves the record entirely. An accepted failure stays in it
	 * as a known barrier, which is what an accessibility statement has to
	 * declare, so we must never let one be filed as the other by accident.
	 *
	 * @param array $issue Issue row.
	 */
	private function render_ignore_controls( $issue ) {
		?>
		<p class="auditwright-issue-aside">
			<button type="button" class="button-link auditwright-ignore"
				data-fingerprint="<?php echo esc_attr( $issue['fingerprint'] ); ?>"
				data-reason="<?php echo esc_attr( Database::IGNORE_FALSE_POSITIVE ); ?>">
				<?php esc_html_e( 'Not a real problem', 'auditwright-wcag-accessibility-scanner' ); ?>
			</button>
			<button type="button" class="button-link auditwright-ignore"
				data-fingerprint="<?php echo esc_attr( $issue['fingerprint'] ); ?>"
				data-reason="<?php echo esc_attr( Database::IGNORE_ACCEPTED ); ?>"
				data-ask-note="1">
				<?php esc_html_e( 'Real, but accept for now', 'auditwright-wcag-accessibility-scanner' ); ?>
			</button>
		</p>
		<?php
	}

	/**
	 * Findings the user has set aside, shown but not counted.
	 *
	 * @param array $set_aside Issue rows with a reason.
	 */
	private function render_set_aside( $set_aside ) {
		if ( empty( $set_aside ) ) {
			return;
		}

		$labels = Database::ignore_reasons();
		?>
		<h2 class="auditwright-aside-heading">
			<?php
			printf(
				/* translators: %d: number of findings set aside. */
				esc_html( _n( '%d finding set aside', '%d findings set aside', count( $set_aside ), 'auditwright-wcag-accessibility-scanner' ) ),
				count( $set_aside )
			);
			?>
		</h2>

		<p class="description">
			<?php
			esc_html_e(
				'These are not counted anywhere. Anything accepted rather than dismissed still appears in the audit report as a known barrier, because a report that quietly drops a real failure is worth nothing.',
				'auditwright-wcag-accessibility-scanner'
			);
			?>
		</p>

		<ul class="auditwright-issues is-aside">
			<?php foreach ( $set_aside as $issue ) : ?>
				<li class="auditwright-issue is-aside">
					<div class="auditwright-issue-head">
						<span class="auditwright-impact is-aside">
							<?php echo esc_html( $labels[ $issue['ignore_reason'] ] ?? $issue['ignore_reason'] ); ?>
						</span>
						<strong><?php echo esc_html( $issue['help'] ); ?></strong>
					</div>
					<p class="auditwright-issue-aside">
						<code><?php echo esc_html( $issue['target'] ); ?></code>
						<button type="button" class="button-link auditwright-ignore"
							data-fingerprint="<?php echo esc_attr( $issue['fingerprint'] ); ?>"
							data-reason="">
							<?php esc_html_e( 'Put it back', 'auditwright-wcag-accessibility-scanner' ); ?>
						</button>
					</p>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * Site-wide dashboard. Results render server-side; the scanner updates live.
	 */
	public function render_dashboard() {
		$summary = Database::get_summary();
		$pages   = Database::get_pages();
		$rules   = Database::get_top_rules();

		$has_results = ! empty( $summary['pages'] ) && (int) $summary['pages'] > 0;
		?>
		<div class="wrap auditwright">
			<h1><?php esc_html_e( 'Auditwright', 'auditwright-wcag-accessibility-scanner' ); ?></h1>

			<p class="auditwright-lede">
				<?php esc_html_e( 'Scans every published post and page as a visitor actually sees it, then reports issues against WCAG 2.2 A and AA.', 'auditwright-wcag-accessibility-scanner' ); ?>
			</p>

			<div class="notice notice-info inline auditwright-disclaimer">
				<p>
					<strong><?php esc_html_e( 'Automated testing is a starting point, not a conformance claim.', 'auditwright-wcag-accessibility-scanner' ); ?></strong>
					<?php esc_html_e( 'No automated tool can detect every WCAG failure. Manual and assistive-technology testing is required before any claim of conformance.', 'auditwright-wcag-accessibility-scanner' ); ?>
				</p>
			</div>

			<div class="auditwright-controls">
				<button type="button" class="button button-primary" id="auditwright-scan">
					<?php esc_html_e( 'Scan site', 'auditwright-wcag-accessibility-scanner' ); ?>
				</button>
				<?php if ( $has_results && License::is_pro() ) : ?>
					<?php
					$report_url = wp_nonce_url(
						admin_url( 'admin-post.php?action=auditwright_report' ),
						'auditwright_report'
					);
					?>
					<?php
					/**
					 * Report variants offered. Pro registers three.
					 *
					 * @param array<string,string> $templates key => label.
					 */
					$templates = apply_filters( 'auditwright_report_templates', array() );
					?>
					<?php if ( $templates ) : ?>
						<?php foreach ( $templates as $key => $label ) : ?>
							<a class="button button-secondary" href="<?php echo esc_url( add_query_arg( 'template', $key, $report_url ) ); ?>" target="_blank" rel="noopener noreferrer">
								<?php echo esc_html( $label ); ?>
							</a>
						<?php endforeach; ?>
					<?php else : ?>
						<a class="button button-secondary" href="<?php echo esc_url( $report_url ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Generate audit report', 'auditwright-wcag-accessibility-scanner' ); ?>
						</a>
					<?php endif; ?>
				<?php endif; ?>
				<?php
				/*
				 * No disabled "Generate report" control here on purpose.
				 *
				 * The report does not exist in this package, so a greyed-out
				 * button would imply functionality that is present but locked,
				 * which is what WordPress.org guideline 5 prohibits and what
				 * trialware looks like. What Pro adds is described in plain
				 * text further down instead, which is permitted upselling.
				 */
				?>
				<button type="button" class="button" id="auditwright-reset">
					<?php esc_html_e( 'Clear results', 'auditwright-wcag-accessibility-scanner' ); ?>
				</button>
				<span class="auditwright-status" id="auditwright-status" role="status" aria-live="polite"></span>
			</div>

			<div class="auditwright-progress" id="auditwright-progress" hidden>
				<div class="auditwright-progress-bar"><span id="auditwright-bar"></span></div>
				<p class="auditwright-progress-label" id="auditwright-progress-label"></p>
			</div>

			<?php if ( $has_results ) : ?>
				<?php $scoped_summary = Database::get_scoped_summary(); ?>
				<div class="auditwright-cards">
					<div class="auditwright-card">
						<span class="auditwright-card-value"><?php echo esc_html( (string) $scoped_summary['content_issues'] ); ?></span>
						<span class="auditwright-card-label"><?php esc_html_e( 'Content issues', 'auditwright-wcag-accessibility-scanner' ); ?></span>
					</div>
					<div class="auditwright-card is-sitewide">
						<span class="auditwright-card-value"><?php echo esc_html( (string) $scoped_summary['site_wide_issues'] ); ?></span>
						<span class="auditwright-card-label"><?php esc_html_e( 'Site-wide issues', 'auditwright-wcag-accessibility-scanner' ); ?></span>
					</div>
					<div class="auditwright-card">
						<span class="auditwright-card-value"><?php echo esc_html( (string) $scoped_summary['pages'] ); ?></span>
						<span class="auditwright-card-label"><?php esc_html_e( 'Pages scanned', 'auditwright-wcag-accessibility-scanner' ); ?></span>
					</div>
					<div class="auditwright-card is-critical">
						<span class="auditwright-card-value"><?php echo esc_html( (string) $scoped_summary['critical'] ); ?></span>
						<span class="auditwright-card-label"><?php esc_html_e( 'Critical', 'auditwright-wcag-accessibility-scanner' ); ?></span>
					</div>
					<div class="auditwright-card is-serious">
						<span class="auditwright-card-value"><?php echo esc_html( (string) $scoped_summary['serious'] ); ?></span>
						<span class="auditwright-card-label"><?php esc_html_e( 'Serious', 'auditwright-wcag-accessibility-scanner' ); ?></span>
					</div>
					<div class="auditwright-card is-moderate">
						<span class="auditwright-card-value"><?php echo esc_html( (string) $scoped_summary['moderate'] ); ?></span>
						<span class="auditwright-card-label"><?php esc_html_e( 'Moderate', 'auditwright-wcag-accessibility-scanner' ); ?></span>
					</div>
				</div>
				<p class="description auditwright-scope-note" style="margin-top:-14px;">
					<?php esc_html_e( 'Severity counts cover content issues only. Site-wide issues come from the theme and are listed separately below.', 'auditwright-wcag-accessibility-scanner' ); ?>
				</p>

				<?php $diff = Database::compare_latest_runs(); ?>
				<?php if ( $diff['has_previous'] ) : ?>
					<h2><?php esc_html_e( 'Changed since the last scan', 'auditwright-wcag-accessibility-scanner' ); ?></h2>
					<p class="description auditwright-scope-note">
						<?php
						printf(
							/* translators: %s: date of the previous scan. */
							esc_html__( 'Compared with the scan on %s.', 'auditwright-wcag-accessibility-scanner' ),
							esc_html( gmdate( 'j M Y', strtotime( $diff['previous_run']['started_at'] ) ) )
						);
						?>
					</p>
					<div class="auditwright-cards auditwright-diff">
						<div class="auditwright-card is-fixed">
							<span class="auditwright-card-value"><?php echo esc_html( (string) count( $diff['fixed'] ) ); ?></span>
							<span class="auditwright-card-label"><?php esc_html_e( 'Fixed', 'auditwright-wcag-accessibility-scanner' ); ?></span>
						</div>
						<div class="auditwright-card is-new">
							<span class="auditwright-card-value"><?php echo esc_html( (string) count( $diff['new'] ) ); ?></span>
							<span class="auditwright-card-label"><?php esc_html_e( 'New', 'auditwright-wcag-accessibility-scanner' ); ?></span>
						</div>
						<div class="auditwright-card">
							<span class="auditwright-card-value"><?php echo esc_html( (string) $diff['unchanged'] ); ?></span>
							<span class="auditwright-card-label"><?php esc_html_e( 'Still failing', 'auditwright-wcag-accessibility-scanner' ); ?></span>
						</div>
					</div>

					<?php if ( ! empty( $diff['new'] ) ) : ?>
						<details class="auditwright-details">
							<summary><?php esc_html_e( 'What appeared since last time', 'auditwright-wcag-accessibility-scanner' ); ?></summary>
							<ul class="auditwright-diff-list">
								<?php foreach ( array_slice( $diff['new'], 0, 25 ) as $item ) : ?>
									<li>
										<span class="auditwright-impact is-<?php echo esc_attr( $item['impact'] ); ?>"><?php echo esc_html( $item['impact'] ); ?></span>
										<?php echo esc_html( $item['help'] ); ?>
										<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&auditwright_post=' . (int) $item['post_id'] ) ); ?>">
											<?php echo esc_html( get_the_title( (int) $item['post_id'] ) ); ?>
										</a>
									</li>
								<?php endforeach; ?>
							</ul>
						</details>
					<?php endif; ?>
				<?php endif; ?>

				<?php $review = Database::get_review_items(); ?>
				<?php if ( ! empty( $review ) ) : ?>
					<h2><?php esc_html_e( 'Needs manual review', 'auditwright-wcag-accessibility-scanner' ); ?></h2>
					<p class="description auditwright-scope-note">
						<?php esc_html_e( 'Automated testing could not decide these either way, usually text over an image or a gradient. They are not counted as failures and they are not counted as passes. Someone has to look.', 'auditwright-wcag-accessibility-scanner' ); ?>
					</p>
					<table class="widefat striped auditwright-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Check', 'auditwright-wcag-accessibility-scanner' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Instances', 'auditwright-wcag-accessibility-scanner' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Pages', 'auditwright-wcag-accessibility-scanner' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $review as $item ) : ?>
								<tr>
									<td>
										<strong><?php echo esc_html( $item['help'] ); ?></strong><br />
										<code><?php echo esc_html( $item['rule_id'] ); ?></code>
										<?php if ( ! empty( $item['help_url'] ) ) : ?>
											<a href="<?php echo esc_url( $item['help_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'What to check', 'auditwright-wcag-accessibility-scanner' ); ?></a>
										<?php endif; ?>
									</td>
									<td><?php echo esc_html( $item['total'] ); ?></td>
									<td><?php echo esc_html( $item['pages'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>

				<?php $recs = Database::get_recommendations(); ?>
				<?php if ( ! empty( $recs ) ) : ?>
					<h2><?php esc_html_e( 'Recommendations', 'auditwright-wcag-accessibility-scanner' ); ?></h2>
					<p class="description auditwright-scope-note">
						<?php esc_html_e( 'Good practice, not WCAG failures. Skipped heading levels, tables without header cells, and similar. They are worth fixing and they are deliberately kept out of the audit report, which only states what the standard requires.', 'auditwright-wcag-accessibility-scanner' ); ?>
					</p>
					<table class="widefat striped auditwright-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Recommendation', 'auditwright-wcag-accessibility-scanner' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Effort', 'auditwright-wcag-accessibility-scanner' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Instances', 'auditwright-wcag-accessibility-scanner' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Pages', 'auditwright-wcag-accessibility-scanner' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $recs as $rec ) : ?>
								<?php $rec_effort = Remediation::effort( $rec['rule_id'] ); ?>
								<tr>
									<td>
										<strong><?php echo esc_html( $rec['help'] ); ?></strong><br />
										<code><?php echo esc_html( $rec['rule_id'] ); ?></code>
										<?php if ( ! empty( $rec['help_url'] ) ) : ?>
											<a href="<?php echo esc_url( $rec['help_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'How to fix', 'auditwright-wcag-accessibility-scanner' ); ?></a>
										<?php endif; ?>
									</td>
									<td><span class="auditwright-effort is-<?php echo esc_attr( $rec_effort ); ?>"><?php echo esc_html( Remediation::effort_label( $rec_effort ) ); ?></span></td>
									<td><?php echo esc_html( $rec['total'] ); ?></td>
									<td><?php echo esc_html( $rec['pages'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>

				<?php $scoped = Database::get_rules_by_scope(); ?>

				<?php if ( ! empty( $scoped['site'] ) ) : ?>
					<h2><?php esc_html_e( 'Site-wide issues', 'auditwright-wcag-accessibility-scanner' ); ?></h2>
					<p class="description auditwright-scope-note">
						<?php esc_html_e( 'These fail on nearly every page, which means they come from your theme or a template rather than from any one piece of content. Each is usually a single fix that clears every page at once. Fix these first.', 'auditwright-wcag-accessibility-scanner' ); ?>
					</p>
					<table class="widefat striped auditwright-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Issue', 'auditwright-wcag-accessibility-scanner' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Impact', 'auditwright-wcag-accessibility-scanner' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Affects', 'auditwright-wcag-accessibility-scanner' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $scoped['site'] as $rule ) : ?>
								<tr>
									<td>
										<strong><?php echo esc_html( $rule['help'] ); ?></strong><br />
										<code><?php echo esc_html( $rule['rule_id'] ); ?></code>
										<?php if ( ! empty( $rule['help_url'] ) ) : ?>
											<a href="<?php echo esc_url( $rule['help_url'] ); ?>" target="_blank" rel="noopener noreferrer">
												<?php esc_html_e( 'How to fix', 'auditwright-wcag-accessibility-scanner' ); ?>
											</a>
										<?php endif; ?>
									</td>
									<td><span class="auditwright-impact is-<?php echo esc_attr( $rule['impact'] ); ?>"><?php echo esc_html( $rule['impact'] ); ?></span></td>
									<td>
										<?php
										printf(
											/* translators: 1: page count, 2: percentage of pages. */
											esc_html__( '%1$s pages (%2$s%%)', 'auditwright-wcag-accessibility-scanner' ),
											esc_html( $rule['pages'] ),
											esc_html( $rule['coverage'] )
										);
										?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>

				<h2><?php esc_html_e( 'Content issues', 'auditwright-wcag-accessibility-scanner' ); ?></h2>
				<p class="description auditwright-scope-note">
					<?php esc_html_e( 'These appear on specific pages and are fixed by editing that content.', 'auditwright-wcag-accessibility-scanner' ); ?>
				</p>
				<table class="widefat striped auditwright-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Issue', 'auditwright-wcag-accessibility-scanner' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Impact', 'auditwright-wcag-accessibility-scanner' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Occurrences', 'auditwright-wcag-accessibility-scanner' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Pages', 'auditwright-wcag-accessibility-scanner' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $scoped['content'] ) ) : ?>
							<tr><td colspan="4"><?php esc_html_e( 'No content-level issues found.', 'auditwright-wcag-accessibility-scanner' ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $scoped['content'] as $rule ) : ?>
							<tr>
								<td>
									<strong><?php echo esc_html( $rule['help'] ); ?></strong><br />
									<code><?php echo esc_html( $rule['rule_id'] ); ?></code>
									<?php if ( ! empty( $rule['help_url'] ) ) : ?>
										<a href="<?php echo esc_url( $rule['help_url'] ); ?>" target="_blank" rel="noopener noreferrer">
											<?php esc_html_e( 'How to fix', 'auditwright-wcag-accessibility-scanner' ); ?>
										</a>
									<?php endif; ?>
								</td>
								<td><span class="auditwright-impact is-<?php echo esc_attr( $rule['impact'] ); ?>"><?php echo esc_html( $rule['impact'] ); ?></span></td>
								<td><?php echo esc_html( $rule['total'] ); ?></td>
								<td><?php echo esc_html( $rule['pages'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<h2><?php esc_html_e( 'Pages', 'auditwright-wcag-accessibility-scanner' ); ?></h2>
				<table class="widefat striped auditwright-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Page', 'auditwright-wcag-accessibility-scanner' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Issues', 'auditwright-wcag-accessibility-scanner' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Critical', 'auditwright-wcag-accessibility-scanner' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Serious', 'auditwright-wcag-accessibility-scanner' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Scanned', 'auditwright-wcag-accessibility-scanner' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $pages as $page ) : ?>
							<tr>
								<td>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&auditwright_post=' . (int) $page['post_id'] ) ); ?>">
										<?php echo esc_html( get_the_title( (int) $page['post_id'] ) ); ?>
									</a>
								</td>
								<td><?php echo esc_html( $page['violations'] ); ?></td>
								<td><?php echo esc_html( $page['critical'] ); ?></td>
								<td><?php echo esc_html( $page['serious'] ); ?></td>
								<td><?php echo esc_html( $page['scanned_at'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( ! License::is_pro() ) : ?>
					<div class="auditwright-upgrade" id="auditwright-upgrade">
						<h2><?php esc_html_e( 'What Pro adds', 'auditwright-wcag-accessibility-scanner' ); ?></h2>
						<p><?php esc_html_e( 'Scanning and fixing is free, and stays free. Pro is for handing the results to somebody else.', 'auditwright-wcag-accessibility-scanner' ); ?></p>
						<ul>
							<?php foreach ( License::pro_features() as $feature ) : ?>
								<li><?php echo esc_html( $feature ); ?></li>
							<?php endforeach; ?>
						</ul>
						<?php if ( License::upgrade_url() ) : ?>
							<p>
								<a class="button button-primary" href="<?php echo esc_url( License::upgrade_url() ); ?>" target="_blank" rel="noopener noreferrer">
									<?php esc_html_e( 'See Pro pricing', 'auditwright-wcag-accessibility-scanner' ); ?>
								</a>
							</p>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<h2><?php esc_html_e( 'Report branding', 'auditwright-wcag-accessibility-scanner' ); ?></h2>
				<form method="post" action="options.php" class="auditwright-settings">
					<?php settings_fields( 'auditwright_settings' ); ?>
					<p>
						<label for="auditwright_agency_name">
							<?php esc_html_e( 'Prepared by', 'auditwright-wcag-accessibility-scanner' ); ?>
						</label><br />
						<input
							type="text"
							id="auditwright_agency_name"
							name="auditwright_agency_name"
							class="regular-text"
							value="<?php echo esc_attr( (string) get_option( 'auditwright_agency_name', '' ) ); ?>"
							placeholder="<?php esc_attr_e( 'Your company name', 'auditwright-wcag-accessibility-scanner' ); ?>" />
					</p>
					<p class="description">
						<?php esc_html_e( 'Appears on the generated audit report. Leave blank to omit.', 'auditwright-wcag-accessibility-scanner' ); ?>
					</p>
					<?php submit_button( __( 'Save', 'auditwright-wcag-accessibility-scanner' ), 'secondary' ); ?>
				</form>
			<?php else : ?>
				<div class="auditwright-empty">
					<p><?php esc_html_e( 'No scan results yet. Run a scan to see where this site stands.', 'auditwright-wcag-accessibility-scanner' ); ?></p>
				</div>
			<?php endif; ?>

			<div class="auditwright-frame-wrap" aria-hidden="true">
				<iframe id="auditwright-frame" title="Accessibility scan frame" sandbox="allow-same-origin allow-scripts"></iframe>
			</div>
		</div>
		<?php
	}
}
