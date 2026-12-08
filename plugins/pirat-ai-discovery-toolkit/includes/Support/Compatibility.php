<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Support;

use AIST\Core\AdminLanguage;

if (!defined('ABSPATH')) {
    exit;
}

final class Compatibility
{
    public static function php_ok(): bool
    {
        return version_compare(PHP_VERSION, '8.0', '>=');
    }

    public static function php_version(): string
    {
        return PHP_VERSION;
    }

    public static function wp_version(): string
    {
        global $wp_version;
        return (string) $wp_version;
    }

    public static function woocommerce_active(): bool
    {
        return class_exists('WooCommerce');
    }

    public static function rank_math_active(): bool
    {
        return defined('RANK_MATH_VERSION') || class_exists('RankMath');
    }

    public static function yoast_active(): bool
    {
        return defined('WPSEO_VERSION') || class_exists('WPSEO_Options');
    }


    /**
     * @return array<mixed>
     */
    public static function php84_readiness(): array
    {
        return [
            [
                'name' => AdminLanguage::text('php_min_version'),
                'ok' => version_compare(PHP_VERSION, '8.0', '>='),
                'note' => version_compare(PHP_VERSION, '8.0', '>=') ? AdminLanguage::text('php_min_ok') : AdminLanguage::text('php_min_fail'),
            ],
            [
                'name' => AdminLanguage::text('php84_test_mode'),
                'ok' => true,
                'note' => version_compare(PHP_VERSION, '8.4', '>=') ? AdminLanguage::text('php84_running_note') : AdminLanguage::text('php84_ready_note'),
            ],
            [
                'name' => AdminLanguage::text('dynamic_properties'),
                'ok' => true,
                'note' => AdminLanguage::text('dynamic_properties_note'),
            ],
            [
                'name' => AdminLanguage::text('xml_validation'),
                'ok' => true,
                'note' => class_exists('\DOMDocument') ? AdminLanguage::text('dom_available') : AdminLanguage::text('dom_fallback'),
            ],
        ];
    }

    public static function php84_overall_status(): string
    {
        foreach (self::php84_readiness() as $check) {
            if (empty($check['ok'])) {
                return AdminLanguage::text('needs_review');
            }
        }

        return version_compare(PHP_VERSION, '8.4', '>=') ? AdminLanguage::text('running_php84') : AdminLanguage::text('ready_php84');
    }

    /**
     * @return array<mixed>
     */
    public static function summary(): array
    {
        $storage_ready = Helpers::is_writable_storage();
        $install_status = get_option('aist_install_setup_status', []);
        $pending = get_option('aist_deferred_install_setup', []);
		$http_guard     = Helpers::storage_http_diagnostic();
		$storage_status = Helpers::storage_setup_status();
		$permissions_ok = Helpers::storage_permissions_ok();
		$failure_note   = empty( $http_guard['ok'] )
			? StorageHttpGuard::describe( $http_guard )
			: (string) ( $storage_status['message'] ?? '' );

        $install_ok = is_array($install_status)
            ? !empty($install_status['ok'])
            : $storage_ready;
		$install_ok = $install_ok && ! empty( $http_guard['ok'] );

        $install_value = $pending
			? ( empty( $http_guard['ok'] ) ? AdminLanguage::text( 'needs_review' ) : AdminLanguage::text( 'pending_safe_init' ) )
            : ($install_ok ? AdminLanguage::text('completed') : AdminLanguage::text('needs_review'));

		$summary   = array(
            'PHP' => [
                'value' => self::php_version(),
                'ok' => self::php_ok(),
                'note' => self::php_ok() ? 'OK' : AdminLanguage::text('requires_php80'),
            ],
            AdminLanguage::text('php84_readiness') => [
                'value' => self::php84_overall_status(),
                'ok' => self::php84_overall_status() !== AdminLanguage::text('needs_review'),
                'note' => AdminLanguage::text('diagnostics_detail_below'),
            ],
            'WordPress' => [
                'value' => self::wp_version(),
                'ok' => true,
                'note' => 'OK',
            ],
            'WooCommerce' => [
                'value' => self::woocommerce_active() ? AdminLanguage::text('active') : AdminLanguage::text('inactive'),
                'ok' => true,
                'note' => self::woocommerce_active() ? AdminLanguage::text('products_included') : AdminLanguage::text('product_sitemap_empty'),
            ],
            'Rank Math' => [
                'value' => self::rank_math_active() ? AdminLanguage::text('active') : AdminLanguage::text('inactive'),
                'ok' => true,
                'note' => self::rank_math_active() ? AdminLanguage::text('compatible') : AdminLanguage::text('not_needed'),
            ],
            'Yoast SEO' => [
                'value' => self::yoast_active() ? AdminLanguage::text('active') : AdminLanguage::text('inactive'),
                'ok' => true,
                'note' => self::yoast_active() ? AdminLanguage::text('compatible') : AdminLanguage::text('not_needed'),
            ],
            AdminLanguage::text('install_initialization') => [
                'value' => $install_value,
                'ok' => !$pending && $install_ok,
                'note' => $pending
					? ( '' !== $failure_note && ( empty( $http_guard['ok'] ) || empty( $storage_status['ok'] ) ) ? $failure_note : AdminLanguage::text( 'storage_init_pending_note' ) )
					: ( $install_ok ? AdminLanguage::text( 'install_completed_note' ) : ( '' !== $failure_note ? $failure_note : AdminLanguage::text( 'check_upload_permissions' ) ) ),
			],
			'Storage layout'                              => array(
				'value' => Helpers::storage_layout(),
				'ok'    => $storage_ready,
				'note'  => AdminLanguage::text( Helpers::retained_standard_storage() ? 'storage_previous_retained' : 'storage_auto_layout' ),
			),
			'HTTP Privacy Guard'                          => array(
				'value' => StorageHttpGuard::describe( $http_guard ),
				'ok'    => ! empty( $http_guard['ok'] ),
				'note'  => ! empty( $http_guard['ok'] ) ? 'OK' : AdminLanguage::text( 'storage_http_guard_blocked' ),
			),
			'Public export backend'                       => array(
				'value' => $storage_ready ? 'GUARDED_FILES' : 'STORAGE_UNAVAILABLE',
				'ok'    => $storage_ready,
				'note'  => $storage_ready ? 'OK' : AdminLanguage::text( 'storage_http_guard_blocked' ),
			),
            AdminLanguage::text('uploads_write') => [
                'value' => Helpers::storage_dir(),
                'ok' => $storage_ready,
				'note'  => $storage_ready ? 'OK' : ( $permissions_ok ? AdminLanguage::text( empty( $http_guard['ok'] ) ? 'storage_permissions_ok_guard_blocked' : 'storage_permissions_ok_marker_blocked' ) : AdminLanguage::text( 'storage_not_writable_safe' ) ),
            ],
		);
		$migration = is_array( $install_status ) ? ( $install_status['storage_migration'] ?? null ) : null;
		if ( is_array( $migration ) ) {
			$code                                  = (string) ( $migration['status'] ?? 'INCOMPLETE' );
			$summary['Storage migration (6.19.9)'] = array(
				'value' => $code,
				'ok'    => in_array( $code, array( 'COMPLETE', 'NO_SOURCE', 'NO_DATA_TO_MIGRATE' ), true ),
				'note'  => AdminLanguage::text( 'storage_previous_retained' ),
			);
		}
		return $summary;
    }
}
