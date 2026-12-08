<?php
/**
 * The IndexNow submission log.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\IndexNow;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the last 100 submissions, each with its time, status and the start of the response. It also records the
 * last status on each submitted post, for the posts list.
 */
final class Log {

	/**
	 * Option holding the entries, newest first.
	 */
	const OPTION = 'upgeoseo_indexnow_log';

	/**
	 * Post meta holding the post's last submission: {time, status}.
	 */
	const META = 'upgeoseo_indexnow_last';

	/**
	 * Entries kept.
	 */
	const MAX = 100;

	/**
	 * Records one request.
	 *
	 * @param Result             $result The outcome.
	 * @param array<string, int> $batch  URL => origin, as queued.
	 */
	public static function record( Result $result, array $batch ): void {
		self::push(
			array(
				'time'    => time(),
				'status'  => $result->status,
				'count'   => $result->count,
				'message' => $result->message,
				'body'    => $result->body,
				'urls'    => array_slice( array_keys( $batch ), 0, 5 ),
			)
		);
		$limit = (int) apply_filters( 'upgeoseo_indexnow_meta_limit', 2000 );
		if ( count( $batch ) > $limit ) {
			return;
		}
		foreach ( $batch as $origin ) {
			$post_id = abs( $origin );
			if ( $post_id > 0 && false !== get_post_status( $post_id ) ) {
				update_post_meta(
					$post_id,
					self::META,
					array(
						'time'   => time(),
						'status' => $result->status,
					)
				);
			}
		}
	}

	/**
	 * Records a note that is not a request, such as dropped URLs.
	 *
	 * @param string $message The note.
	 */
	public static function note( string $message ): void {
		self::push(
			array(
				'time'    => time(),
				'status'  => 0,
				'count'   => 0,
				'message' => $message,
				'body'    => '',
				'urls'    => array(),
			)
		);
	}

	/**
	 * The entries, newest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function entries(): array {
		$entries = get_option( self::OPTION, array() );
		return is_array( $entries ) ? array_values( $entries ) : array();
	}

	/**
	 * Adds an entry and trims the log.
	 *
	 * @param array<string, mixed> $entry The entry.
	 */
	private static function push( array $entry ): void {
		$entries = self::entries();
		array_unshift( $entries, $entry );
		update_option( self::OPTION, array_slice( $entries, 0, self::MAX ), false );
	}
}
