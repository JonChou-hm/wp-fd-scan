<?php
/**
 * Handles frontend rendering of SEO meta tags, OpenGraph, Twitter Cards, and Schema markup.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kinda_SEO_Manager_Frontend {

	/**
	 * Register frontend actions and filters.
	 */
	public function run() {
		// Filter document titles.
		add_filter( 'document_title_parts', array( $this, 'filter_document_title' ), 15 );
		add_filter( 'document_title_separator', array( $this, 'filter_title_separator' ) );
		add_filter( 'wp_title', array( $this, 'filter_legacy_wp_title' ), 15, 3 );

		// Remove core WordPress robots and canonical output to prevent duplicate tags.
		remove_action( 'wp_head', 'wp_no_robots' );
		remove_action( 'wp_head', 'rel_canonical' );

		// Output meta tags in head.
		add_action( 'wp_head', array( $this, 'output_meta_tags' ), 1 );

		// Output FAQs inside the content body if configured.
		add_filter( 'the_content', array( $this, 'append_faqs_to_content' ) );

		// Disable Yoast SEO on pages where Kinda SEO Manager has overrides
		add_action( 'template_redirect', array( $this, 'disable_yoast_if_needed' ) );
	}

	/**
	 * Helper to get option with fallback.
	 */
	private function get_plugin_option( $key, $default = array() ) {
		$val = get_option( 'kinda_seo_' . $key, $default );
		return is_array( $val ) ? $val : $default;
	}

	/**
	 * Filters title separator based on general settings.
	 */
	public function filter_title_separator( $sep ) {
		$general_options = $this->get_plugin_option( 'general_settings' );
		if ( ! empty( $general_options['title_separator'] ) ) {
			return $general_options['title_separator'];
		}
		return $sep;
	}

	/**
	 * Legacy filter for wp_title support (older themes not supporting title-tag).
	 */
	public function filter_legacy_wp_title( $title, $sep, $seplocation ) {
		if ( is_feed() ) {
			return $title;
		}

		$custom_title = '';

		if ( is_front_page() || is_home() ) {
			$front_page_id = get_option( 'page_on_front' );
			if ( is_front_page() && $front_page_id ) {
				$custom_title = $this->get_meta_field( $front_page_id, 'seo_title', 'post' );
				if ( empty( $custom_title ) ) {
					$general_options = $this->get_plugin_option( 'general_settings' );
					$template        = isset( $general_options['page_title_template'] ) ? $general_options['page_title_template'] : '%%title%% %%sep%% %%sitename%%';
					$custom_title    = $this->parse_template_tokens( $template, $front_page_id, 'post' );
				}
			} else {
				$general_submenu_options = $this->get_plugin_option( 'general_submenu_settings' );
				$site_name_val           = ! empty( $general_submenu_options['website_name'] ) ? $general_submenu_options['website_name'] : get_bloginfo( 'name' );
				$sep                     = $this->filter_title_separator( '-' );
				$custom_title            = $site_name_val . ' ' . $sep . ' ' . get_bloginfo( 'description' );
			}
		} elseif ( is_singular() ) {
			$post_id      = get_the_ID();
			$custom_title = $this->get_meta_field( $post_id, 'seo_title', 'post' );
			if ( empty( $custom_title ) ) {
				$post_type       = get_post_type( $post_id );
				$general_options = $this->get_plugin_option( 'general_settings' );
				$template_key    = ( 'page' === $post_type ) ? 'page_title_template' : 'post_title_template';
				$template        = isset( $general_options[ $template_key ] ) ? $general_options[ $template_key ] : '%%title%% %%sep%% %%sitename%%';
				$custom_title    = $this->parse_template_tokens( $template, $post_id, 'post' );
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term && isset( $term->term_id ) ) {
				$custom_title = $this->get_meta_field( $term->term_id, 'seo_title', 'term' );
				if ( empty( $custom_title ) ) {
					$general_options = $this->get_plugin_option( 'general_settings' );
					$template_key    = ( 'post_tag' === $term->taxonomy ) ? 'post_tag_title_template' : 'category_title_template';
					$template        = isset( $general_options[ $template_key ] ) ? $general_options[ $template_key ] : '%%term_title%% %%sep%% %%sitename%%';
					$custom_title    = $this->parse_template_tokens( $template, $term->term_id, 'term' );
				}
			}
		}

		if ( ! empty( $custom_title ) ) {
			return esc_html( $custom_title );
		}

		return $title;
	}

	/**
	 * Dynamically overrides title parts for posts, taxonomies, and home.
	 */
	public function filter_document_title( $parts ) {
		// 1. Homepage
		if ( is_front_page() || is_home() ) {
			$front_page_id = get_option( 'page_on_front' );
			if ( is_front_page() && $front_page_id ) {
				$custom_title = $this->get_meta_field( $front_page_id, 'seo_title', 'post' );
				if ( ! empty( $custom_title ) ) {
					$parts['title']   = $custom_title;
					$parts['site']    = '';
					$parts['tagline'] = '';
				} else {
					$general_options = $this->get_plugin_option( 'general_settings' );
					$template        = isset( $general_options['page_title_template'] ) ? $general_options['page_title_template'] : '%%title%% %%sep%% %%sitename%%';
					$parts['title']   = $this->parse_template_tokens( $template, $front_page_id, 'post' );
					$parts['site']    = '';
					$parts['tagline'] = '';
				}
			} else {
				$general_submenu_options = $this->get_plugin_option( 'general_submenu_settings' );
				$parts['title']          = ! empty( $general_submenu_options['website_name'] ) ? $general_submenu_options['website_name'] : get_bloginfo( 'name' );
				$parts['tagline']        = get_bloginfo( 'description' );
				$parts['site']           = '';
			}
			return $parts;
		}

		// 2. Singular Post / Page / Custom Post Type
		if ( is_singular() ) {
			$post_id      = get_the_ID();
			$custom_title = $this->get_meta_field( $post_id, 'seo_title', 'post' );
			if ( ! empty( $custom_title ) ) {
				$parts['title']   = $custom_title;
				$parts['site']    = '';
				$parts['tagline'] = '';
			} else {
				$post_type       = get_post_type( $post_id );
				$general_options = $this->get_plugin_option( 'general_settings' );
				$template_key    = ( 'page' === $post_type ) ? 'page_title_template' : 'post_title_template';
				$template        = isset( $general_options[ $template_key ] ) ? $general_options[ $template_key ] : '%%title%% %%sep%% %%sitename%%';

				$parts['title']   = $this->parse_template_tokens( $template, $post_id, 'post' );
				$parts['site']    = '';
				$parts['tagline'] = '';
			}
			return $parts;
		}

		// 3. Taxonomy Term (Category, Tag, Custom Taxonomy)
		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term && isset( $term->term_id ) ) {
				$custom_title = $this->get_meta_field( $term->term_id, 'seo_title', 'term' );
				if ( ! empty( $custom_title ) ) {
					$parts['title']   = $custom_title;
					$parts['site']    = '';
					$parts['tagline'] = '';
				} else {
					$general_options = $this->get_plugin_option( 'general_settings' );
					$template_key    = ( 'post_tag' === $term->taxonomy ) ? 'post_tag_title_template' : 'category_title_template';
					$template        = isset( $general_options[ $template_key ] ) ? $general_options[ $template_key ] : '%%term_title%% %%sep%% %%sitename%%';

					$parts['title']   = $this->parse_template_tokens( $template, $term->term_id, 'term' );
					$parts['site']    = '';
					$parts['tagline'] = '';
				}
			}
			return $parts;
		}

		return $parts;
	}

	/**
	 * Helper to fetch meta field.
	 */
	public function get_meta_field( $object_id, $key, $type = 'post' ) {
		$fallback_map = array(
			'seo_title'     => 'title',
			'seo_desc'      => 'desc',
			'seo_keywords'  => 'keywords',
			'seo_schema'    => 'schema',
			'seo_canonical' => 'canonical_url',
			'seo_robots'    => 'robots',
			'title'         => 'seo_title',
			'desc'          => 'seo_desc',
			'keywords'      => 'seo_keywords',
			'schema'        => 'seo_schema',
			'canonical_url' => 'seo_canonical',
			'robots'        => 'seo_robots',
		);

		if ( 'post' === $type ) {
			$val = get_post_meta( $object_id, '_kinda_seo_' . $key, true );
			if ( ( '' === $val || null === $val ) && isset( $fallback_map[ $key ] ) ) {
				$val = get_post_meta( $object_id, '_kinda_seo_' . $fallback_map[ $key ], true );
			}
			return $val;
		} else {
			$val = get_term_meta( $object_id, '_kinda_seo_' . $key, true );
			if ( ( '' === $val || null === $val ) && isset( $fallback_map[ $key ] ) ) {
				$val = get_term_meta( $object_id, '_kinda_seo_' . $fallback_map[ $key ], true );
			}
			return $val;
		}
	}

	/**
	 * Gathers and prints meta description, robots, OG, Twitter, and JSON-LD schema tags.
	 */
	public function output_meta_tags() {
		$description   = '';
		$keywords      = '';
		$schema        = '';
		$noindex       = false;
		$nofollow      = false;
		$modified_time = '';

		$resolved_title = '';

		$og_title = '';
		$og_desc  = '';
		$og_image = '';
		$og_url   = '';
		$og_type  = 'website';

		$twitter_title = '';
		$twitter_desc  = '';
		$twitter_image = '';

		// -------------------------------------------------------------
		// 1. Resolve values based on page type
		// -------------------------------------------------------------

		// A. Homepage
		if ( is_front_page() || is_home() ) {
			$front_page_id = get_option( 'page_on_front' );
			if ( is_front_page() && $front_page_id ) {
				$post_id   = $front_page_id;

				// Resolve Meta Title
				$custom_title = $this->get_meta_field( $post_id, 'seo_title', 'post' );
				if ( empty( $custom_title ) ) {
					$general_options = $this->get_plugin_option( 'general_settings' );
					$template        = isset( $general_options['page_title_template'] ) ? $general_options['page_title_template'] : '%%title%% %%sep%% %%sitename%%';
					$resolved_title  = $this->parse_template_tokens( $template, $post_id, 'post' );
				} else {
					$resolved_title  = $custom_title;
				}

				// Fetch custom description
				$custom_desc = $this->get_meta_field( $post_id, 'seo_desc', 'post' );
				if ( ! empty( $custom_desc ) ) {
					$description = $custom_desc;
				} else {
					$general_options = $this->get_plugin_option( 'general_settings' );
					$template        = isset( $general_options['page_desc_template'] ) ? $general_options['page_desc_template'] : '%%excerpt%%';
					$description     = $this->parse_template_tokens( $template, $post_id, 'post' );
				}

				$keywords = $this->get_meta_field( $post_id, 'seo_keywords', 'post' );
				$schema   = $this->get_meta_field( $post_id, 'seo_schema', 'post' );

				$noindex  = (int) $this->get_meta_field( $post_id, 'robots_noindex', 'post' ) === 1;
				$nofollow = (int) $this->get_meta_field( $post_id, 'robots_nofollow', 'post' ) === 1;

				$custom_og_title = $this->get_meta_field( $post_id, 'og_title', 'post' );
				$og_title        = ! empty( $custom_og_title ) ? $custom_og_title : $resolved_title;

				$custom_og_desc = $this->get_meta_field( $post_id, 'og_desc', 'post' );
				$og_desc        = ! empty( $custom_og_desc ) ? $custom_og_desc : $description;

				$custom_og_img = $this->get_meta_field( $post_id, 'og_image', 'post' );
				if ( ! empty( $custom_og_img ) ) {
					$og_image = $custom_og_img;
				} elseif ( has_post_thumbnail( $post_id ) ) {
					$og_image = get_the_post_thumbnail_url( $post_id, 'full' );
				} else {
					$social_options = $this->get_plugin_option( 'social_settings' );
					$og_image       = isset( $social_options['default_social_image'] ) ? $social_options['default_social_image'] : '';
				}

				$og_url  = get_permalink( $post_id );
				$og_type = 'website';

				$custom_tw_title = $this->get_meta_field( $post_id, 'twitter_title', 'post' );
				$twitter_title   = ! empty( $custom_tw_title ) ? $custom_tw_title : $og_title;

				$custom_tw_desc = $this->get_meta_field( $post_id, 'twitter_desc', 'post' );
				$twitter_desc   = ! empty( $custom_tw_desc ) ? $custom_tw_desc : $og_desc;

				$custom_tw_img = $this->get_meta_field( $post_id, 'twitter_image', 'post' );
				$twitter_image = ! empty( $custom_tw_img ) ? $custom_tw_img : $og_image;
			} else {
				$social_options = $this->get_plugin_option( 'general_submenu_settings' );
				$description    = get_bloginfo( 'description' );
				
				$general_submenu_options = $this->get_plugin_option( 'general_submenu_settings' );
				$site_name_val           = ! empty( $general_submenu_options['website_name'] ) ? $general_submenu_options['website_name'] : get_bloginfo( 'name' );
				$sep                     = $this->filter_title_separator( '-' );
				$resolved_title          = $site_name_val . ' ' . $sep . ' ' . get_bloginfo( 'description' );

				$og_title       = $site_name_val;
				$og_desc        = $description;
				$og_image       = isset( $social_options['default_social_image'] ) ? $social_options['default_social_image'] : '';
				$og_url         = home_url( '/' );
				$og_type        = 'website';

				$twitter_title = $resolved_title;
				$twitter_desc  = $og_desc;
				$twitter_image = $og_image;
			}
		}
		// B. Singular post types
		elseif ( is_singular() ) {
			$post_id   = get_the_ID();
			$post_type = get_post_type();

			// Resolve Meta Title
			$custom_title = $this->get_meta_field( $post_id, 'seo_title', 'post' );
			if ( empty( $custom_title ) ) {
				$general_options = $this->get_plugin_option( 'general_settings' );
				$template_key    = ( 'page' === $post_type ) ? 'page_title_template' : 'post_title_template';
				$template        = isset( $general_options[ $template_key ] ) ? $general_options[ $template_key ] : '%%title%% %%sep%% %%sitename%%';
				$resolved_title  = $this->parse_template_tokens( $template, $post_id, 'post' );
			} else {
				$resolved_title  = $custom_title;
			}

			// Main SEO description
			$custom_desc = $this->get_meta_field( $post_id, 'seo_desc', 'post' );
			if ( ! empty( $custom_desc ) ) {
				$description = $custom_desc;
			} else {
				$general_options = $this->get_plugin_option( 'general_settings' );
				$template_key    = ( 'page' === $post_type ) ? 'page_desc_template' : 'post_desc_template';
				$template        = isset( $general_options[ $template_key ] ) ? $general_options[ $template_key ] : '%%excerpt%%';
				$description     = $this->parse_template_tokens( $template, $post_id, 'post' );
			}

			// Keywords & Schema
			$keywords = $this->get_meta_field( $post_id, 'seo_keywords', 'post' );
			$schema   = $this->get_meta_field( $post_id, 'seo_schema', 'post' );

			// Robots metadata
			$robots_meta = $this->get_meta_field( $post_id, 'seo_robots', 'post' );
			if ( ! empty( $robots_meta ) ) {
				$noindex  = strpos( strtolower( $robots_meta ), 'noindex' ) !== false;
				$nofollow = strpos( strtolower( $robots_meta ), 'nofollow' ) !== false;
			} else {
				$noindex  = (int) $this->get_meta_field( $post_id, 'robots_noindex', 'post' ) === 1;
				$nofollow = (int) $this->get_meta_field( $post_id, 'robots_nofollow', 'post' ) === 1;
			}

			// Article modified time
			$modified_time = get_the_modified_date( 'c', $post_id );

			// Open Graph setup
			$custom_og_title = $this->get_meta_field( $post_id, 'og_title', 'post' );
			$og_title        = ! empty( $custom_og_title ) ? $custom_og_title : $resolved_title;

			$custom_og_desc = $this->get_meta_field( $post_id, 'og_desc', 'post' );
			$og_desc        = ! empty( $custom_og_desc ) ? $custom_og_desc : $description;

			$custom_og_img = $this->get_meta_field( $post_id, 'og_image', 'post' );
			if ( ! empty( $custom_og_img ) ) {
				$og_image = $custom_og_img;
			} elseif ( has_post_thumbnail() ) {
				$og_image = get_the_post_thumbnail_url( $post_id, 'full' );
			} else {
				$social_options = $this->get_plugin_option( 'general_submenu_settings' );
				$og_image       = isset( $social_options['default_social_image'] ) ? $social_options['default_social_image'] : '';
			}

			$custom_canonical = $this->get_meta_field( $post_id, 'seo_canonical', 'post' );
			$og_url           = ! empty( $custom_canonical ) ? $custom_canonical : get_permalink();
			
			$custom_og_type = $this->get_meta_field( $post_id, 'og_type', 'post' );
			$og_type        = ! empty( $custom_og_type ) ? $custom_og_type : 'article';

			// Twitter Card setup
			$custom_tw_title = $this->get_meta_field( $post_id, 'twitter_title', 'post' );
			$twitter_title   = ! empty( $custom_tw_title ) ? $custom_tw_title : $og_title;

			$custom_tw_desc = $this->get_meta_field( $post_id, 'twitter_desc', 'post' );
			$twitter_desc   = ! empty( $custom_tw_desc ) ? $custom_tw_desc : $og_desc;

			$custom_tw_img = $this->get_meta_field( $post_id, 'twitter_image', 'post' );
			$twitter_image = ! empty( $custom_tw_img ) ? $custom_tw_img : $og_image;
		}
		// C. Taxonomy Term Archives
		elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term && isset( $term->term_id ) ) {
				$term_id = $term->term_id;

				// Resolve Meta Title
				$custom_title = $this->get_meta_field( $term_id, 'seo_title', 'term' );
				if ( empty( $custom_title ) ) {
					$general_options = $this->get_plugin_option( 'general_settings' );
					$template_key    = ( 'post_tag' === $term->taxonomy ) ? 'post_tag_title_template' : 'category_title_template';
					$template        = isset( $general_options[ $template_key ] ) ? $general_options[ $template_key ] : '%%term_title%% %%sep%% %%sitename%%';
					$resolved_title  = $this->parse_template_tokens( $template, $term_id, 'term' );
				} else {
					$resolved_title  = $custom_title;
				}

				// Main SEO description
				$custom_desc = $this->get_meta_field( $term_id, 'seo_desc', 'term' );
				if ( ! empty( $custom_desc ) ) {
					$description = $custom_desc;
				} else {
					$general_options = $this->get_plugin_option( 'general_settings' );
					$template_key    = ( 'post_tag' === $term->taxonomy ) ? 'post_tag_desc_template' : 'category_desc_template';
					$template        = isset( $general_options[ $template_key ] ) ? $general_options[ $template_key ] : '%%term_description%%';
					$description     = $this->parse_template_tokens( $template, $term_id, 'term' );
				}

				// Keywords & Schema
				$keywords = $this->get_meta_field( $term_id, 'seo_keywords', 'term' );
				$schema   = $this->get_meta_field( $term_id, 'seo_schema', 'term' );

				// Robots
				$noindex  = (int) $this->get_meta_field( $term_id, 'robots_noindex', 'term' ) === 1;
				$nofollow = (int) $this->get_meta_field( $term_id, 'robots_nofollow', 'term' ) === 1;

				// Open Graph setup
				$custom_og_title = $this->get_meta_field( $term_id, 'og_title', 'term' );
				$og_title        = ! empty( $custom_og_title ) ? $custom_og_title : $resolved_title;

				$custom_og_desc = $this->get_meta_field( $term_id, 'og_desc', 'term' );
				$og_desc        = ! empty( $custom_og_desc ) ? $custom_og_desc : $description;

				$custom_og_img = $this->get_meta_field( $term_id, 'og_image', 'term' );
				if ( ! empty( $custom_og_img ) ) {
					$og_image = $custom_og_img;
				} else {
					$social_options = $this->get_plugin_option( 'general_submenu_settings' );
					$og_image       = isset( $social_options['default_social_image'] ) ? $social_options['default_social_image'] : '';
				}

				$og_url  = get_term_link( $term_id );
				$og_type = 'website';

				// Twitter setup
				$custom_tw_title = $this->get_meta_field( $term_id, 'twitter_title', 'term' );
				$twitter_title   = ! empty( $custom_tw_title ) ? $custom_tw_title : $og_title;

				$custom_tw_desc = $this->get_meta_field( $term_id, 'twitter_desc', 'term' );
				$twitter_desc   = ! empty( $custom_tw_desc ) ? $custom_tw_desc : $og_desc;

				$custom_tw_img = $this->get_meta_field( $term_id, 'twitter_image', 'term' );
				$twitter_image = ! empty( $custom_tw_img ) ? $custom_tw_img : $og_image;
			}
		} else {
			$resolved_title = wp_get_document_title();
		}

		// -------------------------------------------------------------
		// 2. Global Advanced settings: Index controls on Archives
		// -------------------------------------------------------------
		$advanced_options = $this->get_plugin_option( 'advanced_settings' );
		if ( ! empty( $advanced_options ) ) {
			if ( is_date() && ! empty( $advanced_options['noindex_archives'] ) ) {
				$noindex = true;
			}
			if ( is_author() && ! empty( $advanced_options['noindex_author'] ) ) {
				$noindex = true;
			}
			if ( is_tag() && ! empty( $advanced_options['noindex_tags'] ) ) {
				$noindex = true;
			}
		}

		// Respect the WordPress global reading setting ("Discourage search engines from indexing this site").
		if ( '0' === get_option( 'blog_public' ) ) {
			$noindex  = true;
			$nofollow = true;
		}

		// -------------------------------------------------------------
		// 3. Print HTML tags
		// -------------------------------------------------------------
		echo "\n<!-- Kinda SEO Manager - Start -->\n";

		// A. Description Tag
		if ( ! empty( $description ) ) {
			echo '<meta name="description" content="' . esc_attr( wp_strip_all_tags( $description ) ) . '" />' . "\n";
		}

		// Keywords Tag
		if ( ! empty( $keywords ) ) {
			echo '<meta name="keywords" content="' . esc_attr( wp_strip_all_tags( $keywords ) ) . '" />' . "\n";
		}

		// Custom Schema JSON-LD Markup Tag
		if ( ! empty( $schema ) ) {
			$clean_schema = preg_replace( '#<script[^>]*>(.*?)</script>#is', '$1', $schema );
			$clean_schema = wp_strip_all_tags( $clean_schema );
			$decoded_custom = json_decode( $clean_schema, true );
			if ( is_array( $decoded_custom ) ) {
				echo '<script type="application/ld+json">' . wp_json_encode( $decoded_custom, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE ) . "</script>\n";
			} elseif ( ! empty( trim( $clean_schema ) ) ) {
				// Script-safe fallback for raw JSON string
				$safe_schema = str_ireplace( '</script>', '<\/script>', $clean_schema );
				echo '<script type="application/ld+json">' . $safe_schema . "</script>\n";
			}
		}

		// E. Global Site Representation & Dynamic Graph Schema (JSON-LD)
		$general_options = $this->get_plugin_option( 'general_submenu_settings' );
		if ( ! empty( $general_options ) ) {
			$home_url  = home_url( '/' );
			$site_name = ! empty( $general_options['website_name'] ) ? $general_options['website_name'] : get_bloginfo( 'name' );
			$site_desc = get_bloginfo( 'description' );

			$graph = array();

			// 1. Publisher Entity (Organization or Person)
			$publisher_id = '';
			if ( ! empty( $general_options['company_or_person'] ) ) {
				$entity_type = $general_options['company_or_person'];
				if ( 'company' === $entity_type ) {
					$org_name = ! empty( $general_options['company_name'] ) ? $general_options['company_name'] : $site_name;
					$org_logo = ! empty( $general_options['company_logo'] ) ? $general_options['company_logo'] : '';

					$publisher = array(
						'@type' => 'Organization',
						'@id'   => $home_url . '#organization',
						'name'  => $org_name,
						'url'   => $home_url,
					);

					if ( ! empty( $org_logo ) ) {
						$publisher['logo'] = array(
							'@type' => 'ImageObject',
							'url'   => $org_logo,
						);
					}

					$graph[] = $publisher;
					$publisher_id = $home_url . '#organization';
				} else {
					$person_name = ! empty( $general_options['person_name'] ) ? $general_options['person_name'] : '';
					$person_logo = ! empty( $general_options['person_logo'] ) ? $general_options['person_logo'] : '';

					if ( ! empty( $person_name ) ) {
						$publisher = array(
							'@type' => 'Person',
							'@id'   => $home_url . '#person',
							'name'  => $person_name,
						);

						if ( ! empty( $person_logo ) ) {
							$publisher['image'] = array(
								'@type'   => 'ImageObject',
								'url'     => $person_logo,
								'caption' => $person_name,
							);
						}

						$graph[] = $publisher;
						$publisher_id = $home_url . '#person';
					}
				}
			}

			// 2. WebSite Entity
			$website = array(
				'@type'       => 'WebSite',
				'@id'         => $home_url . '#website',
				'url'         => $home_url,
				'name'        => $site_name,
				'description' => $site_desc,
			);

			if ( ! empty( $publisher_id ) ) {
				$website['publisher'] = array(
					'@id' => $publisher_id,
				);
			}
			$graph[] = $website;

			// 3. WebPage & Article Entities
			$current_url = '';
			if ( is_singular() ) {
				$current_url = get_permalink();
			} elseif ( is_category() || is_tag() || is_tax() ) {
				$term = get_queried_object();
				if ( $term && isset( $term->term_id ) ) {
					$current_url = get_term_link( $term->term_id );
				}
			} elseif ( is_front_page() || is_home() ) {
				$current_url = $home_url;
			}

			if ( ! empty( $current_url ) ) {
				$webpage = array(
					'@type'       => 'WebPage',
					'@id'         => $current_url . '#webpage',
					'url'         => $current_url,
					'name'        => ! empty( $resolved_title ) ? $resolved_title : get_the_title(),
					'description' => $description,
					'isPartOf'    => array(
						'@id' => $home_url . '#website',
					),
				);

				if ( ! empty( $publisher_id ) ) {
					$webpage['publisher'] = array(
						'@id' => $publisher_id,
					);
				}

				if ( is_singular() ) {
					$post_id   = get_the_ID();
					$post_type = get_post_type( $post_id );

					$webpage['datePublished'] = get_the_date( 'c', $post_id );
					$webpage['dateModified']  = get_the_modified_date( 'c', $post_id );

					if ( 'post' === $post_type ) {
						$author_name = get_the_author_meta( 'display_name', get_post_field( 'post_author', $post_id ) );
						$article     = array(
							'@type'            => 'BlogPosting',
							'@id'              => $current_url . '#article',
							'isPartOf'         => array(
								'@id' => $current_url . '#webpage',
							),
							'headline'         => ! empty( $resolved_title ) ? $resolved_title : get_the_title(),
							'description'      => $description,
							'datePublished'    => get_the_date( 'c', $post_id ),
							'dateModified'     => get_the_modified_date( 'c', $post_id ),
							'mainEntityOfPage' => $current_url,
							'author'           => array(
								'@type' => 'Person',
								'name'  => $author_name,
							),
						);

						if ( ! empty( $publisher_id ) ) {
							$article['publisher'] = array(
								'@id' => $publisher_id,
							);
						}

						if ( has_post_thumbnail( $post_id ) ) {
							$article['image'] = get_the_post_thumbnail_url( $post_id, 'full' );
						}

						$graph[] = $article;
					}
				}

				$graph[] = $webpage;
			}

			$schema_data = array(
				'@context' => 'https://schema.org',
				'@graph'   => $graph,
			);

			// Script-safe JSON encoding to prevent </script> breakouts (XSS prevention)
			echo '<script type="application/ld+json">' . wp_json_encode( $schema_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE ) . "</script>\n";
		}

		// B. Robots Tag
		$robots_content   = array();
		$robots_content[] = $noindex ? 'noindex' : 'index';
		$robots_content[] = $nofollow ? 'nofollow' : 'follow';
		echo '<meta name="robots" content="' . esc_attr( implode( ', ', $robots_content ) ) . '" />' . "\n";

		// Canonical Link Tag
		if ( ! empty( $og_url ) ) {
			echo '<link rel="canonical" href="' . esc_url( $og_url ) . '" />' . "\n";
		}

		// C. Open Graph Tags
		if ( ! empty( $og_title ) ) {
			echo '<meta property="og:locale" content="' . esc_attr( get_locale() ) . '" />' . "\n";
			echo '<meta property="og:type" content="' . esc_attr( $og_type ) . '" />' . "\n";
			echo '<meta property="og:title" content="' . esc_attr( $og_title ) . '" />' . "\n";
			if ( ! empty( $og_desc ) ) {
				echo '<meta property="og:description" content="' . esc_attr( $og_desc ) . '" />' . "\n";
			}
			if ( ! empty( $og_url ) ) {
				echo '<meta property="og:url" content="' . esc_url( $og_url ) . '" />' . "\n";
			}
			echo '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '" />' . "\n";

			if ( is_singular() && ! empty( $modified_time ) ) {
				echo '<meta property="article:modified_time" content="' . esc_attr( $modified_time ) . '" />' . "\n";
			}

			if ( ! empty( $og_image ) ) {
				echo '<meta property="og:image" content="' . esc_url( $og_image ) . '" />' . "\n";

				$og_image_details = $this->get_image_details( $og_image );
				if ( ! empty( $og_image_details['width'] ) ) {
					echo '<meta property="og:image:width" content="' . esc_attr( $og_image_details['width'] ) . '" />' . "\n";
				}
				if ( ! empty( $og_image_details['height'] ) ) {
					echo '<meta property="og:image:height" content="' . esc_attr( $og_image_details['height'] ) . '" />' . "\n";
				}
				if ( ! empty( $og_image_details['type'] ) ) {
					echo '<meta property="og:image:type" content="' . esc_attr( $og_image_details['type'] ) . '" />' . "\n";
				}
			}
		}

		// D. Twitter Card Tags
		if ( ! empty( $twitter_title ) ) {
			echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
			echo '<meta name="twitter:title" content="' . esc_attr( $twitter_title ) . '" />' . "\n";
			if ( ! empty( $twitter_desc ) ) {
				echo '<meta name="twitter:description" content="' . esc_attr( $twitter_desc ) . '" />' . "\n";
			}
			if ( ! empty( $twitter_image ) ) {
				echo '<meta name="twitter:image" content="' . esc_url( $twitter_image ) . '" />' . "\n";
			}

			$social_options = $this->get_plugin_option( 'general_submenu_settings' );
			if ( ! empty( $social_options['twitter_url'] ) ) {
				$twitter_username = ltrim( $social_options['twitter_url'], '@' );
				echo '<meta name="twitter:site" content="@' . esc_attr( $twitter_username ) . '" />' . "\n";
			}
		}

		echo "<!-- Kinda SEO Manager - End -->\n\n";
	}

	/**
	 * Fallback generator to extract plain text summaries from post bodies.
	 */
	private function get_post_excerpt_fallback( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return '';
		}

		if ( ! empty( $post->post_excerpt ) ) {
			return wp_strip_all_tags( strip_shortcodes( $post->post_excerpt ) );
		}

		$content = $post->post_content;
		$content = strip_shortcodes( $content );
		$content = wp_strip_all_tags( $content );
		$content = preg_replace( '/\s+/', ' ', $content );

		return wp_html_excerpt( $content, 150 );
	}

	/**
	 * Parse template tokens like %%title%%, %%sep%%, etc.
	 */
	private function parse_template_tokens( $template, $id = 0, $type = 'post' ) {
		$sep             = $this->filter_title_separator( '-' );
		$general_options = $this->get_plugin_option( 'general_submenu_settings' );
		$sitename        = ! empty( $general_options['website_name'] ) ? $general_options['website_name'] : get_bloginfo( 'name' );
		$sitedesc        = get_bloginfo( 'description' );

		$title   = '';
		$excerpt = '';

		if ( 'post' === $type && $id ) {
			$post = get_post( $id );
			if ( $post ) {
				$title   = $post->post_title;
				$excerpt = $this->get_post_excerpt_fallback( $id );
			}
		} elseif ( 'term' === $type && $id ) {
			$term = get_term( $id );
			if ( $term && ! is_wp_error( $term ) ) {
				$title   = $term->name;
				$excerpt = wp_strip_all_tags( term_description( $term->term_id ) );
			}
		}

		$replacements = array(
			'%%title%%'            => $title,
			'%%term_title%%'       => $title,
			'%%excerpt%%'          => $excerpt,
			'%%term_description%%' => $excerpt,
			'%%sep%%'              => $sep,
			'%%sitename%%'         => $sitename,
			'%%sitedesc%%'         => $sitedesc,
		);

		return str_replace( array_keys( $replacements ), array_values( $replacements ), $template );
	}

	/**
	 * Retrieve width, height, and mime type for an image URL.
	 */
	private function get_image_details( $image_url ) {
		$details = array(
			'width'  => '',
			'height' => '',
			'type'   => '',
		);

		if ( empty( $image_url ) ) {
			return $details;
		}

		$attachment_id = attachment_url_to_postid( $image_url );
		if ( $attachment_id ) {
			$img_data = wp_get_attachment_image_src( $attachment_id, 'full' );
			if ( $img_data ) {
				$details['width']  = $img_data[1];
				$details['height'] = $img_data[2];
			}
			$mime = get_post_mime_type( $attachment_id );
			if ( $mime ) {
				$details['type'] = $mime;
			}
		}

		return $details;
	}

	/**
	 * Appends FAQs section to the end of the post content.
	 */
	public function append_faqs_to_content( $content ) {
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$post_id  = get_the_ID();
		$raw_faqs = $this->get_meta_field( $post_id, 'seo_faqs', 'post' );
		if ( empty( $raw_faqs ) ) {
			return $content;
		}

		$faqs = json_decode( $raw_faqs, true );
		if ( empty( $faqs ) || ! is_array( $faqs ) ) {
			return $content;
		}

		$faq_html = '<div class="kinda-seo-faqs-section" style="margin-top: 40px; padding-top: 20px; border-top: 1px solid #e2e8f0; font-family: inherit;">';
		$faq_html .= '<h2 class="kinda-seo-faqs-title" style="font-size: 20px; font-weight: 700; color: #1e293b; margin-bottom: 20px;">' . esc_html__( 'Frequently Asked Questions', 'kinda-seo-manager' ) . '</h2>';
		$faq_html .= '<div class="kinda-seo-faqs-list" style="display: flex; flex-direction: column; gap: 16px;">';
		
		foreach ( $faqs as $faq ) {
			if ( empty( $faq['question'] ) || empty( $faq['answer'] ) ) {
				continue;
			}
			$faq_html .= '<div class="kinda-seo-faq-item" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px;">';
			$faq_html .= '<h3 class="kinda-seo-faq-question" style="margin: 0 0 8px; font-size: 15px; font-weight: 600; color: #0f172a;">' . esc_html( $faq['question'] ) . '</h3>';
			$faq_html .= '<div class="kinda-seo-faq-answer" style="font-size: 14px; color: #475569; line-height: 1.6;">' . wp_kses_post( $faq['answer'] ) . '</div>';
			$faq_html .= '</div>';
		}
		
		$faq_html .= '</div></div>';

		return $content . $faq_html;
	}

	/**
	 * Disables Yoast SEO presenters on pages optimized by Kinda SEO Manager.
	 */
	public function disable_yoast_if_needed() {
		if ( ! is_singular() && ! is_category() && ! is_tag() && ! is_tax() ) {
			return;
		}

		$post_id = is_singular() ? get_the_ID() : 0;
		$term_id = 0;
		if ( ! $post_id ) {
			$term = get_queried_object();
			if ( $term && isset( $term->term_id ) ) {
				$term_id = $term->term_id;
			}
		}

		$has_title = $post_id ? $this->get_meta_field( $post_id, 'seo_title', 'post' ) : $this->get_meta_field( $term_id, 'seo_title', 'term' );
		$has_desc  = $post_id ? $this->get_meta_field( $post_id, 'seo_desc', 'post' ) : $this->get_meta_field( $term_id, 'seo_desc', 'term' );

		if ( ! empty( $has_title ) || ! empty( $has_desc ) ) {
			add_filter( 'wpseo_frontend_presenters', '__return_empty_array' );
			add_filter( 'wpseo_json_ld_output', '__return_empty_array' );
			add_filter( 'wpseo_canonical', '__return_false' );
			add_filter( 'wpseo_title', '__return_false' );
			add_filter( 'wpseo_metadesc', '__return_false' );
			add_filter( 'wpseo_robots', '__return_false' );
			add_filter( 'wpseo_opengraph_title', '__return_false' );
			add_filter( 'wpseo_opengraph_desc', '__return_false' );
			add_filter( 'wpseo_opengraph_image', '__return_false' );
			
			if ( class_exists( 'WPSEO_Frontend' ) ) {
				$frontend = WPSEO_Frontend::get_instance();
				remove_action( 'wp_head', array( $frontend, 'head' ), 1 );
			}
		}
	}
}
