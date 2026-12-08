<?php
/**
 * Uninstall routine for P-I-R-@-T™ Tools – AI Discovery Toolkit.
 *
 * Data is preserved by default. Complete cleanup runs only after an
 * administrator explicitly enables the delete-on-uninstall setting.
 */
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Read a verified local uninstall file.
 *
 * @return string|false
 */
function aist_uninstall_read_file( string $path ) {
	$path = trim( $path );
	if ( '' === $path || ! is_file( $path ) || is_link( $path ) || ! is_readable( $path ) ) {
		return false;
	}
	try {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Self-contained uninstall boundary.
		return file_get_contents( $path );
	} catch ( Throwable ) {
		return false;
	}
}


/**
 * Read a verified local directory.
 *
 * @return array<int,string>|false
 */
function aist_uninstall_scan_directory( string $directory ) {
	$directory = trim( $directory );
	if ( '' === $directory || ! is_dir( $directory ) || is_link( $directory ) || ! is_readable( $directory ) ) {
		return false;
	}
	try {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_scandir -- Directory is marker-verified before recursive use.
		return scandir( $directory );
	} catch ( Throwable ) {
		return false;
	}
}

/** Remove one already emptied and verified directory. */
function aist_uninstall_remove_empty_directory( string $directory ): bool {
	$directory = trim( $directory );
	if ( '' === $directory || ! is_dir( $directory ) || is_link( $directory ) || ! wp_is_writable( dirname( $directory ) ) ) {
		return false;
	}
	$items = aist_uninstall_scan_directory( $directory );
	if ( ! is_array( $items ) || array_diff( $items, array( '.', '..' ) ) ) {
		return false;
	}
	try {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Marker-verified empty plugin directory.
		return (bool) rmdir( $directory );
	} catch ( Throwable ) {
		return false;
	}
}


/**
 * Normalize a filesystem path for strict comparisons.
 */
function aist_uninstall_normalize_path( string $path ): string {
	$path = wp_normalize_path( trim( $path ) );
	if ( '' === $path ) {
		return '';
	}

	$real = realpath( $path );
	if ( is_string( $real ) ) {
		$path = wp_normalize_path( $real );
	}

	if ( '/' === $path || preg_match( '#^[A-Za-z]:/$#', $path ) ) {
		return $path;
	}

	return untrailingslashit( $path );
}

/**
 * Return true when a candidate is the same as, or a parent of, a protected root.
  * @param array<mixed> $protected_roots
*/
function aist_uninstall_is_dangerous_root( string $candidate, array $protected_roots ): bool {
	$candidate = aist_uninstall_normalize_path( $candidate );
	if ( '' === $candidate || '/' === $candidate || preg_match( '#^[A-Za-z]:/$#', $candidate ) ) {
		return true;
	}

	$without_drive = preg_replace( '#^[A-Za-z]:#', '', $candidate );
	$segments      = array_values( array_filter( explode( '/', is_string( $without_drive ) ? $without_drive : $candidate ) ) );
	if ( count( $segments ) < 2 ) {
		return true;
	}

	foreach ( $protected_roots as $protected ) {
		$protected = aist_uninstall_normalize_path( (string) $protected );
		if ( '' === $protected ) {
			continue;
		}
		if ( $candidate === $protected || str_starts_with( $protected . '/', $candidate . '/' ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Verify that the directory contains an ownership marker created for this site.
 */
function aist_uninstall_storage_marker_valid( string $directory ): bool {
	$marker = trailingslashit( $directory ) . '.aist-storage-marker.json';
	if ( ! is_file( $marker ) || is_link( $marker ) || ! is_readable( $marker ) ) {
		return false;
	}

	$size = filesize( $marker );
	$stat = lstat( $marker );
	if ( ! is_int( $size ) || $size < 1 || $size > 4096 || ! is_array( $stat ) || 1 !== ( $stat['nlink'] ?? 0 ) ) {
		return false;
	}

	$raw     = aist_uninstall_read_file( $marker );
	$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;
	$site    = hash( 'sha256', (string) home_url( '/' ) );

	return is_array( $decoded )
		&& 'ai-seo-toolkit' === ( $decoded['plugin'] ?? '' )
		&& is_string( $decoded['site_hash'] ?? null )
		&& hash_equals( $site, (string) $decoded['site_hash'] );
}

/**
 * Delete a file without relying on the wp_delete_file() return value, which
 * was not available on every WordPress version supported by this plugin.
 */
function aist_uninstall_delete_file( string $path ): bool {
	if ( ! file_exists( $path ) && ! is_link( $path ) ) {
		return true;
	}
	wp_delete_file( $path );
	clearstatcache( true, $path );
	return ! file_exists( $path ) && ! is_link( $path );
}

/**
 * Recursively remove only files contained by an already verified storage root.
 * Symbolic links are deleted as links and are never followed.
 */
function aist_uninstall_remove_owned_tree( string $directory, string $owned_root ): bool {
	$directory  = aist_uninstall_normalize_path( $directory );
	$owned_root = aist_uninstall_normalize_path( $owned_root );

	if ( '' === $directory || '' === $owned_root ) {
		return false;
	}
	if ( $directory !== $owned_root && ! str_starts_with( $directory . '/', $owned_root . '/' ) ) {
		return false;
	}
	if ( is_link( $directory ) ) {
		return aist_uninstall_delete_file( $directory );
	}
	if ( ! is_dir( $directory ) ) {
		return true;
	}

	$items = aist_uninstall_scan_directory( $directory );
	if ( ! is_array( $items ) ) {
		return false;
	}

	$ok = true;
	foreach ( $items as $item ) {
		if ( '.' === $item || '..' === $item ) {
			continue;
		}

		$raw_path = trailingslashit( $directory ) . $item;
		if ( is_link( $raw_path ) ) {
			if ( ! aist_uninstall_delete_file( $raw_path ) ) {
				$ok = false;
			}
			continue;
		}

		$path = aist_uninstall_normalize_path( $raw_path );
		if ( '' === $path || ( $path !== $owned_root && ! str_starts_with( $path . '/', $owned_root . '/' ) ) ) {
			$ok = false;
			continue;
		}

		if ( is_file( $path ) ) {
			if ( ! aist_uninstall_delete_file( $path ) ) {
				$ok = false;
			}
		} elseif ( is_dir( $path ) && ! aist_uninstall_remove_owned_tree( $path, $owned_root ) ) {
			$ok = false;
		}
	}

	// Remove the directory only after every verified child path has been removed.
	if ( ! aist_uninstall_remove_empty_directory( $directory ) ) {
		$ok = false;
	}

	return $ok;
}


/**
 * Execute complete cleanup after the explicit administrator opt-in.
 */
function aist_uninstall_plugin_data(): void {
	if ( 1 !== (int) get_option( 'aist_delete_data_on_uninstall', 0 ) ) {
		return;
	}

	wp_clear_scheduled_hook( 'aist_generate_all_files_event' );
	wp_clear_scheduled_hook( 'aist_audit_batch_cron' );
	delete_transient( 'aist_generation_lock' );

	$options = array(
		'aist_audit_batch_profile',
		'aist_audit_batch_memory_threshold',
		'aist_audit_batch_cron_enabled',
		'aist_taxonomy_audit_batch_size_quick',
		'aist_taxonomy_audit_batch_size_extended',
		'aist_active_batch_job_geo',
		'aist_active_batch_job_taxonomy',
		'aist_geo_audit_enabled',
		'aist_geo_audit_default_mode',
		'aist_geo_audit_limit',
		'aist_geo_audit_batch_size',
		'aist_geo_audit_html_full_limit',
		'aist_geo_audit_html_top_items_limit',
		'aist_geo_audit_page_limit',
		'aist_geo_audit_post_limit',
		'aist_geo_audit_product_limit',
		'aist_geo_audit_post_categories',
		'aist_geo_audit_product_categories',
		'aist_geo_audit_cpt_limit',
		'aist_geo_audit_include_pages',
		'aist_geo_audit_include_posts',
		'aist_geo_audit_include_products',
		'aist_geo_audit_include_cpt',
		'aist_geo_audit_exclude_internal_post_types',
		'aist_geo_audit_exclude_system_pages',
		'aist_geo_audit_history_limit',
		'aist_geo_audit_last_run',
		'aist_company_name',
		'aist_company_description',
		'aist_company_email',
		'aist_company_phone',
		'aist_company_address',
		'aist_include_products_limit',
		'aist_include_posts_limit',
		'aist_batch_size',
		'aist_generation_mode',
		'aist_detector_enabled',
		'aist_security_monitor_enabled',
		'aist_security_log_enabled',
		'aist_security_monitor_retention_days',
		'aist_security_monitor_max_events',
		'aist_sitemap_urls_per_file',
		'aist_classic_sitemap_enabled',
		'aist_classic_sitemap_mode',
		'aist_classic_sitemap_urls_per_file',
		'aist_classic_sitemap_add_to_robots',
		'aist_classic_sitemap_status',
		'aist_classic_sitemap_detection',
		'aist_gsc_enabled',
		'aist_gsc_property',
		'aist_bing_api_key',
		'aist_bing_site_url',
		'aist_large_sitemap_reports',
		'aist_last_bing_submission',
		'aist_last_error',
		'aist_last_export_health',
		'aist_last_generation',
		'aist_last_google_submission',
		'aist_plugin_version',
		'aist_plugin_build',
		'aist_flush_rewrite_rules',
		'aist_robots_last_block',
		'aist_robots_status',
		'aist_delete_data_on_uninstall',
		'aist_schema_mode',
		'aist_schema_types',
		'aist_schema_prevent_duplicates',
		'aist_schema_logo_url',
		'aist_schema_same_as',
		'aist_schema_street_address',
		'aist_schema_address_locality',
		'aist_schema_address_region',
		'aist_schema_postal_code',
		'aist_schema_address_country',
		'aist_schema_price_range',
		'aist_schema_book_post_types',
		'aist_taxonomy_audit_enabled',
		'aist_taxonomy_audit_default_mode',
		'aist_taxonomy_audit_limit',
		'aist_taxonomy_audit_include_post_categories',
		'aist_taxonomy_audit_include_product_categories',
		'aist_taxonomy_audit_include_custom',
		'aist_taxonomy_audit_include_tags',
		'aist_taxonomy_audit_include_empty',
		'aist_taxonomy_audit_history_limit',
		'aist_taxonomy_audit_last_run',
		'aist_taxonomy_audit_last_run_quick',
		'aist_taxonomy_audit_last_run_extended',
		'aist_ai_visibility_enabled',
		'aist_ai_visibility_max_items',
		'aist_ai_visibility_source_max_age_days',
		'aist_ai_visibility_history_limit',
		'aist_ai_visibility_last_run',
		'aist_ai_visibility_last_error',
		'aist_cz_nace_catalog_meta',
		'aist_cz_nace_ares_verification',
		'aist_cz_nace_last_error',
		'aist_storage_setup_status',
	);

	foreach ( $options as $option ) {
		delete_option( $option );
	}

	$upload       = wp_upload_dir();
	$uploads_base = aist_uninstall_normalize_path( (string) $upload['basedir'] );
	$salt         = function_exists( 'wp_salt' ) ? (string) wp_salt( 'auth' ) : ( defined( 'AUTH_SALT' ) ? (string) AUTH_SALT : (string) ABSPATH );
	$key          = substr( hash_hmac( 'sha256', (string) home_url( '/' ), $salt ), 0, 24 );
	$storage_dirs = array();

	if ( '' !== $uploads_base ) {
		$storage_dirs[] = trailingslashit( $uploads_base ) . 'ai-seo-toolkit';
		$storage_dirs[] = trailingslashit( $uploads_base ) . '.pirat-tools-private-' . $key . '/ai-seo-toolkit';
		$storage_dirs[] = trailingslashit( $uploads_base ) . 'pirat-ai-discovery-toolkit/.pirat-tools-private-' . $key . '/ai-seo-toolkit';
		$storage_dirs[] = trailingslashit( $uploads_base ) . 'pirat-ai-discovery-toolkit/private-qa-v1-' . $key . '/ai-seo-toolkit';
	}

	$document_root_raw = isset( $_SERVER['DOCUMENT_ROOT'] )
		? sanitize_text_field( (string) wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) )
		: '';
	$document_root     = aist_uninstall_normalize_path( $document_root_raw );
	if ( '' !== $document_root ) {
		$storage_dirs[] = trailingslashit( dirname( $document_root ) ) . '.pirat-tools-private-' . $key . '/ai-seo-toolkit';
	}
	if ( defined( 'AIST_PRIVATE_STORAGE_DIR' ) && '' !== trim( (string) AIST_PRIVATE_STORAGE_DIR ) ) {
		$storage_dirs[] = (string) AIST_PRIVATE_STORAGE_DIR;
	}

	$protected_roots = array_filter(
		array(
			ABSPATH,
			defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : '',
			$uploads_base,
			$document_root,
			dirname( aist_uninstall_normalize_path( ABSPATH ) ),
		)
	);

	foreach ( array_unique( $storage_dirs ) as $storage_dir ) {
		// Check the original spelling before realpath can hide an alias.
		$raw_dir     = untrailingslashit( wp_normalize_path( trim( (string) $storage_dir ) ) );
		$storage_dir = aist_uninstall_normalize_path( $raw_dir );
		if ( '' === $raw_dir || $raw_dir !== $storage_dir || is_link( $raw_dir ) || ! is_dir( $raw_dir ) ) {
			continue;
		}
		if ( aist_uninstall_is_dangerous_root( $storage_dir, $protected_roots ) ) {
			continue;
		}
		if ( ! aist_uninstall_storage_marker_valid( $storage_dir ) ) {
			continue;
		}
		aist_uninstall_remove_owned_tree( $storage_dir, $storage_dir );
	}

	// Public-root files and robots.txt have no per-file ownership proof.
	// Even an opted-in plugin uninstall must not delete or rewrite
	// physical documents belonging to the site administrator.
}

aist_uninstall_plugin_data();
