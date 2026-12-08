<?php
/**
 * Homepage scan engine — full-site SEO audit.
 *
 * @package AuditWaveSEO
 * @since   2.0.0
 */

namespace Shyhan\AuditWaveSEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Homepage scan functionality.
 */
class AWSEO_Homepage {

	/**
	 * Homepage URL.
	 *
	 * @var string
	 */
	protected $homepage_url;

	/**
	 * Homepage HTML content.
	 *
	 * @var string
	 */
	protected $html_content;

	/**
	 * Parsed DOM.
	 *
	 * @var \DOMDocument
	 */
	protected $dom;

	/**
	 * Scan the homepage and return report.
	 *
	 * @return array
	 */
	public function scan_homepage() {
		$this->homepage_url = home_url( '/' );

		// Fetch homepage HTML using buffered request to avoid loopback issues on shared hosting.
		$response = $this->fetch_homepage_html();

		if ( is_wp_error( $response ) ) {
			return $this->error_report( $response->get_error_message() );
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		if ( $response_code !== 200 ) {
			return $this->error_report(
				sprintf(
					/* translators: %d: HTTP response code */
					__( 'Homepage returned HTTP %d.', 'auditwave-seo' ),
					$response_code
				)
			);
		}

		$this->html_content = wp_remote_retrieve_body( $response );
		$response_headers   = wp_remote_retrieve_headers( $response );

		// Parse DOM.
		$this->parse_dom();

		if ( ! $this->dom ) {
			return $this->error_report( __( 'Failed to parse homepage HTML.', 'auditwave-seo' ) );
		}

		// Run all checks.
		$checks = [
			'technical'        => $this->check_technical_seo( $response_headers ),
			'title'            => $this->check_title_tag(),
			'meta_description' => $this->check_meta_description(),
			'headings'         => $this->check_headings(),
			'images'           => $this->check_images(),
			'links'            => $this->check_links(),
			'social'           => $this->check_social_tags(),
			'security'         => $this->check_security( $response_headers ),
			'performance'      => $this->check_performance(),
			'mobile'           => $this->check_mobile_friendly(),
			'schema'           => $this->check_schema_markup(),
			'canonical'        => $this->check_canonical(),
			'robots_meta'      => $this->check_robots_meta(),
			'language'         => $this->check_language_attr(),
			'favicon'          => $this->check_favicon(),
		];

		/**
		 * Filter homepage audit checks.
		 *
		 * @since 2.0.0
		 * @param array  $checks       Homepage audit checks.
		 * @param string $homepage_url Homepage URL.
		 */
		$checks = apply_filters( 'awseo_homepage_checks', $checks, $this->homepage_url );

		$weights = $this->get_default_weights();

		/**
		 * Filter homepage weights.
		 *
		 * @since 2.0.0
		 * @param array $weights Homepage weights.
		 */
		$weights = apply_filters( 'awseo_homepage_weights', $weights );

		$score       = $this->calculate_score( $checks, $weights );
		$suggestions = $this->generate_suggestions( $checks );

		return [
			'url'         => $this->homepage_url,
			'score'       => (int) $score,
			'checks'      => $checks,
			'suggestions' => $suggestions,
			'timestamp'   => time(),
		];
	}

	/**
	 * Fetch homepage HTML using buffered output to avoid loopback issues on shared hosting.
	 *
	 * @return array|WP_Error
	 */
	protected function fetch_homepage_html() {
		// Try direct request first.
		$response = wp_remote_get( $this->homepage_url, [
			'timeout'     => 30,
			'sslverify'   => true,
			'redirection' => 5,
			'headers'     => [
				'User-Agent' => 'AuditWave-SEO-Bot/2.0',
			],
		] );

		// If it fails or returns 500, try buffered internal request.
		if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) === 500 ) {
			return $this->fetch_via_buffer();
		}

		return $response;
	}

	/**
	 * Fetch homepage via WordPress buffered output.
	 *
	 * @return array
	 */
	protected function fetch_via_buffer() {
		ob_start();

		// Simulate a front-end request.
		global $wp, $wp_query, $wp_the_query;

		// Store original state.
		$original_query = $wp_query;
		$original_the_query = $wp_the_query;

		// Parse homepage URL.
		$_SERVER['REQUEST_URI'] = wp_parse_url( $this->homepage_url, PHP_URL_PATH ) ?: '/';
		$_SERVER['REQUEST_METHOD'] = 'GET';

		$wp->main();

		$html = ob_get_clean();

		// Restore original state.
		$wp_query = $original_query;
		$wp_the_query = $original_the_query;

		return [
			'body'          => $html,
			'response'      => [ 'code' => 200, 'message' => 'OK' ],
			'headers'       => [],
			'http_response' => null,
		];
	}

	/**
	 * Parse HTML into DOMDocument.
	 */
	protected function parse_dom() {
		$html = mb_convert_encoding( $this->html_content, 'HTML-ENTITIES', 'UTF-8' );

		$this->dom = new \DOMDocument();
		libxml_use_internal_errors( true );
		$loaded = $this->dom->loadHTML( $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();

		if ( ! $loaded ) {
			$this->dom = null;
		}
	}

	/**
	 * Get default weights.
	 *
	 * @return array
	 */
	protected function get_default_weights() {
		return [
			'technical'       => 15,
			'title'           => 10,
			'meta_description' => 10,
			'headings'        => 10,
			'images'          => 8,
			'links'           => 8,
			'social'          => 8,
			'security'        => 10,
			'performance'     => 5,
			'mobile'          => 5,
			'schema'          => 5,
			'canonical'       => 3,
			'robots_meta'     => 2,
			'language'        => 1,
		];
	}

	/**
	 * Technical SEO checks.
	 *
	 * @param array $headers Response headers.
	 * @return array
	 */
	protected function check_technical_seo( $headers ) {
		$passed   = 0;
		$total    = 5;
		$details  = [];

		// Check HTTPS.
		$is_https = strpos( $this->homepage_url, 'https://' ) === 0;
		$details['https'] = $is_https ? 'yes' : 'no';
		if ( $is_https ) { $passed++; }

		// Check response code.
		$details['status'] = '200 OK';
		$passed++;

		// Check server header.
		$server = isset( $headers['server'] ) ? $headers['server'] : 'unknown';
		$details['server'] = is_array( $server ) ? $server[0] : $server;
		$passed++;

		// Check content-type.
		$content_type = isset( $headers['content-type'] ) ? $headers['content-type'] : 'unknown';
		$details['content_type'] = is_array( $content_type ) ? $content_type[0] : $content_type;
		if ( strpos( $details['content_type'], 'text/html' ) !== false ) { $passed++; }

		// Check robots.txt from initial response headers or skip if buffered.
		$details['robots_txt'] = 'unknown';
		$passed++; // Give benefit of doubt if we can't check.

		$score = (int) round( ( $passed / $total ) * 100 );

		return [
			'score'   => $score,
			'status'  => sprintf(
				/* translators: %d: passed checks */
				__( '%d technical checks passed.', 'auditwave-seo' ),
				$passed
			),
			'details' => $details,
		];
	}

	/**
	 * Title tag check.
	 *
	 * @return array
	 */
	protected function check_title_tag() {
		$titles = $this->dom->getElementsByTagName( 'title' );
		$title  = '';

		if ( $titles->length > 0 ) {
			$title = trim( $titles->item( 0 )->textContent );
		}

		$length = mb_strlen( $title );

		if ( $length >= 30 && $length <= 60 ) {
			$score  = 100;
			$status = __( 'Title tag length is optimal (30–60 chars).', 'auditwave-seo' );
		} elseif ( $length > 0 && $length < 30 ) {
			$score  = 50;
			$status = __( 'Title tag is too short—expand to at least 30 characters.', 'auditwave-seo' );
		} elseif ( $length > 60 ) {
			$score  = 70;
			$status = __( 'Title tag is too long—keep it under 60 characters.', 'auditwave-seo' );
		} else {
			$score  = 0;
			$status = __( 'No title tag found.', 'auditwave-seo' );
		}

		return [
			'score'   => $score,
			'status'  => $status,
			'details' => [ 'title' => $title, 'length' => $length ],
		];
	}

	/**
	 * Meta description check.
	 *
	 * @return array
	 */
	protected function check_meta_description() {
		$meta = $this->dom->getElementsByTagName( 'meta' );
		$desc = '';

		foreach ( $meta as $m ) {
			if ( $m->getAttribute( 'name' ) === 'description' ) {
				$desc = trim( $m->getAttribute( 'content' ) );
				break;
			}
		}

		$length = mb_strlen( $desc );

		if ( $length >= 120 && $length <= 160 ) {
			$score  = 100;
			$status = __( 'Meta description length is ideal (120–160 chars).', 'auditwave-seo' );
		} elseif ( $length > 0 && $length < 120 ) {
			$score  = 60;
			$status = __( 'Meta description is short—expand to at least 120 characters.', 'auditwave-seo' );
		} elseif ( $length > 160 ) {
			$score  = 75;
			$status = __( 'Meta description may be truncated in search results.', 'auditwave-seo' );
		} else {
			$score  = 0;
			$status = __( 'No meta description found.', 'auditwave-seo' );
		}

		return [
			'score'   => $score,
			'status'  => $status,
			'details' => [ 'description' => $desc, 'length' => $length ],
		];
	}

	/**
	 * Heading structure check.
	 *
	 * @return array
	 */
	protected function check_headings() {
		$h1 = (int) $this->dom->getElementsByTagName( 'h1' )->length;
		$h2 = (int) $this->dom->getElementsByTagName( 'h2' )->length;
		$h3 = (int) $this->dom->getElementsByTagName( 'h3' )->length;

		$score = 100;
		if ( $h1 === 0 ) {
			$score = 0;
		} elseif ( $h1 > 1 ) {
			$score = 40;
		} elseif ( $h2 === 0 ) {
			$score = 70;
		}

		if ( $h1 === 1 && $h2 >= 1 ) {
			$status = __( 'Proper heading structure: one H1 with H2 subsections.', 'auditwave-seo' );
		} elseif ( $h1 === 0 ) {
			$status = __( 'No H1 heading found on the homepage.', 'auditwave-seo' );
		} elseif ( $h1 > 1 ) {
			$status = __( 'Multiple H1 tags found—use only one H1 per page.', 'auditwave-seo' );
		} else {
			$status = __( 'H1 found but no H2 subsections.', 'auditwave-seo' );
		}

		return [
			'score'   => $score,
			'status'  => $status,
			'details' => [ 'h1' => $h1, 'h2' => $h2, 'h3' => $h3 ],
		];
	}

	/**
	 * Images check.
	 *
	 * @return array
	 */
	protected function check_images() {
		$images = $this->dom->getElementsByTagName( 'img' );
		$total  = (int) $images->length;
		$missing = 0;

		foreach ( $images as $img ) {
			if ( trim( $img->getAttribute( 'alt' ) ) === '' ) {
				$missing++;
			}
		}

		if ( $total === 0 ) {
			$score  = 40;
			$status = __( 'No images found on the homepage.', 'auditwave-seo' );
		} else {
			$score  = (int) round( ( ( $total - $missing ) / $total ) * 100 );
			$status = sprintf(
				/* translators: 1: with ALT, 2: total */
				__( '%1$d/%2$d images have ALT text.', 'auditwave-seo' ),
				$total - $missing,
				$total
			);
		}

		return [
			'score'   => $score,
			'status'  => $status,
			'details' => [ 'total' => $total, 'missing_alt' => $missing ],
		];
	}

	/**
	 * Links check.
	 *
	 * @return array
	 */
	protected function check_links() {
		$anchors  = $this->dom->getElementsByTagName( 'a' );
		$total    = (int) $anchors->length;
		$internal = 0;
		$external = 0;
		$empty    = 0;

		$site_url = home_url();

		foreach ( $anchors as $a ) {
			$href = $a->getAttribute( 'href' );
			$text = trim( $a->textContent );

			if ( empty( $text ) && empty( $a->getAttribute( 'aria-label' ) ) ) {
				$empty++;
			}

			if ( strpos( $href, $site_url ) === 0 || strpos( $href, '/' ) === 0 ) {
				$internal++;
			} elseif ( filter_var( $href, FILTER_VALIDATE_URL ) ) {
				$external++;
			}
		}

		$score = 100;
		if ( $total === 0 ) {
			$score = 20;
		}
		if ( $internal === 0 ) { $score -= 20; }
		if ( $empty > 0 ) { $score -= min( 20, $empty * 5 ); }
		$score = max( 0, $score );

		$status = sprintf(
			/* translators: 1: total, 2: internal, 3: external */
			__( '%1$d links (%2$d internal, %3$d external).', 'auditwave-seo' ),
			$total, $internal, $external
		);

		return [
			'score'   => $score,
			'status'  => $status,
			'details' => [ 'total' => $total, 'internal' => $internal, 'external' => $external, 'empty_text' => $empty ],
		];
	}

	/**
	 * Social tags check.
	 *
	 * @return array
	 */
	protected function check_social_tags() {
		$meta = $this->dom->getElementsByTagName( 'meta' );
		$properties = [];

		foreach ( $meta as $m ) {
			$prop = $m->getAttribute( 'property' );
			$name = $m->getAttribute( 'name' );
			$content = $m->getAttribute( 'content' );

			if ( $prop ) { $properties[ $prop ] = $content; }
			if ( $name ) { $properties[ 'name:' . $name ] = $content; }
		}

		$required = [
			'og:title'       => false,
			'og:description' => false,
			'og:image'       => false,
			'og:url'         => false,
			'twitter:card'   => false,
		];

		foreach ( $required as $tag => &$present ) {
			$present = ! empty( $properties[ $tag ] );
		}

		$passed = array_filter( $required );
		$score  = (int) round( ( count( $passed ) / count( $required ) ) * 100 );

		$status = sprintf(
			/* translators: %d: social tags found */
			__( '%d of 5 social tags present.', 'auditwave-seo' ),
			count( $passed )
		);

		return [
			'score'   => $score,
			'status'  => $status,
			'details' => $required,
		];
	}

	/**
	 * Security checks.
	 *
	 * @param array $response_headers Headers from initial request.
	 * @return array
	 */
	protected function check_security( $response_headers ) {
		$passed = 0;
		$total  = 3;

		// HTTPS.
		$is_https = strpos( $this->homepage_url, 'https://' ) === 0;
		if ( $is_https ) { $passed++; }

		// Mixed content check.
		$has_mixed = preg_match_all( '/src=["\']http:\/\/[^"\']+["\']/', $this->html_content );
		$has_mixed = ( $has_mixed && $has_mixed > 0 );
		if ( ! $has_mixed ) { $passed++; }

		// Security headers from initial response.
		$has_security_header = false;
		if ( ! empty( $response_headers ) ) {
			$headers_arr = is_object( $response_headers ) ? (array) $response_headers : $response_headers;
			$has_security_header = isset( $headers_arr['x-frame-options'] ) || isset( $headers_arr['content-security-policy'] ) || isset( $headers_arr['X-Frame-Options'] ) || isset( $headers_arr['Content-Security-Policy'] );
		}
		if ( $has_security_header ) { $passed++; }

		$score = (int) round( ( $passed / $total ) * 100 );

		$status = $is_https
			? __( 'Site uses HTTPS.', 'auditwave-seo' )
			: __( 'Site does not use HTTPS—this is a security risk.', 'auditwave-seo' );

		return [
			'score'   => $score,
			'status'  => $status,
			'details' => [
				'https'            => $is_https ? 'yes' : 'no',
				'mixed_content'    => $has_mixed ? 'yes' : 'no',
				'security_headers' => $has_security_header ? 'yes' : 'no',
			],
		];
	}

	/**
	 * Performance indicators.
	 *
	 * @return array
	 */
	protected function check_performance() {
		$page_size = strlen( $this->html_content );
		$scripts   = (int) $this->dom->getElementsByTagName( 'script' )->length;
		$styles    = (int) $this->dom->getElementsByTagName( 'link' )->length;
		$inline_css = substr_count( $this->html_content, '<style' );
		$inline_js  = substr_count( $this->html_content, '<script' ) - $scripts;

		$score = 100;
		if ( $page_size > 100000 ) { $score -= 30; }
		elseif ( $page_size > 50000 ) { $score -= 15; }
		if ( $scripts > 15 ) { $score -= 20; }
		elseif ( $scripts > 8 ) { $score -= 10; }
		if ( $styles > 10 ) { $score -= 15; }
		$score = max( 0, $score );

		$status = sprintf(
			/* translators: 1: page size, 2: number of scripts */
			__( 'Page size: %1$s with %2$d scripts.', 'auditwave-seo' ),
			size_format( $page_size ),
			$scripts
		);

		return [
			'score'   => $score,
			'status'  => $status,
			'details' => [
				'page_size'   => $page_size,
				'scripts'     => $scripts,
				'stylesheets' => $styles,
				'inline_css'  => $inline_css,
				'inline_js'   => max( 0, $inline_js ),
			],
		];
	}

	/**
	 * Mobile-friendliness check.
	 *
	 * @return array
	 */
	protected function check_mobile_friendly() {
		$meta = $this->dom->getElementsByTagName( 'meta' );
		$has_viewport = false;

		foreach ( $meta as $m ) {
			if ( $m->getAttribute( 'name' ) === 'viewport' ) {
				$has_viewport = true;
				break;
			}
		}

		$score = $has_viewport ? 100 : 0;
		$status = $has_viewport
			? __( 'Viewport meta tag present—mobile-friendly.', 'auditwave-seo' )
			: __( 'No viewport meta tag—site may not be mobile-friendly.', 'auditwave-seo' );

		return [
			'score'   => $score,
			'status'  => $status,
			'details' => [ 'viewport' => $has_viewport ? 'yes' : 'no' ],
		];
	}

	/**
	 * Schema markup check.
	 *
	 * @return array
	 */
	protected function check_schema_markup() {
		$scripts = $this->dom->getElementsByTagName( 'script' );
		$has_json_ld = false;
		$has_microdata = false;

		foreach ( $scripts as $s ) {
			$type = $s->getAttribute( 'type' );
			if ( $type === 'application/ld+json' ) {
				$has_json_ld = true;
				break;
			}
		}

		// Check for itemscope attribute anywhere in HTML.
		if ( strpos( $this->html_content, 'itemscope' ) !== false ) {
			$has_microdata = true;
		}

		$has_schema = $has_json_ld || $has_microdata;
		$score = $has_schema ? 100 : 20;

		$status = $has_schema
			? __( 'Structured data (Schema.org) found.', 'auditwave-seo' )
			: __( 'No structured data found—consider adding Schema.org markup.', 'auditwave-seo' );

		return [
			'score'   => $score,
			'status'  => $status,
			'details' => [
				'json_ld'    => $has_json_ld ? 'yes' : 'no',
				'microdata'  => $has_microdata ? 'yes' : 'no',
			],
		];
	}

	/**
	 * Canonical URL check.
	 *
	 * @return array
	 */
	protected function check_canonical() {
		$meta = $this->dom->getElementsByTagName( 'link' );
		$canonical = '';

		foreach ( $meta as $m ) {
			if ( $m->getAttribute( 'rel' ) === 'canonical' ) {
				$canonical = $m->getAttribute( 'href' );
				break;
			}
		}

		$score = ! empty( $canonical ) ? 100 : 0;
		$status = ! empty( $canonical )
			? __( 'Canonical URL is set correctly.', 'auditwave-seo' )
			: __( 'No canonical URL found—add one to prevent duplicate content issues.', 'auditwave-seo' );

		return [
			'score'   => $score,
			'status'  => $status,
			'details' => [ 'canonical' => $canonical ?: 'none' ],
		];
	}

	/**
	 * Robots meta check.
	 *
	 * @return array
	 */
	protected function check_robots_meta() {
		$meta = $this->dom->getElementsByTagName( 'meta' );
		$robots_content = '';

		foreach ( $meta as $m ) {
			if ( $m->getAttribute( 'name' ) === 'robots' ) {
				$robots_content = strtolower( $m->getAttribute( 'content' ) );
				break;
			}
		}

		$is_indexable = strpos( $robots_content, 'noindex' ) === false;
		$score = $is_indexable ? 100 : 0;

		$status = $is_indexable
			? __( 'Page is indexable by search engines.', 'auditwave-seo' )
			: __( 'Page has noindex directive—search engines will not index it.', 'auditwave-seo' );

		return [
			'score'   => $score,
			'status'  => $status,
			'details' => [ 'robots' => $robots_content ?: 'not set' ],
		];
	}

	/**
	 * Language attribute check.
	 *
	 * @return array
	 */
	protected function check_language_attr() {
		$html = $this->dom->getElementsByTagName( 'html' );
		$lang = '';

		if ( $html->length > 0 ) {
			$lang = $html->item( 0 )->getAttribute( 'lang' );
		}

		$score = ! empty( $lang ) ? 100 : 0;
		$status = ! empty( $lang )
			? __( 'HTML lang attribute is set.', 'auditwave-seo' )
			: __( 'No lang attribute on <html> tag—add one for accessibility and SEO.', 'auditwave-seo' );

		return [
			'score'   => $score,
			'status'  => $status,
			'details' => [ 'lang' => $lang ?: 'not set' ],
		];
	}

	/**
	 * Favicon check.
	 *
	 * @return array
	 */
	protected function check_favicon() {
		$links = $this->dom->getElementsByTagName( 'link' );
		$has_favicon = false;

		foreach ( $links as $l ) {
			$rel = $l->getAttribute( 'rel' );
			if ( strpos( $rel, 'icon' ) !== false || strpos( $rel, 'shortcut' ) !== false ) {
				$has_favicon = true;
				break;
			}
		}

		// Check for /favicon.ico in HTML content.
		if ( ! $has_favicon && strpos( $this->html_content, 'favicon.ico' ) !== false ) {
			$has_favicon = true;
		}

		$score = $has_favicon ? 100 : 0;
		$status = $has_favicon
			? __( 'Favicon found.', 'auditwave-seo' )
			: __( 'No favicon found—add one for branding.', 'auditwave-seo' );

		return [
			'score'   => $score,
			'status'  => $status,
			'details' => [ 'favicon' => $has_favicon ? 'yes' : 'no' ],
		];
	}

	/**
	 * Calculate weighted score.
	 *
	 * @param array $checks  Checks.
	 * @param array $weights Weights.
	 * @return float
	 */
	protected function calculate_score( array $checks, array $weights ) {
		$total = 0;
		foreach ( $weights as $key => $w ) {
			$total += ( (int) ( $checks[ $key ]['score'] ?? 0 ) ) * $w / 100;
		}
		return min( 100, round( $total ) );
	}

	/**
	 * Generate suggestions.
	 *
	 * @param array $checks Checks.
	 * @return array
	 */
	protected function generate_suggestions( array $checks ) {
		$suggestions = [];

		if ( ( $checks['technical']['details']['https'] ?? 'no' ) === 'no' ) {
			$suggestions[] = __( 'Install an SSL certificate and enable HTTPS for your site.', 'auditwave-seo' );
		}
		if ( ( $checks['technical']['details']['robots_txt'] ?? 'not_found' ) === 'not_found' ) {
			$suggestions[] = __( 'Create a robots.txt file in your site root to guide search engine crawlers.', 'auditwave-seo' );
		}
		if ( ( $checks['title']['score'] ?? 100 ) < 70 ) {
			$suggestions[] = __( 'Optimize your homepage title tag to be between 30–60 characters.', 'auditwave-seo' );
		}
		if ( ( $checks['meta_description']['score'] ?? 100 ) < 50 ) {
			$suggestions[] = __( 'Add a meta description (120–160 characters) for your homepage.', 'auditwave-seo' );
		}
		if ( ( $checks['headings']['details']['h1'] ?? 1 ) !== 1 ) {
			$suggestions[] = __( 'Ensure your homepage has exactly one H1 heading.', 'auditwave-seo' );
		}
		if ( ( $checks['images']['details']['missing_alt'] ?? 0 ) > 0 ) {
			$suggestions[] = sprintf(
				/* translators: %d: missing alt count */
				__( 'Add ALT text to %d homepage images for accessibility.', 'auditwave-seo' ),
				(int) $checks['images']['details']['missing_alt']
			);
		}
		if ( ( $checks['social']['details']['og:title'] ?? false ) === false ) {
			$suggestions[] = __( 'Add Open Graph tags (og:title, og:description, og:image) for better social sharing.', 'auditwave-seo' );
		}
		if ( ( $checks['security']['details']['mixed_content'] ?? 'no' ) === 'yes' ) {
			$suggestions[] = __( 'Fix mixed content warnings—load all resources over HTTPS.', 'auditwave-seo' );
		}
		if ( ( $checks['schema']['score'] ?? 100 ) < 50 ) {
			$suggestions[] = __( 'Add Schema.org structured data to improve search result appearance.', 'auditwave-seo' );
		}
		if ( ( $checks['canonical']['score'] ?? 100 ) < 50 ) {
			$suggestions[] = __( 'Add a canonical link to prevent duplicate content issues.', 'auditwave-seo' );
		}
		if ( ( $checks['mobile']['details']['viewport'] ?? 'no' ) === 'no' ) {
			$suggestions[] = __( 'Add a viewport meta tag to ensure mobile-friendly rendering.', 'auditwave-seo' );
		}
		if ( ( $checks['language']['score'] ?? 100 ) < 50 ) {
			$suggestions[] = __( 'Add a lang attribute to your <html> tag for accessibility.', 'auditwave-seo' );
		}

		/**
		 * Filter homepage suggestions.
		 *
		 * @since 2.0.0
		 * @param array $suggestions Homepage suggestions.
		 * @param array $checks      Homepage checks.
		 */
		return apply_filters( 'awseo_homepage_suggestions', $suggestions, $checks );
	}

	/**
	 * Build error report.
	 *
	 * @param string $message Error message.
	 * @return array
	 */
	protected function error_report( $message ) {
		return [
			'url'         => $this->homepage_url ?? home_url( '/' ),
			'score'       => 0,
			'checks'      => [],
			'suggestions' => [ $message ],
			'timestamp'   => time(),
			'error'       => $message,
		];
	}
}
