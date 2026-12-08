<?php
/**
 * Content publishing — maps CreateArticleInput/ArticlePatch to WP posts and
 * implements the adapter write semantics: monotonic revision_id (the ETag),
 * If-Match / operator-edit protection, status mapping, featured-image sideload,
 * and schema injection (§4, §5).
 *
 * All public write methods return associative arrays that mirror Conductor's
 * WriteResult / PublishResult so the REST layer can serialize them verbatim.
 *
 * @package Frontpagely
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Thrown for real failures (bad input, WP insert error) — becomes a 4xx/5xx. */
class FRONTPAGELY_Adapter_Exception extends Exception {
	/** @var int */
	public $status;
	public function __construct( $status, $message ) {
		$this->status = (int) $status;
		parent::__construct( $message );
	}
}

class FRONTPAGELY_Content {

	/** Guards against our own writes tripping the operator-stamp in save_post. */
	private static $is_writing = false;

	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'on_save_post' ), 20, 3 );
		add_action( 'wp_head', array( __CLASS__, 'render_schema' ), 20 );
	}

	// -------------------------------------------------------------- mapping

	/**
	 * @param string $adapter_status draft|review|published|archived
	 * @return string WP post_status
	 */
	public static function status_to_wp( $adapter_status ) {
		switch ( (string) $adapter_status ) {
			case 'published':
				return 'publish';
			case 'review':
				return 'pending';
			case 'archived':
				return 'trash';
			case 'draft':
			default:
				return 'draft';
		}
	}

	/**
	 * Every WP post_status that maps back to a given adapter status (inverse of
	 * wp_to_status), for round-tripping list filters.
	 *
	 * @param string $adapter_status
	 * @return array<int,string>
	 */
	public static function status_to_wp_set( $adapter_status ) {
		switch ( (string) $adapter_status ) {
			case 'published':
				return array( 'publish', 'future', 'private' );
			case 'review':
				return array( 'pending' );
			case 'archived':
				return array( 'trash' );
			case 'draft':
			default:
				return array( 'draft', 'auto-draft' );
		}
	}

	/**
	 * @param string $wp_status
	 * @return string adapter status
	 */
	public static function wp_to_status( $wp_status ) {
		switch ( (string) $wp_status ) {
			case 'publish':
			case 'future':
			case 'private':
				return 'published';
			case 'pending':
				return 'review';
			case 'trash':
				return 'archived';
			case 'draft':
			case 'auto-draft':
			default:
				return 'draft';
		}
	}

	// ------------------------------------------------------------- revisions

	/**
	 * @return string A fresh opaque revision id (the ETag).
	 */
	private static function new_revision() {
		return 'r_' . bin2hex( random_bytes( 12 ) );
	}

	/**
	 * Current revision id for a post (empty when unmanaged/absent).
	 *
	 * @param int $post_id
	 * @return string
	 */
	public static function revision_id( $post_id ) {
		return (string) get_post_meta( (int) $post_id, FRONTPAGELY_META_REVISION, true );
	}

	/**
	 * @param int $post_id
	 * @return string 'generator'|'operator'
	 */
	public static function last_editor( $post_id ) {
		$e = (string) get_post_meta( (int) $post_id, FRONTPAGELY_META_LAST_EDITOR, true );
		return ( 'operator' === $e ) ? 'operator' : 'generator';
	}

	/**
	 * Whether a post is owned by publishing or has been explicitly targeted by
	 * the remediation layer. The latter keeps later wp-admin saves protected
	 * without making the post visible through the publishing adapter.
	 *
	 * @param int $post_id
	 * @return bool
	 */
	public static function is_tracked( $post_id ) {
		return '1' === (string) get_post_meta( (int) $post_id, FRONTPAGELY_META_MANAGED, true )
			|| '1' === (string) get_post_meta( (int) $post_id, FRONTPAGELY_META_TARGETED, true );
	}

	/**
	 * Mark an existing post as a remediation target without claiming publishing
	 * ownership of it.
	 *
	 * @param int $post_id
	 */
	public static function mark_remediation_target( $post_id ) {
		update_post_meta( (int) $post_id, FRONTPAGELY_META_TARGETED, '1' );
	}

	/**
	 * Stamp a successful remediation write with a fresh generator revision.
	 *
	 * @param int $post_id
	 * @return string
	 */
	public static function bump_remediation_revision( $post_id ) {
		return self::bump_revision( (int) $post_id, 'generator' );
	}

	/** Begin a scoped generator post write (used by the remediation layer). */
	public static function begin_generator_write() {
		self::$is_writing = true;
	}

	/** End a scoped generator post write. */
	public static function end_generator_write() {
		self::$is_writing = false;
	}

	/**
	 * Bump the revision and stamp editor/time. Generator writes update the
	 * generator-write watermark; operator saves do not.
	 *
	 * @param int    $post_id
	 * @param string $editor generator|operator
	 * @return string new revision id
	 */
	private static function bump_revision( $post_id, $editor ) {
		$rev = self::new_revision();
		update_post_meta( $post_id, FRONTPAGELY_META_REVISION, $rev );
		update_post_meta( $post_id, FRONTPAGELY_META_LAST_EDITOR, ( 'operator' === $editor ) ? 'operator' : 'generator' );
		if ( 'operator' !== $editor ) {
			update_post_meta( $post_id, FRONTPAGELY_META_REVISION_AT, time() );
		}
		return $rev;
	}

	// ------------------------------------------------------------- read side

	/**
	 * @param int $post_id
	 * @return array|null ArticleFull assoc, or null when absent/unmanaged (→ 404).
	 */
	public static function get( $post_id ) {
		$post = get_post( (int) $post_id );
		if ( ! $post || 'revision' === $post->post_type ) {
			return null;
		}
		if ( '1' !== (string) get_post_meta( $post->ID, FRONTPAGELY_META_MANAGED, true ) ) {
			return null; // only Frontpagely-managed posts are visible to the adapter.
		}

		$summary = self::summary( $post );

		return array_merge(
			$summary,
			array(
				'body'              => (string) $post->post_content,
				'meta_description'  => (string) get_post_meta( $post->ID, FRONTPAGELY_META_META_DESC, true ),
				'excerpt'           => (string) $post->post_excerpt,
				'schema_jsonld'     => (string) get_post_meta( $post->ID, FRONTPAGELY_META_SCHEMA, true ),
				'featured_image_url'=> self::featured_url( $post->ID ),
				'alt'               => self::alt_or_null( $post->ID ),
				'canonical_url'     => self::canonical_or_null( $post ),
				'revision_id'       => self::revision_id( $post->ID ),
			)
		);
	}

	/**
	 * @param WP_Post $post
	 * @return array ArticleSummary assoc.
	 */
	public static function summary( $post ) {
		return array(
			'id'              => (string) $post->ID,
			'title'           => (string) $post->post_title,
			'slug'            => (string) $post->post_name,
			'status'          => self::wp_to_status( $post->post_status ),
			'primary_keyword' => (string) get_post_meta( $post->ID, FRONTPAGELY_META_PRIMARY_KW, true ),
			'tags'            => self::term_names( $post->ID, 'post_tag' ),
			'category'        => self::primary_category_name( $post->ID ),
			'updated_at'      => (int) get_post_timestamp( $post, 'modified' ),
			'last_editor'     => self::last_editor( $post->ID ),
		);
	}

	/**
	 * List managed articles (§4). Mirrors the local adapter: newest-first, cap 200,
	 * no cursor (pagination optional).
	 *
	 * @param array $opts status, cursor (cursor ignored — cap-based).
	 * @return array{items:array,next_cursor?:string}
	 */
	public static function list_articles( array $opts = array() ) {
		$args = array(
			'post_type'      => self::managed_post_types(),
			'post_status'    => array( 'draft', 'pending', 'publish', 'future', 'private', 'trash' ),
			'posts_per_page' => 200,
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'meta_key'       => FRONTPAGELY_META_MANAGED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'     => '1',             // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'no_found_rows'  => true,
		);

		if ( ! empty( $opts['status'] ) ) {
			// Expand to every WP status that maps back to this adapter status, so a
			// `status=published` filter also returns future/private posts (which
			// summary() reports as 'published').
			$args['post_status'] = self::status_to_wp_set( $opts['status'] );
		}

		$query = new WP_Query( $args );
		$items = array();
		foreach ( $query->posts as $post ) {
			$items[] = self::summary( $post );
		}
		return array( 'items' => $items );
	}

	// ------------------------------------------------------------ write side

	/**
	 * createArticle → wp_insert_post (draft). Returns WriteResult.
	 *
	 * @param array $input CreateArticleInput.
	 * @param array $opts  editor, idem (idempotency handled by REST layer).
	 * @return array{id:string,revision_id:string,last_editor:string}
	 * @throws FRONTPAGELY_Adapter_Exception
	 */
	public static function create( array $input, array $opts = array() ) {
		$editor = self::editor_opt( $opts );

		$postarr = array(
			'post_type'    => self::default_post_type(),
			'post_status'  => 'draft',
			'post_title'   => sanitize_text_field( (string) ( $input['title'] ?? '' ) ),
			'post_content' => wp_kses_post( FRONTPAGELY_Markdown::maybe_render( (string) ( $input['body'] ?? '' ) ) ),
			'post_excerpt' => sanitize_textarea_field( (string) ( $input['excerpt'] ?? '' ) ),
		);

		$author = self::default_author_id();
		if ( $author > 0 ) {
			$postarr['post_author'] = $author;
		}

		$slug = sanitize_title( (string) ( $input['slug'] ?? '' ) );
		if ( '' !== $slug ) {
			$postarr['post_name'] = $slug;
		}

		self::$is_writing = true;
		$post_id          = wp_insert_post( wp_slash( $postarr ), true );
		self::$is_writing = false;

		if ( is_wp_error( $post_id ) ) {
			throw new FRONTPAGELY_Adapter_Exception( 500, esc_html( 'wp_insert_post failed: ' . $post_id->get_error_message() ) );
		}

		update_post_meta( $post_id, FRONTPAGELY_META_MANAGED, '1' );
		self::apply_fields( $post_id, $input );

		// Fall back to the configured default category when the payload has none.
		if ( empty( $input['category'] ) ) {
			$default_cat = (int) FRONTPAGELY_Settings::get( 'default_category', 0 );
			if ( $default_cat > 0 ) {
				wp_set_post_terms( $post_id, array( $default_cat ), 'category', false );
			}
		}

		$rev = self::bump_revision( $post_id, $editor );

		FRONTPAGELY_Logger::log(
			'article.create',
			array( 'object_type' => 'post', 'object_id' => (string) $post_id, 'actor' => $editor, 'detail' => array( 'title' => $postarr['post_title'] ) )
		);

		return array(
			'id'          => (string) $post_id,
			'revision_id' => $rev,
			'last_editor' => $editor,
		);
	}

	/**
	 * updateArticle → wp_update_post. Honors If-Match and the operator guard (§5).
	 *
	 * @param int   $post_id
	 * @param array $patch ArticlePatch (may include status).
	 * @param array $opts  editor, if_match.
	 * @return array WriteResult; on precondition failure includes conflict=true.
	 * @throws FRONTPAGELY_Adapter_Exception 404 when absent.
	 */
	public static function update( $post_id, array $patch, array $opts = array() ) {
		$post = get_post( (int) $post_id );
		if ( ! $post || '1' !== (string) get_post_meta( $post->ID, FRONTPAGELY_META_MANAGED, true ) ) {
			throw new FRONTPAGELY_Adapter_Exception( 404, 'article not found' );
		}

		$editor   = self::editor_opt( $opts );
		$if_match = (string) ( $opts['if_match'] ?? '' );

		if ( self::precondition_conflict( $post->ID, $if_match ) ) {
			return array(
				'id'          => (string) $post->ID,
				'revision_id' => self::revision_id( $post->ID ),
				'last_editor' => self::last_editor( $post->ID ),
				'conflict'    => true,
			);
		}

		$postarr = array( 'ID' => $post->ID );
		if ( array_key_exists( 'title', $patch ) ) {
			$postarr['post_title'] = sanitize_text_field( (string) $patch['title'] );
		}
		if ( array_key_exists( 'body', $patch ) ) {
			$postarr['post_content'] = wp_kses_post( FRONTPAGELY_Markdown::maybe_render( (string) $patch['body'] ) );
		}
		if ( array_key_exists( 'excerpt', $patch ) ) {
			$postarr['post_excerpt'] = sanitize_textarea_field( (string) $patch['excerpt'] );
		}
		if ( array_key_exists( 'slug', $patch ) && '' !== (string) $patch['slug'] ) {
			$postarr['post_name'] = sanitize_title( (string) $patch['slug'] );
		}

		// Status transition via patch (§4/§5) — maps + clears canonical when leaving published.
		if ( array_key_exists( 'status', $patch ) && '' !== (string) $patch['status'] ) {
			$postarr['post_status'] = self::status_to_wp( $patch['status'] );
			if ( 'published' !== (string) $patch['status'] ) {
				delete_post_meta( $post->ID, FRONTPAGELY_META_CANONICAL );
			}
		}

		self::$is_writing = true;
		$res              = wp_update_post( wp_slash( $postarr ), true );
		self::$is_writing = false;

		if ( is_wp_error( $res ) ) {
			throw new FRONTPAGELY_Adapter_Exception( 500, esc_html( 'wp_update_post failed: ' . $res->get_error_message() ) );
		}

		self::apply_fields( $post->ID, $patch );

		$rev = self::bump_revision( $post->ID, $editor );

		FRONTPAGELY_Logger::log(
			'article.update',
			array( 'object_type' => 'post', 'object_id' => (string) $post->ID, 'actor' => $editor )
		);

		return array(
			'id'          => (string) $post->ID,
			'revision_id' => $rev,
			'last_editor' => $editor,
		);
	}

	/**
	 * publishArticle → status publish. Returns PublishResult with canonical_url + url.
	 *
	 * @param int   $post_id
	 * @param array $opts editor, if_match.
	 * @return array{id:string,canonical_url:string,url:string,revision_id:string,conflict?:bool}
	 * @throws FRONTPAGELY_Adapter_Exception 404 when absent.
	 */
	public static function publish( $post_id, array $opts = array() ) {
		$post = get_post( (int) $post_id );
		if ( ! $post || '1' !== (string) get_post_meta( $post->ID, FRONTPAGELY_META_MANAGED, true ) ) {
			throw new FRONTPAGELY_Adapter_Exception( 404, 'article not found' );
		}

		$editor   = self::editor_opt( $opts );
		$if_match = (string) ( $opts['if_match'] ?? '' );

		if ( self::precondition_conflict( $post->ID, $if_match ) ) {
			return array(
				'id'            => (string) $post->ID,
				'canonical_url' => self::canonical_str( $post->ID ),
				'url'           => self::canonical_str( $post->ID ),
				'revision_id'   => self::revision_id( $post->ID ),
				'conflict'      => true,
			);
		}

		self::$is_writing = true;
		$res              = wp_update_post( array( 'ID' => $post->ID, 'post_status' => 'publish' ), true );
		self::$is_writing = false;

		if ( is_wp_error( $res ) ) {
			throw new FRONTPAGELY_Adapter_Exception( 500, esc_html( 'publish failed: ' . $res->get_error_message() ) );
		}

		$canonical = get_permalink( $post->ID );
		$canonical = $canonical ? $canonical : '';
		update_post_meta( $post->ID, FRONTPAGELY_META_CANONICAL, $canonical );

		$rev = self::bump_revision( $post->ID, $editor );

		// SEO side effects: refresh llms.txt index + IndexNow ping (both guarded internally).
		FRONTPAGELY_SEO::on_publish( $post->ID, $canonical );

		FRONTPAGELY_Logger::log(
			'article.publish',
			array( 'object_type' => 'post', 'object_id' => (string) $post->ID, 'actor' => $editor, 'detail' => array( 'canonical_url' => $canonical ) )
		);

		return array(
			'id'            => (string) $post->ID,
			'canonical_url' => $canonical,
			'url'           => $canonical,
			'revision_id'   => $rev,
		);
	}

	/**
	 * unpublishArticle → back to draft, clear canonical (§5).
	 *
	 * @param int   $post_id
	 * @param array $opts editor, if_match.
	 * @return array WriteResult (+ conflict on precondition failure).
	 * @throws FRONTPAGELY_Adapter_Exception 404 when absent.
	 */
	public static function unpublish( $post_id, array $opts = array() ) {
		$post = get_post( (int) $post_id );
		if ( ! $post || '1' !== (string) get_post_meta( $post->ID, FRONTPAGELY_META_MANAGED, true ) ) {
			throw new FRONTPAGELY_Adapter_Exception( 404, 'article not found' );
		}

		$editor   = self::editor_opt( $opts );
		$if_match = (string) ( $opts['if_match'] ?? '' );

		if ( self::precondition_conflict( $post->ID, $if_match ) ) {
			return array(
				'id'          => (string) $post->ID,
				'revision_id' => self::revision_id( $post->ID ),
				'last_editor' => self::last_editor( $post->ID ),
				'conflict'    => true,
			);
		}

		self::$is_writing = true;
		$res              = wp_update_post( array( 'ID' => $post->ID, 'post_status' => 'draft' ), true );
		self::$is_writing = false;

		if ( is_wp_error( $res ) ) {
			throw new FRONTPAGELY_Adapter_Exception( 500, esc_html( 'unpublish failed: ' . $res->get_error_message() ) );
		}

		delete_post_meta( $post->ID, FRONTPAGELY_META_CANONICAL );
		$rev = self::bump_revision( $post->ID, $editor );

		FRONTPAGELY_SEO::regenerate_llms();

		FRONTPAGELY_Logger::log(
			'article.unpublish',
			array( 'object_type' => 'post', 'object_id' => (string) $post->ID, 'actor' => $editor )
		);

		return array(
			'id'          => (string) $post->ID,
			'revision_id' => $rev,
			'last_editor' => $editor,
		);
	}

	// -------------------------------------------------------------- guards

	/**
	 * Optimistic-concurrency + operator-protection gate (§5, §8).
	 *
	 * - If-Match supplied: conflict when it does not equal the current revision.
	 * - Unconditional generator write: conflict when the post is operator-touched.
	 *
	 * @param int    $post_id
	 * @param string $if_match Normalized If-Match value ('' when absent).
	 * @return bool True → the caller must receive a 412.
	 */
	private static function precondition_conflict( $post_id, $if_match ) {
		$current = self::revision_id( $post_id );

		if ( '*' === $if_match ) {
			return false; // wildcard precondition: the resource exists, so it matches (RFC 7232).
		}
		if ( '' !== $if_match ) {
			return ( $if_match !== $current );
		}
		// Unconditional: protect a post a human has edited since the last generator write.
		return ( 'operator' === self::last_editor( $post_id ) );
	}

	/**
	 * Human edits in wp-admin flip the post to operator-owned and bump the
	 * revision so a stale generator If-Match will 412 (§5).
	 *
	 * @param int     $post_id
	 * @param WP_Post $post
	 * @param bool    $update
	 */
	public static function on_save_post( $post_id, $post, $update ) {
		if ( self::$is_writing ) {
			return; // our own adapter write — already stamped.
		}
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! self::is_tracked( $post_id ) ) {
			return; // not a Frontpagely publishing/remediation surface.
		}

		update_post_meta( $post_id, FRONTPAGELY_META_LAST_EDITOR, 'operator' );
		update_post_meta( $post_id, FRONTPAGELY_META_REVISION, self::new_revision() );
	}

	// ---------------------------------------------------------- field apply

	/**
	 * Apply the shared field set (meta, taxonomies, featured image) from a
	 * create/patch payload. Only keys present in $input are touched.
	 *
	 * @param int   $post_id
	 * @param array $input
	 */
	private static function apply_fields( $post_id, array $input ) {
		if ( array_key_exists( 'primary_keyword', $input ) ) {
			update_post_meta( $post_id, FRONTPAGELY_META_PRIMARY_KW, sanitize_text_field( (string) $input['primary_keyword'] ) );
		}
		if ( array_key_exists( 'meta_description', $input ) ) {
			update_post_meta( $post_id, FRONTPAGELY_META_META_DESC, sanitize_textarea_field( (string) $input['meta_description'] ) );
		}
		if ( array_key_exists( 'schema_jsonld', $input ) ) {
			self::store_schema( $post_id, (string) $input['schema_jsonld'] );
		}
		if ( array_key_exists( 'alt', $input ) ) {
			update_post_meta( $post_id, FRONTPAGELY_META_ALT, sanitize_text_field( (string) $input['alt'] ) );
		}
		if ( array_key_exists( 'tags', $input ) && is_array( $input['tags'] ) ) {
			$tags = array_values( array_filter( array_map( 'sanitize_text_field', $input['tags'] ) ) );
			wp_set_post_terms( $post_id, $tags, 'post_tag', false );
		}
		if ( array_key_exists( 'category', $input ) ) {
			self::set_category( $post_id, $input['category'] );
		}
		if ( array_key_exists( 'featured_image_url', $input ) && ! empty( $input['featured_image_url'] ) ) {
			$alt = (string) ( $input['alt'] ?? get_post_meta( $post_id, FRONTPAGELY_META_ALT, true ) );
			self::sideload_image( (string) $input['featured_image_url'], $post_id, $alt );
		}
	}

	/**
	 * Validate + store schema JSON-LD (must parse — §9). Invalid JSON is dropped.
	 *
	 * @param int    $post_id
	 * @param string $json
	 */
	private static function store_schema( $post_id, $json ) {
		$json = trim( $json );
		if ( '' === $json ) {
			delete_post_meta( $post_id, FRONTPAGELY_META_SCHEMA );
			return;
		}
		$decoded = json_decode( $json, true );
		if ( null === $decoded && JSON_ERROR_NONE !== json_last_error() ) {
			FRONTPAGELY_Logger::log( 'article.schema_invalid', array( 'object_type' => 'post', 'object_id' => (string) $post_id ) );
			return; // don't store unparseable schema.
		}
		// Re-encode canonically (strips control chars / normalizes).
		update_post_meta( $post_id, FRONTPAGELY_META_SCHEMA, wp_json_encode( $decoded ) );
	}

	/**
	 * @param int          $post_id
	 * @param string|null  $category Category name or null.
	 */
	private static function set_category( $post_id, $category ) {
		if ( null === $category || '' === trim( (string) $category ) ) {
			return; // null category — leave WP default.
		}
		$name = sanitize_text_field( (string) $category );
		$term = get_term_by( 'name', $name, 'category' );
		if ( ! $term ) {
			$created = wp_insert_term( $name, 'category' );
			if ( is_wp_error( $created ) ) {
				return;
			}
			$term_id = (int) $created['term_id'];
		} else {
			$term_id = (int) $term->term_id;
		}
		wp_set_post_terms( $post_id, array( $term_id ), 'category', false );
	}

	// ------------------------------------------------------------ featured img

	/**
	 * Sideload a featured image with mime + size guards (§5, §9). The URL comes
	 * from Frontpagely (trusted origin) but is still validated.
	 *
	 * @param string $url
	 * @param int    $post_id
	 * @param string $alt
	 * @return int|null Attachment id, or null on failure.
	 */
	public static function sideload_image( $url, $post_id, $alt = '' ) {
		$url = esc_url_raw( $url );
		if ( '' === $url || ! preg_match( '#^https?://#i', $url ) ) {
			return null;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( $url, 20 );
		if ( is_wp_error( $tmp ) ) {
			return null;
		}

		$max_bytes = (int) apply_filters( 'frontpagely_max_image_bytes', 10 * MB_IN_BYTES );
		$size      = (int) @filesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( $size <= 0 || $size > $max_bytes ) {
			@wp_delete_file( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return null;
		}

		// MIME allow-list from actual bytes, not the URL/extension.
		$allowed = array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' );
		$ft      = wp_check_filetype_and_ext( $tmp, basename( wp_parse_url( $url, PHP_URL_PATH ) ?: 'image' ) );
		$mime    = $ft['type'] ? $ft['type'] : '';
		if ( ! in_array( $mime, $allowed, true ) ) {
			@wp_delete_file( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return null;
		}

		$ext       = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif' );
		$file_arr  = array(
			'name'     => 'fp-' . $post_id . '-' . wp_generate_password( 6, false ) . '.' . ( $ext[ $mime ] ?? 'jpg' ),
			'tmp_name' => $tmp,
		);

		$attach_id = media_handle_sideload( $file_arr, $post_id );
		if ( is_wp_error( $attach_id ) ) {
			@wp_delete_file( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return null;
		}

		set_post_thumbnail( $post_id, $attach_id );
		if ( '' !== $alt ) {
			update_post_meta( $attach_id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
		}
		return (int) $attach_id;
	}

	// -------------------------------------------------------------- schema out

	/**
	 * Emit stored JSON-LD for publishing/remediation targets. When an SEO plugin
	 * owns the exact schema type we leave its graph alone; otherwise our block is
	 * additive, which avoids the old all-or-nothing SEO-plugin deferral.
	 */
	public static function render_schema() {
		if ( ! FRONTPAGELY_Settings::feature_enabled( 'schema' ) ) {
			return;
		}

		$site_json = (string) FRONTPAGELY_Settings::get( 'site_schema_jsonld', '' );
		$site_type = (string) FRONTPAGELY_Settings::get( 'site_schema_type', '' );
		if ( '' !== $site_json && ( is_front_page() || is_home() ) ) {
			$site_decoded = json_decode( $site_json, true );
			if ( is_array( $site_decoded ) && ! FRONTPAGELY_Remediation::seo_plugin_has_schema_type( get_queried_object_id(), $site_type ) ) {
				echo "\n<script type=\"application/ld+json\">" . wp_json_encode( $site_decoded, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}

		if ( ! is_singular() ) {
			return;
		}
		$post_id = get_queried_object_id();
		if ( ! $post_id || ! self::is_tracked( $post_id ) ) {
			return;
		}
		$type = (string) get_post_meta( $post_id, FRONTPAGELY_META_SCHEMA_TYPE, true );
		if ( '' === $type && null !== FRONTPAGELY_SEO::detect_seo_plugin() ) {
			return; // Preserve the base publisher's all-schema deferral behavior.
		}
		if ( FRONTPAGELY_Remediation::seo_plugin_has_schema_type( $post_id, $type ) ) {
			return;
		}
		$json = (string) get_post_meta( $post_id, FRONTPAGELY_META_SCHEMA, true );
		if ( '' === $json ) {
			return;
		}
		$decoded = json_decode( $json, true );
		if ( null === $decoded && JSON_ERROR_NONE !== json_last_error() ) {
			return;
		}
		echo "\n<script type=\"application/ld+json\">" . wp_json_encode( $decoded, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	// -------------------------------------------------------------- helpers

	/**
	 * @param array $opts
	 * @return string generator|operator
	 */
	private static function editor_opt( array $opts ) {
		$e = (string) ( $opts['editor'] ?? 'generator' );
		return ( 'operator' === $e ) ? 'operator' : 'generator';
	}

	/**
	 * @return string
	 */
	public static function default_post_type() {
		$pt = (string) FRONTPAGELY_Settings::get( 'default_post_type', 'post' );
		return post_type_exists( $pt ) ? $pt : 'post';
	}

	/**
	 * Author for new articles: the Default author chosen under Publishing
	 * (1.4.4) when that user still exists and may publish posts, else the admin
	 * who connected the site (1.3.2) under the same test. Frontpagely writes over
	 * the REST API with no logged-in user, so without this WordPress stored
	 * post_author 0 (no byline, no Article author).
	 *
	 * @return int User id, or 0 for none.
	 */
	public static function default_author_id() {
		$chosen = FRONTPAGELY_Settings::sanitize_author_id( (int) FRONTPAGELY_Settings::get( 'default_author', 0 ) );
		if ( $chosen > 0 ) {
			return $chosen;
		}
		return FRONTPAGELY_Settings::sanitize_author_id( (int) FRONTPAGELY_Settings::get( 'connected_user_id', 0 ) );
	}

	/**
	 * @return array
	 */
	private static function managed_post_types() {
		$types = array( self::default_post_type() );
		if ( ! in_array( 'post', $types, true ) ) {
			$types[] = 'post';
		}
		return array_values( array_unique( $types ) );
	}

	/**
	 * @param int    $post_id
	 * @param string $taxonomy
	 * @return array<int,string>
	 */
	private static function term_names( $post_id, $taxonomy ) {
		$terms = get_the_terms( $post_id, $taxonomy );
		if ( ! $terms || is_wp_error( $terms ) ) {
			return array();
		}
		return array_values( wp_list_pluck( $terms, 'name' ) );
	}

	/**
	 * @param int $post_id
	 * @return string|null First category name, or null.
	 */
	private static function primary_category_name( $post_id ) {
		$names = self::term_names( $post_id, 'category' );
		return ! empty( $names ) ? $names[0] : null;
	}

	/**
	 * @param int $post_id
	 * @return string|null
	 */
	private static function featured_url( $post_id ) {
		$url = get_the_post_thumbnail_url( $post_id, 'full' );
		return $url ? $url : null;
	}

	/**
	 * @param int $post_id
	 * @return string|null
	 */
	private static function alt_or_null( $post_id ) {
		$alt = (string) get_post_meta( $post_id, FRONTPAGELY_META_ALT, true );
		return '' !== $alt ? $alt : null;
	}

	/**
	 * @param WP_Post $post
	 * @return string|null
	 */
	private static function canonical_or_null( $post ) {
		$c = (string) get_post_meta( $post->ID, FRONTPAGELY_META_CANONICAL, true );
		if ( '' !== $c ) {
			return $c;
		}
		return ( 'publish' === $post->post_status ) ? get_permalink( $post ) : null;
	}

	/**
	 * @param int $post_id
	 * @return string
	 */
	private static function canonical_str( $post_id ) {
		$c = (string) get_post_meta( $post_id, FRONTPAGELY_META_CANONICAL, true );
		return $c;
	}
}
