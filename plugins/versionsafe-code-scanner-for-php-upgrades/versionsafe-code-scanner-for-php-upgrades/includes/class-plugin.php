<?php
/**
 * WordPress glue: admin page, AJAX endpoints, component discovery, storage.
 *
 * @package Versionsafe
 */

namespace Versionsafe;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	const OPTION_JOB     = 'versionsafe_job';
	const OPTION_RESULTS = 'versionsafe_results';
	const NONCE          = 'versionsafe_scan';
	const PAGE           = 'versionsafe-code-scanner-for-php-upgrades';
	const TARGETS        = array( '8.0', '8.1', '8.2', '8.3', '8.4', '8.5', '8.6' );

	/** @var Plugin|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'network_admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_versionsafe_start', array( $this, 'ajax_start' ) );
		add_action( 'wp_ajax_versionsafe_step', array( $this, 'ajax_step' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( VERSIONSAFE_FILE ), array( $this, 'action_links' ) );
	}

	/** Who may scan: site admins on single sites, super admins on multisite (code is network-wide). */
	public static function can_scan() {
		return is_multisite() ? current_user_can( 'manage_network_plugins' ) : current_user_can( 'manage_options' );
	}

	public function menu() {
		if ( is_multisite() && ! is_network_admin() ) {
			return;
		}
		$parent = is_network_admin() ? 'settings.php' : 'tools.php';
		add_submenu_page( $parent, __( 'Versionsafe – Code Scanner for PHP Upgrades', 'versionsafe-code-scanner-for-php-upgrades' ), __( 'Versionsafe', 'versionsafe-code-scanner-for-php-upgrades' ), is_network_admin() ? 'manage_network_plugins' : 'manage_options', self::PAGE, array( $this, 'render' ) );
	}

	public function action_links( $links ) {
		$url = is_multisite() ? network_admin_url( 'settings.php?page=' . self::PAGE ) : admin_url( 'tools.php?page=' . self::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Scan now', 'versionsafe-code-scanner-for-php-upgrades' ) . '</a>' );
		return $links;
	}

	public function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_style( 'versionsafe-code-scanner-for-php-upgrades-admin', plugins_url( 'assets/admin.css', VERSIONSAFE_FILE ), array(), VERSIONSAFE_VERSION );
		wp_enqueue_script( 'versionsafe-code-scanner-for-php-upgrades-admin', plugins_url( 'assets/admin.js', VERSIONSAFE_FILE ), array( 'wp-i18n' ), VERSIONSAFE_VERSION, true );
		wp_set_script_translations( 'versionsafe-code-scanner-for-php-upgrades-admin', 'versionsafe-code-scanner-for-php-upgrades' );
		wp_localize_script(
			'versionsafe-code-scanner-for-php-upgrades-admin',
			'versionsafeConfig',
			array(
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
				'current' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
				'results' => self::public_results( get_site_option( self::OPTION_RESULTS, null ) ),
			)
		);
	}

	public function render() {
		if ( ! self::can_scan() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'versionsafe-code-scanner-for-php-upgrades' ) );
		}
		$current = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
		$default = self::default_target( $current );
		?>
		<div class="wrap puc">
			<h1><?php esc_html_e( 'Versionsafe – Code Scanner for PHP Upgrades', 'versionsafe-code-scanner-for-php-upgrades' ); ?></h1>
			<p class="puc-intro">
				<?php
				printf(
					/* translators: %s: PHP version, e.g. 8.2 */
					esc_html__( 'This site runs PHP %s. Pick the version your host is moving to and scan your plugins and themes for code that will break or stop working.', 'versionsafe-code-scanner-for-php-upgrades' ),
					'<strong>' . esc_html( PHP_VERSION ) . '</strong>'
				);
				?>
			</p>
			<form id="puc-form" class="puc-form">
				<label for="puc-target"><?php esc_html_e( 'Target PHP version', 'versionsafe-code-scanner-for-php-upgrades' ); ?></label>
				<select id="puc-target" name="target">
					<?php foreach ( self::TARGETS as $t ) : ?>
						<option value="<?php echo esc_attr( $t ); ?>" <?php selected( $t, $default ); ?>><?php echo esc_html( 'PHP ' . $t ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button button-primary" id="puc-start"><?php esc_html_e( 'Scan plugins and themes', 'versionsafe-code-scanner-for-php-upgrades' ); ?></button>
				<span class="puc-safe"><?php esc_html_e( 'Read-only: nothing on your site is changed or executed.', 'versionsafe-code-scanner-for-php-upgrades' ); ?></span>
			</form>
			<div id="puc-progress" class="puc-progress" hidden>
				<progress id="puc-bar" max="100" value="0"></progress>
				<span id="puc-progress-text" aria-live="polite"></span>
			</div>
			<div id="puc-error" class="notice notice-error inline" hidden><p></p></div>
			<div id="puc-results"></div>
			<details class="puc-limits">
				<summary><?php esc_html_e( 'What this scan can and cannot detect', 'versionsafe-code-scanner-for-php-upgrades' ); ?></summary>
				<p><?php esc_html_e( 'It reads your code (never runs it) and finds functions, constants, classes and syntax that PHP removed or deprecated, using rules checked against the real PHP releases. It cannot see problems that only appear while code runs, such as passing null to a built-in function, dynamic properties, or code loaded from outside the plugin folder. "No issues found" means none of the known incompatibilities were found — test on a staging copy before switching a busy site.', 'versionsafe-code-scanner-for-php-upgrades' ); ?></p>
			</details>
		</div>
		<?php
	}

	/** Suggest the next PHP version above the current one (capped to the newest we support). */
	public static function default_target( $current ) {
		foreach ( self::TARGETS as $t ) {
			if ( version_compare( $t, $current, '>' ) ) {
				return $t;
			}
		}
		$targets = self::TARGETS;
		return end( $targets );
	}

	public function ajax_start() {
		check_ajax_referer( self::NONCE, 'nonce' );
		$this->guard();
		$target = isset( $_POST['target'] ) ? sanitize_text_field( wp_unslash( $_POST['target'] ) ) : '';
		if ( ! in_array( $target, self::TARGETS, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown PHP version.', 'versionsafe-code-scanner-for-php-upgrades' ) ), 400 );
		}
		$job   = new Job( new Scanner( self::rules() ) );
		$state = $job->create( self::components(), $target );
		$state['started'] = time();
		self::store( self::OPTION_JOB, $state );
		wp_send_json_success( self::progress( $state ) );
	}

	public function ajax_step() {
		check_ajax_referer( self::NONCE, 'nonce' );
		$this->guard();
		$state = get_site_option( self::OPTION_JOB, null );
		if ( ! is_array( $state ) || ( empty( $state['items'] ) && empty( $state['finished'] ) ) ) {
			wp_send_json_error( array( 'message' => __( 'No scan is running. Start a new scan.', 'versionsafe-code-scanner-for-php-upgrades' ) ), 409 );
		}
		if ( empty( $state['finished'] ) ) {
			// Same memory WordPress gives its own admin screens (WP_MAX_MEMORY_LIMIT, 256M by default).
			wp_raise_memory_limit( 'admin' );
			$job   = new Job(
				new Scanner( self::rules() ),
				null,
				static function ( $checkpoint ) {
					// Saved before a large file: if this request dies on it, the next step skips that file.
					self::store( self::OPTION_JOB, $checkpoint );
				}
			);
			$state = $job->step( $state, self::budget() );
			self::store( self::OPTION_JOB, $state );
		}
		if ( ! empty( $state['finished'] ) ) {
			$results = array(
				'target'   => $state['target'],
				'php'      => PHP_VERSION,
				'scanned'  => time(),
				'items'    => $state['items'],
			);
			self::store( self::OPTION_RESULTS, $results );
			delete_site_option( self::OPTION_JOB );
			wp_send_json_success( array_merge( self::progress( $state ), array( 'results' => self::public_results( $results ) ) ) );
		}
		wp_send_json_success( self::progress( $state ) );
	}

	/**
	 * Save without autoloading: scan state can be large and must not be loaded on every page view.
	 * (Network/site options on multisite are never autoloaded.)
	 */
	private static function store( $name, $value ) {
		if ( is_multisite() ) {
			update_site_option( $name, $value );
		} else {
			update_option( $name, $value, false );
		}
	}

	/** Capability check for AJAX handlers (each handler verifies the nonce itself, first). */
	private function guard() {
		if ( ! self::can_scan() ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to run scans.', 'versionsafe-code-scanner-for-php-upgrades' ) ), 403 );
		}
	}

	/** Seconds of work per request: a third of max_execution_time, between 1 and 5. */
	public static function budget() {
		$max = (int) ini_get( 'max_execution_time' );
		return $max > 0 ? max( 1.0, min( 5.0, $max / 3 ) ) : 5.0;
	}

	public static function progress( array $state ) {
		$item = isset( $state['items'][ $state['item'] ] ) ? $state['items'][ $state['item'] ]['name'] : '';
		return array(
			'finished' => (bool) $state['finished'],
			'done'     => (int) $state['files_done'],
			'total'    => (int) $state['files_total'],
			'current'  => $item,
		);
	}

	/** Results for the browser: no absolute server paths, plus update info. */
	public static function public_results( $results ) {
		if ( ! is_array( $results ) || empty( $results['items'] ) ) {
			return null;
		}
		$updates = self::available_updates();
		$items   = array();
		foreach ( $results['items'] as $i ) {
			$key     = $i['type'] . ':' . $i['id'];
			$items[] = array(
				'type'     => $i['type'],
				'name'     => $i['name'],
				'version'  => $i['version'],
				'verdict'  => Job::verdict( $i ),
				'files'    => $i['files'],
				'errors'   => $i['errors'],
				'warnings' => $i['warnings'],
				'guarded'  => $i['guarded'],
				'findings' => $i['findings'],
				'skipped'  => $i['skipped'],
				'update'   => isset( $updates[ $key ] ) ? $updates[ $key ] : null,
			);
		}
		$order = array( 'breaks' => 0, 'deprecations' => 1, 'ok' => 2, 'pending' => 3 );
		usort(
			$items,
			static function ( $a, $b ) use ( $order ) {
				return array( $order[ $a['verdict'] ], strtolower( $a['name'] ) ) <=> array( $order[ $b['verdict'] ], strtolower( $b['name'] ) );
			}
		);
		return array(
			'target'  => $results['target'],
			'php'     => $results['php'],
			'scanned' => $results['scanned'],
			'items'   => $items,
		);
	}

	/** Plugins (incl. must-use) and themes installed on this site. */
	public static function components() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$out = array();
		foreach ( get_plugins() as $file => $data ) {
			$dir   = dirname( $file );
			$out[] = array(
				'type'    => 'plugin',
				'id'      => $file,
				'name'    => $data['Name'] ? $data['Name'] : $file,
				'version' => $data['Version'],
				'root'    => '.' === $dir ? WP_PLUGIN_DIR . '/' . $file : WP_PLUGIN_DIR . '/' . $dir,
			);
		}
		foreach ( get_mu_plugins() as $file => $data ) {
			$out[] = array(
				'type'    => 'mu-plugin',
				'id'      => $file,
				'name'    => $data['Name'] ? $data['Name'] : $file,
				'version' => $data['Version'],
				'root'    => WPMU_PLUGIN_DIR . '/' . $file,
			);
		}
		foreach ( wp_get_themes() as $slug => $theme ) {
			$out[] = array(
				'type'    => 'theme',
				'id'      => $slug,
				'name'    => $theme->get( 'Name' ) ? $theme->get( 'Name' ) : $slug,
				'version' => $theme->get( 'Version' ),
				'root'    => $theme->get_stylesheet_directory(),
			);
		}
		return $out;
	}

	/** Newer versions WordPress already knows about: "type:id" => new version. */
	private static function available_updates() {
		$out     = array();
		$plugins = get_site_transient( 'update_plugins' );
		if ( is_object( $plugins ) && ! empty( $plugins->response ) ) {
			foreach ( $plugins->response as $file => $u ) {
				if ( is_object( $u ) && ! empty( $u->new_version ) ) {
					$out[ 'plugin:' . $file ] = (string) $u->new_version;
				}
			}
		}
		$themes = get_site_transient( 'update_themes' );
		if ( is_object( $themes ) && ! empty( $themes->response ) ) {
			foreach ( $themes->response as $slug => $u ) {
				if ( is_array( $u ) && ! empty( $u['new_version'] ) ) {
					$out[ 'theme:' . $slug ] = (string) $u['new_version'];
				}
			}
		}
		return $out;
	}

	private static function rules() {
		static $rules = null;
		if ( null === $rules ) {
			$rules = require VERSIONSAFE_DIR . 'includes/rules.php';
		}
		return $rules;
	}
}
