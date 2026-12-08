<?php
/**
 * Admin screens: menu, assets, Settings API, rendering.
 *
 * @package WPNewsSync\Receiver
 */

namespace WPNewsSync\Receiver;

defined( 'ABSPATH' ) || exit;

/**
 * The Receiver's admin screens (SPEC §45): Settings, Category Mapping, Logs, Tools.
 *
 * Requires the capability in Plugin::CAPABILITY (manage_options) on every screen and action. Assets load only on
 * these screens and on the post editor of imported posts. Settings are saved through the Settings API; every other
 * change goes through nonce-protected admin-post handlers (see Admin_Actions).
 */
final class Admin {

	public const SETTINGS_GROUP = 'knsrcv_settings';

	public const PAGE_SETTINGS = 'knsrcv';
	public const PAGE_MAPPING  = 'knsrcv-mapping';
	public const PAGE_LOGS     = 'knsrcv-logs';
	public const PAGE_TOOLS    = 'knsrcv-tools';

	/**
	 * Registers hooks. Nothing happens outside wp-admin.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_init', array( self::class, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );

		Admin_Actions::register();
		Meta_Box::register();
	}

	/**
	 * Adds the menu.
	 *
	 * @return void
	 */
	public static function menu(): void {
		$cap = Plugin::CAPABILITY;

		add_menu_page( __( 'Kloos Newsroom Sync Receiver', 'kloos-newsroom-sync-receiver' ), __( 'Newsroom Receiver', 'kloos-newsroom-sync-receiver' ), $cap, self::PAGE_SETTINGS, array( self::class, 'page_settings' ), 'dashicons-download', 59 );

		$pages = array(
			self::PAGE_SETTINGS => array( __( 'Settings', 'kloos-newsroom-sync-receiver' ), 'page_settings' ),
			self::PAGE_MAPPING  => array( __( 'Category Mapping', 'kloos-newsroom-sync-receiver' ), 'page_mapping' ),
			self::PAGE_LOGS     => array( __( 'Logs', 'kloos-newsroom-sync-receiver' ), 'page_logs' ),
			self::PAGE_TOOLS    => array( __( 'Tools', 'kloos-newsroom-sync-receiver' ), 'page_tools' ),
		);

		foreach ( $pages as $slug => $page ) {
			add_submenu_page( self::PAGE_SETTINGS, $page[0] . ' - ' . __( 'Kloos Newsroom Sync Receiver', 'kloos-newsroom-sync-receiver' ), $page[0], $cap, $slug, array( self::class, $page[1] ) );
		}
	}

	/**
	 * URL of a screen.
	 *
	 * @param string               $page Page slug.
	 * @param array<string, mixed> $args Extra query arguments.
	 * @return string
	 */
	public static function url( string $page, array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Enqueues CSS and JS on this plugin's screens and on the editor screen of imported posts.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public static function assets( string $hook_suffix ): void {
		$on_ours   = false !== strpos( $hook_suffix, 'knsrcv' );
		$on_editor = in_array( $hook_suffix, array( 'post.php' ), true ) && Meta_Box::is_editing_imported_post();

		if ( ! $on_ours && ! $on_editor ) {
			return;
		}

		wp_enqueue_style( 'knsrcv-admin', KNSRCV_URL . 'admin/css/admin.css', array(), KNSRCV_VERSION );
		wp_enqueue_script( 'knsrcv-admin', KNSRCV_URL . 'admin/js/admin.js', array(), KNSRCV_VERSION, true );
	}

	/**
	 * Registers the settings with the Settings API.
	 *
	 * @return void
	 */
	public static function register_settings(): void {
		register_setting(
			self::SETTINGS_GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize_form' ),
				'default'           => Settings::defaults(),
			)
		);
	}

	/**
	 * Stops the request unless the user holds the capability.
	 *
	 * @return void
	 */
	public static function authorize(): void {
		if ( ! current_user_can( Plugin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Kloos Newsroom Sync Receiver.', 'kloos-newsroom-sync-receiver' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Includes a view with variables, inside the page wrapper, after the flash messages and status notices.
	 *
	 * @param string               $view View name (file in admin/views).
	 * @param array<string, mixed> $vars Variables.
	 * @return void
	 */
	public static function render( string $view, array $vars = array() ): void {
		self::authorize();

		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Explicit, controlled variables for a template.
		extract( $vars, EXTR_SKIP );

		echo '<div class="wrap wns-wrap">';
		Flash::render();
		self::status_notices();
		require KNSRCV_DIR . 'admin/views/' . $view . '.php';
		echo '</div>';
	}

	/**
	 * Standing warnings shown on every Receiver screen (they reflect the current state, so they are not dismissible).
	 *
	 * @return void
	 */
	public static function status_notices(): void {
		$notices = array();

		if ( ! Credentials::is_configured() || '' === (string) Settings::get( 'central_site_id' ) ) {
			$notices[] = array( 'warning', __( 'This receiver is not configured yet: it rejects every request until it has an API key and a Central Site ID.', 'kloos-newsroom-sync-receiver' ) );
		}

		if ( Settings::get( 'test_mode' ) ) {
			$notices[] = array( 'info', __( 'Test mode is on: new articles are created as drafts, whatever the import status says.', 'kloos-newsroom-sync-receiver' ) );
		}

		if ( Seo::is_ambiguous() ) {
			$notices[] = array( 'warning', __( 'Both Rank Math and Yoast SEO are active. Only one is written to (see the SEO settings); choose it explicitly to remove this warning.', 'kloos-newsroom-sync-receiver' ) );
		}

		$url = (string) Settings::get( 'central_site_url' );
		if ( 0 === strpos( $url, 'http://' ) ) {
			$notices[] = array( 'warning', __( 'The central site URL uses plain HTTP. Use HTTPS in production.', 'kloos-newsroom-sync-receiver' ) );
		}

		if ( '' === $url ) {
			$notices[] = array( 'info', __( 'Featured images are skipped until the Central site URL is set: images are only downloaded from that site.', 'kloos-newsroom-sync-receiver' ) );
		}

		foreach ( $notices as $notice ) {
			printf( '<div class="notice notice-%1$s inline"><p>%2$s</p></div>', esc_attr( $notice[0] ), esc_html( $notice[1] ) );
		}
	}

	/**
	 * Settings.
	 *
	 * @return void
	 */
	public static function page_settings(): void {
		self::render(
			'settings',
			array(
				'settings' => Settings::all(),
				'new_key'  => Admin_Actions::pull_new_key(),
				'has_key'  => Credentials::is_configured(),
				'masked'   => Credentials::masked(),
				'urls'     => array(
					'health' => rest_url( Rest::REST_NAMESPACE . '/health' ),
					'import' => rest_url( Rest::REST_NAMESPACE . '/import' ),
				),
				'seo'      => array(
					'rank_math' => Seo::is_active( 'rank_math' ),
					'yoast'     => Seo::is_active( 'yoast' ),
				),
			)
		);
	}

	/**
	 * Category mapping (SPEC §47).
	 *
	 * @return void
	 */
	public static function page_mapping(): void {
		self::authorize();

		$map  = (array) Settings::get( 'category_map' );
		$rows = Categories::seen();

		foreach ( array_keys( $map ) as $slug ) {
			if ( ! isset( $rows[ $slug ] ) ) {
				$rows[ $slug ] = $slug;
			}
		}

		ksort( $rows );

		self::render(
			'mapping',
			array(
				'rows' => $rows,
				'map'  => $map,
			)
		);
	}

	/**
	 * Logs with filters (SPEC §112).
	 *
	 * @return void
	 */
	public static function page_logs(): void {
		self::authorize();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters, no state change.
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;

		$text = static function ( string $key ): string {
			return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		};

		$filters = array(
			'source_site'     => $text( 'source' ),
			'status'          => $text( 'status' ),
			'operation'       => $text( 'operation' ),
			'level'           => $text( 'level' ),
			'central_post_id' => absint( $text( 'post_id' ) ),
			'request_id'      => $text( 'request_id' ),
			'date_from'       => $text( 'date_from' ),
			'date_to'         => $text( 'date_to' ),
		);
		// phpcs:enable

		self::render(
			'logs',
			array(
				'filters' => $filters,
				'result'  => Logger::query( $filters, $paged, 50 ),
				'paged'   => $paged,
			)
		);
	}

	/**
	 * Tools.
	 *
	 * @return void
	 */
	public static function page_tools(): void {
		self::render(
			'tools',
			array(
				'health' => array(
					'key'       => Credentials::is_configured(),
					'site_id'   => '' !== (string) Settings::get( 'central_site_id' ),
					'site_url'  => (string) Settings::get( 'central_site_url' ),
					'test_mode' => (bool) Settings::get( 'test_mode' ),
					'rest_url'  => rest_url( Rest::REST_NAMESPACE . '/health' ),
				),
				'seo'    => array(
					'rank_math' => Seo::is_active( 'rank_math' ),
					'yoast'     => Seo::is_active( 'yoast' ),
					'selected'  => Seo::select_provider(),
				),
			)
		);
	}

	/**
	 * A GMT datetime in the site's timezone.
	 *
	 * @param string|null $gmt GMT datetime.
	 * @return string
	 */
	public static function local_time( ?string $gmt ): string {
		return empty( $gmt ) ? '' : get_date_from_gmt( $gmt, 'Y-m-d H:i' );
	}
}
