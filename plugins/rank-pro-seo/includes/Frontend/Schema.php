<?php
/**
 * JSON-LD schema generator.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Outputs structured JSON-LD schema graphs.
 */
final class Schema {
	/**
	 * Output schema.
	 *
	 * @return void
	 */
	public static function output(): void {
		if ( ! rank_pro_seo_is_module_enabled( 'schema' ) || is_feed() || is_robots() ) {
			return;
		}

		$graph = array();

		// WebSite Schema with SearchAction (Sitelinks Searchbox).
		$website_schema = array(
			'@type'           => 'WebSite',
			'@id'             => home_url( '/#website' ),
			'url'             => home_url( '/' ),
			'name'            => get_bloginfo( 'name' ),
			'description'     => get_bloginfo( 'description' ),
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => home_url( '/?s={search_term_string}' ),
				'query-input' => 'required name=search_term_string',
			),
		);
		$graph[] = $website_schema;

		// Organization or Person Schema.
		$org_type = (string) rank_pro_seo_get_option( 'organization_type', 'Organization' );
		$org_name = (string) rank_pro_seo_get_option( 'organization_name', get_bloginfo( 'name' ) );
		$socials  = (array) rank_pro_seo_get_option( 'social_profiles', array() );
		$same_as  = array_values( array_filter( array_map( 'esc_url_raw', $socials ) ) );

		$identity_schema = array(
			'@type'  => $org_type ?: 'Organization',
			'@id'    => home_url( '/#identity' ),
			'name'   => $org_name,
			'url'    => home_url( '/' ),
			'sameAs' => ! empty( $same_as ) ? $same_as : null,
		);
		$graph[] = array_filter( $identity_schema );

		// Singular Post / Page Schema.
		if ( is_singular() ) {
			$post = get_post();
			if ( $post instanceof \WP_Post ) {
				$data        = Meta::get_post_meta( $post->ID );
				$schema_type = $data['schema_type'] ?: rank_pro_seo_get_option( 'schema_default_type', 'Article' );
				$headline    = $data['title'] ?: get_the_title( $post );
				$description = $data['description'] ?: wp_strip_all_tags( get_the_excerpt( $post ) );
				$permalink   = get_permalink( $post );
				$image_url   = $data['social_image'] ?: get_the_post_thumbnail_url( $post, 'full' );
				if ( ! $image_url ) {
					$image_url = (string) rank_pro_seo_get_option( 'social_fallback_image', '' );
				}

				$primary_schema = array(
					'@type'            => $schema_type,
					'@id'              => $permalink . '#' . strtolower( $schema_type ),
					'headline'         => $headline,
					'name'             => $headline,
					'description'      => $description,
					'url'              => $permalink,
					'mainEntityOfPage' => array(
						'@type' => 'WebPage',
						'@id'   => $permalink,
					),
					'datePublished'    => get_the_date( DATE_W3C, $post ),
					'dateModified'     => get_the_modified_date( DATE_W3C, $post ),
					'author'           => array(
						'@type' => 'Person',
						'name'  => get_the_author_meta( 'display_name', (int) $post->post_author ),
						'url'   => get_author_posts_url( (int) $post->post_author ),
					),
					'publisher'        => array(
						'@id' => home_url( '/#identity' ),
					),
					'isPartOf'         => array(
						'@id' => home_url( '/#website' ),
					),
				);

				if ( $image_url ) {
					$primary_schema['image'] = $image_url;
				}

				// FAQ Schema handling.
				$faq_items = get_post_meta( $post->ID, '_rank_pro_seo_faq_items', true );
				if ( ( 'FAQPage' === $schema_type || ! empty( $faq_items ) ) && is_array( $faq_items ) && ! empty( $faq_items ) ) {
					$questions = array();
					foreach ( $faq_items as $item ) {
						if ( ! empty( $item['question'] ) && ! empty( $item['answer'] ) ) {
							$questions[] = array(
								'@type'          => 'Question',
								'name'           => sanitize_text_field( $item['question'] ),
								'acceptedAnswer' => array(
									'@type' => 'Answer',
									'text'  => wp_kses_post( $item['answer'] ),
								),
							);
						}
					}

					if ( ! empty( $questions ) ) {
						if ( 'FAQPage' === $schema_type ) {
							$primary_schema['mainEntity'] = $questions;
						} else {
							$graph[] = array(
								'@type'      => 'FAQPage',
								'@id'        => $permalink . '#faq',
								'mainEntity' => $questions,
							);
						}
					}
				}

				// HowTo Schema handling.
				$howto_steps = get_post_meta( $post->ID, '_rank_pro_seo_howto_steps', true );
				if ( ( 'HowTo' === $schema_type || ! empty( $howto_steps ) ) && is_array( $howto_steps ) && ! empty( $howto_steps ) ) {
					$steps = array();
					$index = 1;
					foreach ( $howto_steps as $step ) {
						if ( ! empty( $step['title'] ) || ! empty( $step['text'] ) ) {
							$steps[] = array(
								'@type'    => 'HowToStep',
								'position' => $index++,
								'name'     => sanitize_text_field( $step['title'] ?? '' ),
								'text'     => sanitize_textarea_field( $step['text'] ?? '' ),
								'url'      => $permalink . '#step-' . ( $index - 1 ),
							);
						}
					}

					if ( ! empty( $steps ) ) {
						if ( 'HowTo' === $schema_type ) {
							$primary_schema['step'] = $steps;
						} else {
							$graph[] = array(
								'@type' => 'HowTo',
								'@id'   => $permalink . '#howto',
								'name'  => $headline,
								'step'  => $steps,
							);
						}
					}
				}

				// Review Schema handling.
				$review_data = get_post_meta( $post->ID, '_rank_pro_seo_review_data', true );
				if ( 'Review' === $schema_type && is_array( $review_data ) && ! empty( $review_data['item_name'] ) ) {
					$rating_val = floatval( $review_data['rating'] ?? 5 );
					$primary_schema['itemReviewed'] = array(
						'@type' => sanitize_text_field( $review_data['item_type'] ?? 'Thing' ),
						'name'  => sanitize_text_field( $review_data['item_name'] ),
					);
					$primary_schema['reviewRating'] = array(
						'@type'       => 'Rating',
						'ratingValue' => $rating_val,
						'bestRating'  => floatval( $review_data['best_rating'] ?? 5 ),
						'worstRating' => floatval( $review_data['worst_rating'] ?? 1 ),
					);
				}

				// VideoObject Schema handling.
				$video_data = get_post_meta( $post->ID, '_rank_pro_seo_video_data', true );
				if ( ( 'VideoObject' === $schema_type || ! empty( $video_data['url'] ) ) && is_array( $video_data ) && ! empty( $video_data['url'] ) ) {
					$video_schema = array(
						'@type'        => 'VideoObject',
						'@id'          => $permalink . '#video',
						'name'         => sanitize_text_field( $video_data['title'] ?? $headline ),
						'description'  => sanitize_textarea_field( $video_data['description'] ?? $description ),
						'thumbnailUrl' => esc_url_raw( $video_data['thumbnail'] ?? $image_url ),
						'uploadDate'   => sanitize_text_field( $video_data['upload_date'] ?? get_the_date( DATE_W3C, $post ) ),
						'contentUrl'   => esc_url_raw( $video_data['url'] ),
						'embedUrl'     => esc_url_raw( $video_data['embed_url'] ?? $video_data['url'] ),
					);
					if ( 'VideoObject' === $schema_type ) {
						$primary_schema = array_merge( $primary_schema, array_filter( $video_schema ) );
					} else {
						$graph[] = array_filter( $video_schema );
					}
				}

				$graph[] = array_filter( $primary_schema );
			}
		}

		// Breadcrumbs Schema.
		if ( rank_pro_seo_is_module_enabled( 'breadcrumbs' ) ) {
			$breadcrumbs = Breadcrumbs::schema();
			if ( ! empty( $breadcrumbs ) ) {
				$graph[] = $breadcrumbs;
			}
		}

		// LocalBusiness Schema.
		$local = (array) rank_pro_seo_get_option( 'local_seo', array() );
		if ( rank_pro_seo_is_module_enabled( 'local-seo' ) && ! empty( $local['business_name'] ) ) {
			$graph[] = array_filter(
				array(
					'@type'        => $local['business_type'] ?: 'LocalBusiness',
					'@id'          => home_url( '/#localbusiness' ),
					'name'         => $local['business_name'],
					'url'          => home_url( '/' ),
					'logo'         => $local['logo'] ?? '',
					'telephone'    => $local['phone'] ?? '',
					'email'        => $local['email'] ?? '',
					'priceRange'   => $local['price_range'] ?? '',
					'hasMap'       => $local['maps_url'] ?? '',
					'address'      => ! empty( $local['address'] ) ? array(
						'@type'         => 'PostalAddress',
						'streetAddress' => $local['address'],
					) : null,
					'openingHours' => ! empty( $local['opening_hours'] ) ? preg_split( '/\r\n|\r|\n/', $local['opening_hours'] ) : null,
				)
			);
		}

		$schema = apply_filters(
			'rank_pro_seo_schema',
			array(
				'@context' => 'https://schema.org',
				'@graph'   => array_values( array_filter( $graph ) ),
			)
		);

		echo '<script type="application/ld+json" class="rank-pro-seo-schema-graph">' . wp_json_encode( $schema, JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
	}
}
