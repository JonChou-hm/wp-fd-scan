<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Services;

use AIST\Core\AdminLanguage;

use AIST\Support\Helpers;
use AIST\Support\Logger;

if (!defined('ABSPATH')) {
    exit;
}

final class Robots
{
    private static ?Robots $instance = null;

    private const START = '# BEGIN AI SEO Toolkit';
    private const END = '# END AI SEO Toolkit';

    public static function instance(): Robots
    {
        return self::$instance ??= new self();
    }

    private function __construct()
    {
        add_filter('robots_txt', [self::class, 'filter_virtual_robots'], 20, 2);
    }

    public static function root_path(): string
    {
		// WordPress may serve the site from a different public-home directory.
		// Never assume ABSPATH is the site's public document root.
		if ( ! function_exists( 'get_home_path' ) ) {
			$wp_file = trailingslashit( ABSPATH ) . 'wp-admin/includes/file.php';
			if ( is_file( $wp_file ) ) {
				require_once $wp_file;
			}
		}
		$home = function_exists( 'get_home_path' ) ? get_home_path() : '';
		return is_string( $home ) && '' !== $home ? trailingslashit( $home ) . 'robots.txt' : '';
    }

    /**
     * Normalize a file URL for robots.txt.
     *
     * File discovery URLs must end in the actual filename, for example:
     * https://example.com/llms.txt
     * and never:
     * https://example.com/llms.txt/
     */
    public static function normalize_file_url(string $url): string
    {
        $url = trim(esc_url_raw($url));

        if ($url === '') {
            return '';
        }

        return rtrim($url, "/ \t\n\r\0\x0B");
    }

    private static function site_file_url(string $path): string
    {
        $path = '/' . ltrim($path, '/');

        return self::normalize_file_url(Helpers::current_site_url($path));
    }

    public static function detect_standard_sitemap(bool $force = false): string
    {
        $url = '';

        if (ClassicSitemap::enabled() && (int) get_option('aist_classic_sitemap_add_to_robots', 1) === 1) {
            $effective = ClassicSitemap::effective($force);
            $url = (string) ($effective['url'] ?? '');
        } else {
            $detected = ClassicSitemap::detect_existing($force);
            if (!empty($detected['ok'])) {
                $url = (string) ($detected['url'] ?? '');
            }
        }

        $filtered = self::normalize_file_url((string) apply_filters('aist_standard_sitemap_url', $url));
        if ($filtered === '') return '';

        // A filter may provide a custom same-site sitemap. Validate it unless it is
        // the plugin's own sitemap that is generated locally by the selected mode.
        if ($filtered !== $url) {
            $own = ClassicSitemap::enabled()
                && ClassicSitemap::mode() === 'custom'
                && $filtered === self::normalize_file_url(Helpers::current_site_url('/'.ClassicSitemap::INDEX_FILE));
            if (!$own) {
                $validation = ClassicSitemap::validate_sitemap_url($filtered);
                if (empty($validation['ok'])) return '';
                $filtered = self::normalize_file_url((string) ($validation['url'] ?? $filtered));
            }
        }

        return $filtered;
    }

    public static function managed_block(bool $forceDetection = false): string
    {
        $standard = self::normalize_file_url(self::detect_standard_sitemap($forceDetection));

        $lines = [];
        $lines[] = self::START;
        $lines[] = '# This block is managed by AI Discovery Toolkit.';
        $lines[] = '# Standard sitemap';
        if ($standard !== '') {
            $lines[] = 'Sitemap: ' . $standard;
        } else {
            $lines[] = '# No verified standard sitemap was detected.';
        }
        $lines[] = '';
        $lines[] = '# AI Discovery Toolkit';
        $lines[] = 'Sitemap: ' . self::site_file_url('/ai-sitemap.xml');
        $lines[] = 'Sitemap: ' . self::site_file_url('/ai-index.xml');
        $lines[] = '';
        $lines[] = '# AI discovery files';
        $lines[] = 'LLMS: ' . self::site_file_url('/llms.txt');
        $lines[] = 'LLMS-Full: ' . self::site_file_url('/llms-full.txt');
        $lines[] = '';
        $lines[] = '# AI XML files';
        $lines[] = '# ' . self::site_file_url('/ai-products.xml');
        $lines[] = '# ' . self::site_file_url('/ai-categories.xml');
        $lines[] = '# ' . self::site_file_url('/ai-pages.xml');
        $lines[] = '# ' . self::site_file_url('/ai-posts.xml');
        $lines[] = '# ' . self::site_file_url('/ai-faq.xml');
        $lines[] = '# ' . self::site_file_url('/ai-product-feed.xml');
        $lines[] = '# ' . self::site_file_url('/ai-faq-feed.xml');
        $lines[] = '# ' . self::site_file_url('/ai-knowledge-graph.json');
        $lines[] = '';
        $lines[] = '# AI crawlers';

        $crawlers = [
            'GPTBot',
            'ChatGPT-User',
            'OAI-SearchBot',
            'ClaudeBot',
            'PerplexityBot',
            'Google-Extended',
            'GoogleOther',
            'CCBot',
            'Bytespider',
            'Applebot',
        ];

        foreach ($crawlers as $crawler) {
            $lines[] = 'User-agent: ' . $crawler;
            $lines[] = 'Disallow: /wp-admin/';
            $lines[] = 'Allow: /wp-admin/admin-ajax.php';
            $lines[] = 'Disallow: /?s=';
            $lines[] = 'Disallow: /search/';
			// Do not emit Allow: /; it could override a crawler restriction.
            $lines[] = '';
        }

        // Remove only the final empty separator before the managed block marker.
        array_pop($lines);
        $lines[] = self::END;

        return implode("\n", $lines);
    }

    public static function default_base(): string
    {
		return "User-agent: *\n\n# WordPress\nDisallow: /wp-admin/\n\n# Internal search\nDisallow: /?s=\nDisallow: /search/\n";
    }

    public static function merge_block(string $current): string
    {
        $block = self::managed_block();

        if (trim($current) === '') {
            $current = self::default_base();
        }

        $pattern = '/' . preg_quote(self::START, '/') . '.*?' . preg_quote(self::END, '/') . '/s';

        if (preg_match($pattern, $current)) {
            return trim((string) preg_replace($pattern, $block, $current)) . "\n";
        }

        return rtrim($current) . "\n\n" . $block . "\n";
    }

    /**
     * @return array<mixed>
     */
    public static function update_managed_block(bool $forceDetection = true): array
    {
        self::detect_standard_sitemap($forceDetection);
        $path = self::root_path();
        $status = [
            'method' => '',
            'ok' => false,
            'message' => '',
            'path' => $path,
        ];

        if (!Helpers::root_files_allowed('robots.txt')) {
            $status['method'] = 'virtual_multisite';
            $status['ok'] = true;
            $status['message'] = AdminLanguage::text('robots_multisite_virtual');
            update_option('aist_robots_status', $status);
            update_option('aist_robots_last_block', self::managed_block());
            return $status;
        }

		// #672 selected owner-safety fix: never create or overwrite a
		// physical robots.txt belonging to the site or another plugin.
		if ( '' === $path || file_exists( $path ) || is_link( $path ) ) {
			$status['method'] = 'manual_required';
			$status['ok'] = false;
			$status['message'] = AdminLanguage::text( 'robots_manual_hint' );
        } else {
			$status['method'] = 'virtual';
			$status['ok'] = true;
			$status['message'] = AdminLanguage::text( 'robots_virtual_fallback' );
        }
        update_option('aist_robots_status', $status);
        update_option('aist_robots_last_block', self::managed_block());

        Logger::info('Robots update attempted.', $status);

        return $status;
    }

    public static function filter_virtual_robots(string $output, bool $public): string
    {
		// Explicit administrator opt-in is required even for virtual robots.
		// WordPress' search-engine-visibility setting always takes precedence.
		if ( ! $public || 1 !== (int) get_option( 'aist_robots_virtual_opt_in', 0 ) ) {
			return $output;
		}

		// An existing site-wide crawl prohibition must never be relaxed.
		if ( preg_match( '/(?:^|\r?\n)\s*Disallow:\s*\/\s*(?:\r?\n|$)/i', $output ) ) {
			return $output;
		}

        $path = self::root_path();

        // If a physical robots.txt exists, the web server usually serves it directly before WordPress.
        // This filter mainly helps when WordPress virtual robots.txt is used.
		if ( '' !== $path && file_exists( $path ) ) {
            return $output;
        }

        return self::merge_block($output);
    }

    /**
     * @return array<mixed>
     */
    public static function status(): array
    {
        $status = get_option('aist_robots_status', []);

        if (!is_array($status)) {
            $status = [];
        }

        $path = self::root_path();

        $status['path'] = $path;
        $status['physical_exists'] = file_exists($path);
		$status['physical_writable'] = '' !== $path && ! is_link( $path )
			? ( file_exists( $path ) ? wp_is_writable( $path ) : wp_is_writable( dirname( $path ) ) )
			: false;
        $status['standard_sitemap'] = self::normalize_file_url(self::detect_standard_sitemap());
        $status['ai_sitemap'] = self::site_file_url('/ai-sitemap.xml');
        $status['manual_block'] = self::managed_block();

        return $status;
    }
}
