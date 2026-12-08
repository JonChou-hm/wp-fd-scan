<?php
/**
 * Public rewrite endpoints for AI-readable files.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and serves llms.txt and per-page AI-readable summary endpoints.
 *
 * llms.txt is a virtual endpoint only. No physical file is written to the plugin
 * directory or the web server document root.
 */
final class Content_Visibility_AI_Readable_Endpoints {

	public const REWRITE_VERSION_OPTION = 'content_visibility_rewrite_rules_version';

	public static function init(): void {
		add_action( 'init', array( self::class, 'register_rewrite_rules' ) );
		add_filter( 'query_vars', array( self::class, 'register_query_vars' ) );
		add_action( 'template_redirect', array( self::class, 'maybe_serve_request' ), 0 );

		if ( is_admin() ) {
			add_action( 'admin_init', array( self::class, 'maybe_flush_rewrite_rules_on_update' ), 20 );
		}
	}

	/**
	 * Public site path for llms.txt relative to the WordPress home URL.
	 *
	 * Examples: /llms.txt or /blog/llms.txt when WordPress lives in a subdirectory.
	 */
	public static function get_llms_public_path(): string {
		$home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$home_path = is_string( $home_path ) ? untrailingslashit( $home_path ) : '';

		return ( '' === $home_path ? '' : $home_path ) . '/llms.txt';
	}

	/**
	 * Full public URL for the virtual llms.txt endpoint.
	 */
	public static function get_llms_public_url(): string {
		return home_url( 'llms.txt' );
	}

	/** Check the public home directory where a physical file can take precedence. */
	public static function has_physical_llms_file(): bool {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$home = get_home_path();
		return '' !== $home && is_file( trailingslashit( $home ) . 'llms.txt' );
	}

	/** Inspect the public URL on demand from Settings. */
	public static function check_public_llms(): string {
		if ( self::has_physical_llms_file() ) {
			return 'physical';
		}

		// The URL comes from WordPress's configured site address. Redirects are disabled.
		$response = wp_remote_get(
			self::get_llms_public_url(),
			array( 'timeout' => 4, 'redirection' => 0, 'limit_response_size' => 1024 )
		);
		if ( is_wp_error( $response ) ) {
			return 'unknown';
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 404 === $status || 410 === $status ) {
			return 'missing';
		}
		if ( 200 === $status && 'llms.txt' === wp_remote_retrieve_header( $response, 'x-content-visibility' ) ) {
			return 'plugin';
		}
		return $status >= 200 && $status < 300 ? 'existing' : 'unknown';
	}

	public static function register_rewrite_rules(): void {
		// Matched relative to the WordPress site root (supports subdirectory installs).
		add_rewrite_rule( '^content-visibility-ai/([0-9]+)\.md$', 'index.php?content_visibility_ai_summary=$matches[1]', 'top' );
		add_rewrite_rule( '^content-visibility-ai/index\.json$', 'index.php?content_visibility_ai_index=json', 'top' );
	}

	/**
	 * @param list<string> $vars Query vars.
	 * @return list<string>
	 */
	public static function register_query_vars( array $vars ): array {
		$vars[] = 'content_visibility_ai_summary';
		$vars[] = 'content_visibility_ai_index';

		return $vars;
	}

	public static function flush_rewrite_rules(): void {
		self::register_rewrite_rules();
		flush_rewrite_rules();
		self::store_rewrite_rules_version();
	}

	/**
	 * Flushes rewrite rules once after plugin update when the stored marker is stale.
	 */
	public static function maybe_flush_rewrite_rules_on_update(): void {
		$stored  = get_option( self::REWRITE_VERSION_OPTION, '' );
		$current = self::get_rewrite_rules_version();

		if ( is_string( $stored ) && $stored === $current ) {
			return;
		}

		self::register_rewrite_rules();
		flush_rewrite_rules( false );
		self::store_rewrite_rules_version();
	}

	public static function get_rewrite_rules_version(): string {
		return defined( 'CONTENT_VISIBILITY_REWRITE_RULES_VERSION' )
			? (string) CONTENT_VISIBILITY_REWRITE_RULES_VERSION
			: '1';
	}

	private static function store_rewrite_rules_version(): void {
		update_option( self::REWRITE_VERSION_OPTION, self::get_rewrite_rules_version(), false );
	}

	public static function maybe_serve_request(): void {
		if ( self::is_llms_txt_request() && Content_Visibility_Settings::ai_readable_llms_enabled() ) {
			self::serve_llms_txt();
		}

		$summary_id = get_query_var( 'content_visibility_ai_summary' );
		if ( '' !== (string) $summary_id ) {
			self::serve_summary( absint( $summary_id ) );
		}

		$index = get_query_var( 'content_visibility_ai_index' );
		if ( 'json' === (string) $index ) {
			self::serve_index_json();
		}
	}

	private static function serve_llms_txt(): void {
		$body = Content_Visibility_AI_Readable_Files::build_llms_txt();

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Visibility: llms.txt' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text endpoint body.
		echo $body;
		exit;
	}

	private static function serve_summary( int $post_id ): void {
		if ( ! Content_Visibility_Settings::ai_readable_summaries_enabled() ) {
			self::send_404();
		}

		if ( ! Content_Visibility_AI_Readable_Files::is_post_publicly_readable( $post_id ) ) {
			self::send_404();
		}

		$summary = Content_Visibility_AI_Readable_Files::get_stored_summary( $post_id );
		if ( ! Content_Visibility_AI_Readable_Files::is_valid_summary( $summary ) ) {
			self::send_404();
		}

		$body = Content_Visibility_AI_Readable_Files::render_summary_markdown( $post_id );
		if ( '' === trim( $body ) ) {
			self::send_404();
		}

		nocache_headers();
		header( 'Content-Type: text/markdown; charset=utf-8' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markdown endpoint body.
		echo $body;
		exit;
	}

	private static function serve_index_json(): void {
		if ( ! Content_Visibility_Settings::ai_readable_summaries_enabled() ) {
			self::send_404();
		}

		$data = Content_Visibility_AI_Readable_Files::build_index_json();

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		exit;
	}

	private static function send_404(): void {
		global $wp_query;
		if ( $wp_query instanceof WP_Query ) {
			$wp_query->set_404();
		}
		status_header( 404 );
		nocache_headers();
		exit;
	}

	/**
	 * Detects requests for the virtual /llms.txt endpoint.
	 *
	 * Matches the exact public site path, including subdirectory installs.
	 */
	private static function is_llms_txt_request(): bool {
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- REQUEST_URI path segment used only for route matching.
		$request_path = wp_parse_url( wp_unslash( (string) $_SERVER['REQUEST_URI'] ), PHP_URL_PATH );
		if ( ! is_string( $request_path ) || '' === $request_path ) {
			return false;
		}

		return untrailingslashit( $request_path ) === untrailingslashit( self::get_llms_public_path() );
	}
}
