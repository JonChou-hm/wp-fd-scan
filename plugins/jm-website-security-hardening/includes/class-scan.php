<?php
/**
 * Visits public content so the browser can fill the notes log.
 *
 * @package Jmwsh
 * @since   1.0.0
 */

namespace Jmwsh;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds a short list of front-end addresses and serves the visit actions.
 *
 * @since 1.0.0
 */
class Scan {

	/**
	 * Returns the addresses to open, one Ajax step at a time in the browser.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function queue(): void {
		self::authorize();

		$urls = self::addresses();

		if ( array() !== $urls ) {
			Reports::pause_rate_limit();
			Reports::collapse_images();
		}

		wp_send_json_success(
			array(
				'urls' => $urls,
			)
		);
	}

	/**
	 * Returns the notes markup after one visit.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function log(): void {
		self::authorize();
		Reports::pause_rate_limit();

		$url = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorize() checked the visit nonce.

		if ( self::is_visit_url( $url ) ) {
			wp_remote_get(
				$url,
				array(
					'timeout'     => 20,
					'redirection' => 2,
					'sslverify'   => self::verify_ssl( $url ),
				)
			);
		}

		wp_send_json_success(
			array(
				'html' => Admin::notes_html(),
			)
		);
	}

	/**
	 * Ends a visit and restores the report rate limit.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function stop(): void {
		self::authorize();
		Reports::resume_rate_limit();
		wp_send_json_success();
	}

	/**
	 * Loads every image immediately, only while a visit is open.
	 *
	 * Lazy images do not start a request inside the hidden frame, so the
	 * browser would never report them. Normal page views are unchanged.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function prepare_visit(): void {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}

		// This flag only selects a page opened by the visit. The open visit is what allows it.
		$probe = isset( $_GET['jmwsh_probe'] ) ? sanitize_text_field( wp_unslash( $_GET['jmwsh_probe'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( '' === $probe || ! get_transient( 'jmwsh_scan_open' ) ) {
			return;
		}

		add_filter( 'wp_lazy_loading_enabled', array( self::class, 'skip_lazy_images' ), 99, 2 );
		add_filter( 'jmwsh_headers', array( self::class, 'immediate_reports' ) );
		add_action( 'template_redirect', array( self::class, 'buffer_eager_images' ), 0 );
	}

	/**
	 * Asks the browser to report at once.
	 *
	 * The newer reporting headers are sent in a batch, and that batch is
	 * dropped when the hidden frame moves on to the next page.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $headers Header names and values.
	 * @return mixed
	 */
	public static function immediate_reports( $headers ) {
		if ( ! is_array( $headers ) ) {
			return $headers;
		}

		unset( $headers['Report-To'], $headers['Reporting-Endpoints'] );

		foreach ( $headers as $name => $value ) {
			if ( ! is_string( $name ) || ! is_string( $value ) || ! str_contains( $name, 'Content-Security-Policy' ) ) {
				continue;
			}

			$policy           = preg_replace( '/;?\s*report-to\s+jmwsh\b/', '', $value );
			$headers[ $name ] = is_string( $policy ) ? trim( $policy, " \t;" ) : $value;
		}

		return $headers;
	}

	/**
	 * Stops WordPress from adding lazy loading to images during a visit.
	 *
	 * @since 1.0.0
	 *
	 * @param bool   $enabled  Whether lazy loading is enabled.
	 * @param string $tag_name Element name.
	 * @return bool
	 */
	public static function skip_lazy_images( $enabled, $tag_name ) {
		if ( 'img' === $tag_name ) {
			return false;
		}

		return $enabled;
	}

	/**
	 * Rewrites image tags that were already saved with lazy loading.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function buffer_eager_images(): void {
		ob_start( array( self::class, 'replace_lazy_images' ) );
	}

	/**
	 * Turns loading="lazy" into loading="eager" on image tags.
	 *
	 * @since 1.0.0
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public static function replace_lazy_images( $html ) {
		if ( ! is_string( $html ) ) {
			return '';
		}

		self::record_blocked_resources( $html );

		if ( ! str_contains( $html, '<img' ) ) {
			return $html;
		}

		$updated = preg_replace_callback(
			'/<img\b[^>]*>/i',
			array( self::class, 'eager_image_tag' ),
			$html
		);

		return is_string( $updated ) ? $updated : $html;
	}

	/**
	 * One image tag, with lazy loading removed.
	 *
	 * @since 1.0.0
	 *
	 * @param array $matches Regular expression matches.
	 * @return string
	 */
	private static function eager_image_tag( array $matches ): string {
		$tag = preg_replace( '/\sloading\s*=\s*(?:(["\'])lazy\1|lazy)\b/i', ' loading="eager"', $matches[0] );

		return is_string( $tag ) ? $tag : $matches[0];
	}

	/**
	 * Writes a note for every address in the page that the policy would block.
	 *
	 * A hidden frame often never delivers the browser's own report, so the
	 * visit reads the document and stores the same kind of note.
	 *
	 * @since 1.0.0
	 *
	 * @param string $html Page HTML.
	 * @return void
	 */
	private static function record_blocked_resources( string $html ): void {
		if ( ! Reports::allow_browser_report() || ! str_contains( $html, '<' ) ) {
			return;
		}

		$policy = self::policy_map();

		if ( array() === $policy ) {
			return;
		}

		$document = self::document_url();
		$seen     = array();
		$stored   = 0;

		foreach ( self::resource_requests( $html ) as $request ) {
			$url = self::absolute_url( $request['url'], $document );
			$key = self::request_identity( $request['directive'], $url );

			if ( '' === $url || isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = true;

			if ( self::is_allowed( $request['directive'], $url, $policy ) ) {
				continue;
			}

			Reports::note( $request['directive'], $url, $document );
			++$stored;

			if ( $stored >= 20 ) {
				break;
			}
		}
	}

	/**
	 * Identity of one request. Image sizes of the same file count once.
	 *
	 * @since 1.0.0
	 *
	 * @param string $directive CSP directive.
	 * @param string $url       Absolute address.
	 * @return string
	 */
	private static function request_identity( string $directive, string $url ): string {
		if ( 'img-src' !== $directive ) {
			return $directive . ' ' . $url;
		}

		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return $directive . ' ' . $url;
		}

		$identity = strtolower( (string) ( $parts['scheme'] ?? 'https' ) ) . '://' . strtolower( (string) $parts['host'] );

		if ( isset( $parts['port'] ) ) {
			$identity .= ':' . (int) $parts['port'];
		}

		return $directive . ' ' . $identity . (string) ( $parts['path'] ?? '/' );
	}

	/**
	 * Active policy, split into directives.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string[]>
	 */
	private static function policy_map(): array {
		$headers = Headers::build( Settings::get() );
		$policy  = '';

		if ( isset( $headers['Content-Security-Policy'] ) && is_string( $headers['Content-Security-Policy'] ) ) {
			$policy = $headers['Content-Security-Policy'];
		} elseif ( isset( $headers['Content-Security-Policy-Report-Only'] ) && is_string( $headers['Content-Security-Policy-Report-Only'] ) ) {
			$policy = $headers['Content-Security-Policy-Report-Only'];
		}

		$map = array();

		foreach ( explode( ';', $policy ) as $part ) {
			$bits = preg_split( '/\s+/', trim( $part ) );

			if ( ! is_array( $bits ) || count( $bits ) < 2 ) {
				continue;
			}

			$name = strtolower( (string) array_shift( $bits ) );

			if ( preg_match( '/^[a-z0-9-]+$/', $name ) ) {
				$map[ $name ] = $bits;
			}
		}

		return $map;
	}

	/**
	 * Addresses the document asks the browser to load.
	 *
	 * @since 1.0.0
	 *
	 * @param string $html Page HTML.
	 * @return array<int, array{directive: string, url: string}>
	 */
	private static function resource_requests( string $html ): array {
		$requests = array();

		if ( preg_match_all( '/<(img|script|iframe|video|audio|source|form|link)\b[^>]*>/i', $html, $tags, PREG_SET_ORDER ) ) {
			foreach ( $tags as $tag ) {
				$element = strtolower( $tag[1] );
				$markup  = $tag[0];

				if ( 'link' === $element ) {
					$directive = self::link_directive( $markup );
					$url       = self::attribute( $markup, 'href' );

					if ( '' !== $directive && '' !== $url ) {
						$requests[] = array(
							'directive' => $directive,
							'url'       => $url,
						);
					}

					continue;
				}

				$directive = self::element_directive( $element );
				$names     = ( 'form' === $element ) ? array( 'action' ) : array( 'src' );

				foreach ( $names as $name ) {
					$url = self::attribute( $markup, $name );

					if ( '' !== $url ) {
						$requests[] = array(
							'directive' => $directive,
							'url'       => $url,
						);
					}
				}

				if ( 'img' === $element || 'source' === $element ) {
					foreach ( self::srcset_urls( self::attribute( $markup, 'srcset' ) ) as $url ) {
						$requests[] = array(
							'directive' => 'source' === $element ? 'media-src' : 'img-src',
							'url'       => $url,
						);
					}
				}
			}
		}

		if ( preg_match_all( '/url\(\s*(["\']?)(.*?)\1\s*\)/i', $html, $urls, PREG_SET_ORDER ) ) {
			foreach ( $urls as $match ) {
				$directive = self::file_directive( $match[2] );

				if ( '' === $directive ) {
					continue;
				}

				$requests[] = array(
					'directive' => $directive,
					'url'       => $match[2],
				);
			}
		}

		return $requests;
	}

	/**
	 * Directive that covers one element.
	 *
	 * @since 1.0.0
	 *
	 * @param string $element Element name.
	 * @return string
	 */
	private static function element_directive( string $element ): string {
		if ( 'script' === $element ) {
			return 'script-src';
		}

		if ( 'iframe' === $element ) {
			return 'frame-src';
		}

		if ( 'form' === $element ) {
			return 'form-action';
		}

		if ( 'video' === $element || 'audio' === $element || 'source' === $element ) {
			return 'media-src';
		}

		return 'img-src';
	}

	/**
	 * Directive for a link, or an empty string when the link is not a resource.
	 *
	 * @since 1.0.0
	 *
	 * @param string $tag Link tag.
	 * @return string
	 */
	private static function link_directive( string $tag ): string {
		$rel = strtolower( self::attribute( $tag, 'rel' ) );

		if ( str_contains( $rel, 'stylesheet' ) ) {
			return 'style-src';
		}

		if ( str_contains( $rel, 'icon' ) ) {
			return 'img-src';
		}

		if ( ! str_contains( $rel, 'preload' ) ) {
			return '';
		}

		$as = strtolower( self::attribute( $tag, 'as' ) );

		if ( 'script' === $as ) {
			return 'script-src';
		}

		if ( 'style' === $as ) {
			return 'style-src';
		}

		if ( 'font' === $as ) {
			return 'font-src';
		}

		if ( 'image' === $as ) {
			return 'img-src';
		}

		if ( 'fetch' === $as ) {
			return 'connect-src';
		}

		return '';
	}

	/**
	 * Directive for an address used inside CSS.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url Address inside url().
	 * @return string
	 */
	private static function file_directive( string $url ): string {
		$path = strtolower( (string) wp_parse_url( $url, PHP_URL_PATH ) );

		if ( preg_match( '/\.(woff2?|ttf|otf|eot)$/', $path ) ) {
			return 'font-src';
		}

		if ( preg_match( '/\.(png|jpe?g|gif|webp|svg|avif|ico|bmp)$/', $path ) ) {
			return 'img-src';
		}

		if ( str_starts_with( strtolower( $url ), 'data:image/' ) ) {
			return 'img-src';
		}

		if ( str_starts_with( strtolower( $url ), 'data:font/' ) || str_contains( strtolower( $url ), 'font/woff' ) ) {
			return 'font-src';
		}

		return '';
	}

	/**
	 * Whether one policy source list allows an address.
	 *
	 * @since 1.0.0
	 *
	 * @param string                   $directive Directive name.
	 * @param string                   $url       Absolute address.
	 * @param array<string, string[]> $policy    Directives from the active policy.
	 * @return bool
	 */
	private static function is_allowed( string $directive, string $url, array $policy ): bool {
		$tokens = $policy[ $directive ] ?? ( $policy['default-src'] ?? array( "'none'" ) );

		if ( in_array( '*', $tokens, true ) ) {
			return true;
		}

		foreach ( $tokens as $token ) {
			if ( self::token_allows( $token, $url ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether one source expression allows an address.
	 *
	 * @since 1.0.0
	 *
	 * @param string $token Source expression.
	 * @param string $url   Absolute address.
	 * @return bool
	 */
	private static function token_allows( string $token, string $url ): bool {
		if ( "'self'" === $token ) {
			return self::same_origin( $url );
		}

		if ( str_starts_with( $token, "'" ) || "'none'" === $token ) {
			return false;
		}

		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );

		if ( str_ends_with( $token, ':' ) && ! str_contains( $token, '/' ) ) {
			return $scheme === strtolower( rtrim( $token, ':' ) );
		}

		return self::host_source_allows( $token, $url );
	}

	/**
	 * Whether an address is this site, including the port.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url Absolute address.
	 * @return bool
	 */
	private static function same_origin( string $url ): bool {
		foreach ( array( home_url(), site_url() ) as $origin ) {
			$parts = wp_parse_url( $origin );

			if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
				continue;
			}

			$bare = $parts['scheme'] . '://' . $parts['host'];

			if ( isset( $parts['port'] ) ) {
				$bare .= ':' . (int) $parts['port'];
			}

			if ( self::host_source_allows( $bare, $url ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a host source allows an address.
	 *
	 * @since 1.0.0
	 *
	 * @param string $source Host source, including its scheme.
	 * @param string $url    Absolute address.
	 * @return bool
	 */
	private static function host_source_allows( string $source, string $url ): bool {
		$allowed = wp_parse_url( $source );
		$part    = wp_parse_url( $url );

		if ( ! is_array( $allowed ) || ! is_array( $part ) || empty( $allowed['host'] ) || empty( $part['host'] ) ) {
			return false;
		}

		$allowed_scheme = strtolower( (string) ( $allowed['scheme'] ?? '' ) );
		$url_scheme     = strtolower( (string) ( $part['scheme'] ?? '' ) );

		if ( '' === $allowed_scheme || $allowed_scheme !== $url_scheme ) {
			return false;
		}

		$pattern = strtolower( (string) $allowed['host'] );

		if ( ! Sources::host_matches( strtolower( (string) $part['host'] ), array( $pattern ) ) ) {
			return false;
		}

		$allowed_port = isset( $allowed['port'] ) ? (int) $allowed['port'] : self::origin_port( $allowed );

		if ( $allowed_port !== self::origin_port( $part ) ) {
			return false;
		}

		$path = isset( $allowed['path'] ) ? (string) $allowed['path'] : '';

		if ( '' !== $path && '/' !== $path ) {
			$url_path = isset( $part['path'] ) ? (string) $part['path'] : '/';

			if ( ! str_starts_with( $url_path, $path ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Port of a parsed address, including the scheme default.
	 *
	 * @since 1.0.0
	 *
	 * @param array $part Parsed address.
	 * @return int
	 */
	private static function origin_port( array $part ): int {
		if ( isset( $part['port'] ) ) {
			return (int) $part['port'];
		}

		return 'http' === strtolower( (string) ( $part['scheme'] ?? '' ) ) ? 80 : 443;
	}

	/**
	 * Page address without the visit flag.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private static function document_url(): string {
		$post_id = get_queried_object_id();

		if ( $post_id > 0 ) {
			$permalink = get_permalink( $post_id );

			if ( is_string( $permalink ) && '' !== $permalink ) {
				return $permalink;
			}
		}

		$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';

		return esc_url_raw( set_url_scheme( 'http://' . $host . remove_query_arg( 'jmwsh_probe', $uri ) ) );
	}

	/**
	 * Turns a document-relative address into an absolute one.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url      Address from the document.
	 * @param string $document Page address.
	 * @return string
	 */
	private static function absolute_url( string $url, string $document ): string {
		$url = trim( html_entity_decode( $url, ENT_QUOTES ) );

		if ( '' === $url || str_starts_with( $url, '#' ) || preg_match( '/^(?:javascript|mailto|tel):/i', $url ) ) {
			return '';
		}

		if ( preg_match( '#^(?:https?:|data:|blob:)#i', $url ) ) {
			return $url;
		}

		$origin = wp_parse_url( $document );

		if ( ! is_array( $origin ) || empty( $origin['scheme'] ) || empty( $origin['host'] ) ) {
			return '';
		}

		$root = $origin['scheme'] . '://' . $origin['host'];

		if ( isset( $origin['port'] ) ) {
			$root .= ':' . (int) $origin['port'];
		}

		if ( str_starts_with( $url, '//' ) ) {
			return $origin['scheme'] . ':' . $url;
		}

		if ( str_starts_with( $url, '/' ) ) {
			return $root . $url;
		}

		$path = isset( $origin['path'] ) ? (string) $origin['path'] : '/';
		$dir  = substr( $path, 0, (int) strrpos( $path . '/', '/' ) );

		return $root . $dir . '/' . $url;
	}

	/**
	 * Addresses listed in a srcset attribute.
	 *
	 * @since 1.0.0
	 *
	 * @param string $srcset srcset value.
	 * @return string[]
	 */
	private static function srcset_urls( string $srcset ): array {
		$urls = array();

		foreach ( explode( ',', $srcset ) as $candidate ) {
			$bits = preg_split( '/\s+/', trim( $candidate ) );

			if ( is_array( $bits ) && isset( $bits[0] ) && '' !== $bits[0] ) {
				$urls[] = $bits[0];
			}
		}

		return $urls;
	}

	/**
	 * One attribute value, or an empty string.
	 *
	 * @since 1.0.0
	 *
	 * @param string $tag  Element markup.
	 * @param string $name Attribute name.
	 * @return string
	 */
	private static function attribute( string $tag, string $name ): string {
		$pattern = '/\s' . preg_quote( $name, '/' ) . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i';

		if ( ! preg_match( $pattern, $tag, $matches ) ) {
			return '';
		}

		return html_entity_decode( $matches[1] . $matches[2] . $matches[3], ENT_QUOTES );
	}

	/**
	 * Whether this address belongs to the visit and to this site.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url Address posted by the visit.
	 * @return bool
	 */
	private static function is_visit_url( string $url ): bool {
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return false;
		}

		$host = wp_parse_url( $url, PHP_URL_HOST );

		if ( ! is_string( $host ) || ! in_array( strtolower( $host ), Sources::site_hosts(), true ) ) {
			return false;
		}

		$query = array();
		$raw   = wp_parse_url( $url, PHP_URL_QUERY );

		if ( is_string( $raw ) ) {
			parse_str( $raw, $query );
		}

		return isset( $query['jmwsh_probe'] ) && '' !== (string) $query['jmwsh_probe'];
	}

	/**
	 * Local HTTPS certificates are not public, so they cannot be verified.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url Address to open.
	 * @return bool
	 */
	private static function verify_ssl( string $url ): bool {
		$host = wp_parse_url( $url, PHP_URL_HOST );

		if ( ! is_string( $host ) ) {
			return true;
		}

		$host = strtolower( $host );

		return ! in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true );
	}

	/**
	 * Requires a logged-in administrator and a valid nonce.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private static function authorize(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You are not allowed to do this.', 'jm-website-security-hardening' ),
				),
				403
			);
		}

		check_ajax_referer( 'jmwsh_scan', 'nonce' );
	}

	/**
	 * Every published page, the latest post, and the latest public item of each other type.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	private static function addresses(): array {
		$urls = array();
		$seen = array();

		foreach ( self::published_ids( 'page' ) as $page_id ) {
			self::add_url( $urls, $seen, $page_id );
		}

		$posts = self::published_ids( 'post', 1 );

		if ( isset( $posts[0] ) ) {
			self::add_url( $urls, $seen, $posts[0] );
		}

		$types = get_post_types(
			array(
				'publicly_queryable' => true,
			),
			'names'
		);

		if ( ! is_array( $types ) ) {
			return $urls;
		}

		unset( $types['page'], $types['post'], $types['attachment'] );
		$types = array_values( $types );
		sort( $types, SORT_STRING );

		foreach ( $types as $type ) {
			$latest = self::published_ids( $type, 1 );

			if ( isset( $latest[0] ) ) {
				self::add_url( $urls, $seen, $latest[0] );
			}
		}

		return $urls;
	}

	/**
	 * Published IDs for one post type.
	 *
	 * Pages are returned in full, in batches. Every other type asks only for the latest item.
	 *
	 * @since 1.0.0
	 *
	 * @param string $post_type Post type name.
	 * @param int    $limit     Maximum rows, or 0 for every published page.
	 * @return int[]
	 */
	private static function published_ids( string $post_type, int $limit = 0 ): array {
		$ids   = array();
		$paged = 1;
		$batch = $limit > 0 ? $limit : 100;
		$query = array(
			'post_type'              => $post_type,
			'post_status'            => 'publish',
			'posts_per_page'         => $batch,
			'paged'                  => $paged,
			'fields'                 => 'ids',
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		if ( $limit > 0 ) {
			$query['orderby'] = 'date';
			$query['order']   = 'DESC';
		} else {
			$query['orderby'] = array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			);
		}

		do {
			$query['paged'] = $paged;
			$found          = get_posts( $query );

			if ( ! is_array( $found ) || array() === $found ) {
				break;
			}

			foreach ( $found as $post_id ) {
				$ids[] = (int) $post_id;
			}

			++$paged;
		} while ( 0 === $limit && count( $found ) === $batch );

		return $ids;
	}

	/**
	 * Appends one front-end address when it belongs to this site.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $urls    Collected addresses.
	 * @param array    $seen    Addresses already collected, without the probe argument.
	 * @param int      $post_id Post ID.
	 * @return void
	 */
	private static function add_url( array &$urls, array &$seen, int $post_id ): void {
		$url = get_permalink( $post_id );

		if ( ! is_string( $url ) || '' === $url ) {
			return;
		}

		$host = wp_parse_url( $url, PHP_URL_HOST );

		if ( ! is_string( $host ) || ! in_array( strtolower( $host ), Sources::site_hosts(), true ) ) {
			return;
		}

		$bare = remove_query_arg( 'jmwsh_probe', $url );

		if ( isset( $seen[ $bare ] ) ) {
			return;
		}

		$seen[ $bare ] = true;
		$urls[]        = esc_url_raw( add_query_arg( 'jmwsh_probe', (string) wp_rand( 100000, 999999 ), $url ) );
	}
}
