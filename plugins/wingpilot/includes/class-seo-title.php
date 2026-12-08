<?php

namespace WPPilot;

defined( 'ABSPATH' ) || exit;

/**
 * The title search engines show for a post — where it comes from on this site,
 * and the one place WPPilot may change it.
 *
 * A page's WordPress name is not the title Google shows. Live, alaskaholiday.co,
 * 2026-10-12: asked to fix "the title Google shows" for the homepage, WPPilot
 * prepared a rename of the page; the homepage's `<title>` was "Alaska Holiday –
 * Travel agency" — the site title and tagline — and a rename would have changed
 * the page's visible name and nothing a search engine reads.
 *
 * Where the title comes from, in order:
 *
 *   1. Yoast SEO or Rank Math → that plugin's own title field on the post
 *      (`_yoast_wpseo_title`, `rank_math_title`), including on a static front
 *      page. The only source WPPilot writes.
 *   2. All in One SEO, or another SEO plugin → its own storage, which WPPilot
 *      does not write. Reported by name so the owner is told where it is.
 *   3. No SEO plugin, on the front page (or a translation of it) → WordPress
 *      builds it from the site title and tagline.
 *   4. No SEO plugin, anywhere else → the post's own name, then the site title.
 *
 * When it is the site title and tagline, what changing them reaches is
 * reported as data, never left to be remembered: each language version of the
 * front page with the site title and tagline AS THAT LANGUAGE SHOWS THEM
 * (Polylang's or WPML's string translation, when one is set), and one other
 * published page, whose served `<title>` the service reads to see what a
 * non-front page carries. Live, alaskaholiday.co, 2026-10-15: told the tagline
 * "appears in the title of every other page", the consultant declined a
 * homepage title the owner asked for; the tour pages' titles were "Uzbekistan
 * – Alaska Holiday", with no tagline in them.
 */
class Seo_Title {

	/** The post-meta key of each SEO plugin whose per-post title WPPilot writes. */
	private const TITLE_KEYS = array(
		'yoast'    => '_yoast_wpseo_title',
		'rankmath' => 'rank_math_title',
	);

	/** Owner-facing names for the detected SEO plugins. */
	private const PLUGIN_NAMES = array(
		'yoast'    => 'Yoast SEO',
		'rankmath' => 'Rank Math',
		'aioseo'   => 'All in One SEO',
	);

	private Seo_Detector $detector;

	public function __construct( Seo_Detector $detector ) {
		$this->detector = $detector;
	}

	/**
	 * Where this post's search title comes from, and its current value there.
	 *
	 * @param int $post_id An existing post.
	 * `front_pages` and `other_page_url` are present only when the source is
	 * the site title and tagline (1.5.19).
	 *
	 * @return array{post_id: int, value: string, post_title: string, source: string, seo_plugin_detected: string, seo_plugin_name: ?string, is_front_page: bool, site_title: string, tagline: string, translated_by: ?string, front_pages?: list<array{post_id: int, language: ?string, language_name: ?string, url: string, site_title: string, tagline: string}>, other_page_url?: ?string}
	 */
	public function describe( int $post_id ): array {
		$plugin = $this->detector->detect();
		$other  = $this->detector->other_seo_plugin();
		$front  = $this->front_page_of( $post_id );
		$key    = null === $other ? ( self::TITLE_KEYS[ $plugin ] ?? null ) : null;

		if ( null !== $key ) {
			$source = 'seo_plugin_field';
		} elseif ( null !== $other || 'fallback' !== $plugin ) {
			$source = 'seo_plugin_without_field';
		} elseif ( $front['is_front_page'] ) {
			$source = 'site_title_and_tagline';
		} else {
			$source = 'post_title';
		}

		$value = null === $key ? '' : get_post_meta( $post_id, $key, true );

		$state = array(
			'post_id'             => $post_id,
			'value'               => sanitize_text_field( is_string( $value ) ? $value : '' ),
			'post_title'          => sanitize_text_field( get_the_title( $post_id ) ),
			'source'              => $source,
			'seo_plugin_detected' => $plugin,
			'seo_plugin_name'     => $other ?? ( self::PLUGIN_NAMES[ $plugin ] ?? null ),
			'is_front_page'       => $front['is_front_page'],
			'site_title'          => sanitize_text_field( (string) get_option( 'blogname' ) ),
			'tagline'             => sanitize_text_field( (string) get_option( 'blogdescription' ) ),
			'translated_by'       => $front['translated_by'],
		);
		if ( 'site_title_and_tagline' === $source ) {
			$state['front_pages']    = $this->front_pages_shown( $front['versions'], $state['site_title'], $state['tagline'] );
			$state['other_page_url'] = $this->other_page_url( array_column( $front['versions'], 'post_id' ) );
		}
		return $state;
	}

	/**
	 * Each language version of the front page, with the site title and tagline
	 * as that language shows them.
	 *
	 * @param list<array{post_id: int, language: ?string}> $versions   The front page and its translations.
	 * @param string                                      $site_title The site title as stored.
	 * @param string                                      $tagline    The tagline as stored.
	 * @return list<array{post_id: int, language: ?string, language_name: ?string, url: string, site_title: string, tagline: string}>
	 */
	private function front_pages_shown( array $versions, string $site_title, string $tagline ): array {
		$names = array();
		if ( function_exists( 'pll_languages_list' ) ) {
			$slugs = (array) pll_languages_list( array( 'fields' => 'slug' ) );
			$full  = (array) pll_languages_list( array( 'fields' => 'name' ) );
			if ( count( $slugs ) === count( $full ) ) {
				$names = array_combine( array_map( 'strval', $slugs ), array_map( 'strval', $full ) );
			}
		}
		$pages = array();
		foreach ( $versions as $version ) {
			$language = $version['language'];
			$url      = get_permalink( $version['post_id'] );
			$pages[]  = array(
				'post_id'       => $version['post_id'],
				'language'      => $language,
				'language_name' => null === $language ? null : ( $names[ $language ] ?? null ),
				'url'           => is_string( $url ) ? esc_url_raw( $url ) : '',
				'site_title'    => sanitize_text_field( $this->as_shown_in( $site_title, 'Blog Title', $language ) ),
				'tagline'       => sanitize_text_field( $this->as_shown_in( $tagline, 'Tagline', $language ) ),
			);
		}
		return $pages;
	}

	/**
	 * A site-title or tagline string as the given language shows it: the
	 * translation plugin's own string translation when one is set, the stored
	 * value otherwise.
	 *
	 * @param string  $value    The stored value.
	 * @param string  $wpml_key WPML's name for the string in its "WP" context.
	 * @param ?string $language The language slug, or null without a translation plugin.
	 */
	private function as_shown_in( string $value, string $wpml_key, ?string $language ): string {
		if ( null === $language || '' === $value ) {
			return $value;
		}
		if ( function_exists( 'pll_translate_string' ) ) {
			return (string) pll_translate_string( $value, $language );
		}
		if ( has_filter( 'wpml_translate_single_string' ) ) {
			return (string) apply_filters( 'wpml_translate_single_string', $value, 'WP', $wpml_key, $language );
		}
		return $value;
	}

	/**
	 * One published page or post that is not a front page, so the service can
	 * read what a non-front page's served `<title>` carries.
	 *
	 * @param list<int> $front_ids The front page and its translations.
	 */
	private function other_page_url( array $front_ids ): ?string {
		// One more than the front pages, so one is left once they are set aside.
		$ids = get_posts(
			array(
				'post_type'        => array( 'page', 'post' ),
				'post_status'      => 'publish',
				'numberposts'      => count( $front_ids ) + 1,
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'fields'           => 'ids',
				'has_password'     => false,
				'suppress_filters' => false,
			)
		);
		foreach ( (array) $ids as $id ) {
			if ( in_array( (int) $id, $front_ids, true ) ) {
				continue;
			}
			$url = get_permalink( (int) $id );
			return is_string( $url ) && '' !== $url ? esc_url_raw( $url ) : null;
		}
		return null;
	}

	/**
	 * Write the post's search title to its SEO plugin's own field.
	 *
	 * Refused unless that field is where the title comes from on this site
	 * (`describe`): a value stored anywhere else would be reported as applied
	 * and reach no search engine.
	 *
	 * @param int    $post_id An existing post.
	 * @param string $value   The new title, plain text.
	 * @return array{written_value: string, previous_value: string}|\WP_Error
	 */
	public function write( int $post_id, string $value ): array|\WP_Error {
		$state = $this->describe( $post_id );
		$key   = self::TITLE_KEYS[ $state['seo_plugin_detected'] ] ?? null;
		if ( 'seo_plugin_field' !== $state['source'] || null === $key ) {
			return new \WP_Error(
				'wppilot_no_seo_title_field',
				'This site has no per-page search title field WPPilot can write.',
				array(
					'status' => 409,
					'source' => $state['source'],
				)
			);
		}
		$value = sanitize_text_field( $value );
		// update_post_meta() unslashes what it is given; slash it so a backslash survives.
		update_post_meta( $post_id, $key, wp_slash( $value ) );
		return array(
			'written_value'  => $value,
			'previous_value' => $state['value'],
		);
	}

	/**
	 * Whether the post is the site's static front page, or a language version
	 * of it under Polylang or WPML — which of them translates it, and every
	 * language version with its language.
	 *
	 * Live, alaskaholiday.co: the English front page is post 2 and its Kurdish
	 * version, post 1622, is served at /kuhome; both show the site title and
	 * tagline as their `<title>`, and WordPress records only post 2 as the front
	 * page.
	 *
	 * @param int $post_id A post.
	 * @return array{is_front_page: bool, translated_by: ?string, versions: list<array{post_id: int, language: ?string}>}
	 */
	private function front_page_of( int $post_id ): array {
		$none = array(
			'is_front_page' => false,
			'translated_by' => null,
			'versions'      => array(),
		);
		if ( 'page' !== get_option( 'show_on_front' ) ) {
			return $none;
		}
		$front = (int) get_option( 'page_on_front' );
		if ( $front <= 0 ) {
			return $none;
		}
		// Post id => its language, null when no translation plugin names one.
		$versions      = array( $front => null );
		$translated_by = null;
		if ( function_exists( 'pll_get_post_translations' ) ) {
			$map = (array) pll_get_post_translations( $front );
			if ( count( $map ) > 1 ) {
				$translated_by = 'polylang';
			}
			foreach ( $map as $language => $id ) {
				$versions[ (int) $id ] = (string) $language;
			}
		} elseif ( has_filter( 'wpml_element_trid' ) ) {
			$trid = apply_filters( 'wpml_element_trid', null, $front, 'post_page' );
			if ( $trid ) {
				$rows = (array) apply_filters( 'wpml_get_element_translations', null, $trid, 'post_page' );
				foreach ( $rows as $row ) {
					$row = (object) $row;
					if ( isset( $row->element_id ) ) {
						$versions[ (int) $row->element_id ] = isset( $row->language_code ) ? (string) $row->language_code : null;
					}
				}
				if ( count( $rows ) > 1 ) {
					$translated_by = 'wpml';
				}
			}
		}
		$list = array();
		foreach ( $versions as $id => $language ) {
			$list[] = array(
				'post_id'  => (int) $id,
				'language' => $language,
			);
		}
		return array(
			'is_front_page' => array_key_exists( $post_id, $versions ),
			'translated_by' => $translated_by,
			'versions'      => $list,
		);
	}
}
