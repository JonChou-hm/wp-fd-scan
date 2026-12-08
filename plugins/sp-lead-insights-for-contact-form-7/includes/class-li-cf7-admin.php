<?php
/**
 * Admin UI — menu page, dashboard widget, analytics, submission log.
 *
 * @package LeadInsightsCF7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Li_CF7_Admin
 *
 * Registers the top-level "SP Lead Insights" admin menu, the WP dashboard widget,
 * and renders the three tab views: Dashboard, Analytics, Submissions.
 * Instantiated once by Li_CF7::__construct().
 */
class Li_CF7_Admin {

	/**
	 * Constructor. Registers all admin hooks.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'register_dashboard_widget' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_action( 'init', array( $this, 'register_blocked_domains_option' ) );
		add_action( 'wp_ajax_li_cf7_add_domain', array( $this, 'ajax_add_domain' ) );
		add_action( 'wp_ajax_li_cf7_delete_domain', array( $this, 'ajax_delete_domain' ) );
		add_action( 'admin_post_li_cf7_reset_onboarding', array( $this, 'handle_reset_onboarding' ) );
		// NOTE: No wp_ajax_nopriv_ variants — domain management requires manage_options capability.
		add_action( 'admin_notices', array( $this, 'review_nudge_notice' ) );
		add_action( 'admin_notices', array( $this, 'satisfaction_survey' ) );
		add_action( 'wp_ajax_li_cf7_dismiss_review', array( $this, 'ajax_dismiss_review' ) );
		add_action( 'wp_ajax_li_cf7_dismiss_survey', array( $this, 'ajax_dismiss_survey' ) );
	}

	// ----------------------------------------------------------------
	// Onboarding checklist helpers (used by render_tab_dashboard)
	// ----------------------------------------------------------------

	/**
	 * Render the onboarding checklist card.
	 * Dismissible per-user. Auto-dismissed once all items complete.
	 *
	 * @return void
	 */
	private function render_onboarding_checklist() {
		$user_id   = get_current_user_id();
		$dismissed = get_user_meta( $user_id, 'li_cf7_checklist_dismissed', true );
		if ( $dismissed ) {
			return;
		}

		$wizard_done = (bool) get_user_meta( $user_id, 'li_cf7_onboarding_complete', true );
		$tour_done   = (bool) get_user_meta( $user_id, 'li_cf7_tour_complete', true );
		$has_domain  = ! empty( get_option( 'li_cf7_blocked_domains', array() ) );

		// Auto-dismiss when all three items complete.
		if ( $wizard_done && $tour_done && $has_domain ) {
			update_user_meta( $user_id, 'li_cf7_checklist_dismissed', 1 );
			return;
		}

		$nonce    = wp_create_nonce( 'li_cf7_dismiss_checklist' );
		$ajax_url = admin_url( 'admin-ajax.php' );

		$items = array(
			array(
				'done'  => $wizard_done,
				'label' => __( 'Complete setup wizard', 'sp-lead-insights-for-contact-form-7' ),
				'url'   => admin_url( 'admin.php?page=li-cf7-onboarding' ),
			),
			array(
				'done'  => $tour_done,
				'label' => __( 'Take the guided tour', 'sp-lead-insights-for-contact-form-7' ),
				'url'   => admin_url( 'admin.php?page=lead-insights&li_cf7_tour_step=0' ),
			),
			array(
				'done'  => $has_domain,
				'label' => __( 'Block your first spam domain', 'sp-lead-insights-for-contact-form-7' ),
				'url'   => admin_url( 'admin.php?page=lead-insights&tab=settings' ),
			),
		);
		?>
		<div class="li-cf7-checklist-card" id="li-cf7-checklist">
			<div class="li-cf7-checklist-header">
				<strong><?php esc_html_e( 'Getting Started', 'sp-lead-insights-for-contact-form-7' ); ?></strong>
				<button
					type="button"
					class="li-cf7-checklist-dismiss"
					aria-label="<?php esc_attr_e( 'Dismiss getting started checklist', 'sp-lead-insights-for-contact-form-7' ); ?>"
					data-ajax-url="<?php echo esc_url( $ajax_url ); ?>"
					data-nonce="<?php echo esc_attr( $nonce ); ?>"
				>&times;</button>
			</div>
			<ul class="li-cf7-checklist-items">
				<?php foreach ( $items as $item ) : ?>
					<li class="li-cf7-checklist-item<?php echo $item['done'] ? ' is-done' : ''; ?>">
						<span class="li-cf7-check-icon" aria-hidden="true"><?php echo $item['done'] ? '&#10003;' : '&#9675;'; ?></span>
						<?php if ( ! $item['done'] ) : ?>
							<a href="<?php echo esc_url( $item['url'] ); ?>"><?php echo esc_html( $item['label'] ); ?></a>
						<?php else : ?>
							<span><?php echo esc_html( $item['label'] ); ?></span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<script>
		( function () {
			var btn = document.querySelector( '.li-cf7-checklist-dismiss' );
			if ( ! btn ) return;
			btn.addEventListener( 'click', function () {
				var card = document.getElementById( 'li-cf7-checklist' );
				if ( card ) card.style.display = 'none';
				fetch( btn.dataset.ajaxUrl, {
					method  : 'POST',
					headers : { 'Content-Type': 'application/x-www-form-urlencoded' },
					body    : 'action=li_cf7_dismiss_checklist&li_cf7_nonce=' + encodeURIComponent( btn.dataset.nonce ),
				} );
			} );
		} )();
		</script>
		<?php
	}

	/**
	 * Register top-level admin menu page.
	 * D-01: top-level item (not nested under CF7 Contact menu).
	 * D-02: single page, tab routing.
	 * D-03: capability manage_options.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_menu_page(
			__( 'SP Lead Insights', 'sp-lead-insights-for-contact-form-7' ),
			__( 'SP Lead Insights', 'sp-lead-insights-for-contact-form-7' ),
			'manage_options',
			'lead-insights',
			array( $this, 'render_page' ),
			'dashicons-chart-line',
			30
		);
	}

	/**
	 * Register WP dashboard widget.
	 * ADMIN-01: top 3 forms by conversion rate, last 7 days.
	 *
	 * @return void
	 */
	public function register_dashboard_widget() {
		wp_add_dashboard_widget(
			'li_cf7_top_forms',
			__( 'SP Lead Insights — Top Forms (7 days)', 'sp-lead-insights-for-contact-form-7' ),
			array( $this, 'render_dashboard_widget' )
		);
	}

	/**
	 * Enqueue admin CSS — scoped to plugin page only.
	 * Pitfall 4 mitigation: check $hook before enqueueing.
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_styles( $hook ) {
		if ( 'toplevel_page_lead-insights' !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'li-cf7-admin',
			LI_CF7_PLUGIN_URL . 'assets/css/li-cf7-admin.css',
			array( 'wp-admin' ),
			LI_CF7_VERSION
		);
		wp_enqueue_script(
			'li-cf7-blocklist',
			LI_CF7_PLUGIN_URL . 'assets/js/li-cf7-blocklist.js',
			array( 'jquery' ),
			LI_CF7_VERSION,
			true
		);
		wp_localize_script(
			'li-cf7-blocklist',
			'liCf7Blocklist',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'addNonce'    => wp_create_nonce( 'li_cf7_add_domain' ),
				'deleteNonce' => wp_create_nonce( 'li_cf7_delete_domain' ),
				'i18n'        => array(
					'enterDomain'   => __( 'Please enter a domain.', 'sp-lead-insights-for-contact-form-7' ),
					'invalidDomain' => __( 'Please enter a valid domain (e.g., example.com).', 'sp-lead-insights-for-contact-form-7' ),
					'addFailed'     => __( 'Could not add domain. Please try again.', 'sp-lead-insights-for-contact-form-7' ),
					'deleteFailed'  => __( 'Could not remove domain. Please try again.', 'sp-lead-insights-for-contact-form-7' ),
					'emptyState'    => __( 'No domains blocked yet. Add a domain above to block submissions from that email domain.', 'sp-lead-insights-for-contact-form-7' ),
					'deleteLabel'   => __( 'Delete', 'sp-lead-insights-for-contact-form-7' ),
				),
			)
		);
	}

	/**
	 * Register the li_cf7_blocked_domains option with a sanitize callback.
	 * Pitfall 4 mitigation: register_setting sanitize_callback ensures the
	 * option is always stored as an array of strings.
	 *
	 * @return void
	 */
	public function register_blocked_domains_option() {
		register_setting(
			'li_cf7_settings',
			'li_cf7_blocked_domains',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_domain_list' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Sanitize a domain list option value.
	 * Ensures the stored value is always a flat array of lowercase domain strings.
	 *
	 * @param  mixed $value Raw option value.
	 * @return array        Array of sanitized lowercase domain strings.
	 */
	public function sanitize_domain_list( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$clean = array();
		foreach ( $value as $domain ) {
			$domain = strtolower( trim( rtrim( sanitize_text_field( $domain ), '.' ) ) );
			if ( ! empty( $domain ) && strpos( $domain, '.' ) !== false ) {
				$clean[] = $domain;
			}
		}
		return array_values( array_unique( $clean ) );
	}

	// ----------------------------------------------------------------
	// Main page render — tab router
	// ----------------------------------------------------------------

	/**
	 * Render the main admin page. Routes to per-tab render method.
	 * D-02: three tabs — Dashboard, Analytics, Submissions.
	 * Tab param sanitized via sanitize_key() to prevent XSS (T-02-11).
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// sanitize_key strips anything that is not [a-z0-9_-].
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab routing; no state change.
		$current_tab = sanitize_key( isset( $_GET['tab'] ) ? $_GET['tab'] : 'dashboard' );
		$valid_tabs  = array( 'dashboard', 'analytics', 'submissions', 'blocked', 'settings' );
		if ( ! in_array( $current_tab, $valid_tabs, true ) ) {
			$current_tab = 'dashboard';
		}

		$tabs = array(
			'dashboard'   => __( 'Dashboard', 'sp-lead-insights-for-contact-form-7' ),
			'analytics'   => __( 'Analytics', 'sp-lead-insights-for-contact-form-7' ),
			'submissions' => __( 'Submissions', 'sp-lead-insights-for-contact-form-7' ),
			'blocked'     => __( 'Blocked', 'sp-lead-insights-for-contact-form-7' ),
			'settings'    => __( 'Settings', 'sp-lead-insights-for-contact-form-7' ),
		);
		$tour_url = add_query_arg(
			array(
				'page'             => 'lead-insights',
				'li_cf7_tour_step' => 0,
			),
			admin_url( 'admin.php' )
		);
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'SP Lead Insights', 'sp-lead-insights-for-contact-form-7' ); ?></h1>
			<a href="<?php echo esc_url( $tour_url ); ?>" class="page-title-action">
				<?php esc_html_e( 'Take a Tour', 'sp-lead-insights-for-contact-form-7' ); ?>
			</a>
			<hr class="wp-header-end">
			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'SP Lead Insights navigation', 'sp-lead-insights-for-contact-form-7' ); ?>">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<?php
					$url    = add_query_arg(
						array(
							'page' => 'lead-insights',
							'tab'  => $slug,
						),
						admin_url( 'admin.php' )
					);
					$active = ( $current_tab === $slug ) ? ' nav-tab-active' : '';
					?>
					<a href="<?php echo esc_url( $url ); ?>"
						class="nav-tab<?php echo esc_attr( $active ); ?>">
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>
			<div class="tab-content" style="padding-top:16px;">
				<?php
				switch ( $current_tab ) {
					case 'analytics':
						$this->render_tab_analytics();
						break;
					case 'submissions':
						$this->render_tab_submissions();
						break;
					case 'blocked':
						$this->render_tab_blocked();
						break;
					case 'settings':
						$this->render_tab_settings();
						break;
					default:
						$this->render_tab_dashboard();
						break;
				}
				?>
			</div>
		</div>
		<?php
	}

	// ----------------------------------------------------------------
	// Tab: Dashboard
	// ----------------------------------------------------------------

	/**
	 * Render Dashboard tab — mirrors the widget content inline.
	 *
	 * @return void
	 */
	private function render_tab_dashboard() {
		$this->render_onboarding_checklist();
		$rows = $this->get_top_forms( 3, '-7 days' );
		echo '<h2>' . esc_html__( 'Top Forms (Last 7 Days)', 'sp-lead-insights-for-contact-form-7' ) . '</h2>';
		$this->render_top_forms_list( $rows );
	}

	// ----------------------------------------------------------------
	// Dashboard Widget
	// ----------------------------------------------------------------

	/**
	 * Render dashboard widget content.
	 * ADMIN-01: top 3 forms by conversion rate, last 7 days.
	 *
	 * @return void
	 */
	public function render_dashboard_widget() {
		$rows = $this->get_top_forms( 3, '-7 days' );
		$this->render_top_forms_list( $rows );
	}

	/**
	 * Shared render for top-forms list (used in both widget and dashboard tab).
	 *
	 * @param array $rows Result from get_top_forms().
	 * @return void
	 */
	private function render_top_forms_list( $rows ) {
		if ( empty( $rows ) ) {
			?>
			<p class="li-cf7-empty">
				<strong><?php esc_html_e( 'No form activity yet', 'sp-lead-insights-for-contact-form-7' ); ?></strong><br>
				<?php esc_html_e( 'Form views and submissions will appear here once visitors start interacting with your forms.', 'sp-lead-insights-for-contact-form-7' ); ?>
			</p>
			<?php
			return;
		}
		?>
		<p style="margin:0 0 8px;color:#646970;font-size:12px;">
			<?php esc_html_e( 'Conversion rate = submissions ÷ views (last 7 days)', 'sp-lead-insights-for-contact-form-7' ); ?>
		</p>
		<?php
		echo '<ul style="margin:0;padding:0;list-style:none;">';
		foreach ( $rows as $row ) {
			$name = ! empty( $row->form_name )
				? $row->form_name
				/* translators: %d is the CF7 form post ID */
				: sprintf( __( 'Form #%d', 'sp-lead-insights-for-contact-form-7' ), absint( $row->form_id ) );
			// Truncate at 40 chars to keep the list compact.
			if ( mb_strlen( $name ) > 40 ) {
				$name = mb_substr( $name, 0, 40 ) . '&hellip;';
			}
			?>
			<li style="display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-bottom:1px solid #f0f0f1;">
				<span><?php echo esc_html( $name ); ?></span>
				<span style="text-align:right;line-height:1.2;">
					<strong style="font-size:14px;"><?php echo esc_html( $row->rate . '%' ); ?></strong><br>
					<small style="color:#646970;font-size:11px;"><?php esc_html_e( 'conv. rate', 'sp-lead-insights-for-contact-form-7' ); ?></small>
				</span>
			</li>
			<?php
		}
		echo '</ul>';
	}

	// ----------------------------------------------------------------
	// Tab: Analytics (ADMIN-02, TRACK-03)
	// ----------------------------------------------------------------

	/**
	 * Render Analytics tab — per-form stats for last 30 days.
	 * ADMIN-02: views, submissions, conversion rate. No charts (free tier).
	 * TRACK-03: conversion rate = submissions / views * 100, rounded to 1 decimal.
	 *
	 * @return void
	 */
	private function render_tab_analytics() {
		$rows = $this->get_top_forms( 0, '-30 days' ); // 0 = no limit
		?>
		<h2><?php esc_html_e( 'Analytics (Last 30 Days)', 'sp-lead-insights-for-contact-form-7' ); ?></h2>
		<table class="wp-list-table widefat fixed striped"
				aria-label="<?php esc_attr_e( 'Per-form analytics for the last 30 days', 'sp-lead-insights-for-contact-form-7' ); ?>">
			<thead>
				<tr>
					<th scope="col" class="manage-column column-title column-primary"><?php esc_html_e( 'Form Name', 'sp-lead-insights-for-contact-form-7' ); ?></th>
					<th scope="col" class="manage-column column-views"><?php esc_html_e( 'Views', 'sp-lead-insights-for-contact-form-7' ); ?></th>
					<th scope="col" class="manage-column column-submissions"><?php esc_html_e( 'Submissions', 'sp-lead-insights-for-contact-form-7' ); ?></th>
					<th scope="col" class="manage-column column-rate"><?php esc_html_e( 'Conversion Rate', 'sp-lead-insights-for-contact-form-7' ); ?></th>
				</tr>
			</thead>
			<tfoot>
				<tr>
					<th scope="col" class="manage-column column-title column-primary"><?php esc_html_e( 'Form Name', 'sp-lead-insights-for-contact-form-7' ); ?></th>
					<th scope="col" class="manage-column column-views"><?php esc_html_e( 'Views', 'sp-lead-insights-for-contact-form-7' ); ?></th>
					<th scope="col" class="manage-column column-submissions"><?php esc_html_e( 'Submissions', 'sp-lead-insights-for-contact-form-7' ); ?></th>
					<th scope="col" class="manage-column column-rate"><?php esc_html_e( 'Conversion Rate', 'sp-lead-insights-for-contact-form-7' ); ?></th>
				</tr>
			</tfoot>
			<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr>
						<td colspan="4" class="li-cf7-empty">
							<?php esc_html_e( 'No analytics data yet. Once your forms receive views or submissions, per-form stats will appear here.', 'sp-lead-insights-for-contact-form-7' ); ?>
						</td>
					</tr>
				<?php else : ?>
					<?php foreach ( $rows as $row ) : ?>
						<?php
						$name = ! empty( $row->form_name )
							? $row->form_name
							/* translators: %d is the CF7 form post ID */
							: sprintf( __( 'Form #%d', 'sp-lead-insights-for-contact-form-7' ), absint( $row->form_id ) );
						?>
						<tr>
							<td><?php echo esc_html( $name ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) $row->views ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) $row->submissions ) ); ?></td>
							<td><?php echo esc_html( $row->rate . '%' ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<?php
	}

	// ----------------------------------------------------------------
	// Tab: Submissions (ADMIN-03)
	// ----------------------------------------------------------------

	/**
	 * Render Submissions tab — paginated log, 20 rows per page.
	 * D-09: columns: Date | Form Name | Status.
	 * D-10: 20 rows per page.
	 * D-11: zero-state copy locked.
	 * D-12: no filtering in Phase 2.
	 *
	 * @return void
	 */
	private function render_tab_submissions() {
		global $wpdb;
		$table    = $wpdb->prefix . 'li_cf7_events';
		$per_page = 20;

		// absint ensures no negative offsets; max(1,...) ensures page is at least 1.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination; no state change.
		$current_page = max( 1, absint( isset( $_GET['paged'] ) ? $_GET['paged'] : 1 ) );
		$offset       = ( $current_page - 1 ) * $per_page;

		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is $wpdb->prefix-derived, not user input.
				"SELECT COUNT(*) FROM {$table} WHERE event_type = %s",
				'submission'
			)
		);

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is $wpdb->prefix-derived, not user input.
				"SELECT form_name, status, created_at FROM {$table}
				 WHERE event_type = %s
				 ORDER BY created_at DESC
				 LIMIT %d OFFSET %d",
				'submission',
				$per_page,
				$offset
			)
		);

		$total_pages = $total > 0 ? ceil( $total / $per_page ) : 1;
		$pagination  = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%' ),
				'format'    => '',
				'prev_text' => '&laquo;',
				'next_text' => '&raquo;',
				'total'     => $total_pages,
				'current'   => $current_page,
			)
		);
		?>
		<h2><?php esc_html_e( 'Submissions', 'sp-lead-insights-for-contact-form-7' ); ?></h2>
		<div class="tablenav top">
			<div class="alignleft actions"></div>
			<div class="tablenav-pages">
				<span class="displaying-num">
					<?php /* translators: %d: number of items. */ echo esc_html( sprintf( _n( '%d item', '%d items', $total, 'sp-lead-insights-for-contact-form-7' ), $total ) ); ?>
				</span>
				<?php echo wp_kses_post( $pagination ); ?>
			</div>
			<br class="clear">
		</div>
		<table class="wp-list-table widefat fixed striped"
				aria-label="<?php esc_attr_e( 'Submission log', 'sp-lead-insights-for-contact-form-7' ); ?>">
			<thead>
				<tr>
					<th scope="col" class="manage-column column-date" style="width:160px;"><?php esc_html_e( 'Date', 'sp-lead-insights-for-contact-form-7' ); ?></th>
					<th scope="col" class="manage-column column-title column-primary"><?php esc_html_e( 'Form Name', 'sp-lead-insights-for-contact-form-7' ); ?></th>
					<th scope="col" class="manage-column column-status" style="width:100px;"><?php esc_html_e( 'Status', 'sp-lead-insights-for-contact-form-7' ); ?></th>
				</tr>
			</thead>
			<tfoot>
				<tr>
					<th scope="col" class="manage-column column-date" style="width:160px;"><?php esc_html_e( 'Date', 'sp-lead-insights-for-contact-form-7' ); ?></th>
					<th scope="col" class="manage-column column-title column-primary"><?php esc_html_e( 'Form Name', 'sp-lead-insights-for-contact-form-7' ); ?></th>
					<th scope="col" class="manage-column column-status" style="width:100px;"><?php esc_html_e( 'Status', 'sp-lead-insights-for-contact-form-7' ); ?></th>
				</tr>
			</tfoot>
			<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr>
						<td colspan="3" class="li-cf7-empty">
							<?php esc_html_e( 'No submissions yet. Share your form link to start collecting leads.', 'sp-lead-insights-for-contact-form-7' ); ?>
						</td>
					</tr>
				<?php else : ?>
					<?php foreach ( $rows as $row ) : ?>
						<?php
						$form_name = ! empty( $row->form_name )
							? $row->form_name
							: __( 'Unknown Form', 'sp-lead-insights-for-contact-form-7' );
						// wp_date() is WP 5.3+ timezone-aware; correct for front-end display.
						// Append ' +0000' so strtotime() parses the UTC value correctly on
						// servers where PHP date.timezone is not UTC (WR-01).
						$date = wp_date( 'Y-m-d H:i', strtotime( $row->created_at . ' +0000' ) );
						?>
						<tr>
							<td><?php echo esc_html( $date ); ?></td>
							<td><?php echo esc_html( $form_name ); ?></td>
							<td><?php $this->render_badge( $row->status ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<div class="tablenav bottom">
			<div class="tablenav-pages">
				<span class="displaying-num">
					<?php /* translators: %d: number of items. */ echo esc_html( sprintf( _n( '%d item', '%d items', $total, 'sp-lead-insights-for-contact-form-7' ), $total ) ); ?>
				</span>
				<?php echo wp_kses_post( $pagination ); ?>
			</div>
			<br class="clear">
		</div>
		<?php
	}

	// ----------------------------------------------------------------
	// Shared helpers
	// ----------------------------------------------------------------

	/**
	 * Query conversion rate data from li_cf7_events.
	 * Used by both the dashboard widget and the analytics tab.
	 *
	 * @param  int    $limit  Max rows to return (0 = no limit).
	 * @param  string $since  strtotime-compatible offset, e.g. '-7 days', '-30 days'.
	 * @return array          Array of objects: form_id, form_name, views, submissions, rate.
	 */
	private function get_top_forms( $limit, $since ) {
		global $wpdb;
		$table = $wpdb->prefix . 'li_cf7_events';
		// UTC — matches current_time('mysql',true) stored by tracker.
		$since_dt = gmdate( 'Y-m-d H:i:s', strtotime( $since ) );

		$limit_sql = $limit > 0 ? $wpdb->prepare( ' LIMIT %d', absint( $limit ) ) : '';

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $limit_sql is prepare()'d above; $table is $wpdb->prefix-derived, not user input.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
				    form_id,
				    MAX(form_name) AS form_name,
				    SUM(CASE WHEN event_type = 'view' THEN 1 ELSE 0 END) AS views,
				    SUM(CASE WHEN event_type = 'submission'
				              AND status = 'mail_sent' THEN 1 ELSE 0 END) AS submissions
				 FROM {$table}
				 WHERE created_at >= %s
				 GROUP BY form_id
				 ORDER BY submissions DESC",
				$since_dt
			) . $limit_sql
		);
		// phpcs:enable

		if ( ! is_array( $rows ) ) {
			return array();
		}

		foreach ( $rows as &$row ) {
			// TRACK-03: division guard — forms with no views get 0.0% rate.
			$row->rate = $row->views > 0
				? round( ( $row->submissions / $row->views ) * 100, 1 )
				: 0.0;
		}
		unset( $row );

		return $rows;
	}

	/**
	 * Echo a status badge pill.
	 * D-08: Sent (green), Failed (red), Spam (orange).
	 * Accessible: aria-label carries the full status word for screen readers (T-02-13, WCAG).
	 *
	 * @param string $status  CF7 status string: mail_sent, mail_failed, spam.
	 * @return void
	 */
	private function render_badge( $status ) {
		$map   = array(
			'mail_sent'        => array(
				'label' => __( 'Sent', 'sp-lead-insights-for-contact-form-7' ),
				'mod'   => 'sent',
			),
			'mail_failed'      => array(
				'label' => __( 'Failed', 'sp-lead-insights-for-contact-form-7' ),
				'mod'   => 'failed',
			),
			'spam'             => array(
				'label' => __( 'Spam', 'sp-lead-insights-for-contact-form-7' ),
				'mod'   => 'spam',
			),
			'domain_blocklist' => array(
				'label' => __( 'Blocklist', 'sp-lead-insights-for-contact-form-7' ),
				'mod'   => 'blocklist',
			),
			'honeypot'         => array(
				'label' => __( 'Honeypot', 'sp-lead-insights-for-contact-form-7' ),
				'mod'   => 'honeypot',
			),
		);
		$entry = isset( $map[ $status ] ) ? $map[ $status ] : array(
			'label' => esc_html( $status ),
			'mod'   => 'failed',
		);
		printf(
			'<span class="li-cf7-badge li-cf7-badge--%s" aria-label="%s">%s</span>',
			esc_attr( $entry['mod'] ),
			/* translators: %s is the submission status label e.g. Sent, Failed, Spam */
			esc_attr( sprintf( __( 'Status: %s', 'sp-lead-insights-for-contact-form-7' ), $entry['label'] ) ),
			esc_html( $entry['label'] )
		);
	}

	// ----------------------------------------------------------------
	// Tab: Blocked (Phase 3)
	// ----------------------------------------------------------------

	/**
	 * Render Blocked tab — paginated block log.
	 * D-12: columns: Date | Form Name | Reason.
	 * D-13: 20 rows per page.
	 * D-15: zero-state copy locked.
	 * GDPR: no email domain column; email_domain stored in DB but not displayed.
	 *
	 * @return void
	 */
	private function render_tab_blocked() {
		global $wpdb;
		$table    = $wpdb->prefix . 'li_cf7_blocked';
		$per_page = 20;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination.
		$current_page = max( 1, absint( isset( $_GET['paged'] ) ? $_GET['paged'] : 1 ) );
		$offset       = ( $current_page - 1 ) * $per_page;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.NoCaching -- $table is $wpdb->prefix-derived, not user input; no cache needed for admin list view.
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is $wpdb->prefix-derived, not user input.
				"SELECT form_name, block_reason, created_at FROM {$table}
				 ORDER BY created_at DESC
				 LIMIT %d OFFSET %d",
				$per_page,
				$offset
			)
		);

		$total_pages = $total > 0 ? ceil( $total / $per_page ) : 1;
		$pagination  = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%' ),
				'format'    => '',
				'prev_text' => '&laquo;',
				'next_text' => '&raquo;',
				'total'     => $total_pages,
				'current'   => $current_page,
			)
		);
		?>
		<h2><?php esc_html_e( 'Blocked Attempts', 'sp-lead-insights-for-contact-form-7' ); ?></h2>
		<div class="tablenav top">
			<div class="alignleft actions"></div>
			<div class="tablenav-pages">
				<span class="displaying-num">
					<?php /* translators: %d: number of items. */ echo esc_html( sprintf( _n( '%d item', '%d items', $total, 'sp-lead-insights-for-contact-form-7' ), $total ) ); ?>
				</span>
				<?php echo wp_kses_post( $pagination ); ?>
			</div>
			<br class="clear">
		</div>
		<table class="wp-list-table widefat fixed striped"
				aria-label="<?php esc_attr_e( 'Block log', 'sp-lead-insights-for-contact-form-7' ); ?>">
			<thead>
				<tr>
					<th scope="col" class="manage-column column-date" style="width:160px;"><?php esc_html_e( 'Date', 'sp-lead-insights-for-contact-form-7' ); ?></th>
					<th scope="col" class="manage-column column-title column-primary"><?php esc_html_e( 'Form Name', 'sp-lead-insights-for-contact-form-7' ); ?></th>
					<th scope="col" class="manage-column column-reason" style="width:120px;"><?php esc_html_e( 'Reason', 'sp-lead-insights-for-contact-form-7' ); ?></th>
				</tr>
			</thead>
			<tfoot>
				<tr>
					<th scope="col" class="manage-column column-date" style="width:160px;"><?php esc_html_e( 'Date', 'sp-lead-insights-for-contact-form-7' ); ?></th>
					<th scope="col" class="manage-column column-title column-primary"><?php esc_html_e( 'Form Name', 'sp-lead-insights-for-contact-form-7' ); ?></th>
					<th scope="col" class="manage-column column-reason" style="width:120px;"><?php esc_html_e( 'Reason', 'sp-lead-insights-for-contact-form-7' ); ?></th>
				</tr>
			</tfoot>
			<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr>
						<td colspan="3" class="li-cf7-empty">
							<?php esc_html_e( 'No blocked attempts yet.', 'sp-lead-insights-for-contact-form-7' ); ?>
						</td>
					</tr>
				<?php else : ?>
					<?php foreach ( $rows as $row ) : ?>
						<?php
						$form_name = ! empty( $row->form_name )
							? $row->form_name
							: __( 'Unknown Form', 'sp-lead-insights-for-contact-form-7' );
						// WR-01: append ' +0000' so strtotime parses UTC correctly on non-UTC servers.
						$date = wp_date( 'Y-m-d H:i', strtotime( $row->created_at . ' +0000' ) );
						?>
						<tr>
							<td><?php echo esc_html( $date ); ?></td>
							<td><?php echo esc_html( $form_name ); ?></td>
							<td><?php $this->render_badge( $row->block_reason ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<div class="tablenav bottom">
			<div class="tablenav-pages">
				<span class="displaying-num">
					<?php /* translators: %d: number of items. */ echo esc_html( sprintf( _n( '%d item', '%d items', $total, 'sp-lead-insights-for-contact-form-7' ), $total ) ); ?>
				</span>
				<?php echo wp_kses_post( $pagination ); ?>
			</div>
			<br class="clear">
		</div>
		<?php
	}

	// ----------------------------------------------------------------
	// AJAX handlers — blocklist management (SPAM-01)
	// ----------------------------------------------------------------

	/**
	 * AJAX handler: add a domain to the blocklist.
	 * Security: nonce check first, capability check second (canonical order).
	 * D-03: AJAX, no page reload. D-05: normalize input.
	 *
	 * @return void  Calls wp_send_json_success/error and exits.
	 */
	public function ajax_add_domain() {
		// 1. Nonce — lightweight check before DB/option reads.
		if ( ! isset( $_POST['li_cf7_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['li_cf7_nonce'] ) ), 'li_cf7_add_domain' )
		) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Please refresh the page and try again.', 'sp-lead-insights-for-contact-form-7' ) ), 403 );
			return; // Explicit guard — do not rely on wp_send_json_error() to exit.
		}

		// 2. Capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'sp-lead-insights-for-contact-form-7' ) ), 403 );
			return;
		}

		// 3. Normalize input. D-05: lowercase, trim, trailing-dot strip, dot-presence check.
		$raw    = isset( $_POST['li_cf7_domain'] ) ? sanitize_text_field( wp_unslash( $_POST['li_cf7_domain'] ) ) : '';
		$domain = strtolower( trim( rtrim( $raw, '.' ) ) );

		if ( empty( $domain ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a domain.', 'sp-lead-insights-for-contact-form-7' ) ) );
			return;
		}

		if ( strpos( $domain, '.' ) === false ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid domain (e.g., example.com).', 'sp-lead-insights-for-contact-form-7' ) ) );
			return;
		}

		// 4. Load list, check duplicate, save.
		$domains = get_option( 'li_cf7_blocked_domains', array() );
		if ( ! is_array( $domains ) ) {
			$domains = array();
		}

		if ( in_array( $domain, $domains, true ) ) {
			wp_send_json_error( array( 'message' => __( 'This domain is already in your blocklist.', 'sp-lead-insights-for-contact-form-7' ) ) );
			return;
		}

		$domains[] = $domain;
		update_option( 'li_cf7_blocked_domains', $domains, false ); // false = non-autoload (Pitfall 4 note).

		wp_send_json_success( array( 'message' => __( 'Domain added.', 'sp-lead-insights-for-contact-form-7' ) ) );
	}

	/**
	 * AJAX handler: delete a domain from the blocklist.
	 * Security: nonce check first, capability check second.
	 *
	 * @return void  Calls wp_send_json_success/error and exits.
	 */
	public function ajax_delete_domain() {
		// 1. Nonce — action string is 'li_cf7_delete_domain', NOT 'li_cf7_add_domain' (Pitfall 6).
		if ( ! isset( $_POST['li_cf7_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['li_cf7_nonce'] ) ), 'li_cf7_delete_domain' )
		) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Please refresh the page and try again.', 'sp-lead-insights-for-contact-form-7' ) ), 403 );
			return; // Explicit guard — do not rely on wp_send_json_error() to exit.
		}

		// 2. Capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'sp-lead-insights-for-contact-form-7' ) ), 403 );
			return;
		}

		// 3. Normalize input — strip trailing dot to match stored form.
		$raw    = isset( $_POST['li_cf7_domain'] ) ? sanitize_text_field( wp_unslash( $_POST['li_cf7_domain'] ) ) : '';
		$domain = strtolower( trim( rtrim( $raw, '.' ) ) );

		if ( empty( $domain ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a domain.', 'sp-lead-insights-for-contact-form-7' ) ) );
			return;
		}

		// 4. Load list, find and remove domain.
		$domains = get_option( 'li_cf7_blocked_domains', array() );
		if ( ! is_array( $domains ) ) {
			$domains = array();
		}

		if ( ! in_array( $domain, $domains, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Domain not found in blocklist.', 'sp-lead-insights-for-contact-form-7' ) ) );
			return;
		}

		$domains = array_values(
			array_filter(
				$domains,
				function ( $d ) use ( $domain ) {
					return $d !== $domain;
				}
			)
		);
		update_option( 'li_cf7_blocked_domains', $domains, false );

		wp_send_json_success( array( 'message' => __( 'Domain removed.', 'sp-lead-insights-for-contact-form-7' ) ) );
	}

	// ----------------------------------------------------------------
	// Tab: Settings — domain blocklist manager (Phase 3)
	// ----------------------------------------------------------------

	/**
	 * Render Settings tab — email domain blocklist manager.
	 * D-02: table UI with per-row Delete and Add Domain input at the top.
	 * D-03: Add/Delete use AJAX — PHP renders nonce fields; JS handles requests (Plan 03).
	 * D-04: li_cf7_blocked_domains option as serialized array.
	 * D-05: domains stored normalized (lowercase, no whitespace).
	 *
	 * @return void
	 */
	private function render_tab_settings() {
		$domains = get_option( 'li_cf7_blocked_domains', array() );
		if ( ! is_array( $domains ) ) {
			$domains = array(); // Defensive: corrupt option guard.
		}
		?>
		<p class="description">
			<?php
			printf(
				wp_kses(
					/* translators: %s: plugin quick-start guide URL */
					__( 'New here? <a href="%s" target="_blank" rel="noopener noreferrer">Read the Quick Start Guide →</a>', 'sp-lead-insights-for-contact-form-7' ),
					array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) )
				),
				'https://wordpress.org/plugins/sp-lead-insights-for-contact-form-7/'
			);
			?>
		</p>
		<h2><?php esc_html_e( 'Email Domain Blocklist', 'sp-lead-insights-for-contact-form-7' ); ?></h2>
		<p><?php esc_html_e( 'Submissions from any email address at a blocked domain will be rejected with a validation error. Add one domain per entry.', 'sp-lead-insights-for-contact-form-7' ); ?></p>

		<form method="post" id="li-cf7-add-domain-form">
			<input type="text"
					id="li-cf7-domain-input"
					name="li_cf7_domain"
					placeholder="example.com"
					class="regular-text"
					autocomplete="off"
					aria-label="<?php esc_attr_e( 'Domain to block', 'sp-lead-insights-for-contact-form-7' ); ?>" />
			<button type="submit"
					id="li-cf7-add-domain-btn"
					class="button button-primary">
				<?php esc_html_e( 'Add Domain', 'sp-lead-insights-for-contact-form-7' ); ?>
			</button>
			<?php wp_nonce_field( 'li_cf7_add_domain', 'li_cf7_nonce' ); ?>
		</form>
		<div id="li-cf7-domain-feedback"
			role="alert"
			aria-live="polite"
			style="margin-top:8px;"></div>

		<table class="wp-list-table widefat fixed striped"
				id="li-cf7-domains-table"
				style="margin-top:16px;"
				aria-label="<?php esc_attr_e( 'Blocked domain list', 'sp-lead-insights-for-contact-form-7' ); ?>">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Blocked Domain', 'sp-lead-insights-for-contact-form-7' ); ?></th>
					<th scope="col" style="width:80px;"><?php esc_html_e( 'Actions', 'sp-lead-insights-for-contact-form-7' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $domains ) ) : ?>
					<tr>
						<td colspan="2" class="li-cf7-empty">
							<?php esc_html_e( 'No domains blocked yet. Add a domain above to block submissions from that email domain.', 'sp-lead-insights-for-contact-form-7' ); ?>
						</td>
					</tr>
				<?php else : ?>
					<?php foreach ( $domains as $domain ) : ?>
						<tr>
							<td><?php echo esc_html( $domain ); ?></td>
							<td>
								<button type="button"
										class="button-link button-link-delete li-cf7-delete-domain"
										data-domain="<?php echo esc_attr( $domain ); ?>"
										aria-label="<?php /* translators: %s: email domain name. */ echo esc_attr( sprintf( __( 'Delete %s', 'sp-lead-insights-for-contact-form-7' ), $domain ) ); ?>">
									<?php esc_html_e( 'Delete', 'sp-lead-insights-for-contact-form-7' ); ?>
								</button>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<hr style="margin:32px 0 24px;">
		<h2><?php esc_html_e( 'Onboarding', 'sp-lead-insights-for-contact-form-7' ); ?></h2>
		<p><?php esc_html_e( 'Reset the setup wizard and guided tour so they run again on next page load.', 'sp-lead-insights-for-contact-form-7' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="li_cf7_reset_onboarding">
			<?php wp_nonce_field( 'li_cf7_reset_onboarding' ); ?>
			<button type="submit" class="button">
				<?php esc_html_e( 'Reset Onboarding &amp; Tour', 'sp-lead-insights-for-contact-form-7' ); ?>
			</button>
		</form>
		<?php
	}

	// ----------------------------------------------------------------
	// Reset onboarding state
	// ----------------------------------------------------------------

	/**
	 * Handle admin-post reset: clears onboarding/tour user meta, redirects to wizard.
	 *
	 * @return void
	 */
	public function handle_reset_onboarding() {
		if ( ! isset( $_POST['_wpnonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'li_cf7_reset_onboarding' )
		) {
			wp_die( esc_html__( 'Security check failed.', 'sp-lead-insights-for-contact-form-7' ), 403 );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'sp-lead-insights-for-contact-form-7' ), 403 );
		}

		$user_id = get_current_user_id();
		delete_user_meta( $user_id, 'li_cf7_onboarding_complete' );
		delete_user_meta( $user_id, 'li_cf7_tour_complete' );
		delete_user_meta( $user_id, 'li_cf7_onboarding_skipped' );
		delete_user_meta( $user_id, 'li_cf7_checklist_dismissed' );

		wp_safe_redirect( admin_url( 'admin.php?page=li-cf7-onboarding' ) );
		exit;
	}

	// ----------------------------------------------------------------
	// Review nudge notice
	// ----------------------------------------------------------------

	/**
	 * Show a review request notice 7 days after activation.
	 * Hidden when the satisfaction survey is active (14+ days, survey not done).
	 * Dismissed permanently via AJAX → sets sp_lead_insights_review_dismissed option.
	 *
	 * @return void
	 */
	public function review_nudge_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( get_option( 'sp_lead_insights_review_dismissed' ) ) {
			return;
		}
		$activated_at = (int) get_option( 'sp_lead_insights_activated_at' );
		if ( ! $activated_at ) {
			return;
		}
		$days_since = ( time() - $activated_at ) / DAY_IN_SECONDS;
		if ( $days_since < 7 ) {
			return;
		}
		// Defer to survey when both would show at the same time.
		if ( $days_since >= 14 && ! get_option( 'sp_lead_insights_survey_done' ) ) {
			return;
		}
		$nonce    = wp_create_nonce( 'li_cf7_dismiss_review' );
		$ajax_url = admin_url( 'admin-ajax.php' );
		?>
		<div class="notice notice-info is-dismissible li-cf7-review-notice"
			data-nonce="<?php echo esc_attr( $nonce ); ?>"
			data-ajax="<?php echo esc_attr( $ajax_url ); ?>">
			<p>
				<?php esc_html_e( "You've been using SP Lead Insights for 7 days — enjoying it? A quick review helps others find it.", 'sp-lead-insights-for-contact-form-7' ); ?>
			</p>
			<p>
				<a href="https://wordpress.org/support/plugin/sp-lead-insights-for-contact-form-7/reviews/#new-post"
					target="_blank"
					rel="noopener noreferrer"
					class="li-cf7-review-link">
					<?php esc_html_e( 'Leave a review ★', 'sp-lead-insights-for-contact-form-7' ); ?>
				</a>
				&nbsp;&nbsp;
				<a href="#" class="li-cf7-not-now">
					<?php esc_html_e( 'Not now', 'sp-lead-insights-for-contact-form-7' ); ?>
				</a>
			</p>
		</div>
		<script>
		( function () {
			var notice = document.querySelector( '.li-cf7-review-notice' );
			if ( ! notice ) { return; }
			var nonce   = notice.dataset.nonce;
			var ajaxUrl = notice.dataset.ajax;

			function dismiss() {
				fetch( ajaxUrl, {
					method: 'POST',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					body: 'action=li_cf7_dismiss_review&li_cf7_nonce=' + encodeURIComponent( nonce ),
				} );
				notice.style.display = 'none';
			}

			var notNow = notice.querySelector( '.li-cf7-not-now' );
			if ( notNow ) {
				notNow.addEventListener( 'click', function ( e ) {
					e.preventDefault();
					dismiss();
				} );
			}

			var reviewLink = notice.querySelector( '.li-cf7-review-link' );
			if ( reviewLink ) {
				reviewLink.addEventListener( 'click', function () {
					dismiss();
				} );
			}

			notice.addEventListener( 'click', function ( e ) {
				if ( e.target.classList.contains( 'notice-dismiss' ) ) {
					dismiss();
				}
			} );
		} )();
		</script>
		<?php
	}

	/**
	 * AJAX: dismiss the review nudge permanently.
	 *
	 * @return void
	 */
	public function ajax_dismiss_review() {
		if ( ! isset( $_POST['li_cf7_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['li_cf7_nonce'] ) ), 'li_cf7_dismiss_review' )
		) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sp-lead-insights-for-contact-form-7' ) ), 403 );
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'sp-lead-insights-for-contact-form-7' ) ), 403 );
			return;
		}
		update_option( 'sp_lead_insights_review_dismissed', true );
		wp_send_json_success();
	}

	// ----------------------------------------------------------------
	// Satisfaction survey
	// ----------------------------------------------------------------

	/**
	 * Show a satisfaction survey 14 days after activation, only when the review nudge
	 * has not yet been dismissed (targets undecided users).
	 * Dismissed via AJAX → sets sp_lead_insights_survey_done option.
	 *
	 * @return void
	 */
	public function satisfaction_survey() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( get_option( 'sp_lead_insights_survey_done' ) ) {
			return;
		}
		if ( get_option( 'sp_lead_insights_review_dismissed' ) ) {
			return;
		}
		$activated_at = (int) get_option( 'sp_lead_insights_activated_at' );
		if ( ! $activated_at ) {
			return;
		}
		if ( ( time() - $activated_at ) / DAY_IN_SECONDS < 14 ) {
			return;
		}
		$nonce        = wp_create_nonce( 'li_cf7_dismiss_survey' );
		$ajax_url     = admin_url( 'admin-ajax.php' );
		$support_url  = 'https://wordpress.org/support/plugin/sp-lead-insights-for-contact-form-7/';
		?>
		<div class="notice notice-info li-cf7-survey-notice"
			id="li-cf7-survey"
			data-nonce="<?php echo esc_attr( $nonce ); ?>"
			data-ajax="<?php echo esc_attr( $ajax_url ); ?>"
			data-support-url="<?php echo esc_attr( $support_url ); ?>"
			data-support-label="<?php echo esc_attr( __( 'Get help on the support forum →', 'sp-lead-insights-for-contact-form-7' ) ); ?>"
			data-issue-msg="<?php echo esc_attr( __( "We're sorry.", 'sp-lead-insights-for-contact-form-7' ) ); ?>">
			<p>
				<strong><?php esc_html_e( 'How is SP Lead Insights working for you?', 'sp-lead-insights-for-contact-form-7' ); ?></strong>
			</p>
			<p id="li-cf7-survey-btns">
				<button type="button" class="button li-cf7-survey-btn" data-action="great">
					<?php esc_html_e( "It's great! 😊", 'sp-lead-insights-for-contact-form-7' ); ?>
				</button>
				&nbsp;
				<button type="button" class="button li-cf7-survey-btn" data-action="issue">
					<?php esc_html_e( 'I have an issue 🔧', 'sp-lead-insights-for-contact-form-7' ); ?>
				</button>
			</p>
			<div id="li-cf7-survey-msg" style="display:none;margin-top:4px;"></div>
		</div>
		<script>
		( function () {
			var survey = document.getElementById( 'li-cf7-survey' );
			if ( ! survey ) { return; }
			var nonce        = survey.dataset.nonce;
			var ajaxUrl      = survey.dataset.ajax;
			var supportUrl   = survey.dataset.supportUrl;
			var supportLabel = survey.dataset.supportLabel;
			var issueMsg     = survey.dataset.issueMsg;
			var btns         = survey.querySelectorAll( '.li-cf7-survey-btn' );

			btns.forEach( function ( btn ) {
				btn.addEventListener( 'click', function () {
					var actionType = btn.dataset.action;
					btns.forEach( function ( b ) { b.disabled = true; } );
					fetch( ajaxUrl, {
						method: 'POST',
						headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
						body: 'action=li_cf7_dismiss_survey&action_type=' + encodeURIComponent( actionType ) + '&li_cf7_nonce=' + encodeURIComponent( nonce ),
					} ).then( function ( r ) {
						return r.json();
					} ).then( function ( data ) {
						if ( ! data.success ) { return; }
						if ( data.data && data.data.action === 'great' ) {
							window.location.reload();
						} else {
							document.getElementById( 'li-cf7-survey-btns' ).style.display = 'none';
							var msg  = document.getElementById( 'li-cf7-survey-msg' );
							var link = document.createElement( 'a' );
							link.href   = supportUrl;
							link.target = '_blank';
							link.rel    = 'noopener noreferrer';
							link.textContent = supportLabel;
							msg.textContent  = issueMsg + ' ';
							msg.appendChild( link );
							msg.style.display = 'block';
						}
					} );
				} );
			} );
		} )();
		</script>
		<?php
	}

	/**
	 * AJAX: dismiss the satisfaction survey permanently.
	 *
	 * @return void
	 */
	public function ajax_dismiss_survey() {
		if ( ! isset( $_POST['li_cf7_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['li_cf7_nonce'] ) ), 'li_cf7_dismiss_survey' )
		) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sp-lead-insights-for-contact-form-7' ) ), 403 );
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'sp-lead-insights-for-contact-form-7' ) ), 403 );
			return;
		}
		update_option( 'sp_lead_insights_survey_done', true );
		$action_type = isset( $_POST['action_type'] ) ? sanitize_key( $_POST['action_type'] ) : '';
		wp_send_json_success( array( 'action' => $action_type ) );
	}
}
