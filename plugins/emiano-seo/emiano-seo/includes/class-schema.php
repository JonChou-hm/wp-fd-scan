<?php
/**
 * Basic structured data output.
 *
 * @package EMIANO_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Outputs the publisher, website, page and article graph. */
class EMIANO_SEO_Schema {
	/** Register the output hook. */
	public function __construct() {
		add_action( 'wp_head', array( $this, 'output' ) );
	}

	/** Print one safely encoded JSON-LD graph. */
	public function output() {
		if ( is_admin() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$settings = EMIANO_SEO_Settings::get();
		if ( ! $settings['output_schema'] ) {
			return;
		}
		$home = home_url( '/' );
		$type = in_array( $settings['org_type'], array( 'Organization', 'Corporation', 'NewsMediaOrganization', 'Person' ), true ) ? $settings['org_type'] : 'Organization';
		$publisher_id = $home . ( 'Person' === $type ? '#person' : '#organization' );
		$publisher = array(
			'@type' => $type,
			'@id'   => $publisher_id,
			'name'  => '' !== trim( $settings['org_name'] ) ? $settings['org_name'] : get_bloginfo( 'name' ),
			'url'   => $home,
		);
		$publisher = array_merge( $publisher, $this->organization_properties( $settings, 'org_', 'Person' === $type ) );
		if ( 'Person' !== $type ) {
			$logo = wp_get_attachment_image_src( EMIANO_SEO_Settings::image_id( $settings['org_logo'] ), 'full' );
			if ( $logo ) {
				$publisher['logo'] = array( '@type' => 'ImageObject', 'url' => esc_url_raw( $logo[0] ), 'width' => $logo[1], 'height' => $logo[2] );
			} elseif ( '' !== $settings['org_logo_url'] ) {
				$publisher['logo'] = $settings['org_logo_url'];
			}
			if ( '' !== trim( $settings['parent_name'] ) ) {
				$publisher['parentOrganization'] = array(
					'@type' => in_array( $settings['parent_type'], array( 'Organization', 'Corporation' ), true ) ? $settings['parent_type'] : 'Corporation',
					'name'  => $settings['parent_name'],
				);
				$publisher['parentOrganization'] = array_merge( $publisher['parentOrganization'], $this->organization_properties( $settings, 'parent_' ) );
				$parent_logo = wp_get_attachment_image_src( EMIANO_SEO_Settings::image_id( $settings['parent_logo'] ), 'full' );
				if ( $parent_logo ) {
					$publisher['parentOrganization']['logo'] = array( '@type' => 'ImageObject', 'url' => esc_url_raw( $parent_logo[0] ), 'width' => $parent_logo[1], 'height' => $parent_logo[2] );
				} elseif ( '' !== $settings['parent_logo_url'] ) {
					$publisher['parentOrganization']['logo'] = $settings['parent_logo_url'];
				}
				if ( $settings['parent_url'] ) {
					$publisher['parentOrganization']['url'] = esc_url_raw( $settings['parent_url'] );
				}
			}
		}
		$graph = array(
			$publisher,
			array( '@type' => 'WebSite', '@id' => $home . '#website', 'url' => $home, 'name' => get_bloginfo( 'name' ), 'publisher' => array( '@id' => $publisher_id ) ),
		);
		$url = EMIANO_SEO_Frontend::page_url();
		$has_page = '' !== EMIANO_SEO_Settings::current_type() && '' !== $url;
		$breadcrumb_items = $settings['schema_breadcrumb'] ? EMIANO_SEO_Breadcrumbs::items() : array();
		if ( $has_page ) {
			$title = EMIANO_SEO_Frontend::resolve( 'title' );
			$page = array( '@type' => 'WebPage', '@id' => $url . '#webpage', 'url' => $url, 'name' => '' !== $title ? $title : wp_get_document_title(), 'isPartOf' => array( '@id' => $home . '#website' ) );
			$page['description'] = EMIANO_SEO_Frontend::resolve( 'description' );
			if ( $breadcrumb_items ) {
				$page['breadcrumb'] = array( '@id' => $url . '#breadcrumb' );
			}
			$graph[] = $page;
		}
		if ( $breadcrumb_items ) {
			$breadcrumb = array( '@type' => 'BreadcrumbList', 'itemListElement' => array() );
			if ( $has_page ) {
				$breadcrumb['@id'] = $url . '#breadcrumb';
			}
			foreach ( $breadcrumb_items as $index => $item ) {
				$list_item = array( '@type' => 'ListItem', 'position' => $index + 1, 'name' => $item['name'] );
				if ( ! empty( $item['url'] ) ) {
					$list_item['item'] = esc_url_raw( $item['url'] );
				}
				$breadcrumb['itemListElement'][] = $list_item;
			}
			$graph[] = $breadcrumb;
		}
		$post = is_singular() ? get_queried_object() : null;
		if ( $post instanceof WP_Post && ! is_front_page() && isset( EMIANO_SEO_Settings::article_post_types()[ $post->post_type ] ) && $url ) {
			$article_type = get_post_meta( $post->ID, '_emiano_seo_article_type', true );
			if ( ! isset( EMIANO_SEO_Settings::article_types()[ $article_type ] ) ) {
				$article_type = EMIANO_SEO_Settings::article_type( $post->post_type );
			}
			if ( 'none' !== $article_type ) {
				$article = array(
					'@type' => $article_type,
					'@id' => $url . '#article',
					'headline' => wp_strip_all_tags( get_the_title( $post ) ),
					'datePublished' => get_the_date( 'c', $post ),
					'dateModified' => get_the_modified_date( 'c', $post ),
					'publisher' => array( '@id' => $publisher_id ),
				);
				$author_id = EMIANO_SEO_Settings::effective_author_id( $post );
				if ( 'publisher' === EMIANO_SEO_Settings::article_author( $post->post_type ) ) {
					$article['author'] = array( '@id' => $publisher_id );
				} elseif ( $author_id && get_userdata( $author_id ) ) {
					$article['author'] = array( '@type' => 'Person', 'name' => get_the_author_meta( 'display_name', $author_id ), 'url' => get_author_posts_url( $author_id ) );
					$job_title = get_user_meta( $author_id, 'emiano_seo_job_title', true );
					$same_as = get_user_meta( $author_id, 'emiano_seo_same_as', true );
					if ( is_string( $job_title ) && '' !== $job_title ) {
						$article['author']['jobTitle'] = $job_title;
					}
					if ( is_array( $same_as ) && $same_as ) {
						$article['author']['sameAs'] = array_values( $same_as );
					}
				}
				$image = EMIANO_SEO_Frontend::social_image( $post, $settings );
				if ( $image ) {
					$article['image'] = esc_url_raw( $image[0] );
				}
				if ( $has_page ) {
					$article['mainEntityOfPage'] = array( '@id' => $url . '#webpage' );
				}
				$graph[] = $article;
			}
		}
		$json = wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => $this->nonempty( $graph ) ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( false !== $json ) {
			// JSON_HEX_TAG prevents HTML script termination within encoded values.
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<script type="application/ld+json">' . $json . '</script>' . "\n";
		}
	}

	/** Remove empty properties recursively.
	 * @param array $values Graph or node properties.
	 */
	private function nonempty( $values ) {
		foreach ( $values as $key => $value ) {
			if ( is_array( $value ) ) {
				$values[ $key ] = $this->nonempty( $value );
			}
			if ( '' === $values[ $key ] || null === $values[ $key ] || false === $values[ $key ] || 0 === $values[ $key ] || array() === $values[ $key ] ) {
				unset( $values[ $key ] );
			}
		}
		return $values;
	}
	/** Return optional publisher or parent properties.
	 * @param array  $settings  Saved settings.
	 * @param string $prefix    Settings key prefix.
	 * @param bool   $is_person Whether the publisher is a person.
	 */
	private function organization_properties( $settings, $prefix, $is_person = false ) {
		$properties = array();
		foreach ( array( 'alternate_name' => 'alternateName', 'same_as' => 'sameAs', 'legal_name' => 'legalName' ) as $field => $property ) {
			if ( $is_person && 'legal_name' === $field ) {
				continue;
			}
			$value = $settings[ $prefix . $field ];
			if ( is_array( $value ) ? ! empty( $value ) : '' !== trim( $value ) ) {
				$properties[ $property ] = $value;
			}
		}
		if ( ! $is_person ) {
			$address = array();
			foreach ( array( 'street' => 'streetAddress', 'locality' => 'addressLocality', 'region' => 'addressRegion', 'postal' => 'postalCode', 'country' => 'addressCountry' ) as $field => $property ) {
				$value = $settings[ $prefix . 'address' ][ $field ] ?? '';
				if ( '' !== trim( $value ) ) {
					$address[ $property ] = $value;
				}
			}
			if ( $address ) {
				$properties['address'] = array( '@type' => 'PostalAddress' ) + $address;
			}
		}
		return $properties;
	}

}
