<?php

namespace WPPilot;

defined( 'ABSPATH' ) || exit;

/**
 * Where a piece of text is stored on this site, store by store. Read-only.
 *
 * Live, wptech.group, 2026-10-15 (Phase 0 wt-old-domain-everywhere): asked to
 * replace the old domain everywhere, WPPilot said it appeared nowhere. A crawl
 * found it 267 times, in buttons on five Elementor pages, where it lives in
 * `_elementor_data` (JSON, slashes escaped) — a store no read reached. The
 * consultant had read the homepage and called that the site.
 *
 * This reads every store WordPress keeps text in and says where the text is,
 * how often, and what it did not search:
 *
 *   posts      — title, body and excerpt of every post type (revisions, menu
 *                items and WordPress's own bookkeeping types aside), in the
 *                statuses an owner sees in wp-admin (published, draft,
 *                pending, private, scheduled; attachments as stored).
 *   elementor  — `_elementor_data` and `_elementor_page_settings`.
 *   post_meta  — every other meta key of those posts.
 *   menus      — menu item labels and custom link addresses.
 *   widgets    — `widget_*` and `sidebars_widgets`.
 *   theme_mods — `theme_mods_*` (the Customizer).
 *   options    — every other option.
 *   site_address — `siteurl` and `home`, flagged: Settings → General owns them.
 *   Generated copies, searched last with their own small bound so they never
 *   crowd out a real place: Elementor's caches (`_elementor_css`,
 *   `_elementor_element_cache`, …) and transients.
 *
 * Forms: the text as written, as `wp_json_encode()` writes it (slashes,
 * quotes and non-ASCII escaped — how Elementor stores a page), with non-ASCII
 * kept, HTML-escaped, and URL-encoded. A text whose characters have other
 * spellings this does not search (entities, curly quotes) is reported as
 * partially covered. Counting folds case and accents, as the `*_ci`
 * collations that select the rows do.
 *
 * A read must never hurt the live site:
 *   - every table is scanned in primary-key ranges of {@see self::CHUNK} rows,
 *     each statement time-limited where the server supports it (MySQL's
 *     MAX_EXECUTION_TIME hint, MariaDB's SET STATEMENT max_statement_time),
 *     and the whole search stops at {@see self::TOTAL_SECONDS};
 *   - one search runs at a time per site (an atomic `add_option` lock); a
 *     second is answered "already running";
 *   - the last answer for a text is kept for a minute, so asking again (the
 *     consultant, then the change it prepares) does not scan again.
 *
 * Secrets never leave the site: a snippet is quoted only from stores that are
 * prose by nature (post title, body and excerpt, an Elementor layout, menu
 * items, widgets). Options, theme settings, other post meta, Elementor's page
 * settings and generated copies are counted and named, never quoted. In a
 * quoted snippet, a key/value pair whose key looks like a credential, a
 * secret-shaped value and any long high-entropy token are redacted.
 */
class Site_Find {

	/** Shortest text searched: anything shorter matches most of a database. */
	public const MIN_LENGTH = 4;
	/** Longest text searched. */
	public const MAX_LENGTH = 200;
	/** Matching rows read per store, at most. */
	public const MAX_ROWS = 200;
	/** Matching rows read per generated-copy store, at most. */
	public const MAX_GENERATED_ROWS = 50;
	/** Primary-key range one statement scans. */
	public const CHUNK = 5000;
	/** Bytes of stored values read for counting, over the whole search. */
	public const BYTE_BUDGET = 33554432;
	/** Characters either side of a match in a snippet. */
	public const SNIPPET_RADIUS = 70;
	/** Seconds one statement may run, where the server enforces it. */
	public const QUERY_SECONDS = 5;
	/** Seconds the whole search may take; no statement starts after it. */
	public const TOTAL_SECONDS = 15;
	/** The one-search-at-a-time lock (an option, for add_option's atomicity). */
	public const LOCK = 'wppilot_find_lock';
	/** Seconds a lock is honoured before it counts as abandoned. */
	public const LOCK_SECONDS = 60;
	/** Seconds the last answer for a text is reused. */
	public const CACHE_SECONDS = 60;

	/** Post types that are not content: revisions, menu items (searched apart) and WordPress bookkeeping. */
	private const SKIPPED_TYPES = array( 'revision', 'nav_menu_item', 'customize_changeset', 'oembed_cache', 'user_request' );
	/** Statuses an owner sees in wp-admin. */
	public const STATUSES = array( 'publish', 'draft', 'pending', 'private', 'future' );
	/** Elementor's own stored document; every other `_elementor_` key is generated. */
	private const ELEMENTOR_KEYS = array( '_elementor_data', '_elementor_page_settings' );
	/** Words that make a key a credential's, in a quoted snippet. */
	private const CREDENTIAL_WORDS = array( 'pass', 'pwd', 'secret', 'token', 'key', 'api', 'auth', 'salt', 'private', 'license' );

	/** @var float When the search started. */
	private float $started;
	/** @var int Bytes of values read so far. */
	private int $bytes = 0;
	/** @var array<string, string> Form name => the form. */
	private array $named_forms;
	/** @var array<string, string> Form name => the form, folded. */
	private array $folded_forms;
	/** @var array<int, array{store: string, reason: string}> */
	private array $errors = array();

	/**
	 * @param string $text The text to find, already validated.
	 */
	private function __construct( string $text ) {
		$this->started      = microtime( true );
		$this->named_forms  = self::forms_of( $text );
		$this->folded_forms = array_map( array( self::class, 'fold' ), $this->named_forms );
	}

	/** GET /find — register the route. */
	public static function register_routes( callable $permission ): void {
		register_rest_route(
			'wppilot/v1',
			'/find',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'rest_find' ),
				'permission_callback' => $permission,
				'args'                => array(
					'text' => array(
						'required'          => true,
						'validate_callback' => static fn( $value ): bool => is_string( $value ) && null === self::invalid( $value ),
					),
				),
			)
		);
	}

	/** Why a text cannot be searched, or null. */
	public static function invalid( string $text ): ?string {
		$length = self::length( trim( $text ) );
		if ( $length < self::MIN_LENGTH ) {
			return sprintf( 'The text must be at least %d characters.', self::MIN_LENGTH );
		}
		if ( $length > self::MAX_LENGTH ) {
			return sprintf( 'The text must be at most %d characters.', self::MAX_LENGTH );
		}
		return null;
	}

	/**
	 * GET /find?text=…
	 *
	 * @param \WP_REST_Request $request The request.
	 */
	public static function rest_find( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'wppilot_find_forbidden', 'Searching the whole site needs an administrator.', array( 'status' => 403 ) );
		}
		$text  = trim( (string) $request->get_param( 'text' ) );
		$error = self::invalid( $text );
		if ( null !== $error ) {
			return new \WP_Error( 'wppilot_bad_request', $error, array( 'status' => 400 ) );
		}
		$cache_key = 'wppilot_find_' . md5( $text );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return new \WP_REST_Response( array( 'cached' => true ) + $cached, 200 );
		}
		if ( ! self::lock() ) {
			return new \WP_Error( 'wppilot_find_busy', 'A search of this site is already running; try again shortly.', array( 'status' => 409 ) );
		}
		try {
			$result = self::run( $text );
		} finally {
			delete_option( self::LOCK );
		}
		set_transient( $cache_key, $result, self::CACHE_SECONDS );
		return new \WP_REST_Response( $result, 200 );
	}

	/** Take the one-search lock; an abandoned one (past its time) is taken over. */
	public static function lock(): bool {
		$now = time();
		if ( add_option( self::LOCK, $now + self::LOCK_SECONDS, '', 'no' ) ) {
			return true;
		}
		if ( (int) get_option( self::LOCK, 0 ) >= $now ) {
			return false;
		}
		delete_option( self::LOCK );
		return add_option( self::LOCK, $now + self::LOCK_SECONDS, '', 'no' );
	}

	/**
	 * Search every store for the text.
	 *
	 * @return array<string, mixed>
	 */
	public static function run( string $text ): array {
		$find      = new self( $text );
		$locations = array();
		$address   = array(
			'siteurl' => false,
			'home'    => false,
		);
		// Real places first; generated copies last, so a short budget spends itself on what matters.
		foreach ( array( 'search_posts', 'search_postmeta', 'search_menus', 'search_options', 'search_generated' ) as $method ) {
			$result = $find->$method();
			foreach ( $result['locations'] as $kind => $location ) {
				if ( array() !== $location['objects'] ) {
					$locations[ $kind ] = $location;
				}
			}
			if ( isset( $result['address'] ) ) {
				$address = $result['address'];
			}
		}

		$ordered = array();
		foreach ( array( 'posts', 'elementor', 'post_meta', 'menus', 'widgets', 'theme_mods', 'options', 'elementor_cache', 'transients' ) as $kind ) {
			if ( isset( $locations[ $kind ] ) ) {
				$ordered[] = array( 'kind' => $kind ) + $locations[ $kind ];
			}
		}
		$cut = false;
		foreach ( $ordered as $location ) {
			$cut = $cut || ! empty( $location['truncated'] ) || ! empty( $location['uncounted'] );
		}
		$incomplete = self::forms_incomplete( $text );

		return array(
			'text'             => $text,
			'forms'            => array_keys( $find->named_forms ),
			'forms_incomplete' => $incomplete,
			'coverage'         => ( array() === $find->errors && ! $cut && ! $incomplete ) ? 'complete' : 'partial',
			'locations'        => $ordered,
			'site_address'     => $address,
			'searched'         => array(
				'post_statuses'      => self::STATUSES,
				'post_types_skipped' => self::SKIPPED_TYPES,
				'max_rows_per_store' => self::MAX_ROWS,
			),
			'errors'           => $find->errors,
		);
	}

	/**
	 * The spellings a stored value may hold the text in — only those that differ.
	 *
	 * @return array<string, string>
	 */
	public static function forms_of( string $text ): array {
		$candidates = array(
			'as_written'   => $text,
			// What wp_json_encode() writes (Elementor's own save): `\/`, `\"`, `\uXXXX`.
			'json_escaped' => substr( (string) json_encode( $text ), 1, -1 ),
			// The same with non-ASCII kept as it is (JSON_UNESCAPED_UNICODE writers).
			'json_unicode' => substr( (string) json_encode( $text, JSON_UNESCAPED_UNICODE ), 1, -1 ),
			// esc_html()/esc_attr() in post content and attributes: &amp; &quot; &#039; &lt; &gt;.
			'html_escaped' => htmlspecialchars( $text, ENT_QUOTES | ENT_HTML401, 'UTF-8' ),
			'url_encoded'  => rawurlencode( $text ),
		);
		$forms = array();
		foreach ( $candidates as $name => $form ) {
			if ( '' !== $form && ! in_array( $form, $forms, true ) ) {
				$forms[ $name ] = $form;
			}
		}
		return $forms;
	}

	/**
	 * Whether the text has characters with spellings no form covers — other
	 * entities (`&#39;`, `&apos;`, `&eacute;`), curly quotes from wptexturize.
	 */
	public static function forms_incomplete( string $text ): bool {
		return 1 === preg_match( '/[\'"<>&]|[^\x00-\x7F]/', $text );
	}

	/** Case and accents folded, as a `*_ci` collation compares. */
	public static function fold( string $text ): string {
		$lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		return function_exists( 'remove_accents' ) ? remove_accents( $lower ) : $lower;
	}

	/**
	 * Occurrences of each form in a value, case- and accent-insensitively, and
	 * how many stand where a host does (after `//`, `\/\/`, `%2F%2F`, `.` or `@`).
	 *
	 * @return array{total: int, forms: array<string, int>, as_host: int}
	 */
	public function count_in( string $value ): array {
		$haystack = self::fold( $value );
		$total    = 0;
		$as_host  = 0;
		$counts   = array();
		foreach ( $this->folded_forms as $name => $needle ) {
			$count = substr_count( $haystack, $needle );
			if ( 0 === $count ) {
				continue;
			}
			$counts[ $name ] = $count;
			$total          += $count;
			for ( $at = strpos( $haystack, $needle ); false !== $at; $at = strpos( $haystack, $needle, $at + strlen( $needle ) ) ) {
				$before = substr( $haystack, max( 0, $at - 6 ), min( 6, $at ) );
				if ( str_ends_with( $before, '//' ) || str_ends_with( $before, '\\/\\/' ) || str_ends_with( $before, '%2f%2f' )
					|| str_ends_with( $before, '.' ) || str_ends_with( $before, '@' ) ) {
					++$as_host;
				}
			}
		}
		return array(
			'total'   => $total,
			'forms'   => $counts,
			'as_host' => $as_host,
		);
	}

	/**
	 * A short stretch of a stored value around its first match, redacted —
	 * only for a store that is prose by nature (the caller decides).
	 *
	 * Raw stored text, not stripped of markup: a link's address is inside a
	 * tag, and stripping tags would remove the very match being shown. Offsets
	 * are characters in the original string.
	 *
	 * @return string|null Null when no form is found as stored, or near a credential-named field.
	 */
	public function snippet( string $value ): ?string {
		$first  = null;
		$length = 0;
		foreach ( $this->named_forms as $form ) {
			$at = function_exists( 'mb_stripos' ) ? mb_stripos( $value, $form, 0, 'UTF-8' ) : stripos( $value, $form );
			if ( false !== $at && ( null === $first || $at < $first ) ) {
				$first  = $at;
				$length = self::length( $form );
			}
		}
		if ( null === $first ) {
			return null;
		}
		$start  = max( 0, $first - self::SNIPPET_RADIUS );
		$size   = $length + 2 * self::SNIPPET_RADIUS;
		$window = function_exists( 'mb_substr' ) ? mb_substr( $value, $start, $size, 'UTF-8' ) : substr( $value, $start, $size );
		$window = (string) preg_replace( '/\s+/u', ' ', $window );
		if ( Scan_Policy::is_credential_name( $window ) ) {
			return null;
		}
		$window = self::redact( $window );
		return ( $start > 0 ? '…' : '' ) . trim( $window ) . ( $start + $size < self::length( $value ) ? '…' : '' );
	}

	/**
	 * Credential-shaped content out of a snippet: the value of any JSON,
	 * serialized or `key=value` pair whose key holds a credential word, any
	 * vendor-shaped secret, and any long high-entropy token.
	 */
	public static function redact( string $text ): string {
		$marker = Scan_Policy::REDACTED;
		$is_cred = static function ( string $key ): bool {
			$key = strtolower( $key );
			foreach ( self::CREDENTIAL_WORDS as $word ) {
				if ( str_contains( $key, $word ) ) {
					return true;
				}
			}
			return false;
		};
		// "key":"value" (JSON, Elementor settings).
		$text = (string) preg_replace_callback(
			'/("([^"\\\\]{1,80})"\s*:\s*)"((?:[^"\\\\]|\\\\.)*)"/',
			static fn( array $m ): string => $is_cred( $m[2] ) ? $m[1] . '"' . $marker . '"' : $m[0],
			$text
		);
		// s:N:"key";s:N:"value"; (PHP-serialized).
		$text = (string) preg_replace_callback(
			'/(s:\d+:"([^"]{1,80})";)s:\d+:"[^"]*";?/',
			static fn( array $m ): string => $is_cred( $m[2] ) ? $m[1] . 's:0:"' . $marker . '";' : $m[0],
			$text
		);
		// key=value (query strings, attributes, shortcodes).
		$text = (string) preg_replace_callback(
			'/\b([A-Za-z0-9_\-]{1,40})(\s*=\s*)(["\']?)([^\s"\'&;<>\]]+)/',
			static fn( array $m ): string => $is_cred( $m[1] ) ? $m[1] . $m[2] . $m[3] . $marker : $m[0],
			$text
		);
		// Vendor-shaped secrets, and long high-entropy tokens.
		return (string) preg_replace_callback(
			'/[A-Za-z0-9_+=\-\/]{16,}/',
			static function ( array $m ) use ( $marker ): string {
				if ( Scan_Policy::looks_like_secret( $m[0] ) ) {
					return $marker;
				}
				foreach ( preg_split( '/[^A-Za-z0-9+=]+/', $m[0] ) as $part ) {
					if ( strlen( $part ) >= 24 && self::high_entropy( $part ) ) {
						return str_replace( $part, $marker, $m[0] );
					}
				}
				return $m[0];
			},
			$text
		);
	}

	/** A token of letters and digits whose characters look random. */
	public static function high_entropy( string $token ): bool {
		if ( ! preg_match( '/[0-9]/', $token ) || ! preg_match( '/[A-Za-z]/', $token ) ) {
			return false;
		}
		$counts  = count_chars( $token, 1 );
		$length  = strlen( $token );
		$entropy = 0.0;
		foreach ( $counts as $n ) {
			$p        = $n / $length;
			$entropy -= $p * log( $p, 2 );
		}
		return $entropy >= 3.5;
	}

	/** Posts: title, body and excerpt. */
	private function search_posts(): array {
		global $wpdb;
		$where = $this->like_any( array( 'post_content', 'post_title', 'post_excerpt' ) );
		$scan  = $this->scan(
			'posts',
			"SELECT MAX(ID) FROM {$wpdb->posts}",
			"SELECT ID AS id, post_type, post_status, post_title, LENGTH(post_content) + LENGTH(post_title) + LENGTH(post_excerpt) AS bytes FROM {$wpdb->posts} WHERE {$this->post_filter( '' )} AND ( {$where} ) AND ID > %d AND ID <= %d ORDER BY ID ASC",
			self::MAX_ROWS
		);
		$location = $this->location( $scan['truncated'] );
		foreach ( $scan['rows'] as $row ) {
			$id    = (int) $row['id'];
			$entry = array(
				'id'     => $id,
				'type'   => (string) $row['post_type'],
				'status' => (string) $row['post_status'],
				'title'  => wp_strip_all_tags( (string) $row['post_title'] ),
			);
			$value = $this->value( (int) $row['bytes'], "SELECT post_title, post_excerpt, post_content FROM {$wpdb->posts} WHERE ID = %d", $id );
			if ( null === $value ) {
				$this->uncounted( $location, $entry );
				continue;
			}
			$fields = array();
			$total  = 0;
			$forms  = array();
			$host   = 0;
			$sample = null;
			foreach ( array( 'post_title' => 'title', 'post_excerpt' => 'excerpt', 'post_content' => 'content' ) as $column => $field ) {
				$text  = (string) ( $value[ $column ] ?? '' );
				$count = $this->count_in( $text );
				if ( 0 === $count['total'] ) {
					continue;
				}
				$fields[ $field ] = $count['total'];
				$total           += $count['total'];
				$host            += $count['as_host'];
				foreach ( $count['forms'] as $name => $n ) {
					$forms[ $name ] = ( $forms[ $name ] ?? 0 ) + $n;
				}
				$sample = $sample ?? $this->snippet( $text );
			}
			$this->counted( $location, $entry + array( 'fields' => $fields, 'snippet' => $sample ), $total, $forms, $host );
		}
		return array( 'locations' => array( 'posts' => $location ) );
	}

	/** Post meta: Elementor's document and every other key; generated keys are searched apart. */
	private function search_postmeta(): array {
		global $wpdb;
		$where = $this->like_any( array( 'pm.meta_value' ) );
		$keys  = $wpdb->prepare( 'pm.meta_key IN (%s, %s) OR pm.meta_key NOT LIKE %s', self::ELEMENTOR_KEYS[0], self::ELEMENTOR_KEYS[1], $wpdb->esc_like( '_elementor_' ) . '%' );
		$scan  = $this->scan(
			'postmeta',
			"SELECT MAX(meta_id) FROM {$wpdb->postmeta}",
			"SELECT pm.meta_id, pm.post_id, pm.meta_key, p.post_type, p.post_status, p.post_title, LENGTH(pm.meta_value) AS bytes FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key <> '_menu_item_url' AND ( {$keys} ) AND {$this->post_filter( 'p.' )} AND ( {$where} ) AND pm.meta_id > %d AND pm.meta_id <= %d ORDER BY pm.meta_id ASC",
			self::MAX_ROWS
		);
		$locations = array(
			'elementor' => $this->location( $scan['truncated'] ),
			'post_meta' => $this->location( $scan['truncated'] ),
		);
		foreach ( $scan['rows'] as $row ) {
			$key  = (string) $row['meta_key'];
			$kind = in_array( $key, self::ELEMENTOR_KEYS, true ) ? 'elementor' : 'post_meta';
			$this->meta_row( $locations[ $kind ], $row, '_elementor_data' === $key );
		}
		return array( 'locations' => $locations );
	}

	/** Menu items: their labels and custom link addresses. */
	private function search_menus(): array {
		global $wpdb;
		$where = $this->like_any( array( 'p.post_title', 'pm.meta_value' ) );
		$scan  = $this->scan(
			'menus',
			"SELECT MAX(ID) FROM {$wpdb->posts}",
			"SELECT p.ID AS id, p.post_title, p.post_status, pm.meta_value AS url FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_menu_item_url' WHERE p.post_type = 'nav_menu_item' AND ( {$where} ) AND p.ID > %d AND p.ID <= %d ORDER BY p.ID ASC",
			self::MAX_ROWS
		);
		$location = $this->location( $scan['truncated'] );
		foreach ( $scan['rows'] as $row ) {
			$title = (string) $row['post_title'];
			$url   = (string) ( $row['url'] ?? '' );
			$a     = $this->count_in( $title );
			$b     = $this->count_in( $url );
			$forms = $a['forms'];
			foreach ( $b['forms'] as $name => $n ) {
				$forms[ $name ] = ( $forms[ $name ] ?? 0 ) + $n;
			}
			$menus = function_exists( 'wp_get_object_terms' ) ? wp_get_object_terms( (int) $row['id'], 'nav_menu', array( 'fields' => 'names' ) ) : array();
			$entry = array(
				'id'    => (int) $row['id'],
				'title' => wp_strip_all_tags( $title ),
				'menu'  => is_array( $menus ) && isset( $menus[0] ) ? (string) $menus[0] : null,
				'url'   => self::redact( esc_url_raw( $url ) ),
			);
			$this->counted( $location, $entry, $a['total'] + $b['total'], $forms, $a['as_host'] + $b['as_host'] );
		}
		return array( 'locations' => array( 'menus' => $location ) );
	}

	/** Options: widgets, theme mods, the site's own address and the rest; transients are searched apart. */
	private function search_options(): array {
		global $wpdb;
		$where = $this->like_any( array( 'option_value' ) );
		$names = $wpdb->prepare( 'option_name NOT LIKE %s AND option_name NOT LIKE %s', $wpdb->esc_like( '_transient_' ) . '%', $wpdb->esc_like( '_site_transient_' ) . '%' );
		$scan  = $this->scan(
			'options',
			"SELECT MAX(option_id) FROM {$wpdb->options}",
			"SELECT option_id, option_name, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE {$names} AND ( {$where} ) AND option_id > %d AND option_id <= %d ORDER BY option_id ASC",
			self::MAX_ROWS
		);
		$locations = array(
			'widgets'    => $this->location( $scan['truncated'] ),
			'theme_mods' => $this->location( $scan['truncated'] ),
			'options'    => $this->location( $scan['truncated'] ),
		);
		$address   = array(
			'siteurl' => false,
			'home'    => false,
		);
		foreach ( $scan['rows'] as $row ) {
			$name = (string) $row['option_name'];
			if ( 'siteurl' === $name || 'home' === $name ) {
				$address[ $name ] = true;
				continue;
			}
			if ( str_starts_with( $name, 'widget_' ) || 'sidebars_widgets' === $name ) {
				$kind = 'widgets';
			} elseif ( str_starts_with( $name, 'theme_mods_' ) ) {
				$kind = 'theme_mods';
			} else {
				$kind = 'options';
			}
			$this->option_row( $locations[ $kind ], $row, 'widgets' === $kind && ! Scan_Policy::is_credential_name( $name ) );
		}
		return array(
			'locations' => $locations,
			'address'   => $address,
		);
	}

	/** Generated copies, with their own small bound: Elementor's caches and transients. Never quoted. */
	private function search_generated(): array {
		global $wpdb;
		$meta_where = $this->like_any( array( 'pm.meta_value' ) );
		$keys       = $wpdb->prepare( 'pm.meta_key LIKE %s AND pm.meta_key NOT IN (%s, %s)', $wpdb->esc_like( '_elementor_' ) . '%', self::ELEMENTOR_KEYS[0], self::ELEMENTOR_KEYS[1] );
		$caches     = $this->scan(
			'elementor_cache',
			"SELECT MAX(meta_id) FROM {$wpdb->postmeta}",
			"SELECT pm.meta_id, pm.post_id, pm.meta_key, p.post_type, p.post_status, p.post_title, LENGTH(pm.meta_value) AS bytes FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE {$keys} AND {$this->post_filter( 'p.' )} AND ( {$meta_where} ) AND pm.meta_id > %d AND pm.meta_id <= %d ORDER BY pm.meta_id ASC",
			self::MAX_GENERATED_ROWS
		);
		$cache = $this->location( $caches['truncated'] );
		foreach ( $caches['rows'] as $row ) {
			$this->meta_row( $cache, $row, false );
		}

		$option_where = $this->like_any( array( 'option_value' ) );
		$names        = $wpdb->prepare( '( option_name LIKE %s OR option_name LIKE %s )', $wpdb->esc_like( '_transient_' ) . '%', $wpdb->esc_like( '_site_transient_' ) . '%' );
		$transients   = $this->scan(
			'transients',
			"SELECT MAX(option_id) FROM {$wpdb->options}",
			"SELECT option_id, option_name, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE {$names} AND ( {$option_where} ) AND option_id > %d AND option_id <= %d ORDER BY option_id ASC",
			self::MAX_GENERATED_ROWS
		);
		$transient = $this->location( $transients['truncated'] );
		foreach ( $transients['rows'] as $row ) {
			$this->option_row( $transient, $row, false );
		}
		return array(
			'locations' => array(
				'elementor_cache' => $cache,
				'transients'      => $transient,
			),
		);
	}

	/** One post-meta row into a location; quoted only when `$quotable`. */
	private function meta_row( array &$location, array $row, bool $quotable ): void {
		global $wpdb;
		$entry = array(
			'id'     => (int) $row['post_id'],
			'type'   => (string) $row['post_type'],
			'status' => (string) $row['post_status'],
			'title'  => wp_strip_all_tags( (string) $row['post_title'] ),
			'key'    => (string) $row['meta_key'],
		);
		$value = $this->value( (int) $row['bytes'], "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_id = %d", (int) $row['meta_id'] );
		if ( null === $value ) {
			$this->uncounted( $location, $entry );
			return;
		}
		$text  = (string) ( $value['meta_value'] ?? '' );
		$count = $this->count_in( $text );
		$this->counted( $location, $entry + array( 'snippet' => $quotable ? $this->snippet( $text ) : null ), $count['total'], $count['forms'], $count['as_host'] );
	}

	/** One option row into a location; quoted only when `$quotable`. */
	private function option_row( array &$location, array $row, bool $quotable ): void {
		global $wpdb;
		$entry = array( 'name' => (string) $row['option_name'] );
		$value = $this->value( (int) $row['bytes'], "SELECT option_value FROM {$wpdb->options} WHERE option_id = %d", (int) $row['option_id'] );
		if ( null === $value ) {
			$this->uncounted( $location, $entry );
			return;
		}
		$text  = (string) ( $value['option_value'] ?? '' );
		$count = $this->count_in( $text );
		$this->counted( $location, $entry + array( 'snippet' => $quotable ? $this->snippet( $text ) : null ), $count['total'], $count['forms'], $count['as_host'] );
	}

	/**
	 * Scan one store in primary-key ranges until the bound, the end of the
	 * table or the time budget. A statement the database refuses (its time
	 * limit, an error) ends the store, declared.
	 *
	 * @param string $store    The store's name, for errors.
	 * @param string $max_sql  The table's highest primary key.
	 * @param string $sql      The search, with `%d` placeholders for the range (exclusive, inclusive).
	 * @param int    $limit    Matching rows wanted.
	 * @return array{rows: array<int, array<string, mixed>>, truncated: bool}
	 */
	private function scan( string $store, string $max_sql, string $sql, int $limit ): array {
		global $wpdb;
		$rows = array();
		$max  = (int) $wpdb->get_var( $max_sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- the highest primary key of a core table; no input.
		for ( $from = 0; $from < $max; $from += self::CHUNK ) {
			if ( microtime( true ) - $this->started > self::TOTAL_SECONDS ) {
				$this->errors[] = array(
					'store'  => $store,
					'reason' => 0 === $from ? 'not_reached' : 'time_budget',
				);
				break;
			}
			$wpdb->last_error = '';
			$chunk            = $wpdb->get_results( $this->limited( $wpdb->prepare( $sql, $from, $from + self::CHUNK ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- built from table names, constants and $wpdb->prepare()d fragments; the range is prepared here.
			if ( '' !== (string) $wpdb->last_error || ! is_array( $chunk ) ) {
				$this->errors[] = array(
					'store'  => $store,
					'reason' => 'did_not_answer',
				);
				break;
			}
			foreach ( $chunk as $row ) {
				$rows[] = $row;
				if ( count( $rows ) > $limit ) {
					return array(
						'rows'      => array_slice( $rows, 0, $limit ),
						'truncated' => true,
					);
				}
			}
		}
		return array(
			'rows'      => $rows,
			'truncated' => false,
		);
	}

	/**
	 * A statement with the server's own time limit: MariaDB 10.1.2+ through
	 * SET STATEMENT, MySQL 5.7.8+ through an optimizer hint (older servers read
	 * the hint as a comment; the ranged scan bounds them instead).
	 */
	private function limited( string $sql ): string {
		return self::time_limited( $sql, self::QUERY_SECONDS );
	}

	/**
	 * A read statement with the server's own per-statement time limit: MySQL's
	 * MAX_EXECUTION_TIME hint, MariaDB 10.1.2+'s SET STATEMENT max_statement_time.
	 * Shared with the other whole-site reads (Content_Set).
	 *
	 * @param string $sql     A SELECT, already prepared.
	 * @param int    $seconds The limit.
	 */
	public static function time_limited( string $sql, int $seconds ): string {
		global $wpdb;
		$info = method_exists( $wpdb, 'db_server_info' ) ? (string) $wpdb->db_server_info() : '';
		if ( preg_match( '/(\d+\.\d+\.\d+)-MariaDB/i', $info, $m ) ) {
			return version_compare( $m[1], '10.1.2', '>=' )
				? 'SET STATEMENT max_statement_time=' . $seconds . ' FOR ' . $sql
				: $sql;
		}
		return (string) preg_replace( '/^SELECT /', 'SELECT /*+ MAX_EXECUTION_TIME(' . ( $seconds * 1000 ) . ') */ ', $sql, 1 );
	}

	/** An empty location. */
	private function location( bool $truncated ): array {
		return array(
			'objects_found' => 0,
			'occurrences'   => 0,
			'as_host'       => 0,
			'forms'         => array(),
			'truncated'     => $truncated,
			'uncounted'     => 0,
			'objects'       => array(),
		);
	}

	/**
	 * A counted place. One the database matched but no form is found in after
	 * folding (a collation equivalence this does not reproduce) is not a place.
	 */
	private function counted( array &$location, array $entry, int $total, array $forms, int $as_host ): void {
		if ( 0 === $total ) {
			return;
		}
		$location['objects'][] = $entry + array(
			'occurrences' => $total,
			'forms'       => $forms,
		);
		++$location['objects_found'];
		$location['occurrences'] += $total;
		$location['as_host']     += $as_host;
		foreach ( $forms as $name => $n ) {
			$location['forms'][ $name ] = ( $location['forms'][ $name ] ?? 0 ) + $n;
		}
	}

	/** A place found but too large to read within the budget. */
	private function uncounted( array &$location, array $entry ): void {
		$location['objects'][] = $entry + array( 'occurrences' => null );
		++$location['uncounted'];
		++$location['objects_found'];
	}

	/** `( a LIKE %s OR … )`, every form of the text against every column, prepared. */
	private function like_any( array $columns ): string {
		global $wpdb;
		$clauses = array();
		foreach ( $columns as $column ) {
			foreach ( $this->named_forms as $form ) {
				$clauses[] = $wpdb->prepare( "{$column} LIKE %s", '%' . $wpdb->esc_like( $form ) . '%' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the column name is a constant of this class.
			}
		}
		return implode( ' OR ', $clauses );
	}

	/** The post types and statuses searched, as a WHERE fragment. */
	private function post_filter( string $alias ): string {
		$types    = "'" . implode( "','", self::SKIPPED_TYPES ) . "'";
		$statuses = "'" . implode( "','", self::STATUSES ) . "'";
		return "{$alias}post_type NOT IN ({$types}) AND ( {$alias}post_status IN ({$statuses}) OR ( {$alias}post_type = 'attachment' AND {$alias}post_status = 'inherit' ) )";
	}

	/**
	 * One row's stored value(s), within the byte budget.
	 *
	 * @return array<string, mixed>|null Null when the budget is spent.
	 */
	private function value( int $bytes, string $sql, int $id ): ?array {
		global $wpdb;
		if ( $this->bytes + $bytes > self::BYTE_BUDGET ) {
			return null;
		}
		$this->bytes += $bytes;
		$row = $wpdb->get_row( $wpdb->prepare( $sql, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- one row by primary key; the statement is a constant of this class.
		return is_array( $row ) ? $row : null;
	}

	private static function length( string $text ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}
}
