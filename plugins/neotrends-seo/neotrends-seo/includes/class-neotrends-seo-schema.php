<?php
/**
 * Schema.org JSON-LD Markup Generator (BlogPosting, BreadcrumbList, FAQPage + HTML Accordion, HowTo, optional SoftwareApplication).
 * 100% dynamic based on the site's own WordPress settings.
 *
 * @package NeoTrends_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NeoTrends_SEO_Schema {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_head', array( $this, 'output_schema' ), 10 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_faq_styles' ) );
		add_filter( 'the_content', array( $this, 'append_faq_accordion_html' ), 20 );
	}

	/**
	 * Enqueue lightweight CSS for the visible FAQ accordion only when needed.
	 */
	public function enqueue_faq_styles() {
		if ( ! is_singular( 'post' ) ) {
			return;
		}

		$post_id     = get_the_ID();
		$render_html = get_post_meta( $post_id, '_neotrends_seo_faq_render_html', true );
		if ( '0' === $render_html || 'false' === $render_html ) {
			return;
		}

		$faq_items = $this->get_faq_from_meta( $post_id );
		if ( ! empty( $faq_items ) ) {
			wp_enqueue_style(
				'neotrends-seo-faq-css',
				NEOTRENDS_SEO_URL . 'assets/css/frontend-faq.css',
				array(),
				NEOTRENDS_SEO_VERSION
			);
		}
	}

	/**
	 * Output JSON-LD schema markup for singular posts.
	 */
	public function output_schema() {
		if ( ! is_singular( 'post' ) ) {
			return;
		}

		$post_id = get_the_ID();
		$post    = get_post( $post_id );
		if ( ! $post ) {
			return;
		}

		$content = $post->post_content;

		// 1. BlogPosting schema (with dynamic publisher, author, and external citations).
		$this->output_article_schema( $post_id, $post );

		// 2. BreadcrumbList schema.
		$this->output_breadcrumb_schema( $post_id );

		// 3. FAQPage schema (merging sidebar meta items + content-detected items).
		$meta_faq_items    = $this->get_faq_from_meta( $post_id );
		$content_faq_items = $this->extract_faq_items( $content );

		$faq_questions_seen = array();
		$all_faq_items      = array();

		foreach ( array_merge( $meta_faq_items, $content_faq_items ) as $item ) {
			$q = strtolower( trim( $item['question'] ) );
			if ( ! in_array( $q, $faq_questions_seen, true ) ) {
				$faq_questions_seen[] = $q;
				$all_faq_items[]      = $item;
			}
		}

		if ( ! empty( $all_faq_items ) ) {
			$this->output_faq_schema( $all_faq_items );
		}

		// 4. HowTo schema (auto-detected from How-To headings + ordered lists).
		$howto_data = $this->extract_howto_data( $content );
		if ( ! empty( $howto_data ) ) {
			$this->output_howto_schema( $howto_data, $post_id );
		}

		// 5. Optional SoftwareApplication schema (only when explicitly enabled by the post author).
		$this->output_software_schema( $post_id );
	}

	/**
	 * Render visible HTML FAQ Accordion (<details><summary>) at the end of post content
	 * for items saved in sidebar meta that do not already appear verbatim in the post body.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function append_faq_accordion_html( $content ) {
		if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$post_id     = get_the_ID();
		$render_html = get_post_meta( $post_id, '_neotrends_seo_faq_render_html', true );

		if ( '0' === $render_html || 'false' === $render_html ) {
			return $content;
		}

		$meta_faq_items = $this->get_faq_from_meta( $post_id );
		if ( empty( $meta_faq_items ) ) {
			return $content;
		}

		$content_plain_lower = mb_strtolower( wp_strip_all_tags( $content ) );
		$items_to_render     = array();

		foreach ( $meta_faq_items as $item ) {
			$q_clean = trim( $item['question'] );
			if ( '' === $q_clean ) {
				continue;
			}
			if ( false === mb_strpos( $content_plain_lower, mb_strtolower( $q_clean ) ) ) {
				$items_to_render[] = $item;
			}
		}

		if ( empty( $items_to_render ) ) {
			return $content;
		}

		$html  = "\n" . '<section class="neotrends-seo-faq-accordion" aria-label="' . esc_attr__( 'Frequently Asked Questions', 'neotrends-seo' ) . '">';
		$html .= '<h2 class="neotrends-seo-faq-heading">' . esc_html__( 'Frequently Asked Questions', 'neotrends-seo' ) . '</h2>';

		foreach ( $items_to_render as $idx => $item ) {
			$open_attr = ( 0 === $idx ) ? ' open' : '';
			$html     .= '<details class="neotrends-seo-faq-item"' . $open_attr . '>';
			$html     .= '<summary class="neotrends-seo-faq-question">' . esc_html( $item['question'] ) . '</summary>';
			$html     .= '<div class="neotrends-seo-faq-answer"><p>' . esc_html( $item['answer'] ) . '</p></div>';
			$html     .= '</details>';
		}

		$html .= '</section>' . "\n";

		return $content . $html;
	}

	/**
	 * Output BlogPosting schema using the site's own dynamic identity.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	private function output_article_schema( $post_id, $post ) {
		$seo_title   = get_post_meta( $post_id, '_neotrends_seo_title', true );
		$title       = ! empty( $seo_title ) ? $seo_title : get_the_title( $post_id );
		$seo_desc    = get_post_meta( $post_id, '_neotrends_seo_description', true );
		$description = ! empty( $seo_desc ) ? $seo_desc : wp_trim_words( wp_strip_all_tags( $post->post_content ), 30, '...' );

		$author_id     = $post->post_author;
		$author_name   = get_the_author_meta( 'display_name', $author_id );
		$author_schema = array(
			'@type' => 'Person',
			'name'  => $author_name,
			'url'   => get_author_posts_url( $author_id ),
		);

		$publisher_schema = array(
			'@type' => 'Organization',
			'name'  => get_bloginfo( 'name' ),
			'url'   => home_url( '/' ),
		);

		$custom_logo_id = get_theme_mod( 'custom_logo' );
		if ( $custom_logo_id ) {
			$logo_src = wp_get_attachment_image_src( $custom_logo_id, 'full' );
			if ( $logo_src && ! empty( $logo_src[0] ) ) {
				$publisher_schema['logo'] = array(
					'@type' => 'ImageObject',
					'url'   => esc_url_raw( $logo_src[0] ),
				);
				if ( ! empty( $logo_src[1] ) && ! empty( $logo_src[2] ) ) {
					$publisher_schema['logo']['width']  = absint( $logo_src[1] );
					$publisher_schema['logo']['height'] = absint( $logo_src[2] );
				}
			}
		}

		$schema = array(
			'@context'         => 'https://schema.org',
			'@type'            => 'BlogPosting',
			'headline'         => wp_strip_all_tags( $title ),
			'description'      => wp_strip_all_tags( $description ),
			'url'              => get_permalink( $post_id ),
			'datePublished'    => get_the_date( 'c', $post_id ),
			'dateModified'     => get_the_modified_date( 'c', $post_id ),
			'mainEntityOfPage' => array(
				'@type' => 'WebPage',
				'@id'   => get_permalink( $post_id ),
			),
			'author'           => $author_schema,
			'publisher'        => $publisher_schema,
		);

		// Full-resolution featured image (1200px+ recommended for Google Discover).
		$thumb_id = get_post_thumbnail_id( $post_id );
		if ( $thumb_id ) {
			$img_src = wp_get_attachment_image_src( $thumb_id, 'full' );
			if ( $img_src && ! empty( $img_src[0] ) ) {
				$img_schema = array(
					'@type' => 'ImageObject',
					'url'   => esc_url_raw( $img_src[0] ),
				);
				if ( ! empty( $img_src[1] ) && ! empty( $img_src[2] ) ) {
					$img_schema['width']  = absint( $img_src[1] );
					$img_schema['height'] = absint( $img_src[2] );
				}
				$schema['image'] = $img_schema;
			}
		}

		$schema['wordCount'] = str_word_count( wp_strip_all_tags( $post->post_content ) );

		$cats     = get_the_category( $post_id );
		$tags     = get_the_tags( $post_id );
		$keywords = array();
		if ( ! empty( $cats ) ) {
			foreach ( $cats as $cat ) {
				$keywords[] = $cat->name;
			}
		}
		if ( ! empty( $tags ) && ! is_wp_error( $tags ) ) {
			foreach ( $tags as $tag ) {
				$keywords[] = $tag->name;
			}
		}
		if ( ! empty( $keywords ) ) {
			$schema['keywords'] = implode( ', ', $keywords );
		}

		// Authoritative external citations for E-E-A-T.
		$citations = $this->extract_citations( $post->post_content );
		if ( ! empty( $citations ) ) {
			$schema['citation'] = $citations;
		}

		$this->print_json_ld( $schema );
	}

	/**
	 * Output BreadcrumbList schema.
	 *
	 * @param int $post_id Post ID.
	 */
	private function output_breadcrumb_schema( $post_id ) {
		$items    = array();
		$position = 1;

		$items[] = array(
			'@type'    => 'ListItem',
			'position' => $position++,
			'name'     => get_bloginfo( 'name' ) ? get_bloginfo( 'name' ) : __( 'Home', 'neotrends-seo' ),
			'item'     => home_url( '/' ),
		);

		$cats = get_the_category( $post_id );
		if ( ! empty( $cats ) && ! is_wp_error( $cats ) ) {
			$primary_cat = $cats[0];
			$cat_link    = get_category_link( $primary_cat->term_id );
			if ( ! empty( $cat_link ) && ! is_wp_error( $cat_link ) ) {
				$items[] = array(
					'@type'    => 'ListItem',
					'position' => $position++,
					'name'     => $primary_cat->name,
					'item'     => $cat_link,
				);
			}
		}

		$items[] = array(
			'@type'    => 'ListItem',
			'position' => $position,
			'name'     => get_the_title( $post_id ),
			'item'     => get_permalink( $post_id ),
		);

		$schema = array(
			'@context'        => 'https://schema.org',
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $items,
		);

		$this->print_json_ld( $schema );
	}

	/**
	 * Extract non-sponsored external URLs from content for Schema.org citation property.
	 *
	 * @param string $content Post content.
	 * @return array
	 */
	private function extract_citations( $content ) {
		if ( empty( $content ) ) {
			return array();
		}

		$citations = array();
		$home_host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$home_host = $home_host ? preg_replace( '/^www\./i', '', strtolower( $home_host ) ) : '';

		if ( preg_match_all( '/<a\s+([^>]*href=["\']([^"\']+)["\'][^>]*)>/i', $content, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$attrs = $match[1];
				$url   = trim( $match[2] );

				if ( 0 !== strpos( $url, 'http://' ) && 0 !== strpos( $url, 'https://' ) ) {
					continue;
				}

				if ( preg_match( '/rel=["\'][^"\']*(?:nofollow|sponsored|ugc)[^"\']*["\']/i', $attrs ) ) {
					continue;
				}

				$link_host = wp_parse_url( $url, PHP_URL_HOST );
				if ( empty( $link_host ) ) {
					continue;
				}
				$clean_host = preg_replace( '/^www\./i', '', strtolower( $link_host ) );

				if ( $clean_host === $home_host ) {
					continue;
				}

				$clean_url = esc_url_raw( $url );
				if ( ! empty( $clean_url ) && ! in_array( $clean_url, $citations, true ) ) {
					$citations[] = $clean_url;
				}

				if ( count( $citations ) >= 10 ) {
					break;
				}
			}
		}

		return $citations;
	}

	/**
	 * Extract FAQ items automatically from post content (FAQ headings, inline bold Q&A, or <details><summary>).
	 *
	 * @param string $content Post content.
	 * @return array
	 */
	private function extract_faq_items( $content ) {
		$faq_items = array();

		if ( preg_match( '/<h[2-3][^>]*>.*?(FAQ|Frequently Asked).*?<\/h[2-3]>/i', $content ) ) {
			$parts = preg_split( '/<h[2-3][^>]*>.*?(FAQ|Frequently Asked).*?<\/h[2-3]>/i', $content, 2 );
			if ( isset( $parts[1] ) ) {
				$faq_content = $parts[1];
				$next_h2     = strpos( $faq_content, '<h2' );
				if ( false !== $next_h2 ) {
					$faq_content = substr( $faq_content, 0, $next_h2 );
				}

				preg_match_all( '/<h[3-4][^>]*>(.*?)<\/h[3-4]>\s*<p>(.*?)<\/p>/is', $faq_content, $matches, PREG_SET_ORDER );
				foreach ( $matches as $match ) {
					$question = trim( wp_strip_all_tags( $match[1] ) );
					$answer   = trim( wp_strip_all_tags( $match[2] ) );
					if ( ! empty( $question ) && ! empty( $answer ) ) {
						$faq_items[] = array(
							'question' => $question,
							'answer'   => $answer,
						);
					}
				}

				preg_match_all( '/<p[^>]*>\s*<(?:strong|b)[^>]*>(.*?\?)<\/(?:strong|b)>\s*(.*?)<\/p>/is', $faq_content, $bold_matches, PREG_SET_ORDER );
				foreach ( $bold_matches as $bm ) {
					$question = trim( wp_strip_all_tags( $bm[1] ) );
					$answer   = trim( wp_strip_all_tags( $bm[2] ) );
					if ( ! empty( $question ) && ! empty( $answer ) ) {
						$faq_items[] = array(
							'question' => $question,
							'answer'   => $answer,
						);
					}
				}
			}
		}

		if ( preg_match_all( '/<details[^>]*>\s*<summary[^>]*>(.*?)<\/summary>(.*?)<\/details>/is', $content, $details_matches, PREG_SET_ORDER ) ) {
			foreach ( $details_matches as $dm ) {
				$question = trim( wp_strip_all_tags( $dm[1] ) );
				$answer   = trim( wp_strip_all_tags( $dm[2] ) );
				if ( ! empty( $question ) && ! empty( $answer ) ) {
					$faq_items[] = array(
						'question' => $question,
						'answer'   => $answer,
					);
				}
			}
		}

		return $faq_items;
	}

	/**
	 * Get custom FAQ items stored via Gutenberg sidebar meta.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	private function get_faq_from_meta( $post_id ) {
		$raw = get_post_meta( $post_id, '_neotrends_seo_faq_items', true );
		if ( empty( $raw ) ) {
			return array();
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}

		$items = array();
		foreach ( $decoded as $entry ) {
			$q = isset( $entry['question'] ) ? sanitize_text_field( $entry['question'] ) : '';
			$a = isset( $entry['answer'] ) ? wp_strip_all_tags( $entry['answer'] ) : '';
			if ( '' !== $q && '' !== $a ) {
				$items[] = array(
					'question' => $q,
					'answer'   => $a,
				);
			}
		}
		return $items;
	}

	/**
	 * Output FAQPage schema.
	 *
	 * @param array $faq_items Array of Q&A items.
	 */
	private function output_faq_schema( $faq_items ) {
		$schema = array(
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'mainEntity' => array(),
		);

		foreach ( $faq_items as $item ) {
			$schema['mainEntity'][] = array(
				'@type'          => 'Question',
				'name'           => $item['question'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $item['answer'],
				),
			);
		}

		$this->print_json_ld( $schema );
	}

	/**
	 * Auto-detect HowTo steps from ordered lists following a "How to" heading.
	 *
	 * @param string $content Post content.
	 * @return array
	 */
	private function extract_howto_data( $content ) {
		$howto = array();

		if ( preg_match( '/<h[2-3][^>]*>(.*?(how to|step by step).*?)<\/h[2-3]>/i', $content, $heading_match ) ) {
			$howto['name'] = trim( wp_strip_all_tags( $heading_match[1] ) );
			$pos           = strpos( $content, $heading_match[0] );
			$after         = substr( $content, $pos + strlen( $heading_match[0] ) );

			if ( preg_match( '/<ol[^>]*>(.*?)<\/ol>/is', $after, $ol_match ) ) {
				preg_match_all( '/<li[^>]*>(.*?)<\/li>/is', $ol_match[1], $li_matches );
				if ( ! empty( $li_matches[1] ) ) {
					$howto['steps'] = array();
					foreach ( $li_matches[1] as $step ) {
						$clean_step = trim( wp_strip_all_tags( $step ) );
						if ( '' !== $clean_step ) {
							$howto['steps'][] = $clean_step;
						}
					}
				}
			}
		}

		return ! empty( $howto['steps'] ) ? $howto : array();
	}

	/**
	 * Output HowTo schema.
	 *
	 * @param array $howto   Extracted HowTo data.
	 * @param int   $post_id Post ID.
	 */
	private function output_howto_schema( $howto, $post_id ) {
		$schema = array(
			'@context' => 'https://schema.org',
			'@type'    => 'HowTo',
			'name'     => $howto['name'],
			'step'     => array(),
		);

		foreach ( $howto['steps'] as $index => $step_text ) {
			$schema['step'][] = array(
				'@type'    => 'HowToStep',
				'position' => $index + 1,
				'text'     => $step_text,
			);
		}

		$image = get_the_post_thumbnail_url( $post_id, 'large' );
		if ( ! empty( $image ) ) {
			$schema['image'] = esc_url_raw( $image );
		}

		$this->print_json_ld( $schema );
	}

	/**
	 * Output optional SoftwareApplication schema (only when enabled per-post by the author).
	 *
	 * @param int $post_id Post ID.
	 */
	private function output_software_schema( $post_id ) {
		$enabled = get_post_meta( $post_id, '_neotrends_seo_software_schema_enabled', true );
		if ( '1' !== $enabled && 'true' !== $enabled ) {
			return;
		}

		$name = get_post_meta( $post_id, '_neotrends_seo_software_name', true );
		if ( empty( $name ) ) {
			return;
		}

		$price        = get_post_meta( $post_id, '_neotrends_seo_software_price', true );
		$currency     = get_post_meta( $post_id, '_neotrends_seo_software_currency', true );
		$os           = get_post_meta( $post_id, '_neotrends_seo_software_os', true );
		$category     = get_post_meta( $post_id, '_neotrends_seo_software_category', true );
		$rating       = get_post_meta( $post_id, '_neotrends_seo_software_rating_value', true );
		$review_count = get_post_meta( $post_id, '_neotrends_seo_software_review_count', true );

		$schema = array(
			'@context'            => 'https://schema.org',
			'@type'               => 'SoftwareApplication',
			'name'                => $name,
			'operatingSystem'     => ! empty( $os ) ? $os : 'Cross-platform',
			'applicationCategory' => ! empty( $category ) ? $category : 'UtilitiesApplication',
		);

		if ( '' !== $price ) {
			$schema['offers'] = array(
				'@type'         => 'Offer',
				'price'         => $price,
				'priceCurrency' => ! empty( $currency ) ? $currency : 'USD',
				'availability'  => 'https://schema.org/InStock',
			);
		}

		if ( ! empty( $rating ) && ! empty( $review_count ) ) {
			$schema['aggregateRating'] = array(
				'@type'       => 'AggregateRating',
				'ratingValue' => $rating,
				'reviewCount' => $review_count,
			);
		}

		$this->print_json_ld( $schema );
	}

	/**
	 * Safely print a JSON-LD script block.
	 *
	 * @param array $schema Structured data array.
	 */
	private function print_json_ld( $schema ) {
		echo '<script type="application/ld+json">' . "\n";
		echo wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
		echo "\n" . '</script>' . "\n";
	}
}

new NeoTrends_SEO_Schema();
