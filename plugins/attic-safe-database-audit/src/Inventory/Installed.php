<?php
namespace Attic\Inventory;

defined( 'ABSPATH' ) || exit;

/**
 * Ground truth about what is physically on disk. A deactivated plugin is NOT
 * a deleted plugin: anything on disk here means its data must never be
 * flagged orphaned.
 */
final class Installed {

	private ?array $plugin_dirs = null;
	private ?array $mu_dirs     = null;
	private ?array $theme_dirs  = null;

	private function __construct() {}

	public static function instance(): self {
		static $self = null;
		return $self ??= new self();
	}

	/** @return string[] Directory names of every plugin file on disk, active or not. */
	public function plugin_dirs(): array {
		if ( null === $this->plugin_dirs ) {
			$this->plugin_dirs = [];
			foreach ( array_keys( get_plugins() ) as $file ) {
				$this->plugin_dirs[] = $this->dir_of( $file );
			}
			foreach ( array_keys( get_mu_plugins() ) as $file ) {
				$this->plugin_dirs[] = $this->dir_of( $file );
			}
			$this->plugin_dirs = array_values( array_unique( $this->plugin_dirs ) );
		}
		return $this->plugin_dirs;
	}

	/** @return string[] Active (single + network) plugin directories. */
	public function active_plugin_dirs(): array {
		$dirs = [];
		foreach ( (array) get_option( 'active_plugins', [] ) as $file ) {
			$dirs[] = $this->dir_of( $file );
		}
		foreach ( array_keys( (array) get_site_option( 'active_sitewide_plugins', [] ) ) as $file ) {
			$dirs[] = $this->dir_of( $file );
		}
		return array_values( array_unique( $dirs ) );
	}

	/** @return string[] Active theme and parent theme directory names. */
	public function theme_dirs(): array {
		if ( null === $this->theme_dirs ) {
			$this->theme_dirs = [];
			$theme            = wp_get_theme();
			$this->theme_dirs[] = $theme->get_stylesheet();
			$parent           = $theme->parent();
			if ( $parent ) {
				$this->theme_dirs[] = $parent->get_stylesheet();
			}
		}
		return $this->theme_dirs;
	}

	public function has_plugin_dir( string $slug ): bool {
		return in_array( $slug, $this->plugin_dirs(), true );
	}

	private function dir_of( string $plugin_file ): string {
		$pos = strpos( $plugin_file, '/' );
		return false === $pos ? '' : substr( $plugin_file, 0, $pos );
	}
}
