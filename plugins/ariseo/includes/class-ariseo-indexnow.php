<?php
/**
 * IndexNow: tells Bing, Yandex, Naver, Seznam and others about new and updated pages.
 *
 * Off by default. Only page URLs are sent, never visitor data.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * IndexNow.
 */
class AriSEO_IndexNow {

	const QUEUE = 'ariseo_indexnow_queue';
	const LOG   = 'ariseo_indexnow_log';
	const EVENT = 'ariseo_indexnow_send';
	const TRIES = 'ariseo_indexnow_tries';
	const LOCK  = 'ariseo_indexnow_lock';

	/**
	 * Query variable that serves the key on sites with plain permalinks.
	 */
	const KEY_VAR = 'ariseo_indexnow_key';

	/**
	 * Waits between retries after a temporary failure. Retrying on a fixed short timer is
	 * what IndexNow's spam protection (429) reacts to, so each wait is longer.
	 */
	const DELAYS = array( 600, 1800, 7200, 21600, 86400 );

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'serve_key' ), 0 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_status' ), 10, 3 );
		add_action( 'post_updated', array( __CLASS__, 'on_update' ), 10, 3 );
		add_action( self::EVENT, array( __CLASS__, 'send' ) );
	}

	/**
	 * Whether IndexNow is active for this site.
	 *
	 * @return bool
	 */
	public static function active() {
		$active = AriSEO_Options::get( 'indexnow_enabled' )
			&& '' !== self::key()
			&& '0' !== (string) get_option( 'blog_public' )
			&& AriSEO_Compat::output_enabled()
			&& 'production' === wp_get_environment_type();
		/**
		 * Whether to send IndexNow pings (default: enabled, public, production site).
		 *
		 * @param bool $active Active.
		 */
		return (bool) apply_filters( 'ariseo_indexnow_active', $active );
	}

	/**
	 * The site's key.
	 *
	 * @return string
	 */
	public static function key() {
		$key = (string) AriSEO_Options::get( 'indexnow_key' );
		return preg_match( '/^[a-f0-9]{32}$/', $key ) ? $key : '';
	}

	/**
	 * Create a key if none exists.
	 *
	 * @return string
	 */
	public static function ensure_key() {
		$key = self::key();
		if ( '' === $key ) {
			$key = md5( wp_generate_password( 40, true, true ) . home_url() );
			AriSEO_Options::update( array( 'indexnow_key' => $key ) );
		}
		return $key;
	}

	/**
	 * Where search engines can read the key. Pretty permalinks: /{key}.txt. Plain permalinks
	 * cannot route /{key}.txt (the server answers 404 before WordPress runs), so the key is
	 * served from the home page with a query variable instead; IndexNow allows any keyLocation
	 * on the same host, and a key at the site root covers every URL.
	 *
	 * @param string $host Host to build the address for (default: the site's).
	 * @return string
	 */
	public static function key_url( $host = '' ) {
		$key = self::key();
		$url = '' === (string) get_option( 'permalink_structure' )
			? add_query_arg( self::KEY_VAR, $key, home_url( '/' ) )
			: home_url( '/' . $key . '.txt' );
		$home = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( '' !== $host && '' !== $home && strtolower( $host ) !== strtolower( $home ) ) {
			$url = preg_replace( '#^(https?://)' . preg_quote( $home, '#' ) . '#i', '$1' . $host, $url, 1 );
		}
		return $url;
	}

	/**
	 * Hosts AriSEO may submit URLs for: the site's own, plus any added by a filter
	 * (for example one domain per language served by the same WordPress).
	 *
	 * @return string[] Lower-case host names.
	 */
	public static function hosts() {
		$hosts = array( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		/**
		 * Host names whose URLs may be sent to IndexNow. Each host must serve the same key.
		 *
		 * @param string[] $hosts Hosts.
		 */
		$hosts = (array) apply_filters( 'ariseo_indexnow_hosts', $hosts );
		return array_values( array_unique( array_filter( array_map( 'strtolower', array_map( 'strval', $hosts ) ) ) ) );
	}

	/**
	 * Serve the key so search engines can confirm site ownership.
	 *
	 * @param WP $wp Request.
	 */
	public static function serve_key( $wp ) {
		$key = self::key();
		if ( '' === $key || ! AriSEO_Options::get( 'indexnow_enabled' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public, read-only key file.
		$asked = isset( $_GET[ self::KEY_VAR ] ) ? sanitize_key( wp_unslash( $_GET[ self::KEY_VAR ] ) ) : '';
		if ( $key . '.txt' === $wp->request || $key === $asked ) {
			if ( ! headers_sent() ) {
				status_header( 200 );
				header( 'Content-Type: text/plain; charset=UTF-8' );
				header( 'X-Robots-Tag: noindex', true );
			}
			echo esc_html( $key );
			exit;
		}
	}

	/**
	 * Queue a post when it is published.
	 *
	 * @param string  $new  New status.
	 * @param string  $old  Old status.
	 * @param WP_Post $post Post.
	 */
	public static function on_status( $new, $old, $post ) {
		if ( 'publish' === $new && 'publish' !== $old ) {
			self::queue_post( $post );
		}
	}

	/**
	 * Queue a post when a published post is updated.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $after   After.
	 * @param WP_Post $before  Before.
	 */
	public static function on_update( $post_id, $after, $before ) {
		if ( 'publish' === $after->post_status && 'publish' === $before->post_status ) {
			self::queue_post( $after );
		}
	}

	/**
	 * Add a post's URL to the queue.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function queue_post( $post ) {
		if ( ! $post instanceof WP_Post || ! self::active() ) {
			return;
		}
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) || '' !== $post->post_password ) {
			return;
		}
		if ( ! in_array( $post->post_type, AriSEO_Context::indexable_post_types(), true ) || '1' === AriSEO_Meta::post( $post->ID, 'noindex' ) ) {
			return;
		}
		$url = get_permalink( $post );
		if ( ! $url ) {
			return;
		}
		self::queue_url( $url );
	}

	/**
	 * Queue a URL and schedule a send in a moment (batches several saves).
	 *
	 * @param string $url URL.
	 */
	public static function queue_url( $url ) {
		self::add_to_queue( array( $url ) );
		if ( ! wp_next_scheduled( self::EVENT ) ) {
			wp_schedule_single_event( time() + 30, self::EVENT );
		}
	}

	/**
	 * Take a short lock on the queue, so two saves at once cannot drop each other's URLs.
	 * Same approach as WordPress's own upgrader lock: an INSERT IGNORE is atomic.
	 *
	 * @param float $wait Seconds to wait for another process.
	 * @return bool
	 */
	public static function lock( $wait = 2.0 ) {
		global $wpdb;
		$until = microtime( true ) + $wait;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- an atomic lock cannot go through the options cache.
			if ( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' )", self::LOCK, (string) time() ) ) ) {
				return true;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see above.
			$since = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) );
			if ( $since && $since < time() - 60 ) {
				// A crashed request left it behind; take it over.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see above.
				if ( $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) time(), self::LOCK, (string) $since ) ) ) {
					return true;
				}
			}
			usleep( 100000 );
		} while ( microtime( true ) < $until );
		return false;
	}

	/**
	 * Release the queue lock.
	 */
	public static function unlock() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the lock is not cached.
		$wpdb->delete( $wpdb->options, array( 'option_name' => self::LOCK ) );
	}

	/**
	 * The queue as stored now (not an earlier cached copy).
	 *
	 * @return string[]
	 */
	private static function read_queue() {
		wp_cache_delete( self::QUEUE, 'options' );
		$queue = get_option( self::QUEUE, array() );
		return is_array( $queue ) ? $queue : array();
	}

	/**
	 * Add URLs to the queue under the lock (newest 1,000 kept).
	 *
	 * @param string[] $urls URLs.
	 */
	public static function add_to_queue( array $urls ) {
		$locked = self::lock();
		$queue  = self::read_queue();
		$merged = array_values( array_unique( array_merge( $queue, array_map( 'strval', $urls ) ) ) );
		if ( $merged !== $queue ) {
			update_option( self::QUEUE, array_slice( $merged, -1000 ), false );
		}
		// Without the lock the URL is still written: a rare lost URL beats a lost save.
		if ( $locked ) {
			self::unlock();
		}
	}

	/**
	 * Send queued URLs: one request per host.
	 *
	 * @return array|null Log entry for the site's own host (or the first host sent).
	 */
	public static function send() {
		if ( ! self::active() ) {
			return null;
		}
		if ( ! self::lock() ) {
			// Another process is writing; try again shortly.
			if ( ! wp_next_scheduled( self::EVENT ) ) {
				wp_schedule_single_event( time() + 60, self::EVENT );
			}
			return null;
		}
		$queue = self::read_queue();
		delete_option( self::QUEUE );
		self::unlock();
		if ( ! $queue ) {
			return null;
		}
		$allowed = self::hosts();
		$groups  = array();
		foreach ( $queue as $url ) {
			$host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
			if ( in_array( $host, $allowed, true ) ) {
				$groups[ $host ][] = (string) $url;
			}
		}
		if ( ! $groups ) {
			return null;
		}
		// The site's own host first, so its result is the one returned.
		$own = $allowed[0];
		if ( isset( $groups[ $own ] ) ) {
			$groups = array( $own => $groups[ $own ] ) + $groups;
		}
		$entries = array();
		$retry   = array();
		$wait    = 0;
		foreach ( $groups as $host => $urls ) {
			list( $entry, $failed, $after ) = self::post( $host, array_slice( $urls, 0, 10000 ) );
			$entries[] = $entry;
			if ( $failed ) {
				$retry = array_merge( $retry, $urls );
				$wait  = max( $wait, $after );
			}
		}
		if ( ! $retry ) {
			delete_option( self::TRIES );
		} else {
			$tries = (int) get_option( self::TRIES, 0 ) + 1;
			foreach ( $entries as $i => $entry ) {
				if ( ! empty( $entry['retry'] ) ) {
					$entries[ $i ]['try']   = $tries;
					$entries[ $i ]['tries'] = count( self::DELAYS );
				}
			}
			if ( $tries > count( self::DELAYS ) ) {
				// Give up on this batch rather than keep knocking; later edits queue new pages.
				foreach ( $entries as $i => $entry ) {
					if ( ! empty( $entry['retry'] ) ) {
						$entries[ $i ]['gave_up'] = true;
					}
				}
				delete_option( self::TRIES );
				wp_clear_scheduled_hook( self::EVENT );
			} else {
				update_option( self::TRIES, $tries, false );
				self::add_to_queue( $retry );
				$next = time() + max( self::DELAYS[ $tries - 1 ], $wait );
				foreach ( $entries as $i => $entry ) {
					if ( ! empty( $entry['retry'] ) ) {
						$entries[ $i ]['next'] = $next;
					}
				}
				wp_clear_scheduled_hook( self::EVENT );
				wp_schedule_single_event( $next, self::EVENT );
			}
		}
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		foreach ( $entries as $entry ) {
			unset( $entry['retry'] );
			array_unshift( $log, $entry );
		}
		update_option( self::LOG, array_slice( $log, 0, 20 ), false );
		$first = $entries[0];
		unset( $first['retry'] );
		return $first;
	}

	/**
	 * Send one host's URLs.
	 *
	 * @param string   $host Host.
	 * @param string[] $urls URLs on that host.
	 * @return array [ log entry, whether to retry, seconds the server asked to wait ].
	 */
	private static function post( $host, array $urls ) {
		$key = self::key();
		/**
		 * IndexNow endpoint. api.indexnow.org shares submissions with all participating engines.
		 *
		 * @param string $endpoint URL.
		 */
		$endpoint = apply_filters( 'ariseo_indexnow_endpoint', 'https://api.indexnow.org/indexnow' );
		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 10,
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => wp_json_encode(
					array(
						'host'        => $host,
						'key'         => $key,
						'keyLocation' => self::key_url( $host ),
						'urlList'     => $urls,
					)
				),
			)
		);
		$code  = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$entry = array(
			'time'  => time(),
			'count' => count( $urls ),
			'urls'  => array_slice( $urls, 0, 5 ),
			'code'  => $code,
			'error' => is_wp_error( $response ) ? $response->get_error_message() : '',
		);
		$retry = in_array( $code, array( 0, 429, 500, 502, 503, 504 ), true );
		if ( $retry ) {
			$entry['retry'] = true;
		}
		$after = $retry && ! is_wp_error( $response ) ? self::retry_after( wp_remote_retrieve_header( $response, 'retry-after' ) ) : 0;
		return array( $entry, $retry, $after );
	}

	/**
	 * Seconds to wait from a Retry-After header (seconds or an HTTP date), capped at a day.
	 *
	 * @param string|array $header Header value.
	 * @return int
	 */
	public static function retry_after( $header ) {
		$header = is_array( $header ) ? (string) reset( $header ) : trim( (string) $header );
		if ( '' === $header ) {
			return 0;
		}
		if ( ctype_digit( $header ) ) {
			$wait = (int) $header;
		} else {
			$when = strtotime( $header );
			$wait = false === $when ? 0 : $when - time();
		}
		return max( 0, min( DAY_IN_SECONDS, $wait ) );
	}

	/**
	 * Result text for a log entry, including when the next try happens.
	 *
	 * @param array $entry Log entry.
	 * @return string
	 */
	public static function describe_entry( $entry ) {
		$text = self::describe( isset( $entry['code'] ) ? (int) $entry['code'] : 0 );
		if ( ! empty( $entry['gave_up'] ) ) {
			/* translators: %d: number of tries */
			return $text . '. ' . sprintf( __( 'Stopped after %d tries. Pages you publish or update later are sent as usual.', 'ariseo' ), count( self::DELAYS ) );
		}
		if ( ! empty( $entry['next'] ) ) {
			/* translators: 1: try number, 2: number of tries, 3: date and time */
			return $text . '. ' . sprintf( __( 'Try %1$d of %2$d; next try %3$s.', 'ariseo' ), (int) $entry['try'], (int) $entry['tries'], wp_date( get_option( 'time_format' ) . ', ' . get_option( 'date_format' ), (int) $entry['next'] ) );
		}
		return $text;
	}

	/**
	 * Plain-language meaning of an IndexNow status code.
	 *
	 * @param int $code HTTP code.
	 * @return string
	 */
	public static function describe( $code ) {
		switch ( (int) $code ) {
			case 200:
			case 202:
				return __( 'Accepted', 'ariseo' );
			case 400:
				return __( 'Bad request', 'ariseo' );
			case 403:
				return __( 'Key not found on the site yet', 'ariseo' );
			case 422:
				return __( 'URLs do not belong to this site', 'ariseo' );
			case 429:
				return __( 'IndexNow is limiting requests from this site', 'ariseo' );
			case 0:
				return __( 'Could not connect', 'ariseo' );
		}
		/* translators: %d: HTTP status code */
		return sprintf( __( 'Status %d', 'ariseo' ), $code );
	}
}
