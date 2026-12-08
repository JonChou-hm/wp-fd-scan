<?php
namespace BasisRedirects\Scanner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use BasisRedirects\Model\LinkScanRepository;

class Crawler {

	private LinkScanRepository $repo;
	private int $maxDepth        = 3;
	private int $maxTotal        = 2000;
	private int $maxPerDirectory = 100;
	private array $dirCounts     = array();
	private array $robotsCache   = array();

	public function __construct() {
		$this->repo = new LinkScanRepository();
	}

	public function register(): void {
		\add_action( 'basis_link_scanner_cron', array( $this, 'run' ) );
		\add_action( 'init', array( $this, 'maybe_schedule' ) );
		\add_filter( 'cron_schedules', array( $this, 'add_cron_schedules' ) );
	}

	public function add_cron_schedules( $schedules ) {
		if ( ! isset( $schedules['five_minutes'] ) ) {
			$schedules['five_minutes'] = array(
				'interval' => 300,
				'display'  => \__( 'Every Five Minutes', 'basis-redirects' ),
			);
		}
		return $schedules;
	}

	public function maybe_schedule(): void {
		if ( ! \wp_next_scheduled( 'basis_link_scanner_cron' ) ) {
			\wp_schedule_event( time() + 120, 'five_minutes', 'basis_link_scanner_cron' );
		}
	}

	public function run(): void {
		$scan = $this->repo->get_latest_scan();
		if ( ! $scan || $scan['status'] !== 'running' ) {
			return;
		}

		$batch = $this->repo->get_pending_batch( (int) $scan['id'], 10 );
		if ( empty( $batch ) ) {
			// If no pending left, mark done
			if ( $this->repo->count_pending( (int) $scan['id'] ) === 0 ) {
				$this->repo->mark_finished( (int) $scan['id'] );
			}
			return;
		}

		foreach ( $batch as $q ) {
			$url    = $q['url'];
			$depth  = isset( $q['depth'] ) ? (int) $q['depth'] : 0;
			$status = 0;
			$resp   = $this->request_url( $url );
			if ( ! \is_wp_error( $resp ) ) {
				$status = (int) \wp_remote_retrieve_response_code( $resp );
				$ctype  = (string) \wp_remote_retrieve_header( $resp, 'content-type' );
				$body   = (string) \wp_remote_retrieve_body( $resp );
				if ( $status < 400 ) {
					if ( stripos( $ctype, 'text/html' ) !== false ) {
						$this->discover_links( $scan, $url, $body, $depth );
					} elseif ( stripos( $ctype, 'xml' ) !== false || preg_match( '/\.xml($|\?)/i', $url ) ) {
						$this->discover_from_sitemap( $scan, $body, $url );
					}
				}
			}

			if ( $status >= 400 || $status === 0 ) {
				$this->repo->save_broken( (int) $scan['id'], $url, $status );
			}

			$this->repo->mark_done( (int) $q['id'] );
			$this->repo->increment_processed( (int) $scan['id'], 1 );
		}
	}

	private function within_limits( array $scan, string $url ): bool {
		// Global limit (pending + processed)
		$pending = $this->repo->count_pending( (int) $scan['id'] );
		if ( (int) $scan['processed'] + $pending >= $this->maxTotal ) {
			return false;
		}
		// Per-directory limit
		$path  = (string) ( \wp_parse_url( $url, PHP_URL_PATH ) ?: '/' );
		$dir   = rtrim( substr( $path, 0, strrpos( $path, '/' ) + 1 ), '/' ) ?: '/';
		$key   = strtolower( $dir );
		$count = $this->dirCounts[ $key ] ?? 0;
		if ( $count >= $this->maxPerDirectory ) {
			return false;
		}
		$this->dirCounts[ $key ] = $count + 1;
		return true;
	}

	private function is_allowed_by_robots( string $url ): bool {
		$host   = \wp_parse_url( $url, PHP_URL_HOST );
		$scheme = \wp_parse_url( $url, PHP_URL_SCHEME ) ?: 'https';
		if ( ! $host ) {
			return true;
		}
		$cacheKey = strtolower( $host );
		if ( ! isset( $this->robotsCache[ $cacheKey ] ) ) {
			$robotsUrl = $scheme . '://' . $host . '/robots.txt';
			$resp      = \wp_remote_get(
				$robotsUrl,
				array(
					'timeout'     => 5,
					'redirection' => 2,
				)
			);
			$rules     = array();
			if ( ! \is_wp_error( $resp ) && (int) \wp_remote_retrieve_response_code( $resp ) < 400 ) {
				$body = (string) \wp_remote_retrieve_body( $resp );
				foreach ( preg_split( '/\r?\n/', $body ) as $line ) {
					$line = trim( $line );
					if ( $line === '' || $line[0] === '#' ) {
						continue;
					}
					if ( stripos( $line, 'Disallow:' ) === 0 ) {
						$path = trim( substr( $line, 9 ) );
						if ( $path !== '' ) {
							$rules[] = $path;
						}
					}
				}
			}
			$this->robotsCache[ $cacheKey ] = $rules;
		}
		$path = (string) ( \wp_parse_url( $url, PHP_URL_PATH ) ?: '/' );
		foreach ( $this->robotsCache[ $cacheKey ] as $rule ) {
			if ( $rule === '/' ) {
				return false;
			}
			if ( $rule !== '' && strpos( $path, $rule ) === 0 ) {
				return false;
			}
		}
		return true;
	}

	private function discover_from_sitemap( array $scan, string $xml, string $base_url ): void {
		if ( ! class_exists( 'SimpleXMLElement' ) ) {
			return;
		}
		try {
			$sx = new \SimpleXMLElement( $xml );
		} catch ( \Throwable ) {
			return;
		}
		if ( isset( $sx->url ) ) {
			// urlset
			$locs = array();
			foreach ( $sx->url as $url ) {
				$locs[] = (string) $url->loc;
			}
			if ( $locs ) {
				$this->safe_enqueue_discovered( $scan, $base_url, $locs, 0 );
			}
		} elseif ( isset( $sx->sitemap ) ) {
			// sitemapindex
			$subs = array();
			foreach ( $sx->sitemap as $sm ) {
				$subs[] = (string) $sm->loc;
			}
			if ( $subs ) {
				$this->safe_enqueue_discovered( $scan, $base_url, $subs, 0 );
			}
		}
	}

	private function safe_enqueue_discovered( array $scan, string $referrer, array $urls, int $nextDepth ): void {
		// robots, scope paths, limits
		$scope_host     = $scan['scope_host'] ?? '';
		$filtered       = array();
		$respect_robots = ! empty( $scan['respect_robots'] );
		foreach ( $urls as $u ) {
			if ( $scope_host && ( \wp_parse_url( $u, PHP_URL_HOST ) && strtolower( \wp_parse_url( $u, PHP_URL_HOST ) ) !== strtolower( $scope_host ) ) ) {
				continue;
			}
			if ( $respect_robots && ! $this->is_allowed_by_robots( $u ) ) {
				continue;
			}
			if ( ! $this->within_limits( $scan, $u ) ) {
				continue;
			}
			$filtered[] = $u;
		}
		if ( $filtered ) {
			$this->repo->enqueue_urls( (int) $scan['id'], $filtered, $referrer, $nextDepth );
		}
	}


	private function request_url( string $url ) {
		$args = array(
			'timeout'     => 10,
			'redirection' => 3,
			'user-agent'  => 'BasisRedirects-LinkScanner/1.0',
			'headers'     => array(
				'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
			),
		);
		$resp = \wp_remote_head( $url, $args );
		if ( \is_wp_error( $resp ) || (int) \wp_remote_retrieve_response_code( $resp ) === 405 ) {
			$resp = \wp_remote_get( $url, $args );
		}
		return $resp;
	}

	private function discover_links( array $scan, string $base_url, string $html, int $currentDepth ): void {
		if ( $currentDepth >= $this->maxDepth ) {
			return;
		}
		$links = $this->extract_links( $html );
		if ( empty( $links ) ) {
			return;
		}
		$resolved = array();
		foreach ( $links as $href ) {
			$abs = $this->resolve_url( $base_url, $href );
			if ( $abs ) {
				$resolved[] = $abs;
			}
		}
		if ( ! empty( $resolved ) ) {
			$this->safe_enqueue_discovered( $scan, $base_url, $resolved, $currentDepth + 1 );
		}
	}

	private function extract_links( string $html ): array {
		$links = array();
		// Prefer DOM parsing if available
		if ( class_exists( 'DOMDocument' ) ) {
			libxml_use_internal_errors( true );
			$dom    = new \DOMDocument();
			$loaded = $dom->loadHTML( $html );
			libxml_clear_errors();
			if ( $loaded ) {
				$as = $dom->getElementsByTagName( 'a' );
				foreach ( $as as $a ) {
					$rel = strtolower( trim( $a->getAttribute( 'rel' ) ) );
					if ( strpos( $rel, 'nofollow' ) !== false ) {
						continue; }
					$href = $a->getAttribute( 'href' );
					if ( $href ) {
						$links[] = $href;
					}
				}
			}
		} else {
			// Fallback regex for hrefs
			if ( preg_match_all( '/<a\s[^>]*href\s*=\s*([\"\']?)([^\"\'\s>]+)\1/i', $html, $m ) ) {
				foreach ( $m[2] as $href ) {
					$links[] = $href; }
			}
		}
		// Basic filtering
		$links = array_filter(
			$links,
			function ( $h ) {
				$h = trim( $h );
				if ( $h === '' || $h[0] === '#' ) {
					return false;
				}
				if ( stripos( $h, 'javascript:' ) === 0 ) {
					return false;
				}
				if ( stripos( $h, 'mailto:' ) === 0 ) {
					return false;
				}
				if ( stripos( $h, 'tel:' ) === 0 ) {
					return false;
				}
				return true;
			}
		);
		return array_values( array_unique( $links ) );
	}

	private function resolve_url( string $base, string $href ): ?string {
		$href = trim( $href );
		if ( $href === '' ) {
			return null;
		}
		// Protocol-relative
		if ( strpos( $href, '//' ) === 0 ) {
			$scheme = \wp_parse_url( $base, PHP_URL_SCHEME ) ?: 'https';
			return $scheme . ':' . $href;
		}
		// Absolute
		if ( preg_match( '#^[a-z][a-z0-9+.-]*://#i', $href ) ) {
			return $href;
		}
		$baseParts = \wp_parse_url( $base );
		if ( ! $baseParts || empty( $baseParts['scheme'] ) || empty( $baseParts['host'] ) ) {
			return null;
		}
		$scheme = $baseParts['scheme'];
		$host   = $baseParts['host'];
		$port   = isset( $baseParts['port'] ) ? ':' . $baseParts['port'] : '';
		$path   = $baseParts['path'] ?? '/';
		if ( $href[0] === '/' ) {
			$newPath = $href;
		} else {
			// Relative path
			$dir     = rtrim( substr( $path, 0, strrpos( $path, '/' ) + 1 ), '/' );
			$newPath = $dir . '/' . $href;
		}
		// Normalize path (.. and .)
		$segments = array();
		foreach ( explode( '/', $newPath ) as $seg ) {
			if ( $seg === '' || $seg === '.' ) {
				continue;
			}
			if ( $seg === '..' ) {
				array_pop( $segments );
				continue; }
			$segments[] = $seg;
		}
		$normPath = '/' . implode( '/', $segments );
		return $scheme . '://' . $host . $port . $normPath;
	}
}
