<?php
/**
 * REST bridge between the admin screen and Cormak. The browser never sees the
 * Cormak token: every call goes through WordPress with a REST nonce.
 *
 * @package CormakBlog
 */

defined( 'ABSPATH' ) || exit;

/**
 * Routes under /wp-json/cormak-blog/v1.
 */
class Cormak_Blog_Rest {

	const NS        = 'cormak-blog/v1';
	const MAX_PAGES = 200;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Who may spend the connected account's credits and create posts with it.
	 * Editors and administrators by default; change with `cormak_blog_capability`.
	 */
	public static function capability() {
		return (string) apply_filters( 'cormak_blog_capability', 'edit_others_posts' );
	}

	/**
	 * Every route requires a logged-in user. Routes that only read the connected
	 * account or batches use this check. Routes that create posts add the checks below.
	 */
	public static function can_use() {
		return is_user_logged_in() && current_user_can( self::capability() );
	}

	/**
	 * permission_callback for /start. Queuing articles also fixes how they are
	 * imported here, so the requester must hold every capability the import options use.
	 */
	public static function can_start( WP_REST_Request $request ) {
		return self::can_use() && Cormak_Blog_Settings::can_import( self::import_input( $request ), get_current_user_id() );
	}

	/**
	 * permission_callback for /import. The capabilities are always checked for
	 * the current user, also when the options come from a batch started by someone else.
	 */
	public static function can_import( WP_REST_Request $request ) {
		if ( ! self::can_use() ) {
			return false;
		}
		$job_id  = self::uuid( $request['job_id'] );
		$tracked = $job_id ? Cormak_Blog_Jobs::get( $job_id ) : null;
		return Cormak_Blog_Settings::can_import( self::import_job_options( $request, $tracked ), get_current_user_id() );
	}

	/**
	 * permission_callback for /retry. Retrying reopens automatic import of a batch,
	 * so the requester needs every capability of that batch's import options.
	 */
	public static function can_retry( WP_REST_Request $request ) {
		if ( ! self::can_use() ) {
			return false;
		}
		$job_id  = self::uuid( $request['job_id'] );
		$tracked = $job_id ? Cormak_Blog_Jobs::get( $job_id ) : null;
		if ( empty( $tracked['options']['auto_import'] ) ) {
			return true;
		}
		return Cormak_Blog_Settings::can_import( $tracked['options'], get_current_user_id() );
	}

	public static function routes() {
		// Read the connected Cormak account, prices, batches and article previews. Nothing is written to WordPress.
		register_rest_route(
			self::NS,
			'/account',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'account' ),
				'permission_callback' => array( __CLASS__, 'can_use' ),
			)
		);
		register_rest_route(
			self::NS,
			'/quote',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'quote' ),
				'permission_callback' => array( __CLASS__, 'can_use' ),
			)
		);
		register_rest_route(
			self::NS,
			'/plan',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'plan' ),
				'permission_callback' => array( __CLASS__, 'can_use' ),
			)
		);
		register_rest_route(
			self::NS,
			'/jobs',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'jobs' ),
				'permission_callback' => array( __CLASS__, 'can_use' ),
			)
		);
		register_rest_route(
			self::NS,
			'/job',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'job' ),
				'permission_callback' => array( __CLASS__, 'can_use' ),
			)
		);
		register_rest_route(
			self::NS,
			'/article',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'article' ),
				'permission_callback' => array( __CLASS__, 'can_use' ),
			)
		);
		register_rest_route(
			self::NS,
			'/cancel',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'cancel' ),
				'permission_callback' => array( __CLASS__, 'can_use' ),
			)
		);
		// Routes whose result becomes WordPress posts, categories and tags.
		register_rest_route(
			self::NS,
			'/start',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'start' ),
				'permission_callback' => array( __CLASS__, 'can_start' ),
			)
		);
		register_rest_route(
			self::NS,
			'/import',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'import' ),
				'permission_callback' => array( __CLASS__, 'can_import' ),
			)
		);
		register_rest_route(
			self::NS,
			'/retry',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'retry' ),
				'permission_callback' => array( __CLASS__, 'can_retry' ),
			)
		);
	}

	// ─── Helpers ───────────────────────────────────────────────────────────

	private static function uuid( $value ) {
		$value = strtolower( (string) $value );
		return preg_match( '/^[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/', $value ) ? $value : '';
	}

	private static function bool( $value ) {
		return true === $value || 'true' === $value || '1' === $value || 1 === $value;
	}

	private static function failure( $code, $status = 400, $extra = array() ) {
		return new WP_REST_Response( array_merge( array( 'error' => sanitize_key( (string) $code ) ), $extra ), $status );
	}

	private static function allow_long_request() {
		if ( function_exists( 'set_time_limit' ) && false === strpos( (string) ini_get( 'disable_functions' ), 'set_time_limit' ) ) {
			@set_time_limit( 180 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Topic planning waits for the model; some hosts prohibit this function, checked above.
		}
	}

	/**
	 * Call Cormak and turn transport problems and errors into one shape.
	 *
	 * @return array|WP_REST_Response Body on 200/202, an error response otherwise.
	 */
	private static function cormak( array $payload, $timeout = 30 ) {
		$result = Cormak_Blog_Client::call( $payload, $timeout );
		if ( is_wp_error( $result ) ) {
			$code = $result->get_error_code();
			if ( 'cormak_disconnected' === $code ) {
				return self::failure( 'not_connected', 401 );
			}
			if ( 'cormak_network' === $code ) {
				return self::failure( 'network', 503 );
			}
			return self::failure( $result->get_error_message(), 502 );
		}
		if ( 200 === $result['status'] || 202 === $result['status'] ) {
			return $result['body'];
		}
		$body = $result['body'];
		if ( empty( $body['error'] ) ) {
			// The API path answers without JSON: Cormak has not rolled out the Blog Generator here yet.
			return self::failure( 404 === $result['status'] ? 'blog_not_available' : 'blog_unavailable', 503 );
		}
		$extra = array();
		if ( ! empty( $body['url'] ) && is_string( $body['url'] ) ) {
			$extra['url'] = esc_url_raw( $body['url'] );
		}
		if ( ! empty( $body['quote'] ) && is_array( $body['quote'] ) ) {
			$extra['quote'] = $body['quote'];
		}
		return self::failure( $body['error'], $result['status'] >= 400 ? $result['status'] : 502, $extra );
	}

	/** Titles and site-relative links of published content: topic de-duplication and internal links. */
	public static function site_pages( $post_type = 'post' ) {
		$types = array_unique( array_filter( array( 'post', 'page', $post_type ), 'post_type_exists' ) );
		$posts = get_posts(
			array(
				'post_type'        => array_values( $types ),
				'post_status'      => 'publish',
				'posts_per_page'   => self::MAX_PAGES,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);
		$pages = array();
		foreach ( $posts as $post ) {
			if ( post_password_required( $post ) ) {
				continue;
			}
			$title = trim( wp_strip_all_tags( html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ) ) );
			$url   = wp_make_link_relative( get_permalink( $post ) );
			if ( '' !== $title && 0 === strpos( (string) $url, '/' ) ) {
				$pages[] = array(
					'title' => mb_substr( $title, 0, 160 ),
					'url'   => mb_substr( $url, 0, 300 ),
				);
			}
		}
		return $pages;
	}

	/**
	 * The brief sent to Cormak. Kept per request id for 30 minutes, so a retry
	 * sends exactly the same body (Cormak rejects a changed body for the same id).
	 */
	private static function brief( $input, $request_id, $post_type ) {
		$key    = 'cormak_blog_brief_' . $request_id;
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$input    = is_array( $input ) ? $input : array();
		$settings = Cormak_Blog_Settings::get();
		$mode     = sanitize_key( $input['mode'] ?? 'topic' );
		$words    = absint( $input['words'] ?? $settings['words'] );
		$style    = sanitize_key( $input['style'] ?? $settings['style'] );
		$language = sanitize_text_field( (string) ( $input['language'] ?? $settings['language'] ) );
		$keywords = sanitize_text_field( (string) ( $input['keywords'] ?? '' ) );
		$brief    = array(
			'mode'        => in_array( $mode, Cormak_Blog_Settings::MODES, true ) ? $mode : 'topic',
			'prompt'      => mb_substr( sanitize_textarea_field( (string) ( $input['prompt'] ?? '' ) ), 0, 2000 ),
			'language'    => preg_match( '/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})?$/', $language ) ? $language : $settings['language'],
			'words'       => in_array( $words, Cormak_Blog_Settings::WORDS, true ) ? $words : 1000,
			'style'       => in_array( $style, Cormak_Blog_Settings::STYLES, true ) ? $style : 'informational',
			'audience'    => mb_substr( sanitize_text_field( (string) ( $input['audience'] ?? '' ) ), 0, 300 ),
			'keywords'    => array_slice( array_values( array_filter( array_map( 'trim', preg_split( '/[,;\n]+/', $keywords ) ) ) ), 0, 12 ),
			'with_images' => self::bool( $input['with_images'] ?? false ),
			'site_name'   => mb_substr( wp_strip_all_tags( (string) get_bloginfo( 'name' ) ), 0, 120 ),
			'pages'       => self::site_pages( $post_type ),
		);
		set_transient( $key, $brief, 30 * MINUTE_IN_SECONDS );
		return $brief;
	}

	private static function import_input( WP_REST_Request $request ) {
		$import = $request['import'];
		return Cormak_Blog_Settings::import_options( is_array( $import ) ? $import : array() );
	}

	private static function import_job_options( WP_REST_Request $request, $tracked ) {
		return is_array( $request['import'] ) || ! $tracked ? self::import_input( $request ) : $tracked['options'];
	}

	// ─── Routes ────────────────────────────────────────────────────────────

	public static function account( WP_REST_Request $request ) {
		if ( ! Cormak_Blog_Client::is_connected() ) {
			return new WP_REST_Response( array( 'connected' => false ) );
		}
		$account = Cormak_Blog_Client::account( self::bool( $request['refresh'] ) );
		if ( is_wp_error( $account ) ) {
			$code = $account->get_error_code();
			return self::failure( 'cormak_disconnected' === $code ? 'not_connected' : ( 'cormak_network' === $code ? 'network' : $account->get_error_message() ), 'cormak_disconnected' === $code ? 401 : 502 );
		}
		$prices     = (array) ( $account['prices'] ?? array() );
		$connection = is_array( $account['connection'] ?? null ) ? $account['connection'] : array();
		$text       = array();
		foreach ( (array) ( $prices['text'] ?? array() ) as $words => $credits ) {
			$text[ (string) absint( $words ) ] = absint( $credits );
		}
		return new WP_REST_Response(
			array(
				'connected'            => true,
				'email'                => isset( $account['email'] ) ? sanitize_email( $account['email'] ) : null,
				'plan'                 => sanitize_key( (string) ( $account['plan'] ?? 'free' ) ),
				'available_ai_credits' => (int) ( $account['available_ai_credits'] ?? 0 ),
				'free_articles_left'   => (int) ( $account['free_articles_left'] ?? 0 ),
				'can_pay_images'       => ! empty( $account['can_pay_images'] ),
				'ai_consent_required'  => ! empty( $account['ai_consent_required'] ),
				'enabled'              => ! isset( $account['enabled'] ) || ! empty( $account['enabled'] ),
				'prices'               => array(
					'text'          => $text ? $text : new stdClass(),
					'image'         => (int) ( $prices['image'] ?? 0 ),
					'free_articles' => (int) ( $prices['free_articles'] ?? 0 ),
					'max_batch'     => max( 1, min( 50, (int) ( $prices['max_batch'] ?? 10 ) ) ),
				),
				'connection'           => array(
					'daily_limit' => isset( $connection['daily_limit'] ) ? (int) $connection['daily_limit'] : null,
					'used_today'  => (int) ( $connection['used_today'] ?? 0 ),
					'expires_at'  => isset( $connection['expires_at'] ) ? sanitize_text_field( (string) $connection['expires_at'] ) : null,
				),
				'links'                => array_map( 'esc_url_raw', array_filter( (array) ( $account['links'] ?? array() ), 'is_string' ) ),
			)
		);
	}

	public static function quote( WP_REST_Request $request ) {
		$body = self::cormak(
			array(
				'action'      => 'quote',
				'words'       => absint( $request['words'] ),
				'count'       => max( 1, min( 50, absint( $request['count'] ) ) ),
				'with_images' => self::bool( $request['with_images'] ),
			),
			15
		);
		return $body instanceof WP_REST_Response ? $body : new WP_REST_Response( $body );
	}

	/** Topic ideas for a brief. Free: no credits are spent until “Generate”. */
	public static function plan( WP_REST_Request $request ) {
		$request_id = self::uuid( $request['request_id'] );
		if ( ! $request_id ) {
			return self::failure( 'invalid_request' );
		}
		$import = self::import_input( $request );
		$brief  = self::brief( $request['brief'], $request_id, $import['post_type'] );
		if ( mb_strlen( $brief['prompt'] ) < 3 ) {
			return self::failure( 'prompt_required' );
		}
		self::allow_long_request();
		$body = self::cormak(
			array(
				'action'     => 'plan',
				'request_id' => $request_id,
				'brief'      => $brief,
				'count'      => max( 1, min( 50, absint( $request['count'] ) ) ),
			),
			150
		);
		return $body instanceof WP_REST_Response ? $body : new WP_REST_Response( self::job_body( $body ) );
	}

	/** Queue the articles: the only call that spends credits. */
	public static function start( WP_REST_Request $request ) {
		$request_id = self::uuid( $request['request_id'] );
		$job_id     = self::uuid( $request['job_id'] );
		$topics     = array();
		foreach ( array_slice( (array) $request['topics'], 0, 50 ) as $topic ) {
			$text     = is_array( $topic ) ? ( $topic['topic'] ?? '' ) : $topic;
			$text     = mb_substr( sanitize_text_field( (string) $text ), 0, 200 );
			$keywords = is_array( $topic ) && isset( $topic['keywords'] ) ? array_slice( array_filter( array_map( 'sanitize_text_field', (array) $topic['keywords'] ) ), 0, 8 ) : array();
			if ( mb_strlen( $text ) >= 3 ) {
				$topics[] = array(
					'topic'    => $text,
					'keywords' => array_values( $keywords ),
				);
			}
		}
		if ( ! $topics ) {
			return self::failure( 'invalid_topics' );
		}
		if ( ! $job_id && ! $request_id ) {
			return self::failure( 'invalid_request' );
		}
		// can_start() has already checked these options for the current user.
		$import  = self::import_input( $request );
		$payload = array(
			'action'           => 'start',
			'topics'           => $topics,
			'expected_credits' => absint( $request['expected_credits'] ),
		);
		if ( $job_id ) {
			$payload['job_id'] = $job_id;
		} else {
			$payload['request_id'] = $request_id;
			$payload['brief']      = self::brief( $request['brief'], $request_id, $import['post_type'] );
		}
		$body = self::cormak( $payload, 45 );
		if ( $body instanceof WP_REST_Response ) {
			return $body;
		}
		delete_transient( 'cormak_blog_account' );
		if ( ! empty( $body['job']['id'] ) ) {
			Cormak_Blog_Jobs::track( (string) $body['job']['id'], $import, get_current_user_id() );
		}
		return new WP_REST_Response( self::job_body( $body ) );
	}

	public static function jobs( WP_REST_Request $request ) {
		$payload = array(
			'action' => 'jobs',
			'limit'  => 30,
		);
		if ( $request['before'] ) {
			$payload['before'] = sanitize_text_field( (string) $request['before'] );
		}
		$body = self::cormak( $payload, 20 );
		if ( $body instanceof WP_REST_Response ) {
			return $body;
		}
		$tracked = Cormak_Blog_Jobs::all();
		$jobs    = array();
		foreach ( (array) ( $body['jobs'] ?? array() ) as $job ) {
			if ( ! is_array( $job ) || empty( $job['id'] ) ) {
				continue;
			}
			$job['here'] = isset( $tracked[ $job['id'] ] );
			$jobs[]      = $job;
		}
		return new WP_REST_Response( array( 'jobs' => $jobs ) );
	}

	public static function job( WP_REST_Request $request ) {
		$job_id = self::uuid( $request['job_id'] );
		if ( ! $job_id ) {
			return self::failure( 'invalid_request' );
		}
		$body = self::cormak(
			array(
				'action' => 'job',
				'job_id' => $job_id,
			),
			20
		);
		return $body instanceof WP_REST_Response ? $body : new WP_REST_Response( self::job_body( $body ) );
	}

	/** Cormak job + which articles already are posts here + this site's import settings. */
	private static function job_body( array $body ) {
		$articles = array_values( array_filter( (array) ( $body['articles'] ?? array() ), 'is_array' ) );
		$ids      = array_map(
			static function ( $article ) {
				return (string) ( $article['id'] ?? '' );
			},
			$articles
		);
		$job_id   = (string) ( $body['job']['id'] ?? '' );
		$tracked  = $job_id ? Cormak_Blog_Jobs::get( $job_id ) : null;
		$body['articles'] = $articles;
		$body['local']    = (object) Cormak_Blog_Importer::local_posts( $ids );
		$body['here']     = $tracked ? array(
			'auto_import' => ! empty( $tracked['options']['auto_import'] ),
			'status'      => $tracked['options']['status'],
		) : null;
		return $body;
	}

	/** Full article for the preview. */
	public static function article( WP_REST_Request $request ) {
		$article_id = self::uuid( $request['article_id'] );
		if ( ! $article_id ) {
			return self::failure( 'invalid_request' );
		}
		$body = self::cormak(
			array(
				'action'     => 'article',
				'article_id' => $article_id,
			),
			20
		);
		if ( $body instanceof WP_REST_Response ) {
			return $body;
		}
		$article = (array) ( $body['article'] ?? array() );
		if ( isset( $article['content']['content_html'] ) ) {
			$article['content']['content_html'] = wp_kses_post( (string) $article['content']['content_html'] );
		}
		return new WP_REST_Response( array( 'article' => $article ) );
	}

	public static function import( WP_REST_Request $request ) {
		$job_id = self::uuid( $request['job_id'] );
		$ids    = array_values( array_filter( array_map( array( __CLASS__, 'uuid' ), (array) $request['article_ids'] ) ) );
		if ( ! $ids || count( $ids ) > 50 ) {
			return self::failure( 'invalid_request' );
		}
		// can_import() has already checked these options for the current user.
		$tracked = $job_id ? Cormak_Blog_Jobs::get( $job_id ) : null;
		$options = self::import_job_options( $request, $tracked );
		$user_id = get_current_user_id();
		if ( $job_id && ! $tracked ) {
			// A batch made in the Cormak app or on another site: remember how it is imported here.
			Cormak_Blog_Jobs::track( $job_id, array_merge( $options, array( 'auto_import' => false ) ), $user_id );
		}
		self::allow_long_request();
		return new WP_REST_Response( array( 'results' => (object) Cormak_Blog_Importer::import_many( $ids, $options, $user_id ) ) );
	}

	public static function retry( WP_REST_Request $request ) {
		$job_id     = self::uuid( $request['job_id'] );
		$article_id = self::uuid( $request['article_id'] );
		if ( ! $job_id ) {
			return self::failure( 'invalid_request' );
		}
		// can_retry() has already checked the batch's import options for the current user.
		$tracked = Cormak_Blog_Jobs::get( $job_id );
		$payload = array(
			'action' => 'retry',
			'job_id' => $job_id,
		);
		if ( $article_id ) {
			$payload['article_id'] = $article_id;
		}
		$body = self::cormak( $payload, 20 );
		if ( ! $body instanceof WP_REST_Response && $tracked ) {
			// Reopen the batch so cron imports the retried articles too.
			Cormak_Blog_Jobs::track( $job_id, $tracked['options'], $tracked['user'] );
		}
		return $body instanceof WP_REST_Response ? $body : new WP_REST_Response( self::job_body( $body ) );
	}

	public static function cancel( WP_REST_Request $request ) {
		$job_id = self::uuid( $request['job_id'] );
		if ( ! $job_id ) {
			return self::failure( 'invalid_request' );
		}
		$body = self::cormak(
			array(
				'action' => 'cancel',
				'job_id' => $job_id,
			),
			20
		);
		return $body instanceof WP_REST_Response ? $body : new WP_REST_Response( self::job_body( $body ) );
	}
}
