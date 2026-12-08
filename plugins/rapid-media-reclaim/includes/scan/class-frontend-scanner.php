<?php
/**
 * Bounded sitemap-led anonymous HTML and linked stylesheet coverage.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Scan;

use SafeMediaCleaner\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** A crawl supplements evidence; incomplete coverage never proves disuse. */
final class Frontend_Scanner implements Source_Scanner {
	/**
	 * Work units in the latest batch.
	 *
	 * @var int
	 */
	public $processed = 0;
	/**
	 * Generation identifier.
	 *
	 * @var int
	 */
	private $generation;
	/**
	 * Resolver.
	 *
	 * @var Url_Resolver
	 */
	private $resolver;
	/**
	 * Configure the scan generation.
	 *
	 * @param int $generation Generation identifier.
	 */
	public function __construct( int $generation ) {
		$this->generation = $generation;
		$this->resolver   = new Url_Resolver( $generation );
	}
	/**
	 * Id.
	 *
	 * @return string Phase identifier.
	 */
	public function id(): string {
		return 'frontend'; }
	/**
	 * Label.
	 *
	 * @return string Translated label.
	 */
	public function label(): string {
		return __( 'Anonymous public-page HTML (bounded crawl)', 'rapid-media-reclaim' ); }
	/**
	 * Is available.
	 *
	 * @return bool Explicitly opted in.
	 */
	public function is_available(): bool {
		return ! empty( Settings::get()['frontend_crawl'] ); }
	/**
	 * Option.
	 *
	 * @return string Generation-specific option.
	 */
	private function option(): string {
		return 'safe_media_cleaner_crawl_' . $this->generation; }
	/**
	 * Freeze a bounded inventory to make offset cursors resumable.
	 *
	 * @return array Coverage state (contains no response bodies).
	 * @throws \RuntimeException When the operation cannot safely complete.
	 */
	private function state(): array {
		$state = get_option( $this->option(), false );
		if ( is_array( $state ) ) {
			return $state; }
		$settings = Settings::get();
		$limit    = max( 1, min( 500, (int) ( $settings['crawl_limit'] ?? 100 ) ) );
		$query    = new \WP_Query(
			array(
				'post_type'           => array_values( get_post_types( array( 'public' => true ) ) ),
				'post_status'         => 'publish',
				'has_password'        => false,
				'posts_per_page'      => $limit + 1,
				'fields'              => 'ids',
				'orderby'             => 'ID',
				'order'               => 'ASC',
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
				'suppress_filters'    => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- The safety inventory must cover public pages in every language, independent of the admin locale.
			)
		);
		$state    = array(
			'ids'             => array_slice( $query->posts, 0, $limit ),
			'limited'         => count( $query->posts ) > $limit,
			'results'         => array(),
			'limit'           => $limit,
			'urls'            => array(),
			'sitemaps'        => array( home_url( '/wp-sitemap.xml' ), home_url( '/sitemap_index.xml' ) ),
			'visited'         => array(),
			'sitemap_failed'  => 0,
			'sitemap_skipped' => 0,
			'styles'          => array(),
			'style_results'   => array(),
			'external_styles' => 0,
		);
		if ( ! add_option( $this->option(), $state, '', false ) ) {
			$existing = get_option( $this->option(), false );
			if ( ! is_array( $existing ) ) {
				throw new \RuntimeException( __( 'Could not persist crawl inventory.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are data; REST JSON or the admin render boundary escapes output.
			return $existing;
		}
		return $state;
	}
	/**
	 * Total.
	 *
	 * @return int Frozen public-page work units.
	 */
	public function total(): int {
		$state = $this->state();
		return min( $state['limit'], count( $state['ids'] ) + count( $state['urls'] ?? array() ) ); }
	/**
	 * Reject query permalinks, alternate origins, credentials and ambiguous paths.
	 * No caller-controlled URL is ever accepted as a crawl source.
	 *
	 * @param string $url Candidate permalink.
	 * @return bool Same-origin HTTP(S) URL.
	 */
	public static function allowed_url( string $url ): bool {
		$home  = wp_parse_url( home_url( '/' ) );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $home ) || ! is_array( $parts ) || preg_match( '/[\\\\\x00-\x20\x7f]/', $url ) ) {
			return false; }
		foreach ( array( 'query', 'fragment', 'user', 'pass' ) as $key ) {
			if ( isset( $parts[ $key ] ) ) {
				return false; }
		}
		$path = rawurldecode( $parts['path'] ?? '/' );
		if ( preg_match( '~(?:^|/)(?:wp-admin|wp-login\.php|wp-json|xmlrpc\.php)(?:/|$)|(?:^|/)\.\.(?:/|$)~i', $path ) || preg_match( '/[\\\\\x00-\x20\x7f]/', $path ) ) {
			return false;
		}
		$scheme      = strtolower( $parts['scheme'] ?? '' );
		$home_scheme = strtolower( $home['scheme'] ?? '' );
		$port        = (int) ( $parts['port'] ?? ( 'https' === $scheme ? 443 : 80 ) );
		$home_port   = (int) ( $home['port'] ?? ( 'https' === $home_scheme ? 443 : 80 ) );
		return in_array( $scheme, array( 'http', 'https' ), true ) && $scheme === $home_scheme && strtolower( $parts['host'] ?? '' ) === strtolower( $home['host'] ?? '' ) && $port === $home_port;
	}
	/**
	 * Process at most one page per tick (five second network timeout).
	 *
	 * @param mixed         $cursor Offset cursor.
	 * @param int           $limit Batch limit.
	 * @param Ref_Collector $refs Evidence collector.
	 * @return int|null Next offset or completion.
	 * @throws \RuntimeException When the operation cannot safely complete.
	 */
	public function scan( $cursor, int $limit, Ref_Collector $refs ) {
		$this->processed = 0;
		$state           = $this->state();
		$offset          = max( 0, (int) $cursor );
		if ( $limit > 0 && ! empty( $state['sitemaps'] ) ) {
			$this->discover( $state );
			if ( empty( $state['sitemaps'] ) ) {
				$state['ids'] = array_values(
					array_filter(
						$state['ids'],
						static function ( $id ) use ( $state ) {
							return ! in_array( (string) get_permalink( $id ), $state['urls'], true );
						}
					)
				);
				$state['ids'] = array_slice( $state['ids'], 0, max( 0, $state['limit'] - count( $state['urls'] ) ) );
			}
			$this->save( $state );
			return $offset;
		}
		if ( $limit > 0 && ! empty( $state['styles'] ) ) {
			$this->scan_style( $state, $refs );
			$this->save( $state );
			return $offset;
		}
		$inventory = array_merge( $state['urls'] ?? array(), $state['ids'] );
		if ( $offset >= count( $inventory ) ) {
			return null; }
		if ( $limit < 1 ) {
			return $offset; }
		$entry = $inventory[ $offset ];
		$id    = is_int( $entry ) || ctype_digit( (string) $entry ) ? (int) $entry : (int) url_to_postid( $entry );
		$key   = is_string( $entry ) && ! ctype_digit( $entry ) ? $entry : $id;
		// A committed coverage result also makes replay after a cursor-write failure safe.
		if ( isset( $state['results'][ $key ] ) ) {
			$this->processed = 1;
			return $offset + 1 >= count( $inventory ) && empty( $state['styles'] ) ? null : $offset + 1;
		}
		$post   = get_post( $id );
		$url    = is_string( $entry ) && ! ctype_digit( $entry ) ? $entry : (string) get_permalink( $id );
		$result = 'skipped';
		if ( ( ! $id || ( $post && 'publish' === $post->post_status && '' === $post->post_password && is_post_type_viewable( $post->post_type ) ) ) && self::allowed_url( $url ) ) {
			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => 5,
					'redirection'         => 0,
					'limit_response_size' => 1048576,
					'cookies'             => array(),
					'headers'             => array(
						'Accept'        => 'text/html',
						'Cookie'        => '',
						'Authorization' => '',
					),
					'user-agent'          => 'Rapid Media Reclaim anonymous coverage crawler',
				)
			);
			$result   = 'failed';
			if ( ! is_wp_error( $response ) ) {
				$code = wp_remote_retrieve_response_code( $response );
				$body = wp_remote_retrieve_body( $response );
				$type = strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
				if ( 200 === $code && 0 === strpos( $type, 'text/html' ) && strlen( $body ) < 1048576 ) {
					$extracted = Extractor::extract_result( $body );
					$items     = array_values(
						array_filter(
							$extracted['refs'],
							static function ( $item ) {
								return 'url' === $item['match_type'];
							}
						)
					);
					if ( count( $items ) > 2000 ) {
						$state['limited'] = true;
						$items            = array_slice( $items, 0, 2000 );
					}
					$resolved = $this->resolver->resolve_many( $items );
					foreach ( $items as $index => $item ) {
						foreach ( $resolved[ $index ] as $attachment ) {
							$refs->add( $attachment, 'strong', 'frontend', $id, $url, __( 'Anonymous public HTML', 'rapid-media-reclaim' ), 'url' ); }
					}
					$this->queue_styles( $state, $body, $url, $id );
					// Evidence must be durable before the successful coverage marker.
					$refs->flush();
					// URLs found before an extraction limit still protect media, but the
					// page is reported as partially read, never as a successful check.
					$result = $extracted['complete'] ? 'success' : 'partial';
					if ( ! $extracted['complete'] ) {
						$state['limited'] = true;
					}
				}
			}
		}
		$state['results'][ $key ] = $result;
		update_option( $this->option(), $state, false );
		if ( get_option( $this->option() ) !== $state ) {
			throw new \RuntimeException( __( 'Could not persist crawl progress.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are data; REST JSON or the admin render boundary escapes output.
		$this->processed = 1;
		return $offset + 1 >= count( $inventory ) && empty( $state['styles'] ) ? null : $offset + 1;
	}

	/**
	 * Queue bounded same-origin stylesheets linked from successfully fetched HTML.
	 *
	 * @param array  $state State.
	 * @param string $html Public HTML.
	 * @param string $page Page URL.
	 * @param int    $id Source post ID, or zero for an archive.
	 */
	private function queue_styles( array &$state, string $html, string $page, int $id ): void {
		if ( ! class_exists( '\DOMDocument' ) ) {
			return;
		}
		$previous = libxml_use_internal_errors( true );
		$document = new \DOMDocument();
		$document->loadHTML( $html, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$state['styles']          = $state['styles'] ?? array();
		$state['style_results']   = $state['style_results'] ?? array();
		$state['external_styles'] = $state['external_styles'] ?? 0;
		foreach ( $document->getElementsByTagName( 'link' ) as $link ) {
			if ( ! in_array( 'stylesheet', preg_split( '/\s+/', strtolower( trim( $link->getAttribute( 'rel' ) ) ) ), true ) ) {
				continue;
			}
			$url = \WP_Http::make_absolute_url( $link->getAttribute( 'href' ), $page );
			// Stylesheet version queries are stripped, never forwarded to endpoints.
			$url = preg_replace( '/[?#].*$/', '', $url );
			if ( ! self::allowed_url( $url ) ) {
				++$state['external_styles'];
				continue;
			}
			if ( isset( $state['styles'][ $url ] ) || isset( $state['style_results'][ $url ] ) ) {
				continue;
			}
			if ( count( $state['styles'] ) + count( $state['style_results'] ) >= 20 ) {
				$state['limited'] = true;
				break;
			}
			$state['styles'][ $url ] = $id;
		}
	}

	/**
	 * Fetch one stylesheet; imports and JavaScript remain explicitly excluded.
	 *
	 * @param array         $state State.
	 * @param Ref_Collector $refs Evidence collector.
	 */
	private function scan_style( array &$state, Ref_Collector $refs ): void {
		$url = array_key_first( $state['styles'] );
		$id  = $state['styles'][ $url ];
		unset( $state['styles'][ $url ] );
		$state['style_results'][ $url ] = 'failed';
		if ( ! self::allowed_url( $url ) ) {
			return;
		}
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'limit_response_size' => 1048576,
				'cookies'             => array(),
				'headers'             => array(
					'Accept'        => 'text/css',
					'Cookie'        => '',
					'Authorization' => '',
				),
				'user-agent'          => 'Rapid Media Reclaim anonymous coverage crawler',
			)
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) || 0 !== strpos( strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) ), 'text/css' ) ) {
			return;
		}
		$body = wp_remote_retrieve_body( $response );
		if ( strlen( $body ) >= 1048576 ) {
			return;
		}
		if ( preg_match_all( '~url\(\s*["\']?([^\s)"\']+)~i', $body, $matches ) ) {
			$items = array();
			foreach ( array_slice( $matches[1], 0, 2000 ) as $image ) {
				$absolute = \WP_Http::make_absolute_url( $image, $url );
				$items[]  = array(
					'value'      => $absolute,
					'match_type' => 'url',
					'strength'   => 'strong',
					'context'    => $url,
				);
			}
			$resolved = $this->resolver->resolve_many( $items );
			foreach ( $resolved as $attachments ) {
				foreach ( $attachments as $attachment ) {
					$refs->add( $attachment, 'strong', 'frontend', $id, $url, __( 'Anonymous linked stylesheet', 'rapid-media-reclaim' ), 'url' );
				}
			}
			$refs->flush();
		}
		$state['style_results'][ $url ] = 'success';
	}

	/**
	 * Persist progress before advancing the caller's cursor.
	 *
	 * @param array $state State.
	 * @throws \RuntimeException When progress cannot be saved.
	 */
	private function save( array $state ): void {
		update_option( $this->option(), $state, false );
		if ( get_option( $this->option() ) !== $state ) {
			throw new \RuntimeException( __( 'Could not persist crawl progress.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- JSON data escaped by render boundary.
		}
	}

	/**
	 * Discover one sitemap per tick, with a twenty-document hard budget.
	 *
	 * XML is parsed without entity substitution, DTD loading or network access.
	 *
	 * @param array $state Durable state, modified by reference.
	 */
	private function discover( array &$state ): void {
		$url                = array_shift( $state['sitemaps'] );
		$state['visited'][] = $url;
		if ( ! self::allowed_url( $url ) || ! class_exists( '\DOMDocument' ) ) {
			++$state['sitemap_failed'];
			return;
		}
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'limit_response_size' => 1048576,
				'cookies'             => array(),
				'headers'             => array(
					'Accept'        => 'application/xml,text/xml',
					'Cookie'        => '',
					'Authorization' => '',
				),
				'user-agent'          => 'Rapid Media Reclaim anonymous coverage crawler',
			)
		);
		$body     = is_wp_error( $response ) ? '' : wp_remote_retrieve_body( $response );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) || strlen( $body ) >= 1048576 || preg_match( '/<!DOCTYPE|<!ENTITY/i', $body ) ) {
			++$state['sitemap_failed'];
			return;
		}
		$previous = libxml_use_internal_errors( true );
		$document = new \DOMDocument();
		$loaded   = $document->loadXML( $body, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$root = $loaded && $document->documentElement ? $document->documentElement->localName : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native DOM API property names.
		if ( ! in_array( $root, array( 'urlset', 'sitemapindex' ), true ) ) {
			++$state['sitemap_failed'];
			return;
		}
		foreach ( $document->documentElement->childNodes as $node ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native DOM API property names.
			if ( ! $node instanceof \DOMElement || ! in_array( $node->localName, array( 'url', 'sitemap' ), true ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native DOM API property names.
				continue;
			}
			$location = '';
			foreach ( $node->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native DOM API property names.
				if ( $child instanceof \DOMElement && 'loc' === $child->localName ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native DOM API property names.
					$location = trim( $child->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native DOM API property names.
					break;
				}
			}
			if ( strlen( $location ) > 2048 || ! self::allowed_url( $location ) ) {
				++$state['sitemap_skipped'];
				continue;
			}
			if ( 'sitemapindex' === $root ) {
				if ( in_array( $location, $state['visited'], true ) || in_array( $location, $state['sitemaps'], true ) ) {
					continue;
				}
				if ( count( $state['visited'] ) + count( $state['sitemaps'] ) >= 20 ) {
					$state['limited'] = true;
					continue;
				}
				$state['sitemaps'][] = $location;
			} elseif ( ! in_array( $location, $state['urls'], true ) ) {
				if ( count( $state['urls'] ) >= $state['limit'] ) {
					$state['limited'] = true;
					break;
				}
				$state['urls'][] = $location;
			}
		}
	}

	/**
	 * Coverage.
	 *
	 * @return array Explicit successful, failed, skipped, partial, limited and pending coverage.
	 */
	public function coverage(): array {
		$state     = $this->state();
		$inventory = array_merge( $state['urls'] ?? array(), $state['ids'] );
		$counts    = array_count_values( $state['results'] );
		return array(
			'total'             => count( $inventory ),
			'success'           => $counts['success'] ?? 0,
			'failed'            => $counts['failed'] ?? 0,
			'skipped'           => $counts['skipped'] ?? 0,
			'partial'           => $counts['partial'] ?? 0,
			'pending'           => count( $inventory ) - count( $state['results'] ),
			'limited'           => (bool) $state['limited'],
			'limit'             => $state['limit'],
			'sitemap_pending'   => count( $state['sitemaps'] ?? array() ),
			'sitemap_attempted' => count( $state['visited'] ?? array() ),
			'sitemap_failed'    => $state['sitemap_failed'] ?? 0,
			'sitemap_skipped'   => $state['sitemap_skipped'] ?? 0,
			'javascript'        => false,
			'style_pending'     => count( $state['styles'] ?? array() ),
			'style_results'     => array_count_values( $state['style_results'] ?? array() ),
			'external_styles'   => $state['external_styles'] ?? 0,
			'css_imports'       => false,
		);
	}
}
