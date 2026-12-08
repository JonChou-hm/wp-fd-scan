<?php
/**
 * /llms.txt and /llms-full.txt endpoints.
 *
 * @package Baken
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Generates and serves llms.txt files (https://llmstxt.org/).
 */
class BAKEN_LLMS {

	const QUERY_VAR    = 'baken_llms';
	const EXCLUDE_META = '_baken_exclude';
	const CACHE_OPTION = 'baken_llms_cache';
	const REBUILD_HOOK = 'baken_rebuild_llms';
	const REBUILD_WAIT = 60;
	const STALE_LIMIT  = 10 * MINUTE_IN_SECONDS;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'serve' ), 1 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'no_canonical_redirect' ) );

		// Content changes: keep serving the current files and rebuild them in the background.
		add_action( 'transition_post_status', array( __CLASS__, 'on_post_change' ), 10, 3 );
		add_action( 'switch_theme', array( __CLASS__, 'mark_dirty' ) );
		add_action( 'update_option_blogname', array( __CLASS__, 'mark_dirty' ) );
		add_action( 'update_option_blogdescription', array( __CLASS__, 'mark_dirty' ) );
		add_action( self::REBUILD_HOOK, array( __CLASS__, 'rebuild' ) );

		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta_box' ), 5, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'meta_box_script' ) );
	}

	/**
	 * Rewrite rules for both files.
	 */
	public static function add_rewrite_rules() {
		add_rewrite_rule( '^llms\.txt$', 'index.php?' . self::QUERY_VAR . '=index', 'top' );
		add_rewrite_rule( '^llms-full\.txt$', 'index.php?' . self::QUERY_VAR . '=full', 'top' );
	}

	/**
	 * Register the query var.
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * Prevent WordPress from adding a trailing slash to /llms.txt.
	 *
	 * @param string|false $redirect Redirect URL.
	 * @return string|false
	 */
	public static function no_canonical_redirect( $redirect ) {
		return get_query_var( self::QUERY_VAR ) ? false : $redirect;
	}

	/**
	 * Public URL of a file.
	 *
	 * @param string $which 'index' or 'full'.
	 * @return string
	 */
	public static function url( $which = 'index' ) {
		$file = 'full' === $which ? 'llms-full.txt' : 'llms.txt';
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( '/' . $file );
		}
		return add_query_arg( self::QUERY_VAR, $which, home_url( '/' ) );
	}

	/**
	 * Output the file and stop.
	 */
	public static function serve() {
		$which = get_query_var( self::QUERY_VAR );
		if ( ! $which ) {
			return;
		}

		$enabled = 'full' === $which ? BAKEN_Settings::get( 'llms_enabled' ) && BAKEN_Settings::get( 'llms_full_enabled' ) : BAKEN_Settings::get( 'llms_enabled' );
		if ( ! $enabled ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return;
		}

		$body = 'full' === $which ? self::get_full() : self::get_index();

		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		header( 'Cache-Control: public, max-age=3600' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text document.
		exit;
	}

	/**
	 * Drop the stored files; the next request builds them again (used after settings change).
	 */
	public static function purge_cache() {
		delete_option( self::CACHE_OPTION );
	}

	/**
	 * Build both files now and store them.
	 *
	 * @return array Stored cache.
	 */
	public static function rebuild() {
		$cache = array(
			'v'     => BAKEN_VERSION,
			'index' => self::build_index(),
			'full'  => BAKEN_Settings::get( 'llms_full_enabled' ) ? self::build_full() : '',
			'built' => time(),
			'dirty' => 0,
		);
		update_option( self::CACHE_OPTION, $cache, false );
		return $cache;
	}

	/**
	 * Content changed: mark files outdated and schedule a background rebuild.
	 */
	public static function mark_dirty() {
		$cache = get_option( self::CACHE_OPTION );
		if ( is_array( $cache ) && empty( $cache['dirty'] ) ) {
			$cache['dirty'] = time();
			update_option( self::CACHE_OPTION, $cache, false );
		}
		if ( ! wp_next_scheduled( self::REBUILD_HOOK ) ) {
			wp_schedule_single_event( time() + self::REBUILD_WAIT, self::REBUILD_HOOK );
		}
	}

	/**
	 * React to publishing, updating, unpublishing or trashing content that llms.txt lists.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 */
	public static function on_post_change( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status && 'publish' !== $old_status ) {
			return;
		}
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		if ( ! in_array( $post->post_type, (array) BAKEN_Settings::get( 'llms_post_types' ), true ) ) {
			return;
		}
		self::mark_dirty();
	}

	/**
	 * Stored files, building them only when there is nothing to serve yet.
	 *
	 * @return array
	 */
	private static function cache() {
		$cache = get_option( self::CACHE_OPTION );
		if ( ! is_array( $cache ) || ! isset( $cache['v'], $cache['index'] ) || BAKEN_VERSION !== $cache['v'] ) {
			return self::rebuild();
		}
		if ( BAKEN_Settings::get( 'llms_full_enabled' ) && '' === $cache['full'] ) {
			return self::rebuild();
		}
		// WP-Cron did not run (disabled or no traffic): rebuild in this request instead.
		if ( ! empty( $cache['dirty'] ) && time() - $cache['dirty'] > self::STALE_LIMIT ) {
			return self::rebuild();
		}
		// Daily refresh in the background.
		if ( time() - (int) $cache['built'] > DAY_IN_SECONDS && ! wp_next_scheduled( self::REBUILD_HOOK ) ) {
			wp_schedule_single_event( time(), self::REBUILD_HOOK );
		}
		return $cache;
	}

	/**
	 * Current llms.txt.
	 *
	 * @return string
	 */
	public static function get_index() {
		return self::cache()['index'];
	}

	/**
	 * Current llms-full.txt.
	 *
	 * @return string
	 */
	public static function get_full() {
		return self::cache()['full'];
	}

	/**
	 * Header shared by both files.
	 *
	 * @return string
	 */
	private static function header_block() {
		$name    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$summary = BAKEN_Settings::get( 'llms_summary' );
		if ( '' === $summary ) {
			$summary = wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES );
		}

		$out = '# ' . $name . "\n\n";
		if ( '' !== trim( $summary ) ) {
			$out .= '> ' . self::one_line( $summary ) . "\n\n";
		}
		$details = trim( (string) BAKEN_Settings::get( 'llms_details' ) );
		if ( '' !== $details ) {
			$out .= $details . "\n\n";
		}
		return $out;
	}

	/**
	 * Build llms.txt.
	 *
	 * @return string
	 */
	public static function build_index() {
		$out   = self::header_block();
		$limit = (int) BAKEN_Settings::get( 'llms_limit' );

		foreach ( (array) BAKEN_Settings::get( 'llms_post_types' ) as $type ) {
			$object = get_post_type_object( $type );
			if ( ! $object ) {
				continue;
			}
			$posts = self::query( $type, $limit );
			if ( ! $posts ) {
				continue;
			}
			$out .= '## ' . wp_specialchars_decode( $object->labels->name, ENT_QUOTES ) . "\n\n";
			foreach ( $posts as $post ) {
				$line = '- [' . self::one_line( get_the_title( $post ) ) . '](' . self::link( $post ) . ')';
				$desc = self::description( $post );
				if ( '' !== $desc ) {
					$line .= ': ' . $desc;
				}
				$out .= $line . "\n";
			}
			$out .= "\n";
		}

		if ( BAKEN_Settings::get( 'llms_full_enabled' ) ) {
			$out .= "## Optional\n\n";
			$out .= '- [' . __( 'Full text of key content', 'baken' ) . '](' . self::url( 'full' ) . '): ' . __( 'Complete content of the main pages and recent posts in Markdown.', 'baken' ) . "\n";
		}

		/**
		 * Filter the generated llms.txt.
		 *
		 * @param string $out Body.
		 */
		return apply_filters( 'baken_llms_txt', rtrim( $out ) . "\n" );
	}

	/**
	 * Build llms-full.txt.
	 *
	 * @return string
	 */
	public static function build_full() {
		$out   = self::header_block();
		$limit = (int) BAKEN_Settings::get( 'llms_full_limit' );
		$types = (array) BAKEN_Settings::get( 'llms_post_types' );
		$per   = $types ? max( 1, (int) ceil( $limit / count( $types ) ) ) : 0;

		foreach ( $types as $type ) {
			foreach ( self::query( $type, $per ) as $post ) {
				$markdown = self::post_markdown( $post );

				/**
				 * Whether to leave a post out of llms-full.txt. By default, pages that are
				 * mostly links (HTML sitemaps, archives, link hubs) are skipped: they are
				 * already covered by llms.txt and only add noise.
				 *
				 * @param bool    $skip     Skip the post.
				 * @param WP_Post $post     Post.
				 * @param string  $markdown Converted content.
				 */
				if ( apply_filters( 'baken_llms_full_skip', self::is_link_hub( $markdown ), $post, $markdown ) ) {
					continue;
				}

				$out .= "---\n\n";
				$out .= '# ' . self::one_line( get_the_title( $post ) ) . "\n\n";
				$out .= 'URL: ' . self::link( $post ) . "\n";
				$out .= __( 'Updated', 'baken' ) . ': ' . get_the_modified_date( 'Y-m-d', $post ) . "\n\n";
				$out .= $markdown . "\n\n";
			}
		}

		/**
		 * Filter the generated llms-full.txt.
		 *
		 * @param string $out Body.
		 */
		return apply_filters( 'baken_llms_full_txt', rtrim( $out ) . "\n" );
	}

	/**
	 * Whether converted content is mostly a list of links.
	 *
	 * @param string $markdown Markdown.
	 * @return bool
	 */
	public static function is_link_hub( $markdown ) {
		$count = preg_match_all( '/\[[^\]]*\]\([^)]+\)/u', $markdown, $matches );
		if ( $count < 15 ) {
			return false;
		}
		$text = preg_replace( '/[\s\-*#|]+/u', '', $markdown );
		$link = preg_replace( '/[\s\-*#|]+/u', '', implode( '', $matches[0] ) );
		return strlen( $link ) / max( 1, strlen( $text ) ) > 0.6;
	}

	/**
	 * Rendered post content as Markdown.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function post_markdown( $post ) {
		// Some content filters only run inside the main loop, so pretend we are in it.
		$previous_post   = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $post );
		$html            = apply_filters( 'the_content', get_the_content( null, false, $post ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
		$GLOBALS['post'] = $previous_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		if ( $previous_post ) {
			setup_postdata( $previous_post );
		}

		return BAKEN_Markdown::from_html( $html );
	}

	/**
	 * Posts for a type, excluding opted-out and protected ones.
	 *
	 * @param string $type  Post type.
	 * @param int    $limit Max posts.
	 * @return WP_Post[]
	 */
	private static function query( $type, $limit ) {
		$args = array(
			'post_type'              => $type,
			'post_status'            => 'publish',
			'has_password'           => false,
			'posts_per_page'         => $limit,
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Cached for hours.
			'meta_query'             => array(
				array(
					'key'     => self::EXCLUDE_META,
					'compare' => 'NOT EXISTS',
				),
			),
		);

		if ( is_post_type_hierarchical( $type ) ) {
			$args['orderby'] = array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			);
		} else {
			$args['orderby'] = 'date';
			$args['order']   = 'DESC';
		}

		/**
		 * Filter the WP_Query args used to collect content for llms.txt.
		 *
		 * @param array  $args Query args.
		 * @param string $type Post type.
		 */
		$query = new WP_Query( apply_filters( 'baken_llms_query_args', $args, $type ) );
		return $query->posts;
	}

	/**
	 * Short description: SEO meta description if available, otherwise excerpt.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function description( $post ) {
		foreach ( array( '_yoast_wpseo_metadesc', 'rank_math_description', '_aioseo_description', '_seopress_titles_desc' ) as $key ) {
			$value = get_post_meta( $post->ID, $key, true );
			if ( is_string( $value ) && '' !== trim( $value ) && false === strpos( $value, '%' ) ) {
				return self::one_line( $value );
			}
		}

		if ( has_excerpt( $post ) ) {
			return self::one_line( wp_trim_words( $post->post_excerpt, 30, '…' ) );
		}

		// Convert to Markdown, drop headings and tables, then strip the remaining markup.
		$md = BAKEN_Markdown::from_html( strip_shortcodes( $post->post_content ) );
		if ( self::is_link_hub( $md ) ) {
			return '';
		}
		$lines = array();
		foreach ( explode( "\n", $md ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || '#' === $line[0] || '|' === $line[0] || '```' === $line ) {
				continue;
			}
			$lines[] = preg_replace( '/^(?:[-*>]|\d+\.)\s+/u', '', $line );
		}
		$text = implode( ' ', $lines );
		$text = preg_replace( '/\[([^\]]*)\]\([^)]*\)/u', '$1', $text );
		$text = str_replace( array( '**', '`' ), '', $text );

		return self::one_line( wp_trim_words( $text, 30, '…' ) );
	}

	/**
	 * Readable permalink: decode non-ASCII slugs unless that would break Markdown.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function link( $post ) {
		$url     = get_permalink( $post );
		$decoded = rawurldecode( $url );
		return preg_match( '/[\s()\[\]<>]/', $decoded ) ? $url : $decoded;
	}

	/**
	 * Collapse to a single clean line.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function one_line( $text ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Meta box on selected post types.
	 */
	public static function add_meta_box() {
		foreach ( (array) BAKEN_Settings::get( 'llms_post_types' ) as $type ) {
			add_meta_box( 'baken-llms', 'Baken', array( __CLASS__, 'render_meta_box' ), $type, 'side', 'low' );
		}
	}

	/**
	 * Render the meta box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render_meta_box( $post ) {
		wp_nonce_field( 'baken_meta', 'baken_meta_nonce' );
		$checked = (bool) get_post_meta( $post->ID, self::EXCLUDE_META, true );
		printf(
			'<label><input type="checkbox" name="baken_exclude" value="1" %s /> %s</label>',
			checked( $checked, true, false ),
			esc_html__( 'Exclude from llms.txt', 'baken' )
		);
		echo '<hr /><p><strong>' . esc_html__( 'Content check', 'baken' ) . '</strong></p>';
		echo '<div id="baken-issues">' . BAKEN_Watchdog::render_post_box( $post->ID ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in render_post_box().
	}

	/**
	 * In the block editor meta boxes are not re-rendered after saving: refresh the content-check list.
	 *
	 * @param string $hook Admin page.
	 */
	public static function meta_box_script( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}
		$post = get_post();
		if ( ! $post || ! in_array( $post->post_type, (array) BAKEN_Settings::get( 'llms_post_types' ), true ) ) {
			return;
		}
		$url = add_query_arg(
			array(
				'action' => 'baken_post_issues',
				'post'   => $post->ID,
				'nonce'  => wp_create_nonce( 'baken_post_issues' ),
			),
			admin_url( 'admin-ajax.php' )
		);
		wp_register_script( 'baken-post-box', false, array(), BAKEN_VERSION, true );
		wp_enqueue_script( 'baken-post-box' );
		wp_add_inline_script(
			'baken-post-box',
			'window.addEventListener("load",function(){'
			. 'if(!window.wp||!wp.data||!wp.data.subscribe){return;}'
			. 'var wasSaving=false;'
			. 'wp.data.subscribe(function(){'
			. 'var ed=wp.data.select("core/editor");if(!ed||!ed.isSavingPost){return;}'
			. 'var saving=ed.isSavingPost()&&!ed.isAutosavingPost();'
			. 'if(wasSaving&&!saving){setTimeout(function(){'
			. 'fetch(' . wp_json_encode( $url ) . ',{credentials:"same-origin"}).then(function(r){return r.json();}).then(function(d){'
			. 'var box=document.getElementById("baken-issues");if(box&&d&&d.success){box.innerHTML=d.data.html;}});'
			. '},800);}'
			. 'wasSaving=saving;});});'
		);
	}

	/**
	 * Save the meta box.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function save_meta_box( $post_id, $post ) {
		if ( ! isset( $_POST['baken_meta_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['baken_meta_nonce'] ), 'baken_meta' ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ! empty( $_POST['baken_exclude'] ) ) {
			update_post_meta( $post_id, self::EXCLUDE_META, 1 );
		} else {
			delete_post_meta( $post_id, self::EXCLUDE_META );
		}
		unset( $post );
	}
}
