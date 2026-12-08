<?php
/**
 * Plugin Name: GoodTeam Admin Performance Controls
 * Description: Admin performance controls for remote request blocking, notices, dashboard widgets, admin assets, transient churn monitoring, and autoloaded options scanning.
 * Version: 1.6.8
 * Author: Good Plugin Team
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: goodteam-admin-performance-controls
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GoodTeam_Admin_Performance {

	const VERSION = '1.6.8';

	const OPT_ENDPOINTS  = 'gpt_ahag_endpoints';
	const OPT_HTTP_LOG   = 'gpt_ahag_http_log';
	const OPT_HTTP_RULES = 'gpt_ahag_http_rules';
	const OPT_NOTICES    = 'gpt_ahag_notice_settings';
	const OPT_WIDGETS    = 'gpt_ahag_widget_settings';
	const OPT_ASSETS     = 'gpt_ahag_asset_settings';
	const OPT_ASSET_LOG  = 'gpt_ahag_asset_log';
	const OPT_TRANS_LOG  = 'gpt_ahag_transient_log';

	private static $instance = null;

	private $endpoint_key   = '';
	private $endpoint_label = '';
	private $http_log       = array();
	private $transient_log  = array();

	private function normalize_plugin_brand_text( $value ) {
		if ( ! is_string( $value ) ) {
			return $value;
		}

		$old_labels = array(
			'Admin HTTP API Guard',
			'Admin HTTP Api Guard',
			'Admin Http API Guard',
			'Admin Http Api Guard',
		);

		return str_replace( $old_labels, 'GoodTeam Admin Performance Controls', $value );
	}

	private function normalize_source_label( $label, $slug = '' ) {
		$label = $this->normalize_plugin_brand_text( $label );
		$slug  = is_string( $slug ) ? sanitize_key( $slug ) : '';

		if ( in_array( $slug, array( 'admin-http-api-guard', 'goodteam-admin-performance-controls' ), true ) ) {
			return 'GoodTeam Admin Performance Controls';
		}

		return $label;
	}

	private function normalize_log_record_for_display( $record ) {
		if ( ! is_array( $record ) ) {
			return $record;
		}

		$source_slug  = isset( $record['source_slug'] ) ? $record['source_slug'] : '';
		$source_label = isset( $record['source_label'] ) ? $record['source_label'] : '';
		$host         = isset( $record['host'] ) ? $record['host'] : '';

		$record['source_label'] = $this->normalize_source_label( $source_label, $source_slug );

		if ( isset( $record['label'] ) ) {
			$record['label'] = $this->normalize_plugin_brand_text( $record['label'] );
		}

		if ( in_array( sanitize_key( $source_slug ), array( 'admin-http-api-guard', 'goodteam-admin-performance-controls' ), true ) && is_string( $host ) && '' !== $host ) {
			$record['label'] = 'GoodTeam Admin Performance Controls request to ' . $host;
		}

		return $record;
	}

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'menus' ), 20 );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar_menu' ), 100 );
		add_action( 'admin_footer', array( $this, 'render_current_page_http_modal' ), 100 );
		add_action( 'admin_footer', array( $this, 'render_current_page_assets_modal' ), 101 );
		add_action( 'admin_footer', array( $this, 'render_notice_toggle_footer' ), 102 );
		add_action( 'wp_ajax_gpt_ahag_current_page_http', array( $this, 'ajax_current_page_http' ) );
		add_action( 'wp_ajax_gpt_ahag_save_current_page_http', array( $this, 'ajax_save_current_page_http' ) );
		add_action( 'wp_ajax_gpt_ahag_current_page_assets', array( $this, 'ajax_current_page_assets' ) );
		add_action( 'wp_ajax_gpt_ahag_save_current_page_assets', array( $this, 'ajax_save_current_page_assets' ) );
		add_action( 'wp_ajax_gpt_ahag_toggle_current_page_notices', array( $this, 'ajax_toggle_current_page_notices' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ), 9999 );
		add_action( 'admin_init', array( $this, 'discover_admin_menu_pages' ), 20 );
		add_action( 'current_screen', array( $this, 'capture_screen' ), 1 );

		add_filter( 'pre_http_request', array( $this, 'pre_http_request' ), 10, 3 );
		add_action( 'shutdown', array( $this, 'save_http_log' ), 9 );
		add_action( 'shutdown', array( $this, 'save_transient_log' ), 10 );

		add_action( 'admin_head', array( $this, 'hide_notices_css' ), 999 );
		add_action( 'wp_dashboard_setup', array( $this, 'dashboard_widgets' ), 9999 );

		add_action( 'update_option', array( $this, 'log_updated_option' ), 10, 3 );
		add_action( 'add_option', array( $this, 'log_added_option' ), 10, 2 );

		add_action( 'admin_post_gpt_ahag_save_http', array( $this, 'save_http' ) );
		add_action( 'admin_post_gpt_ahag_clear_http', array( $this, 'clear_http' ) );
		add_action( 'admin_post_gpt_ahag_save_notices', array( $this, 'save_notices' ) );
		add_action( 'admin_post_gpt_ahag_save_widgets', array( $this, 'save_widgets' ) );
		add_action( 'admin_post_gpt_ahag_save_assets', array( $this, 'save_assets' ) );
		add_action( 'admin_post_gpt_ahag_clear_assets', array( $this, 'clear_assets' ) );
		add_action( 'admin_post_gpt_ahag_clear_transients', array( $this, 'clear_transients' ) );
	}

	public function menus() {
		add_menu_page( 'GoodTeam Admin Performance Controls', 'Admin Performance', 'manage_options', 'goodteam-admin-performance-controls', array( $this, 'page_dashboard' ), 'dashicons-shield', 58 );
		add_submenu_page( 'goodteam-admin-performance-controls', 'GoodTeam Dashboard', 'Dashboard', 'manage_options', 'goodteam-admin-performance-controls', array( $this, 'page_dashboard' ) );
		add_submenu_page( 'goodteam-admin-performance-controls', 'Remote Requests', 'Remote Requests', 'manage_options', 'goodteam-admin-performance-controls-http', array( $this, 'page_http' ) );
		add_submenu_page( 'goodteam-admin-performance-controls', 'Admin Notices', 'Admin Notices', 'manage_options', 'goodteam-admin-performance-controls-notices', array( $this, 'page_notices' ) );
		add_submenu_page( 'goodteam-admin-performance-controls', 'Dashboard Widgets', 'Dashboard Widgets', 'manage_options', 'goodteam-admin-performance-controls-widgets', array( $this, 'page_widgets' ) );
		add_submenu_page( 'goodteam-admin-performance-controls', 'Admin Scripts', 'Admin Scripts', 'manage_options', 'goodteam-admin-performance-controls-scripts', array( $this, 'page_scripts' ) );
		add_submenu_page( 'goodteam-admin-performance-controls', 'WooCommerce Checks', 'WooCommerce Checks', 'manage_options', 'goodteam-admin-performance-controls-woocommerce', array( $this, 'page_wc_checks' ) );
		add_submenu_page( 'goodteam-admin-performance-controls', 'Cache & Transients', 'Cache & Transients', 'manage_options', 'goodteam-admin-performance-controls-cache', array( $this, 'page_cache' ) );
		add_submenu_page( 'goodteam-admin-performance-controls', 'Autoloaded Options', 'Autoloaded Options', 'manage_options', 'goodteam-admin-performance-controls-autoload', array( $this, 'page_autoload' ) );
	}

	public function admin_assets() {
		$this->capture_page_assets();
		$this->dequeue_selected_assets();

		wp_register_style( 'goodteam-admin-performance-controls-admin', false, array(), self::VERSION );
		wp_enqueue_style( 'goodteam-admin-performance-controls-admin' );
		wp_add_inline_style(
			'goodteam-admin-performance-controls-admin',
			'.gpt-ahag-card{background:#fff;border:1px solid #ccd0d4;border-radius:6px;padding:16px;margin:16px 0;max-width:1200px}' .
			'.gpt-ahag-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;max-width:1200px}' .
			'.gpt-ahag-small{color:#646970;font-size:12px}' .
			'.gpt-ahag-danger{color:#b32d2e;font-weight:600}' .
			'.gpt-ahag-ok{color:#008a20;font-weight:600}' .
			'.gpt-ahag-endpoint-search{width:100%;max-width:520px;margin:8px 0 12px 0}' .
			'.gpt-ahag-endpoint-table .column-actions{white-space:nowrap;width:260px}' .
			'.gpt-ahag-endpoint-table .gpt-ahag-active-row{background:#f0f6fc}' .
			'.gpt-ahag-badge{display:inline-block;border-radius:999px;padding:2px 8px;background:#f0f0f1;font-size:12px;color:#50575e}' .
			'.gpt-ahag-badge-green{background:#edfaef;color:#008a20}' .
			'.gpt-ahag-warning{color:#996800;font-weight:600}' .
			'.gpt-ahag-notice-toggle-wrap{display:none;padding:10px 20px;background:#fff8e5;border-left:4px solid #dba617;margin:10px 20px 10px 2px}' .
			'.gpt-ahag-notices-hidden .notice,.gpt-ahag-notices-hidden .updated,.gpt-ahag-notices-hidden .error,.gpt-ahag-notices-hidden div[class*="notice"],.gpt-ahag-notices-hidden div[class*="updated"],.gpt-ahag-notices-hidden div[class*="error"]{display:none!important}' .
			'.gpt-ahag-notices-hidden .gpt-ahag-notice-toggle-wrap{display:block!important}' .
			'.gpt-ahag-notices-shown .notice,.gpt-ahag-notices-shown .updated,.gpt-ahag-notices-shown .error,.gpt-ahag-notices-shown div[class*="notice"],.gpt-ahag-notices-shown div[class*="updated"],.gpt-ahag-notices-shown div[class*="error"]{display:block!important}'
		);

		wp_register_script( 'goodteam-admin-performance-controls-admin', false, array(), self::VERSION, true );
		wp_enqueue_script( 'goodteam-admin-performance-controls-admin' );
		wp_add_inline_script(
			'goodteam-admin-performance-controls-admin',
			'document.addEventListener("DOMContentLoaded",function(){var btn=document.getElementById("gpt-ahag-show-notices");if(btn){btn.addEventListener("click",function(e){e.preventDefault();document.body.classList.remove("gpt-ahag-notices-hidden");document.body.classList.add("gpt-ahag-notices-shown");var w=document.querySelector(".gpt-ahag-notice-toggle-wrap");if(w){w.style.display="none";}});}});'
		);
	}


	private function get_current_admin_script_name() {
		return isset( $_SERVER['PHP_SELF'] ) ? basename( sanitize_text_field( wp_unslash( $_SERVER['PHP_SELF'] ) ) ) : '';
	}

	private function is_protected_admin_page() {
		if ( ! is_admin() ) {
			return false;
		}

		$script = $this->get_current_admin_script_name();

		$protected_scripts = array(
			'plugins.php',
			'plugin-install.php',
			'update-core.php',
			'update.php',
			'themes.php',
			'theme-install.php',
			'plugin-editor.php',
			'theme-editor.php',
		);

		if ( in_array( $script, $protected_scripts, true ) ) {
			return true;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing check for update and plugin management pages.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		$protected_pages = array(
			'plugin-install',
			'update-core',
			'updates',
		);

		return in_array( $page, $protected_pages, true );
	}



	private function is_protected_endpoint_key( $endpoint_key ) {
		$protected = array(
			'screen:plugins.php',
			'screen:plugin-install.php',
			'screen:update-core.php',
			'screen:update.php',
			'screen:themes.php',
			'screen:theme-install.php',
			'screen:plugin-editor.php',
			'screen:theme-editor.php',
			'page:plugin-install',
			'page:update-core',
			'page:updates',
		);

		return in_array( $endpoint_key, $protected, true );
	}


	private function current_endpoint_key( $screen = null ) {
		if ( $this->endpoint_key ) {
			return $this->endpoint_key;
		}

		if ( ! $screen && function_exists( 'get_current_screen' ) ) {
			$screen = get_current_screen();
		}

		if ( $screen && ! empty( $screen->id ) ) {
			$screen_id = sanitize_key( $screen->id );

			if ( ! empty( $screen->post_type ) ) {
				return 'screen:' . $screen_id . ':post_type:' . sanitize_key( $screen->post_type );
			}

			return 'screen:' . $screen_id;
		}

		$script = isset( $_SERVER['PHP_SELF'] ) ? basename( sanitize_text_field( wp_unslash( $_SERVER['PHP_SELF'] ) ) ) : 'admin.php';

		return 'screen:' . sanitize_key( $script );
	}

	private function endpoint_label_from_screen( $screen ) {
		if ( $screen && ! empty( $screen->base ) && ! empty( $screen->id ) && false !== strpos( $screen->id, '_page_' ) ) {
			return 'Admin Page: ' . sanitize_text_field( $screen->id );
		}

		if ( isset( $screen->post_type ) && $screen->post_type ) {
			$obj = get_post_type_object( $screen->post_type );
			$name = $obj && ! empty( $obj->labels->name ) ? $obj->labels->name : $screen->post_type;

			if ( isset( $screen->base ) && 'post' === $screen->base ) {
				return 'Edit ' . $name;
			}

			return $name;
		}

		return isset( $screen->id ) ? $screen->id : $this->current_endpoint_key( $screen );
	}

	public function capture_screen( $screen ) {
		if ( ! is_admin() || ! $screen || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$this->endpoint_key = $this->current_endpoint_key( $screen );
		$this->endpoint_label = $this->endpoint_label_from_screen( $screen );

		$endpoints = get_option( self::OPT_ENDPOINTS, array() );
		if ( ! is_array( $endpoints ) ) {
			$endpoints = array();
		}

		$endpoints[ $this->endpoint_key ] = array(
			'key'       => $this->endpoint_key,
			'label'     => $this->endpoint_label,
			'last_seen' => time(),
			'type'      => 'visited',
		);

		update_option( self::OPT_ENDPOINTS, $endpoints, false );
	}

	public function discover_admin_menu_pages() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		global $menu, $submenu;

		$endpoints = get_option( self::OPT_ENDPOINTS, array() );
		if ( ! is_array( $endpoints ) ) {
			$endpoints = array();
		}

		foreach ( array( $menu, $submenu ) as $collection ) {
			if ( ! is_array( $collection ) ) {
				continue;
			}

			foreach ( $collection as $item_or_group ) {
				$items = isset( $item_or_group[2] ) ? array( $item_or_group ) : $item_or_group;

				if ( ! is_array( $items ) ) {
					continue;
				}

				foreach ( $items as $item ) {
					if ( empty( $item[2] ) ) {
						continue;
					}

					$slug = sanitize_text_field( $item[2] );
					$key = false !== strpos( $slug, '.php' ) ? 'screen:' . basename( $slug ) : 'page:' . sanitize_key( $slug );
					$label = isset( $item[0] ) ? wp_strip_all_tags( preg_replace( '/<span[^>]*>.*?<\/span>/i', '', $item[0] ) ) : $slug;

					if ( ! isset( $endpoints[ $key ] ) ) {
						$endpoints[ $key ] = array(
							'key'       => $key,
							'label'     => trim( html_entity_decode( $label ) ),
							'last_seen' => 0,
							'type'      => 'registered',
						);
					}
				}
			}
		}

		update_option( self::OPT_ENDPOINTS, $endpoints, false );
	}

	private function detect_source() {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Used intentionally to identify the plugin or theme source of an admin remote request.
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Used intentionally to identify the plugin or theme source of an admin remote request.
		$trace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 35 );
		$plugin_dir = wp_normalize_path( WP_PLUGIN_DIR );
		$theme_dir = wp_normalize_path( get_theme_root() );
		$wp_dir = wp_normalize_path( ABSPATH );

		foreach ( $trace as $item ) {
			if ( empty( $item['file'] ) ) {
				continue;
			}

			$file = wp_normalize_path( $item['file'] );

			if ( 0 === strpos( $file, $plugin_dir . '/' ) ) {
				$rel = str_replace( $plugin_dir . '/', '', $file );
				$parts = explode( '/', $rel );
				$slug = isset( $parts[0] ) ? $parts[0] : 'unknown-plugin';

				return array(
					'type'  => 'plugin',
					'slug'  => sanitize_key( $slug ),
					'label' => $this->normalize_source_label( ucwords( str_replace( array( '-', '_' ), ' ', $slug ) ), $slug ),
				);
			}

			if ( 0 === strpos( $file, $theme_dir . '/' ) ) {
				$rel = str_replace( $theme_dir . '/', '', $file );
				$parts = explode( '/', $rel );
				$slug = isset( $parts[0] ) ? $parts[0] : 'theme';

				return array(
					'type'  => 'theme',
					'slug'  => sanitize_key( $slug ),
					'label' => ucwords( str_replace( array( '-', '_' ), ' ', $slug ) ),
				);
			}

			if ( 0 === strpos( $file, $wp_dir . 'wp-admin/' ) || 0 === strpos( $file, $wp_dir . 'wp-includes/' ) ) {
				return array(
					'type'  => 'core',
					'slug'  => 'wordpress-core',
					'label' => 'WordPress Core',
				);
			}
		}

		return array(
			'type'  => 'unknown',
			'slug'  => 'unknown-source',
			'label' => 'Unknown Source',
		);
	}

	public function pre_http_request( $preempt, $args, $url ) {
		if ( ! is_admin() || $this->is_protected_admin_page() ) {
			return $preempt;
		}

		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) ) {
			return $preempt;
		}

		$endpoint = $this->current_endpoint_key();
		$source = $this->detect_source();
		if ( isset( $source['label'], $source['slug'] ) ) {
			$source['label'] = $this->normalize_source_label( $source['label'], $source['slug'] );
		}
		$method = isset( $args['method'] ) ? strtoupper( sanitize_text_field( $args['method'] ) ) : 'GET';
		$host = strtolower( sanitize_text_field( $parts['host'] ) );
		$path = isset( $parts['path'] ) ? sanitize_text_field( $parts['path'] ) : '/';
		$signature = md5( $method . '|' . $host . '|' . $path . '|' . $source['slug'] );

		$rules = get_option( self::OPT_HTTP_RULES, array() );
		if ( ! is_array( $rules ) ) {
			$rules = array();
		}

		$blocked = isset( $rules['blocked'][ $endpoint ] ) && is_array( $rules['blocked'][ $endpoint ] ) ? $rules['blocked'][ $endpoint ] : array();
		$block_all = ! empty( $rules['block_all'][ $endpoint ] );

		$should_block = $block_all || in_array( $signature, $blocked, true );

		$this->http_log[] = array(
			'signature'      => $signature,
			'method'         => $method,
			'host'           => $host,
			'path'           => $path,
			'source_label'   => $source['label'],
			'source_slug'    => $source['slug'],
			'source_type'    => $source['type'],
			'endpoint_key'   => $endpoint,
			'endpoint_label' => $this->endpoint_label ? $this->endpoint_label : $endpoint,
			'label'          => $source['label'] . ' request to ' . $host,
			'last_seen'      => time(),
			'count'          => 1,
			'blocked'        => $should_block ? 1 : 0,
		);

		if ( $should_block ) {
			return new WP_Error( 'gpt_ahag_blocked', 'GoodTeam Admin Performance Controls blocked this request on this admin page.' );
		}

		return $preempt;
	}

	public function save_http_log() {
		if ( empty( $this->http_log ) ) {
			return;
		}

		$saved = get_option( self::OPT_HTTP_LOG, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		foreach ( $this->http_log as $record ) {
			$record = $this->normalize_log_record_for_display( $record );
			$key = $record['endpoint_key'] . '|' . $record['signature'];

			if ( isset( $saved[ $key ] ) ) {
				$saved[ $key ]['count'] = isset( $saved[ $key ]['count'] ) ? absint( $saved[ $key ]['count'] ) + 1 : 2;
				$saved[ $key ]['last_seen'] = time();
				$saved[ $key ]['blocked'] = ! empty( $record['blocked'] ) ? 1 : $saved[ $key ]['blocked'];
				$saved[ $key ]['source_label'] = $record['source_label'];
				$saved[ $key ]['endpoint_label'] = $record['endpoint_label'];
			} else {
				$saved[ $key ] = $record;
			}
		}

		uasort( $saved, function( $a, $b ) { return intval( $b['last_seen'] ) <=> intval( $a['last_seen'] ); } );

		if ( count( $saved ) > 750 ) {
			$saved = array_slice( $saved, 0, 750, true );
		}

		update_option( self::OPT_HTTP_LOG, $saved, false );
	}

	public function hide_notices_css() {
		if ( ! is_admin() || $this->is_protected_admin_page() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin screen check.
		if ( isset( $_GET['page'] ) && 0 === strpos( sanitize_key( wp_unslash( $_GET['page'] ) ), 'goodteam-admin-performance-controls' ) ) {
			return;
		}

		$settings = get_option( self::OPT_NOTICES, array() );
		if ( ! is_array( $settings ) ) {
			return;
		}

		$hidden_pages = isset( $settings['hidden_endpoints'] ) && is_array( $settings['hidden_endpoints'] ) ? $settings['hidden_endpoints'] : array();
		$endpoint     = $this->current_endpoint_key();

		if ( ! in_array( $endpoint, $hidden_pages, true ) ) {
			return;
		}

		echo '<script id="goodteam-admin-performance-controls-hide-notices-js">document.addEventListener("DOMContentLoaded",function(){document.body.classList.add("gpt-ahag-notices-hidden");});</script>';
		echo '<div class="gpt-ahag-notice-toggle-wrap"><strong>Admin notices are hidden on this page by GoodTeam Admin Performance Controls.</strong> <button type="button" class="button button-secondary" id="gpt-ahag-show-notices">Show Admin Notices</button></div>';
	}

	public function dashboard_widgets() {
		global $wp_meta_boxes;

		$settings = get_option( self::OPT_WIDGETS, array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$known = isset( $settings['known'] ) && is_array( $settings['known'] ) ? $settings['known'] : array();
		$disabled = isset( $settings['disabled'] ) && is_array( $settings['disabled'] ) ? $settings['disabled'] : array();

		if ( isset( $wp_meta_boxes['dashboard'] ) && is_array( $wp_meta_boxes['dashboard'] ) ) {
			foreach ( $wp_meta_boxes['dashboard'] as $context => $priorities ) {
				if ( ! is_array( $priorities ) ) {
					continue;
				}
				foreach ( $priorities as $priority => $boxes ) {
					if ( ! is_array( $boxes ) ) {
						continue;
					}
					foreach ( $boxes as $id => $box ) {
						$known[ $id ] = array(
							'id'       => $id,
							'title'    => isset( $box['title'] ) ? wp_strip_all_tags( $box['title'] ) : $id,
							'context'  => $context,
							'priority' => $priority,
						);
						if ( in_array( $id, $disabled, true ) ) {
							unset( $wp_meta_boxes['dashboard'][ $context ][ $priority ][ $id ] );
						}
					}
				}
			}
		}

		$settings['known'] = $known;
		update_option( self::OPT_WIDGETS, $settings, false );
	}

	private function capture_page_assets() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		global $wp_scripts, $wp_styles;

		$endpoint = $this->current_endpoint_key();

		$log = get_option( self::OPT_ASSET_LOG, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}

		if ( ! isset( $log[ $endpoint ] ) ) {
			$log[ $endpoint ] = array( 'scripts' => array(), 'styles' => array() );
		}

		if ( $wp_scripts && ! empty( $wp_scripts->queue ) ) {
			foreach ( $wp_scripts->queue as $handle ) {
				$src = isset( $wp_scripts->registered[ $handle ] ) ? $wp_scripts->registered[ $handle ]->src : '';
				$log[ $endpoint ]['scripts'][ $handle ] = array( 'handle' => $handle, 'src' => $src, 'last_seen' => time() );
			}
		}

		if ( $wp_styles && ! empty( $wp_styles->queue ) ) {
			foreach ( $wp_styles->queue as $handle ) {
				$src = isset( $wp_styles->registered[ $handle ] ) ? $wp_styles->registered[ $handle ]->src : '';
				$log[ $endpoint ]['styles'][ $handle ] = array( 'handle' => $handle, 'src' => $src, 'last_seen' => time() );
			}
		}

		update_option( self::OPT_ASSET_LOG, $log, false );
	}

	private function dequeue_selected_assets() {
		if ( $this->is_protected_admin_page() ) {
			return;
		}

		$endpoint = $this->current_endpoint_key();
		$settings = get_option( self::OPT_ASSETS, array() );

		if ( ! is_array( $settings ) ) {
			return;
		}

		$protected_scripts = array( 'jquery', 'jquery-core', 'jquery-migrate', 'common', 'admin-bar', 'utils', 'wp-util', 'wp-hooks', 'wp-i18n', 'wp-api-fetch', 'updates', 'thickbox' );
		$protected_styles = array( 'wp-admin', 'common', 'forms', 'admin-menu', 'dashboard', 'list-tables', 'edit', 'revisions', 'media', 'themes', 'about', 'nav-menus', 'widgets', 'site-icon', 'l10n', 'buttons', 'dashicons', 'admin-bar' );

		if ( ! empty( $settings['scripts'][ $endpoint ] ) && is_array( $settings['scripts'][ $endpoint ] ) ) {
			foreach ( $settings['scripts'][ $endpoint ] as $handle ) {
				$handle = sanitize_key( $handle );
				if ( ! in_array( $handle, $protected_scripts, true ) ) {
					wp_dequeue_script( $handle );
				}
			}
		}

		if ( ! empty( $settings['styles'][ $endpoint ] ) && is_array( $settings['styles'][ $endpoint ] ) ) {
			foreach ( $settings['styles'][ $endpoint ] as $handle ) {
				$handle = sanitize_key( $handle );
				if ( ! in_array( $handle, $protected_styles, true ) ) {
					wp_dequeue_style( $handle );
				}
			}
		}
	}

	public function log_updated_option( $option, $old_value, $value ) {
		$this->maybe_log_transient( 'update', $option, $value );
	}

	public function log_added_option( $option, $value ) {
		$this->maybe_log_transient( 'add', $option, $value );
	}

	private function maybe_log_transient( $action, $option, $value ) {
		if ( ! is_admin() ) {
			return;
		}

		if ( 0 !== strpos( $option, '_transient_' ) && 0 !== strpos( $option, '_site_transient_' ) ) {
			return;
		}

		$source = $this->detect_source();
		$endpoint = $this->current_endpoint_key();

		$this->transient_log[] = array(
			'endpoint_key'   => $endpoint,
			'endpoint_label' => $this->endpoint_label ? $this->endpoint_label : $endpoint,
			'option'         => sanitize_text_field( $option ),
			'action'         => sanitize_key( $action ),
			'source_label'   => $source['label'],
			'source_slug'    => $source['slug'],
			'size'           => $this->value_size( $value ),
			'last_seen'      => time(),
			'count'          => 1,
		);
	}

	private function value_size( $value ) {
		if ( is_scalar( $value ) || null === $value ) {
			return strlen( (string) $value );
		}

		return strlen( maybe_serialize( $value ) );
	}

	public function save_transient_log() {
		if ( empty( $this->transient_log ) ) {
			return;
		}

		$saved = get_option( self::OPT_TRANS_LOG, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		foreach ( $this->transient_log as $record ) {
			$key = $record['endpoint_key'] . '|' . $record['option'] . '|' . $record['source_slug'];

			if ( isset( $saved[ $key ] ) ) {
				$saved[ $key ]['count'] = isset( $saved[ $key ]['count'] ) ? absint( $saved[ $key ]['count'] ) + 1 : 2;
				$saved[ $key ]['last_seen'] = time();
				$saved[ $key ]['size'] = $record['size'];
			} else {
				$saved[ $key ] = $record;
			}
		}

		uasort( $saved, function( $a, $b ) { return intval( $b['last_seen'] ) <=> intval( $a['last_seen'] ); } );

		if ( count( $saved ) > 1000 ) {
			$saved = array_slice( $saved, 0, 1000, true );
		}

		update_option( self::OPT_TRANS_LOG, $saved, false );
	}

	private function endpoint_dropdown( $selected, $page_slug ) {
		$endpoints = get_option( self::OPT_ENDPOINTS, array() );
		if ( ! is_array( $endpoints ) ) {
			$endpoints = array();
		}

		echo '<form method="get" action=""><input type="hidden" name="page" value="' . esc_attr( $page_slug ) . '">';
		echo '<select name="endpoint" style="min-width:460px;max-width:100%;">';

		foreach ( $endpoints as $endpoint ) {
			$key = isset( $endpoint['key'] ) ? $endpoint['key'] : '';
			$label = isset( $endpoint['label'] ) ? $endpoint['label'] : $key;
			$last = ! empty( $endpoint['last_seen'] ) ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), intval( $endpoint['last_seen'] ) ) : 'not visited yet';
			echo '<option value="' . esc_attr( $key ) . '" ' . selected( $selected, $key, false ) . '>' . esc_html( $label . ' — ' . $last ) . '</option>';
		}

		echo '</select> ';
		submit_button( 'View', 'secondary', '', false );
		echo '</form>';
	}

	private function first_endpoint() {
		$endpoints = get_option( self::OPT_ENDPOINTS, array() );
		if ( is_array( $endpoints ) && ! empty( $endpoints ) ) {
			$first = reset( $endpoints );
			return isset( $first['key'] ) ? $first['key'] : '';
		}
		return '';
	}

	public function page_dashboard() {
		$endpoints = get_option( self::OPT_ENDPOINTS, array() );
		$http = get_option( self::OPT_HTTP_LOG, array() );
		$trans = get_option( self::OPT_TRANS_LOG, array() );

		echo '<div class="wrap"><h1>GoodTeam Admin Performance Controls</h1><div class="gpt-ahag-grid">';
		echo '<div class="gpt-ahag-card"><h2>Admin Endpoints</h2><p style="font-size:28px;margin:0;">' . esc_html( is_array( $endpoints ) ? count( $endpoints ) : 0 ) . '</p></div>';
		echo '<div class="gpt-ahag-card"><h2>HTTP Requests</h2><p style="font-size:28px;margin:0;">' . esc_html( is_array( $http ) ? count( $http ) : 0 ) . '</p></div>';
		echo '<div class="gpt-ahag-card"><h2>Transient Writes</h2><p style="font-size:28px;margin:0;">' . esc_html( is_array( $trans ) ? count( $trans ) : 0 ) . '</p></div>';
		echo '</div><div class="gpt-ahag-card"><h2>Version ' . esc_html( self::VERSION ) . '</h2><p>v1.5.0 adds transient churn monitoring and an autoloaded options scanner. Both are diagnostic only.</p></div></div>';
	}

	private function get_endpoint_label_for_key( $endpoint_key ) {
		$endpoints = get_option( self::OPT_ENDPOINTS, array() );

		if ( is_array( $endpoints ) && isset( $endpoints[ $endpoint_key ]['label'] ) ) {
			return $endpoints[ $endpoint_key ]['label'];
		}

		return $endpoint_key;
	}

	private function get_recent_endpoint_rows( $feature = 'http' ) {
		$endpoints = get_option( self::OPT_ENDPOINTS, array() );

		if ( ! is_array( $endpoints ) ) {
			$endpoints = array();
		}

		$http_log  = get_option( self::OPT_HTTP_LOG, array() );
		$asset_log = get_option( self::OPT_ASSET_LOG, array() );

		if ( ! is_array( $http_log ) ) {
			$http_log = array();
		}

		if ( ! is_array( $asset_log ) ) {
			$asset_log = array();
		}

		$rows = array();

		foreach ( $endpoints as $key => $endpoint ) {
			$http_count   = 0;
			$script_count = 0;
			$style_count  = 0;

			foreach ( $http_log as $request ) {
				if ( isset( $request['endpoint_key'] ) && $request['endpoint_key'] === $key ) {
					$http_count++;
				}
			}

			if ( isset( $asset_log[ $key ]['scripts'] ) && is_array( $asset_log[ $key ]['scripts'] ) ) {
				$script_count = count( $asset_log[ $key ]['scripts'] );
			}

			if ( isset( $asset_log[ $key ]['styles'] ) && is_array( $asset_log[ $key ]['styles'] ) ) {
				$style_count = count( $asset_log[ $key ]['styles'] );
			}

			$rows[] = array(
				'key'          => isset( $endpoint['key'] ) ? $endpoint['key'] : $key,
				'label'        => isset( $endpoint['label'] ) ? $endpoint['label'] : $key,
				'parent'       => isset( $endpoint['parent'] ) ? $endpoint['parent'] : '',
				'last_seen'    => isset( $endpoint['last_seen'] ) ? absint( $endpoint['last_seen'] ) : 0,
				'http_count'   => $http_count,
				'script_count' => $script_count,
				'style_count'  => $style_count,
			);
		}

		usort(
			$rows,
			function( $a, $b ) {
				if ( intval( $a['last_seen'] ) !== intval( $b['last_seen'] ) ) {
					return intval( $b['last_seen'] ) <=> intval( $a['last_seen'] );
				}

				return strcasecmp( $a['label'], $b['label'] );
			}
		);

		return $rows;
	}

	private function render_endpoint_manager_table( $selected_endpoint, $page_slug, $feature = 'http' ) {
		$rows      = $this->get_recent_endpoint_rows( $feature );
		$search_id = 'gpt-ahag-endpoint-search-' . sanitize_key( $page_slug );

		echo '<div class="gpt-ahag-card">';
		echo '<h2>Recently Visited Admin Pages</h2>';
		echo '<p>Use this searchable list instead of a long technical dropdown. The admin bar is still the fastest way to manage the page you are currently viewing.</p>';
		echo '<input type="search" id="' . esc_attr( $search_id ) . '" class="gpt-ahag-endpoint-search" placeholder="Search admin pages...">';

		echo '<table class="widefat striped gpt-ahag-endpoint-table" data-search-input="' . esc_attr( $search_id ) . '">';
		echo '<thead><tr><th>Admin Page</th><th>Last Seen</th>';

		if ( 'assets' === $feature ) {
			echo '<th>Scripts</th><th>Styles</th>';
		} else {
			echo '<th>HTTP Requests</th>';
		}

		echo '<th class="column-actions">Actions</th></tr></thead><tbody>';

		if ( empty( $rows ) ) {
			echo '<tr><td colspan="5">No admin pages have been detected yet. Visit a few admin pages while GoodTeam Admin Performance Controls is active.</td></tr>';
		} else {
			foreach ( $rows as $row ) {
				$key       = $row['key'];
				$label     = $row['label'];
				$last_seen = ! empty( $row['last_seen'] ) ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row['last_seen'] ) : 'Not visited yet';
				$is_active = $selected_endpoint === $key;

				$manage_url = add_query_arg(
					array(
						'page'     => $page_slug,
						'endpoint' => rawurlencode( $key ),
					),
					admin_url( 'admin.php' )
				);

				echo '<tr class="' . ( $is_active ? 'gpt-ahag-active-row' : '' ) . '" data-endpoint-search="' . esc_attr( strtolower( $label . ' ' . $key . ' ' . $row['parent'] ) ) . '">';
				echo '<td><strong>' . esc_html( $label ) . '</strong><br><span class="gpt-ahag-small">' . esc_html( $key ) . '</span></td>';
				echo '<td>' . esc_html( $last_seen ) . '<br>' . ( ! empty( $row['last_seen'] ) ? '<span class="gpt-ahag-badge gpt-ahag-badge-green">Visited</span>' : '<span class="gpt-ahag-badge">Not visited</span>' ) . '</td>';

				if ( 'assets' === $feature ) {
					echo '<td>' . esc_html( $row['script_count'] ) . '</td>';
					echo '<td>' . esc_html( $row['style_count'] ) . '</td>';
				} else {
					echo '<td>' . esc_html( $row['http_count'] ) . '</td>';
				}

				echo '<td class="column-actions"><a class="button button-small" href="' . esc_url( $manage_url ) . '">' . ( $is_active ? 'Currently Viewing' : 'Manage' ) . '</a> <span class="gpt-ahag-small">Use admin bar modal while on the page for fastest setup.</span></td>';
				echo '</tr>';
			}
		}

		echo '</tbody></table>';
		echo '<script id="goodteam-admin-performance-controls-endpoint-search-js">' .
			'document.addEventListener("DOMContentLoaded", function(){' .
			'var input = document.getElementById("' . esc_js( $search_id ) . '");' .
			'if(!input){ return; }' .
			'var table = document.querySelector("table[data-search-input=\'' . esc_js( $search_id ) . '\']");' .
			'if(!table){ return; }' .
			'input.addEventListener("input", function(){' .
			'var q = input.value.toLowerCase();' .
			'table.querySelectorAll("tbody tr").forEach(function(row){' .
			'var text = row.getAttribute("data-endpoint-search") || row.textContent.toLowerCase();' .
			'row.style.display = !q || text.indexOf(q) !== -1 ? "" : "none";' .
			'});' .
			'});' .
			'});' .
			'</script>';
		echo '</div>';
	}


	public function page_http() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin view routing parameter.
		$endpoint = isset( $_GET['endpoint'] ) ? sanitize_text_field( wp_unslash( $_GET['endpoint'] ) ) : $this->first_endpoint();
		$log = get_option( self::OPT_HTTP_LOG, array() );
		$rules = get_option( self::OPT_HTTP_RULES, array() );
		$rows = array();

		if ( is_array( $log ) ) {
			foreach ( $log as $item ) {
				if ( isset( $item['endpoint_key'] ) && $item['endpoint_key'] === $endpoint ) {
					$rows[] = $this->normalize_log_record_for_display( $item );
				}
			}
		}

		$blocked = isset( $rules['blocked'][ $endpoint ] ) && is_array( $rules['blocked'][ $endpoint ] ) ? $rules['blocked'][ $endpoint ] : array();
		$block_all = ! empty( $rules['block_all'][ $endpoint ] );

		echo '<div class="wrap"><h1>Remote Requests</h1>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing/view parameter.
		if ( isset( $_GET['updated'] ) ) { echo '<div class="notice notice-success is-dismissible"><p>Remote request rules saved.</p></div>'; }
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing/view parameter.
		if ( isset( $_GET['cleared'] ) ) { echo '<div class="notice notice-success is-dismissible"><p>Detected request log cleared.</p></div>'; }
		$this->render_endpoint_manager_table( $endpoint, 'goodteam-admin-performance-controls-http', 'http' );

		if ( $endpoint ) {
			echo '<div class="gpt-ahag-card"><h2>Manage Remote Requests</h2><p><strong>Selected admin page:</strong> ' . esc_html( $this->get_endpoint_label_for_key( $endpoint ) ) . '</p></div>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'gpt_ahag_save_http' );
		echo '<input type="hidden" name="action" value="gpt_ahag_save_http"><input type="hidden" name="endpoint" value="' . esc_attr( $endpoint ) . '">';
		echo '<div class="gpt-ahag-card"><label><input type="checkbox" name="block_all" value="1" ' . checked( $block_all, true, false ) . '> <strong>Block all remote requests on this admin endpoint</strong></label><p class="gpt-ahag-small">Use carefully. Individual blocking is usually safer.</p></div>';

		echo '<table class="widefat striped"><thead><tr><th>Block</th><th>Request</th><th>Source</th><th>Host</th><th>Path</th><th>Status</th><th>Seen</th></tr></thead><tbody>';
		if ( empty( $rows ) ) {
			echo '<tr><td colspan="7">No remote requests detected for this endpoint yet.</td></tr>';
		} else {
			foreach ( $rows as $r ) {
				$sig = isset( $r['signature'] ) ? $r['signature'] : '';
				$is_blocked = in_array( $sig, $blocked, true );
				echo '<tr>';
				echo '<td><input type="checkbox" name="blocked[]" value="' . esc_attr( $sig ) . '" ' . checked( $is_blocked, true, false ) . '></td>';
				echo '<td><strong>' . esc_html( isset( $r['label'] ) ? $r['label'] : 'Remote Request' ) . '</strong><br><span class="gpt-ahag-small">' . esc_html( isset( $r['method'] ) ? $r['method'] : 'GET' ) . '</span></td>';
				echo '<td>' . esc_html( isset( $r['source_label'] ) ? $r['source_label'] : '' ) . '</td>';
				echo '<td>' . esc_html( isset( $r['host'] ) ? $r['host'] : '' ) . '</td>';
				echo '<td>' . esc_html( isset( $r['path'] ) ? $r['path'] : '' ) . '</td>';
				echo '<td>' . ( $is_blocked || $block_all ? '<span class="gpt-ahag-danger">Blocked</span>' : '<span class="gpt-ahag-ok">Allowed</span>' ) . '</td>';
				echo '<td>' . esc_html( ( isset( $r['count'] ) ? absint( $r['count'] ) : 1 ) . ' times' ) . '</td>';
				echo '</tr>';
			}
		}
		echo '</tbody></table>';
		submit_button( 'Save Remote Request Rules' );
		echo '</form>';

		echo '<hr><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'gpt_ahag_clear_http' );
		echo '<input type="hidden" name="action" value="gpt_ahag_clear_http">';
		submit_button( 'Clear Detected Request Log', 'delete', '', false );
		echo '</form></div>';
	}

	public function page_notices() {
		$settings = get_option( self::OPT_NOTICES, array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$hidden_pages = isset( $settings['hidden_endpoints'] ) && is_array( $settings['hidden_endpoints'] ) ? $settings['hidden_endpoints'] : array();
		$rows         = $this->get_recent_endpoint_rows( 'notices' );

		echo '<div class="wrap"><h1>Admin Notices</h1>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing/view parameter.
		if ( isset( $_GET['updated'] ) ) { echo '<div class="notice notice-success is-dismissible"><p>Admin notice settings saved.</p></div>'; }

		echo '<div class="gpt-ahag-card"><p>Admin notices are now controlled per admin page. This is safer than hiding notices globally. Plugin, theme, and WordPress update screens are always protected and will always show notices.</p></div>';

		echo '<div class="gpt-ahag-card">';
		echo '<h2>Recently Visited Admin Pages</h2>';
		echo '<input type="search" id="gpt-ahag-notice-search" class="gpt-ahag-endpoint-search" placeholder="Search admin pages...">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'gpt_ahag_save_notices' );
		echo '<input type="hidden" name="action" value="gpt_ahag_save_notices">';
		echo '<table class="widefat striped gpt-ahag-endpoint-table" id="gpt-ahag-notice-table"><thead><tr><th>Hide Notices</th><th>Admin Page</th><th>Last Seen</th><th>Status</th></tr></thead><tbody>';

		if ( empty( $rows ) ) {
			echo '<tr><td colspan="4">No admin pages have been detected yet. Visit a few admin pages while GoodTeam Admin Performance Controls is active.</td></tr>';
		} else {
			foreach ( $rows as $row ) {
				$key       = isset( $row['key'] ) ? $row['key'] : '';
				$label     = isset( $row['label'] ) ? $row['label'] : $key;
				$last_seen = ! empty( $row['last_seen'] ) ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row['last_seen'] ) : 'Not visited yet';
				$checked   = in_array( $key, $hidden_pages, true );
				$protected = $this->is_protected_endpoint_key( $key );

				echo '<tr data-endpoint-search="' . esc_attr( strtolower( $label . ' ' . $key ) ) . '">';
				echo '<td>';
				if ( $protected ) {
					echo '<input type="checkbox" disabled>';
				} else {
					echo '<input type="checkbox" name="hidden_endpoints[]" value="' . esc_attr( $key ) . '" ' . checked( $checked, true, false ) . '>';
				}
				echo '</td>';
				echo '<td><strong>' . esc_html( $label ) . '</strong><br><span class="gpt-ahag-small">' . esc_html( $key ) . '</span></td>';
				echo '<td>' . esc_html( $last_seen ) . '</td>';
				echo '<td>' . ( $protected ? '<span class="gpt-ahag-badge gpt-ahag-badge-green">Protected, notices always shown</span>' : ( $checked ? '<span class="gpt-ahag-badge">Notices hidden</span>' : '<span class="gpt-ahag-badge gpt-ahag-badge-green">Notices shown</span>' ) ) . '</td>';
				echo '</tr>';
			}
		}

		echo '</tbody></table>';
		submit_button( 'Save Admin Notice Settings' );
		echo '</form>';

		echo '<script id="goodteam-admin-performance-controls-notice-search-js">' .
			'document.addEventListener("DOMContentLoaded", function(){' .
			'var input = document.getElementById("gpt-ahag-notice-search");' .
			'var table = document.getElementById("gpt-ahag-notice-table");' .
			'if(!input || !table){ return; }' .
			'input.addEventListener("input", function(){' .
			'var q = input.value.toLowerCase();' .
			'table.querySelectorAll("tbody tr").forEach(function(row){' .
			'var text = row.getAttribute("data-endpoint-search") || row.textContent.toLowerCase();' .
			'row.style.display = !q || text.indexOf(q) !== -1 ? "" : "none";' .
			'});' .
			'});' .
			'});' .
			'</script>';

		echo '</div></div>';
	}

	public function page_widgets() {
		$settings = get_option( self::OPT_WIDGETS, array() );
		$known = isset( $settings['known'] ) && is_array( $settings['known'] ) ? $settings['known'] : array();
		$disabled = isset( $settings['disabled'] ) && is_array( $settings['disabled'] ) ? $settings['disabled'] : array();

		echo '<div class="wrap"><h1>Dashboard Widgets</h1>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing/view parameter.
		if ( isset( $_GET['updated'] ) ) { echo '<div class="notice notice-success is-dismissible"><p>Dashboard widget settings saved.</p></div>'; }
		echo '<div class="gpt-ahag-card"><p>Visit the main WordPress Dashboard once to detect widgets.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'gpt_ahag_save_widgets' );
		echo '<input type="hidden" name="action" value="gpt_ahag_save_widgets"><table class="widefat striped"><thead><tr><th>Disable</th><th>Widget</th><th>Context</th><th>Priority</th></tr></thead><tbody>';

		if ( empty( $known ) ) {
			echo '<tr><td colspan="4">No dashboard widgets detected yet.</td></tr>';
		} else {
			foreach ( $known as $id => $w ) {
				echo '<tr><td><input type="checkbox" name="disabled[]" value="' . esc_attr( $id ) . '" ' . checked( in_array( $id, $disabled, true ), true, false ) . '></td><td><strong>' . esc_html( isset( $w['title'] ) ? $w['title'] : $id ) . '</strong><br><span class="gpt-ahag-small">' . esc_html( $id ) . '</span></td><td>' . esc_html( isset( $w['context'] ) ? $w['context'] : '' ) . '</td><td>' . esc_html( isset( $w['priority'] ) ? $w['priority'] : '' ) . '</td></tr>';
			}
		}

		echo '</tbody></table>';
		submit_button( 'Save Dashboard Widget Settings' );
		echo '</form></div></div>';
	}

	public function page_scripts() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin view routing parameter.
		$endpoint = isset( $_GET['endpoint'] ) ? sanitize_text_field( wp_unslash( $_GET['endpoint'] ) ) : $this->first_endpoint();
		$log = get_option( self::OPT_ASSET_LOG, array() );
		$settings = get_option( self::OPT_ASSETS, array() );

		$scripts = isset( $log[ $endpoint ]['scripts'] ) && is_array( $log[ $endpoint ]['scripts'] ) ? $log[ $endpoint ]['scripts'] : array();
		$styles = isset( $log[ $endpoint ]['styles'] ) && is_array( $log[ $endpoint ]['styles'] ) ? $log[ $endpoint ]['styles'] : array();
		$disabled_scripts = isset( $settings['scripts'][ $endpoint ] ) && is_array( $settings['scripts'][ $endpoint ] ) ? $settings['scripts'][ $endpoint ] : array();
		$disabled_styles = isset( $settings['styles'][ $endpoint ] ) && is_array( $settings['styles'][ $endpoint ] ) ? $settings['styles'][ $endpoint ] : array();

		echo '<div class="wrap"><h1>Admin Scripts</h1>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing/view parameter.
		if ( isset( $_GET['updated'] ) ) { echo '<div class="notice notice-success is-dismissible"><p>Admin script settings saved.</p></div>'; }
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing/view parameter.
		if ( isset( $_GET['cleared'] ) ) { echo '<div class="notice notice-success is-dismissible"><p>Admin asset log cleared.</p></div>'; }
		echo '<div class="gpt-ahag-card"><p>Endpoint specific and opt in. Test carefully. The admin bar modal is the fastest way to manage the current page.</p></div>';
		$this->render_endpoint_manager_table( $endpoint, 'goodteam-admin-performance-controls-scripts', 'assets' );
		if ( $endpoint ) {
			echo '<div class="gpt-ahag-card"><h2>Manage Admin Scripts</h2><p><strong>Selected admin page:</strong> ' . esc_html( $this->get_endpoint_label_for_key( $endpoint ) ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'gpt_ahag_save_assets' );
		echo '<input type="hidden" name="action" value="gpt_ahag_save_assets"><input type="hidden" name="endpoint" value="' . esc_attr( $endpoint ) . '">';

		$this->asset_table( 'Scripts', 'scripts', $scripts, $disabled_scripts );
		$this->asset_table( 'Styles', 'styles', $styles, $disabled_styles );

		submit_button( 'Save Admin Asset Settings' );
		echo '</form><hr><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'gpt_ahag_clear_assets' );
		echo '<input type="hidden" name="action" value="gpt_ahag_clear_assets">';
		submit_button( 'Clear Admin Asset Log', 'delete', '', false );
		echo '</form></div>';
	}

	private function asset_table( $title, $name, $items, $disabled ) {
		echo '<div class="gpt-ahag-card"><h2>' . esc_html( $title ) . '</h2><table class="widefat striped"><thead><tr><th>Unload</th><th>Handle</th><th>Source</th></tr></thead><tbody>';
		if ( empty( $items ) ) {
			echo '<tr><td colspan="3">No ' . esc_html( strtolower( $title ) ) . ' detected for this endpoint yet.</td></tr>';
		} else {
			foreach ( $items as $handle => $item ) {
				echo '<tr><td><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $handle ) . '" ' . checked( in_array( $handle, $disabled, true ), true, false ) . '></td><td><strong>' . esc_html( $handle ) . '</strong></td><td><span class="gpt-ahag-small">' . esc_html( isset( $item['src'] ) ? $item['src'] : '' ) . '</span></td></tr>';
			}
		}
		echo '</tbody></table></div>';
	}

	public function page_wc_checks() {
		echo '<div class="wrap"><h1>WooCommerce Checks</h1><div class="gpt-ahag-card"><p>Use the Remote Requests page to block WooCommerce.com, WordPress.com, and marketplace calls on Products, Orders, and other speed critical screens.</p><p>This remains conservative to avoid breaking payment, shipping, and update workflows.</p><p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=goodteam-admin-performance-controls-http' ) ) . '">Open Remote Requests</a></p></div></div>';
	}

	public function page_cache() {
		$log = get_option( self::OPT_TRANS_LOG, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}

		echo '<div class="wrap"><h1>Cache & Transients</h1>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing/view parameter.
		if ( isset( $_GET['cleared'] ) ) { echo '<div class="notice notice-success is-dismissible"><p>Transient churn log cleared.</p></div>'; }
		echo '<div class="gpt-ahag-card"><p>This diagnostic monitor shows transient writes during admin page loads. It does not block or delete transient data.</p></div>';
		echo '<table class="widefat striped"><thead><tr><th>Endpoint</th><th>Transient</th><th>Source</th><th>Action</th><th>Size</th><th>Count</th><th>Last Seen</th></tr></thead><tbody>';

		if ( empty( $log ) ) {
			echo '<tr><td colspan="7">No transient churn detected yet. Visit a few admin pages, then come back here.</td></tr>';
		} else {
			foreach ( $log as $r ) {
				echo '<tr><td>' . esc_html( isset( $r['endpoint_label'] ) ? $r['endpoint_label'] : '' ) . '</td><td><code>' . esc_html( isset( $r['option'] ) ? $r['option'] : '' ) . '</code></td><td>' . esc_html( isset( $r['source_label'] ) ? $r['source_label'] : '' ) . '</td><td>' . esc_html( isset( $r['action'] ) ? $r['action'] : '' ) . '</td><td>' . esc_html( isset( $r['size'] ) ? size_format( absint( $r['size'] ) ) : '' ) . '</td><td>' . esc_html( isset( $r['count'] ) ? absint( $r['count'] ) : 1 ) . '</td><td>' . esc_html( ! empty( $r['last_seen'] ) ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), intval( $r['last_seen'] ) ) : '' ) . '</td></tr>';
			}
		}

		echo '</tbody></table><hr><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'gpt_ahag_clear_transients' );
		echo '<input type="hidden" name="action" value="gpt_ahag_clear_transients">';
		submit_button( 'Clear Transient Churn Log', 'delete', '', false );
		echo '</form></div>';
	}

	public function page_autoload() {
		global $wpdb;

		$cache_key = 'gpt_ahag_autoload_scan_v160';
		$scan      = wp_cache_get( $cache_key, 'admin_http_api_guard' );

		if ( false === $scan ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Diagnostic scanner for wp_options autoload size. Result is cached immediately below.
			$total = (int) $wpdb->get_var( "SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload = 'yes'" );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Diagnostic scanner for largest autoloaded options. Result is cached immediately below.
			$rows = $wpdb->get_results(
				"SELECT option_name, LENGTH(option_value) AS option_size FROM {$wpdb->options} WHERE autoload = 'yes' ORDER BY option_size DESC LIMIT 50",
				ARRAY_A
			);

			$scan = array(
				'total' => $total,
				'rows'  => is_array( $rows ) ? $rows : array(),
			);

			wp_cache_set( $cache_key, $scan, 'admin_http_api_guard', 5 * MINUTE_IN_SECONDS );
		}

		$total = isset( $scan['total'] ) ? absint( $scan['total'] ) : 0;
		$rows  = isset( $scan['rows'] ) && is_array( $scan['rows'] ) ? $scan['rows'] : array();

		echo '<div class="wrap"><h1>Autoloaded Options</h1><div class="gpt-ahag-card"><p>Autoloaded options are loaded by WordPress on nearly every request. This is global, not per admin endpoint.</p><p><strong>Total autoloaded option size:</strong> ' . esc_html( size_format( $total ) ) . '</p><p class="gpt-ahag-small">Diagnostic only. This page does not change autoload settings automatically. Results are cached for five minutes.</p></div>';
		echo '<table class="widefat striped"><thead><tr><th>Option Name</th><th>Size</th><th>Notes</th></tr></thead><tbody>';

		if ( empty( $rows ) ) {
			echo '<tr><td colspan="3">No autoloaded options found.</td></tr>';
		} else {
			foreach ( $rows as $row ) {
				$name = isset( $row['option_name'] ) ? $row['option_name'] : '';
				$size = isset( $row['option_size'] ) ? absint( $row['option_size'] ) : 0;
				$note = '';
				if ( $size > 1024 * 1024 ) {
					$note = 'Very large. Review carefully.';
				} elseif ( $size > 256 * 1024 ) {
					$note = 'Large. Possible optimization candidate.';
				}
				echo '<tr><td><code>' . esc_html( $name ) . '</code></td><td>' . esc_html( size_format( $size ) ) . '</td><td>' . esc_html( $note ) . '</td></tr>';
			}
		}

		echo '</tbody></table></div>';
	}

	public function admin_bar_menu( $wp_admin_bar ) {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) || ! is_admin_bar_showing() ) {
			return;
		}

		$wp_admin_bar->add_node(
			array(
				'id'    => 'gpt-ahag-admin-bar',
				'title' => 'Admin Performance',
				'href'  => '#',
			)
		);

		$wp_admin_bar->add_node(
			array(
				'id'     => 'gpt-ahag-admin-bar-http',
				'parent' => 'gpt-ahag-admin-bar',
				'title'  => 'Remote Requests for This Page',
				'href'   => '#',
				'meta'   => array(
					'class' => 'gpt-ahag-open-http-modal',
				),
			)
		);

		$wp_admin_bar->add_node(
			array(
				'id'     => 'gpt-ahag-admin-bar-scripts',
				'parent' => 'gpt-ahag-admin-bar',
				'title'  => 'Admin Scripts for This Page',
				'href'   => '#',
				'meta'   => array(
					'class' => 'gpt-ahag-open-assets-modal',
				),
			)
		);

		$notice_settings = get_option( self::OPT_NOTICES, array() );
		$hidden_pages    = isset( $notice_settings['hidden_endpoints'] ) && is_array( $notice_settings['hidden_endpoints'] ) ? $notice_settings['hidden_endpoints'] : array();
		$current_endpoint = $this->current_endpoint_key();
		$notice_title = in_array( $current_endpoint, $hidden_pages, true ) ? 'Show Notices on This Page' : 'Hide Notices on This Page';

		$wp_admin_bar->add_node(
			array(
				'id'     => 'gpt-ahag-admin-bar-notices',
				'parent' => 'gpt-ahag-admin-bar',
				'title'  => $notice_title,
				'href'   => '#',
				'meta'   => array(
					'class' => 'gpt-ahag-toggle-notices',
				),
			)
		);
	}

	public function render_current_page_http_modal() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$nonce    = wp_create_nonce( 'gpt_ahag_current_page_http' );
		$endpoint = $this->current_endpoint_key();

		?>
		<?php ob_start(); ?>
			#gpt-ahag-modal-backdrop,
			#gpt-ahag-assets-modal-backdrop {
				display: none;
				position: fixed;
				z-index: 100000;
				top: 0;
				left: 0;
				right: 0;
				bottom: 0;
				background: rgba(0,0,0,.38);
			}
			#gpt-ahag-modal,
			#gpt-ahag-assets-modal {
				display: none;
				position: fixed;
				z-index: 100001;
				top: 50px;
				left: 50%;
				transform: translateX(-50%);
				width: min(980px, calc(100vw - 48px));
				max-height: calc(100vh - 90px);
				overflow: auto;
				background: #fff;
				border-radius: 8px;
				box-shadow: 0 14px 40px rgba(0,0,0,.25);
			}
			#gpt-ahag-modal .gpt-ahag-modal-header,
			#gpt-ahag-assets-modal .gpt-ahag-modal-header {
				display: flex;
				align-items: center;
				justify-content: space-between;
				padding: 16px 18px;
				border-bottom: 1px solid #dcdcde;
			}
			#gpt-ahag-modal .gpt-ahag-modal-header h2,
			#gpt-ahag-assets-modal .gpt-ahag-modal-header h2 {
				margin: 0;
				font-size: 18px;
			}
			#gpt-ahag-modal .gpt-ahag-modal-body,
			#gpt-ahag-assets-modal .gpt-ahag-modal-body {
				padding: 18px;
			}
			#gpt-ahag-modal .gpt-ahag-modal-footer,
			#gpt-ahag-assets-modal .gpt-ahag-modal-footer {
				padding: 14px 18px;
				border-top: 1px solid #dcdcde;
				background: #f6f7f7;
				display: flex;
				gap: 8px;
				align-items: center;
			}
			#gpt-ahag-modal table,
			#gpt-ahag-assets-modal table {
				width: 100%;
				border-collapse: collapse;
			}
			#gpt-ahag-modal th,
			#gpt-ahag-modal td,
			#gpt-ahag-assets-modal th,
			#gpt-ahag-assets-modal td {
				padding: 9px 8px;
				border-bottom: 1px solid #eee;
				text-align: left;
				vertical-align: top;
			}
			#gpt-ahag-modal th,
			#gpt-ahag-assets-modal th {
				font-weight: 600;
				background: #f6f7f7;
			}
			#gpt-ahag-modal .gpt-ahag-small,
			#gpt-ahag-assets-modal .gpt-ahag-small {
				color: #646970;
				font-size: 12px;
			}
			#gpt-ahag-modal .gpt-ahag-danger,
			#gpt-ahag-assets-modal .gpt-ahag-danger {
				color: #b32d2e;
				font-weight: 600;
			}
			#gpt-ahag-modal .gpt-ahag-ok,
			#gpt-ahag-assets-modal .gpt-ahag-ok {
				color: #008a20;
				font-weight: 600;
			}
			#gpt-ahag-modal .gpt-ahag-modal-close,
			#gpt-ahag-assets-modal .gpt-ahag-modal-close {
				border: 0;
				background: transparent;
				font-size: 24px;
				line-height: 1;
				cursor: pointer;
			}
		<?php
			$gpt_ahag_modal_css = ob_get_clean();
			if ( function_exists( 'wp_print_inline_style_tag' ) ) {
				wp_print_inline_style_tag( $gpt_ahag_modal_css, array( 'id' => 'goodteam-admin-performance-controls-modal-css' ) );
			} else {
				printf( '<style id="goodteam-admin-performance-controls-modal-css">%s</style>', $gpt_ahag_modal_css ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static plugin CSS captured from this file.
			}
			?>

		<div id="gpt-ahag-modal-backdrop"></div>
		<div id="gpt-ahag-modal" role="dialog" aria-modal="true" aria-labelledby="gpt-ahag-modal-title">
			<div class="gpt-ahag-modal-header">
				<h2 id="gpt-ahag-modal-title">Remote Requests for This Page</h2>
				<button type="button" class="gpt-ahag-modal-close" aria-label="Close">&times;</button>
			</div>
			<div class="gpt-ahag-modal-body">
				<p>Loading requests for the current admin page...</p>
			</div>
			<div class="gpt-ahag-modal-footer">
				<button type="button" class="button button-primary" id="gpt-ahag-modal-save">Save Rules</button>
				<button type="button" class="button" id="gpt-ahag-modal-reload">Reload Page</button>
				<span class="gpt-ahag-small" id="gpt-ahag-modal-status"></span>
			</div>
		</div>

		<?php ob_start(); ?>
		(function(){
			var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
			var nonce = <?php echo wp_json_encode( $nonce ); ?>;
			var endpoint = <?php echo wp_json_encode( $endpoint ); ?>;
			var modal, backdrop, body, statusEl;

			function qs(sel){ return document.querySelector(sel); }

			function escapeHtml(str){
				return String(str).replace(/[&<>"']/g,function(m){
					return {"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;","'":"&#039;"}[m];
				});
			}

			function setStatus(text){
				if(statusEl){ statusEl.textContent = text || ""; }
			}

			function openModal(){
				modal = qs("#gpt-ahag-modal");
				backdrop = qs("#gpt-ahag-modal-backdrop");
				body = qs("#gpt-ahag-modal .gpt-ahag-modal-body");
				statusEl = qs("#gpt-ahag-modal-status");
				if(!modal || !backdrop){ return; }
				backdrop.style.display = "block";
				modal.style.display = "block";
				loadRequests();
			}

			function closeModal(){
				if(modal){ modal.style.display = "none"; }
				if(backdrop){ backdrop.style.display = "none"; }
			}

			function loadRequests(){
				body.innerHTML = "<p>Loading requests for the current admin page...</p>";
				setStatus("");
				var data = new FormData();
				data.append("action","gpt_ahag_current_page_http");
				data.append("nonce", nonce);
				data.append("endpoint", endpoint);

				fetch(ajaxUrl,{method:"POST",credentials:"same-origin",body:data})
				.then(function(r){return r.json();})
				.then(function(resp){
					if(!resp || !resp.success){
						body.innerHTML = "<p>Unable to load request data.</p>";
						return;
					}
					renderRequests(resp.data);
				})
				.catch(function(){
					body.innerHTML = "<p>Unable to load request data.</p>";
				});
			}

			function renderRequests(data){
				var requests = data.requests || [];
				var html = "";
				html += "<p><strong>Current page:</strong> " + escapeHtml(data.endpoint_label || data.endpoint || "") + "</p>";
				html += "<p class=\"gpt-ahag-small\">Remote requests appear here after this admin page has loaded at least once while GoodTeam Admin Performance Controls is active.</p>";
				html += "<label><input type=\"checkbox\" id=\"gpt-ahag-block-all\" " + (data.block_all ? "checked" : "") + "> <strong>Block all remote requests on this page</strong></label>";

				if(!requests.length){
					html += "<p>No remote requests have been recorded for this page yet. Reload this admin page once, then open this panel again.</p>";
					body.innerHTML = html;
					return;
				}

				html += "<table><thead><tr><th>Block</th><th>Request</th><th>Source</th><th>Host</th><th>Status</th></tr></thead><tbody>";
				requests.forEach(function(r){
					html += "<tr>";
					html += "<td><input type=\"checkbox\" class=\"gpt-ahag-request-check\" value=\"" + escapeHtml(r.signature || "") + "\" " + (r.blocked ? "checked" : "") + "></td>";
					html += "<td><strong>" + escapeHtml(r.label || "Remote Request") + "</strong><br><span class=\"gpt-ahag-small\">" + escapeHtml(r.method || "GET") + " " + escapeHtml(r.path || "") + "</span></td>";
					html += "<td>" + escapeHtml(r.source_label || "") + "</td>";
					html += "<td>" + escapeHtml(r.host || "") + "</td>";
					html += "<td>" + (r.blocked ? "<span class=\"gpt-ahag-danger\">Blocked</span>" : "<span class=\"gpt-ahag-ok\">Allowed</span>") + "</td>";
					html += "</tr>";
				});
				html += "</tbody></table>";
				body.innerHTML = html;
			}

			function saveRules(){
				var checked = Array.prototype.slice.call(document.querySelectorAll(".gpt-ahag-request-check:checked")).map(function(el){return el.value;});
				var blockAll = qs("#gpt-ahag-block-all") && qs("#gpt-ahag-block-all").checked ? "1" : "0";

				var data = new FormData();
				data.append("action","gpt_ahag_save_current_page_http");
				data.append("nonce", nonce);
				data.append("endpoint", endpoint);
				data.append("block_all", blockAll);
				checked.forEach(function(sig){ data.append("blocked[]", sig); });

				setStatus("Saving...");
				fetch(ajaxUrl,{method:"POST",credentials:"same-origin",body:data})
				.then(function(r){return r.json();})
				.then(function(resp){
					if(resp && resp.success){
						setStatus("Saved. Reload the page to test.");
						loadRequests();
					}else{
						setStatus("Unable to save.");
					}
				})
				.catch(function(){ setStatus("Unable to save."); });
			}

			document.addEventListener("DOMContentLoaded",function(){
				document.addEventListener("click", function(e){
					var trigger = e.target.closest("#wp-admin-bar-gpt-ahag-admin-bar-http a, .gpt-ahag-open-http-modal a");
					if(trigger){
						e.preventDefault();
						openModal();
					}
				});

				var close = qs("#gpt-ahag-modal .gpt-ahag-modal-close");
				if(close){ close.addEventListener("click",closeModal); }

				var backdropEl = qs("#gpt-ahag-modal-backdrop");
				if(backdropEl){ backdropEl.addEventListener("click",closeModal); }

				var save = qs("#gpt-ahag-modal-save");
				if(save){ save.addEventListener("click",saveRules); }

				var reload = qs("#gpt-ahag-modal-reload");
				if(reload){ reload.addEventListener("click",function(){ window.location.reload(); }); }
			});
		})();
		<?php
			$gpt_ahag_inline_js = ob_get_clean();
			if ( function_exists( 'wp_print_inline_script_tag' ) ) {
				wp_print_inline_script_tag( $gpt_ahag_inline_js, array( 'id' => 'goodteam-admin-performance-controls-inline-js' ) );
			} else {
				printf( '<script id="goodteam-admin-performance-controls-inline-js">%s</script>', $gpt_ahag_inline_js ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static plugin JavaScript captured from this file.
			}
			?>

		<?php ob_start(); ?>
		(function(){
			var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
			var nonce = <?php echo wp_json_encode( $nonce ); ?>;
			var endpoint = <?php echo wp_json_encode( $endpoint ); ?>;
			var modal, backdrop, body, statusEl;

			function qs(sel){ return document.querySelector(sel); }

			function escapeHtml(str){
				return String(str).replace(/[&<>"']/g,function(m){
					return {"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;","'":"&#039;"}[m];
				});
			}

			function setStatus(text){
				if(statusEl){ statusEl.textContent = text || ""; }
			}

			function openModal(){
				modal = qs("#gpt-ahag-assets-modal");
				backdrop = qs("#gpt-ahag-assets-modal-backdrop");
				body = qs("#gpt-ahag-assets-modal .gpt-ahag-modal-body");
				statusEl = qs("#gpt-ahag-assets-modal-status");
				if(!modal || !backdrop){ return; }
				backdrop.style.display = "block";
				modal.style.display = "block";
				loadAssets();
			}

			function closeModal(){
				if(modal){ modal.style.display = "none"; }
				if(backdrop){ backdrop.style.display = "none"; }
			}

			function loadAssets(){
				body.innerHTML = "<p>Loading scripts and styles for the current admin page...</p>";
				setStatus("");

				var data = new FormData();
				data.append("action","gpt_ahag_current_page_assets");
				data.append("nonce", nonce);
				data.append("endpoint", endpoint);

				fetch(ajaxUrl,{method:"POST",credentials:"same-origin",body:data})
				.then(function(r){return r.json();})
				.then(function(resp){
					if(!resp || !resp.success){
						body.innerHTML = "<p>Unable to load asset data.</p>";
						return;
					}
					renderAssets(resp.data);
				})
				.catch(function(){
					body.innerHTML = "<p>Unable to load asset data.</p>";
				});
			}

			function tableFor(title, type, items, disabled, protectedList){
				var html = "<h3>" + escapeHtml(title) + "</h3>";
				if(!items || !items.length){
					return html + "<p>No " + escapeHtml(title.toLowerCase()) + " have been recorded for this page yet. Reload this page once, then open this panel again.</p>";
				}
				html += "<table><thead><tr><th>Unload</th><th>Handle</th><th>Source</th><th>Status</th></tr></thead><tbody>";
				items.forEach(function(item){
					var handle = item.handle || "";
					var isDisabled = disabled.indexOf(handle) !== -1;
					var isProtected = protectedList.indexOf(handle) !== -1;
					html += "<tr>";
					if(isProtected){
						html += "<td><input type=\"checkbox\" disabled></td>";
					}else{
						html += "<td><input type=\"checkbox\" class=\"gpt-ahag-asset-check\" data-type=\"" + escapeHtml(type) + "\" value=\"" + escapeHtml(handle) + "\" " + (isDisabled ? "checked" : "") + "></td>";
					}
					html += "<td><strong>" + escapeHtml(handle) + "</strong></td>";
					html += "<td><span class=\"gpt-ahag-small\">" + escapeHtml(item.src || "") + "</span></td>";
					html += "<td>" + (isProtected ? "<span class=\"gpt-ahag-danger\">Protected</span>" : (isDisabled ? "<span class=\"gpt-ahag-danger\">Unloaded</span>" : "<span class=\"gpt-ahag-ok\">Loaded</span>")) + "</td>";
					html += "</tr>";
				});
				html += "</tbody></table>";
				return html;
			}

			function renderAssets(data){
				var html = "";
				html += "<p><strong>Current page:</strong> " + escapeHtml(data.endpoint_label || data.endpoint || "") + "</p>";
				html += "<p class=\"gpt-ahag-small\">Admin assets are recorded after this admin page has loaded at least once. Unloading scripts and styles can break admin pages, so test carefully.</p>";
				html += tableFor("Scripts", "scripts", data.scripts || [], data.disabled_scripts || [], data.protected_scripts || []);
				html += tableFor("Styles", "styles", data.styles || [], data.disabled_styles || [], data.protected_styles || []);
				body.innerHTML = html;
			}

			function saveAssets(){
				var scripts = [];
				var styles = [];

				document.querySelectorAll(".gpt-ahag-asset-check:checked").forEach(function(el){
					if(el.getAttribute("data-type") === "scripts"){
						scripts.push(el.value);
					}else if(el.getAttribute("data-type") === "styles"){
						styles.push(el.value);
					}
				});

				var data = new FormData();
				data.append("action","gpt_ahag_save_current_page_assets");
				data.append("nonce", nonce);
				data.append("endpoint", endpoint);
				scripts.forEach(function(handle){ data.append("scripts[]", handle); });
				styles.forEach(function(handle){ data.append("styles[]", handle); });

				setStatus("Saving...");
				fetch(ajaxUrl,{method:"POST",credentials:"same-origin",body:data})
				.then(function(r){return r.json();})
				.then(function(resp){
					if(resp && resp.success){
						setStatus("Saved. Reload the page to test.");
						loadAssets();
					}else{
						setStatus("Unable to save.");
					}
				})
				.catch(function(){ setStatus("Unable to save."); });
			}

			document.addEventListener("DOMContentLoaded",function(){
				document.addEventListener("click", function(e){
					var trigger = e.target.closest("#wp-admin-bar-gpt-ahag-admin-bar-scripts a, .gpt-ahag-open-assets-modal a");
					if(trigger){
						e.preventDefault();
						openModal();
					}
				});

				var close = document.querySelector("#gpt-ahag-assets-modal .gpt-ahag-modal-close");
				if(close){ close.addEventListener("click",closeModal); }

				var backdropEl = qs("#gpt-ahag-assets-modal-backdrop");
				if(backdropEl){ backdropEl.addEventListener("click",closeModal); }

				var save = qs("#gpt-ahag-assets-modal-save");
				if(save){ save.addEventListener("click",saveAssets); }

				var reload = qs("#gpt-ahag-assets-modal-reload");
				if(reload){ reload.addEventListener("click",function(){ window.location.reload(); }); }
			});
		})();
		<?php
			$gpt_ahag_inline_js = ob_get_clean();
			if ( function_exists( 'wp_print_inline_script_tag' ) ) {
				wp_print_inline_script_tag( $gpt_ahag_inline_js, array( 'id' => 'goodteam-admin-performance-controls-inline-js' ) );
			} else {
				printf( '<script id="goodteam-admin-performance-controls-inline-js">%s</script>', $gpt_ahag_inline_js ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static plugin JavaScript captured from this file.
			}
			?>
		<?php
	}

	public function ajax_current_page_http() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ) );
		}

		check_ajax_referer( 'gpt_ahag_current_page_http', 'nonce' );

		$endpoint = isset( $_POST['endpoint'] ) ? sanitize_text_field( wp_unslash( $_POST['endpoint'] ) ) : $this->current_endpoint_key();

		$requests = get_option( self::OPT_HTTP_LOG, array() );
		$rules    = get_option( self::OPT_HTTP_RULES, array() );

		if ( ! is_array( $requests ) ) {
			$requests = array();
		}

		if ( ! is_array( $rules ) ) {
			$rules = array();
		}

		$blocked   = isset( $rules['blocked'][ $endpoint ] ) && is_array( $rules['blocked'][ $endpoint ] ) ? $rules['blocked'][ $endpoint ] : array();
		$block_all = ! empty( $rules['block_all'][ $endpoint ] );

		$rows           = array();
		$endpoint_label = $endpoint;

		foreach ( $requests as $request ) {
			if ( isset( $request['endpoint_key'] ) && $request['endpoint_key'] === $endpoint ) {
				$signature = isset( $request['signature'] ) ? $request['signature'] : '';
				$request['blocked'] = $block_all || in_array( $signature, $blocked, true ) ? 1 : 0;
				$rows[] = $this->normalize_log_record_for_display( $request );

				if ( ! empty( $request['endpoint_label'] ) ) {
					$endpoint_label = $request['endpoint_label'];
				}
			}
		}

		wp_send_json_success(
			array(
				'endpoint'       => $endpoint,
				'endpoint_label' => $endpoint_label,
				'requests'       => array_values( $rows ),
				'blocked'        => $blocked,
				'block_all'      => $block_all,
			)
		);
	}

	public function ajax_save_current_page_http() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ) );
		}

		check_ajax_referer( 'gpt_ahag_current_page_http', 'nonce' );

		$endpoint  = isset( $_POST['endpoint'] ) ? sanitize_text_field( wp_unslash( $_POST['endpoint'] ) ) : '';
		$blocked   = isset( $_POST['blocked'] ) && is_array( $_POST['blocked'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['blocked'] ) ) : array();
		$block_all = ! empty( $_POST['block_all'] );

		$rules = get_option( self::OPT_HTTP_RULES, array() );

		if ( ! is_array( $rules ) ) {
			$rules = array();
		}

		if ( ! isset( $rules['blocked'] ) || ! is_array( $rules['blocked'] ) ) {
			$rules['blocked'] = array();
		}

		if ( ! isset( $rules['block_all'] ) || ! is_array( $rules['block_all'] ) ) {
			$rules['block_all'] = array();
		}

		if ( $endpoint ) {
			$rules['blocked'][ $endpoint ] = array_values( array_unique( $blocked ) );

			if ( $block_all ) {
				$rules['block_all'][ $endpoint ] = 1;
			} else {
				unset( $rules['block_all'][ $endpoint ] );
			}
		}

		update_option( self::OPT_HTTP_RULES, $rules, false );

		wp_send_json_success( array( 'message' => 'Saved.' ) );
	}


	public function ajax_current_page_assets() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ) );
		}

		check_ajax_referer( 'gpt_ahag_current_page_http', 'nonce' );

		$endpoint = isset( $_POST['endpoint'] ) ? sanitize_text_field( wp_unslash( $_POST['endpoint'] ) ) : $this->current_endpoint_key();

		$asset_log = get_option( self::OPT_ASSET_LOG, array() );
		$settings  = get_option( self::OPT_ASSETS, array() );
		$endpoints = get_option( self::OPT_ENDPOINTS, array() );

		if ( ! is_array( $asset_log ) ) {
			$asset_log = array();
		}
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		if ( ! is_array( $endpoints ) ) {
			$endpoints = array();
		}

		$scripts = isset( $asset_log[ $endpoint ]['scripts'] ) && is_array( $asset_log[ $endpoint ]['scripts'] ) ? array_values( $asset_log[ $endpoint ]['scripts'] ) : array();
		$styles  = isset( $asset_log[ $endpoint ]['styles'] ) && is_array( $asset_log[ $endpoint ]['styles'] ) ? array_values( $asset_log[ $endpoint ]['styles'] ) : array();

		$disabled_scripts = isset( $settings['scripts'][ $endpoint ] ) && is_array( $settings['scripts'][ $endpoint ] ) ? $settings['scripts'][ $endpoint ] : array();
		$disabled_styles  = isset( $settings['styles'][ $endpoint ] ) && is_array( $settings['styles'][ $endpoint ] ) ? $settings['styles'][ $endpoint ] : array();

		$endpoint_label = isset( $endpoints[ $endpoint ]['label'] ) ? $endpoints[ $endpoint ]['label'] : $endpoint;

		wp_send_json_success(
			array(
				'endpoint'          => $endpoint,
				'endpoint_label'    => $endpoint_label,
				'scripts'           => $scripts,
				'styles'            => $styles,
				'disabled_scripts'  => $disabled_scripts,
				'disabled_styles'   => $disabled_styles,
				'protected_scripts' => array( 'jquery', 'jquery-core', 'jquery-migrate', 'common', 'admin-bar', 'utils', 'wp-util', 'wp-hooks', 'wp-i18n', 'wp-api-fetch', 'updates', 'thickbox' ),
				'protected_styles'  => array( 'wp-admin', 'common', 'forms', 'admin-menu', 'dashboard', 'list-tables', 'edit', 'revisions', 'media', 'themes', 'about', 'nav-menus', 'widgets', 'site-icon', 'l10n', 'buttons', 'dashicons', 'admin-bar' ),
			)
		);
	}

	public function ajax_save_current_page_assets() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ) );
		}

		check_ajax_referer( 'gpt_ahag_current_page_http', 'nonce' );

		$endpoint = isset( $_POST['endpoint'] ) ? sanitize_text_field( wp_unslash( $_POST['endpoint'] ) ) : '';
		$scripts  = isset( $_POST['scripts'] ) && is_array( $_POST['scripts'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['scripts'] ) ) : array();
		$styles   = isset( $_POST['styles'] ) && is_array( $_POST['styles'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['styles'] ) ) : array();

		$settings = get_option( self::OPT_ASSETS, array() );

		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		if ( ! isset( $settings['scripts'] ) || ! is_array( $settings['scripts'] ) ) {
			$settings['scripts'] = array();
		}
		if ( ! isset( $settings['styles'] ) || ! is_array( $settings['styles'] ) ) {
			$settings['styles'] = array();
		}

		$protected_scripts = array( 'jquery', 'jquery-core', 'jquery-migrate', 'common', 'admin-bar', 'utils', 'wp-util', 'wp-hooks', 'wp-i18n', 'wp-api-fetch', 'updates', 'thickbox' );
		$protected_styles  = array( 'wp-admin', 'common', 'forms', 'admin-menu', 'dashboard', 'list-tables', 'edit', 'revisions', 'media', 'themes', 'about', 'nav-menus', 'widgets', 'site-icon', 'l10n', 'buttons', 'dashicons', 'admin-bar' );

		$scripts = array_values( array_diff( array_unique( $scripts ), $protected_scripts ) );
		$styles  = array_values( array_diff( array_unique( $styles ), $protected_styles ) );

		if ( $endpoint ) {
			$settings['scripts'][ $endpoint ] = $scripts;
			$settings['styles'][ $endpoint ]  = $styles;
		}

		update_option( self::OPT_ASSETS, $settings, false );

		wp_send_json_success( array( 'message' => 'Saved.' ) );
	}


	public function render_current_page_assets_modal() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$nonce    = wp_create_nonce( 'gpt_ahag_current_page_http' );
		$endpoint = $this->current_endpoint_key();

		?>
		<?php ob_start(); ?>
			#gpt-ahag-assets-modal-backdrop { display:none; position:fixed; z-index:100000; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,.38); }
			#gpt-ahag-assets-modal { display:none; position:fixed; z-index:100001; top:50px; left:50%; transform:translateX(-50%); width:min(980px, calc(100vw - 48px)); max-height:calc(100vh - 90px); overflow:auto; background:#fff; border-radius:8px; box-shadow:0 14px 40px rgba(0,0,0,.25); }
			#gpt-ahag-assets-modal .gpt-ahag-modal-header { display:flex; align-items:center; justify-content:space-between; padding:16px 18px; border-bottom:1px solid #dcdcde; }
			#gpt-ahag-assets-modal .gpt-ahag-modal-header h2 { margin:0; font-size:18px; }
			#gpt-ahag-assets-modal .gpt-ahag-modal-body { padding:18px; }
			#gpt-ahag-assets-modal .gpt-ahag-modal-footer { padding:14px 18px; border-top:1px solid #dcdcde; background:#f6f7f7; display:flex; gap:8px; align-items:center; }
			#gpt-ahag-assets-modal table { width:100%; border-collapse:collapse; }
			#gpt-ahag-assets-modal th, #gpt-ahag-assets-modal td { padding:9px 8px; border-bottom:1px solid #eee; text-align:left; vertical-align:top; }
			#gpt-ahag-assets-modal th { font-weight:600; background:#f6f7f7; }
			#gpt-ahag-assets-modal .gpt-ahag-small { color:#646970; font-size:12px; }
			#gpt-ahag-assets-modal .gpt-ahag-danger { color:#b32d2e; font-weight:600; }
			#gpt-ahag-assets-modal .gpt-ahag-ok { color:#008a20; font-weight:600; }
			#gpt-ahag-assets-modal .gpt-ahag-modal-close { border:0; background:transparent; font-size:24px; line-height:1; cursor:pointer; }
		<?php
			$gpt_ahag_modal_css = ob_get_clean();
			if ( function_exists( 'wp_print_inline_style_tag' ) ) {
				wp_print_inline_style_tag( $gpt_ahag_modal_css, array( 'id' => 'goodteam-admin-performance-controls-modal-css' ) );
			} else {
				printf( '<style id="goodteam-admin-performance-controls-modal-css">%s</style>', $gpt_ahag_modal_css ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static plugin CSS captured from this file.
			}
			?>

		<div id="gpt-ahag-assets-modal-backdrop"></div>
		<div id="gpt-ahag-assets-modal" role="dialog" aria-modal="true" aria-labelledby="gpt-ahag-assets-modal-title">
			<div class="gpt-ahag-modal-header">
				<h2 id="gpt-ahag-assets-modal-title">Admin Scripts for This Page</h2>
				<button type="button" class="gpt-ahag-modal-close" aria-label="Close">&times;</button>
			</div>
			<div class="gpt-ahag-modal-body">
				<p>Loading scripts and styles for the current admin page...</p>
			</div>
			<div class="gpt-ahag-modal-footer">
				<button type="button" class="button button-primary" id="gpt-ahag-assets-modal-save">Save Rules</button>
				<button type="button" class="button" id="gpt-ahag-assets-modal-reload">Reload Page</button>
				<span class="gpt-ahag-small" id="gpt-ahag-assets-modal-status"></span>
			</div>
		</div>

		<?php ob_start(); ?>
		(function(){
			var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
			var nonce = <?php echo wp_json_encode( $nonce ); ?>;
			var endpoint = <?php echo wp_json_encode( $endpoint ); ?>;
			var modal, backdrop, body, statusEl;

			function qs(sel){ return document.querySelector(sel); }
			function escapeHtml(str){ return String(str).replace(/[&<>"']/g,function(m){ return {"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;","'":"&#039;"}[m]; }); }
			function setStatus(text){ if(statusEl){ statusEl.textContent = text || ""; } }

			function openModal(){
				modal = qs("#gpt-ahag-assets-modal");
				backdrop = qs("#gpt-ahag-assets-modal-backdrop");
				body = qs("#gpt-ahag-assets-modal .gpt-ahag-modal-body");
				statusEl = qs("#gpt-ahag-assets-modal-status");
				if(!modal || !backdrop){ return; }
				backdrop.style.display = "block";
				modal.style.display = "block";
				loadAssets();
			}

			function closeModal(){
				if(modal){ modal.style.display = "none"; }
				if(backdrop){ backdrop.style.display = "none"; }
			}

			function tableFor(title, type, items, disabled, protectedList){
				var html = "<h3>" + escapeHtml(title) + "</h3>";
				if(!items || !items.length){
					return html + "<p>No " + escapeHtml(title.toLowerCase()) + " have been recorded for this page yet. Reload this page once, then open this panel again.</p>";
				}
				html += "<table><thead><tr><th>Unload</th><th>Handle</th><th>Source</th><th>Status</th></tr></thead><tbody>";
				items.forEach(function(item){
					var handle = item.handle || "";
					var isDisabled = disabled.indexOf(handle) !== -1;
					var isProtected = protectedList.indexOf(handle) !== -1;
					html += "<tr>";
					html += "<td>" + (isProtected ? "<input type=\"checkbox\" disabled>" : "<input type=\"checkbox\" class=\"gpt-ahag-asset-check\" data-type=\"" + escapeHtml(type) + "\" value=\"" + escapeHtml(handle) + "\" " + (isDisabled ? "checked" : "") + ">") + "</td>";
					html += "<td><strong>" + escapeHtml(handle) + "</strong></td>";
					html += "<td><span class=\"gpt-ahag-small\">" + escapeHtml(item.src || "") + "</span></td>";
					html += "<td>" + (isProtected ? "<span class=\"gpt-ahag-danger\">Protected</span>" : (isDisabled ? "<span class=\"gpt-ahag-danger\">Unloaded</span>" : "<span class=\"gpt-ahag-ok\">Loaded</span>")) + "</td>";
					html += "</tr>";
				});
				html += "</tbody></table>";
				return html;
			}

			function renderAssets(data){
				var html = "";
				html += "<p><strong>Current page:</strong> " + escapeHtml(data.endpoint_label || data.endpoint || "") + "</p>";
				html += "<p class=\"gpt-ahag-small\">Admin assets are recorded after this admin page has loaded at least once. Unloading scripts and styles can break admin pages, so test carefully.</p>";
				html += tableFor("Scripts", "scripts", data.scripts || [], data.disabled_scripts || [], data.protected_scripts || []);
				html += tableFor("Styles", "styles", data.styles || [], data.disabled_styles || [], data.protected_styles || []);
				body.innerHTML = html;
			}

			function loadAssets(){
				body.innerHTML = "<p>Loading scripts and styles for the current admin page...</p>";
				setStatus("");
				var data = new FormData();
				data.append("action","gpt_ahag_current_page_assets");
				data.append("nonce", nonce);
				data.append("endpoint", endpoint);
				fetch(ajaxUrl,{method:"POST",credentials:"same-origin",body:data})
				.then(function(r){return r.json();})
				.then(function(resp){
					if(!resp || !resp.success){ body.innerHTML = "<p>Unable to load asset data.</p>"; return; }
					renderAssets(resp.data);
				})
				.catch(function(){ body.innerHTML = "<p>Unable to load asset data.</p>"; });
			}

			function saveAssets(){
				var scripts = [];
				var styles = [];
				document.querySelectorAll(".gpt-ahag-asset-check:checked").forEach(function(el){
					if(el.getAttribute("data-type") === "scripts"){ scripts.push(el.value); }
					if(el.getAttribute("data-type") === "styles"){ styles.push(el.value); }
				});
				var data = new FormData();
				data.append("action","gpt_ahag_save_current_page_assets");
				data.append("nonce", nonce);
				data.append("endpoint", endpoint);
				scripts.forEach(function(handle){ data.append("scripts[]", handle); });
				styles.forEach(function(handle){ data.append("styles[]", handle); });
				setStatus("Saving...");
				fetch(ajaxUrl,{method:"POST",credentials:"same-origin",body:data})
				.then(function(r){return r.json();})
				.then(function(resp){
					if(resp && resp.success){ setStatus("Saved. Reload the page to test."); loadAssets(); }
					else{ setStatus("Unable to save."); }
				})
				.catch(function(){ setStatus("Unable to save."); });
			}

			document.addEventListener("click", function(e){
				var trigger = e.target.closest("#wp-admin-bar-gpt-ahag-admin-bar-scripts a");
				if(trigger){
					e.preventDefault();
					openModal();
				}
			});

			document.addEventListener("DOMContentLoaded",function(){
				var close = qs("#gpt-ahag-assets-modal .gpt-ahag-modal-close");
				if(close){ close.addEventListener("click",closeModal); }
				var backdropEl = qs("#gpt-ahag-assets-modal-backdrop");
				if(backdropEl){ backdropEl.addEventListener("click",closeModal); }
				var save = qs("#gpt-ahag-assets-modal-save");
				if(save){ save.addEventListener("click",saveAssets); }
				var reload = qs("#gpt-ahag-assets-modal-reload");
				if(reload){ reload.addEventListener("click",function(){ window.location.reload(); }); }
			});
		})();
		<?php
			$gpt_ahag_inline_js = ob_get_clean();
			if ( function_exists( 'wp_print_inline_script_tag' ) ) {
				wp_print_inline_script_tag( $gpt_ahag_inline_js, array( 'id' => 'goodteam-admin-performance-controls-inline-js' ) );
			} else {
				printf( '<script id="goodteam-admin-performance-controls-inline-js">%s</script>', $gpt_ahag_inline_js ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static plugin JavaScript captured from this file.
			}
			?>
		<?php
	}


	public function ajax_toggle_current_page_notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ) );
		}

		check_ajax_referer( 'gpt_ahag_current_page_http', 'nonce' );

		$endpoint = isset( $_POST['endpoint'] ) ? sanitize_text_field( wp_unslash( $_POST['endpoint'] ) ) : $this->current_endpoint_key();

		if ( $this->is_protected_admin_page() || $this->is_protected_endpoint_key( $endpoint ) ) {
			wp_send_json_error( array( 'message' => 'This admin page is protected. Notices are always shown here.' ) );
		}

		$settings = get_option( self::OPT_NOTICES, array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$hidden_pages = isset( $settings['hidden_endpoints'] ) && is_array( $settings['hidden_endpoints'] ) ? $settings['hidden_endpoints'] : array();

		if ( in_array( $endpoint, $hidden_pages, true ) ) {
			$hidden_pages = array_values( array_diff( $hidden_pages, array( $endpoint ) ) );
			$hidden = false;
		} else {
			$hidden_pages[] = $endpoint;
			$hidden_pages = array_values( array_unique( $hidden_pages ) );
			$hidden = true;
		}

		$settings['hidden_endpoints'] = $hidden_pages;
		unset( $settings['hide_global'] );

		update_option( self::OPT_NOTICES, $settings, false );

		wp_send_json_success(
			array(
				'hidden'  => $hidden,
				'message' => $hidden ? 'Admin notices will be hidden on this page after reload.' : 'Admin notices will be shown on this page after reload.',
			)
		);
	}


	public function render_notice_toggle_footer() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$nonce    = wp_create_nonce( 'gpt_ahag_current_page_http' );
		$endpoint = $this->current_endpoint_key();

		?>
		<?php ob_start(); ?>
		(function(){
			var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
			var nonce = <?php echo wp_json_encode( $nonce ); ?>;
			var endpoint = <?php echo wp_json_encode( $endpoint ); ?>;

			document.addEventListener("click", function(e){
				var trigger = e.target.closest("#wp-admin-bar-gpt-ahag-admin-bar-notices a");
				if(!trigger){ return; }

				e.preventDefault();

				var data = new FormData();
				data.append("action", "gpt_ahag_toggle_current_page_notices");
				data.append("nonce", nonce);
				data.append("endpoint", endpoint);

				fetch(ajaxUrl, {method:"POST", credentials:"same-origin", body:data})
				.then(function(r){ return r.json(); })
				.then(function(resp){
					if(resp && resp.success && resp.data && resp.data.message){
						alert(resp.data.message);
						window.location.reload();
					}else if(resp && resp.data && resp.data.message){
						alert(resp.data.message);
					}else{
						alert("Unable to update notice setting for this page.");
					}
				})
				.catch(function(){
					alert("Unable to update notice setting for this page.");
				});
			});
		})();
		<?php
			$gpt_ahag_inline_js = ob_get_clean();
			if ( function_exists( 'wp_print_inline_script_tag' ) ) {
				wp_print_inline_script_tag( $gpt_ahag_inline_js, array( 'id' => 'goodteam-admin-performance-controls-inline-js' ) );
			} else {
				printf( '<script id="goodteam-admin-performance-controls-inline-js">%s</script>', $gpt_ahag_inline_js ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static plugin JavaScript captured from this file.
			}
			?>
		<?php
	}


	public function save_http() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Permission denied.' ); }
		check_admin_referer( 'gpt_ahag_save_http' );

		$endpoint = isset( $_POST['endpoint'] ) ? sanitize_text_field( wp_unslash( $_POST['endpoint'] ) ) : '';
		$blocked = isset( $_POST['blocked'] ) && is_array( $_POST['blocked'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['blocked'] ) ) : array();
		$block_all = ! empty( $_POST['block_all'] );

		$rules = get_option( self::OPT_HTTP_RULES, array() );
		if ( ! is_array( $rules ) ) { $rules = array(); }
		if ( ! isset( $rules['blocked'] ) || ! is_array( $rules['blocked'] ) ) { $rules['blocked'] = array(); }
		if ( ! isset( $rules['block_all'] ) || ! is_array( $rules['block_all'] ) ) { $rules['block_all'] = array(); }

		if ( $endpoint ) {
			$rules['blocked'][ $endpoint ] = array_values( array_unique( $blocked ) );
			if ( $block_all ) {
				$rules['block_all'][ $endpoint ] = 1;
			} else {
				unset( $rules['block_all'][ $endpoint ] );
			}
		}

		update_option( self::OPT_HTTP_RULES, $rules, false );

		wp_safe_redirect( add_query_arg( array( 'page' => 'goodteam-admin-performance-controls-http', 'endpoint' => rawurlencode( $endpoint ), 'updated' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function save_notices() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Permission denied.' ); }
		check_admin_referer( 'gpt_ahag_save_notices' );

		$hidden_pages = isset( $_POST['hidden_endpoints'] ) && is_array( $_POST['hidden_endpoints'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['hidden_endpoints'] ) ) : array();

		$hidden_pages = array_filter(
			array_values( array_unique( $hidden_pages ) ),
			function( $endpoint_key ) {
				return ! $this->is_protected_endpoint_key( $endpoint_key );
			}
		);

		update_option( self::OPT_NOTICES, array( 'hidden_endpoints' => $hidden_pages ), false );

		wp_safe_redirect( add_query_arg( array( 'page' => 'goodteam-admin-performance-controls-notices', 'updated' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function save_widgets() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Permission denied.' ); }
		check_admin_referer( 'gpt_ahag_save_widgets' );

		$settings = get_option( self::OPT_WIDGETS, array() );
		if ( ! is_array( $settings ) ) { $settings = array(); }

		$settings['disabled'] = isset( $_POST['disabled'] ) && is_array( $_POST['disabled'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['disabled'] ) ) : array();

		update_option( self::OPT_WIDGETS, $settings, false );

		wp_safe_redirect( add_query_arg( array( 'page' => 'goodteam-admin-performance-controls-widgets', 'updated' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function save_assets() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Permission denied.' ); }
		check_admin_referer( 'gpt_ahag_save_assets' );

		$endpoint = isset( $_POST['endpoint'] ) ? sanitize_text_field( wp_unslash( $_POST['endpoint'] ) ) : '';
		$scripts = isset( $_POST['scripts'] ) && is_array( $_POST['scripts'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['scripts'] ) ) : array();
		$styles = isset( $_POST['styles'] ) && is_array( $_POST['styles'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['styles'] ) ) : array();

		$settings = get_option( self::OPT_ASSETS, array() );
		if ( ! is_array( $settings ) ) { $settings = array(); }
		if ( ! isset( $settings['scripts'] ) || ! is_array( $settings['scripts'] ) ) { $settings['scripts'] = array(); }
		if ( ! isset( $settings['styles'] ) || ! is_array( $settings['styles'] ) ) { $settings['styles'] = array(); }

		if ( $endpoint ) {
			$settings['scripts'][ $endpoint ] = array_values( array_unique( $scripts ) );
			$settings['styles'][ $endpoint ] = array_values( array_unique( $styles ) );
		}

		update_option( self::OPT_ASSETS, $settings, false );

		wp_safe_redirect( add_query_arg( array( 'page' => 'goodteam-admin-performance-controls-scripts', 'endpoint' => rawurlencode( $endpoint ), 'updated' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function clear_assets() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Permission denied.' ); }
		check_admin_referer( 'gpt_ahag_clear_assets' );
		delete_option( self::OPT_ASSET_LOG );
		wp_safe_redirect( add_query_arg( array( 'page' => 'goodteam-admin-performance-controls-scripts', 'cleared' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function clear_transients() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Permission denied.' ); }
		check_admin_referer( 'gpt_ahag_clear_transients' );
		delete_option( self::OPT_TRANS_LOG );
		wp_safe_redirect( add_query_arg( array( 'page' => 'goodteam-admin-performance-controls-cache', 'cleared' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}
}

GoodTeam_Admin_Performance::instance();
