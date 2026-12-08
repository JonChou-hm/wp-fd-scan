<?php
/**
 * Transactional guided page-cache setup.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Lifecycle;

use BasilCache\PageCache\CacheEntryException;
use BasilCache\PageCache\CacheKey;

/**
 * Coordinates cache storage, WP_CACHE, and drop-in ownership boundaries.
 */
final class SetupService {

	public const RESULT_ENABLED            = 'enabled';
	public const RESULT_MULTISITE          = 'multisite';
	public const RESULT_INVALID_ORIGIN     = 'invalid_origin';
	public const RESULT_CACHE_UNAVAILABLE  = 'cache_unavailable';
	public const RESULT_CONFIG_FALSE       = 'config_false';
	public const RESULT_CONFIG_DYNAMIC     = 'config_dynamic';
	public const RESULT_CONFIG_CORRUPT     = 'config_corrupt';
	public const RESULT_CONFIG_UNAVAILABLE = 'config_unavailable';
	public const RESULT_DROPIN_FOREIGN     = 'dropin_foreign';
	public const RESULT_DROPIN_ERROR       = 'dropin_error';
	public const RESULT_INSTALL_FAILED     = 'install_failed';

	/**
	 * Create the guided setup coordinator.
	 *
	 * @param CacheDirectoryService $cache  Owned cache directories.
	 * @param WpConfigService       $config Owned WP_CACHE block.
	 * @param DropinService         $dropin Owned advanced-cache file.
	 * @param CacheKey              $keys   Site-origin validator.
	 */
	public function __construct(
		private readonly CacheDirectoryService $cache,
		private readonly WpConfigService $config,
		private readonly DropinService $dropin,
		private readonly CacheKey $keys
	) {
	}

	/**
	 * Enable page caching after a complete read-only preflight.
	 *
	 * @param string $scheme    Canonical site scheme.
	 * @param string $host      Canonical site host with optional port.
	 * @param bool   $multisite Whether WordPress is running multisite.
	 */
	public function enable( string $scheme, string $host, bool $multisite ): string {
		if ( $multisite ) {
			return self::RESULT_MULTISITE;
		}

		try {
			$this->keys->build( $scheme, $host, '/' );
		} catch ( CacheEntryException ) {
			return self::RESULT_INVALID_ORIGIN;
		}

		$config_status  = $this->config->status();
		$config_failure = $this->config_failure( $config_status );
		if ( null !== $config_failure ) {
			return $config_failure;
		}

		$dropin_status = $this->dropin->status( $scheme, $host );
		if ( DropinService::STATUS_FOREIGN === $dropin_status ) {
			return self::RESULT_DROPIN_FOREIGN;
		}

		if ( DropinService::STATUS_ERROR === $dropin_status ) {
			return self::RESULT_DROPIN_ERROR;
		}

		$cache_was_owned = $this->cache->owns_root();
		if ( ! $this->cache->prepare() ) {
			return self::RESULT_CACHE_UNAVAILABLE;
		}

		$config_result = $this->config->ensure_enabled();
		if ( WpConfigService::ENABLE_FAILED === $config_result ) {
			$this->rollback( false, ! $cache_was_owned, false );

			return self::RESULT_INSTALL_FAILED;
		}

		$config_added = WpConfigService::ENABLE_ADDED === $config_result;
		if ( ! $this->dropin->install( $scheme, $host ) ) {
			$this->rollback( $config_added, ! $cache_was_owned, false );

			return self::RESULT_INSTALL_FAILED;
		}

		$dropin_added = DropinService::STATUS_MISSING === $dropin_status;
		if (
			! $this->cache->is_ready()
			|| ! in_array(
				$this->config->status(),
				array( WpConfigService::STATUS_TRUE, WpConfigService::STATUS_OWNED ),
				true
			)
			|| DropinService::STATUS_CURRENT !== $this->dropin->status( $scheme, $host )
		) {
			$this->rollback( $config_added, ! $cache_was_owned, $dropin_added );

			return self::RESULT_INSTALL_FAILED;
		}

		return self::RESULT_ENABLED;
	}

	/**
	 * Remove only Basil-owned runtime artifacts and configuration.
	 */
	public function disable(): bool {
		$dropin_removed = $this->dropin->remove();
		$config_removed = $this->config->remove_owned();
		$cache_removed  = $this->cache->remove_all();

		return $dropin_removed && $config_removed && $cache_removed;
	}

	/**
	 * Map unsafe configuration states to actionable setup result codes.
	 *
	 * @param string $status Parsed configuration state.
	 */
	private function config_failure( string $status ): ?string {
		return match ( $status ) {
			WpConfigService::STATUS_FALSE => self::RESULT_CONFIG_FALSE,
			WpConfigService::STATUS_DYNAMIC => self::RESULT_CONFIG_DYNAMIC,
			WpConfigService::STATUS_CORRUPT => self::RESULT_CONFIG_CORRUPT,
			WpConfigService::STATUS_UNAVAILABLE => self::RESULT_CONFIG_UNAVAILABLE,
			WpConfigService::STATUS_MISSING,
			WpConfigService::STATUS_TRUE,
			WpConfigService::STATUS_OWNED => null,
			default => self::RESULT_CONFIG_UNAVAILABLE,
		};
	}

	/**
	 * Reverse only artifacts created during the current failed operation.
	 *
	 * @param bool $config_added Whether the marked config block was added now.
	 * @param bool $cache_added  Whether the cache root was prepared now.
	 * @param bool $dropin_added Whether the drop-in was installed now.
	 */
	private function rollback( bool $config_added, bool $cache_added, bool $dropin_added ): void {
		if ( $dropin_added ) {
			$this->dropin->remove();
		}

		if ( $config_added ) {
			$this->config->remove_owned();
		}

		if ( $cache_added ) {
			$this->cache->remove_all();
		}
	}
}
