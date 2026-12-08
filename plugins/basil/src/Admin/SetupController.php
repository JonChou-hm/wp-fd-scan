<?php
/**
 * Guided page-cache setup screen.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Admin;

use BasilCache\Lifecycle\CacheDirectoryService;
use BasilCache\Lifecycle\DropinService;
use BasilCache\Lifecycle\PluginConflictDetector;
use BasilCache\Lifecycle\SetupService;
use BasilCache\Lifecycle\WpConfigService;
use BasilCache\PageCache\CacheEntryCodec;
use BasilCache\PageCache\CacheKey;
use BasilCache\PageCache\CacheStatisticsService;
use BasilCache\PageCache\CacheStorage;
use BasilCache\PageCache\CleanupController;
use BasilCache\PageCache\InvalidationService;
use BasilCache\Rules\Rule;
use BasilCache\Rules\RuleRepository;
use BasilCache\Rules\RuleValidator;
use BasilCache\Rules\WordPressReferenceValidator;
use RuntimeException;
use Throwable;
use WP_Filesystem_Base;
use WP_Filesystem_Direct;

/**
 * Renders setup state and performs only explicit, protected setup actions.
 */
final class SetupController {
	public const RESULT_ALL_LITE_ENABLED = 'all_lite_enabled';
	public const RESULT_ALL_LITE_FAILED  = 'all_lite_failed';

	private const MENU_SLUG          = 'basil';
	private const ACTION_ENABLE      = 'enable';
	private const ACTION_ENABLE_ALL  = 'enable_all_lite';
	private const ACTION_REPAIR      = 'repair_config';
	private const ACTION_PURGE_ALL   = 'purge_all';
	private const ACTION_PURGE_URL   = 'purge_url';
	private const CREDENTIALS_NEEDED = 'credentials_needed';

	/**
	 * Create the setup controller.
	 *
	 * @param PluginConflictDetector $conflicts Read-only plugin conflict classifier.
	 * @param SetupView              $view      Escaped server-rendered setup view.
	 */
	public function __construct(
		private readonly PluginConflictDetector $conflicts,
		private readonly SetupView $view
	) {
	}

	/**
	 * Register administration hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_notices', array( $this, 'render_broken_notice' ) );
	}

	/**
	 * Register Basil's restrained top-level screen.
	 */
	public function register_menu(): void {
		add_menu_page(
			__( 'Basil Cache', 'basil' ),
			__( 'Basil', 'basil' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render' ),
			'dashicons-performance',
			81
		);
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Basil Cache', 'basil' ),
			__( 'Dashboard', 'basil' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Render the one approved cross-screen notice for a broken Basil runtime.
	 */
	public function render_broken_notice(): void {
		if (
			! current_user_can( 'manage_options' )
			|| is_multisite()
			|| $this->is_basil_screen()
		) {
			return;
		}

		$filesystem = $this->direct_filesystem();
		$origin     = $this->site_origin();
		if ( null === $filesystem || null === $origin ) {
			return;
		}

		$state = $this->inspect( $filesystem, $origin['scheme'], $origin['host'] );
		if ( ! $this->runtime_is_broken( $state ) ) {
			return;
		}

		print '<div class="notice notice-error is-dismissible"><p>';
		print esc_html__( 'Basil page caching needs attention.', 'basil' );
		print ' <a href="' . esc_url( $this->screen_url() ) . '">';
		print esc_html__( 'Review the Basil dashboard.', 'basil' );
		print '</a></p></div>';
	}

	/**
	 * Render the read-only assessment and explicit setup form.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage Basil.', 'basil' ) );
		}

		print '<div class="wrap">';
		print '<h1>' . esc_html__( 'Basil Cache', 'basil' ) . '</h1>';

		$result = $this->maybe_process();
		if ( self::CREDENTIALS_NEEDED === $result ) {
			print '<p>' . esc_html__(
				'Complete the WordPress filesystem access form to continue setup.',
				'basil'
			) . '</p>';
			print '</div>';

			return;
		}

		if ( null !== $result ) {
			$this->view->render_result( $result );
		}

		$filesystem = $this->direct_filesystem();
		$origin     = $this->site_origin();
		if ( null === $filesystem || null === $origin ) {
			print '<div class="notice notice-error is-dismissible"><p>';
			print esc_html__( 'Basil could not inspect this installation safely.', 'basil' );
			print '</p></div>';
			print '</div>';

			return;
		}

		$state = $this->inspect( $filesystem, $origin['scheme'], $origin['host'] );
		$this->view->render_overview( $state );
		$this->view->render_state( $state );
		$this->view->render_config_repair_form( $state, $this->screen_url() );
		$this->view->render_quick_start_form(
			$state,
			$this->has_enabled_all_lite_rule(),
			$this->screen_url()
		);
		$this->view->render_enable_form( $state, $this->screen_url() );
		$this->view->render_purge_forms( $state, $this->screen_url() );

		print '</div>';
	}

	/**
	 * Process an explicit Basil action after capability and nonce checks.
	 */
	private function maybe_process(): ?string {
		if ( 'POST' !== $this->request_method() ) {
			return null;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return SetupService::RESULT_INSTALL_FAILED;
		}

		check_admin_referer( 'basil_cache_manage', 'basil_cache_nonce' );
		$posted_action = isset( $_POST['basil_cache_action'] )
			&& is_string( $_POST['basil_cache_action'] )
			? sanitize_key( wp_unslash( $_POST['basil_cache_action'] ) )
			: '';
		if ( self::ACTION_PURGE_URL === $posted_action ) {
			$url = isset( $_POST['basil_cache_url'] ) && is_string( $_POST['basil_cache_url'] )
				? sanitize_url( wp_unslash( $_POST['basil_cache_url'] ) )
				: '';

			return $this->purge_url( $url );
		}

		return match ( $posted_action ) {
			self::ACTION_ENABLE => $this->enable(),
			self::ACTION_ENABLE_ALL => $this->enable_all_lite(),
			self::ACTION_REPAIR => $this->repair_configuration(),
			self::ACTION_PURGE_ALL => $this->purge_all(),
			default => null,
		};
	}

	/**
	 * Verify the runtime and enable one idempotent all-site Lite rule.
	 */
	private function enable_all_lite(): string {
		$filesystem = $this->direct_filesystem();
		$origin     = $this->site_origin();
		$ready      = false;
		if ( null !== $filesystem && null !== $origin ) {
			$ready = $this->runtime_is_ready(
				$this->inspect( $filesystem, $origin['scheme'], $origin['host'] )
			);
		}

		if ( ! $ready ) {
			$setup_result = $this->enable();
			if ( SetupService::RESULT_ENABLED !== $setup_result ) {
				return $setup_result;
			}
		}

		try {
			$rules = $this->rule_repository();
			foreach ( $rules->all() as $rule ) {
				if ( ! $this->is_all_lite_rule( $rule ) ) {
					continue;
				}

				if ( ! $rule->enabled ) {
					$rules->set_enabled( $rule->id, true );
				}

				return self::RESULT_ALL_LITE_ENABLED;
			}

			$rules->create(
				array(
					'name'     => __( 'All eligible pages (Lite)', 'basil' ),
					'enabled'  => true,
					'priority' => 0,
					'action'   => Rule::ACTION_CACHE,
					'profile'  => 'lite',
					'match'    => array( 'type' => 'site' ),
					'unless'   => null,
				)
			);

			return self::RESULT_ALL_LITE_ENABLED;
		} catch ( Throwable ) {
			return self::RESULT_ALL_LITE_FAILED;
		}
	}

	/**
	 * Determine whether an enabled quick-start rule already exists.
	 */
	private function has_enabled_all_lite_rule(): bool {
		try {
			foreach ( $this->rule_repository()->all() as $rule ) {
				if ( $rule->enabled && $this->is_all_lite_rule( $rule ) ) {
					return true;
				}
			}
		} catch ( Throwable ) {
			return false;
		}

		return false;
	}

	/**
	 * Match the exact rule shape owned by the quick-start action.
	 *
	 * @param Rule $rule Canonical stored rule.
	 */
	private function is_all_lite_rule( Rule $rule ): bool {
		return Rule::ACTION_CACHE === $rule->action
			&& is_array( $rule->profile )
			&& 'lite' === ( $rule->profile['type'] ?? null )
			&& array( 'type' => 'site' ) === $rule->match_tree
			&& null === $rule->unless_tree;
	}

	/**
	 * Run the credentialed guided setup transaction.
	 */
	private function enable(): string {
		$origin = $this->site_origin();
		if ( null === $origin ) {
			return SetupService::RESULT_INVALID_ORIGIN;
		}

		$filesystem = $this->credentialed_filesystem();
		if ( null === $filesystem ) {
			return self::CREDENTIALS_NEEDED;
		}

		try {
			return $this->setup_service( $filesystem )->enable(
				$origin['scheme'],
				$origin['host'],
				is_multisite()
			);
		} catch ( Throwable ) {
			return SetupService::RESULT_INSTALL_FAILED;
		}
	}

	/**
	 * Remove stale Basil markers through the credentialed filesystem boundary.
	 */
	private function repair_configuration(): string {
		$filesystem = $this->credentialed_filesystem();
		if ( null === $filesystem ) {
			return self::CREDENTIALS_NEEDED;
		}

		try {
			return $this->config_service( $filesystem )->repair_markers();
		} catch ( Throwable ) {
			return WpConfigService::REPAIR_FAILED;
		}
	}

	/**
	 * Rotate the complete owned cache generation.
	 */
	private function purge_all(): string {
		$filesystem = $this->direct_filesystem();
		if ( null === $filesystem ) {
			return InvalidationService::RESULT_UNAVAILABLE;
		}

		return $this->invalidation_service( $filesystem )->purge_all()
			? InvalidationService::RESULT_PURGED
			: InvalidationService::RESULT_UNAVAILABLE;
	}

	/**
	 * Purge one already-sanitized absolute same-site URL.
	 *
	 * @param string $url Sanitized URL field.
	 */
	private function purge_url( string $url ): string {
		$filesystem = $this->direct_filesystem();
		if ( null === $filesystem ) {
			return InvalidationService::RESULT_UNAVAILABLE;
		}

		return $this->invalidation_service( $filesystem )->purge_url( $url );
	}

	/**
	 * Inspect all setup boundaries without mutating them.
	 *
	 * @param WP_Filesystem_Base $filesystem Read-only filesystem connection.
	 * @param string             $scheme     Canonical site scheme.
	 * @param string             $host       Canonical site host.
	 * @return array<string, mixed>
	 * @phpstan-return array{
	 *     config: string, dropin: string, cache_ready: bool,
	 *     statistics_available: bool, cache_entries: int, cache_bytes: int,
	 *     next_cleanup: int|null, conflicts: list<string>,
	 *     object_cache: bool, multisite: bool
	 * }
	 */
	private function inspect(
		WP_Filesystem_Base $filesystem,
		string $scheme,
		string $host
	): array {
		$plugins      = $this->installed_plugins();
		$active       = get_option( 'active_plugins', array() );
		$active       = is_array( $active )
			? array_values( array_filter( $active, 'is_string' ) )
			: array();
		$directories  = $this->cache_service( $filesystem );
		$statistics   = ( new CacheStatisticsService( $filesystem, $directories ) )->inspect();
		$next_cleanup = wp_next_scheduled( CleanupController::HOOK );

		return array(
			'config'               => $this->config_service( $filesystem )->status(),
			'dropin'               => $this->dropin_service( $filesystem )->status(
				$scheme,
				$host
			),
			'cache_ready'          => $directories->is_ready(),
			'statistics_available' => $statistics['available'],
			'cache_entries'        => $statistics['entries'],
			'cache_bytes'          => $statistics['bytes'],
			'next_cleanup'         => is_int( $next_cleanup ) ? $next_cleanup : null,
			'conflicts'            => $this->conflicts->detect( $active, $plugins ),
			'object_cache'         => $filesystem->is_file(
				$filesystem->wp_content_dir() . 'object-cache.php'
			),
			'multisite'            => is_multisite(),
		);
	}

	/**
	 * Determine whether an owned Basil footprint has become incomplete.
	 *
	 * @param array<string, mixed> $state Current inspected state.
	 * @phpstan-param array{
	 *     config: string, dropin: string, cache_ready: bool,
	 *     statistics_available: bool, cache_entries: int, cache_bytes: int,
	 *     next_cleanup: int|null, conflicts: list<string>,
	 *     object_cache: bool, multisite: bool
	 * } $state
	 */
	private function runtime_is_broken( array $state ): bool {
		$owned_footprint = in_array(
			$state['config'],
			array( WpConfigService::STATUS_OWNED, WpConfigService::STATUS_CORRUPT ),
			true
		)
			|| in_array(
				$state['dropin'],
				array( DropinService::STATUS_CURRENT, DropinService::STATUS_OUTDATED ),
				true
			);
		return $owned_footprint && ! $this->runtime_is_ready( $state );
	}

	/**
	 * Determine whether the owned page-cache runtime is ready for rules.
	 *
	 * @param array<string, mixed> $state Current inspected state.
	 */
	private function runtime_is_ready( array $state ): bool {
		return in_array(
			$state['config'],
			array( WpConfigService::STATUS_TRUE, WpConfigService::STATUS_OWNED ),
			true
		)
			&& DropinService::STATUS_CURRENT === $state['dropin']
			&& true === $state['cache_ready'];
	}

	/**
	 * Avoid duplicating the cross-screen warning on Basil's own dashboard.
	 */
	private function is_basil_screen(): bool {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		return null !== $screen && 'toplevel_page_' . self::MENU_SLUG === $screen->id;
	}

	/**
	 * Connect through the WordPress credential flow for a mutating request.
	 */
	private function credentialed_filesystem(): ?WP_Filesystem_Base {
		if ( ! $this->load_filesystem_api() ) {
			return null;
		}

		$url          = $this->screen_url();
		$extra_fields = array( 'basil_cache_action', 'basil_cache_nonce' );
		$credentials  = request_filesystem_credentials(
			$url,
			'',
			false,
			'',
			$extra_fields
		);
		if ( false === $credentials ) {
			return null;
		}

		$filesystem_args = is_array( $credentials ) ? $credentials : false;
		if ( ! WP_Filesystem( $filesystem_args ) ) {
			request_filesystem_credentials(
				$url,
				'',
				true,
				'',
				$extra_fields
			);

			return null;
		}

		global $wp_filesystem;

		return $wp_filesystem instanceof WP_Filesystem_Base ? $wp_filesystem : null;
	}

	/**
	 * Create a local read-only filesystem connection for environment assessment.
	 */
	private function direct_filesystem(): ?WP_Filesystem_Base {
		if ( ! $this->load_direct_filesystem() ) {
			return null;
		}

		return new WP_Filesystem_Direct( null );
	}

	/**
	 * Load the WordPress Filesystem API using non-fatal includes.
	 */
	private function load_filesystem_api(): bool {
		if (
			function_exists( 'request_filesystem_credentials' )
			&& function_exists( 'WP_Filesystem' )
		) {
			return true;
		}

		$file = ABSPATH . 'wp-admin/includes/file.php';
		if ( ! is_readable( $file ) ) {
			return false;
		}

		$loaded = include_once $file;

		return false !== $loaded
			&& function_exists( 'request_filesystem_credentials' )
			&& function_exists( 'WP_Filesystem' );
	}

	/**
	 * Load WordPress's direct filesystem implementation for read-only inspection.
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

	/**
	 * Read installed plugin metadata for conflict classification.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function installed_plugins(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			$file = ABSPATH . 'wp-admin/includes/plugin.php';
			if ( ! is_readable( $file ) || false === include_once $file ) {
				return array();
			}
		}

		$plugins = get_plugins();

		return is_array( $plugins ) ? $plugins : array();
	}

	/**
	 * Resolve a canonical origin from the configured WordPress home URL.
	 *
	 * @return array{scheme: string, host: string}|null
	 */
	private function site_origin(): ?array {
		$url = $this->configured_home();
		if ( null === $url ) {
			return null;
		}

		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		$host   = wp_parse_url( $url, PHP_URL_HOST );
		$port   = wp_parse_url( $url, PHP_URL_PORT );
		if ( ! is_string( $scheme ) || ! is_string( $host ) || '' === $host ) {
			return null;
		}

		if ( str_contains( $host, ':' ) && ! str_starts_with( $host, '[' ) ) {
			$host = '[' . $host . ']';
		}

		if ( is_int( $port ) ) {
			$host .= ':' . $port;
		}

		return array(
			'scheme' => strtolower( $scheme ),
			'host'   => strtolower( $host ),
		);
	}

	/**
	 * Return the Basil administration URL.
	 */
	private function screen_url(): string {
		return admin_url( 'admin.php?page=' . self::MENU_SLUG );
	}

	/**
	 * Read and normalize only the request method field.
	 */
	private function request_method(): string {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || ! is_string( $_SERVER['REQUEST_METHOD'] ) ) {
			return '';
		}

		return strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );
	}

	/**
	 * Compose the transaction coordinator with one filesystem connection.
	 *
	 * @param WP_Filesystem_Base $filesystem Credentialed filesystem connection.
	 * @throws RuntimeException When the local cache filesystem cannot be loaded.
	 */
	private function setup_service( WP_Filesystem_Base $filesystem ): SetupService {
		return new SetupService(
			$this->cache_service( $filesystem ),
			$this->config_service( $filesystem ),
			$this->dropin_service( $filesystem ),
			new CacheKey()
		);
	}

	/**
	 * Compose the invalidation boundary for a protected administration action.
	 *
	 * @param WP_Filesystem_Base $filesystem Local filesystem connection.
	 */
	private function invalidation_service(
		WP_Filesystem_Base $filesystem
	): InvalidationService {
		$directories = $this->cache_service( $filesystem );

		return new InvalidationService(
			$directories,
			new CacheStorage(
				$filesystem,
				new CacheEntryCodec(),
				$directories->active_path()
			),
			new CacheKey(),
			$this->configured_home() ?? ''
		);
	}

	/**
	 * Read the exact configured single-site home URL without request-scheme rewriting.
	 */
	private function configured_home(): ?string {
		$home = get_option( 'home' );

		return is_string( $home ) ? $home : null;
	}

	/**
	 * Compose the owned cache-directory boundary.
	 *
	 * @param WP_Filesystem_Base $filesystem Filesystem connection.
	 * @throws RuntimeException When the local cache filesystem cannot be loaded.
	 */
	private function cache_service( WP_Filesystem_Base $filesystem ): CacheDirectoryService {
		// Cache paths are local even when configuration is installed through FTP.
		$local = $filesystem instanceof WP_Filesystem_Direct
			? $filesystem
			: $this->direct_filesystem();
		if ( null === $local ) {
			throw new RuntimeException( 'local_filesystem_unavailable' );
		}

		return new CacheDirectoryService( $local, CacheDirectoryService::uploads_directory() );
	}

	/**
	 * Compose the wp-config.php boundary.
	 *
	 * @param WP_Filesystem_Base $filesystem Filesystem connection.
	 */
	private function config_service( WP_Filesystem_Base $filesystem ): WpConfigService {
		return new WpConfigService( $filesystem, (string) $filesystem->abspath() );
	}

	/**
	 * Compose the advanced-cache.php boundary.
	 *
	 * @param WP_Filesystem_Base $filesystem Filesystem connection.
	 * @throws RuntimeException When the plugin installation path is unavailable.
	 */
	private function dropin_service( WP_Filesystem_Base $filesystem ): DropinService {
		if ( ! defined( 'BASIL_CACHE_DIR' ) ) {
			throw new RuntimeException( 'plugin_path_unavailable' );
		}

		return new DropinService(
			$filesystem,
			new CacheKey(),
			rtrim( (string) $filesystem->find_folder( BASIL_CACHE_DIR ), '/' ),
			rtrim( (string) $filesystem->wp_content_dir(), '/' ),
			dirname( $this->cache_service( $filesystem )->active_path() )
		);
	}

	/**
	 * Compose the canonical cache-rule persistence boundary.
	 */
	private function rule_repository(): RuleRepository {
		return new RuleRepository(
			new RuleValidator( new WordPressReferenceValidator() )
		);
	}
}
