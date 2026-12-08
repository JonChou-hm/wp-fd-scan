<?php
defined( 'ABSPATH' ) || exit;

/**
 * Manages the Cyclone Static block inside the root .htaccess file.
 *
 * The block is inserted BEFORE the W3TC block (if present) or BEFORE the
 * WordPress block, so our rules fire first. The block is clearly delimited
 * with marker comments so it can be safely replaced or removed at any time
 * without affecting any other plugin's rules.
 *
 * Deactivating the plugin removes the block; the site falls through to
 * WordPress or W3TC as if Cyclone Static was never installed.
 */
class Cyclone_Htaccess {

	const BEGIN_MARKER = '# BEGIN Cyclone Static';
	const END_MARKER   = '# END Cyclone Static';

	/**
	 * Marker for the current site's block.
	 * Subsites in multisite get a unique marker so each site manages only its own block.
	 */
	private static function begin_marker(): string {
		if ( is_multisite() && ! is_main_site() ) {
			return self::BEGIN_MARKER . ' site-' . get_current_blog_id();
		}
		return self::BEGIN_MARKER;
	}

	private static function end_marker(): string {
		if ( is_multisite() && ! is_main_site() ) {
			return self::END_MARKER . ' site-' . get_current_blog_id();
		}
		return self::END_MARKER;
	}

	public static function write_rules(): bool {
		$htaccess = self::home_path() . '.htaccess';

		if ( ! self::is_file_writable( $htaccess ) ) {
			return false;
		}

		$existing = file_exists( $htaccess ) ? (string) file_get_contents( $htaccess ) : '';
		$block    = self::begin_marker() . "\n" . self::get_rules() . "\n" . self::end_marker() . "\n";

		// Remove any existing Cyclone block first
		$content = self::strip_block( $existing );

		// Insert before W3TC (so we go first), then before WordPress, then prepend
		foreach ( [ '# BEGIN W3TC', '# BEGIN WordPress' ] as $marker ) {
			$pos = strpos( $content, $marker );
			if ( $pos !== false ) {
				$content = substr( $content, 0, $pos ) . $block . "\n" . substr( $content, $pos );
				return (bool) file_put_contents( $htaccess, $content, LOCK_EX );
			}
		}

		// No known marker found — prepend
		$content = $block . "\n" . $content;
		return (bool) file_put_contents( $htaccess, $content, LOCK_EX );
	}

	public static function remove_rules(): void {
		$htaccess = self::home_path() . '.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			return;
		}
		$content = (string) file_get_contents( $htaccess );
		$content = self::strip_block( $content );
		file_put_contents( $htaccess, $content, LOCK_EX );
	}

	public static function block_exists(): bool {
		$htaccess = self::home_path() . '.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			return false;
		}
		return str_contains( (string) file_get_contents( $htaccess ), self::begin_marker() );
	}

	/**
	 * Write (or repair) the .htaccess inside the cache directory.
	 *
	 * The cache directory must be web-accessible so Apache can serve static files
	 * from it directly via mod_rewrite. A blanket "Deny from all" (which WordPress
	 * security plugins often drop into unknown wp-content subdirectories) breaks
	 * that completely — and so does a blanket "Require all denied" on the
	 * pre-compressed variants, because Apache applies directory-level authz to
	 * internal subrequests just as it does to direct requests. So we instead
	 * explicitly grant access to the cached variants, which restores serving on
	 * hosting configurations whose defaults deny access in wp-content subdirs.
	 */
	public static function write_cache_htaccess(): bool {
		$cache_dir = Cyclone_Options::get_cache_dir();
		if ( ! is_dir( $cache_dir ) ) {
			return false;
		}

		$path    = $cache_dir . '/.htaccess';
		$content = "# Managed by Cyclone Static — do not edit manually.\n"
			. "# Grant Apache permission to serve the cached HTML and its pre-compressed\n"
			. "# variants. Some managed hosts default to denying access under wp-content,\n"
			. "# which blocks internal rewrites from the root .htaccess and breaks the cache.\n"
			. "<FilesMatch \"index\\.html(\\.gz|\\.br)?$\">\n"
			. "    Require all granted\n"
			. "</FilesMatch>\n"
			. "\n"
			. "# Force text/html and declare the Content-Encoding on the pre-compressed\n"
			. "# variants. AddEncoding is set during mod_mime's type_checker phase, which\n"
			. "# runs BEFORE the output filter chain — that ordering is load-bearing on\n"
			. "# hosts with mod_brotli enabled globally: if Content-Encoding isn't set\n"
			. "# before mod_brotli runs, mod_brotli sees the response as uncompressed\n"
			. "# and brotli-compresses the already-gzipped body, producing br(gzip(html))\n"
			. "# that browsers reject with ERR_CONTENT_DECODING_FAILED. ForceType is also\n"
			. "# file-scoped here so mod_mime doesn't downgrade the Content-Type to\n"
			. "# application/gzip based on the .gz extension, which on some mobile CDN\n"
			. "# paths caused browsers to offer the response as a \"download.tgz\" archive.\n"
			. "<IfModule mod_mime.c>\n"
			. "    <FilesMatch \"\\.html\\.gz$\">\n"
			. "        ForceType text/html\n"
			. "    </FilesMatch>\n"
			. "    <FilesMatch \"\\.html\\.br$\">\n"
			. "        ForceType text/html\n"
			. "    </FilesMatch>\n"
			. "    AddEncoding gzip .gz\n"
			. "    AddEncoding br .br\n"
			. "</IfModule>\n"
			. "\n"
			. "# Belt-and-suspenders: mod_headers also sets Content-Encoding/Vary so the\n"
			. "# response is correct even on rare hosts where AddEncoding in a sub-scope\n"
			. "# doesn't override an inherited RemoveEncoding. Both paths emit the same\n"
			. "# value, so the headers aren't duplicated.\n"
			. "<IfModule mod_headers.c>\n"
			. "    <FilesMatch \"\\.html\\.gz$\">\n"
			. "        Header set Content-Encoding gzip\n"
			. "        Header set Vary Accept-Encoding\n"
			. "    </FilesMatch>\n"
			. "    <FilesMatch \"\\.html\\.br$\">\n"
			. "        Header set Content-Encoding br\n"
			. "        Header set Vary Accept-Encoding\n"
			. "    </FilesMatch>\n"
			. "</IfModule>\n";

		return (bool) file_put_contents( $path, $content, LOCK_EX );
	}

	/**
	 * Verify the cache-directory .htaccess is correct and repair it if not.
	 * Called on plugins_loaded so any external overwrite (Wordfence, etc.) is
	 * corrected on the next admin or front-end request.
	 */
	public static function ensure_cache_htaccess(): void {
		// Rate-limit: skip the file-system check if we recently verified it.
		// The transient is cleared on plugin activation/deactivation so any
		// security plugin that overwrites our file triggers a re-check promptly.
		if ( get_transient( 'cyclone_cache_htaccess_ok' ) ) {
			return;
		}

		$cache_dir = Cyclone_Options::get_cache_dir();
		if ( ! is_dir( $cache_dir ) ) {
			return;
		}

		$path = $cache_dir . '/.htaccess';

		if ( ! file_exists( $path ) ) {
			self::write_cache_htaccess();
		} else {
			$content = (string) file_get_contents( $path );

			// Repair if a security plugin has replaced our file with a blanket deny,
			// if the FilesMatch block is missing, if this is the pre-1.1.31 version
			// whose "Require all denied" on .gz/.br blocked internal subrequests, if
			// this is the 1.1.31 version that lacks ForceType/Header directives, or
			// if this is the 1.1.32 version missing AddEncoding — without AddEncoding
			// the encoding is only declared after the output filter chain runs, so
			// mod_brotli can re-compress the already-gzipped body and browsers reject
			// the response with ERR_CONTENT_DECODING_FAILED.
			if (
				str_contains( $content, 'Deny from all' )
				|| str_contains( $content, 'Require all denied' )
				|| ! str_contains( $content, '<FilesMatch' )
				|| ! str_contains( $content, 'ForceType' )
				|| ! str_contains( $content, 'AddEncoding' )
			) {
				self::write_cache_htaccess();
			}
		}

		set_transient( 'cyclone_cache_htaccess_ok', 1, 6 * HOUR_IN_SECONDS );
	}

	public static function bust_cache_htaccess_transient(): void {
		delete_transient( 'cyclone_cache_htaccess_ok' );
	}

	public static function is_file_writable( string $path = '' ): bool {
		if ( $path === '' ) {
			$path = self::home_path() . '.htaccess';
		}
		return wp_is_writable( $path ) || ( ! file_exists( $path ) && wp_is_writable( self::home_path() ) );
	}

	private static function home_path(): string {
		if ( function_exists( 'get_home_path' ) ) {
			return get_home_path();
		}
		return ABSPATH;
	}

	private static function strip_block( string $content ): string {
		$pattern = '/\n?' . preg_quote( self::begin_marker(), '/' ) . '.*?' . preg_quote( self::end_marker(), '/' ) . '\n?/s';
		return preg_replace( $pattern, '', $content ) ?? $content;
	}

	/**
	 * Build the .htaccess rewrite rules for the current installation.
	 *
	 * Handles both root installs (WP at /) and subdirectory installs (WP at /blog/).
	 * The cache path relative to DOCUMENT_ROOT is computed at rule-generation time
	 * and embedded literally, so the rules are self-contained.
	 */
	public static function get_rules(): string {
		$cache_dir = Cyclone_Options::get_cache_dir();

		// Compute cache dir path relative to Apache's DOCUMENT_ROOT
		$doc_root  = rtrim( sanitize_text_field( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ?? '' ) ), '/\\' );
		if ( $doc_root !== '' && str_starts_with( $cache_dir, $doc_root ) ) {
			$cache_rel = ltrim( substr( $cache_dir, strlen( $doc_root ) ), '/\\' );
		} else {
			// Fallback: compute relative to ABSPATH (works when DOCUMENT_ROOT isn't set)
			$cache_rel = ltrim( str_replace( rtrim( self::home_path(), '/' ), '', $cache_dir ), '/\\' );
		}

		// WP home path prefix, e.g. '' for root installs, 'blog' for /blog/ installs
		$home_path = trim( wp_parse_url( home_url(), PHP_URL_PATH ) ?? '', '/' );

		// Build exclusion conditions (negative RewriteCond, not pass-through RewriteRule lines).
		// Pass-through rules using [L] cause mod_rewrite restart loops in .htaccess context,
		// which prevents the WordPress block from ever running (breaks REST API, permalinks).
		$excluded   = (array) Cyclone_Options::get( 'excluded_patterns', [] );
		$excl_conds = '';
		foreach ( $excluded as $pattern ) {
			$pattern = trim( $pattern );
			if ( $pattern === '' ) {
				continue;
			}
			$prefix      = $home_path ? "/{$home_path}/" : '/';
			$escaped     = str_replace( ' ', '\\ ', $pattern );
			$excl_conds .= "RewriteCond %{REQUEST_URI} !^{$prefix}{$escaped} [NC]\n";
		}

		$block_xmlrpc = Cyclone_Options::get( 'block_xmlrpc', true )
			? "# Block xmlrpc.php (common attack vector)\nRewriteRule ^xmlrpc\\.php$ - [F,L]\n\n"
			: '';

		// WordPress system paths — excluded via negative condition so no [L] restart occurs.
		$wp_sys = 'wp-(admin|login\\.php|cron\\.php|signup\\.php|activate\\.php|json|app\\.php|content|includes)';

		// All skip conditions ANDed together. The serve rule only fires when every condition
		// passes. If any condition fails (logged-in user, POST, query string, WP path, no
		// cached file), the rule is simply skipped and Apache falls through to the WordPress
		// block naturally — no restart loop.
		// For subdomain multisite subsites, scope rules to this site's hostname so
		// multiple subsites sharing the same document root don't serve each other's cache.
		$host_cond = '';
		if ( is_multisite() && ! is_main_site() && defined( 'SUBDOMAIN_INSTALL' ) && SUBDOMAIN_INSTALL ) {
			$host      = preg_quote( (string) wp_parse_url( home_url(), PHP_URL_HOST ), '/' );
			$host_cond = "RewriteCond %{HTTP_HOST} ^{$host}$ [NC]\n";
		}

		$skip_conds = $host_cond
			. "RewriteCond %{HTTP:X-Cyclone-Internal} !^1$\n"
			. "RewriteCond %{HTTP_COOKIE} !wordpress_logged_in_ [NC]\n"
			. "RewriteCond %{HTTP_COOKIE} !comment_author_ [NC]\n"
			. "RewriteCond %{REQUEST_METHOD} !^POST$ [NC]\n"
			. "RewriteCond %{QUERY_STRING} ^$\n"
			. "RewriteCond %{REQUEST_URI} !^/{$wp_sys} [NC]\n"
			. $excl_conds;

		// Build the static-file-serve rules.
		// Priority order: Brotli (.br) → gzip (.gz) → uncompressed (.html).
		// E=CYCLONE_BR:1 / E=CYCLONE_GZ:1 / E=CYCLONE_HTML:1 select the Cache-Control and
		// Content-Encoding headers emitted by the mod_headers block below.
		// E=no-gzip:1 prevents mod_deflate from double-compressing an already-compressed file.
		if ( $home_path === '' ) {
			$serve = "# Pre-compressed Brotli (best ratio; served directly when available)\n"
				. "RewriteCond %{HTTP:Accept-Encoding} br\n"
				. $skip_conds
				. "RewriteCond %{DOCUMENT_ROOT}/{$cache_rel}%{REQUEST_URI}index.html.br -f\n"
				. "RewriteRule .* /{$cache_rel}%{REQUEST_URI}index.html.br [END,T=text/html,E=CYCLONE_BR:1,E=no-gzip:1]\n\n"
				. "# Pre-compressed gzip (served directly — browser decompresses, zero server CPU)\n"
				. "RewriteCond %{HTTP:Accept-Encoding} gzip\n"
				. $skip_conds
				. "RewriteCond %{DOCUMENT_ROOT}/{$cache_rel}%{REQUEST_URI}index.html.gz -f\n"
				. "RewriteRule .* /{$cache_rel}%{REQUEST_URI}index.html.gz [END,T=text/html,E=CYCLONE_GZ:1,E=no-gzip:1]\n\n"
				. "# Uncompressed fallback\n"
				. $skip_conds
				. "RewriteCond %{DOCUMENT_ROOT}/{$cache_rel}%{REQUEST_URI}index.html -f\n"
				. "RewriteRule .* /{$cache_rel}%{REQUEST_URI}index.html [END,T=text/html,E=CYCLONE_HTML:1]\n";
		} else {
			$serve = "# Serve cached home page (Brotli)\n"
				. "RewriteCond %{HTTP:Accept-Encoding} br\n"
				. $skip_conds
				. "RewriteCond %{DOCUMENT_ROOT}/{$cache_rel}/index.html.br -f\n"
				. "RewriteRule ^{$home_path}/$ /{$cache_rel}/index.html.br [END,T=text/html,E=CYCLONE_BR:1,E=no-gzip:1]\n\n"
				. "# Serve cached home page (gzip)\n"
				. "RewriteCond %{HTTP:Accept-Encoding} gzip\n"
				. $skip_conds
				. "RewriteCond %{DOCUMENT_ROOT}/{$cache_rel}/index.html.gz -f\n"
				. "RewriteRule ^{$home_path}/$ /{$cache_rel}/index.html.gz [END,T=text/html,E=CYCLONE_GZ:1,E=no-gzip:1]\n\n"
				. "# Serve cached home page (uncompressed)\n"
				. $skip_conds
				. "RewriteCond %{DOCUMENT_ROOT}/{$cache_rel}/index.html -f\n"
				. "RewriteRule ^{$home_path}/$ /{$cache_rel}/index.html [END,T=text/html,E=CYCLONE_HTML:1]\n\n"
				. "# Serve cached sub-pages (Brotli)\n"
				. "RewriteCond %{HTTP:Accept-Encoding} br\n"
				. $skip_conds
				. "RewriteCond %{REQUEST_URI} ^/{$home_path}/(.+/)$\n"
				. "RewriteCond %{DOCUMENT_ROOT}/{$cache_rel}/%1index.html.br -f\n"
				. "RewriteRule ^{$home_path}/(.+/)$ /{$cache_rel}/\$1index.html.br [END,T=text/html,E=CYCLONE_BR:1,E=no-gzip:1]\n\n"
				. "# Serve cached sub-pages (gzip)\n"
				. "RewriteCond %{HTTP:Accept-Encoding} gzip\n"
				. $skip_conds
				. "RewriteCond %{REQUEST_URI} ^/{$home_path}/(.+/)$\n"
				. "RewriteCond %{DOCUMENT_ROOT}/{$cache_rel}/%1index.html.gz -f\n"
				. "RewriteRule ^{$home_path}/(.+/)$ /{$cache_rel}/\$1index.html.gz [END,T=text/html,E=CYCLONE_GZ:1,E=no-gzip:1]\n\n"
				. "# Serve cached sub-pages (uncompressed)\n"
				. $skip_conds
				. "RewriteCond %{REQUEST_URI} ^/{$home_path}/(.+/)$\n"
				. "RewriteCond %{DOCUMENT_ROOT}/{$cache_rel}/%1index.html -f\n"
				. "RewriteRule ^{$home_path}/(.+/)$ /{$cache_rel}/\$1index.html [END,T=text/html,E=CYCLONE_HTML:1]\n";
		}

		$mime_types = "<IfModule mod_mime.c>\n"
			. "    # Modern image formats — ensure correct Content-Type when served by Apache\n"
			. "    AddType image/avif .avif\n"
			. "    AddType image/avif-sequence .avifs\n"
			. "    AddType image/webp .webp\n"
			. "    AddType font/woff2 .woff2\n"
			. "    # Prevent Apache adding a second Content-Encoding header from the .gz extension\n"
			. "    RemoveEncoding .gz\n"
			. "</IfModule>\n\n";

		$gz_headers = "<IfModule mod_headers.c>\n"
			. "    # Encoding and caching headers for each cached-file variant\n"
			. "    Header set Content-Encoding br env=CYCLONE_BR\n"
			. "    Header set Vary Accept-Encoding env=CYCLONE_BR\n"
			. "    Header set Cache-Control \"public, max-age=31536000, immutable\" env=CYCLONE_BR\n"
			. "    Header set Content-Encoding gzip env=CYCLONE_GZ\n"
			. "    Header set Vary Accept-Encoding env=CYCLONE_GZ\n"
			. "    Header set Cache-Control \"public, max-age=31536000, immutable\" env=CYCLONE_GZ\n"
			. "    Header set Cache-Control \"public, max-age=3600\" env=CYCLONE_HTML\n"
			. "</IfModule>\n\n";

		return $mime_types
			. "<IfModule mod_rewrite.c>\n"
			. "RewriteEngine On\n\n"
			. "# Already in the cache directory — stop all rewrite processing immediately (END,\n"
			. "# not L, so the engine never restarts and the WordPress block can't interfere).\n"
			. "RewriteRule ^{$cache_rel} - [END]\n\n"
			. $block_xmlrpc
			. "# --- Cyclone Static: serve cached files ---\n\n"
			. $serve
			. "</IfModule>\n\n"
			. $gz_headers;
	}
}
