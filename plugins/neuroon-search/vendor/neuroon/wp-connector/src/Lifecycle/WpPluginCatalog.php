<?php

namespace Neuroon\Connector\Lifecycle;

use Neuroon\Connector\Registry\Registry;

defined( 'ABSPATH' ) || exit;

final class WpPluginCatalog implements PluginCatalog {
	public function installed(): array {
		return $this->slugs( false );
	}

	public function active(): array {
		return $this->slugs( true );
	}

	private function slugs( bool $only_active ): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		wp_clean_plugins_cache( false );
		$slugs = array();
		foreach ( array_keys( get_plugins() ) as $file ) {
			$slug = Registry::slug_of( (string) $file );
			if ( null === $slug || ( $only_active && ! is_plugin_active( $file ) ) ) {
				continue;
			}
			$slugs[ $slug ] = $slug;
		}
		return array_values( $slugs );
	}
}
