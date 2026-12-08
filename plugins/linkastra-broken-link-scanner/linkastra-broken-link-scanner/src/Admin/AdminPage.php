<?php
/**
 * Tools → Linkastra admin screen: Dashboard, Results, Settings and Help tabs.
 *
 * See docs/ADMIN-UI-SPEC.md.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Admin;

use Linkastra\BrokenLinkScanner\Content\ElementorAdapter;
use Linkastra\BrokenLinkScanner\Keys;
use Linkastra\BrokenLinkScanner\Reports\ReportRepository;
use Linkastra\BrokenLinkScanner\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screen controller.
 */
final class AdminPage {

	const SLUG         = 'linkastra-broken-links';
	const OPTION_GROUP = 'linkastra_bls_settings';

	/** Screen option for results per page. */
	const PER_PAGE_OPTION = 'linkastra_bls_results_per_page';

	/** Tabs (old "overview" links map to the dashboard). */
	const TABS = array( 'dashboard', 'results', 'settings', 'help' );

	/**
	 * Screen hook suffix returned by add_management_page().
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Action handlers.
	 *
	 * @var Actions
	 */
	private $actions;

	/**
	 * Results table (built on load, rendered later).
	 *
	 * @var ResultsTable|null
	 */
	private $table;

	/**
	 * Main plugin file.
	 *
	 * @var string
	 */
	private $plugin_file;

	/**
	 * Constructor.
	 *
	 * @param string $plugin_file Main plugin file.
	 */
	public function __construct( $plugin_file ) {
		$this->plugin_file = $plugin_file;
		$this->actions     = new Actions();
	}

	/**
	 * Capability required to see and change anything (filterable).
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filters the capability required to use Linkastra.
		 *
		 * @param string $capability Capability. Default manage_options.
		 */
		return (string) apply_filters( 'linkastra_bls_capability', 'manage_options' );
	}

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( $this->plugin_file ), array( $this, 'action_links' ) );
		add_filter( 'option_page_capability_' . self::OPTION_GROUP, array( __CLASS__, 'capability' ) );
		add_filter( 'set_screen_option_' . self::PER_PAGE_OPTION, array( __CLASS__, 'save_per_page' ), 10, 3 );
		$this->actions->register();
		( new Widgets() )->register();
	}

	/**
	 * Save the results-per-page screen option (1–500).
	 *
	 * @param mixed  $keep   Default false.
	 * @param string $option Option name.
	 * @param mixed  $value  Value.
	 * @return int
	 */
	public static function save_per_page( $keep, $option, $value ) {
		return max( 1, min( 500, (int) $value ) );
	}

	/**
	 * Add Tools → Linkastra.
	 *
	 * @return void
	 */
	public function add_menu() {
		$hook = add_management_page(
			__( 'Linkastra - Broken Link Scanner', 'linkastra-broken-link-scanner' ),
			__( 'Linkastra Link Scanner', 'linkastra-broken-link-scanner' ),
			self::capability(),
			self::SLUG,
			array( $this, 'render' )
		);

		if ( $hook ) {
			$this->hook = $hook;
			add_action( 'load-' . $hook, array( $this, 'on_load' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		}
	}

	/**
	 * Before output: bulk actions, screen options, contextual help, results table.
	 *
	 * @return void
	 */
	public function on_load() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}

		if ( 'results' === $this->tab() ) {
			$this->actions->maybe_bulk();

			add_screen_option(
				'per_page',
				array(
					'label'   => __( 'Links per page', 'linkastra-broken-link-scanner' ),
					'default' => 20,
					'option'  => self::PER_PAGE_OPTION,
				)
			);

			$reports     = new ReportRepository();
			$this->table = new ResultsTable( $reports, Status::report_job_id( $reports ) );
		}

		$screen = get_current_screen();
		if ( $screen ) {
			$screen->add_help_tab(
				array(
					'id'      => 'linkastra-overview',
					'title'   => __( 'Overview', 'linkastra-broken-link-scanner' ),
					'content' => '<p>' . esc_html__( 'Linkastra checks the links in your published content in small background batches. Broken links are separated from links that are only blocked or temporarily unreachable, so you can fix what is really broken. It never changes your content.', 'linkastra-broken-link-scanner' ) . '</p>',
				)
			);
			$screen->set_help_sidebar( '<p><a href="' . esc_url( add_query_arg( array( 'page' => self::SLUG, 'tab' => 'help' ), admin_url( 'tools.php' ) ) ) . '">' . esc_html__( 'Full help, WP-CLI and privacy', 'linkastra-broken-link-scanner' ) . '</a></p>' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short inline args.
		}
	}

	/**
	 * Enqueue assets on this screen only.
	 *
	 * @param string $hook_suffix Current screen hook.
	 * @return void
	 */
	public function enqueue( $hook_suffix ) {
		if ( $hook_suffix !== $this->hook ) {
			return;
		}

		$base = plugin_dir_url( $this->plugin_file ) . 'assets/';

		wp_enqueue_style( 'linkastra-bls-admin', $base . 'admin.css', array(), LINKASTRA_BLS_VERSION );
		wp_enqueue_script( 'linkastra-bls-admin', $base . 'admin.js', array(), LINKASTRA_BLS_VERSION, true );
		wp_localize_script(
			'linkastra-bls-admin',
			'linkastraBls',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'action'   => Actions::AJAX_ACTION,
				'nonce'    => wp_create_nonce( Actions::AJAX_NONCE ),
				'poll'     => 'dashboard' === $this->tab(),
				'interval' => 3000,
				'fast'     => 1000,
				'i18n'     => array(
					'copied'          => __( 'URL copied.', 'linkastra-broken-link-scanner' ),
					'copiedShort'     => __( 'Copied!', 'linkastra-broken-link-scanner' ),
					'copyFailedShort' => __( 'Copy failed', 'linkastra-broken-link-scanner' ),
					'copyFailed'      => __( 'Could not copy. Select the URL and copy it manually.', 'linkastra-broken-link-scanner' ),
					'finished'        => __( 'Scan finished. Loading results…', 'linkastra-broken-link-scanner' ),
					'connection'      => __( 'Lost connection to the site. Retrying…', 'linkastra-broken-link-scanner' ),
					'calculating'     => __( 'calculating…', 'linkastra-broken-link-scanner' ),
				),
			)
		);
	}

	/**
	 * Register the settings option with its sanitiser.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			self::OPTION_GROUP,
			Keys::OPTION_SETTINGS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'default'           => Settings::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		$url = add_query_arg(
			array(
				'page' => self::SLUG,
				'tab'  => 'settings',
			),
			admin_url( 'tools.php' )
		);

		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'linkastra-broken-link-scanner' ) . '</a>' );

		return $links;
	}

	/**
	 * Current tab (whitelisted).
	 *
	 * @return string
	 */
	private function tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.

		return in_array( $tab, self::TABS, true ) ? $tab : 'dashboard';
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'linkastra-broken-link-scanner' ), 403 );
		}

		$tab  = $this->tab();
		$tabs = array(
			'dashboard' => __( 'Dashboard', 'linkastra-broken-link-scanner' ),
			'results'   => __( 'Results', 'linkastra-broken-link-scanner' ),
			'settings'  => __( 'Settings', 'linkastra-broken-link-scanner' ),
			'help'      => __( 'Help', 'linkastra-broken-link-scanner' ),
		);

		echo '<div class="wrap linkastra-admin">';
		echo '<h1>' . esc_html__( 'Linkastra - Broken Link Scanner', 'linkastra-broken-link-scanner' ) . '</h1>';

		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Linkastra sections', 'linkastra-broken-link-scanner' ) . '">';
		foreach ( $tabs as $key => $label ) {
			$url     = add_query_arg(
				array(
					'page' => self::SLUG,
					'tab'  => $key,
				),
				admin_url( 'tools.php' )
			);
			$current = $tab === $key;
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
				esc_url( $url ),
				$current ? ' nav-tab-active' : '',
				$current ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';

		$this->render_notice();

		switch ( $tab ) {
			case 'results':
				$this->render_results();
				break;
			case 'settings':
				$this->render_settings();
				break;
			case 'help':
				( new HelpTab() )->render();
				break;
			default:
				( new DashboardTab() )->render();
		}

		echo '<div class="screen-reader-text" role="status" aria-live="polite" id="linkastra-announce"></div>';
		echo '</div>';
	}

	/**
	 * Result notice after an action (whitelisted code → translated text).
	 *
	 * @return void
	 */
	private function render_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only; text comes from a whitelist.
		$code  = isset( $_GET['linkastra_notice'] ) ? sanitize_key( wp_unslash( $_GET['linkastra_notice'] ) ) : '';
		$count = isset( $_GET['linkastra_n'] ) ? max( 0, (int) $_GET['linkastra_n'] ) : 0;
		// phpcs:enable

		if ( '' === $code ) {
			return;
		}

		list( $message, $type ) = Actions::notice( $code, $count );

		if ( '' !== $message ) {
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
		}
	}

	/**
	 * Results tab.
	 *
	 * @return void
	 */
	private function render_results() {
		if ( ! $this->table ) {
			$reports     = new ReportRepository();
			$this->table = new ResultsTable( $reports, Status::report_job_id( $reports ) );
		}

		$this->table->prepare_items();

		echo '<form method="get" action="' . esc_url( admin_url( 'tools.php' ) ) . '" class="linkastra-results">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';
		echo '<input type="hidden" name="tab" value="results">';

		$f = ResultsTable::filters();
		if ( 'all' !== $f['tab'] ) {
			echo '<input type="hidden" name="status" value="' . esc_attr( $f['tab'] ) . '">';
		}

		$this->table->views();
		$this->table->render_summary();
		$this->table->search_box( __( 'Search URLs and link text', 'linkastra-broken-link-scanner' ), 'linkastra-search' );
		$this->table->render_export();
		$this->table->display();
		echo '</form>';
	}

	/**
	 * Settings tab.
	 *
	 * @return void
	 */
	private function render_settings() {
		$s      = Settings::all();
		$name   = Keys::OPTION_SETTINGS;
		$public = Settings::public_post_types();

		settings_errors( Keys::OPTION_SETTINGS );

		echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
		settings_fields( self::OPTION_GROUP );

		echo '<h2>' . esc_html__( 'Content', 'linkastra-broken-link-scanner' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';

		// Post types.
		echo '<tr><th scope="row">' . esc_html__( 'Content types to scan', 'linkastra-broken-link-scanner' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Content types to scan', 'linkastra-broken-link-scanner' ) . '</legend>';
		foreach ( $public as $type ) {
			$object  = get_post_type_object( $type );
			$checked = array() === $s['post_types'] || in_array( $type, $s['post_types'], true );
			printf(
				'<label><input type="checkbox" name="%1$s[post_types][]" value="%2$s"%3$s> %4$s</label><br>',
				esc_attr( $name ),
				esc_attr( $type ),
				checked( $checked, true, false ),
				esc_html( $object ? $object->labels->name : $type )
			);
		}
		echo '<p class="description">' . esc_html__( 'Only published items are scanned. Drafts, private items, revisions and media are never scanned.', 'linkastra-broken-link-scanner' ) . '</p></fieldset></td></tr>';

		// Elementor.
		$elementor_note = ElementorAdapter::is_active() ? '' : ' ' . __( '(Elementor is not active, so these have no effect right now.)', 'linkastra-broken-link-scanner' );
		echo '<tr><th scope="row">' . esc_html__( 'Elementor', 'linkastra-broken-link-scanner' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Elementor', 'linkastra-broken-link-scanner' ) . '</legend>';
		$this->checkbox( 'elementor_templates', $s, __( 'Include templates: global widgets, embedded templates, Theme Builder headers/footers and popups', 'linkastra-broken-link-scanner' ) );
		$this->checkbox( 'elementor_dynamic_tags', $s, __( 'Resolve links that come from dynamic tags (Site URL, Post URL, Internal URL, Author URL, ACF URL fields)', 'linkastra-broken-link-scanner' ) );
		echo '<p class="description">' . esc_html__( 'Theme Builder parts and popups are reported once each, not once per page they appear on. Dynamic tags that depend on the page being viewed cannot be resolved and are counted, not guessed.', 'linkastra-broken-link-scanner' ) . esc_html( $elementor_note ) . '</p></fieldset></td></tr>';

		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Links', 'linkastra-broken-link-scanner' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';

		echo '<tr><th scope="row">' . esc_html__( 'Internal links', 'linkastra-broken-link-scanner' ) . '</th><td>';
		$this->checkbox( 'check_internal', $s, __( 'Check links that point to this site', 'linkastra-broken-link-scanner' ) );
		echo '</td></tr>';

		$this->textarea(
			'exclude_domains',
			$s,
			__( 'Excluded domains', 'linkastra-broken-link-scanner' ),
			__( 'One per line. "example.com" also excludes its subdomains; "*.example.com" excludes only subdomains.', 'linkastra-broken-link-scanner' )
		);
		$this->textarea(
			'exclude_patterns',
			$s,
			__( 'Excluded URL patterns', 'linkastra-broken-link-scanner' ),
			__( 'One per line, matched against the full URL. Use * as a wildcard, e.g. */wp-admin/* or *.pdf', 'linkastra-broken-link-scanner' )
		);

		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Scheduling', 'linkastra-broken-link-scanner' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';

		$frequencies = array(
			'off'     => __( 'Off (scan manually)', 'linkastra-broken-link-scanner' ),
			'daily'   => __( 'Daily', 'linkastra-broken-link-scanner' ),
			'weekly'  => __( 'Weekly', 'linkastra-broken-link-scanner' ),
			'monthly' => __( 'Monthly', 'linkastra-broken-link-scanner' ),
		);
		echo '<tr><th scope="row"><label for="linkastra-scan_frequency">' . esc_html__( 'Automatic scans', 'linkastra-broken-link-scanner' ) . '</label></th><td><select id="linkastra-scan_frequency" name="' . esc_attr( Keys::OPTION_SETTINGS ) . '[scan_frequency]">';
		foreach ( $frequencies as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $s['scan_frequency'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr>';

		echo '<tr><th scope="row"><label for="linkastra-scan_hour">' . esc_html__( 'Preferred start time', 'linkastra-broken-link-scanner' ) . '</label></th><td><select id="linkastra-scan_hour" name="' . esc_attr( Keys::OPTION_SETTINGS ) . '[scan_hour]" aria-describedby="linkastra-scan_hour-desc">';
		for ( $h = 0; $h < 24; $h++ ) {
			echo '<option value="' . esc_attr( (string) $h ) . '"' . selected( (int) $s['scan_hour'], $h, false ) . '>' . esc_html( sprintf( '%02d:00', $h ) ) . '</option>';
		}
		/* translators: %s: site time zone, e.g. "Asia/Kolkata" or "UTC+5:30". */
		echo '</select><p class="description" id="linkastra-scan_hour-desc">' . esc_html( sprintf( __( 'In the site\'s time zone (%s). Scans start at the first visit after this time and continue in small batches.', 'linkastra-broken-link-scanner' ), wp_timezone_string() ) ) . '</p></td></tr>';

		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Checking', 'linkastra-broken-link-scanner' ) . '</h2>';
		echo '<p>' . esc_html__( 'Links are checked from this server with a short, safe request. Links that are blocked (login required, bot protection) are reported separately and never counted as broken.', 'linkastra-broken-link-scanner' ) . '</p>';
		echo '<table class="form-table" role="presentation"><tbody>';

		$this->number( 'request_timeout', $s, __( 'Request timeout', 'linkastra-broken-link-scanner' ), __( 'seconds', 'linkastra-broken-link-scanner' ), __( 'How long to wait for a site to answer. Slow sites are retried, not marked broken.', 'linkastra-broken-link-scanner' ) );
		$this->number( 'max_redirects', $s, __( 'Maximum redirects', 'linkastra-broken-link-scanner' ), __( 'hops', 'linkastra-broken-link-scanner' ), __( 'Redirects are followed one by one and each step is safety-checked.', 'linkastra-broken-link-scanner' ) );

		printf(
			'<tr><th scope="row"><label for="linkastra-allowed_ports">%1$s</label></th><td><input type="text" id="linkastra-allowed_ports" name="%2$s[allowed_ports]" value="%3$s" class="regular-text code" aria-describedby="linkastra-allowed_ports-desc"><p class="description" id="linkastra-allowed_ports-desc">%4$s</p></td></tr>',
			esc_html__( 'Allowed ports', 'linkastra-broken-link-scanner' ),
			esc_attr( Keys::OPTION_SETTINGS ),
			esc_attr( implode( ', ', (array) $s['allowed_ports'] ) ),
			esc_html__( 'Links to other ports are skipped for safety. 80 and 443 are always allowed.', 'linkastra-broken-link-scanner' )
		);

		$this->number( 'failures_before_broken', $s, __( 'Temporary failures before "Broken"', 'linkastra-broken-link-scanner' ), __( 'failures', 'linkastra-broken-link-scanner' ), __( 'Timeouts, connection errors and server errors (5xx) only count as broken after this many failed checks …', 'linkastra-broken-link-scanner' ) );
		$this->number( 'failure_window_hours', $s, __( '… spread over at least', 'linkastra-broken-link-scanner' ), __( 'hours', 'linkastra-broken-link-scanner' ), __( 'A "page not found" (404/410) is broken at once. A domain that does not exist is shown as broken at once and confirmed by a recheck an hour later.', 'linkastra-broken-link-scanner' ) );
		$this->number( 'recheck_ok_days', $s, __( 'Recheck working links every', 'linkastra-broken-link-scanner' ), __( 'days', 'linkastra-broken-link-scanner' ), '' );
		$this->number( 'recheck_broken_days', $s, __( 'Recheck broken links every', 'linkastra-broken-link-scanner' ), __( 'days', 'linkastra-broken-link-scanner' ), '' );
		$this->number( 'recheck_blocked_days', $s, __( 'Recheck blocked links every', 'linkastra-broken-link-scanner' ), __( 'days', 'linkastra-broken-link-scanner' ), '' );

		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Performance', 'linkastra-broken-link-scanner' ) . '</h2>';
		echo '<p>' . esc_html__( 'Scans run in small background batches so your site stays fast. Lower these values on slow or shared hosting.', 'linkastra-broken-link-scanner' ) . '</p>';
		echo '<table class="form-table" role="presentation"><tbody>';
		$this->number( 'posts_per_batch', $s, __( 'Posts read per batch', 'linkastra-broken-link-scanner' ), __( 'posts', 'linkastra-broken-link-scanner' ), '' );
		$this->number( 'urls_per_batch', $s, __( 'Links checked per batch', 'linkastra-broken-link-scanner' ), __( 'links', 'linkastra-broken-link-scanner' ), '' );
		$this->number( 'batch_seconds', $s, __( 'Maximum time per batch', 'linkastra-broken-link-scanner' ), __( 'seconds', 'linkastra-broken-link-scanner' ), __( 'Keep this well below your server\'s PHP time limit (often 30 seconds).', 'linkastra-broken-link-scanner' ) );
		$this->number( 'requests_per_host', $s, __( 'Requests per site per batch', 'linkastra-broken-link-scanner' ), __( 'requests', 'linkastra-broken-link-scanner' ), __( 'Avoids hammering any one website with many requests at once.', 'linkastra-broken-link-scanner' ) );
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Data', 'linkastra-broken-link-scanner' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';

		printf(
			'<tr><th scope="row"><label for="linkastra-retention">%1$s</label></th><td><input type="number" id="linkastra-retention" name="%2$s[retention_days]" value="%3$s" min="%4$d" max="%5$d" step="1" class="small-text" aria-describedby="linkastra-retention-desc"> %6$s<p class="description" id="linkastra-retention-desc">%7$s</p></td></tr>',
			esc_html__( 'Keep results for', 'linkastra-broken-link-scanner' ),
			esc_attr( $name ),
			esc_attr( (string) $s['retention_days'] ),
			(int) Settings::MIN_RETENTION_DAYS,
			(int) Settings::MAX_RETENTION_DAYS,
			esc_html__( 'days', 'linkastra-broken-link-scanner' ),
			esc_html__( 'Older finished scans are removed daily. The most recent completed scan is always kept.', 'linkastra-broken-link-scanner' )
		);

		echo '<tr><th scope="row">' . esc_html__( 'Uninstall', 'linkastra-broken-link-scanner' ) . '</th><td>';
		$this->checkbox( 'delete_data_on_uninstall', $s, __( 'Delete all Linkastra data when the plugin is deleted', 'linkastra-broken-link-scanner' ) );
		echo '</td></tr>';

		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Notifications in the admin', 'linkastra-broken-link-scanner' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody><tr><th scope="row">' . esc_html__( 'Show broken-link counts', 'linkastra-broken-link-scanner' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Show broken-link counts', 'linkastra-broken-link-scanner' ) . '</legend>';
		$this->checkbox( 'dashboard_widget', $s, __( 'On the WordPress Dashboard (widget)', 'linkastra-broken-link-scanner' ) );
		$this->checkbox( 'admin_bar_counter', $s, __( 'In the admin toolbar, on admin screens', 'linkastra-broken-link-scanner' ) );
		echo '<p class="description">' . esc_html__( 'Only visible to users who can manage Linkastra.', 'linkastra-broken-link-scanner' ) . '</p></fieldset></td></tr></tbody></table>';

		submit_button();
		echo '</form>';

		$this->render_danger_zone();
	}

	/**
	 * Reset all results (separate form, confirmation checkbox required — works without JavaScript).
	 *
	 * @return void
	 */
	private function render_danger_zone() {
		echo '<section class="linkastra-danger" aria-labelledby="linkastra-danger-title"><h2 id="linkastra-danger-title">' . esc_html__( 'Danger zone', 'linkastra-broken-link-scanner' ) . '</h2>';
		echo '<p>' . esc_html__( 'Delete every scan, link and check result. Your settings are kept. This cannot be undone; the next scan starts from scratch.', 'linkastra-broken-link-scanner' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-linkastra-confirm="' . esc_attr__( 'Delete all Linkastra scan results? This cannot be undone.', 'linkastra-broken-link-scanner' ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( Actions::POST_ACTION ) . '"><input type="hidden" name="do" value="reset">';
		echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( Actions::nonce_action( 'reset' ) ) ) . '">';
		wp_referer_field();
		echo '<p><label><input type="checkbox" name="confirm" value="1" required> ' . esc_html__( 'I understand that all scan results will be permanently deleted.', 'linkastra-broken-link-scanner' ) . '</label></p>';
		echo '<button type="submit" class="button linkastra-button-danger">' . esc_html__( 'Reset all results', 'linkastra-broken-link-scanner' ) . '</button>';
		echo '</form></section>';
	}

	/**
	 * Checkbox row content.
	 *
	 * @param string $key   Setting key.
	 * @param array  $s     Settings.
	 * @param string $label Label.
	 * @return void
	 */
	private function checkbox( $key, array $s, $label ) {
		printf(
			'<label for="linkastra-%1$s"><input type="checkbox" id="linkastra-%1$s" name="%2$s[%1$s]" value="1"%3$s> %4$s</label><br>',
			esc_attr( $key ),
			esc_attr( Keys::OPTION_SETTINGS ),
			checked( ! empty( $s[ $key ] ), true, false ),
			esc_html( $label )
		);
	}

	/**
	 * Number row for an integer setting (range from Settings::INT_RANGES).
	 *
	 * @param string $key         Setting key.
	 * @param array  $s           Settings.
	 * @param string $label       Label.
	 * @param string $unit        Unit text after the field.
	 * @param string $description Description ('' for none).
	 * @return void
	 */
	private function number( $key, array $s, $label, $unit, $description ) {
		$range = Settings::INT_RANGES[ $key ];

		printf(
			'<tr><th scope="row"><label for="linkastra-%1$s">%2$s</label></th><td><input type="number" id="linkastra-%1$s" name="%3$s[%1$s]" value="%4$s" min="%5$d" max="%6$d" step="1" class="small-text"%7$s> %8$s%9$s</td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( Keys::OPTION_SETTINGS ),
			esc_attr( (string) $s[ $key ] ),
			(int) $range[0],
			(int) $range[1],
			'' !== $description ? ' aria-describedby="linkastra-' . esc_attr( $key ) . '-desc"' : '',
			esc_html( $unit ),
			'' !== $description ? '<p class="description" id="linkastra-' . esc_attr( $key ) . '-desc">' . esc_html( $description ) . '</p>' : ''
		);
	}

	/**
	 * Textarea row for a list setting.
	 *
	 * @param string $key         Setting key.
	 * @param array  $s           Settings.
	 * @param string $label       Label.
	 * @param string $description Description.
	 * @return void
	 */
	private function textarea( $key, array $s, $label, $description ) {
		printf(
			'<tr><th scope="row"><label for="linkastra-%1$s">%2$s</label></th><td><textarea id="linkastra-%1$s" name="%3$s[%1$s]" rows="5" cols="50" class="large-text code" aria-describedby="linkastra-%1$s-desc">%4$s</textarea><p class="description" id="linkastra-%1$s-desc">%5$s</p></td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( Keys::OPTION_SETTINGS ),
			esc_textarea( implode( "\n", (array) $s[ $key ] ) ),
			esc_html( $description )
		);
	}
}
