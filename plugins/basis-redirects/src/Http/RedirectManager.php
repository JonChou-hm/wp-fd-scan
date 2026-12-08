<?php
namespace BasisRedirects\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use BasisRedirects\Model\RedirectRepository;
use BasisRedirects\Model\LogRepository;

class RedirectManager {

	private RedirectRepository $redirects;
	private LogRepository $logs;

	public function __construct() {
		$this->redirects = new RedirectRepository();
		$this->logs      = new LogRepository();
	}

	public function register(): void {
		// Run as early as possible in the request lifecycle
		\add_action( 'parse_request', array( $this, 'maybe_redirect' ), 0, 0 );
		// Fallback for environments where parse_request may be bypassed
		\add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 1, 0 );
	}

	public function maybe_redirect(): void {
		if ( \is_admin() || \wp_doing_ajax() || \wp_doing_cron() ) {
			return;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return; // skip REST API
		}

		$current_url = $this->get_current_url();
		$path        = \wp_parse_url( $current_url, PHP_URL_PATH ) ?: '/';

		// Guard against multiple execution in a single request
		static $ran = false;
		if ( $ran ) {
			return;
		} $ran = true;
		// Guard against infinite loops
		static $depth = 0;
		if ( $depth > 0 ) {
			return;
		}

		$match = $this->redirects->find_match( $path );
		if ( ! $match || empty( $match['enabled'] ) ) {
			return;
		}

		$target = $this->resolve_target( $match, $current_url );
		if ( ! $target ) {
			return;
		}

		// Prevent self-redirect
		$target_path = \wp_parse_url( $target, PHP_URL_PATH ) ?: '';
		if ( $target_path === $path ) {
			return;
		}

		$status = (int) ( $match['status_code'] ?? 301 );
		$type   = $status === 200 && ( $match['match_type'] ?? '' ) === 'meta' ? 'meta' : 'http';

		// Log before redirect
		$this->logs->log_redirect( $match['id'] ?? null, $current_url, $target, $status );
		$this->redirects->increment_hit( (int) $match['id'] );

		++$depth;

		if ( $type === 'http' ) {
			\wp_safe_redirect( $target, $status );
			exit;
		}

		// Meta refresh fallback
		\nocache_headers();
		\status_header( 200 );
		echo '<!doctype html><html><head><meta http-equiv="refresh" content="0;url=' . \esc_url( $target ) . '"><title>Redirecting…</title></head><body>';
		echo '<p>Redirecting to <a href="' . \esc_url( $target ) . '">' . \esc_html( $target ) . '</a></p>';
		echo '</body></html>';
		exit;
	}

	private function get_current_url(): string {
		$scheme      = \is_ssl() ? 'https' : 'http';
		$host        = isset( $_SERVER['HTTP_HOST'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_HOST'] ) ) : ( isset( $_SERVER['SERVER_NAME'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['SERVER_NAME'] ) ) : '' );
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return $scheme . '://' . $host . $request_uri;
	}

	private function resolve_target( array $match_row, string $current_url ): ?string {
		$target = $match_row['target'] ?? '';
		if ( $target === '' ) {
			return null;
		}

		// Apply captures for wildcard/regex
		$path     = \wp_parse_url( $current_url, PHP_URL_PATH ) ?: '/';
		$mt       = $match_row['match_type'] ?? 'exact';
		$captures = array();
		if ( $mt === 'wildcard' ) {
			$src    = (string) ( $match_row['source'] ?? '' );
			$quoted = preg_quote( $src, '/' );
			// Use capturing groups for each *
			$pattern = str_replace( '\\*', '(.*)', $quoted );
			$pattern = '/^' . $pattern . '$/i';
			if ( $this->safe_preg_match( $pattern, $path, $m ) === 1 ) {
				array_shift( $m );
				$captures = $m;
			}
		} elseif ( $mt === 'regex' && ! empty( $match_row['regex_pattern'] ) ) {
			$pattern = (string) $match_row['regex_pattern'];
			if ( $this->safe_preg_match( $pattern, $path, $m ) === 1 ) {
				array_shift( $m );
				$captures = $m;
			}
		}
		if ( ! empty( $captures ) ) {
			// Replace $1, $2 ... in target
			for ( $i = 1; $i <= count( $captures ); $i++ ) {
				$target = str_replace( '$' . $i, (string) $captures[ $i - 1 ], $target );
			}
		}

		// Normalize relative paths to absolute URLs on current host
		if ( strpos( $target, 'http://' ) !== 0 && strpos( $target, 'https://' ) !== 0 ) {
			$scheme = \is_ssl() ? 'https' : 'http';
			$host   = isset( $_SERVER['HTTP_HOST'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
			if ( $target !== '' && $target[0] !== '/' ) {
				$target = '/' . $target;
			}
			$target = $scheme . '://' . $host . $target;
		}
		return $target;
	}

	private function safe_preg_match( string $pattern, string $subject, ?array &$matches ): int {
		// Validate pattern first without emitting warnings
		if ( false === \filter_var( '', \FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => $pattern ) ) ) ) {
			$matches = array();
			return 0;
		}
		$result = preg_match( $pattern, $subject, $matches );
		return ( false === $result ) ? 0 : (int) $result;
	}
}
