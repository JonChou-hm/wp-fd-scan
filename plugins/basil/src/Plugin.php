<?php
/**
 * Plugin composition root.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache;

use BasilCache\Admin\AdminLinks;
use BasilCache\Admin\NoticeController;
use BasilCache\Admin\RuleController;
use BasilCache\Admin\RuleView;
use BasilCache\Admin\SetupController;
use BasilCache\Admin\SetupView;
use BasilCache\Lifecycle\CacheDirectoryService;
use BasilCache\Lifecycle\DropinService;
use BasilCache\Lifecycle\LifecycleService;
use BasilCache\Lifecycle\PluginConflictDetector;
use BasilCache\Lifecycle\SetupService;
use BasilCache\Lifecycle\WpConfigService;
use BasilCache\PageCache\CacheEntryCodec;
use BasilCache\PageCache\CacheKey;
use BasilCache\PageCache\CacheStorage;
use BasilCache\PageCache\CleanupController;
use BasilCache\PageCache\CleanupService;
use BasilCache\PageCache\InvalidationController;
use BasilCache\PageCache\InvalidationService;
use BasilCache\PageCache\PageCacheController;
use BasilCache\PageCache\RequestEligibility;
use BasilCache\PageCache\ResponseEligibility;
use BasilCache\PageCache\WordPressContextEligibility;
use BasilCache\Rules\RuleRepository;
use BasilCache\Rules\RuleResolver;
use BasilCache\Rules\RuleValidator;
use BasilCache\Rules\WordPressMatchContextFactory;
use BasilCache\Rules\WordPressReferenceValidator;
use Throwable;
use WP_Filesystem_Direct;

/**
 * Coordinates registration of Basil's WordPress-facing features.
 */
final class Plugin {

	/**
	 * Miss-path controller retained for the request lifetime.
	 *
	 * @var PageCacheController|null
	 */
	private ?PageCacheController $page_cache = null;

	/**
	 * Invalidation controller retained for the request lifetime.
	 *
	 * @var InvalidationController|null
	 */
	private ?InvalidationController $invalidation = null;

	/**
	 * Cleanup controller retained for the request lifetime.
	 *
	 * @var CleanupController|null
	 */
	private ?CleanupController $cleanup = null;

	/**
	 * Administration controller retained for the request lifetime.
	 *
	 * @var SetupController|null
	 */
	private ?SetupController $setup = null;

	/**
	 * Rule administration controller retained for the request lifetime.
	 *
	 * @var RuleController|null
	 */
	private ?RuleController $rule_admin = null;

	/**
	 * Plugin-row and toolbar links retained for registered callbacks.
	 *
	 * @var AdminLinks|null
	 */
	private ?AdminLinks $admin_links = null;

	/**
	 * Persistent administration notice controller retained for callbacks.
	 *
	 * @var NoticeController|null
	 */
	private ?NoticeController $notice_admin = null;

	/**
	 * Register plugin services and hooks.
	 */
	public function register(): void {
		if (
			! defined( 'ABSPATH' )
			|| ! defined( 'WP_CONTENT_DIR' )
			|| ! function_exists( 'add_action' )
			|| ! function_exists( 'is_multisite' )
		) {
			return;
		}

		$this->register_admin();
		if ( null !== $this->page_cache || is_multisite() ) {
			return;
		}

		try {
			if ( ! $this->load_direct_filesystem() ) {
				return;
			}

			$home = get_option( 'home' );
			if ( ! is_string( $home ) ) {
				return;
			}

			$filesystem        = new WP_Filesystem_Direct( null );
			$rule_validator    = new RuleValidator( new WordPressReferenceValidator() );
			$rule_repository   = new RuleRepository( $rule_validator );
			$cache_directories = new CacheDirectoryService(
				$filesystem,
				CacheDirectoryService::uploads_directory()
			);
			$cache_codec       = new CacheEntryCodec();
			$cache_storage     = new CacheStorage(
				$filesystem,
				$cache_codec,
				$cache_directories->active_path()
			);

			$this->page_cache = new PageCacheController(
				new RequestEligibility(),
				new WordPressContextEligibility(),
				new WordPressMatchContextFactory(),
				$rule_repository,
				new RuleResolver(),
				new CacheKey(),
				$cache_storage,
				new ResponseEligibility()
			);
			$this->page_cache->register();

			$this->invalidation = new InvalidationController(
				new InvalidationService(
					$cache_directories,
					$cache_storage,
					new CacheKey(),
					$home
				)
			);
			$this->invalidation->register();

			$this->cleanup = new CleanupController(
				new CleanupService(
					$filesystem,
					$cache_directories,
					$cache_codec
				)
			);
			$this->cleanup->register();
		} catch ( Throwable ) {
			$this->page_cache   = null;
			$this->invalidation = null;
			$this->cleanup      = null;
		}
	}

	/**
	 * Initialize schema and recurring maintenance without enabling page caching.
	 *
	 * @param bool $network_wide Whether WordPress requested network activation.
	 */
	public function activate( bool $network_wide = false ): void {
		$lifecycle = $this->lifecycle_service();
		if ( null === $lifecycle ) {
			return;
		}

		$lifecycle->activate( $network_wide || is_multisite() );
	}

	/**
	 * Remove runtime state while preserving configured rules.
	 */
	public function deactivate(): void {
		$this->lifecycle_service()?->deactivate();
	}

	/**
	 * Remove every exact Basil-owned runtime and persistence boundary.
	 */
	public function uninstall(): void {
		$this->lifecycle_service()?->uninstall();
		NoticeController::remove_all();
	}

	/**
	 * Register the setup screen only during WordPress administration requests.
	 */
	private function register_admin(): void {
		if ( ! function_exists( 'is_admin' ) ) {
			return;
		}

		if ( null === $this->admin_links ) {
			try {
				$this->admin_links = new AdminLinks();
				$this->admin_links->register();
			} catch ( Throwable ) {
				$this->admin_links = null;
			}
		}

		if ( ! is_admin() ) {
			return;
		}

		if ( null === $this->notice_admin ) {
			try {
				$this->notice_admin = new NoticeController();
				$this->notice_admin->register();
			} catch ( Throwable ) {
				$this->notice_admin = null;
			}
		}

		if ( null === $this->setup ) {
			try {
				$this->setup = new SetupController(
					new PluginConflictDetector(),
					new SetupView( $this->notice_admin )
				);
				$this->setup->register();
			} catch ( Throwable ) {
				$this->setup = null;
			}
		}

		if ( null === $this->rule_admin ) {
			try {
				$this->rule_admin = new RuleController(
					new RuleRepository(
						new RuleValidator( new WordPressReferenceValidator() )
					),
					new RuleView()
				);
				$this->rule_admin->register();
			} catch ( Throwable ) {
				$this->rule_admin = null;
			}
		}
	}

	/**
	 * Build a lifecycle coordinator only when WordPress paths are available.
	 */
	private function lifecycle_service(): ?LifecycleService {
		if (
			! defined( 'ABSPATH' )
			|| ! defined( 'WP_CONTENT_DIR' )
			|| ! defined( 'BASIL_CACHE_DIR' )
			|| ! function_exists( 'is_multisite' )
			|| ! $this->load_direct_filesystem()
		) {
			return null;
		}

		try {
			$filesystem  = new WP_Filesystem_Direct( null );
			$directories = new CacheDirectoryService(
				$filesystem,
				CacheDirectoryService::uploads_directory()
			);
			$keys        = new CacheKey();

			return new LifecycleService(
				new RuleRepository(
					new RuleValidator( new WordPressReferenceValidator() )
				),
				new CleanupController(
					new CleanupService(
						$filesystem,
						$directories,
						new CacheEntryCodec()
					)
				),
				new SetupService(
					$directories,
					new WpConfigService( $filesystem, (string) $filesystem->abspath() ),
					new DropinService(
						$filesystem,
						$keys,
						BASIL_CACHE_DIR,
						rtrim( (string) $filesystem->wp_content_dir(), '/' ),
						dirname( $directories->active_path() )
					),
					$keys
				)
			);
		} catch ( Throwable ) {
			return null;
		}
	}

	/**
	 * Load WordPress's direct filesystem implementation on cache misses only.
	 */
	private function load_direct_filesystem(): bool {
		if ( class_exists( WP_Filesystem_Direct::class, false ) ) {
			return true;
		}

		$base_file   = ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		$direct_file = ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		if ( ! is_readable( $base_file ) || ! is_readable( $direct_file ) ) {
			return false;
		}

		$base_loaded   = include_once $base_file;
		$direct_loaded = include_once $direct_file;

		return false !== $base_loaded
			&& false !== $direct_loaded
			&& class_exists( WP_Filesystem_Direct::class, false );
	}
}
