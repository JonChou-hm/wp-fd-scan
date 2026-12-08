<?php
/**
 * Signed anonymous static-page builder.
 *
 * @package BrighteryCacheKing
 */

defined( 'ABSPATH' ) || exit;

final class BRIGHTERY_CACHE_KING_Warmer {
	const HOME_HOOK  = 'brightery_cache_king_warm_homepage';
	const QUEUE_HOOK = 'brightery_cache_king_process_static_queue';
	const LOCK_KEY   = 'brightery_cache_king_static_build_lock';

	/** Register background build hooks. */
	public function hooks() {
		add_action( self::HOME_HOOK, array( __CLASS__, 'warm_home' ) );
		add_action( self::QUEUE_HOOK, array( __CLASS__, 'process_queue' ) );
		add_action( 'wp_ajax_brightery_cache_king_static_worker', array( __CLASS__, 'worker' ) );
		add_action( 'wp_ajax_nopriv_brightery_cache_king_static_worker', array( __CLASS__, 'worker' ) );
	}

	/**
	 * Return or create the private header token used by loopback builds.
	 *
	 * @return string
	 */
	public static function token() {
		$token = (string) get_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_TOKEN, '' );
		if ( strlen( $token ) < 32 ) {
			$token = wp_generate_password( 48, false, false );
			update_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_TOKEN, $token, false );
		}
		return $token;
	}

	/**
	 * Whether the current request is a signed anonymous build request.
	 *
	 * @return bool
	 */
	public static function is_warm_request() {
		$provided = isset( $_SERVER['HTTP_X_BRIGHTERY_CACHE_WARM'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_BRIGHTERY_CACHE_WARM'] ) )
			: '';
		$token = (string) get_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_TOKEN, '' );
		return '' !== $provided && strlen( $token ) >= 32 && hash_equals( $token, $provided );
	}

	/** Schedule one homepage build without duplicating events. */
	public static function schedule_home() {
		if ( ! wp_next_scheduled( self::HOME_HOOK ) ) {
			wp_schedule_single_event( time() + 2, self::HOME_HOOK );
		}
	}

	/**
	 * Build a fresh static homepage immediately.
	 *
	 * @return bool
	 */
	public static function warm_home() {
		wp_clear_scheduled_hook( self::HOME_HOOK );
		self::purge_url( home_url( '/' ) );
		$success = self::warm_url( home_url( '/' ) );
		if ( $success ) {
			self::test_home_delivery();
		}
		return $success;
	}

	/**
	 * Verify how a normal anonymous homepage request is delivered.
	 *
	 * @return string STATIC, EARLY, or an empty string when no cache header was seen.
	 */
	public static function test_home_delivery() {
		$headers = array(
			'User-Agent' => 'Brightery-Cache-King-Test/' . BRIGHTERY_CACHE_KING_VERSION,
		);
		$authorization = self::basic_auth_header();
		if ( '' !== $authorization ) {
			$headers['Authorization'] = $authorization;
		}

		$url      = home_url( '/' );
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'     => 20,
				'redirection' => 3,
				'sslverify'   => self::local_ssl_verify( $url ),
				'headers'     => $headers,
				'cookies'     => array(),
			)
		);

		$mode = is_wp_error( $response )
			? ''
			: strtoupper( (string) wp_remote_retrieve_header( $response, 'x-brightery-cache-mode' ) );
		$mode = in_array( $mode, array( 'STATIC', 'EARLY' ), true ) ? $mode : '';

		$progress                         = get_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_PROGRESS, array() );
		$progress                         = is_array( $progress ) ? $progress : array();
		$progress['delivery_mode']        = $mode;
		$progress['delivery_test_time']   = time();
		$progress['delivery_test_code']   = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$progress['delivery_test_error']  = is_wp_error( $response ) ? $response->get_error_message() : '';
		update_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_PROGRESS, $progress, false );

		return $mode;
	}

	/**
	 * Fetch one local public URL as a signed, cookie-free anonymous request.
	 *
	 * @param string $url Local URL.
	 * @return bool
	 */
	public static function warm_url( $url ) {
		if ( ! self::is_local_url( $url ) ) {
			return false;
		}

		$headers = array(
			'Cache-Control'           => 'no-cache',
			'X-Brightery-Cache-Warm' => self::token(),
			'User-Agent'              => 'Brightery-Cache-King/' . BRIGHTERY_CACHE_KING_VERSION,
		);
		$authorization = self::basic_auth_header();
		if ( '' !== $authorization ) {
			$headers['Authorization'] = $authorization;
		}

		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'     => 20,
				'redirection' => 3,
				'sslverify'   => self::local_ssl_verify( $url ),
				'headers'     => $headers,
				'cookies'     => array(),
			)
		);

		$success = ! is_wp_error( $response )
			&& 200 === (int) wp_remote_retrieve_response_code( $response )
			&& self::cache_exists_for_url( $url );

		$progress = get_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_PROGRESS, array() );
		$progress = is_array( $progress ) ? $progress : array();
		if ( 'building' !== ( isset( $progress['status'] ) ? $progress['status'] : '' ) ) {
			$progress['status'] = $success ? 'homepage_ready' : 'homepage_failed';
		}
		$progress['last_url']      = esc_url_raw( $url );
		$progress['last_time']     = time();
		$progress['last_error']    = is_wp_error( $response ) ? $response->get_error_message() : '';
		$progress['response_code'] = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		update_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_PROGRESS, $progress, false );

		return $success;
	}

	/**
	 * Create a background queue for every public page and post.
	 *
	 * @return array{total:int,queued:int}
	 */
	public static function queue_site() {
		BRIGHTERY_CACHE_KING_Cache::purge_all( 'static_build' );
		wp_clear_scheduled_hook( self::HOME_HOOK );

		$urls = self::public_urls();
		update_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_QUEUE, $urls, false );
		update_option(
			BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_PROGRESS,
			array(
				'status'     => 'building',
				'total'      => count( $urls ),
				'completed'  => 0,
				'failed'     => 0,
				'last_time'  => time(),
			),
			false
		);

		wp_clear_scheduled_hook( self::QUEUE_HOOK );
		wp_schedule_single_event( time() + 1, self::QUEUE_HOOK );

		return array( 'total' => count( $urls ), 'queued' => count( $urls ) );
	}

	/** Start the signed background worker after the homepage is ready. */
	public static function start_queue() {
		self::dispatch_worker();
	}

	/** Handle one signed background worker request. */
	public static function worker() {
		if ( ! self::is_warm_request() ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}
		self::process_queue();
		wp_die( 'OK' );
	}

	/** Process a small build batch, then reschedule until finished. */
	public static function process_queue() {
		if ( get_transient( self::LOCK_KEY ) ) {
			return;
		}
		set_transient( self::LOCK_KEY, 1, MINUTE_IN_SECONDS );

		$queue    = get_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_QUEUE, array() );
		$progress = get_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_PROGRESS, array() );
		$queue    = is_array( $queue ) ? array_values( $queue ) : array();
		$progress = is_array( $progress ) ? $progress : array();

		if ( empty( $queue ) ) {
			$progress['status']    = 'complete';
			$progress['last_time'] = time();
			update_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_PROGRESS, $progress, false );
			delete_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_QUEUE );
			delete_transient( self::LOCK_KEY );
			return;
		}

		$batch_size = max( 1, min( 20, (int) apply_filters( 'brightery_cache_king_build_batch_size', 5 ) ) );
		$batch      = array_splice( $queue, 0, $batch_size );
		foreach ( $batch as $url ) {
			if ( self::warm_url( $url ) ) {
				$progress['completed'] = isset( $progress['completed'] ) ? (int) $progress['completed'] + 1 : 1;
			} else {
				$progress['failed'] = isset( $progress['failed'] ) ? (int) $progress['failed'] + 1 : 1;
			}
		}

		$progress['status']    = empty( $queue ) ? 'complete' : 'building';
		$progress['last_time'] = time();
		update_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_PROGRESS, $progress, false );

		if ( empty( $queue ) ) {
			delete_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_QUEUE );
			delete_transient( self::LOCK_KEY );
			return;
		}

		update_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_QUEUE, $queue, false );
		wp_schedule_single_event( time() + 5, self::QUEUE_HOOK );
		delete_transient( self::LOCK_KEY );
		self::dispatch_worker();
	}

	/** Cancel a pending full-site build. */
	public static function cancel_queue() {
		delete_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_QUEUE );
		delete_transient( self::LOCK_KEY );
		wp_clear_scheduled_hook( self::QUEUE_HOOK );
		$progress = get_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_PROGRESS, array() );
		$progress = is_array( $progress ) ? $progress : array();
		$progress['status']    = 'cancelled';
		$progress['last_time'] = time();
		update_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_PROGRESS, $progress, false );
	}

	/** @return array<string,mixed> */
	public static function status() {
		$file     = BRIGHTERY_CACHE_KING_Utils::home_cache_file();
		$progress = get_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_PROGRESS, array() );
		return array(
			'home_cached' => false !== $file && is_file( $file ),
			'home_file'   => false === $file ? '' : $file,
			'progress'    => is_array( $progress ) ? $progress : array(),
			'queued'      => count( (array) get_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_QUEUE, array() ) ),
		);
	}

	/** @return string[] */
	private static function public_urls() {
		$urls = array( home_url( '/' ) );
		if ( ! get_option( 'permalink_structure' ) ) {
			return $urls;
		}
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $post_types['attachment'] );

		foreach ( $post_types as $post_type ) {
			if ( ! empty( $post_type->has_archive ) ) {
				$archive = get_post_type_archive_link( $post_type->name );
				if ( $archive ) {
					$urls[] = $archive;
				}
			}
		}

		$ids = get_posts(
			array(
				'post_type'              => array_keys( $post_types ),
				'post_status'            => 'publish',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		foreach ( $ids as $post_id ) {
			$url = get_permalink( $post_id );
			if ( $url ) {
				$urls[] = $url;
			}
		}

		$urls = array_values( array_unique( array_filter( $urls ) ) );
		$urls = array_slice( $urls, 0, max( 1, (int) apply_filters( 'brightery_cache_king_build_url_limit', 10000 ) ) );
		return apply_filters( 'brightery_cache_king_build_urls', $urls );
	}

	/** @return bool */
	private static function purge_url( $url ) {
		$file = self::cache_file_for_url( $url );
		if ( false === $file ) {
			return false;
		}
		foreach ( array( $file, $file . '.gz', $file . '.lock' ) as $target ) {
			if ( file_exists( $target ) ) {
				wp_delete_file( $target );
			}
		}
		return true;
	}

	/** @return bool */
	private static function cache_exists_for_url( $url ) {
		$file = self::cache_file_for_url( $url );
		return false !== $file && is_file( $file ) && filesize( $file ) > 100;
	}

	/** @return string|false */
	private static function cache_file_for_url( $url ) {
		$parts = wp_parse_url( $url );
		$site  = BRIGHTERY_CACHE_KING_Utils::current_site();
		if ( empty( $parts['host'] ) || BRIGHTERY_CACHE_KING_Utils::normalize_host( $parts['host'] ) !== $site['host'] ) {
			return false;
		}
		return BRIGHTERY_CACHE_KING_Utils::cache_file_for_request(
			isset( $parts['path'] ) ? $parts['path'] : '/',
			$site['path'],
			$site['host']
		);
	}

	/** @return bool */
	private static function is_local_url( $url ) {
		return false !== self::cache_file_for_url( $url );
	}

	/** Fire the next queue batch without depending on a frontend visit. */
	private static function dispatch_worker() {
		$headers = array(
			'X-Brightery-Cache-Warm' => self::token(),
			'User-Agent'              => 'Brightery-Cache-King-Worker/' . BRIGHTERY_CACHE_KING_VERSION,
		);
		$authorization = self::basic_auth_header();
		if ( '' !== $authorization ) {
			$headers['Authorization'] = $authorization;
		}

		wp_safe_remote_post(
			admin_url( 'admin-ajax.php' ),
			array(
				'timeout'   => 1,
				'blocking'  => false,
				'sslverify' => self::local_ssl_verify( admin_url( 'admin-ajax.php' ) ),
				'headers'   => $headers,
				'body'      => array( 'action' => 'brightery_cache_king_static_worker' ),
				'cookies'   => array(),
			)
		);
	}

	/** @return string */
	private static function basic_auth_header() {
		if ( ! isset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] ) ) {
			return '';
		}

		$user = sanitize_text_field( wp_unslash( $_SERVER['PHP_AUTH_USER'] ) );
		$pass = sanitize_text_field( wp_unslash( $_SERVER['PHP_AUTH_PW'] ) );
		return 'Basic ' . base64_encode( $user . ':' . $pass );
	}

	/** @return bool */
	private static function local_ssl_verify( $url ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- This is a WordPress core HTTP API filter.
		return (bool) apply_filters( 'https_local_ssl_verify', false, $url );
	}
}
