<?php
namespace BasisRedirects\Monitoring;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use BasisRedirects\Model\RedirectRepository;
use BasisRedirects\Settings\Settings;

class UrlMonitor {

	private RedirectRepository $repo;

	public function __construct() {
		$this->repo = new RedirectRepository();
	}

	public function register(): void {
		\add_action( 'post_updated', array( $this, 'maybe_create_redirect_on_update' ), 10, 3 );
		\add_action( 'added_post_meta', array( $this, 'maybe_create_redirect_from_old_slug_meta' ), 10, 4 );
	}

	private function is_enabled(): bool {
		$opts = \get_option( Settings::OPTION_KEY );
		return ! empty( $opts['auto_redirect_on_slug_change'] );
	}

	public function maybe_create_redirect_on_update( int $post_ID, \WP_Post $post_after, \WP_Post $post_before ): void {
		if ( ! $this->is_enabled() ) {
			return;
		}
		if ( $post_after->post_status !== 'publish' ) {
			return;
		}
		$type_obj = \get_post_type_object( $post_after->post_type );
		if ( ! $type_obj || empty( $type_obj->public ) ) {
			return;
		}

		$old_url = \get_permalink( $post_before );
		$new_url = \get_permalink( $post_after );
		if ( ! $old_url || ! $new_url || $old_url === $new_url ) {
			return;
		}

		$old_path = \wp_parse_url( $old_url, PHP_URL_PATH ) ?: '';
		$new_path = \wp_parse_url( $new_url, PHP_URL_PATH ) ?: '';
		if ( ! $old_path || ! $new_path || $old_path === $new_path ) {
			return;
		}

		$this->upsert_exact_redirect( $old_path, $new_path, \__( 'Auto redirect from slug change', 'basis-redirects' ) );
	}

	public function maybe_create_redirect_from_old_slug_meta( $meta_id, $post_id, $meta_key, $meta_value ): void {
		if ( ! $this->is_enabled() ) {
			return;
		}
		if ( $meta_key !== '_wp_old_slug' ) {
			return;
		}
		$post = \get_post( $post_id );
		if ( ! $post || $post->post_status !== 'publish' ) {
			return;
		}
		$type_obj = \get_post_type_object( $post->post_type );
		if ( ! $type_obj || empty( $type_obj->public ) ) {
			return;
		}

		// Build old and new URLs
		$new_url = \get_permalink( $post );
		if ( ! $new_url ) {
			return;
		}
		$old_slug = \sanitize_title( $meta_value );
		if ( ! $old_slug ) {
			return;
		}
		// Try to derive old path by replacing slug segment
		$new_path = \wp_parse_url( $new_url, PHP_URL_PATH ) ?: '';
		if ( ! $new_path ) {
			return;
		}
		$segments = explode( '/', trim( $new_path, '/' ) );
		if ( empty( $segments ) ) {
			return;
		}
		$segments[ count( $segments ) - 1 ] = $old_slug;
		$old_path                           = '/' . implode( '/', $segments ) . '/';

		if ( $old_path === $new_path ) {
			return;
		}
		$this->upsert_exact_redirect( $old_path, $new_path, \__( 'Auto redirect from old slug', 'basis-redirects' ) );
	}

	private function upsert_exact_redirect( string $source_path, string $target_path, string $note ): void {
		$existing = $this->repo->find_by_source_match_type( $source_path, 'exact' );
		$data     = array(
			'source'      => $source_path,
			'target'      => $target_path,
			'match_type'  => 'exact',
			'status_code' => $this->default_status(),
			'priority'    => 10,
			'enabled'     => 1,
			'notes'       => $note,
		);
		if ( $existing ) {
			// Update target if changed
			if ( ! empty( $existing['target'] ) && $existing['target'] !== $target_path ) {
				$this->repo->update( (int) $existing['id'], $data );
			}
		} else {
			$this->repo->insert( $data );
		}
	}

	private function default_status(): int {
		$opts = \get_option( Settings::OPTION_KEY );
		$code = isset( $opts['default_status'] ) ? (int) $opts['default_status'] : 301;
		if ( $code < 200 || $code > 399 ) {
			$code = 301;
		}
		return $code;
	}
}
