<?php
/**
 * Purges page caches after a PDF's bytes change.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Each cache plugin is optional. A missing plugin is never an error.
 *
 * Purged: the file URL and the attachment page. Hook names and arguments were
 * checked in the plugin sources: W3 Total Cache 2.11 (w3tc_flush_url), WP Super
 * Cache 3.1 (wpsc_delete_url_cache, which skips URLs with "?"), LiteSpeed Cache
 * 7.9 (action litespeed_purge_url), Cloudflare (see cloudflare_actions()).
 */
final class ADAComply_Cache_Purger {

	const REPLACED_ACTION = 'adacomply_pdf_replaced';

	/**
	 * Hook into plugins that purge on their own actions. Called at load time,
	 * before other plugins load, because Cloudflare reads its action list then.
	 */
	public static function init() {
		add_filter( 'cloudflare_purge_url_actions', array( __CLASS__, 'cloudflare_actions' ) );
		add_filter( 'cloudflare_purge_by_url', array( __CLASS__, 'cloudflare_urls' ), 10, 2 );
	}

	/**
	 * Cloudflare purges a post's URLs on each action in this list (callback
	 * purgeCacheByRelevantURLs( $post_ids )). Ours is added, so a replaced PDF
	 * is purged like a deleted attachment, without firing delete_attachment.
	 *
	 * @param array $actions Action names.
	 * @return array
	 */
	public static function cloudflare_actions( $actions ) {
		$actions   = is_array( $actions ) ? $actions : array();
		$actions[] = self::REPLACED_ACTION;
		return $actions;
	}

	/**
	 * Filter cloudflare_purge_by_url( $urls, $post_id ): add the PDF file URL.
	 *
	 * @param array $urls    URLs Cloudflare will purge.
	 * @param int   $post_id Post ID.
	 * @return array
	 */
	public static function cloudflare_urls( $urls, $post_id ) {
		$urls = is_array( $urls ) ? $urls : array();
		if ( 'application/pdf' === get_post_mime_type( (int) $post_id ) && get_post_meta( (int) $post_id, ADAComply_File_Placer::META_STATUS, true ) ) {
			$urls[] = (string) wp_get_attachment_url( (int) $post_id );
		}
		return array_values( array_unique( $urls ) );
	}

	/**
	 * Purge every cache we know about.
	 *
	 * @param string $url           File URL.
	 * @param int    $attachment_id Attachment ID.
	 */
	public static function purge( $url, $attachment_id ) {
		$urls = array_values( array_unique( array_filter( array( $url, (string) get_permalink( $attachment_id ) ) ) ) );
		$done = array();
		foreach ( self::steps( $urls ) as $name => $step ) {
			try {
				if ( $step() ) {
					$done[] = $name;
				}
			} catch ( Throwable $e ) {
				ADAComply_Logger::warning( sprintf( 'Cache purge %s failed for %s: %s', $name, $url, $e->getMessage() ) );
			}
		}
		if ( has_action( self::REPLACED_ACTION ) ) {
			$done[] = 'hooks on ' . self::REPLACED_ACTION;
		}
		/**
		 * A PDF attachment's file was replaced or restored. Cloudflare listens here.
		 *
		 * @param int    $attachment_id Attachment ID.
		 * @param string $url           File URL.
		 */
		do_action( 'adacomply_pdf_replaced', $attachment_id, $url );
		/**
		 * Lets hosts add their own purge for a replaced PDF.
		 *
		 * @param string $url           File URL.
		 * @param int    $attachment_id Attachment ID.
		 */
		do_action( 'adacomply_purge_url', $url, $attachment_id );
		ADAComply_Logger::info( sprintf( 'Cache purge for %s: %s', implode( ' ', $urls ), $done ? implode( ', ', $done ) : 'no cache plugin found' ) );
	}

	/**
	 * One closure per cache plugin. Each returns whether it ran.
	 *
	 * @param string[] $urls URLs to purge.
	 * @return callable[]
	 */
	private static function steps( array $urls ) {
		return array(
			'litespeed'      => function () use ( $urls ) {
				if ( ! has_action( 'litespeed_purge_url' ) ) {
					return false;
				}
				foreach ( $urls as $u ) {
					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own purge action.
					do_action( 'litespeed_purge_url', $u );
				}
				return true;
			},
			'wp_rocket'      => function () use ( $urls ) {
				return function_exists( 'rocket_clean_files' ) ? ( rocket_clean_files( $urls ) || true ) : false;
			},
			'w3tc'           => function () use ( $urls ) {
				if ( ! function_exists( 'w3tc_flush_url' ) ) {
					return false;
				}
				foreach ( $urls as $u ) {
					w3tc_flush_url( $u );
				}
				return true;
			},
			'wp_super_cache' => function () use ( $urls ) {
				if ( ! function_exists( 'wpsc_delete_url_cache' ) ) {
					return false;
				}
				foreach ( $urls as $u ) {
					wpsc_delete_url_cache( $u );
				}
				return true;
			},
			'sg_optimizer'   => function () use ( $urls ) {
				if ( ! function_exists( 'sg_cachepress_purge_cache' ) ) {
					return false;
				}
				foreach ( $urls as $u ) {
					sg_cachepress_purge_cache( $u );
				}
				return true;
			},
			'wp_engine'      => function () {
				if ( class_exists( 'WpeCommon' ) && method_exists( 'WpeCommon', 'purge_varnish_cache' ) ) {
					WpeCommon::purge_varnish_cache();
					return true;
				}
				return false;
			},
		);
	}
}
