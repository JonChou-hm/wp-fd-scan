<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the SEO fundamentals a names directory actually lives or dies
 * on: a real per-name meta title/description, FAQPage + DefinedTerm
 * structured data (the single-name template already asks and answers
 * "What does X mean?" etc. - that maps directly onto FAQPage schema,
 * which is eligible for rich results in Google), a hardened canonical
 * URL so ?wpned_letter=/?wpned_orderby= variations don't read as duplicate
 * content, and a defensive (additive-only) sitemap safeguard.
 *
 * If a major third-party SEO plugin is active, this class steps aside
 * on title/meta-description (that plugin already owns those, and a
 * site owner who installed one clearly wants its UI in control) but
 * still adds the schema markup, since multiple JSON-LD blocks on one
 * page are explicitly supported and this plugin's Q&A markup is not
 * something those plugins generate on their own.
 */
class WPNED_SEO {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'document_title_parts', array( $this, 'filter_title_parts' ) );
		add_action( 'wp_head', array( $this, 'output_verification_meta' ), 1 );
		add_action( 'wp_head', array( $this, 'output_meta_description' ), 5 );
		add_action( 'wp_head', array( $this, 'output_social_meta' ), 6 );
		add_action( 'wp_footer', array( $this, 'output_schema' ) );
		add_filter( 'get_canonical_url', array( $this, 'clean_canonical_url' ) );
		add_filter( 'wp_robots', array( $this, 'noindex_thin_pages' ) );
		add_filter( 'wp_sitemaps_post_types', array( $this, 'ensure_post_type_in_sitemap' ) );
		add_filter( 'wp_sitemaps_taxonomies', array( $this, 'ensure_taxonomies_in_sitemap' ) );
	}

	/* ================================================================
	 * Search engine ownership verification
	 * ============================================================== */

	/**
	 * Google Search Console and Bing Webmaster Tools both offer an HTML
	 * meta tag as an alternative to uploading a file or editing DNS.
	 * Printed on every page (verification is normally checked against
	 * the homepage, but there's no harm having it everywhere), and NOT
	 * skipped when a third-party SEO plugin is active - the code was
	 * typed in here deliberately, and hiding it because another plugin
	 * is also active would be a surprising, silent failure. A duplicate
	 * tag if that other plugin has its own field filled in too is
	 * harmless; both services simply read whichever tag matches.
	 */
	public function output_verification_meta() {
		if ( ! class_exists( 'WPNED_Settings' ) ) {
			return;
		}

		$google = trim( (string) WPNED_Settings::get( 'seo_google_verify' ) );
		if ( '' !== $google ) {
			printf( '<meta name="google-site-verification" content="%s" />' . "\n", esc_attr( $google ) );
		}

		$bing = trim( (string) WPNED_Settings::get( 'seo_bing_verify' ) );
		if ( '' !== $bing ) {
			printf( '<meta name="msvalidate.01" content="%s" />' . "\n", esc_attr( $bing ) );
		}
	}

	/* ================================================================
	 * Meta title
	 * ============================================================== */

	public function filter_title_parts( $parts ) {
		if ( self::third_party_seo_active() || ! self::meta_enabled() ) {
			return $parts;
		}

		if ( is_singular( 'wpned_name' ) ) {
			$parts['title'] = self::build_single_title( get_queried_object() );
		} elseif ( is_tax( WPNED_Taxonomies::browse_taxonomies() ) ) {
			$parts['title'] = self::build_term_title( get_queried_object() );
		} elseif ( is_post_type_archive( 'wpned_name' ) ) {
			$custom         = self::browse_template( 'seo_browse_title_template' );
			$parts['title'] = ( '' !== $custom ) ? $custom : __( 'Browse Names', 'estasoft-name-catalog' );
		}

		return $parts;
	}

	private static function build_single_title( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return get_the_title( $post );
		}

		if ( ! class_exists( 'WPNED_Settings' ) ) {
			/* translators: %s: the name, e.g. "Welat" */
			return sprintf( __( '%s - Meaning, Origin & Popularity', 'estasoft-name-catalog' ), get_the_title( $post ) );
		}

		$meaning = get_post_meta( $post->ID, '_wpned_meaning', true );
		$genders = get_the_terms( $post->ID, 'wpned_gender' );
		$origins = get_the_terms( $post->ID, 'wpned_origin' );

		return WPNED_Settings::render_title_template(
			array(
				'name'      => get_the_title( $post ),
				'meaning'   => $meaning,
				'gender'    => ( $genders && ! is_wp_error( $genders ) && ! empty( $genders ) ) ? $genders[0]->name : '',
				'origin'    => ( $origins && ! is_wp_error( $origins ) && ! empty( $origins ) ) ? $origins[0]->name : '',
				'site_name' => get_bloginfo( 'name' ),
			)
		);
	}

	private static function build_term_title( $term ) {
		if ( ! $term instanceof WP_Term ) {
			return '';
		}

		$custom = self::category_template( 'seo_category_title_template', $term );
		if ( '' !== $custom ) {
			return $custom;
		}

		if ( 'wpned_gender' === $term->taxonomy ) {
			/* translators: %s: gender term name, e.g. "Boy" */
			return sprintf( __( '%s Names - Meanings & Popularity', 'estasoft-name-catalog' ), $term->name );
		}

		if ( 'wpned_root' === $term->taxonomy ) {
			/* translators: %s: root term name, e.g. "Roj" */
			return sprintf( __( 'Names Built from the Root "%s"', 'estasoft-name-catalog' ), $term->name );
		}

		/* translators: %s: origin term name, e.g. "Kurdish" */
		return sprintf( __( 'Names of %s Origin', 'estasoft-name-catalog' ), $term->name );
	}

	/**
	 * The configurable-template version of a term's title/description, or ''
	 * if no template is set (meaning: use this plugin's own per-taxonomy
	 * wording, exactly as it always has). Shared by the title tag, the meta
	 * description and the social-share tags, so all three stay in sync.
	 *
	 * @param string  $setting_key 'seo_category_title_template' or 'seo_category_description_template'.
	 * @param WP_Term $term
	 * @return string
	 */
	private static function category_template( $setting_key, $term ) {
		if ( ! class_exists( 'WPNED_Settings' ) ) {
			return '';
		}
		$template = trim( (string) WPNED_Settings::get( $setting_key ) );
		if ( '' === $template ) {
			return '';
		}
		return WPNED_Settings::render_template( $template, array( 'term' => $term->name, 'count' => (int) $term->count ) );
	}

	/**
	 * @param string $setting_key 'seo_browse_title_template' or 'seo_browse_description_template'.
	 * @return string '' if no template is set.
	 */
	private static function browse_template( $setting_key ) {
		if ( ! class_exists( 'WPNED_Settings' ) ) {
			return '';
		}
		$template = trim( (string) WPNED_Settings::get( $setting_key ) );
		if ( '' === $template ) {
			return '';
		}
		$count = (int) wp_count_posts( 'wpned_name' )->publish;
		return WPNED_Settings::render_template( $template, array( 'count' => $count ) );
	}

	/* ================================================================
	 * Meta description
	 * ============================================================== */

	public function output_meta_description() {
		if ( self::third_party_seo_active() || ! self::meta_enabled() ) {
			return;
		}

		$description = '';

		if ( is_singular( 'wpned_name' ) ) {
			$description = self::build_single_description( get_queried_object() );
		} elseif ( is_tax( WPNED_Taxonomies::browse_taxonomies() ) ) {
			$description = self::build_term_description( get_queried_object() );
		} elseif ( is_post_type_archive( 'wpned_name' ) ) {
			$custom      = self::browse_template( 'seo_browse_description_template' );
			$description = ( '' !== $custom ) ? self::truncate_for_meta( $custom ) : __( 'Search and browse names with meanings, origins, and pronunciations.', 'estasoft-name-catalog' );
		}

		if ( '' === $description ) {
			return;
		}

		printf(
			'<meta name="description" content="%s" />' . "\n",
			esc_attr( $description )
		);
	}

	private static function build_single_description( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return '';
		}

		$name    = get_the_title( $post );
		$meaning = get_post_meta( $post->ID, '_wpned_meaning', true );

		$genders = get_the_terms( $post->ID, 'wpned_gender' );
		$origins = get_the_terms( $post->ID, 'wpned_origin' );

		$gender_word = ( $genders && ! is_wp_error( $genders ) && ! empty( $genders ) ) ? $genders[0]->name : '';
		$origin_word = ( $origins && ! is_wp_error( $origins ) && ! empty( $origins ) ) ? $origins[0]->name : '';

		$sentence = $name;

		if ( $gender_word && $origin_word ) {
			/* translators: 1: name, 2: gender, 3: origin */
			$sentence = sprintf( __( '%1$s is a %2$s name of %3$s origin', 'estasoft-name-catalog' ), $name, $gender_word, $origin_word );
		} elseif ( $origin_word ) {
			/* translators: 1: name, 2: origin */
			$sentence = sprintf( __( '%1$s is a name of %2$s origin', 'estasoft-name-catalog' ), $name, $origin_word );
		} elseif ( $gender_word ) {
			/* translators: 1: name, 2: gender */
			$sentence = sprintf( __( '%1$s is a %2$s name', 'estasoft-name-catalog' ), $name, $gender_word );
		}

		if ( $meaning ) {
			/* translators: 1: sentence so far, 2: meaning */
			$sentence = sprintf( __( '%1$s, meaning "%2$s".', 'estasoft-name-catalog' ), $sentence, $meaning );
		} else {
			$sentence .= '.';
		}

		/* translators: %s: the built sentence about the name */
		$full = sprintf( __( '%s Discover pronunciation, similar names, and popularity.', 'estasoft-name-catalog' ), $sentence );

		return self::truncate_for_meta( $full );
	}

	private static function build_term_description( $term ) {
		if ( ! $term instanceof WP_Term ) {
			return '';
		}

		$custom = self::category_template( 'seo_category_description_template', $term );
		if ( '' !== $custom ) {
			return self::truncate_for_meta( $custom );
		}

		if ( 'wpned_gender' === $term->taxonomy ) {
			$text = sprintf(
				/* translators: 1: count of names, 2: gender term name */
				_n( 'Browse %1$d %2$s name with meanings and popularity.', 'Browse %1$d %2$s names with meanings and popularity.', (int) $term->count, 'estasoft-name-catalog' ),
				(int) $term->count,
				$term->name
			);
		} elseif ( 'wpned_root' === $term->taxonomy ) {
			$text = sprintf(
				/* translators: 1: count of names, 2: root term name */
				_n( 'Browse %1$d name built from the root "%2$s".', 'Browse %1$d names built from the root "%2$s".', (int) $term->count, 'estasoft-name-catalog' ),
				(int) $term->count,
				$term->name
			);
		} else {
			$text = sprintf(
				/* translators: 1: count of names, 2: origin term name */
				_n( 'Browse %1$d name of %2$s origin.', 'Browse %1$d names of %2$s origin.', (int) $term->count, 'estasoft-name-catalog' ),
				(int) $term->count,
				$term->name
			);
		}

		return self::truncate_for_meta( $text );
	}

	private static function truncate_for_meta( $text, $max_length = 155 ) {
		$text   = trim( (string) $text );
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );

		if ( $length <= $max_length ) {
			return $text;
		}

		$truncated = wpned_safe_substr( $text, 0, $max_length - 1 );
		return rtrim( $truncated ) . '…';
	}

	/* ================================================================
	 * Structured data (JSON-LD)
	 * ============================================================== */

	public function output_schema() {
		$graph = array();

		if ( self::schema_names_enabled() && is_singular( 'wpned_name' ) ) {
			$post = get_queried_object();
			if ( ! $post instanceof WP_Post ) {
				return;
			}
			$graph = self::build_schema_graph( $post );
		}

		// Breadcrumbs, from the same trail the visible navigation uses - so the
		// markup only ever describes what is really on the page.
		if ( self::schema_breadcrumbs_enabled() ) {
			$crumbs = WPNED_Breadcrumbs::schema_node( WPNED_Breadcrumbs::trail() );
			if ( $crumbs ) {
				$graph[] = $crumbs;
			}
		}

		if ( empty( $graph ) ) {
			return;
		}

		// This is echoed inside a <script> tag in the page's HTML, so it uses WordPress's default
		// JSON escaping (no UNESCAPED_* options) plus the full HEX set - the standard way to make
		// JSON safe to embed in HTML. Every <, >, & and quote inside any field (a name, meaning or
		// description an admin or importer supplied) becomes a \uXXXX escape, so nothing in the data
		// can close the script tag or start a new one. Search engines decode the escapes identically.
		$json = wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $graph,
			),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		);

		if ( ! $json ) {
			return;
		}

		wp_print_inline_script_tag( $json, array( 'type' => 'application/ld+json' ) );
	}

	/**
	 * Builds the JSON-LD graph for a single name page: a DefinedTerm
	 * describing the entity itself, plus a FAQPage entry for every
	 * Q&A-style section the template actually renders (so the schema
	 * never claims a section exists when the page has nothing to show
	 * for it - only include what's genuinely on the page).
	 *
	 * @param WP_Post $post
	 * @return array
	 */
	private static function build_schema_graph( $post ) {
		$name          = get_the_title( $post );
		$meaning       = get_post_meta( $post->ID, '_wpned_meaning', true );
		$pronunciation = get_post_meta( $post->ID, '_wpned_pronunciation', true );
		$spellings_raw = get_post_meta( $post->ID, '_wpned_spellings', true );
		$rank_raw      = get_post_meta( $post->ID, '_wpned_popularity_rank', true );
		$url           = get_permalink( $post );

		$genders = get_the_terms( $post->ID, 'wpned_gender' );
		$origins = get_the_terms( $post->ID, 'wpned_origin' );

		$gender_names = array();
		if ( $genders && ! is_wp_error( $genders ) ) {
			foreach ( $genders as $term ) {
				$gender_names[] = $term->name;
			}
		}
		$origin_names = array();
		if ( $origins && ! is_wp_error( $origins ) ) {
			foreach ( $origins as $term ) {
				$origin_names[] = $term->name;
			}
		}

		$graph = array();

		/* -------- DefinedTerm: the name entity itself -------- */

		$defined_term = array(
			'@type'            => 'DefinedTerm',
			'name'             => $name,
			'url'              => $url,
			'inDefinedTermSet' => get_post_type_archive_link( 'wpned_name' ),
		);
		if ( $meaning ) {
			$defined_term['description'] = $meaning;
		}
		$graph[] = $defined_term;

		/* -------- FAQPage: mirrors the Q&A sections on the page -------- */

		$questions = array();

		if ( $meaning || ! empty( $gender_names ) || ! empty( $origin_names ) ) {
			$gender_word = ! empty( $gender_names ) ? implode( '/', $gender_names ) : __( 'unisex', 'estasoft-name-catalog' );
			$origin_word = ! empty( $origin_names ) ? implode( ', ', $origin_names ) : __( 'uncertain', 'estasoft-name-catalog' );

			/* translators: 1: name, 2: gender, 3: origin */
			$answer = sprintf( __( 'The name %1$s is primarily a %2$s name of %3$s origin', 'estasoft-name-catalog' ), $name, $gender_word, $origin_word );
			if ( $meaning ) {
				/* translators: %s: meaning */
				$answer .= ' ' . sprintf( __( 'that means %s.', 'estasoft-name-catalog' ), $meaning );
			} else {
				$answer .= '.';
			}
			if ( $pronunciation ) {
				/* translators: %s: pronunciation guide */
				$answer .= ' ' . sprintf( __( 'It is pronounced %s.', 'estasoft-name-catalog' ), $pronunciation );
			}

			$questions[] = array(
				/* translators: %s: the name */
				'question' => sprintf( __( 'What does %s mean?', 'estasoft-name-catalog' ), $name ),
				'answer'   => $answer,
			);
		}

		if ( '' !== trim( (string) $spellings_raw ) ) {
			$questions[] = array(
				/* translators: %s: the name */
				'question' => sprintf( __( 'What are different spellings of the name %s?', 'estasoft-name-catalog' ), $name ),
				'answer'   => $spellings_raw,
			);
		}

		$roots      = get_the_terms( $post->ID, 'wpned_root' );
		$root_names = array();
		if ( $roots && ! is_wp_error( $roots ) ) {
			foreach ( $roots as $term ) {
				$root_names[] = $term->name;
			}
		}
		if ( ! empty( $root_names ) ) {
			$questions[] = array(
				/* translators: %s: the name */
				'question' => sprintf( __( 'What is the root of the name %s?', 'estasoft-name-catalog' ), $name ),
				'answer'   => sprintf(
					/* translators: 1: the name, 2: root name(s), e.g. "Roj and Da" */
					_n( 'The name %1$s is built from the root %2$s.', 'The name %1$s is built from the roots %2$s.', count( $root_names ), 'estasoft-name-catalog' ),
					$name,
					implode( ' + ', $root_names )
				),
			);
		}

		if ( $questions ) {
			$faq_entities = array();
			foreach ( $questions as $qa ) {
				$faq_entities[] = array(
					'@type'          => 'Question',
					'name'           => $qa['question'],
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => $qa['answer'],
					),
				);
			}

			$graph[] = array(
				'@type'      => 'FAQPage',
				'mainEntity' => $faq_entities,
			);
		}

		return $graph;
	}

	/* ================================================================
	 * Open Graph / Twitter cards
	 * ============================================================== */

	/**
	 * The tags that make a shared link (WhatsApp, Facebook, X, Telegram...)
	 * show a proper title, description and image instead of a generic
	 * preview. Skipped when a full SEO plugin is active, since those already
	 * output their own social tags for every page and two sets would conflict.
	 */
	public function output_social_meta() {
		if ( self::third_party_seo_active() || ! self::social_enabled() ) {
			return;
		}

		$data = self::collect_social_data();
		if ( ! $data ) {
			return;
		}

		// Each value is escaped as the tags are built; kses then limits the finished markup to <meta> tags.
		echo wp_kses(
			self::render_social_tags( $data ),
			array(
				'meta' => array(
					'property' => true,
					'name'     => true,
					'content'  => true,
				),
			)
		);
	}

	/**
	 * @return array|null title/description/url/site_name/image/large_image, or null on other pages.
	 */
	public static function collect_social_data() {
		if ( is_singular( 'wpned_name' ) ) {
			$post = get_queried_object();
			if ( ! $post instanceof WP_Post ) {
				return null;
			}
			$title       = self::build_single_title( $post );
			$description = self::build_single_description( $post );
			$url         = get_permalink( $post );
		} elseif ( is_tax( WPNED_Taxonomies::browse_taxonomies() ) ) {
			$term = get_queried_object();
			if ( ! $term instanceof WP_Term ) {
				return null;
			}
			$title       = self::build_term_title( $term );
			$description = self::build_term_description( $term );
			$link        = get_term_link( $term );
			$url         = is_wp_error( $link ) ? '' : $link;
		} elseif ( is_post_type_archive( 'wpned_name' ) ) {
			$custom_title = self::browse_template( 'seo_browse_title_template' );
			$custom_desc  = self::browse_template( 'seo_browse_description_template' );
			$title        = ( '' !== $custom_title ) ? $custom_title : __( 'Browse Names', 'estasoft-name-catalog' );
			$description  = ( '' !== $custom_desc ) ? $custom_desc : __( 'Search and browse names with meanings, origins, and pronunciations.', 'estasoft-name-catalog' );
			$url          = (string) get_post_type_archive_link( 'wpned_name' );
		} else {
			return null;
		}

		$image = self::social_image();

		return array(
			'title'       => $title,
			'description' => $description,
			'url'         => $url,
			'site_name'   => get_bloginfo( 'name' ),
			'image'       => $image['url'],
			'large_image' => $image['large'],
		);
	}

	/**
	 * A custom default image from Settings is treated as a wide banner
	 * (summary_large_image); the site icon fallback is square, so it is
	 * offered as a small "summary" card rather than being cropped badly.
	 *
	 * @return array{url:string, large:bool}
	 */
	private static function social_image() {
		$custom = class_exists( 'WPNED_Settings' ) ? trim( (string) WPNED_Settings::get( 'og_default_image' ) ) : '';
		if ( '' !== $custom ) {
			return array( 'url' => $custom, 'large' => true );
		}

		$icon = function_exists( 'get_site_icon_url' ) ? (string) get_site_icon_url( 512 ) : '';
		return array( 'url' => $icon, 'large' => false );
	}

	/**
	 * Pure and fully escaped: builds the <meta> tags from plain data.
	 *
	 * @param array $d From collect_social_data().
	 * @return string
	 */
	public static function render_social_tags( array $d ) {
		$card = ( ! empty( $d['image'] ) && ! empty( $d['large_image'] ) ) ? 'summary_large_image' : 'summary';

		$tags = array(
			array( 'property', 'og:type', 'website' ),
			array( 'property', 'og:site_name', $d['site_name'] ?? '' ),
			array( 'property', 'og:title', $d['title'] ?? '' ),
			array( 'property', 'og:description', $d['description'] ?? '' ),
			array( 'property', 'og:url', $d['url'] ?? '', true ),
			array( 'property', 'og:image', $d['image'] ?? '', true ),
			array( 'name', 'twitter:card', $card ),
			array( 'name', 'twitter:title', $d['title'] ?? '' ),
			array( 'name', 'twitter:description', $d['description'] ?? '' ),
			array( 'name', 'twitter:image', $d['image'] ?? '', true ),
		);

		$out = '';
		foreach ( $tags as $tag ) {
			$value = (string) $tag[2];
			if ( '' === trim( $value ) ) {
				continue; // never emit an empty tag
			}
			$is_url = ! empty( $tag[3] );
			$out   .= sprintf(
				'<meta %1$s="%2$s" content="%3$s" />' . "\n",
				esc_attr( $tag[0] ),
				esc_attr( $tag[1] ),
				$is_url ? esc_url( $value ) : esc_attr( wp_strip_all_tags( html_entity_decode( $value, ENT_QUOTES, 'UTF-8' ) ) )
			);
		}

		return $out;
	}

	private static function social_enabled() {
		if ( ! class_exists( 'WPNED_Settings' ) ) {
			return true;
		}
		return (bool) WPNED_Settings::get( 'seo_social_enabled', true );
	}

	/* ================================================================
	 * Canonical URL hardening
	 * ============================================================== */

	/**
	 * Strips our own filter query args (?wpned_letter=, ?wpned_orderby=) from
	 * the canonical URL, so search engines see one canonical listing
	 * page per archive/term instead of one per filter combination.
	 *
	 * @param string $canonical_url
	 * @return string
	 */
	public function clean_canonical_url( $canonical_url ) {
		if ( ! $canonical_url ) {
			return $canonical_url;
		}
		return remove_query_arg( array( 'wpned_letter', 'wpned_orderby' ), $canonical_url );
	}

	/* ================================================================
	 * Noindex for thin pages
	 * ============================================================== */

	/**
	 * Asks search engines not to index a browse/category page - or a
	 * letter-filtered view of one - that currently has too few names to
	 * be worth a search result of its own. Checked against the actual
	 * query result count, so it naturally covers every case (an empty
	 * category, a letter with no matches, pagination) with one check
	 * rather than one rule per situation.
	 *
	 * Off by default: unlike the other SEO features here, this can
	 * remove a page that was previously indexed, so it's opt-in rather
	 * than something that changes behavior the moment a site upgrades.
	 *
	 * @param array $robots
	 * @return array
	 */
	public function noindex_thin_pages( $robots ) {
		if ( self::third_party_seo_active() || ! self::noindex_thin_enabled() ) {
			return $robots;
		}

		if ( ! is_post_type_archive( 'wpned_name' ) && ! is_tax( WPNED_Taxonomies::browse_taxonomies() ) ) {
			return $robots;
		}

		global $wp_query;
		if ( ! $wp_query instanceof WP_Query ) {
			return $robots;
		}

		if ( (int) $wp_query->found_posts < self::noindex_thin_threshold() ) {
			unset( $robots['index'] );
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}

		return $robots;
	}

	private static function noindex_thin_enabled() {
		if ( ! class_exists( 'WPNED_Settings' ) ) {
			return false;
		}
		return (bool) WPNED_Settings::get( 'seo_noindex_thin_enabled', false );
	}

	private static function noindex_thin_threshold() {
		if ( ! class_exists( 'WPNED_Settings' ) ) {
			return 2;
		}
		return max( 1, (int) WPNED_Settings::get( 'seo_noindex_thin_threshold', 2 ) );
	}

	/* ================================================================
	 * Sitemap safeguard (additive only - never removes anything)
	 * ============================================================== */

	/**
	 * Some SEO plugins let a site owner toggle individual post types
	 * out of the sitemap (sometimes defaulting a custom post type to
	 * "off"). This only adds our own post type back in if it's ever
	 * found missing - it never removes or alters any other entry.
	 *
	 * @param array $post_types
	 * @return array
	 */
	public function ensure_post_type_in_sitemap( $post_types ) {
		if ( ! isset( $post_types['wpned_name'] ) ) {
			$post_type_object = get_post_type_object( 'wpned_name' );
			if ( $post_type_object ) {
				$post_types['wpned_name'] = $post_type_object;
			}
		}
		return $post_types;
	}

	/**
	 * Same additive-only safeguard for the Gender and Origin taxonomies.
	 *
	 * @param array $taxonomies
	 * @return array
	 */
	public function ensure_taxonomies_in_sitemap( $taxonomies ) {
		foreach ( WPNED_Taxonomies::browse_taxonomies() as $tax_slug ) {
			if ( ! isset( $taxonomies[ $tax_slug ] ) ) {
				$tax_object = get_taxonomy( $tax_slug );
				if ( $tax_object ) {
					$taxonomies[ $tax_slug ] = $tax_object;
				}
			}
		}
		return $taxonomies;
	}

	/* ================================================================
	 * Third-party SEO plugin detection
	 * ============================================================== */

	/**
	 * @return bool True if Yoast SEO, Rank Math, All in One SEO, or
	 *              SEOPress is active.
	 */
	public static function third_party_seo_active() {
		return defined( 'WPSEO_VERSION' )
			|| class_exists( 'RankMath' )
			|| defined( 'AIOSEO_VERSION' )
			|| class_exists( 'AIOSEO\\Plugin' )
			|| defined( 'SEOPRESS_VERSION' );
	}

	/**
	 * @return bool Whether the "Auto meta title & description" setting is on.
	 */
	private static function meta_enabled() {
		if ( ! class_exists( 'WPNED_Settings' ) ) {
			return true;
		}
		return (bool) WPNED_Settings::get( 'seo_meta_enabled', true );
	}

	/**
	 * @return bool Whether "Structured data - name pages" is on.
	 */
	private static function schema_names_enabled() {
		if ( ! class_exists( 'WPNED_Settings' ) ) {
			return true;
		}
		return (bool) WPNED_Settings::get( 'seo_schema_names_enabled', true );
	}

	/**
	 * @return bool Whether "Structured data - breadcrumbs" is on.
	 */
	private static function schema_breadcrumbs_enabled() {
		if ( ! class_exists( 'WPNED_Settings' ) ) {
			return true;
		}
		return (bool) WPNED_Settings::get( 'seo_schema_breadcrumbs_enabled', true );
	}
}
