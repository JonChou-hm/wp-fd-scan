<?php
/**
 * Plugin Name:       SFerraz Update Report
 * Description:       Automatically logs every plugin update (previous version → new version) and builds a clean, client-ready report you can print, save as PDF, copy or export to CSV.
 * Version:           1.0.0
 * Requires at least: 3.7
 * Requires PHP:      7.0
 * Author:            SFerraz
 * Author URI:        https://profiles.wordpress.org/sferraz/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sferraz-update-report
 * Domain Path:       /languages
 *
 * @package SFerraz_Update_Report
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SFERRAZ_UR_VERSION', '1.0.0' );
define( 'SFERRAZ_UR_FILE', __FILE__ );

/**
 * Main plugin class.
 */
class SFerraz_Update_Report {

	const OPTION_LOG     = 'sferraz_ur_log';
	const OPTION_COMPANY = 'sferraz_ur_company';
	const OPTION_LOGO    = 'sferraz_ur_logo';
	const OPTION_HEADER  = 'sferraz_ur_header';
	const MAX_ENTRIES    = 2000;
	const PAGE_SLUG      = 'sferraz-update-report';

	/**
	 * Versions of every installed plugin, taken right before an update starts.
	 *
	 * @var array|null
	 */
	private static $snapshot = null;

	/**
	 * Admin page hook suffix.
	 *
	 * @var string
	 */
	private static $page_hook = '';

	/**
	 * Registers all hooks.
	 */
	public static function init() {
		// Logging: works for single, bulk, automatic and WP-CLI updates.
		add_filter( 'upgrader_pre_install', array( __CLASS__, 'before_install' ), 1, 2 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'after_update' ), 99, 0 );
		add_action( 'shutdown', array( __CLASS__, 'after_update' ), 1, 0 );

		if ( is_admin() ) {
			add_action( is_multisite() ? 'network_admin_menu' : 'admin_menu', array( __CLASS__, 'register_menu' ) );
			add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
			$basename = plugin_basename( SFERRAZ_UR_FILE );
			add_filter( 'plugin_action_links_' . $basename, array( __CLASS__, 'action_links' ) );
			add_filter( 'network_admin_plugin_action_links_' . $basename, array( __CLASS__, 'action_links' ) );
		}
	}

	/* ==================================================================
	 * Logging
	 * ================================================================== */

	/**
	 * Takes a snapshot of plugin versions before the first package is installed.
	 *
	 * @param bool|WP_Error $response   Installation response.
	 * @param array         $hook_extra Extra arguments passed to hooked filters.
	 * @return bool|WP_Error
	 */
	public static function before_install( $response, $hook_extra = array() ) {
		if ( null === self::$snapshot ) {
			self::$snapshot = self::current_versions();
		}
		return $response;
	}

	/**
	 * Compares versions with the snapshot and logs every plugin whose version changed.
	 */
	public static function after_update() {
		if ( null === self::$snapshot ) {
			return;
		}
		$before         = self::$snapshot;
		self::$snapshot = null;
		$after          = self::current_versions();
		$who            = self::current_actor();
		$now            = time();
		$new_entries    = array();

		foreach ( $before as $file => $info ) {
			if ( ! isset( $after[ $file ] ) ) {
				continue; // Removed or broken: not a successful update.
			}
			if ( (string) $info['version'] === (string) $after[ $file ]['version'] ) {
				continue; // Not updated.
			}
			$new_entries[] = array(
				't'    => $now,
				'f'    => $file,
				'n'    => '' !== $after[ $file ]['name'] ? $after[ $file ]['name'] : $info['name'],
				'from' => (string) $info['version'],
				'to'   => (string) $after[ $file ]['version'],
				'u'    => $who,
			);
		}

		if ( $new_entries ) {
			$log = get_option( self::OPTION_LOG );
			if ( ! is_array( $log ) ) {
				$log = array();
				add_option( self::OPTION_LOG, $log, '', 'no' );
			}
			$log = array_merge( $log, $new_entries );
			if ( count( $log ) > self::MAX_ENTRIES ) {
				$log = array_slice( $log, -self::MAX_ENTRIES );
			}
			update_option( self::OPTION_LOG, $log );
		}
	}

	/**
	 * Returns name and version of every installed plugin.
	 *
	 * @return array
	 */
	private static function current_versions() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( function_exists( 'wp_clean_plugins_cache' ) ) {
			wp_clean_plugins_cache( false );
		} else {
			wp_cache_delete( 'plugins', 'plugins' );
		}
		$list = array();
		foreach ( (array) get_plugins() as $file => $data ) {
			$list[ $file ] = array(
				'name'    => isset( $data['Name'] ) ? (string) $data['Name'] : $file,
				'version' => isset( $data['Version'] ) ? (string) $data['Version'] : '',
			);
		}
		return $list;
	}

	/**
	 * Who ran the update. Stored as a code and translated on display.
	 *
	 * @return string
	 */
	private static function current_actor() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return '@cli';
		}
		if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
			return '@auto';
		}
		if ( function_exists( 'wp_get_current_user' ) ) {
			$user = wp_get_current_user();
			if ( $user && $user->ID ) {
				return $user->user_login;
			}
		}
		return '@system';
	}

	/**
	 * Human label for a stored actor.
	 *
	 * @param string $actor Stored actor.
	 * @return string
	 */
	private static function actor_label( $actor ) {
		switch ( $actor ) {
			case '@cli':
				return 'WP-CLI';
			case '@auto':
				return __( 'Automatic', 'sferraz-update-report' );
			case '@system':
				return __( 'System', 'sferraz-update-report' );
		}
		return $actor;
	}

	/* ==================================================================
	 * Report data
	 * ================================================================== */

	/**
	 * Log entries inside a date range.
	 *
	 * @param string $from  Start date (Y-m-d, site timezone).
	 * @param string $to    End date (Y-m-d, site timezone).
	 * @param bool   $merge Merge repeated updates of the same plugin.
	 * @return array
	 */
	private static function entries( $from, $to, $merge ) {
		$log = get_option( self::OPTION_LOG );
		if ( ! is_array( $log ) ) {
			return array();
		}
		$start = strtotime( get_gmt_from_date( $from . ' 00:00:00' ) . ' UTC' );
		$end   = strtotime( get_gmt_from_date( $to . ' 23:59:59' ) . ' UTC' );

		$list = array();
		foreach ( $log as $entry ) {
			if ( isset( $entry['t'] ) && $entry['t'] >= $start && $entry['t'] <= $end ) {
				$list[] = $entry;
			}
		}
		usort( $list, array( __CLASS__, 'sort_by_time' ) );

		if ( ! $merge ) {
			return $list;
		}

		$groups = array();
		foreach ( $list as $entry ) {
			if ( ! isset( $groups[ $entry['f'] ] ) ) {
				$groups[ $entry['f'] ] = $entry;
			} else {
				$groups[ $entry['f'] ]['to'] = $entry['to'];
				$groups[ $entry['f'] ]['n']  = $entry['n'];
				$groups[ $entry['f'] ]['t']  = $entry['t'];
				$groups[ $entry['f'] ]['u']  = $entry['u'];
			}
		}
		$merged = array();
		foreach ( $groups as $entry ) {
			if ( $entry['from'] !== $entry['to'] ) {
				$merged[] = $entry;
			}
		}
		usort( $merged, array( __CLASS__, 'sort_by_name' ) );
		return $merged;
	}

	/**
	 * Sort callback: oldest first.
	 *
	 * @param array $a Entry.
	 * @param array $b Entry.
	 * @return int
	 */
	public static function sort_by_time( $a, $b ) {
		if ( $a['t'] === $b['t'] ) {
			return 0;
		}
		return ( $a['t'] < $b['t'] ) ? -1 : 1;
	}

	/**
	 * Sort callback: by plugin name.
	 *
	 * @param array $a Entry.
	 * @param array $b Entry.
	 * @return int
	 */
	public static function sort_by_name( $a, $b ) {
		return strcasecmp( $a['n'], $b['n'] );
	}

	/**
	 * Formats a Unix timestamp in the site timezone.
	 *
	 * @param string $format    PHP date format.
	 * @param int    $timestamp Unix timestamp.
	 * @return string
	 */
	private static function local_date( $format, $timestamp ) {
		if ( function_exists( 'wp_date' ) ) {
			return wp_date( $format, $timestamp );
		}
		// WordPress < 5.3.
		return date_i18n( $format, $timestamp + (int) ( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) );
	}

	/**
	 * Formats a Y-m-d date with the site date format.
	 *
	 * @param string $ymd Date.
	 * @return string
	 */
	private static function format_day( $ymd ) {
		return mysql2date( get_option( 'date_format' ), $ymd . ' 00:00:00' );
	}

	/**
	 * Reads a single query parameter (read-only report filters, no state change).
	 *
	 * @param string $key Parameter name.
	 * @return string|null
	 */
	private static function query_param( $key ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only report filters: nothing is saved or changed.
		if ( ! isset( $_GET[ $key ] ) ) {
			$value = null;
		} elseif ( 'notes' === $key && function_exists( 'sanitize_textarea_field' ) ) {
			$value = sanitize_textarea_field( wp_unslash( $_GET[ $key ] ) );
		} else {
			$value = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return $value;
	}

	/**
	 * Header style: 'dark' or 'light'. Without a saved choice, a site with a logo gets
	 * the light header, because most logos are dark and would disappear on the dark one.
	 *
	 * @return string
	 */
	private static function header_style() {
		$style = (string) get_option( self::OPTION_HEADER, '' );
		if ( 'dark' === $style || 'light' === $style ) {
			return $style;
		}
		return '' !== (string) get_option( self::OPTION_LOGO, '' ) ? 'light' : 'dark';
	}

	/**
	 * Everything the report needs.
	 *
	 * @return array
	 */
	private static function report_data() {
		$today = self::local_date( 'Y-m-d', time() );
		$from  = self::query_param( 'from' );
		$to    = self::query_param( 'to' );
		$from  = ( $from && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ) ? $from : $today;
		$to    = ( $to && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ) ? $to : $today;
		if ( $from > $to ) {
			$tmp  = $from;
			$from = $to;
			$to   = $tmp;
		}
		$merge = ( null !== self::query_param( 'filter' ) ) ? ( null !== self::query_param( 'merge' ) ) : true;
		$notes = (string) self::query_param( 'notes' );
		$url   = home_url( '/' );

		if ( $from === $to ) {
			$period = self::format_day( $from );
		} else {
			/* translators: 1: start date, 2: end date. */
			$period = sprintf( __( '%1$s to %2$s', 'sferraz-update-report' ), self::format_day( $from ), self::format_day( $to ) );
		}

		return array(
			'from'    => $from,
			'to'      => $to,
			'merge'   => $merge,
			'notes'   => trim( $notes ),
			'entries' => self::entries( $from, $to, $merge ),
			'site'    => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'url'     => $url,
			'domain'  => rtrim( preg_replace( '#^https?://#i', '', $url ), '/' ),
			'period'  => $period,
			'one_day' => $from === $to,
			'company' => (string) get_option( self::OPTION_COMPANY, '' ),
			'logo'    => (string) get_option( self::OPTION_LOGO, '' ),
			'header'  => self::header_style(),
		);
	}

	/**
	 * Summary sentence.
	 *
	 * @param int $total Number of updated plugins.
	 * @return string
	 */
	private static function summary( $total ) {
		if ( 0 === $total ) {
			return __( 'No plugin updates were recorded in this period.', 'sferraz-update-report' );
		}
		/* translators: %d: number of updated plugins. */
		return sprintf( _n( '%d plugin updated successfully', '%d plugins updated successfully', $total, 'sferraz-update-report' ), $total );
	}

	/**
	 * Plain-text version of the report (for e-mails).
	 *
	 * @param array $data Report data.
	 * @return string
	 */
	private static function plain_text( $data ) {
		$total = count( $data['entries'] );
		$text  = __( 'PLUGIN UPDATE REPORT', 'sferraz-update-report' ) . "\n";
		/* translators: 1: site name, 2: site address. */
		$text .= sprintf( __( 'Site: %1$s (%2$s)', 'sferraz-update-report' ), $data['site'], $data['domain'] ) . "\n";
		/* translators: %s: date or period. */
		$text .= sprintf( __( 'Date: %s', 'sferraz-update-report' ), $data['period'] ) . "\n\n";
		$text .= self::summary( $total ) . ( $total ? ':' : '' ) . "\n";
		if ( $total ) {
			$text .= "\n";
			foreach ( $data['entries'] as $entry ) {
				$text .= '• ' . $entry['n'] . ': ' . $entry['from'] . ' → ' . $entry['to'] . "\n";
			}
		}
		if ( '' !== $data['notes'] ) {
			$text .= "\n" . __( 'Notes:', 'sferraz-update-report' ) . "\n" . $data['notes'] . "\n";
		}
		if ( '' !== $data['company'] ) {
			/* translators: %s: person or company responsible. */
			$text .= "\n" . sprintf( __( 'Prepared by: %s', 'sferraz-update-report' ), $data['company'] ) . "\n";
		}
		return $text;
	}

	/* ==================================================================
	 * URLs and assets
	 * ================================================================== */

	/**
	 * Base admin URL.
	 *
	 * @return string
	 */
	private static function base_url() {
		return is_multisite() ? network_admin_url( 'admin.php' ) : admin_url( 'admin.php' );
	}

	/**
	 * URL of the report page.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	private static function page_url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE_SLUG ), $args ), self::base_url() );
	}

	/**
	 * Current filters as query arguments.
	 *
	 * @param array $data Report data.
	 * @return array
	 */
	private static function filter_args( $data ) {
		$args = array(
			'from'   => $data['from'],
			'to'     => $data['to'],
			'filter' => 1,
		);
		if ( $data['merge'] ) {
			$args['merge'] = 1;
		}
		if ( '' !== $data['notes'] ) {
			$args['notes'] = rawurlencode( $data['notes'] );
		}
		return $args;
	}

	/**
	 * Registers styles and scripts.
	 */
	private static function register_assets() {
		$url = plugin_dir_url( SFERRAZ_UR_FILE );
		wp_register_style( 'sfur-report', $url . 'css/report.css', array(), self::asset_version( 'css/report.css' ) );
		wp_register_style( 'sfur-admin', $url . 'css/admin.css', array( 'sfur-report' ), self::asset_version( 'css/admin.css' ) );
		wp_register_style( 'sfur-print', $url . 'css/print.css', array( 'sfur-report' ), self::asset_version( 'css/print.css' ) );
		wp_register_script( 'sfur-admin', $url . 'js/admin.js', array(), self::asset_version( 'js/admin.js' ), true );
		wp_register_script( 'sfur-print', $url . 'js/print.js', array(), self::asset_version( 'js/print.js' ), true );
	}

	/**
	 * Asset version that changes whenever the file changes, so browsers never keep an old copy.
	 *
	 * @param string $file Path relative to the plugin folder.
	 * @return string
	 */
	private static function asset_version( $file ) {
		$path = plugin_dir_path( SFERRAZ_UR_FILE ) . $file;
		return file_exists( $path ) ? SFERRAZ_UR_VERSION . '.' . filemtime( $path ) : SFERRAZ_UR_VERSION;
	}

	/**
	 * Enqueues assets on the report page only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function enqueue_assets( $hook ) {
		if ( $hook !== self::$page_hook ) {
			return;
		}
		self::register_assets();
		wp_enqueue_style( 'sfur-admin' );
		if ( function_exists( 'wp_enqueue_media' ) ) {
			wp_enqueue_media();
		}
		wp_enqueue_script( 'sfur-admin' );
		wp_localize_script(
			'sfur-admin',
			'sferrazUrL10n',
			array(
				'chooseLogo'    => __( 'Choose logo', 'sferraz-update-report' ),
				'useImage'      => __( 'Use this image', 'sferraz-update-report' ),
				'confirmDelete' => __( 'Delete the whole update history? This cannot be undone.', 'sferraz-update-report' ),
				'headerChosen'  => in_array( get_option( self::OPTION_HEADER, '' ), array( 'dark', 'light' ), true ),
			)
		);
	}

	/* ==================================================================
	 * Admin
	 * ================================================================== */

	/**
	 * Adds a "View report" link on the Plugins screen.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'View report', 'sferraz-update-report' ) . '</a>' );
		return $links;
	}

	/**
	 * Adds the menu item.
	 */
	public static function register_menu() {
		self::$page_hook = add_menu_page(
			__( 'Plugin update reports', 'sferraz-update-report' ),
			__( 'Update Reports', 'sferraz-update-report' ),
			'update_plugins',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' ),
			'dashicons-clipboard',
			66
		);
	}

	/**
	 * Handles print view, CSV export and form submissions.
	 */
	public static function handle_actions() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only routes the request; each action verifies its own nonce below.
		if ( ! isset( $_GET['page'] ) || self::PAGE_SLUG !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}
		if ( ! current_user_can( 'update_plugins' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified right after.
		if ( isset( $_GET['sferraz_ur_print'] ) ) {
			check_admin_referer( 'sferraz_ur_print' );
			self::render_print_view();
			exit;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified right after.
		if ( isset( $_GET['sferraz_ur_csv'] ) ) {
			check_admin_referer( 'sferraz_ur_csv' );
			self::send_csv();
			exit;
		}

		if ( isset( $_POST['sferraz_ur_action'] ) ) {
			check_admin_referer( 'sferraz_ur_actions' );
			$action  = sanitize_key( wp_unslash( $_POST['sferraz_ur_action'] ) );
			$message = '';
			if ( 'save' === $action ) {
				$company = isset( $_POST['sferraz_ur_company'] ) ? sanitize_text_field( wp_unslash( $_POST['sferraz_ur_company'] ) ) : '';
				$logo    = isset( $_POST['sferraz_ur_logo'] ) ? esc_url_raw( trim( sanitize_text_field( wp_unslash( $_POST['sferraz_ur_logo'] ) ) ) ) : '';
				update_option( self::OPTION_COMPANY, $company );
				update_option( self::OPTION_LOGO, $logo );
				$header = isset( $_POST['sferraz_ur_header'] ) ? sanitize_key( wp_unslash( $_POST['sferraz_ur_header'] ) ) : 'dark';
				update_option( self::OPTION_HEADER, 'light' === $header ? 'light' : 'dark' );
				$message = 'saved';
			} elseif ( 'clear' === $action ) {
				update_option( self::OPTION_LOG, array() );
				$message = 'cleared';
			}
			wp_safe_redirect( self::page_url( array( 'sferraz_ur_msg' => $message ) ) );
			exit;
		}
	}

	/**
	 * Makes a value safe for a CSV cell (also prevents spreadsheet formula injection).
	 *
	 * @param string $value Cell value.
	 * @return string
	 */
	private static function csv_cell( $value ) {
		$value = (string) $value;
		if ( '' !== $value && false !== strpos( '=+-@', $value[0] ) ) {
			$value = "'" . $value;
		}
		return '"' . str_replace( '"', '""', $value ) . '"';
	}

	/**
	 * Sends the report as a CSV download.
	 */
	private static function send_csv() {
		$data  = self::report_data();
		$host  = function_exists( 'wp_parse_url' ) ? wp_parse_url( home_url(), PHP_URL_HOST ) : 'site';
		$name  = 'plugin-updates-' . sanitize_file_name( (string) $host ) . '-' . $data['from'] . ( $data['one_day'] ? '' : '_' . $data['to'] ) . '.csv';
		$rows  = array(
			array(
				__( 'Plugin', 'sferraz-update-report' ),
				__( 'Previous version', 'sferraz-update-report' ),
				__( 'New version', 'sferraz-update-report' ),
				__( 'Date', 'sferraz-update-report' ),
				__( 'Updated by', 'sferraz-update-report' ),
			),
		);
		foreach ( $data['entries'] as $entry ) {
			$rows[] = array(
				$entry['n'],
				$entry['from'],
				$entry['to'],
				self::local_date( 'Y-m-d H:i', $entry['t'] ),
				self::actor_label( $entry['u'] ),
			);
		}
		$csv = "\xEF\xBB\xBF";
		foreach ( $rows as $row ) {
			$csv .= implode( ';', array_map( array( __CLASS__, 'csv_cell' ), $row ) ) . "\r\n";
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file download (not HTML); every cell is quoted by csv_cell().
	}

	/**
	 * The report itself (same markup on screen and on paper).
	 *
	 * @param array $data Report data.
	 */
	private static function render_report( $data ) {
		$total = count( $data['entries'] );
		$brand = '' !== $data['company'] ? $data['company'] : $data['site'];
		?>
		<div class="sfur-doc sfur-header-<?php echo esc_attr( $data['header'] ); ?>">
			<div class="sfur-head">
				<div class="sfur-brand">
					<?php if ( '' !== $data['logo'] ) : ?>
						<img src="<?php echo esc_url( $data['logo'] ); ?>" alt="<?php echo esc_attr( $brand ); ?>" width="240" height="56">
					<?php else : ?>
						<div class="sfur-brand-text"><?php echo esc_html( $brand ); ?></div>
					<?php endif; ?>
				</div>
				<div class="sfur-title">
					<div class="sfur-kicker"><?php esc_html_e( 'Maintenance report', 'sferraz-update-report' ); ?></div>
					<div class="sfur-h1"><?php esc_html_e( 'Plugin Updates', 'sferraz-update-report' ); ?></div>
				</div>
			</div>
			<div class="sfur-stripe"></div>

			<div class="sfur-body">
				<div class="sfur-info">
					<div><span class="sfur-label"><?php esc_html_e( 'Site', 'sferraz-update-report' ); ?></span><span class="sfur-value"><?php echo esc_html( $data['site'] ); ?></span></div>
					<div><span class="sfur-label"><?php esc_html_e( 'Address', 'sferraz-update-report' ); ?></span><span class="sfur-value"><?php echo esc_html( $data['domain'] ); ?></span></div>
					<div>
						<span class="sfur-label"><?php echo $data['one_day'] ? esc_html__( 'Date', 'sferraz-update-report' ) : esc_html__( 'Period', 'sferraz-update-report' ); ?></span>
						<span class="sfur-value"><?php echo esc_html( $data['period'] ); ?></span>
					</div>
				</div>

				<div class="sfur-summary<?php echo $total ? '' : ' sfur-empty'; ?>">
					<span class="sfur-icon"><?php echo esc_html( $total ? '✓' : '–' ); ?></span>
					<span><?php echo esc_html( self::summary( $total ) ); ?></span>
				</div>

				<?php if ( $total ) : ?>
					<table class="sfur-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Plugin', 'sferraz-update-report' ); ?></th>
								<th><?php esc_html_e( 'Previous version → new', 'sferraz-update-report' ); ?></th>
								<th><?php esc_html_e( 'Status', 'sferraz-update-report' ); ?></th>
								<th><?php echo $data['one_day'] ? esc_html__( 'Time', 'sferraz-update-report' ) : esc_html__( 'Date', 'sferraz-update-report' ); ?></th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ( $data['entries'] as $entry ) : ?>
							<tr>
								<td class="sfur-name"><?php echo esc_html( $entry['n'] ); ?></td>
								<td>
									<span class="sfur-v"><?php echo esc_html( $entry['from'] ); ?></span><span class="sfur-arrow">&rarr;</span><span class="sfur-v sfur-v-new"><?php echo esc_html( $entry['to'] ); ?></span>
								</td>
								<td><span class="sfur-status"><?php esc_html_e( 'Updated', 'sferraz-update-report' ); ?></span></td>
								<td class="sfur-date">
									<?php
									$format = $data['one_day'] ? get_option( 'time_format' ) : get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
									echo esc_html( self::local_date( $format, $entry['t'] ) );
									?>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>

				<?php if ( '' !== $data['notes'] ) : ?>
					<div class="sfur-notes">
						<span class="sfur-label"><?php esc_html_e( 'Notes', 'sferraz-update-report' ); ?></span>
						<?php echo nl2br( esc_html( $data['notes'] ) ); ?>
					</div>
				<?php endif; ?>

				<div class="sfur-foot">
					<span>
						<?php if ( '' !== $data['company'] ) : ?>
							<?php esc_html_e( 'Prepared by:', 'sferraz-update-report' ); ?> <strong><?php echo esc_html( $data['company'] ); ?></strong>
						<?php endif; ?>
					</span>
					<span>
						<?php
						printf(
							/* translators: 1: date, 2: time. */
							esc_html__( 'Report generated on %1$s at %2$s', 'sferraz-update-report' ),
							esc_html( self::local_date( get_option( 'date_format' ), time() ) ),
							esc_html( self::local_date( get_option( 'time_format' ), time() ) )
						);
						?>
					</span>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Clean page with only the report, for printing / saving as PDF.
	 */
	private static function render_print_view() {
		$data = self::report_data();
		self::register_assets();
		/* translators: 1: site name, 2: date (YYYY-MM-DD). Also used as the default PDF file name. */
		$title = sprintf( __( 'Plugin Update Report - %1$s - %2$s', 'sferraz-update-report' ), $data['site'], $data['one_day'] ? $data['from'] : $data['from'] . '_' . $data['to'] );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $title ); ?></title>
		<?php wp_print_styles( array( 'sfur-print' ) ); ?>
</head>
<body class="sfur-print-view">
<div class="sfur-toolbar">
	<span><?php esc_html_e( 'Tip: in the print dialog, choose "Save as PDF".', 'sferraz-update-report' ); ?></span>
	<button type="button" id="sfur-print-btn"><?php esc_html_e( 'Print / Save as PDF', 'sferraz-update-report' ); ?></button>
</div>
<div class="sfur-sheet">
		<?php self::render_report( $data ); ?>
</div>
		<?php wp_print_scripts( array( 'sfur-print' ) ); ?>
</body>
</html>
		<?php
	}

	/**
	 * Admin page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'sferraz-update-report' ) );
		}

		$data      = self::report_data();
		$filters   = self::filter_args( $data );
		$print_url = wp_nonce_url( self::page_url( array_merge( $filters, array( 'sferraz_ur_print' => 1 ) ) ), 'sferraz_ur_print' );
		$csv_url   = wp_nonce_url( self::page_url( array_merge( $filters, array( 'sferraz_ur_csv' => 1 ) ) ), 'sferraz_ur_csv' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only message after redirect.
		$message = isset( $_GET['sferraz_ur_msg'] ) ? sanitize_key( wp_unslash( $_GET['sferraz_ur_msg'] ) ) : '';

		// Updates available right now (the "before" list).
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$installed = get_plugins();
		$updates   = get_site_transient( 'update_plugins' );
		$pending   = array();
		if ( $updates && ! empty( $updates->response ) ) {
			foreach ( (array) $updates->response as $file => $item ) {
				if ( ! isset( $installed[ $file ] ) ) {
					continue;
				}
				$pending[] = array(
					'n'    => $installed[ $file ]['Name'],
					'from' => $installed[ $file ]['Version'],
					'to'   => ( is_object( $item ) && isset( $item->new_version ) ) ? $item->new_version : '?',
				);
			}
			usort( $pending, array( __CLASS__, 'sort_by_name' ) );
		}
		?>
		<div class="wrap sfur-wrap">
			<h1><?php esc_html_e( 'Plugin update reports', 'sferraz-update-report' ); ?></h1>

			<?php if ( 'saved' === $message ) : ?>
				<div class="notice notice-success updated is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'sferraz-update-report' ); ?></p></div>
			<?php elseif ( 'cleared' === $message ) : ?>
				<div class="notice notice-success updated is-dismissible"><p><?php esc_html_e( 'History deleted.', 'sferraz-update-report' ); ?></p></div>
			<?php endif; ?>

			<div class="sfur-box sfur-filters">
				<form method="get" action="<?php echo esc_url( self::base_url() ); ?>">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>">
					<input type="hidden" name="filter" value="1">
					<label><?php esc_html_e( 'From', 'sferraz-update-report' ); ?> <input type="date" name="from" value="<?php echo esc_attr( $data['from'] ); ?>"></label>
					<label><?php esc_html_e( 'To', 'sferraz-update-report' ); ?> <input type="date" name="to" value="<?php echo esc_attr( $data['to'] ); ?>"></label>
					<label><input type="checkbox" name="merge" value="1" <?php checked( $data['merge'] ); ?>> <?php esc_html_e( 'Merge repeated updates of the same plugin', 'sferraz-update-report' ); ?></label>
					<p>
						<label for="sfur-notes" class="sfur-block-label"><?php esc_html_e( 'Notes to include in the report (optional)', 'sferraz-update-report' ); ?></label>
						<textarea id="sfur-notes" name="notes" rows="3" placeholder="<?php esc_attr_e( 'e.g. Plugin X was not updated due to an incompatibility with the theme.', 'sferraz-update-report' ); ?>"><?php echo esc_textarea( $data['notes'] ); ?></textarea>
					</p>
					<?php submit_button( __( 'Generate report', 'sferraz-update-report' ), 'primary', '', false ); ?>
				</form>
			</div>

			<div class="sfur-buttons">
				<a class="button button-primary" href="<?php echo esc_url( $print_url ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-media-document"></span><?php esc_html_e( 'Print / Save as PDF', 'sferraz-update-report' ); ?></a>
				<button type="button" class="button" id="sfur-copy"><span class="dashicons dashicons-admin-page"></span><?php esc_html_e( 'Copy text', 'sferraz-update-report' ); ?></button>
				<a class="button" href="<?php echo esc_url( $csv_url ); ?>"><span class="dashicons dashicons-media-spreadsheet"></span><?php esc_html_e( 'Export CSV', 'sferraz-update-report' ); ?></a>
				<span class="sfur-copied" id="sfur-copied"><?php esc_html_e( 'Copied!', 'sferraz-update-report' ); ?></span>
			</div>
			<textarea id="sfur-text" class="sfur-offscreen" readonly aria-hidden="true" tabindex="-1"><?php echo esc_textarea( self::plain_text( $data ) ); ?></textarea>

			<?php self::render_report( $data ); ?>

			<div class="sfur-box">
				<h2><?php esc_html_e( 'Updates available right now', 'sferraz-update-report' ); ?></h2>
				<?php if ( $pending ) : ?>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Plugin', 'sferraz-update-report' ); ?></th><th><?php esc_html_e( 'Current version', 'sferraz-update-report' ); ?></th><th><?php esc_html_e( 'New version', 'sferraz-update-report' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $pending as $item ) : ?>
							<tr>
								<td><?php echo esc_html( $item['n'] ); ?></td>
								<td><?php echo esc_html( $item['from'] ); ?></td>
								<td><?php echo esc_html( $item['to'] ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php else : ?>
					<p><?php esc_html_e( 'All plugins are up to date.', 'sferraz-update-report' ); ?></p>
				<?php endif; ?>
			</div>

			<div class="sfur-box">
				<h2><?php esc_html_e( 'Report settings', 'sferraz-update-report' ); ?></h2>
				<form method="post" action="<?php echo esc_url( self::page_url() ); ?>" id="sfur-settings-form">
					<?php wp_nonce_field( 'sferraz_ur_actions' ); ?>
					<input type="hidden" name="sferraz_ur_action" value="save">
					<table class="form-table">
						<tr>
							<th scope="row"><label for="sfur-company"><?php esc_html_e( 'Prepared by / company', 'sferraz-update-report' ); ?></label></th>
							<td>
								<input type="text" id="sfur-company" name="sferraz_ur_company" class="regular-text" value="<?php echo esc_attr( $data['company'] ); ?>">
								<p class="description"><?php esc_html_e( 'Shown at the top (when there is no logo) and in the report footer.', 'sferraz-update-report' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="sfur-logo"><?php esc_html_e( 'Logo', 'sferraz-update-report' ); ?></label></th>
							<td>
								<input type="url" id="sfur-logo" name="sferraz_ur_logo" class="regular-text" value="<?php echo esc_attr( $data['logo'] ); ?>" placeholder="https://">
								<button type="button" class="button" id="sfur-choose-logo"><?php esc_html_e( 'Choose image', 'sferraz-update-report' ); ?></button>
								<button type="button" class="button-link sfur-remove-logo" id="sfur-remove-logo"<?php echo '' === $data['logo'] ? ' hidden' : ''; ?>><?php esc_html_e( 'Remove logo', 'sferraz-update-report' ); ?></button>
								<p class="description"><?php esc_html_e( 'The logo is saved as soon as you choose it. A transparent PNG works best.', 'sferraz-update-report' ); ?></p>
								<div class="sfur-logo-preview sfur-preview-<?php echo esc_attr( $data['header'] ); ?>" id="sfur-logo-preview">
									<?php if ( '' !== $data['logo'] ) : ?>
										<img src="<?php echo esc_url( $data['logo'] ); ?>" alt="">
									<?php endif; ?>
								</div>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="sfur-header"><?php esc_html_e( 'Header style', 'sferraz-update-report' ); ?></label></th>
							<td>
								<select id="sfur-header" name="sferraz_ur_header">
									<option value="light" <?php selected( $data['header'], 'light' ); ?>><?php esc_html_e( 'Light (best for dark logos)', 'sferraz-update-report' ); ?></option>
									<option value="dark" <?php selected( $data['header'], 'dark' ); ?>><?php esc_html_e( 'Dark (best for white logos)', 'sferraz-update-report' ); ?></option>
								</select>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Save settings', 'sferraz-update-report' ), 'primary', '', false ); ?>
				</form>
			</div>

			<div class="sfur-box">
				<h2><?php esc_html_e( 'History', 'sferraz-update-report' ); ?></h2>
				<form method="post" action="<?php echo esc_url( self::page_url() ); ?>" id="sfur-clear-form">
					<?php wp_nonce_field( 'sferraz_ur_actions' ); ?>
					<input type="hidden" name="sferraz_ur_action" value="clear">
					<?php submit_button( __( 'Delete history', 'sferraz-update-report' ), 'delete', '', false ); ?>
				</form>
			</div>
		</div>
		<?php
	}
}

SFerraz_Update_Report::init();
