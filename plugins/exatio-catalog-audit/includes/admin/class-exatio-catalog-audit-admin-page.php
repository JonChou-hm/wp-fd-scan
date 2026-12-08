<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders and wires Free scan dashboard in WP Admin.
 */
class Exatio_Catalog_Audit_Admin_Page {

	/**
	 * Menu/page slug.
	 */
	const PAGE_SLUG = 'exatio-catalog-audit';

	/**
	 * Scanner service.
	 *
	 * @var Exatio_Catalog_Audit_Scanner
	 */
	private $scanner;

	/**
	 * Feature flags.
	 *
	 * @var Exatio_Catalog_Audit_Feature_Flags
	 */
	private $features;

	/**
	 * Config service.
	 *
	 * @var Exatio_Catalog_Audit_Config
	 */
	private $config;

	/**
	 * Settings service.
	 *
	 * @var Exatio_Catalog_Audit_Settings
	 */
	private $settings;

	/**
	 * Run repository.
	 *
	 * @var Exatio_Catalog_Audit_Run_Repository
	 */
	private $runs;

	/**
	 * Issue repository.
	 *
	 * @var Exatio_Catalog_Audit_Issue_Repository
	 */
	private $issues;

	/**
	 * Constructor.
	 *
	 * @param Exatio_Catalog_Audit_Scanner            $scanner  Scanner service.
	 * @param Exatio_Catalog_Audit_Feature_Flags      $features Feature flags.
	 * @param Exatio_Catalog_Audit_Settings           $settings Settings service.
	 * @param Exatio_Catalog_Audit_Run_Repository     $runs     Run repository.
	 * @param Exatio_Catalog_Audit_Issue_Repository   $issues   Issue repository.
	 */
	public function __construct( Exatio_Catalog_Audit_Scanner $scanner, Exatio_Catalog_Audit_Feature_Flags $features, Exatio_Catalog_Audit_Settings $settings, Exatio_Catalog_Audit_Run_Repository $runs, Exatio_Catalog_Audit_Issue_Repository $issues ) {
		$this->scanner  = $scanner;
		$this->features = $features;
		$this->config   = new Exatio_Catalog_Audit_Config();
		$this->settings = $settings;
		$this->runs     = $runs;
		$this->issues   = $issues;
	}

	/**
	 * Registers menu and assets hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_exatio_catalog_audit_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_bar_menu', array( $this, 'register_admin_bar_badge' ), 80 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_bar_styles' ) );
	}

	/**
	 * Registers admin page.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_submenu_page(
			$this->config->get_admin_parent_slug(),
			__( 'Exatio Catalog Audit', 'exatio-catalog-audit' ),
			__( 'Catalog Audit', 'exatio-catalog-audit' ),
			$this->config->get_manage_capability(),
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueues page assets.
	 *
	 * @param string $hook_suffix Current admin hook suffix.
	 *
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( false === strpos( (string) $hook_suffix, self::PAGE_SLUG ) ) {
			return;
		}

		wp_enqueue_style(
			'exatio-catalog-audit-admin',
			EXATIO_CATALOG_AUDIT_URL . 'assets/css/admin-scan.css',
			array(),
			EXATIO_CATALOG_AUDIT_VERSION
		);

		$current_tab = $this->get_current_tab();
		if ( 'scan' !== $current_tab && ! $this->is_extension_tab( $current_tab ) ) {
			return;
		}

		$payload = $this->scanner->get_initial_payload();

		wp_enqueue_script(
			'exatio-catalog-audit-admin',
			EXATIO_CATALOG_AUDIT_URL . 'assets/js/admin-scan.js',
			array(),
			EXATIO_CATALOG_AUDIT_VERSION,
			true
		);

		$localize_data = array(
			'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
			'nonce'      => wp_create_nonce( 'exatio_catalog_audit_scan_nonce' ),
			'currentTab' => $current_tab,
			'initial'    => $payload,
			'strings'    => array(
				'starting'        => __( 'Starting scan...', 'exatio-catalog-audit' ),
				'polling'         => __( 'Updating scan progress...', 'exatio-catalog-audit' ),
				'canceling'       => __( 'Canceling scan...', 'exatio-catalog-audit' ),
				'unknownError'    => __( 'Unknown error.', 'exatio-catalog-audit' ),
				'loadingRun'      => __( 'Loading selected scan run...', 'exatio-catalog-audit' ),
				'statusQueued'    => __( 'Queued', 'exatio-catalog-audit' ),
				'statusRunning'   => __( 'Running', 'exatio-catalog-audit' ),
				'statusCompleted' => __( 'Completed', 'exatio-catalog-audit' ),
				'statusFailed'    => __( 'Failed', 'exatio-catalog-audit' ),
				'statusCanceled'  => __( 'Canceled', 'exatio-catalog-audit' ),
				'noRunData'       => __( 'No scan data yet.', 'exatio-catalog-audit' ),
			),
		);

		$localize_data = apply_filters( 'exatio_catalog_audit_admin_localize_data', $localize_data, $current_tab, $payload );
		if ( ! is_array( $localize_data ) ) {
			$localize_data = array();
		}

		wp_localize_script( 'exatio-catalog-audit-admin', 'ExatioCatalogAuditData', $localize_data );

		do_action( 'exatio_catalog_audit_admin_enqueue_assets', $current_tab, $payload );
	}

	/**
	 * Returns whether tab is registered by an extension.
	 *
	 * @param string $tab Tab slug.
	 *
	 * @return bool
	 */
	private function is_extension_tab( $tab ) {
		$tab   = sanitize_key( (string) $tab );
		$extra = apply_filters( 'exatio_catalog_audit_admin_extra_tabs', array() );

		if ( ! is_array( $extra ) ) {
			return false;
		}

		return array_key_exists( $tab, $extra );
	}

	/**
	 * Adds Catalog Audit reminder badge to admin top bar.
	 *
	 * @param WP_Admin_Bar $admin_bar Admin bar object.
	 *
	 * @return void
	 */
	public function register_admin_bar_badge( $admin_bar ) {
		if ( ! $this->should_render_admin_bar_badge() ) {
			return;
		}

		if ( ! is_object( $admin_bar ) || ! method_exists( $admin_bar, 'add_node' ) ) {
			return;
		}

		$badge_payload = $this->get_admin_bar_badge_payload();
		$issues_found  = isset( $badge_payload['issues_found'] ) ? absint( $badge_payload['issues_found'] ) : 0;
		$summary_text  = $this->format_admin_bar_summary_text( $badge_payload );
		$node_parent   = false;

		if ( method_exists( $admin_bar, 'get_node' ) && $admin_bar->get_node( 'woocommerce' ) ) {
			$node_parent = 'woocommerce';
		}

		$node_args = array(
			'id'    => 'exatio-catalog-audit',
			'href'  => esc_url( $this->get_admin_page_url() ),
			'title' => sprintf(
				'<span class="ab-icon dashicons dashicons-analytics"></span><span class="ab-label exatio-ca-adminbar-title">%1$s</span><span id="exatio-ca-adminbar-count" class="ab-label exatio-ca-adminbar-count %2$s">%3$d</span>',
				esc_html__( 'Catalog Audit', 'exatio-catalog-audit' ),
				esc_attr( $issues_found > 0 ? 'is-alert' : 'is-clean' ),
				$issues_found
			),
			'meta'  => array(
				'class' => 'exatio-ca-adminbar-node',
				'title' => esc_attr( $summary_text ),
			),
		);

		if ( false !== $node_parent ) {
			$node_args['parent'] = $node_parent;
		}

		$admin_bar->add_node( $node_args );

		$admin_bar->add_node(
			array(
				'id'     => 'exatio-catalog-audit-summary',
				'parent' => 'exatio-catalog-audit',
				'href'   => esc_url( $this->get_admin_page_url() ),
				'title'  => '<span id="exatio-ca-adminbar-text">' . esc_html( $summary_text ) . '</span>',
			)
		);

		$admin_bar->add_node(
			array(
				'id'     => 'exatio-catalog-audit-open',
				'parent' => 'exatio-catalog-audit',
				'href'   => esc_url( $this->get_admin_page_url() ),
				'title'  => esc_html__( 'Open Catalog Audit', 'exatio-catalog-audit' ),
			)
		);
	}

	/**
	 * Enqueues admin bar badge styles via wp_add_inline_style.
	 *
	 * @return void
	 */
	public function enqueue_admin_bar_styles() {
		if ( ! $this->should_render_admin_bar_badge() ) {
			return;
		}

		$css = '
			#wpadminbar #wp-admin-bar-exatio-catalog-audit .ab-icon {
				top: 3px;
				font: normal 18px/1 dashicons;
			}
			#wpadminbar #wp-admin-bar-exatio-catalog-audit .exatio-ca-adminbar-count {
				display: inline-flex;
				align-items: center;
				justify-content: center;
				margin-left: 5px;
				min-width: 16px;
				height: 16px;
				padding: 0 5px;
				border-radius: 999px;
				background: #d63638;
				color: #fff;
				font-size: 10px;
				font-weight: 600;
				line-height: 16px !important;
				vertical-align: middle;
			}
			#wpadminbar #wp-admin-bar-exatio-catalog-audit .exatio-ca-adminbar-count.is-clean {
				background: #1d8f44;
			}
			#wpadminbar #wp-admin-bar-exatio-catalog-audit-summary .ab-item {
				width: 260px;
				white-space: normal;
				line-height: 1.35;
				padding-top: 8px;
				padding-bottom: 8px;
			}
		';

		wp_register_style( 'exatio-catalog-audit-adminbar', false, array(), EXATIO_CATALOG_AUDIT_VERSION );
		wp_enqueue_style( 'exatio-catalog-audit-adminbar' );
		wp_add_inline_style( 'exatio-catalog-audit-adminbar', $css );
	}

	/**
	 * Returns whether reminder badge should render for current request.
	 *
	 * @return bool
	 */
	private function should_render_admin_bar_badge() {
		if ( ! $this->settings->is_admin_bar_badge_enabled() ) {
			return false;
		}

		$enabled = (bool) apply_filters( 'exatio_catalog_audit_admin_bar_badge_enabled', true );
		if ( ! $enabled ) {
			return false;
		}

		if ( ! is_admin() || wp_doing_ajax() ) {
			return false;
		}

		if ( ! is_admin_bar_showing() ) {
			return false;
		}

		return current_user_can( $this->config->get_manage_capability() );
	}

	/**
	 * Returns base payload for admin bar reminder.
	 *
	 * @return array<string,mixed>
	 */
	private function get_admin_bar_badge_payload() {
		$source = 'completed';
		$run = $this->runs->get_latest_completed_run();
		if ( ! is_array( $run ) ) {
			$source = 'latest';
			$run = $this->runs->get_latest_run();
		}

		if ( ! is_array( $run ) ) {
			return array(
				'run_id'       => 0,
				'run_status'   => 'none',
				'issues_found' => 0,
				'source'       => 'none',
			);
		}

		$run_id = isset( $run['id'] ) ? absint( $run['id'] ) : 0;

		return array(
			'run_id'       => $run_id,
			'run_status'   => isset( $run['status'] ) ? sanitize_key( (string) $run['status'] ) : 'unknown',
			'issues_found' => $this->issues->get_total_findings_for_run( $run_id, array( 'regression_vs_previous_scan' ) ),
			'source'       => $source,
		);
	}

	/**
	 * Formats admin bar summary text from badge payload.
	 *
	 * @param array<string,mixed> $badge_payload Reminder payload.
	 *
	 * @return string
	 */
	private function format_admin_bar_summary_text( array $badge_payload ) {
		$run_id       = isset( $badge_payload['run_id'] ) ? absint( $badge_payload['run_id'] ) : 0;
		$run_status   = isset( $badge_payload['run_status'] ) ? sanitize_key( (string) $badge_payload['run_status'] ) : 'none';
		$issues_found = isset( $badge_payload['issues_found'] ) ? absint( $badge_payload['issues_found'] ) : 0;
		$source       = isset( $badge_payload['source'] ) ? sanitize_key( (string) $badge_payload['source'] ) : 'none';

		if ( $run_id <= 0 ) {
			return __( 'No scans yet. Run your first catalog audit.', 'exatio-catalog-audit' );
		}

		if ( in_array( $run_status, array( 'queued', 'running' ), true ) ) {
			if ( 'completed' !== $source ) {
				return __( 'Scan in progress. Findings reminder will appear after first completed scan.', 'exatio-catalog-audit' );
			}

			return sprintf(
				/* translators: %d: findings count from latest completed scan. */
				_n(
					'%d issue found in latest completed scan. New scan is in progress.',
					'%d issues found in latest completed scan. New scan is in progress.',
					$issues_found,
					'exatio-catalog-audit'
				),
				$issues_found
			);
		}

		return sprintf(
			/* translators: %d: findings count from latest completed scan. */
			_n(
				'%d issue found in latest completed scan.',
				'%d issues found in latest completed scan.',
				$issues_found,
				'exatio-catalog-audit'
			),
			$issues_found
		);
	}

	/**
	 * Returns absolute URL of plugin dashboard screen.
	 *
	 * @return string
	 */
	private function get_admin_page_url( $tab = 'scan' ) {
		$tab          = sanitize_key( (string) $tab );
		$allowed_tabs = $this->get_allowed_tabs();

		if ( ! in_array( $tab, $allowed_tabs, true ) ) {
			$tab = 'scan';
		}

		return add_query_arg(
			array(
				'page' => self::PAGE_SLUG,
				'tab'  => $tab,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Returns list of allowed tabs including those registered by extensions.
	 *
	 * @return array<int,string>
	 */
	private function get_allowed_tabs() {
		$tabs  = array( 'scan', 'settings' );
		$extra = apply_filters( 'exatio_catalog_audit_admin_extra_tabs', array() );

		if ( is_array( $extra ) ) {
			foreach ( array_keys( $extra ) as $tab_key ) {
				$tab_key = sanitize_key( (string) $tab_key );
				if ( '' !== $tab_key && ! in_array( $tab_key, $tabs, true ) ) {
					$tabs[] = $tab_key;
				}
			}
		}

		return $tabs;
	}

	/**
	 * Returns current page tab.
	 *
	 * @return string
	 */
	private function get_current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'scan'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$allowed_tabs = $this->get_allowed_tabs();

		if ( ! in_array( $tab, $allowed_tabs, true ) ) {
			$tab = 'scan';
		}

		return $tab;
	}

	/**
	 * Handles settings form submission.
	 *
	 * @return void
	 */
	public function handle_save_settings() {
		if ( ! current_user_can( $this->config->get_manage_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to update these settings.', 'exatio-catalog-audit' ) );
		}

		check_admin_referer( 'exatio_catalog_audit_save_settings' );

		$raw_settings = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above
			? map_deep( wp_unslash( $_POST['settings'] ), 'sanitize_text_field' ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			: array();

		$this->settings->update_from_request( $raw_settings );

		$redirect_url = add_query_arg(
			array(
				'page'                        => self::PAGE_SLUG,
				'tab'                         => 'settings',
				'exatio_catalog_audit_saved'  => '1',
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Renders Settings tab content.
	 *
	 * @return void
	 */
	private function render_settings_tab() {
		$settings = $this->settings->get();
		?>
		<?php if ( isset( $_GET['exatio_catalog_audit_saved'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['exatio_catalog_audit_saved'] ) ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success is-dismissible">
				<p><?php esc_html_e( 'Catalog Audit settings were saved.', 'exatio-catalog-audit' ); ?></p>
			</div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="exatio-ca-settings-form">
			<input type="hidden" name="action" value="exatio_catalog_audit_save_settings" />
			<?php wp_nonce_field( 'exatio_catalog_audit_save_settings' ); ?>

			<div class="exatio-ca-card exatio-ca-settings-card">
				<h2><?php esc_html_e( 'General', 'exatio-catalog-audit' ); ?></h2>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row">
								<label for="exatio-ca-short-description-min"><?php esc_html_e( 'Short description minimum length', 'exatio-catalog-audit' ); ?></label>
							</th>
							<td>
								<input
									type="number"
									class="small-text"
									id="exatio-ca-short-description-min"
									name="settings[short_description_min_chars]"
									min="10"
									max="500"
									value="<?php echo esc_attr( isset( $settings['short_description_min_chars'] ) ? absint( $settings['short_description_min_chars'] ) : 50 ); ?>"
								/>
								<p class="description">
									<?php esc_html_e( 'Products with non-empty short descriptions below this threshold will be flagged.', 'exatio-catalog-audit' ); ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Broken image HTTP check (404)', 'exatio-catalog-audit' ); ?></th>
							<td>
									<label for="exatio-ca-enable-broken-image-http-check">
									<input
										type="checkbox"
										id="exatio-ca-enable-broken-image-http-check"
										name="settings[enable_broken_image_http_check]"
										value="1"
										<?php checked( ! empty( $settings['enable_broken_image_http_check'] ) ); ?>
									/>
										<?php esc_html_e( 'Enable optional outbound HTTP checks for featured image URLs (detect 404/410 responses).', 'exatio-catalog-audit' ); ?>
									</label>
									<p class="description">
										<?php esc_html_e( 'Off by default. Turn on only if you want remote URL validation and your hosting allows outbound HTTP requests.', 'exatio-catalog-audit' ); ?>
									</p>
								</td>
							</tr>
						<tr>
							<th scope="row">
								<label for="exatio-ca-broken-image-http-timeout"><?php esc_html_e( 'Broken image HTTP timeout (seconds)', 'exatio-catalog-audit' ); ?></label>
							</th>
							<td>
								<input
									type="number"
									class="small-text"
									id="exatio-ca-broken-image-http-timeout"
									name="settings[broken_image_http_timeout]"
									min="1"
									max="20"
									value="<?php echo esc_attr( isset( $settings['broken_image_http_timeout'] ) ? absint( $settings['broken_image_http_timeout'] ) : 4 ); ?>"
								/>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Admin bar badge', 'exatio-catalog-audit' ); ?></th>
							<td>
								<label for="exatio-ca-enable-admin-bar-badge">
									<input
										type="checkbox"
										id="exatio-ca-enable-admin-bar-badge"
										name="settings[enable_admin_bar_badge]"
										value="1"
										<?php checked( ! array_key_exists( 'enable_admin_bar_badge', $settings ) || ! empty( $settings['enable_admin_bar_badge'] ) ); ?>
									/>
									<?php esc_html_e( 'Show the Catalog Audit reminder badge in the WordPress admin bar.', 'exatio-catalog-audit' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( 'Uncheck to hide the admin bar badge for all users on this site.', 'exatio-catalog-audit' ); ?>
								</p>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<?php
			do_action( 'exatio_catalog_audit_render_settings_sections', $settings );
			?>

			<?php submit_button( __( 'Save Settings', 'exatio-catalog-audit' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Renders dashboard screen.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( $this->config->get_manage_capability() ) ) {
			return;
		}

		$upgrade_url = apply_filters( 'exatio_catalog_audit_upgrade_url', 'https://exatio.com.pl/exatio-catalog-audit-pro/' );
		$current_tab = $this->get_current_tab();
		$extra_tabs  = apply_filters( 'exatio_catalog_audit_admin_extra_tabs', array() );
		if ( ! is_array( $extra_tabs ) ) {
			$extra_tabs = array();
		}
		?>
		<div class="wrap exatio-catalog-audit-admin" id="exatio-catalog-audit-admin">
			<h1><?php esc_html_e( 'Exatio Catalog Audit', 'exatio-catalog-audit' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Scan your WooCommerce catalog, track progress in real time, and prioritize fixes.', 'exatio-catalog-audit' ); ?>
			</p>

			<nav class="nav-tab-wrapper exatio-ca-tabs" aria-label="<?php esc_attr_e( 'Catalog Audit sections', 'exatio-catalog-audit' ); ?>">
				<a class="nav-tab <?php echo esc_attr( 'scan' === $current_tab ? 'nav-tab-active' : '' ); ?>" href="<?php echo esc_url( $this->get_admin_page_url( 'scan' ) ); ?>">
					<?php esc_html_e( 'Scan', 'exatio-catalog-audit' ); ?>
				</a>
				<?php foreach ( $extra_tabs as $tab_key => $tab_label ) : ?>
					<?php $tab_key = sanitize_key( (string) $tab_key ); ?>
					<?php if ( '' === $tab_key ) { continue; } ?>
					<a class="nav-tab <?php echo esc_attr( $tab_key === $current_tab ? 'nav-tab-active' : '' ); ?>" href="<?php echo esc_url( $this->get_admin_page_url( $tab_key ) ); ?>">
						<?php echo esc_html( (string) $tab_label ); ?>
					</a>
				<?php endforeach; ?>
				<a class="nav-tab <?php echo esc_attr( 'settings' === $current_tab ? 'nav-tab-active' : '' ); ?>" href="<?php echo esc_url( $this->get_admin_page_url( 'settings' ) ); ?>">
					<?php esc_html_e( 'Settings', 'exatio-catalog-audit' ); ?>
				</a>
			</nav>

			<?php if ( 'settings' === $current_tab ) : ?>
				<?php $this->render_settings_tab(); ?>
			<?php elseif ( isset( $extra_tabs[ $current_tab ] ) ) : ?>
				<?php do_action( 'exatio_catalog_audit_render_tab_' . $current_tab ); ?>
			<?php else : ?>
			<div class="exatio-ca-actions">
				<button type="button" class="button button-primary" id="exatio-ca-start-scan">
					<?php esc_html_e( 'Start Scan', 'exatio-catalog-audit' ); ?>
				</button>
				<button type="button" class="button" id="exatio-ca-cancel-scan" disabled>
					<?php esc_html_e( 'Cancel Scan', 'exatio-catalog-audit' ); ?>
				</button>
				<?php do_action( 'exatio_catalog_audit_render_actions_bar' ); ?>
				<span id="exatio-ca-runtime-message" class="exatio-ca-runtime-message" aria-live="polite"></span>
			</div>

			<div class="exatio-ca-progress-card">
				<div class="exatio-ca-progress-head">
					<strong><?php esc_html_e( 'Scan progress', 'exatio-catalog-audit' ); ?></strong>
					<span id="exatio-ca-progress-percent">0%</span>
				</div>
				<div class="exatio-ca-progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="Scan progress">
					<div class="exatio-ca-progress-fill" id="exatio-ca-progress-fill"></div>
				</div>
				<div class="exatio-ca-progress-meta">
					<span id="exatio-ca-status-label">-</span>
					<span id="exatio-ca-step-label">-</span>
				</div>
			</div>

			<div class="exatio-ca-main-layout">
				<div class="exatio-ca-main-left">
					<div class="exatio-ca-card exatio-ca-backlog-card">
						<h2><?php esc_html_e( 'Live Scan Backlog', 'exatio-catalog-audit' ); ?></h2>
						<ul id="exatio-ca-live-log" class="exatio-ca-log-list"></ul>
					</div>
					<div class="exatio-ca-card exatio-ca-summary-card">
						<h2><?php esc_html_e( 'Summary', 'exatio-catalog-audit' ); ?></h2>
						<div class="exatio-ca-summary-grid">
							<div class="exatio-ca-summary-item exatio-ca-summary-item-health">
								<span class="exatio-ca-kpi-label"><?php esc_html_e( 'Health Score', 'exatio-catalog-audit' ); ?></span>
								<div class="exatio-ca-health-wrap">
									<div class="exatio-ca-health-ring is-critical" id="exatio-ca-health-ring" role="img" aria-label="<?php esc_attr_e( 'Health score 0 percent', 'exatio-catalog-audit' ); ?>">
										<strong id="exatio-ca-health-score">0.00</strong>
									</div>
								</div>
							</div>
							<div class="exatio-ca-summary-item">
								<span class="exatio-ca-kpi-label"><?php esc_html_e( 'Products Processed', 'exatio-catalog-audit' ); ?></span>
								<strong id="exatio-ca-products-processed">0/0</strong>
							</div>
							<div class="exatio-ca-summary-item">
								<span class="exatio-ca-kpi-label"><?php esc_html_e( 'Detected Issues', 'exatio-catalog-audit' ); ?></span>
								<strong id="exatio-ca-issues-total">0</strong>
							</div>
							<?php do_action( 'exatio_catalog_audit_render_summary_items' ); ?>
						</div>
						<?php do_action( 'exatio_catalog_audit_render_after_summary_grid' ); ?>
					</div>

					<?php do_action( 'exatio_catalog_audit_render_after_main_left' ); ?>
				</div>

				<aside class="exatio-ca-card exatio-ca-upgrade-card">
					<h2><?php esc_html_e( 'Fix issues in bulk, not one by one.', 'exatio-catalog-audit' ); ?></h2>
					<p class="exatio-ca-upgrade-intro">
						<?php esc_html_e( 'Pro lets you fix many common issues in one click — instead of editing products one by one.', 'exatio-catalog-audit' ); ?>
					</p>
					<ul class="exatio-ca-upgrade-list">
						<li>
							<strong><?php esc_html_e( 'One-click bulk fix:', 'exatio-catalog-audit' ); ?></strong>
							<?php echo ' ' . esc_html__( 'Fill missing ALT texts, copy parent images to variations, generate SKUs, normalize GTINs, clear illogical prices, and assign categories or shipping classes — across all affected products at once.', 'exatio-catalog-audit' ); ?>
						</li>
						<li>
							<strong><?php esc_html_e( 'Extended checks:', 'exatio-catalog-audit' ); ?></strong>
							<?php echo ' ' . esc_html__( 'Pro adds 11 checks the free scan does not run — brand, GTIN, MPN, low-resolution images, duplicate descriptions, missing shipping class, and more.', 'exatio-catalog-audit' ); ?>
						</li>
						<li>
							<strong><?php esc_html_e( 'Google & Meta readiness:', 'exatio-catalog-audit' ); ?></strong>
							<?php echo ' ' . esc_html__( 'Know which products will get rejected before you submit your feed.', 'exatio-catalog-audit' ); ?>
						</li>
						<li>
							<strong><?php esc_html_e( 'CSV export and regression tracking:', 'exatio-catalog-audit' ); ?></strong>
							<?php echo ' ' . esc_html__( 'Share full reports with your team and see what worsened between scans.', 'exatio-catalog-audit' ); ?>
						</li>
					</ul>
					<p class="description exatio-ca-upgrade-safe-note">
						<?php esc_html_e( 'Quick Fix only automates safe, deterministic actions — like filling ALT text from titles or generating missing SKUs. Issues that need human judgment (descriptions, images, categories) stay manual with guided hints.', 'exatio-catalog-audit' ); ?>
					</p>
					<a
						class="button button-primary button-hero exatio-ca-upgrade-button"
						href="<?php echo esc_url( $upgrade_url ); ?>"
						target="_blank"
						rel="noopener noreferrer"
					>
						<?php esc_html_e( 'Upgrade to Pro', 'exatio-catalog-audit' ); ?>
					</a>
				</aside>
			</div>

			<div class="exatio-ca-card exatio-ca-details-card">
				<h2><?php esc_html_e( 'Top Issues', 'exatio-catalog-audit' ); ?></h2>
				<table class="widefat striped" id="exatio-ca-issues-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Issue', 'exatio-catalog-audit' ); ?></th>
							<th><?php esc_html_e( 'Severity', 'exatio-catalog-audit' ); ?></th>
							<th><?php esc_html_e( 'Affected Products', 'exatio-catalog-audit' ); ?></th>
							<th><?php esc_html_e( 'Priority', 'exatio-catalog-audit' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<tr>
							<td colspan="4"><?php esc_html_e( 'No scan data yet.', 'exatio-catalog-audit' ); ?></td>
						</tr>
					</tbody>
				</table>
			</div>

				<div class="exatio-ca-card exatio-ca-details-card">
					<div class="exatio-ca-card-head">
						<h2><?php esc_html_e( 'Issue Details', 'exatio-catalog-audit' ); ?></h2>
						<select id="exatio-ca-issue-filter" aria-label="<?php esc_attr_e( 'Issue filter', 'exatio-catalog-audit' ); ?>">
						<option value=""><?php esc_html_e( 'All issue types', 'exatio-catalog-audit' ); ?></option>
					</select>
					</div>
					<table class="widefat striped" id="exatio-ca-issue-details-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Issue', 'exatio-catalog-audit' ); ?></th>
								<th><?php esc_html_e( 'Product', 'exatio-catalog-audit' ); ?></th>
								<th><?php esc_html_e( 'Variation', 'exatio-catalog-audit' ); ?></th>
								<th><?php esc_html_e( 'Context', 'exatio-catalog-audit' ); ?></th>
								<th><?php esc_html_e( 'Fix Guidance', 'exatio-catalog-audit' ); ?></th>
								<th><?php esc_html_e( 'Actions', 'exatio-catalog-audit' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<tr>
								<td colspan="6"><?php esc_html_e( 'No issue details yet.', 'exatio-catalog-audit' ); ?></td>
							</tr>
						</tbody>
					</table>
					<div class="exatio-ca-table-pagination" id="exatio-ca-details-pagination" aria-live="polite">
						<span class="exatio-ca-table-pagination__meta" id="exatio-ca-details-pagination-meta">
							<?php esc_html_e( 'Showing 0-0 of 0', 'exatio-catalog-audit' ); ?>
						</span>
						<div class="exatio-ca-table-pagination__controls">
							<button type="button" class="button button-small" id="exatio-ca-details-prev" disabled>
								<?php esc_html_e( 'Previous', 'exatio-catalog-audit' ); ?>
							</button>
							<span class="exatio-ca-table-pagination__page" id="exatio-ca-details-page-label">
								<?php esc_html_e( 'Page 1 of 1', 'exatio-catalog-audit' ); ?>
							</span>
							<button type="button" class="button button-small" id="exatio-ca-details-next" disabled>
								<?php esc_html_e( 'Next', 'exatio-catalog-audit' ); ?>
							</button>
						</div>
					</div>
				</div>

				<div class="exatio-ca-card exatio-ca-details-card">
					<h2><?php esc_html_e( 'Scan History', 'exatio-catalog-audit' ); ?></h2>
					<table class="widefat striped" id="exatio-ca-history-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Run ID', 'exatio-catalog-audit' ); ?></th>
								<th><?php esc_html_e( 'Status', 'exatio-catalog-audit' ); ?></th>
								<th><?php esc_html_e( 'Products', 'exatio-catalog-audit' ); ?></th>
								<th><?php esc_html_e( 'Findings', 'exatio-catalog-audit' ); ?></th>
								<th><?php esc_html_e( 'Health Score', 'exatio-catalog-audit' ); ?></th>
								<th><?php esc_html_e( 'Started', 'exatio-catalog-audit' ); ?></th>
								<th><?php esc_html_e( 'Finished', 'exatio-catalog-audit' ); ?></th>
								<th><?php esc_html_e( 'Action', 'exatio-catalog-audit' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<tr>
								<td colspan="8"><?php esc_html_e( 'No historical scans yet.', 'exatio-catalog-audit' ); ?></td>
							</tr>
						</tbody>
					</table>
					<div class="exatio-ca-table-pagination" id="exatio-ca-history-pagination" aria-live="polite">
						<span class="exatio-ca-table-pagination__meta" id="exatio-ca-history-pagination-meta">
							<?php esc_html_e( 'Showing 0-0 of 0', 'exatio-catalog-audit' ); ?>
						</span>
						<div class="exatio-ca-table-pagination__controls">
							<button type="button" class="button button-small" id="exatio-ca-history-prev" disabled>
								<?php esc_html_e( 'Previous', 'exatio-catalog-audit' ); ?>
							</button>
							<span class="exatio-ca-table-pagination__page" id="exatio-ca-history-page-label">
								<?php esc_html_e( 'Page 1 of 1', 'exatio-catalog-audit' ); ?>
							</span>
							<button type="button" class="button button-small" id="exatio-ca-history-next" disabled>
								<?php esc_html_e( 'Next', 'exatio-catalog-audit' ); ?>
							</button>
						</div>
					</div>
				</div>

			<?php do_action( 'exatio_catalog_audit_render_after_scan_tab' ); ?>
			<?php endif; ?>
		</div>
		<?php
	}
}
