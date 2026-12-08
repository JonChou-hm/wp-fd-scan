<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Core;

use AIST\Services\Generator;
use AIST\Services\Router;
use AIST\Services\Robots;
use AIST\Support\Compatibility;
use AIST\Support\Helpers;
use AIST\Support\Logger;

if (!defined('ABSPATH')) {
    exit;
}

final class Activator
{
    public static function activate(): void
    {
        if (!Compatibility::php_ok()) {
            deactivate_plugins(plugin_basename(AIST_PLUGIN_FILE));
            wp_die(
                esc_html__('AI Discovery Toolkit requires PHP 8.0 or newer.', 'pirat-ai-discovery-toolkit'),
                esc_html__('Plugin activation failed', 'pirat-ai-discovery-toolkit'),
                ['back_link' => true]
            );
        }

        self::ensure_defaults();
        self::queue_deferred_setup('', '');
        Router::schedule_rewrite_flush();
        update_option('aist_plugin_version', AIST_VERSION, false);
        update_option('aist_plugin_build', AIST_BUILD, false);
    }

    public static function ensure_defaults(): void
    {
        $defaults = [
            'aist_generation_mode' => 'manual',
            'aist_detector_enabled' => 0,
            'aist_security_monitor_enabled' => 0,
            'aist_security_log_enabled' => 1,
            'aist_security_monitor_retention_days' => 30,
            'aist_security_monitor_max_events' => 2000,
            'aist_batch_size' => 100,
            'aist_sitemap_urls_per_file' => 5000,
            'aist_classic_sitemap_enabled' => 0,
            'aist_classic_sitemap_mode' => 'automatic',
            'aist_classic_sitemap_urls_per_file' => 5000,
            'aist_classic_sitemap_add_to_robots' => 1,
            'aist_gsc_property' => home_url('/'),
            'aist_bing_site_url' => home_url('/'),
            'aist_delete_data_on_uninstall' => 0,
            'aist_schema_mode' => 'check',
            'aist_schema_types' => ['Organization', 'LocalBusiness', 'WebSite', 'WebPage', 'Article', 'Product', 'FAQPage', 'Book'],
            'aist_schema_prevent_duplicates' => 1,
            'aist_schema_address_country' => 'CZ',
            'aist_schema_book_post_types' => 'book,ebook',
        ];

        foreach (LifecycleProviderRegistry::defaults() as $option => $value) {
            $defaults[$option] = $value;
        }

        foreach ($defaults as $option => $value) {
            if (get_option($option, null) === null) {
                add_option($option, $value, '', false);
            }
        }
    }

    public static function upgrade(string $fromVersion = '', string $fromBuild = ''): void
    {
        self::ensure_defaults();
        self::queue_deferred_setup($fromVersion, $fromBuild);
        Router::schedule_rewrite_flush();
        update_option('aist_plugin_version', AIST_VERSION, false);
        update_option('aist_plugin_build', AIST_BUILD, false);
    }

    public static function queue_deferred_setup(string $fromVersion = '', string $fromBuild = ''): void
    {
        $current = get_option('aist_deferred_install_setup', []);
        $attempts = is_array($current) ? (int) ($current['attempts'] ?? 0) : 0;

		$pending = array(
			'from_version' => $fromVersion,
			'from_build'   => $fromBuild,
			'to_version'   => AIST_VERSION,
			'to_build'     => AIST_BUILD,
			'attempts'     => $attempts,
			'queued_at'    => current_time( 'mysql' ),
		);
		$previous_migration = StorageMigration::previous_report( $pending );
		if ( is_array( $previous_migration ) ) {
			$pending['storage_migration'] = $previous_migration;
		}
		update_option( 'aist_deferred_install_setup', $pending, false );
    }

    public static function maybe_run_deferred_setup(): void
    {
        static $running = false;

        if ($running) {
            return;
        }

        $pending = get_option('aist_deferred_install_setup', []);
        if (!is_array($pending) || $pending === []) {
            return;
        }

		// Storage selection and deferred setup run only for an authorized administrator.
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
        $running = true;

        try {
            $from_version  = (string) ($pending['from_version'] ?? '');
            $fromBuild     = (string) ($pending['from_build'] ?? '');
            $storage_ready = Helpers::ensure_storage_dir();
            $errors        = [];

			$migration = is_array( $pending['storage_migration'] ?? null ) ? $pending['storage_migration'] : null;
			if ( $storage_ready && Helpers::alternative_storage() && is_array( $migration )
				&& 'SOURCE_UNVERIFIED' === ( $migration['status'] ?? '' )
				&& 'NO_DATA_TO_MIGRATE' === Helpers::unverified_standard_status() ) {
				$migration['status'] = 'NO_DATA_TO_MIGRATE';
			}
			if ( $storage_ready && '6.19.9' === $from_version && Helpers::alternative_storage() ) {
				try {
					$migration = StorageMigration::recover();
				} catch ( \Throwable $e ) {
					// Source is retained; an incomplete recovery never disables generation.
					$migration = array(
						'status' => 'INCOMPLETE',
						'reason' => 'RECOVERY_EXCEPTION',
					);
				}
			}

            if ($storage_ready && $from_version !== '') {
                try {
                    self::cleanup_obsolete_xsl();
                } catch (\Throwable $e) {
                    $errors[] = 'XSL cleanup: ' . $e->getMessage();
                }
            }

			// T3: activation/upgrade must never change robots.txt or
			// implicitly opt the administrator into crawler permissions.
			// A future explicit setting can enable virtual sitemap hints.

            try {
                Generator::reschedule();
            } catch (\Throwable $e) {
                $errors[] = 'WP-Cron: ' . $e->getMessage();
            }

            $status = [
                'ok' => $storage_ready,
                'from_version' => $from_version,
                'from_build' => $fromBuild,
                'to_version' => AIST_VERSION,
                'to_build' => AIST_BUILD,
                'storage_ready' => $storage_ready,
                'errors' => $errors,
                'time' => current_time('mysql'),
            ];

			if ( is_array( $migration ) ) {
				$status['storage_migration'] = $migration; }
            update_option('aist_install_setup_status', $status, false);

            if ($storage_ready) {
                delete_option('aist_deferred_install_setup');
                Logger::info($from_version === '' ? 'Clean installation initialized.' : 'Plugin upgrade initialized.', $status);
            } else {
                $pending['attempts'] = (int) ($pending['attempts'] ?? 0) + 1;
                $pending['last_attempt'] = current_time('mysql');
                update_option('aist_deferred_install_setup', $pending, false);
            }
        } catch (\Throwable $e) {
            update_option('aist_install_setup_status', [
                'ok' => false,
                'from_version' => (string) ($pending['from_version'] ?? ''),
                'to_version' => AIST_VERSION,
                'storage_ready' => false,
                'errors' => [$e->getMessage()],
                'time' => current_time('mysql'),
            ], false);

            $pending['attempts'] = (int) ($pending['attempts'] ?? 0) + 1;
            $pending['last_attempt'] = current_time('mysql');
            update_option('aist_deferred_install_setup', $pending, false);
        } finally {
            $running = false;
        }
    }

    /**
     * @return array<mixed>
     */
    public static function cleanup_obsolete_xsl(): array
    {
        $removed = [];
        $updated = [];

		// Only the plugin-controlled storage is eligible for cleanup.
		// A physical public-root XSL may be owned by the site administrator.
		$obsoleteFiles = array( Helpers::file_path( 'ai-sitemap.xsl' ) );

        foreach ($obsoleteFiles as $path) {
            if (is_file($path) && \AIST\Support\Filesystem::delete($path)) {
                $removed[] = $path;
            }
        }

		$sitemapFiles = array( Helpers::file_path( 'ai-sitemap.xml' ) );

        foreach ($sitemapFiles as $path) {
            if (!is_file($path) || !is_readable($path)) {
                continue;
            }

            $xml = \AIST\Support\Filesystem::readFile($path);
            if (!is_string($xml) || stripos($xml, 'ai-sitemap.xsl') === false) {
                continue;
            }

            $clean = preg_replace(
                '~\s*<url>\s*.*?<loc>[^<]*ai-sitemap\.xsl(?:\?[^<]*)?</loc>.*?</url>\s*~is',
                "\n",
                $xml
            );

            if (!is_string($clean) || $clean === $xml) {
                continue;
            }

            $tmp = $path . '.tmp-xsl-cleanup';
            $written = \AIST\Support\Filesystem::writeFile($tmp, $clean, LOCK_EX);
            if ($written === false) {
                \AIST\Support\Filesystem::delete($tmp);
                continue;
            }

            // Atomic replacement must keep the original on failed move.
            // Never delete existing sitemap bytes before attempting replace.
            if (\AIST\Support\Filesystem::move($tmp, $path, true)) {
                $updated[] = $path;
            } else {
                \AIST\Support\Filesystem::delete($tmp);
            }
        }

        delete_option('aist_last_export_health');

        try {
            Logger::info('Obsolete ai-sitemap.xsl removed.', [
                'removed_files' => count($removed),
                'updated_sitemaps' => count($updated),
            ]);
        } catch (\Throwable $ignored) {
            // Cleanup must never block activation or upgrade.
        }

        return [
            'removed_files' => $removed,
            'updated_sitemaps' => $updated,
        ];
    }

    public static function deactivate(): void
    {
        Generator::unschedule();
        LifecycleProviderRegistry::deactivate();
        Router::flush_now_if_ready();
        delete_option('aist_flush_rewrite_rules');
        Logger::info('Plugin deactivated.');
    }
}
