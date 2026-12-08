<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Services;

use AIST\Support\Helpers;
use AIST\Support\PublicExports;
use AIST\Services\ClassicSitemap;

if (!defined('ABSPATH')) {
    exit;
}

final class Router
{
    private static ?Router $instance = null;

    public static function instance(): Router
    {
        return self::$instance ??= new self();
    }

    private function __construct()
    {
        add_action('init', [self::class, 'register_rewrites_static'], 10);
        add_action('init', [self::class, 'maybe_flush_rewrite_rules'], 99);
        add_filter('query_vars', [$this, 'query_vars']);
		// Exact alternative file routes must run before core canonical redirects and SEO template handlers.
		add_action( 'template_redirect', array( $this, 'dispatch_storage_path' ), -100 );
        add_action('template_redirect', [$this, 'dispatch']);
    }

    public static function register_rewrites_static(): void
    {
        global $wp_rewrite;

        /*
         * add_rewrite_rule() delegates to the global WP_Rewrite instance.
         * During plugins_loaded that object may not exist yet, so registration
         * must fail safely and wait for the normal init hook.
         */
        if (!is_object($wp_rewrite) || !method_exists($wp_rewrite, 'add_rule')) {
            return;
        }

        foreach (Helpers::file_list() as $file) {
            add_rewrite_rule('^' . preg_quote($file, '/') . '$', 'index.php?aist_file=' . $file, 'top');
        }

        if (ClassicSitemap::enabled() && ClassicSitemap::effective()['generate']) {
            add_rewrite_rule('^' . preg_quote(ClassicSitemap::INDEX_FILE, '/') . '$', 'index.php?aist_file=' . ClassicSitemap::INDEX_FILE, 'top');
        }

        add_rewrite_rule(
            '^(ai-(?:products|categories|pages|posts|faq)-[1-9][0-9]*\\.xml)$',
            'index.php?aist_file=$matches[1]',
            'top'
        );

        add_rewrite_rule(
            '^(pirat-sitemap-[a-z0-9-]+-[1-9][0-9]*\.xml)$',
            'index.php?aist_file=$matches[1]',
            'top'
        );

        // Only the site's configured public IndexNow key gets a rewrite.
        // Avoid a catch-all TXT rule that could hijack unrelated file routes.
        $indexnow_key = self::indexnow_virtual_key();
        if ( '' !== $indexnow_key ) {
            add_rewrite_rule(
                '^' . preg_quote( $indexnow_key, '/' ) . '\.txt$',
                'index.php?aist_indexnow_key=1',
                'top'
            );
        }
    }

    public static function schedule_rewrite_flush(): void
    {
        update_option('aist_flush_rewrite_rules', 1, false);
    }

    public static function maybe_flush_rewrite_rules(): void
    {
        if ((int) get_option('aist_flush_rewrite_rules', 0) !== 1) {
            return;
        }

        global $wp_rewrite;

        if (!is_object($wp_rewrite) || !method_exists($wp_rewrite, 'flush_rules')) {
            return;
        }

        /*
         * The init priority is 99, so all plugin rewrite rules have already
         * been registered before the one-time soft flush.
         */
        flush_rewrite_rules(false);
        delete_option('aist_flush_rewrite_rules');
    }

    public static function flush_now_if_ready(): void
    {
        global $wp_rewrite;

        if (!is_object($wp_rewrite) || !method_exists($wp_rewrite, 'flush_rules')) {
            return;
        }

        flush_rewrite_rules(false);
    }

    /**
     * @param array<mixed> $vars
     * @return array<mixed>
     */
    public function query_vars(array $vars): array
    {
        $vars[] = 'aist_file';
        $vars[] = 'aist_indexnow_key';
        return $vars;
    }

    /**
     * Previously generated and configured IndexNow key; never generate one
     * from a public GET request or fetch arbitrary files.
     */
    public static function indexnow_virtual_key(): string
    {
        $key = (string) get_option( 'aist_indexnow_key', '' );
        return preg_match( '/^[A-Za-z0-9-]{8,128}$/D', $key ) ? $key : '';
    }

	/**
	 * Resolve exact site-relative public paths without query-selected filenames.
	 *
	 * @param string $request_uri Raw request URI.
	 * @return string|null
	 */
	public static function live_path_filename( string $request_uri ): ?string {
		// Do not decode, normalize traversal, or let a query parameter select a file.
		$path      = explode( '?', $request_uri, 2 )[0];
		$home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$prefix    = rtrim( is_string( $home_path ) ? $home_path : '/', '/' ) . '/';
		if ( ! str_starts_with( $path, $prefix ) ) {
			return null;
		}
		$name = substr( $path, strlen( $prefix ) );
		// Also handle the single trailing slash emitted by earlier canonical redirects.
		if ( str_ends_with( $name, '/' ) ) {
			$name = substr( $name, 0, -1 );
		}
		return PublicExports::allows( $name ) ? $name : null;
	}

	/**
	 * Dispatch an exact public path when the alternative layout is selected.
	 *
	 * @return void
	 */
	public function dispatch_storage_path(): void {
		if ( ! Helpers::alternative_storage() ) {
			return;
		}
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact path allowlist, no decoding, never output or used as a filesystem path.
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( (string) $_SERVER['REQUEST_URI'] ) : '';
		$file = self::live_path_filename( $uri );
		if ( null !== $file ) {
			$this->serve_file( $file );
		}
	}

    public function dispatch(): void
    {
        if ( '1' === (string) get_query_var( 'aist_indexnow_key' ) ) {
            $key = self::indexnow_virtual_key();
            if ( '' === $key ) {
                status_header( 404 );
                exit;
            }
            status_header( 200 );
            nocache_headers();
            header( 'X-Content-Type-Options: nosniff' );
            header( 'Content-Type: text/plain; charset=utf-8' );
            Helpers::output_raw( $key );
            exit;
        }

		$raw_file = get_query_var( 'aist_file' );
		if ( '' === $raw_file ) {
            return;
        }
		if ( ! is_string( $raw_file ) || ! PublicExports::allows( $raw_file ) ) {
			status_header( 404 );
			exit;
		}
		$this->serve_file( $raw_file );
	}

	/**
	 * Serve an eligible export through the guarded publication boundary.
	 *
	 * @param string $file Allowlisted export filename.
	 * @return void
	 */
	private function serve_file( string $file ): void {
		if ( ! Helpers::is_allowed_generated_file( $file ) ) {
            status_header(404);
            exit;
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared only against an exact method allowlist.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) : '';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			status_header( 405 );
			header( 'Allow: GET, HEAD' );
			nocache_headers();
			exit;
		}
		if ( ! PublicExports::storage_available() ) {
			status_header( 503 );
			nocache_headers();
			header( 'X-Content-Type-Options: nosniff' );
			exit;
		}
		$content = PublicExports::read( $file );

        if ($content === null || $content === '') {
            status_header(404);
			nocache_headers();
			if ( 'HEAD' !== $method ) {
				echo esc_html__( 'File not generated yet. Run manual generation in AI Discovery Toolkit admin.', 'pirat-ai-discovery-toolkit' );
			}
            exit;
        }

		status_header( 200 );
        nocache_headers();
        header('X-Content-Type-Options: nosniff');
        if (str_ends_with($file, '.xml')) {
            header('Content-Type: application/xml; charset=utf-8');
        } elseif (str_ends_with($file, '.json')) {
            header('Content-Type: application/json; charset=utf-8');
        } else {
            header('Content-Type: text/plain; charset=utf-8');
        }

		if ( 'HEAD' !== $method ) {
			Helpers::output_raw( $content );
		}
        exit;
    }
}
