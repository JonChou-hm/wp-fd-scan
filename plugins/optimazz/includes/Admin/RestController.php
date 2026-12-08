<?php
/**
 * REST API: read/write settings and trigger cache actions.
 *
 * @package Optimazz
 */

namespace Optimazz\Admin;

use Optimazz\Core\ModuleLoader;
use Optimazz\Core\Recommendations;
use Optimazz\Core\Settings;
use Optimazz\Core\SettingsActions;
use Optimazz\Modules\Cache\Dropin;
use Optimazz\Modules\Cache\Manager;
use Optimazz\Modules\Cache\Preloader;
use Optimazz\Modules\Database\Autoload;
use Optimazz\Modules\Database\Cleaner;
use Optimazz\Modules\Media\Converter;
use Optimazz\Modules\Media\Gd;
use Optimazz\Modules\Media\Optimizer;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

class RestController {

	const NAMESPACE = 'optimazz/v1';

	/**
	 * @var Settings
	 */
	private $settings;

	/**
	 * @var ModuleLoader
	 */
	private $loader;

	public function __construct( Settings $settings, ModuleLoader $loader ) {
		$this->settings = $settings;
		$this->loader   = $loader;
	}

	/**
	 * @return void
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * @return void
	 */
	public function routes() {
		register_rest_route(
			self::NAMESPACE,
			'/system',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'system_report' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/recommendations',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'recommendations' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/optimize',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'optimize' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/settings/reset',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'reset_settings' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/settings/revert',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'revert_settings' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/cache/purge',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'purge_cache' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/cache/preload',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'preload_cache' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/cache/stats',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'cache_stats' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/cache/health',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'cache_health' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/cache/takeover',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'cache_takeover' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/cache/deactivate-conflict',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'cache_deactivate_conflict' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/media/stats',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'media_stats' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/media/convert',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'media_convert' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/media/optimize',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'media_optimize' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/media/job',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'job_status' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'job_clear' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/database/counts',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'database_counts' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/database/optimize',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'database_optimize' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/database/autoload',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'autoload_report' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'autoload_disable' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'names' => array(
							'type'     => 'array',
							'items'    => array( 'type' => 'string' ),
							'required' => true,
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/database/autoload/restore',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'autoload_restore' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
	}

	/**
	 * Capability check. The REST cookie-auth layer additionally enforces the
	 * wp_rest nonce for cookie-authenticated requests, so CSRF is covered there.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * @return WP_REST_Response
	 */
	public function get_settings() {
		return new WP_REST_Response( $this->settings->all(), 200 );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function update_settings( WP_REST_Request $request ) {
		$incoming = $request->get_json_params();
		if ( ! is_array( $incoming ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Invalid payload.', 'optimazz' ) ), 400 );
		}

		$result = SettingsActions::save( $this->settings, $incoming );
		return new WP_REST_Response(
			array(
				'message'   => 'saved',
				'settings'  => $result['settings'],
				'purged'    => $result['purged'],
				'hasBackup' => $this->settings->has_backup(),
			),
			200
		);
	}

	/**
	 * Reset all settings to defaults and re-sync the cache.
	 *
	 * @return WP_REST_Response
	 */
	public function reset_settings() {
		$defaults = SettingsActions::reset( $this->settings );
		return new WP_REST_Response(
			array(
				'message'   => 'reset',
				'settings'  => $defaults,
				'hasBackup' => $this->settings->has_backup(),
			),
			200
		);
	}

	/**
	 * Undo the last settings change (Safe Mode toggle, a save, or a reset).
	 * Restores the single-level backup; the pre-revert state becomes the new
	 * backup so revert can itself be undone.
	 *
	 * @return WP_REST_Response
	 */
	public function revert_settings() {
		$restored = SettingsActions::revert( $this->settings );
		if ( null === $restored ) {
			return new WP_REST_Response(
				array(
					'message'   => 'nothing',
					'hasBackup' => false,
				),
				200
			);
		}
		return new WP_REST_Response(
			array(
				'message'   => 'reverted',
				'settings'  => $restored,
				'hasBackup' => $this->settings->has_backup(),
			),
			200
		);
	}

	/**
	 * @return WP_REST_Response
	 */
	public function purge_cache() {
		if ( is_multisite() && ! \Optimazz\Core\Network::cache_enabled() ) {
			return new WP_REST_Response( array( 'message' => __( 'Page caching is not available on multisite networks.', 'optimazz' ) ), 400 );
		}
		Manager::storage()->purge_all();
		return new WP_REST_Response( array( 'message' => 'purged' ), 200 );
	}

	/**
	 * Warm one batch of pages so the dashboard can show live progress. When no
	 * offset is sent (e.g. the admin-bar action) it falls back to a single run.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function preload_cache( WP_REST_Request $request ) {
		// Legacy / admin-bar call with no offset — warm everything in one go.
		if ( null === $request->get_param( 'offset' ) ) {
			$warmed = Preloader::run();
			return new WP_REST_Response(
				array(
					'message' => 'preloaded',
					'warmed'  => $warmed,
					'done'    => true,
					'stats'   => Manager::storage()->stats(),
				),
				200
			);
		}

		$offset = max( 0, (int) $request->get_param( 'offset' ) );
		// Up to 4 pages per request, but warm_batch() stops starting new pages
		// after ~5s. A request that runs too long is killed by PHP / the proxy and
		// the browser gets a truncated, non-JSON body ("The response is not a
		// valid JSON response"), so slow sites still do about one page per call
		// while fast sites move several.
		$result = Preloader::warm_batch( $offset, 4 );
		$result['next_offset'] = $offset + $result['processed'];
		$result['stats']       = Manager::storage()->stats();
		$this->job_save( 'preload', $result['next_offset'], (int) $result['total'], empty( $result['done'] ) );
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Cache health: is caching actually able to (and does it) serve pages? A
	 * page cache that never installs its drop-in silently adds request overhead
	 * instead of speeding the site up — this makes that visible.
	 *
	 * @return WP_REST_Response
	 */
	public function cache_health() {
		return new WP_REST_Response( $this->health_payload(), 200 );
	}

	/**
	 * Local "what to fix next" recommendations, derived from the current
	 * settings, server capabilities and cache state. No external service.
	 *
	 * @return WP_REST_Response
	 */
	public function recommendations() {
		nocache_headers();
		return new WP_REST_Response(
			array( 'items' => Recommendations::generate( $this->settings->all() ) ),
			200
		);
	}

	/**
	 * "Optimize in one click": apply every recommended fix in one save, so
	 * "Undo last change" reverts all of it, then check the site still loads
	 * its styles (the guard turns Safe Mode on if it does not).
	 *
	 * @return WP_REST_Response
	 */
	public function optimize() {
		$plan = Recommendations::optimize_all( $this->settings->all() );
		if ( ! $plan['applied'] ) {
			return new WP_REST_Response(
				array(
					'message'   => 'nothing',
					'applied'   => array(),
					'settings'  => $this->settings->all(),
					'hasBackup' => $this->settings->has_backup(),
				),
				200
			);
		}
		$result = SettingsActions::save( $this->settings, $plan['settings'] );
		\Optimazz\Core\Guard::schedule( 60 );
		return new WP_REST_Response(
			array(
				'message'   => 'optimized',
				'applied'   => $plan['applied'],
				'settings'  => $result['settings'],
				'purged'    => $result['purged'],
				'hasBackup' => $this->settings->has_backup(),
			),
			200
		);
	}

	/**
	 * Server requirements / environment report for the Tools screen, so users
	 * can see at a glance whether image optimization (GD/Imagick, WebP, AVIF),
	 * memory and cron are actually available on their host.
	 *
	 * @return WP_REST_Response
	 */
	public function system_report() {
		global $wp_version;

		// Never let a page/object cache or proxy serve a stale environment report
		// — it must always reflect the PHP process handling this exact request.
		nocache_headers();

		// Detect each engine by extension AND by a function/class it defines, so
		// an unusually named build (or one loaded via a non-standard mechanism)
		// is still recognised instead of showing a false "Not enabled".
		$has_gd      = extension_loaded( 'gd' ) || function_exists( 'gd_info' ) || function_exists( 'imagecreatetruecolor' );
		$has_imagick = extension_loaded( 'imagick' ) || class_exists( '\Imagick' );
		// WebP via GD needs the imagewebp() function; report the specific reason.
		$gd_webp     = $has_gd && function_exists( 'imagewebp' );

		$mem_bytes = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		$exec      = (int) ini_get( 'max_execution_time' );
		$cron_off  = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;

		$checks = array(
			array(
				'label'  => __( 'PHP version', 'optimazz' ),
				'value'  => PHP_VERSION,
				'status' => version_compare( PHP_VERSION, '7.4', '>=' ) ? 'ok' : 'error',
				'note'   => version_compare( PHP_VERSION, '7.4', '>=' ) ? '' : __( 'Optimazz requires PHP 7.4 or newer.', 'optimazz' ),
			),
			array(
				'label'  => __( 'WordPress version', 'optimazz' ),
				'value'  => isset( $wp_version ) ? $wp_version : '',
				'status' => 'ok',
				'note'   => '',
			),
			array(
				'label'  => __( 'GD (image library)', 'optimazz' ),
				'value'  => $has_gd ? __( 'Enabled', 'optimazz' ) : __( 'Not installed (optional)', 'optimazz' ),
				// Neutral "optional" state when the other engine already covers images.
				'status' => $has_gd ? 'ok' : ( $has_imagick ? 'info' : 'error' ),
				'note'   => $has_gd
					? ( $gd_webp ? '' : __( 'GD is enabled but without WebP support — ask your host to enable WebP in GD.', 'optimazz' ) )
					: __( 'The PHP GD extension is not enabled. GD is the most common engine for image compression and WebP. Ask your host to enable the "php-gd" extension.', 'optimazz' ),
			),
			array(
				'label'  => __( 'ImageMagick (Imagick)', 'optimazz' ),
				'value'  => $has_imagick ? __( 'Enabled', 'optimazz' ) : ( $has_gd ? __( 'Not installed (optional)', 'optimazz' ) : __( 'Not enabled', 'optimazz' ) ),
				// Neutral "optional" state when GD is already handling images; only an
				// error when neither engine is present.
				'status' => $has_imagick ? 'ok' : ( $has_gd ? 'info' : 'error' ),
				'note'   => $has_imagick
					? ''
					: ( $has_gd
						? __( 'Optional — GD is already handling images. Imagick can add AVIF and higher-quality output if your host enables the "php-imagick" extension.', 'optimazz' )
						: __( 'The PHP Imagick extension is not enabled either. With neither GD nor Imagick, image compression and WebP/AVIF cannot run. Ask your host to enable "php-gd" or "php-imagick".', 'optimazz' ) ),
			),
			array(
				'label'  => __( 'WebP support', 'optimazz' ),
				'value'  => Converter::can_webp() ? __( 'Available', 'optimazz' ) : __( 'Not available', 'optimazz' ),
				'status' => Converter::can_webp() ? 'ok' : 'warn',
				'note'   => Converter::can_webp() ? '' : __( 'This server cannot generate WebP images. Update GD/Imagick or ask your host to enable WebP.', 'optimazz' ),
			),
			array(
				'label'  => __( 'AVIF support', 'optimazz' ),
				'value'  => Converter::can_avif() ? __( 'Available', 'optimazz' ) : __( 'Not available', 'optimazz' ),
				'status' => Converter::can_avif() ? 'ok' : 'warn',
				'note'   => Converter::can_avif() ? '' : __( 'This server cannot generate AVIF images (needs PHP 8.1+ GD with AVIF, or ImageMagick with the AVIF delegate). WebP still works.', 'optimazz' ),
			),
			array(
				'label'  => __( 'PHP memory limit', 'optimazz' ),
				'value'  => (string) ini_get( 'memory_limit' ),
				'status' => ( $mem_bytes < 0 || $mem_bytes >= 268435456 ) ? 'ok' : ( $mem_bytes >= 134217728 ? 'warn' : 'error' ),
				'note'   => ( $mem_bytes > 0 && $mem_bytes < 268435456 ) ? __( 'Image optimization works best with 256 MB or more. On lower limits Optimazz processes fewer images per request to stay safe.', 'optimazz' ) : '',
			),
			array(
				'label'  => __( 'Max execution time', 'optimazz' ),
				'value'  => 0 === $exec ? __( 'Unlimited', 'optimazz' ) : $exec . 's',
				'status' => ( 0 === $exec || $exec >= 30 ) ? 'ok' : 'warn',
				'note'   => ( $exec > 0 && $exec < 30 ) ? __( 'Under 30 seconds can interrupt bulk AVIF conversion of large images.', 'optimazz' ) : '',
			),
			array(
				'label'  => __( 'WP-Cron', 'optimazz' ),
				'value'  => $cron_off ? __( 'Disabled', 'optimazz' ) : __( 'Enabled', 'optimazz' ),
				'status' => $cron_off ? 'warn' : 'ok',
				'note'   => $cron_off ? __( 'WP-Cron is disabled, so scheduled cache preloading relies on a real system cron job being configured.', 'optimazz' ) : '',
			),
		);

		// Diagnostic row whenever an image engine is missing — shows exactly which
		// PHP binary and php.ini are handling this request. This is the answer to
		// the common "but I already enabled GD/Imagick in cPanel!" case: the panel
		// almost always toggled the extension for a DIFFERENT PHP version or a
		// different handler than the one actually serving the site.
		if ( ! $has_gd || ! $has_imagick ) {
			$ini      = php_ini_loaded_file();
			$sapi     = PHP_SAPI;
			// Name the missing engine(s) so the note is specific.
			$missing  = ! $has_gd && ! $has_imagick
				? __( 'GD and Imagick are', 'optimazz' )
				: ( ! $has_gd ? __( 'GD is', 'optimazz' ) : __( 'Imagick is', 'optimazz' ) );
			$checks[] = array(
				'label'  => __( 'PHP that runs this site', 'optimazz' ),
				'value'  => 'PHP ' . PHP_VERSION . ' (' . $sapi . ')',
				'status' => ( ! $has_gd && ! $has_imagick ) ? 'error' : 'warn',
				'note'   => $ini
					? sprintf(
						/* translators: 1: which engine is missing, 2: php.ini path, 3: PHP version */
						__( 'This is the exact PHP handling your site — it loads its settings from %2$s. If you already enabled an image library in your hosting panel but %1$s still shown as not enabled, you almost certainly enabled it for a different PHP version or handler. It must be enabled for THIS PHP (%3$s). After enabling, restart PHP (or PHP-FPM) and click Re-check.', 'optimazz' ),
						$missing,
						$ini,
						PHP_VERSION
					)
					: sprintf(
						/* translators: 1: which engine is missing, 2: PHP version */
						__( 'This is the exact PHP handling your site. If you already enabled an image library in your hosting panel but %1$s still shown as not enabled, you enabled it for a different PHP version. It must be enabled for THIS PHP (%2$s). After enabling, restart PHP and click Re-check.', 'optimazz' ),
						$missing,
						PHP_VERSION
					),
			);
		}

		return new WP_REST_Response( array( 'checks' => $checks ), 200 );
	}

	/**
	 * Make Optimazz the caching drop-in: overwrite a conflicting
	 * advanced-cache.php and enable WP_CACHE, then re-report health. Called from
	 * the admin "Take over caching" button after an explicit confirmation.
	 *
	 * @return WP_REST_Response
	 */
	public function cache_takeover( WP_REST_Request $request ) {
		if ( ! \Optimazz\Core\Settings::server_features_allowed() ) {
			return new WP_REST_Response( array( 'message' => __( 'Page caching is not available on multisite networks.', 'optimazz' ) ), 400 );
		}
		// Make sure the page-cache module is on, then force our drop-in in.
		$cache = $this->settings->all();
		if ( empty( $cache['cache']['enabled'] ) ) {
			$cache['cache']['enabled'] = true;
			$this->settings->save( $cache );
			Manager::sync( $this->settings->for_module( 'cache' ) );
		}
		$took = Dropin::take_over();

		$payload = $this->health_payload();
		$payload['took_over'] = (bool) $took;
		return new WP_REST_Response( $payload, 200 );
	}

	/**
	 * Deactivate a still-active conflicting cache plugin (chosen from our known
	 * list only — never an arbitrary plugin), then re-assert our drop-in so it
	 * can't be reclaimed, and re-report health.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function cache_deactivate_conflict( WP_REST_Request $request ) {
		if ( ! \Optimazz\Core\Settings::server_features_allowed() ) {
			return new WP_REST_Response( array( 'message' => __( 'Page caching is not available on multisite networks.', 'optimazz' ) ), 400 );
		}
		$plugin  = (string) $request->get_param( 'plugin' );
		if ( '' === $plugin || '' === Dropin::known_cache_plugin_name( $plugin ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Not an allowed plugin.', 'optimazz' ) ), 400 );
		}
		if ( ! function_exists( 'deactivate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		deactivate_plugins( $plugin );
		Dropin::take_over(); // reclaim the drop-in the other plugin may have left.
		return new WP_REST_Response( $this->health_payload(), 200 );
	}

	/**
	 * Shared cache-health snapshot (status flags + a live HIT/MISS check).
	 *
	 * @return array<string,mixed>
	 */
	private function health_payload() {
		$cache  = $this->settings->for_module( 'cache' );
		$health = Dropin::health();
		$health['enabled'] = ! empty( $cache['enabled'] );
		$stored            = Manager::storage()->stats();
		$health['warmed']  = (int) ( isset( $stored['pages'] ) ? $stored['pages'] : $stored['files'] );
		// Only run the live loopback check when caching is switched on — no
		// point reporting HIT/MISS for a feature that is off.
		$health['live'] = ! empty( $cache['enabled'] ) ? Dropin::live_check() : 'off';
		return $health;
	}

	/**
	 * @return WP_REST_Response
	 */
	public function cache_stats() {
		$stats = Manager::storage()->stats();
		$cache = $this->settings->for_module( 'cache' );

		// Optimized CSS footprint (generated CSS lives under uploads/, not cache/).
		$uploads   = wp_upload_dir( null, false );
		$css_dir   = ( isset( $uploads['basedir'] ) ? trailingslashit( $uploads['basedir'] ) : trailingslashit( WP_CONTENT_DIR . '/uploads' ) ) . 'optimazz/css/';
		$css_files = 0;
		$css_bytes = 0;
		if ( is_dir( $css_dir ) ) {
			foreach ( (array) glob( $css_dir . '*.css' ) as $file ) {
				++$css_files;
				$css_bytes += (int) filesize( $file );
			}
		}

		$next = \Optimazz\Modules\Cache\Preloader::next_due();
		$last = get_option( 'optimazz_last_preload', array() );

		$stats['css_files']      = $css_files;
		$stats['css_bytes']      = $css_bytes;
		$stats['lifespan_hours'] = isset( $cache['lifespan_hours'] ) ? (int) $cache['lifespan_hours'] : 0;
		$stats['preload']        = ! empty( $cache['preload'] );
		$stats['preload_interval'] = isset( $cache['preload_interval'] ) ? (string) $cache['preload_interval'] : 'twicedaily';
		// human_time_diff() is always positive, so an OVERDUE run used to read as
		// "in 3 hours". Report the direction explicitly.
		$stats['next_preload']         = $next ? human_time_diff( time(), $next ) : '';
		$stats['next_preload_overdue'] = $next && $next <= time();
		$stats['last_preload']         = ( is_array( $last ) && ! empty( $last['time'] ) )
			? array(
				'ago'     => human_time_diff( (int) $last['time'], time() ),
				'warmed'  => isset( $last['warmed'] ) ? (int) $last['warmed'] : 0,
				'blocked' => ! empty( $last['blocked'] ),
			)
			: null;
		$stats['wp_cron_disabled'] = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;

		return new WP_REST_Response( $stats, 200 );
	}

	/**
	 * @return WP_REST_Response
	 */
	public function media_stats() {
		return new WP_REST_Response(
			array_merge(
				Converter::stats(),
				Optimizer::savings(),
				array(
					'can_process' => Gd::has_engine(),
					'can_webp'    => Converter::can_webp(),
					'can_avif'    => Converter::can_avif(),
				)
			),
			200
		);
	}

	/**
	 * Bulk-compress/resize a batch of existing images.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	/**
	 * Batch result returned when the server has no image engine, so the job
	 * stops immediately with a clear, actionable message instead of "processing"
	 * every attachment only to skip them all.
	 *
	 * @return array
	 */
	private static function no_engine_result() {
		return array(
			'processed'   => 0,
			'total'       => 0,
			'done'        => true,
			'unsupported' => true,
			'message'     => __( 'Image processing is unavailable: this server has no GD or ImageMagick extension. Ask your host to enable "php-gd" (or "php-imagick"), then try again. See Tools → Server Requirements.', 'optimazz' ),
		);
	}

	public function media_optimize( WP_REST_Request $request ) {
		if ( ! Gd::has_engine() ) {
			return new WP_REST_Response( self::no_engine_result(), 200 );
		}
		$media  = $this->settings->for_module( 'media' );
		$offset = max( 0, (int) $request->get_param( 'offset' ) );

		$result = Optimizer::bulk(
			Gd::batch_size(),
			$offset,
			array(
				'quality'    => isset( $media['quality'] ) ? (int) $media['quality'] : 82,
				'max_width'  => isset( $media['max_width'] ) ? (int) $media['max_width'] : 2560,
				'strip'      => true,
				'backup'     => ! empty( $media['backup_originals'] ),
				'png_to_jpg' => ! empty( $media['png_to_jpg'] ),
			)
		);
		$result['next_offset'] = $offset + $result['processed'];
		$this->job_save( 'compress', $result['next_offset'], (int) $result['total'], empty( $result['done'] ) );
		return new WP_REST_Response( $result, 200 );
	}

	/* --------------------------------------------------------------------- *
	 *  Resumable bulk-job state (survives a page reload)
	 * --------------------------------------------------------------------- */

	const JOB_KEY = 'optimazz_bulk_job';

	/**
	 * Persist bulk-job progress so a reloaded admin can reconnect and resume.
	 *
	 * @param string $type    'compress' | 'convert'.
	 * @param int    $offset  Next offset to process.
	 * @param int    $total   Total images.
	 * @param bool   $running Whether more batches remain.
	 * @return void
	 */
	private function job_save( $type, $offset, $total, $running ) {
		if ( $running ) {
			set_transient(
				self::JOB_KEY,
				array(
					'type'    => (string) $type,
					'offset'  => (int) $offset,
					'total'   => (int) $total,
					'running' => true,
					'updated' => time(),
				),
				HOUR_IN_SECONDS
			);
		} else {
			delete_transient( self::JOB_KEY );
		}
	}

	/**
	 * Current bulk-job status (for reconnecting after a reload).
	 *
	 * @return WP_REST_Response
	 */
	public function job_status() {
		$job = get_transient( self::JOB_KEY );
		if ( ! is_array( $job ) || empty( $job['running'] ) ) {
			return new WP_REST_Response( array( 'running' => false ), 200 );
		}
		// Abandoned (browser closed for real, not reloaded) — no batch in 5 min.
		if ( time() - (int) ( isset( $job['updated'] ) ? $job['updated'] : 0 ) > 300 ) {
			delete_transient( self::JOB_KEY );
			return new WP_REST_Response( array( 'running' => false ), 200 );
		}
		return new WP_REST_Response( $job, 200 );
	}

	/**
	 * Clear the bulk-job state (called when the user stops a job).
	 *
	 * @return WP_REST_Response
	 */
	public function job_clear() {
		delete_transient( self::JOB_KEY );
		return new WP_REST_Response( array( 'cleared' => true ), 200 );
	}

	/**
	 * Bulk-convert a batch of images to WebP/AVIF.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function media_convert( WP_REST_Request $request ) {
		if ( ! Gd::has_engine() ) {
			return new WP_REST_Response( self::no_engine_result(), 200 );
		}
		$media   = $this->settings->for_module( 'media' );
		$offset  = max( 0, (int) $request->get_param( 'offset' ) );
		// Batch size scales to the host's memory limit (one attachment per
		// request on small 128 MB hosts) so a large image can never exhaust
		// memory mid-batch and return a non-JSON fatal.
		$limit   = Gd::batch_size();
		$quality = isset( $media['quality'] ) ? (int) $media['quality'] : 82;
		$avif    = ! empty( $media['avif'] );

		// AVIF encoding is far heavier (memory + CPU) than WebP, so keep each
		// request small when it is enabled to avoid tripping the execution-time
		// or memory limit on a batch of large images.
		if ( $avif && $limit > 2 ) {
			$limit = 2;
		}

		$result = Converter::bulk( $limit, $offset, $quality, $avif );
		$result['next_offset'] = $offset + $result['processed'];
		$this->job_save( 'convert', $result['next_offset'], (int) $result['total'], empty( $result['done'] ) );
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * @return WP_REST_Response
	 */
	public function database_counts() {
		return new WP_REST_Response( Cleaner::counts(), 200 );
	}

	/**
	 * Autoloaded options audit.
	 *
	 * @return WP_REST_Response
	 */
	public function autoload_report() {
		nocache_headers();
		return new WP_REST_Response( Autoload::report(), 200 );
	}

	/**
	 * Stop autoloading the chosen options.
	 *
	 * @param WP_REST_Request $request Request with 'names'.
	 * @return WP_REST_Response
	 */
	public function autoload_disable( WP_REST_Request $request ) {
		$names = array_map( 'sanitize_text_field', (array) $request->get_param( 'names' ) );
		$done  = Autoload::disable( $names );
		return new WP_REST_Response(
			array(
				'changed' => $done,
				'report'  => Autoload::report(),
			),
			200
		);
	}

	/**
	 * Autoload again everything Optimazz switched off.
	 *
	 * @return WP_REST_Response
	 */
	public function autoload_restore() {
		$count = Autoload::restore();
		return new WP_REST_Response(
			array(
				'restored' => $count,
				'report'   => Autoload::report(),
			),
			200
		);
	}

	/**
	 * Run cleanup for the requested items (falls back to saved settings),
	 * optionally optimize tables, and return updated counts.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function database_optimize( WP_REST_Request $request ) {
		$db   = $this->settings->for_module( 'database' );
		$body = $request->get_json_params();
		$opts = array();

		foreach ( Cleaner::keys() as $key ) {
			$opts[ $key ] = is_array( $body ) && isset( $body[ $key ] )
				? (bool) $body[ $key ]
				: ! empty( $db[ $key ] );
		}

		$removed = Cleaner::clean( $opts );

		$optimize = ( is_array( $body ) && isset( $body['optimize_tables'] ) )
			? (bool) $body['optimize_tables']
			: ! empty( $db['optimize_tables'] );
		$tables   = $optimize ? Cleaner::optimize_tables() : 0;

		return new WP_REST_Response(
			array(
				'message' => 'optimized',
				'removed' => $removed,
				'tables'  => $tables,
				'counts'  => Cleaner::counts(),
			),
			200
		);
	}
}
