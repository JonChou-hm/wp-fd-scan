<?php

namespace Neuroon\Connector\Registry;

use Neuroon\Connector\Version;

defined( 'ABSPATH' ) || exit;

final class Registry {
	private const OPTION          = 'nrn_connector_registry';
	private const FRESH_TRANSIENT = 'nrn_connector_registry_fresh';
	private const NOT_CONNECTOR   = array( 'neuroon-agentic-commerce' );
	private const HEADER_MAX      = 8;

	private $manifests = array();

	public function register( array $manifest ): Manifest {
		$entry                           = new Manifest( $manifest );
		$this->manifests[ $entry->slug() ] = $entry;
		return $entry;
	}

	public function all(): array {
		ksort( $this->manifests );
		return $this->manifests;
	}

	public function active_slugs(): array {
		return array_keys( $this->all() );
	}

	public function installed_slugs(): array {
		$stored = get_option( self::OPTION, array() );
		$slugs  = is_array( $stored ) ? array_keys( $stored ) : array();
		sort( $slugs );
		return $slugs;
	}

	public function installed_info( string $slug ): ?array {
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) && isset( $stored[ $slug ] ) && is_array( $stored[ $slug ] ) ? $stored[ $slug ] : null;
	}

	public function installed_version( string $slug ): ?string {
		$info = $this->installed_info( $slug );
		return null !== $info && isset( $info['version'] ) ? (string) $info['version'] : null;
	}

	public function installed_active( string $slug ): bool {
		$info = $this->installed_info( $slug );
		return null !== $info && ! empty( $info['active'] );
	}

	public function search_manages_connection(): bool {
		return isset( $this->manifests['neuroon-search'] ) || $this->installed_active( 'neuroon-search' );
	}

	public function header_value(): string {
		$parts = array();
		foreach ( $this->all() as $manifest ) {
			$parts[] = $manifest->slug() . '@' . $manifest->version();
		}
		return implode( ',', array_slice( $parts, 0, self::HEADER_MAX ) );
	}

	public function declares( string $fact_type ): array {
		$slugs = array();
		foreach ( $this->all() as $manifest ) {
			if ( $manifest->satisfied_by( Version::CURRENT ) && in_array( $fact_type, $manifest->facts(), true ) ) {
				$slugs[] = $manifest->slug();
			}
		}
		return $slugs;
	}

	public function incompatible(): array {
		$slugs = array();
		foreach ( $this->all() as $manifest ) {
			if ( ! $manifest->satisfied_by( Version::CURRENT ) ) {
				$slugs[] = $manifest->slug();
			}
		}
		return $slugs;
	}

	public function refresh_installed(): void {
		$this->rebuild( array(), array() );
	}

	public function refresh_after_deactivation( $plugin_file ): void {
		$this->rebuild( array( (string) $plugin_file ), array() );
	}

	public function refresh_after_deletion( $plugin_file, $deleted = true ): void {
		$this->rebuild( array(), $deleted ? array( (string) $plugin_file ) : array() );
	}

	private function rebuild( array $inactive, array $gone ): void {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$installed = array();
		foreach ( get_plugins() as $file => $data ) {
			$slug = self::slug_of( (string) $file );
			if ( null === $slug || in_array( (string) $file, $gone, true ) ) {
				continue;
			}
			$installed[ $slug ] = array(
				'version' => isset( $data['Version'] ) ? (string) $data['Version'] : '',
				'file'    => (string) $file,
				'active'  => ! in_array( (string) $file, $inactive, true ) && is_plugin_active( $file ),
			);
		}
		ksort( $installed );
		update_option( self::OPTION, $installed, false );
		set_transient( self::FRESH_TRANSIENT, 1, 12 * HOUR_IN_SECONDS );
	}

	public function refresh_installed_if_stale(): void {
		if ( false === get_transient( self::FRESH_TRANSIENT ) ) {
			$this->refresh_installed();
		}
	}

	public function boot(): void {
		add_action( 'activated_plugin', array( $this, 'refresh_installed' ) );
		add_action( 'deactivated_plugin', array( $this, 'refresh_after_deactivation' ) );
		add_action( 'deleted_plugin', array( $this, 'refresh_after_deletion' ), 10, 2 );
		add_action( 'upgrader_process_complete', array( $this, 'refresh_installed' ) );
		add_action( 'admin_init', array( $this, 'refresh_installed_if_stale' ) );
	}

	public static function slug_of( string $plugin_file ): ?string {
		$folder = strtok( $plugin_file, '/' );
		if ( false === $folder || 1 !== preg_match( '/^neuroon-[a-z0-9-]+$/', $folder ) ) {
			return null;
		}
		return in_array( $folder, self::NOT_CONNECTOR, true ) ? null : $folder;
	}
}
