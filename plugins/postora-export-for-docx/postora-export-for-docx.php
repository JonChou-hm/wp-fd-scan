<?php
/**
 * Plugin Name:       Postora Export for DOCX & PDF
 * Plugin URI:        https://shopifywpplugins.online/
 * Description:       Manage and export WordPress posts to DOCX and print-ready PDF documents, with dashboard, settings and activity logs.
 * Version:           2.0.7
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            abdulrehmanseo
 * Author URI:        https://shopifywpplugins.online/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       postora-export-for-docx
 *
 * @package Postora_Export_For_DOCX
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'POSTORA_DOCX_VERSION', '2.0.8' );
define( 'POSTORA_DOCX_SITE_URL', 'https://shopifywpplugins.online/' );
define( 'POSTORA_DOCX_PLUGIN_FILE', __FILE__ );
define( 'POSTORA_DOCX_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'POSTORA_DOCX_DB_VERSION', '1.0' );

require_once POSTORA_DOCX_PLUGIN_DIR . 'includes/class-postora-docx-builder.php';
require_once POSTORA_DOCX_PLUGIN_DIR . 'includes/class-postora-install-reporter.php';

final class Postora_Export_For_DOCX {
	const OPTION = 'postora_export_settings';
	const LOG_TABLE_SUFFIX = 'postora_export_logs';

	public function __construct() {
		add_filter( 'post_row_actions', array( $this, 'add_post_row_actions' ), 10, 2 );
		add_filter( 'page_row_actions', array( $this, 'add_post_row_actions' ), 10, 2 );
		add_action( 'add_meta_boxes', array( $this, 'add_export_meta_box' ), 10, 2 );
		add_action( 'admin_post_postora_docx_export', array( $this, 'handle_docx_export' ) );
		add_action( 'admin_post_postora_pdf_export', array( $this, 'handle_pdf_export' ) );
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( POSTORA_DOCX_PLUGIN_FILE ), array( $this, 'add_plugin_action_links' ) );
		add_filter( 'plugin_row_meta', array( $this, 'add_plugin_row_meta' ), 10, 2 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'maybe_upgrade_schema' ), 5 );
		add_action( 'admin_post_postora_clear_logs', array( $this, 'clear_logs' ) );
	}

	public static function activate() {
		global $wpdb;
		if ( ! class_exists( 'ZipArchive' ) ) {
			deactivate_plugins( plugin_basename( POSTORA_DOCX_PLUGIN_FILE ) );
			wp_die( esc_html__( 'Postora requires the PHP Zip extension (ZipArchive). Enable it with your host before activating.', 'postora-export-for-docx' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = $wpdb->prefix . self::LOG_TABLE_SUFFIX;
		$charset = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			post_title text NOT NULL,
			format varchar(10) NOT NULL,
			status varchar(20) NOT NULL,
			message text NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY post_id (post_id),
			KEY format (format),
			KEY status (status),
			KEY created_at (created_at)
		) {$charset};";
		dbDelta( $sql );
		if ( ! get_option( self::OPTION ) ) {
			add_option( self::OPTION, array(
				'enable_docx' => 1,
				'enable_pdf' => 1,
				'row_actions' => 1,
				'editor_box' => 1,
				'post_types' => array( 'post' ),
				'include_featured_image' => 1,
				'include_metadata' => 1,
				'log_retention' => 90,
				'show_leadcatch_promo' => 1,
			) );
		}
		update_option( 'postora_export_db_version', POSTORA_DOCX_DB_VERSION );
		Postora_Install_Reporter::on_activate();
	}

	private function settings() {
		$defaults = array(
			'enable_docx' => 1, 'enable_pdf' => 1, 'row_actions' => 1, 'editor_box' => 1,
			'post_types' => array( 'post' ), 'include_featured_image' => 1,
			'include_metadata' => 1, 'log_retention' => 90, 'show_leadcatch_promo' => 1,
		);
		return wp_parse_args( get_option( self::OPTION, array() ), $defaults );
	}

	public function add_post_row_actions( $actions, $post ) {
		$s = $this->settings();
		if ( empty( $s['row_actions'] ) || ! $this->is_exportable_post( $post ) || ! current_user_can( 'edit_post', $post->ID ) ) { return $actions; }
		if ( ! empty( $s['enable_docx'] ) ) {
			$actions['postora_docx'] = '<a href="' . esc_url( $this->export_url( 'postora_docx_export', $post->ID ) ) . '">' . esc_html__( 'Download DOCX', 'postora-export-for-docx' ) . '</a>';
		}
		if ( ! empty( $s['enable_pdf'] ) ) {
			$actions['postora_pdf'] = '<a href="' . esc_url( $this->export_url( 'postora_pdf_export', $post->ID ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Print / Save PDF', 'postora-export-for-docx' ) . '</a>';
		}
		return $actions;
	}

	public function add_export_meta_box( $post_type, $post ) {
		$s = $this->settings();
		if ( empty( $s['editor_box'] ) || ! $this->is_exportable_post( $post ) || $post_type !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) { return; }
		add_meta_box( 'postora-export', __( 'Postora Document Export', 'postora-export-for-docx' ), array( $this, 'render_meta_box' ), $post_type, 'side', 'default' );
	}

	public function render_meta_box( $post ) {
		$s = $this->settings();
		if ( ! empty( $s['enable_docx'] ) ) {
			echo '<p><a class="button button-primary" href="' . esc_url( $this->export_url( 'postora_docx_export', $post->ID ) ) . '">' . esc_html__( 'Download DOCX', 'postora-export-for-docx' ) . '</a></p>';
		}
		if ( ! empty( $s['enable_pdf'] ) ) {
			echo '<p><a class="button" target="_blank" rel="noopener" href="' . esc_url( $this->export_url( 'postora_pdf_export', $post->ID ) ) . '">' . esc_html__( 'Print / Save PDF', 'postora-export-for-docx' ) . '</a></p>';
		}
		echo '<p class="description">' . esc_html__( 'Save or update the post before exporting to include the latest content. PDF opens a print-ready page; choose Save as PDF in your browser.', 'postora-export-for-docx' ) . '</p>';
	}

	public function handle_docx_export() {
		$post_id = isset( $_GET['post_id'] ) ? absint( wp_unslash( $_GET['post_id'] ) ) : 0;
		$this->validate_export_request( $post_id, 'docx' );
		if ( ! class_exists( 'ZipArchive' ) ) { $this->fail_export( $post_id, 'docx', 'PHP ZipArchive is unavailable.' ); wp_die( esc_html__( 'DOCX export requires the PHP Zip extension.', 'postora-export-for-docx' ), '', array( 'response' => 500 ) ); }
		$post = get_post( $post_id );
		$filename = $this->make_filename( $post, 'docx' );
		$tempfile = wp_tempnam( $filename );
		if ( ! $tempfile ) { $this->fail_export( $post_id, 'docx', 'Could not create temporary file.' ); wp_die( esc_html__( 'WordPress could not create a temporary export file.', 'postora-export-for-docx' ), '', array( 'response' => 500 ) ); }
		try {
			$builder = new Postora_DOCX_Builder();
			$builder->build_from_post( $post, $tempfile );
		} catch ( Throwable $e ) {
			$this->delete_temp_file( $tempfile );
			$this->fail_export( $post_id, 'docx', $e->getMessage() );
			wp_die( esc_html__( 'The DOCX file could not be created. Check the server error log.', 'postora-export-for-docx' ), '', array( 'response' => 500 ) );
		}
		$size = is_file( $tempfile ) ? filesize( $tempfile ) : 0;
		if ( ! $size ) { $this->delete_temp_file( $tempfile ); $this->fail_export( $post_id, 'docx', 'Generated file was empty.' ); wp_die( esc_html__( 'The generated DOCX file was empty.', 'postora-export-for-docx' ), '', array( 'response' => 500 ) ); }
		$this->log_activity( $post_id, 'docx', 'success', 'DOCX generated successfully.' );
		nocache_headers();
		header( 'Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . (string) $size );
		header( 'X-Content-Type-Options: nosniff' );
		while ( ob_get_level() ) { ob_end_clean(); }
		readfile( $tempfile ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_readfile
		$this->delete_temp_file( $tempfile );
		exit;
	}

	public function handle_pdf_export() {
		$post_id = isset( $_GET['post_id'] ) ? absint( wp_unslash( $_GET['post_id'] ) ) : 0;
		$this->validate_export_request( $post_id, 'pdf' );
		$post = get_post( $post_id );
		$s = $this->settings();
		$title = get_the_title( $post );
		$content = apply_filters( 'the_content', $post->post_content );
		$featured = ( ! empty( $s['include_featured_image'] ) && has_post_thumbnail( $post ) ) ? get_the_post_thumbnail( $post, 'large', array( 'class' => 'postora-featured' ) ) : '';
		$meta = '';
		if ( ! empty( $s['include_metadata'] ) ) {
			$meta = '<p class="meta">' . esc_html( get_bloginfo( 'name' ) . ' · ' . get_the_date( '', $post ) . ' · ' . get_the_author_meta( 'display_name', $post->post_author ) ) . '</p>';
		}
		$this->log_activity( $post_id, 'pdf', 'success', 'PDF print view generated; browser Save as PDF is required.' );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		?><!doctype html><html <?php language_attributes(); ?>><head><meta charset="<?php echo esc_attr( get_option( 'blog_charset' ) ); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?php echo esc_html( $title ); ?></title>
		<style>
			*{box-sizing:border-box}body{margin:0;background:#eef2f7;color:#172033;font:16px/1.65 Arial,sans-serif}.toolbar{position:sticky;top:0;background:#10264b;color:#fff;padding:12px 20px;display:flex;justify-content:center;gap:12px;z-index:5}.toolbar button{border:0;border-radius:5px;padding:10px 18px;background:#3b82f6;color:#fff;font-weight:700;cursor:pointer}.paper{max-width:850px;min-height:100vh;margin:28px auto;padding:65px 70px;background:#fff;box-shadow:0 8px 35px #182b481c}.paper h1{font-size:34px;line-height:1.2;margin:0 0 12px;color:#10264b}.meta{color:#667085;font-size:13px;border-bottom:1px solid #e5eaf1;padding-bottom:18px;margin-bottom:28px}.paper img{max-width:100%;height:auto}.paper table{width:100%;border-collapse:collapse}.paper th,.paper td{border:1px solid #d8dee9;padding:8px;text-align:left}.paper pre{white-space:pre-wrap;overflow-wrap:anywhere;background:#f4f6f9;padding:12px}.paper blockquote{border-left:4px solid #3b82f6;padding-left:18px;color:#526079;margin-left:0}.paper a{color:#1d4ed8}@media(max-width:700px){.paper{margin:0;padding:28px 22px}.toolbar{position:static}}@media print{body{background:#fff}.toolbar{display:none}.paper{max-width:none;min-height:0;margin:0;padding:0;box-shadow:none}@page{margin:18mm}}
		</style></head><body><div class="toolbar"><button onclick="window.print()">Print / Save as PDF</button><button onclick="window.close()">Close</button></div><main class="paper"><h1><?php echo esc_html( $title ); ?></h1><?php echo wp_kses_post( $meta ); ?><?php echo wp_kses_post( $featured ); ?><div class="postora-content"><?php echo wp_kses_post( $content ); ?></div></main><script>window.addEventListener('load',function(){setTimeout(function(){window.print();},350);});</script></body></html><?php
		exit;
	}

	private function validate_export_request( $post_id, $format ) {
		$action = ( 'pdf' === $format ) ? 'postora_pdf_export' : 'postora_docx_export';
		if ( ! $post_id ) { wp_die( esc_html__( 'A valid post was not provided.', 'postora-export-for-docx' ), '', array( 'response' => 400 ) ); }
		check_admin_referer( $action . '_' . $post_id );
		if ( ! current_user_can( 'edit_post', $post_id ) ) { $this->fail_export( $post_id, $format, 'Permission denied.' ); wp_die( esc_html__( 'You are not allowed to export this post.', 'postora-export-for-docx' ), '', array( 'response' => 403 ) ); }
		$post = get_post( $post_id );
		if ( ! $this->is_exportable_post( $post ) ) { wp_die( esc_html__( 'The requested post cannot be exported.', 'postora-export-for-docx' ), '', array( 'response' => 404 ) ); }
		$s = $this->settings();
		if ( ( 'pdf' === $format && empty( $s['enable_pdf'] ) ) || ( 'docx' === $format && empty( $s['enable_docx'] ) ) ) { wp_die( esc_html__( 'This export format is disabled in Postora settings.', 'postora-export-for-docx' ), '', array( 'response' => 403 ) ); }
	}

	private function is_exportable_post( $post ) {
		if ( ! $post instanceof WP_Post || in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ) { return false; }
		$s = $this->settings();
		$types = array_filter( array_map( 'sanitize_key', (array) $s['post_types'] ) );
		$types = apply_filters( 'postora_docx_supported_post_types', $types );
		return in_array( $post->post_type, (array) $types, true );
	}

	private function export_url( $action, $post_id ) {
		$url = add_query_arg( array( 'action' => $action, 'post_id' => absint( $post_id ) ), admin_url( 'admin-post.php' ) );
		return wp_nonce_url( $url, $action . '_' . absint( $post_id ) );
	}

	private function make_filename( $post, $extension ) {
		$base = sanitize_title( $post->post_title );
		if ( '' === $base ) { $base = 'post-' . $post->ID; }
		return sanitize_file_name( substr( $base, 0, 100 ) . '.' . $extension );
	}

	private function delete_temp_file( $path ) {
		if ( is_file( $path ) ) { wp_delete_file( $path ); }
	}

	private function log_activity( $post_id, $format, $status, $message = '' ) {
		global $wpdb;
		$table = $wpdb->prefix . self::LOG_TABLE_SUFFIX;
		$post = get_post( $post_id );
		$wpdb->insert( $table, array(
			'user_id' => get_current_user_id(), 'post_id' => absint( $post_id ),
			'post_title' => $post ? $post->post_title : '', 'format' => sanitize_key( $format ),
			'status' => sanitize_key( $status ), 'message' => sanitize_text_field( $message ),
			'created_at' => current_time( 'mysql', true ),
		), array( '%d', '%d', '%s', '%s', '%s', '%s', '%s' ) );
		$this->prune_logs();
	}

	private function fail_export( $post_id, $format, $message ) {
		$this->log_activity( $post_id, $format, 'failed', $message );
		error_log( 'Postora export failed (' . absint( $post_id ) . '): ' . sanitize_text_field( $message ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	private function prune_logs() {
		global $wpdb;
		$days = absint( $this->settings()['log_retention'] );
		if ( 0 === $days ) { return; }
		$table = $wpdb->prefix . self::LOG_TABLE_SUFFIX;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) ) ) );
	}

	public function admin_menu() {
		add_menu_page( __( 'Postora Export', 'postora-export-for-docx' ), __( 'Postora Export', 'postora-export-for-docx' ), 'manage_options', 'postora-export', array( $this, 'render_dashboard' ), 'dashicons-media-document', 59);
		add_submenu_page( 'postora-export', __( 'Dashboard', 'postora-export-for-docx' ), __( 'Dashboard', 'postora-export-for-docx' ), 'manage_options', 'postora-export', array( $this, 'render_dashboard' ) );
		add_submenu_page( 'postora-export', __( 'Activity Logs', 'postora-export-for-docx' ), __( 'Activity Logs', 'postora-export-for-docx' ), 'manage_options', 'postora-export-logs', array( $this, 'render_logs' ) );
		add_submenu_page( 'postora-export', __( 'Settings', 'postora-export-for-docx' ), __( 'Settings', 'postora-export-for-docx' ), 'manage_options', 'postora-export-settings', array( $this, 'render_settings' ) );
	}

	public function maybe_upgrade_schema() {
		if ( get_option( 'postora_export_db_version' ) === POSTORA_DOCX_DB_VERSION ) { return; }
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = $wpdb->prefix . self::LOG_TABLE_SUFFIX;
		$charset = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			post_title text NOT NULL,
			format varchar(10) NOT NULL,
			status varchar(20) NOT NULL,
			message text NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY post_id (post_id),
			KEY format (format),
			KEY status (status),
			KEY created_at (created_at)
		) {$charset};";
		dbDelta( $sql );
		update_option( 'postora_export_db_version', POSTORA_DOCX_DB_VERSION );
	}

	public function register_settings() {
		register_setting( 'postora_export_group', self::OPTION, array( $this, 'sanitize_settings' ) );
	}

	public function sanitize_settings( $input ) {
		$valid_types = get_post_types( array( 'show_ui' => true ), 'names' );
		$types = isset( $input['post_types'] ) ? array_map( 'sanitize_key', (array) $input['post_types'] ) : array();
		$types = array_values( array_intersect( $types, $valid_types ) );
		return array(
			'enable_docx' => empty( $input['enable_docx'] ) ? 0 : 1,
			'enable_pdf' => empty( $input['enable_pdf'] ) ? 0 : 1,
			'row_actions' => empty( $input['row_actions'] ) ? 0 : 1,
			'editor_box' => empty( $input['editor_box'] ) ? 0 : 1,
			'post_types' => $types,
			'include_featured_image' => empty( $input['include_featured_image'] ) ? 0 : 1,
			'include_metadata' => empty( $input['include_metadata'] ) ? 0 : 1,
			'log_retention' => isset( $input['log_retention'] ) ? min( 3650, absint( $input['log_retention'] ) ) : 90,
			'show_leadcatch_promo' => empty( $input['show_leadcatch_promo'] ) ? 0 : 1,
		);
	}

	/* ------------------------------------------------------------------
	 * Admin UI helpers
	 * ---------------------------------------------------------------- */

	/** Load the admin stylesheet only on Postora screens. */
	public function enqueue_admin_assets( $hook ) {
		if ( false === strpos( (string) $hook, 'postora-export' ) ) { return; }
		wp_register_style( 'postora-admin', false, array(), POSTORA_DOCX_VERSION );
		wp_enqueue_style( 'postora-admin' );
		wp_add_inline_style( 'postora-admin', $this->admin_css() );
	}

	/** Add Dashboard / Settings links on the Plugins screen. */
	public function add_plugin_action_links( $links ) {
		$custom = array(
			'<a href="' . esc_url( admin_url( 'admin.php?page=postora-export' ) ) . '">' . esc_html__( 'Dashboard', 'postora-export-for-docx' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=postora-export-settings' ) ) . '">' . esc_html__( 'Settings', 'postora-export-for-docx' ) . '</a>',
		);
		return array_merge( $custom, $links );
	}

	/** Add the website link to the plugin row meta on the Plugins screen. */
	public function add_plugin_row_meta( $meta, $file ) {
		if ( plugin_basename( POSTORA_DOCX_PLUGIN_FILE ) !== $file ) { return $meta; }
		$meta[] = '<a href="' . esc_url( POSTORA_DOCX_SITE_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Visit website', 'postora-export-for-docx' ) . '</a>';
		return $meta;
	}

	private function admin_css() {
		return '
.postora-wrap{--p-navy:#0f172a;--p-blue:#2563eb;--p-indigo:#4f46e5;--p-green:#16a34a;--p-red:#dc2626;--p-amber:#d97706;--p-text:#1e293b;--p-muted:#64748b;--p-line:#e2e8f0;--p-bg:#f8fafc;max-width:1180px;margin:20px 20px 0 2px;color:var(--p-text);font-size:14px}
.postora-wrap *{box-sizing:border-box}
.postora-wrap h1,.postora-wrap h2,.postora-wrap h3{margin:0;color:inherit}
.postora-hero{position:relative;overflow:hidden;display:flex;flex-wrap:wrap;gap:20px;align-items:center;justify-content:space-between;padding:32px 36px;border-radius:16px;color:#fff;background:linear-gradient(125deg,#0f172a 0%,#1e3a8a 55%,#4f46e5 100%);box-shadow:0 12px 32px rgba(30,58,138,.28)}
.postora-hero:before,.postora-hero:after{content:"";position:absolute;border-radius:50%;background:rgba(255,255,255,.07);pointer-events:none}
.postora-hero:before{width:260px;height:260px;right:-60px;top:-120px}
.postora-hero:after{width:180px;height:180px;right:140px;bottom:-110px}
.postora-hero-main{display:flex;gap:18px;align-items:center;position:relative;z-index:1}
.postora-logo{width:60px;height:60px;border-radius:16px;background:rgba(255,255,255,.14);display:flex;align-items:center;justify-content:center;flex:none;border:1px solid rgba(255,255,255,.25)}
.postora-logo .dashicons{font-size:32px;width:32px;height:32px;color:#fff}
.postora-hero h1{font-size:26px;line-height:1.25;font-weight:700;color:#fff}
.postora-hero p{margin:6px 0 0;color:#cbd5e1;font-size:14px;max-width:560px}
.postora-badge{display:inline-block;margin-left:8px;padding:2px 10px;font-size:11px;font-weight:600;border-radius:999px;background:rgba(255,255,255,.18);color:#fff;vertical-align:middle;letter-spacing:.3px}
.postora-hero-actions{display:flex;gap:10px;flex-wrap:wrap;position:relative;z-index:1}
.postora-header-promo{position:relative;z-index:1;display:flex;align-items:center;justify-content:space-between;gap:14px;flex:0 1 390px;min-width:280px;padding:13px 15px;border:1px solid rgba(191,219,254,.55);border-radius:11px;background:rgba(255,255,255,.10);backdrop-filter:blur(3px)}
.postora-header-promo-copy{min-width:0}
.postora-header-promo strong{display:block;color:#fff;font-size:13px;line-height:1.35}
.postora-header-promo p{margin:4px 0 0;color:#dbeafe;font-size:11.5px;line-height:1.45;max-width:245px}
.postora-header-promo .postora-btn{flex:none;padding:8px 12px;font-size:12px;white-space:nowrap}
.postora-header-promo .postora-btn .dashicons{color:inherit}
@media(max-width:900px){.postora-header-promo{flex:1 1 100%;max-width:none}.postora-hero{align-items:flex-start}}
.postora-btn,.postora-wrap a.postora-btn{display:inline-flex;align-items:center;gap:6px;padding:9px 18px;border-radius:10px;font-weight:600;font-size:13px;text-decoration:none;border:1px solid transparent;cursor:pointer;transition:transform .15s,box-shadow .15s,background .15s;line-height:1.4}
.postora-btn:hover{transform:translateY(-1px)}
.postora-btn .dashicons{font-size:16px;width:16px;height:16px}
.postora-btn-light,.postora-wrap a.postora-btn-light{background:#fff;color:#1e3a8a}
.postora-btn-light:hover{box-shadow:0 6px 16px rgba(0,0,0,.2);color:#1e3a8a}
.postora-btn-ghost,.postora-wrap a.postora-btn-ghost{background:rgba(255,255,255,.12);color:#fff;border-color:rgba(255,255,255,.35)}
.postora-btn-ghost:hover{background:rgba(255,255,255,.22);color:#fff}
.postora-btn-primary,.postora-wrap a.postora-btn-primary{background:var(--p-blue);color:#fff}
.postora-btn-primary:hover{background:#1d4ed8;color:#fff;box-shadow:0 6px 16px rgba(37,99,235,.3)}
.postora-btn-soft,.postora-wrap a.postora-btn-soft{background:#eff6ff;color:#1d4ed8;border-color:#bfdbfe}
.postora-btn-soft:hover{background:#dbeafe;color:#1d4ed8}
.postora-btn-danger{background:#fff;color:var(--p-red);border-color:#fecaca}
.postora-btn-danger:hover{background:#fef2f2}
.postora-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:16px;margin:22px 0}
.postora-stat{position:relative;background:#fff;border:1px solid var(--p-line);border-radius:14px;padding:20px 22px;display:flex;gap:16px;align-items:center;box-shadow:0 1px 3px rgba(15,23,42,.05);transition:box-shadow .2s,transform .2s}
.postora-stat:hover{box-shadow:0 10px 24px rgba(15,23,42,.09);transform:translateY(-2px)}
.postora-stat-icon{width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;flex:none}
.postora-stat-icon .dashicons{font-size:24px;width:24px;height:24px}
.postora-stat strong{display:block;font-size:28px;line-height:1.1;font-weight:700;color:var(--p-navy)}
.postora-stat span.lbl{display:block;margin-top:4px;color:var(--p-muted);font-size:12.5px}
.postora-tone-blue{background:#dbeafe;color:#1d4ed8}
.postora-tone-indigo{background:#e0e7ff;color:#4338ca}
.postora-tone-green{background:#dcfce7;color:#15803d}
.postora-tone-red{background:#fee2e2;color:#b91c1c}
.postora-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:18px;margin:18px 0}
.postora-card{background:#fff;border:1px solid var(--p-line);border-radius:14px;padding:22px 24px;box-shadow:0 1px 3px rgba(15,23,42,.05);margin:18px 0}
.postora-grid .postora-card{margin:0}
.postora-card-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:16px;padding-bottom:14px;border-bottom:1px solid var(--p-line)}
.postora-card-head h2{font-size:16px;font-weight:700;display:flex;align-items:center;gap:8px}
.postora-card-head h2 .dashicons{color:var(--p-blue)}
.postora-card-head p{margin:4px 0 0;color:var(--p-muted);font-size:13px}
.postora-actions{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px}
.postora-action{display:flex;flex-direction:column;gap:8px;padding:16px;border:1px solid var(--p-line);border-radius:12px;background:var(--p-bg);text-decoration:none;color:var(--p-text);transition:all .15s}
.postora-action:hover{border-color:#93c5fd;background:#eff6ff;transform:translateY(-2px);color:var(--p-text);box-shadow:0 8px 18px rgba(37,99,235,.12)}
.postora-action .dashicons{font-size:22px;width:22px;height:22px;color:var(--p-blue)}
.postora-action b{font-size:13.5px}
.postora-action small{color:var(--p-muted);font-size:12px;line-height:1.4}
.postora-list{margin:0;padding:0;list-style:none}
.postora-list li{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:11px 0;border-bottom:1px dashed var(--p-line)}
.postora-list li:last-child{border-bottom:0}
.postora-list li span.k{color:var(--p-muted)}
.postora-pill{display:inline-flex;align-items:center;gap:5px;padding:3px 11px;border-radius:999px;font-size:12px;font-weight:600;line-height:1.5}
.postora-pill:before{content:"";width:6px;height:6px;border-radius:50%;background:currentColor}
.postora-pill-ok{background:#dcfce7;color:#15803d}
.postora-pill-bad{background:#fee2e2;color:#b91c1c}
.postora-pill-off{background:#f1f5f9;color:#64748b}
.postora-pill-fmt{background:#e0e7ff;color:#4338ca}
.postora-pill-fmt:before{display:none}
.postora-pill-fmt.pdf{background:#fef3c7;color:#b45309}
.postora-note{margin:14px 0 0;padding:12px 14px;border-radius:10px;background:#f8fafc;border:1px solid var(--p-line);color:var(--p-muted);font-size:12.5px;line-height:1.55}
.postora-table-wrap{overflow-x:auto;border:1px solid var(--p-line);border-radius:12px}
.postora-table{width:100%;border-collapse:collapse;background:#fff;font-size:13px}
.postora-table th{background:var(--p-bg);text-align:left;padding:12px 14px;font-size:11.5px;text-transform:uppercase;letter-spacing:.5px;color:var(--p-muted);font-weight:700;border-bottom:1px solid var(--p-line);white-space:nowrap}
.postora-table td{padding:12px 14px;border-bottom:1px solid #f1f5f9;vertical-align:middle}
.postora-table tr:last-child td{border-bottom:0}
.postora-table tbody tr:hover td{background:#f8fafc}
.postora-table a{color:var(--p-blue);font-weight:600;text-decoration:none}
.postora-table small{color:var(--p-muted)}
.postora-empty{text-align:center;padding:36px 16px;color:var(--p-muted)}
.postora-empty .dashicons{font-size:38px;width:38px;height:38px;color:#cbd5e1;margin-bottom:6px}
.postora-link-more{display:inline-block;margin-top:14px;font-weight:600;color:var(--p-blue);text-decoration:none}
.postora-promo{position:relative;overflow:hidden;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:18px;margin:22px 0;padding:24px 28px;border-radius:14px;border:1px solid #bfdbfe;background:linear-gradient(120deg,#eff6ff 0%,#eef2ff 100%)}
.postora-promo h2{font-size:17px;font-weight:700;color:#1e3a8a}
.postora-promo p{margin:6px 0 0;color:#475569;max-width:680px;line-height:1.6}
.postora-promo .postora-promo-sub{font-size:12px;color:#64748b;margin-top:8px}
.postora-footer{display:flex;flex-wrap:wrap;gap:8px 18px;align-items:center;justify-content:space-between;margin:26px 0 10px;padding:16px 4px;color:var(--p-muted);font-size:12.5px;border-top:1px solid var(--p-line)}
.postora-footer a{color:var(--p-blue);font-weight:600;text-decoration:none}
.postora-footer a:hover{text-decoration:underline}
.postora-setting{display:grid;grid-template-columns:minmax(200px,300px) 1fr;gap:12px 32px;padding:20px 0;border-bottom:1px solid var(--p-line)}
.postora-setting:last-of-type{border-bottom:0}
.postora-setting h3{font-size:14px;font-weight:700}
.postora-setting .desc{margin:4px 0 0;color:var(--p-muted);font-size:12.5px;line-height:1.5}
.postora-switch{display:flex;align-items:center;gap:12px;margin:0 0 12px;cursor:pointer;user-select:none}
.postora-switch:last-child{margin-bottom:0}
.postora-switch input{position:absolute;opacity:0;width:0;height:0}
.postora-slider{position:relative;flex:none;width:42px;height:24px;border-radius:999px;background:#cbd5e1;transition:background .2s}
.postora-slider:after{content:"";position:absolute;left:3px;top:3px;width:18px;height:18px;border-radius:50%;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.3);transition:transform .2s}
.postora-switch input:checked+.postora-slider{background:var(--p-blue)}
.postora-switch input:checked+.postora-slider:after{transform:translateX(18px)}
.postora-switch input:focus-visible+.postora-slider{outline:2px solid #93c5fd;outline-offset:2px}
.postora-chips{display:flex;flex-wrap:wrap;gap:10px}
.postora-chip{position:relative;cursor:pointer}
.postora-chip input{position:absolute;opacity:0}
.postora-chip span{display:inline-block;padding:7px 16px;border-radius:999px;border:1px solid var(--p-line);background:#fff;color:var(--p-text);font-size:13px;transition:all .15s}
.postora-chip:hover span{border-color:#93c5fd}
.postora-chip input:checked+span{background:var(--p-blue);border-color:var(--p-blue);color:#fff;font-weight:600}
.postora-chip input:focus-visible+span{outline:2px solid #93c5fd;outline-offset:2px}
.postora-number{display:flex;align-items:center;gap:10px}
.postora-number input{width:100px;padding:8px 12px;border-radius:8px;border:1px solid #cbd5e1}
.postora-number input:focus{border-color:var(--p-blue);box-shadow:0 0 0 3px rgba(37,99,235,.15);outline:0}
.postora-savebar{display:flex;gap:12px;align-items:center;padding-top:20px;margin-top:6px;border-top:1px solid var(--p-line)}
.postora-savebar .button-primary{background:var(--p-blue);border-color:var(--p-blue);border-radius:10px;padding:4px 26px;font-weight:600;height:auto;line-height:2.3}
.postora-savebar .button-primary:hover{background:#1d4ed8;border-color:#1d4ed8}
.postora-toolbar{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:16px}
.postora-toolbar p{margin:0;color:var(--p-muted)}
.postora-alert{margin:18px 0 0;padding:12px 16px;border-radius:10px;background:#dcfce7;border:1px solid #86efac;color:#166534;font-weight:600}
@media(max-width:782px){.postora-hero{padding:24px 20px}.postora-setting{grid-template-columns:1fr}.postora-wrap{margin-right:10px}}
		';
	}

	/** Shared page header. */
	private function render_page_header( $title, $subtitle, $icon = 'dashicons-media-document', $show_actions = true ) {
		?>
		<div class="postora-hero">
			<div class="postora-hero-main">
				<div class="postora-logo"><span class="dashicons <?php echo esc_attr( $icon ); ?>"></span></div>
				<div>
					<h1><?php echo esc_html( $title ); ?><span class="postora-badge">v<?php echo esc_html( POSTORA_DOCX_VERSION ); ?></span></h1>
					<p><?php echo esc_html( $subtitle ); ?></p>
				</div>
			</div>
			<?php $this->render_leadcatch_header_promo(); ?>
			<?php if ( $show_actions ) : ?>
			<div class="postora-hero-actions">
				<a class="postora-btn postora-btn-light" href="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>"><span class="dashicons dashicons-admin-post"></span><?php esc_html_e( 'Browse Posts', 'postora-export-for-docx' ); ?></a>
				<a class="postora-btn postora-btn-ghost" href="<?php echo esc_url( POSTORA_DOCX_SITE_URL ); ?>" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-admin-site-alt3"></span><?php esc_html_e( 'Visit Website', 'postora-export-for-docx' ); ?></a>
			</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Shared page footer. */
	private function render_page_footer() {
		?>
		<div class="postora-footer">
			<span><?php echo esc_html( sprintf( /* translators: %s: plugin version */ __( 'Postora Export for DOCX & PDF · Version %s', 'postora-export-for-docx' ), POSTORA_DOCX_VERSION ) ); ?> · <?php esc_html_e( 'Developed by abdulrehmanseo', 'postora-export-for-docx' ); ?></span>
			<span><a href="<?php echo esc_url( POSTORA_DOCX_SITE_URL ); ?>" target="_blank" rel="noopener noreferrer">shopifywpplugins.online</a></span>
		</div>
		<?php
	}

	/** Render a switch control. */
	private function render_switch( $key, $checked, $label ) {
		?>
		<label class="postora-switch"><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $checked ); ?>><span class="postora-slider"></span><span><?php echo esc_html( $label ); ?></span></label>
		<?php
	}

	/* ------------------------------------------------------------------
	 * Dashboard
	 * ---------------------------------------------------------------- */

	public function render_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		global $wpdb;
		$s      = $this->settings();
		$table  = $wpdb->prefix . self::LOG_TABLE_SUFFIX;
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		$total  = $exists ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) : 0;
		$docx   = $exists ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE format='docx' AND status='success'" ) : 0;
		$pdf    = $exists ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE format='pdf' AND status='success'" ) : 0;
		$failed = $exists ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status='failed'" ) : 0;
		$recent = $exists ? $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 8" ) : array();
		$rate   = ( $docx + $pdf + $failed ) > 0 ? round( ( ( $docx + $pdf ) / ( $docx + $pdf + $failed ) ) * 100 ) : 100;
		$zip_ok = class_exists( 'ZipArchive' );
		?>
		<div class="wrap postora-wrap">
			<?php $this->render_page_header( __( 'Postora Export Dashboard', 'postora-export-for-docx' ), __( 'Export posts to Word and print-ready PDF, track activity and control how the plugin behaves.', 'postora-export-for-docx' ) ); ?>

			<div class="postora-stats">
				<div class="postora-stat"><div class="postora-stat-icon postora-tone-blue"><span class="dashicons dashicons-chart-bar"></span></div><div><strong><?php echo esc_html( number_format_i18n( $total ) ); ?></strong><span class="lbl"><?php esc_html_e( 'Total logged exports', 'postora-export-for-docx' ); ?></span></div></div>
				<div class="postora-stat"><div class="postora-stat-icon postora-tone-indigo"><span class="dashicons dashicons-media-document"></span></div><div><strong><?php echo esc_html( number_format_i18n( $docx ) ); ?></strong><span class="lbl"><?php esc_html_e( 'Successful DOCX exports', 'postora-export-for-docx' ); ?></span></div></div>
				<div class="postora-stat"><div class="postora-stat-icon postora-tone-green"><span class="dashicons dashicons-printer"></span></div><div><strong><?php echo esc_html( number_format_i18n( $pdf ) ); ?></strong><span class="lbl"><?php esc_html_e( 'PDF print views generated', 'postora-export-for-docx' ); ?></span></div></div>
				<div class="postora-stat"><div class="postora-stat-icon postora-tone-red"><span class="dashicons dashicons-warning"></span></div><div><strong><?php echo esc_html( number_format_i18n( $failed ) ); ?></strong><span class="lbl"><?php esc_html_e( 'Failed exports', 'postora-export-for-docx' ); ?></span></div></div>
			</div>

			<div class="postora-card">
				<div class="postora-card-head"><div><h2><span class="dashicons dashicons-superhero-alt"></span><?php esc_html_e( 'Quick actions', 'postora-export-for-docx' ); ?></h2></div></div>
				<div class="postora-actions">
					<a class="postora-action" href="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>"><span class="dashicons dashicons-admin-post"></span><b><?php esc_html_e( 'Browse Posts', 'postora-export-for-docx' ); ?></b><small><?php esc_html_e( 'Pick a post and export it.', 'postora-export-for-docx' ); ?></small></a>
					<a class="postora-action" href="<?php echo esc_url( admin_url( 'admin.php?page=postora-export-logs' ) ); ?>"><span class="dashicons dashicons-list-view"></span><b><?php esc_html_e( 'Activity Logs', 'postora-export-for-docx' ); ?></b><small><?php esc_html_e( 'Review every export event.', 'postora-export-for-docx' ); ?></small></a>
					<a class="postora-action" href="<?php echo esc_url( admin_url( 'admin.php?page=postora-export-settings' ) ); ?>"><span class="dashicons dashicons-admin-generic"></span><b><?php esc_html_e( 'Settings', 'postora-export-for-docx' ); ?></b><small><?php esc_html_e( 'Formats, post types and logs.', 'postora-export-for-docx' ); ?></small></a>
					<a class="postora-action" href="<?php echo esc_url( POSTORA_DOCX_SITE_URL ); ?>" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-external"></span><b><?php esc_html_e( 'Our Website', 'postora-export-for-docx' ); ?></b><small>shopifywpplugins.online</small></a>
				</div>
			</div>

			<div class="postora-grid">
				<div class="postora-card">
					<div class="postora-card-head"><div><h2><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e( 'System compatibility', 'postora-export-for-docx' ); ?></h2></div></div>
					<ul class="postora-list">
						<li><span class="k"><?php esc_html_e( 'Current PHP version', 'postora-export-for-docx' ); ?></span><strong><?php echo esc_html( PHP_VERSION ); ?></strong></li>
						<li><span class="k"><?php esc_html_e( 'Minimum required PHP', 'postora-export-for-docx' ); ?></span><strong>7.4+</strong></li>
						<li><span class="k"><?php esc_html_e( 'Recommended PHP', 'postora-export-for-docx' ); ?></span><strong><?php esc_html_e( '8.3 or newer', 'postora-export-for-docx' ); ?></strong></li>
						<li><span class="k"><?php esc_html_e( 'PHP Zip extension', 'postora-export-for-docx' ); ?></span><?php echo $zip_ok ? '<span class="postora-pill postora-pill-ok">' . esc_html__( 'Available', 'postora-export-for-docx' ) . '</span>' : '<span class="postora-pill postora-pill-bad">' . esc_html__( 'Missing — DOCX export unavailable', 'postora-export-for-docx' ) . '</span>'; ?></li>
					</ul>
					<p class="postora-note"><?php esc_html_e( 'Postora keeps PHP 7.4 as its minimum for broad WordPress compatibility. For security, performance and long-term maintenance, use a currently supported PHP release.', 'postora-export-for-docx' ); ?></p>
				</div>
				<div class="postora-card">
					<div class="postora-card-head"><div><h2><span class="dashicons dashicons-admin-settings"></span><?php esc_html_e( 'Current configuration', 'postora-export-for-docx' ); ?></h2></div><a class="postora-btn postora-btn-soft" href="<?php echo esc_url( admin_url( 'admin.php?page=postora-export-settings' ) ); ?>"><?php esc_html_e( 'Edit', 'postora-export-for-docx' ); ?></a></div>
					<ul class="postora-list">
						<li><span class="k"><?php esc_html_e( 'DOCX export', 'postora-export-for-docx' ); ?></span><?php echo ! empty( $s['enable_docx'] ) ? '<span class="postora-pill postora-pill-ok">' . esc_html__( 'Enabled', 'postora-export-for-docx' ) . '</span>' : '<span class="postora-pill postora-pill-off">' . esc_html__( 'Disabled', 'postora-export-for-docx' ) . '</span>'; ?></li>
						<li><span class="k"><?php esc_html_e( 'PDF print / Save as PDF', 'postora-export-for-docx' ); ?></span><?php echo ! empty( $s['enable_pdf'] ) ? '<span class="postora-pill postora-pill-ok">' . esc_html__( 'Enabled', 'postora-export-for-docx' ) . '</span>' : '<span class="postora-pill postora-pill-off">' . esc_html__( 'Disabled', 'postora-export-for-docx' ) . '</span>'; ?></li>
						<li><span class="k"><?php esc_html_e( 'Export success rate', 'postora-export-for-docx' ); ?></span><strong><?php echo esc_html( $rate ); ?>%</strong></li>
						<li><span class="k"><?php esc_html_e( 'Log retention', 'postora-export-for-docx' ); ?></span><strong><?php echo ( 0 === absint( $s['log_retention'] ) ) ? esc_html__( 'Keep forever', 'postora-export-for-docx' ) : esc_html( sprintf( /* translators: %d: number of days */ _n( '%d day', '%d days', absint( $s['log_retention'] ), 'postora-export-for-docx' ), absint( $s['log_retention'] ) ) ); ?></strong></li>
					</ul>
					<p class="postora-note"><strong><?php esc_html_e( 'PDF note:', 'postora-export-for-docx' ); ?></strong> <?php esc_html_e( 'PDF export opens a print-ready document. Choose “Save as PDF” in the browser print dialog; this avoids needing a large third-party PDF library.', 'postora-export-for-docx' ); ?></p>
				</div>
			</div>

			<div class="postora-card">
				<div class="postora-card-head"><div><h2><span class="dashicons dashicons-backup"></span><?php esc_html_e( 'Recent activity', 'postora-export-for-docx' ); ?></h2><p><?php esc_html_e( 'The latest export events on your site.', 'postora-export-for-docx' ); ?></p></div></div>
				<?php $this->render_log_table( $recent ); ?>
				<a class="postora-link-more" href="<?php echo esc_url( admin_url( 'admin.php?page=postora-export-logs' ) ); ?>"><?php esc_html_e( 'View all activity →', 'postora-export-for-docx' ); ?></a>
			</div>

			<?php $this->render_page_footer(); ?>
		</div>
		<?php
	}

	/** Compact LeadCatch promotion displayed inside the shared plugin header. */
	private function render_leadcatch_header_promo() {
		$s = $this->settings();
		if ( empty( $s['show_leadcatch_promo'] ) ) {
			return;
		}
		?>
		<div class="postora-header-promo">
			<div class="postora-header-promo-copy">
				<strong><?php esc_html_e( 'Recover more form leads with LeadCatch', 'postora-export-for-docx' ); ?></strong>
				<p><?php esc_html_e( 'Understand form abandonment and recover entered details when visitors have provided the required consent.', 'postora-export-for-docx' ); ?></p>
			</div>
			<a class="postora-btn postora-btn-light" href="https://wordpress.org/plugins/leadcatch-form-abandonment-tracker/" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-external"></span><?php esc_html_e( 'Try LeadCatch', 'postora-export-for-docx' ); ?></a>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------
	 * Settings
	 * ---------------------------------------------------------------- */

	public function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$s     = $this->settings();
		$types = get_post_types( array( 'show_ui' => true ), 'objects' );
		?>
		<div class="wrap postora-wrap">
			<?php $this->render_page_header( __( 'Postora Export Settings', 'postora-export-for-docx' ), __( 'Choose formats, button locations, content types and how long activity is kept.', 'postora-export-for-docx' ), 'dashicons-admin-generic', false ); ?>
			<?php settings_errors(); ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'postora_export_group' ); ?>
				<div class="postora-card">
					<div class="postora-setting">
						<div><h3><?php esc_html_e( 'Export formats', 'postora-export-for-docx' ); ?></h3><p class="desc"><?php esc_html_e( 'Turn each download type on or off.', 'postora-export-for-docx' ); ?></p></div>
						<div>
							<?php $this->render_switch( 'enable_docx', $s['enable_docx'], __( 'Enable DOCX export', 'postora-export-for-docx' ) ); ?>
							<?php $this->render_switch( 'enable_pdf', $s['enable_pdf'], __( 'Enable PDF print / Save as PDF', 'postora-export-for-docx' ) ); ?>
						</div>
					</div>
					<div class="postora-setting">
						<div><h3><?php esc_html_e( 'Export button locations', 'postora-export-for-docx' ); ?></h3><p class="desc"><?php esc_html_e( 'Where export links appear for editors.', 'postora-export-for-docx' ); ?></p></div>
						<div>
							<?php $this->render_switch( 'row_actions', $s['row_actions'], __( 'Show export links in post list', 'postora-export-for-docx' ) ); ?>
							<?php $this->render_switch( 'editor_box', $s['editor_box'], __( 'Show export panel in post editor', 'postora-export-for-docx' ) ); ?>
						</div>
					</div>
					<div class="postora-setting">
						<div><h3><?php esc_html_e( 'Supported content types', 'postora-export-for-docx' ); ?></h3><p class="desc"><?php esc_html_e( 'Choose which content types can be exported. Users still need permission to edit each item.', 'postora-export-for-docx' ); ?></p></div>
						<div class="postora-chips">
							<?php foreach ( $types as $type ) : ?>
								<label class="postora-chip"><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[post_types][]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, (array) $s['post_types'], true ) ); ?>><span><?php echo esc_html( $type->labels->name ); ?></span></label>
							<?php endforeach; ?>
						</div>
					</div>
					<div class="postora-setting">
						<div><h3><?php esc_html_e( 'PDF document options', 'postora-export-for-docx' ); ?></h3><p class="desc"><?php esc_html_e( 'Details included in the print-ready PDF view.', 'postora-export-for-docx' ); ?></p></div>
						<div>
							<?php $this->render_switch( 'include_featured_image', $s['include_featured_image'], __( 'Include featured image', 'postora-export-for-docx' ) ); ?>
							<?php $this->render_switch( 'include_metadata', $s['include_metadata'], __( 'Include site name, date and author', 'postora-export-for-docx' ) ); ?>
						</div>
					</div>
					<div class="postora-setting">
						<div><h3><?php esc_html_e( 'LeadCatch promotion', 'postora-export-for-docx' ); ?></h3><p class="desc"><?php esc_html_e( 'Show a compact LeadCatch promotion in the right side of the Postora page header.', 'postora-export-for-docx' ); ?></p></div>
						<div><?php $this->render_switch( 'show_leadcatch_promo', $s['show_leadcatch_promo'], __( 'Show LeadCatch promotion in the Postora header', 'postora-export-for-docx' ) ); ?></div>
					</div>
					<div class="postora-setting">
						<div><h3><?php esc_html_e( 'Activity log retention', 'postora-export-for-docx' ); ?></h3><p class="desc"><?php esc_html_e( 'Set 0 to keep logs until manually cleared. Maximum 3650 days.', 'postora-export-for-docx' ); ?></p></div>
						<div class="postora-number"><input type="number" min="0" max="3650" name="<?php echo esc_attr( self::OPTION ); ?>[log_retention]" value="<?php echo esc_attr( $s['log_retention'] ); ?>"><span><?php esc_html_e( 'days', 'postora-export-for-docx' ); ?></span></div>
					</div>
					<div class="postora-savebar"><?php submit_button( __( 'Save Settings', 'postora-export-for-docx' ), 'primary', 'submit', false ); ?></div>
				</div>
			</form>
			<?php $this->render_page_footer(); ?>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------
	 * Activity logs
	 * ---------------------------------------------------------------- */

	public function render_logs() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		global $wpdb;
		$table = $wpdb->prefix . self::LOG_TABLE_SUFFIX;
		$logs  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 200" );
		?>
		<div class="wrap postora-wrap">
			<?php $this->render_page_header( __( 'Postora Activity Logs', 'postora-export-for-docx' ), __( 'A record of every DOCX and PDF export on your site.', 'postora-export-for-docx' ), 'dashicons-list-view', false ); ?>
			<?php if ( isset( $_GET['cleared'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="postora-alert"><?php esc_html_e( 'All activity logs were cleared.', 'postora-export-for-docx' ); ?></div>
			<?php endif; ?>
			<div class="postora-card">
				<div class="postora-toolbar">
					<p><?php esc_html_e( 'Showing the latest 200 export events.', 'postora-export-for-docx' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Permanently delete all Postora activity logs?', 'postora-export-for-docx' ) ); ?>');">
						<?php wp_nonce_field( 'postora_clear_logs' ); ?>
						<input type="hidden" name="action" value="postora_clear_logs">
						<button type="submit" class="postora-btn postora-btn-danger"><span class="dashicons dashicons-trash"></span><?php esc_html_e( 'Clear All Logs', 'postora-export-for-docx' ); ?></button>
					</form>
				</div>
				<?php $this->render_log_table( $logs ); ?>
			</div>
			<?php $this->render_page_footer(); ?>
		</div>
		<?php
	}

	private function render_log_table( $logs ) {
		if ( empty( $logs ) ) {
			echo '<div class="postora-empty"><span class="dashicons dashicons-media-document"></span><p>' . esc_html__( 'No export activity recorded yet.', 'postora-export-for-docx' ) . '</p></div>';
			return;
		}
		?>
		<div class="postora-table-wrap"><table class="postora-table"><thead><tr><th><?php esc_html_e( 'Date / Time', 'postora-export-for-docx' ); ?></th><th><?php esc_html_e( 'User', 'postora-export-for-docx' ); ?></th><th><?php esc_html_e( 'Post', 'postora-export-for-docx' ); ?></th><th><?php esc_html_e( 'Format', 'postora-export-for-docx' ); ?></th><th><?php esc_html_e( 'Status', 'postora-export-for-docx' ); ?></th><th><?php esc_html_e( 'Details', 'postora-export-for-docx' ); ?></th></tr></thead><tbody>
		<?php foreach ( $logs as $log ) : $user = get_user_by( 'id', $log->user_id ); $edit = get_edit_post_link( $log->post_id ); $ok = ( 'success' === $log->status ); ?>
		<tr>
			<td><?php echo esc_html( get_date_from_gmt( $log->created_at, 'Y-m-d H:i:s' ) ); ?></td>
			<td><?php echo esc_html( $user ? $user->display_name : __( 'Deleted user', 'postora-export-for-docx' ) ); ?></td>
			<td><?php if ( $edit ) : ?><a href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( $log->post_title ? $log->post_title : __( '(Untitled)', 'postora-export-for-docx' ) ); ?></a><?php else : echo esc_html( $log->post_title ? $log->post_title : __( '(Deleted post)', 'postora-export-for-docx' ) ); endif; ?> <small>#<?php echo esc_html( $log->post_id ); ?></small></td>
			<td><span class="postora-pill postora-pill-fmt <?php echo esc_attr( sanitize_html_class( $log->format ) ); ?>"><?php echo esc_html( strtoupper( $log->format ) ); ?></span></td>
			<td><span class="postora-pill <?php echo $ok ? 'postora-pill-ok' : 'postora-pill-bad'; ?>"><?php echo esc_html( ucfirst( $log->status ) ); ?></span></td>
			<td><?php echo esc_html( $log->message ); ?></td>
		</tr>
		<?php endforeach; ?></tbody></table></div>
		<?php
	}


	public function clear_logs() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You are not allowed to clear logs.', 'postora-export-for-docx' ) ); }
		check_admin_referer( 'postora_clear_logs' );
		global $wpdb;
		$table = $wpdb->prefix . self::LOG_TABLE_SUFFIX;
		$wpdb->query( "TRUNCATE TABLE {$table}" );
		wp_safe_redirect( admin_url( 'admin.php?page=postora-export-logs&cleared=1' ) );
		exit;
	}
}

register_activation_hook( POSTORA_DOCX_PLUGIN_FILE, array( 'Postora_Export_For_DOCX', 'activate' ) );
register_deactivation_hook( POSTORA_DOCX_PLUGIN_FILE, array( 'Postora_Install_Reporter', 'on_deactivate' ) );
new Postora_Export_For_DOCX();
Postora_Install_Reporter::init();
