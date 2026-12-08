<?php
/**
 * Public response capture and automatic cache invalidation.
 *
 * @package BrighteryCacheKing
 */

defined( 'ABSPATH' ) || exit;

final class BRIGHTERY_CACHE_KING_Cache {
	/** @var array<string,mixed>|null */
	private $capture;

	/** @var bool */
	private static $purged_this_request = false;

	/** Register cache and purge hooks. */
	public function hooks() {
		add_action( 'template_redirect', array( $this, 'start_capture' ), -1000 );

		add_action( 'save_post', array( $this, 'on_post_change' ), 20, 2 );
		add_action( 'deleted_post', array( $this, 'on_post_deleted' ) );
		add_action( 'trashed_post', array( $this, 'on_post_deleted' ) );
		add_action( 'untrashed_post', array( $this, 'on_post_deleted' ) );
		add_action( 'comment_post', array( $this, 'on_comment_change' ) );
		add_action( 'edit_comment', array( $this, 'on_comment_change' ) );
		add_action( 'delete_comment', array( $this, 'on_comment_change' ) );
		add_action( 'wp_set_comment_status', array( $this, 'on_comment_change' ) );
		add_action( 'created_term', array( $this, 'on_taxonomy_change' ) );
		add_action( 'edited_term', array( $this, 'on_taxonomy_change' ) );
		add_action( 'delete_term', array( $this, 'on_taxonomy_change' ) );
		add_action( 'set_object_terms', array( $this, 'on_taxonomy_change' ) );
		add_action( 'wp_update_nav_menu', array( $this, 'on_structural_change' ) );
		add_action( 'customize_save_after', array( $this, 'on_structural_change' ) );
		add_action( 'switch_theme', array( $this, 'on_structural_change' ) );
		add_action( 'activated_plugin', array( $this, 'on_structural_change' ) );
		add_action( 'deactivated_plugin', array( $this, 'on_structural_change' ) );
		add_action( 'upgrader_process_complete', array( $this, 'on_structural_change' ) );
		add_action( 'updated_option', array( $this, 'on_option_change' ), 10, 3 );
	}

	/**
	 * Start buffering a cacheable frontend response.
	 *
	 * @return void
	 */
	public function start_capture() {
		$settings = BRIGHTERY_CACHE_KING_Utils::settings();
		$is_warm  = BRIGHTERY_CACHE_KING_Warmer::is_warm_request();
		if ( empty( $settings['enabled'] ) || ! $this->is_cacheable_request( $settings ) ) {
			if ( ! headers_sent() ) {
				header( 'X-Brightery-Cache: BYPASS' );
			}
			return;
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$parts       = wp_parse_url( $request_uri );
		$site  = BRIGHTERY_CACHE_KING_Utils::current_site();
		$file  = BRIGHTERY_CACHE_KING_Utils::cache_file_for_request(
			isset( $parts['path'] ) ? $parts['path'] : '/',
			$site['path'],
			$site['host']
		);

		if ( false === $file ) {
			return;
		}

		$this->capture = array(
			'file'     => $file,
			'settings' => $settings,
			'is_warm'  => $is_warm,
		);

		if ( ! headers_sent() ) {
			header( 'X-Brightery-Cache: MISS' );
		}
		add_action( 'wp_finalized_template_enhancement_output_buffer', array( $this, 'store_response' ), PHP_INT_MAX, 1 );
	}

	/**
	 * Store a completed successful HTML response.
	 *
	 * @param string $html Final template enhancement output.
	 * @return void
	 */
	public function store_response( $html ) {
		$is_warm = is_array( $this->capture ) && ! empty( $this->capture['is_warm'] );
		if ( ! is_array( $this->capture ) || ! $this->is_cacheable_response( $html, $is_warm ) ) {
			return;
		}

		$file     = $this->capture['file'];
		$settings = $this->capture['settings'];
		$directory = dirname( $file );
		if ( ! is_dir( $directory ) && ! wp_mkdir_p( $directory ) ) {
			return;
		}

		$written = BRIGHTERY_CACHE_KING_Utils::atomic_write( $file, $html );
		if ( $written && ! empty( $settings['gzip'] ) && function_exists( 'gzencode' ) ) {
			$compressed = gzencode( $html, 6 );
			if ( false !== $compressed ) {
				BRIGHTERY_CACHE_KING_Utils::atomic_write( $file . '.gz', $compressed );
			}
		} elseif ( empty( $settings['gzip'] ) && file_exists( $file . '.gz' ) ) {
			wp_delete_file( $file . '.gz' );
		}

	}

	/**
	 * Determine whether WordPress may safely turn this request into public HTML.
	 *
	 * @param array<string,mixed> $settings Active settings.
	 * @return bool
	 */
	private function is_cacheable_request( $settings ) {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'GET' !== $method || is_admin() || is_user_logged_in() ) {
			return false;
		}

		if ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) {
			return false;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST || defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			return false;
		}
		if ( wp_doing_ajax() || wp_doing_cron() || is_feed() || is_trackback() || is_robots() || is_favicon() ) {
			return false;
		}
		if ( is_search() || is_preview() || is_404() || is_customize_preview() || post_password_required() ) {
			return false;
		}

		if ( ( ! empty( $_SERVER['HTTP_AUTHORIZATION'] ) || ! empty( $_SERVER['PHP_AUTH_USER'] ) ) && ! BRIGHTERY_CACHE_KING_Warmer::is_warm_request() ) {
			return false;
		}
		if ( isset( $_SERVER['HTTP_X_REQUESTED_WITH'] ) && 'xmlhttprequest' === strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_REQUESTED_WITH'] ) ) ) ) {
			return false;
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$parts       = wp_parse_url( $request_uri );
		$path        = isset( $parts['path'] ) ? rawurldecode( $parts['path'] ) : '/';
		$query       = isset( $parts['query'] ) ? $parts['query'] : '';

		$blocked_core_paths = array( '/wp-admin', '/wp-login.php', '/wp-cron.php', '/xmlrpc.php', '/wp-json' );
		foreach ( $blocked_core_paths as $blocked ) {
			if ( $path === $blocked || 0 === strpos( $path, $blocked . '/' ) ) {
				return false;
			}
		}

		if ( ! $this->query_is_ignored( $query, BRIGHTERY_CACHE_KING_Utils::lines( $settings['ignored_query_args'] ) ) ) {
			return false;
		}
		if ( $this->path_is_excluded( $path, BRIGHTERY_CACHE_KING_Utils::lines( $settings['excluded_paths'] ) ) ) {
			return false;
		}
		if ( $this->has_excluded_cookie( isset( $_SERVER['HTTP_COOKIE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_COOKIE'] ) ) : '', BRIGHTERY_CACHE_KING_Utils::lines( $settings['excluded_cookies'] ) ) ) {
			return false;
		}

		/**
		 * Filter whether the current frontend request may be cached.
		 *
		 * @param bool                 $cacheable Whether it is cacheable.
		 * @param array<string,mixed>  $settings  Active settings.
		 */
		return (bool) apply_filters( 'brightery_cache_king_cacheable_request', true, $settings );
	}

	/** @return bool */
	private function query_is_ignored( $query, $patterns ) {
		if ( '' === (string) $query ) {
			return true;
		}

		parse_str( $query, $args );
		if ( empty( $args ) ) {
			return false;
		}

		foreach ( array_keys( $args ) as $key ) {
			$matched = false;
			foreach ( $patterns as $pattern ) {
				$matched = '*' === substr( $pattern, -1 )
					? 0 === strpos( $key, substr( $pattern, 0, -1 ) )
					: hash_equals( (string) $pattern, (string) $key );
				if ( $matched ) {
					break;
				}
			}
			if ( ! $matched ) {
				return false;
			}
		}
		return true;
	}

	/** @return bool */
	private function path_is_excluded( $path, $patterns ) {
		$path = '/' . ltrim( (string) $path, '/' );
		foreach ( $patterns as $pattern ) {
			$pattern = '/' . trim( $pattern, '/' );
			if ( '/' !== $pattern && ( $path === $pattern || 0 === strpos( $path, $pattern . '/' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** @return bool */
	private function has_excluded_cookie( $header, $patterns ) {
		foreach ( explode( ';', (string) $header ) as $cookie ) {
			$name = trim( strstr( $cookie, '=', true ) ?: $cookie );
			foreach ( $patterns as $pattern ) {
				if ( '' !== $pattern && 0 === stripos( $name, $pattern ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Validate the final response after WordPress and the theme finish rendering.
	 *
	 * @param string $html    Response body.
	 * @param bool   $is_warm Whether this is a signed anonymous build.
	 * @return bool
	 */
	private function is_cacheable_response( $html, $is_warm = false ) {
		if ( strlen( $html ) < 100 || ! preg_match( '/<(?:!doctype\s+html|html)(?:\s|>)/i', $html ) ) {
			return false;
		}

		$status = http_response_code();
		if ( false !== $status && 200 !== (int) $status ) {
			return false;
		}

		$content_type = '';
		foreach ( headers_list() as $header ) {
			if ( ! $is_warm && 0 === stripos( $header, 'Set-Cookie:' ) ) {
				return false;
			}
			if ( 0 === stripos( $header, 'Cache-Control:' ) && preg_match( '/(?:private|no-store)/i', $header ) ) {
				return false;
			}
			if ( 0 === stripos( $header, 'Content-Type:' ) ) {
				$content_type = strtolower( $header );
			}
		}

		if ( '' !== $content_type && false === strpos( $content_type, 'text/html' ) && false === strpos( $content_type, 'application/xhtml+xml' ) ) {
			return false;
		}

		/**
		 * Filter whether the completed HTML response may be stored.
		 *
		 * @param bool   $cacheable Whether it is cacheable.
		 * @param string $html      Full response body.
		 */
		return (bool) apply_filters( 'brightery_cache_king_cacheable_response', true, $html );
	}

	/** Purge when a meaningful post changes. */
	public function on_post_change( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'auto-draft' === $post->post_status ) {
			return;
		}
		$this->maybe_auto_purge( 'content_updated' );
	}

	/** Purge after post deletion/status changes. */
	public function on_post_deleted() {
		$this->maybe_auto_purge( 'content_removed' );
	}

	/** Purge after public comments change. */
	public function on_comment_change() {
		$this->maybe_auto_purge( 'comments_updated' );
	}

	/** Purge after taxonomy relationships or terms change. */
	public function on_taxonomy_change() {
		$this->maybe_auto_purge( 'taxonomy_updated' );
	}

	/** Purge after theme, menu, plugin, or updater changes. */
	public function on_structural_change() {
		$this->maybe_auto_purge( 'site_structure_updated' );
	}

	/**
	 * Purge when an option known to affect public output changes.
	 *
	 * @param string $option    Option name.
	 * @param mixed  $old_value Previous value.
	 * @param mixed  $value     New value.
	 * @return void
	 */
	public function on_option_change( $option, $old_value, $value ) {
		unset( $old_value, $value );
		$public_options = array(
			'blogname', 'blogdescription', 'show_on_front', 'page_on_front', 'page_for_posts',
			'permalink_structure', 'category_base', 'tag_base', 'sidebars_widgets', 'stylesheet', 'template',
		);
		if ( in_array( $option, $public_options, true ) || 0 === strpos( $option, 'theme_mods_' ) ) {
			$this->maybe_auto_purge( 'public_setting_updated' );
		}
	}

	/** @return void */
	private function maybe_auto_purge( $reason ) {
		$settings = BRIGHTERY_CACHE_KING_Utils::settings();
		if ( ! empty( $settings['auto_purge'] ) ) {
			self::purge_all( $reason );
		}
	}

	/**
	 * Remove all generated page files.
	 *
	 * @param string $reason Short machine-readable reason.
	 * @return bool
	 */
	public static function purge_all( $reason = 'manual' ) {
		if ( self::$purged_this_request ) {
			return true;
		}
		self::$purged_this_request = true;

		$success = BRIGHTERY_CACHE_KING_Utils::delete_tree( BRIGHTERY_CACHE_KING_Utils::pages_root(), true );
		if ( $success ) {
			wp_mkdir_p( BRIGHTERY_CACHE_KING_Utils::pages_root() );
			update_option(
				BRIGHTERY_CACHE_KING_Utils::OPTION_LAST_PURGE,
				array( 'time' => time(), 'reason' => sanitize_key( $reason ) ),
				false
			);
			do_action( 'brightery_cache_king_purged', $reason );
			if ( ! in_array( $reason, array( 'manual', 'static_build' ), true ) ) {
				BRIGHTERY_CACHE_KING_Warmer::schedule_home();
			}
		}

		return $success;
	}
}
