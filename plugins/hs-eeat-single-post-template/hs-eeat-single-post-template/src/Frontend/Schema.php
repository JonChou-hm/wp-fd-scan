<?php
/**
 * Schema.org JSON-LD for posts that use the layout.
 *
 * One graph with the WebPage, the BlogPosting, the author (and reviewer) as
 * Person, the publisher and, when the post has an FAQ, an FAQPage. Set to
 * "Automatic", it stays out of the way of SEO plugins that print their own
 * schema, so a page never gets two competing graphs.
 *
 * @package HelloSatya\EEATPostTemplate
 */

namespace HelloSatya\EEATPostTemplate\Frontend;

use HelloSatya\EEATPostTemplate\Api;
use HelloSatya\EEATPostTemplate\Data;

defined( 'ABSPATH' ) || exit;

/**
 * JSON-LD output.
 */
class Schema extends Api {

	/**
	 * Register the output.
	 */
	public function __construct() {
		add_action( 'wp_head', array( $this, 'output' ), 30 );
	}

	/**
	 * Whether an SEO plugin that prints schema is active.
	 *
	 * @return bool
	 */
	public static function seo_plugin_active() {
		$active = defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) || class_exists( 'The_SEO_Framework\Load', false );

		/**
		 * Filters whether another plugin already prints schema (then "Automatic" prints none).
		 *
		 * @param bool $active Whether a known SEO plugin is active.
		 */
		return (bool) apply_filters( 'eeat_pt_seo_plugin_active', $active );
	}

	/**
	 * Print the JSON-LD on single posts that use the layout.
	 *
	 * @return void
	 */
	public function output() {
		$mode = (string) self::get_setting( 'schema', 'auto' );
		if ( 'off' === $mode || ( 'auto' === $mode && self::seo_plugin_active() ) ) {
			return;
		}
		if ( ! is_singular() || ! Data::is_enabled( get_queried_object_id() ) ) {
			return;
		}

		$data = Data::for_post( get_queried_object_id() );
		if ( ! $data ) {
			return;
		}

		$json = wp_json_encode( self::graph( $data ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG );
		if ( $json ) {
			wp_print_inline_script_tag( $json, array( 'type' => 'application/ld+json' ) );
		}
	}

	/**
	 * Build the schema graph for one post.
	 *
	 * @param array<string, mixed> $data Data::for_post().
	 * @return array<string, mixed>
	 */
	public static function graph( array $data ) {
		$url       = (string) $data['url'];
		$publisher = self::publisher();
		$graph     = array();

		$page = array(
			'@type' => 'WebPage',
			'@id'   => $url,
			'url'   => $url,
			'name'  => $data['title'],
		);

		$article = array(
			'@type'            => 'BlogPosting',
			'@id'              => $url . '#article',
			'headline'         => $data['title'],
			'mainEntityOfPage' => array( '@id' => $url ),
			'datePublished'    => gmdate( 'c', (int) $data['published'] ),
			'dateModified'     => gmdate( 'c', (int) $data['modified'] ),
			'publisher'        => array( '@id' => $publisher['@id'] ),
		);
		if ( '' !== $data['excerpt'] ) {
			$article['description'] = $data['excerpt'];
		}
		if ( '' !== $data['image'] ) {
			$article['image'] = $data['image'];
		}
		if ( ! empty( $data['sources'] ) ) {
			$article['citation'] = array_map(
				static function ( $source ) {
					return array(
						'@type' => 'CreativeWork',
						'name'  => $source['title'],
						'url'   => $source['url'],
					);
				},
				$data['sources']
			);
		}

		if ( ! empty( $data['author'] ) ) {
			$author            = self::person( $data['author'] );
			$article['author'] = array( '@id' => $author['@id'] );
			$graph[]           = $author;
		}

		if ( ! empty( $data['reviewer'] ) ) {
			$reviewer             = self::person( $data['reviewer'] );
			$page['reviewedBy']   = array( '@id' => $reviewer['@id'] );
			$page['lastReviewed'] = gmdate( 'c', (int) $data['modified'] );
			$graph[]              = $reviewer;
		}

		array_unshift( $graph, $page, $article, $publisher );

		if ( ! empty( $data['faq'] ) ) {
			$graph[] = array(
				'@type'      => 'FAQPage',
				'@id'        => $url . '#faq',
				'isPartOf'   => array( '@id' => $url ),
				'mainEntity' => array_map(
					static function ( $row ) {
						return array(
							'@type'          => 'Question',
							'name'           => $row['q'],
							'acceptedAnswer' => array(
								'@type' => 'Answer',
								'text'  => wp_strip_all_tags( $row['a'] ),
							),
						);
					},
					$data['faq']
				),
			);
		}

		$schema = array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);

		/**
		 * Filters the JSON-LD graph of a post before it is printed.
		 *
		 * @param array $schema The schema.
		 * @param array $data   Data::for_post().
		 */
		return (array) apply_filters( 'eeat_pt_schema', $schema, $data );
	}

	/**
	 * A Person node from Data::person().
	 *
	 * @param array<string, mixed> $person Person data.
	 * @return array<string, mixed>
	 */
	public static function person( array $person ) {
		$node = array(
			'@type' => 'Person',
			'@id'   => $person['archive_url'] . '#person',
			'name'  => $person['name'],
			'url'   => '' !== $person['website'] ? $person['website'] : $person['archive_url'],
		);
		if ( '' !== $person['avatar'] ) {
			$node['image'] = $person['avatar'];
		}
		if ( '' !== $person['job_title'] ) {
			$node['jobTitle'] = $person['job_title'];
		}
		if ( '' !== $person['bio'] ) {
			$node['description'] = wp_strip_all_tags( $person['bio'] );
		}
		if ( ! empty( $person['expertise'] ) ) {
			$node['knowsAbout'] = $person['expertise'];
		}
		$same_as = $person['profiles'];
		if ( '' !== $person['website'] ) {
			array_unshift( $same_as, $person['website'] );
		}
		if ( $same_as ) {
			$node['sameAs'] = array_values( array_unique( $same_as ) );
		}
		return $node;
	}

	/**
	 * The publisher node: an Organization (with the site icon as logo) or a Person.
	 *
	 * @return array<string, mixed>
	 */
	public static function publisher() {
		$type = 'Person' === self::get_setting( 'publisher_type', 'Organization' ) ? 'Person' : 'Organization';
		$name = trim( (string) self::get_setting( 'publisher_name', '' ) );

		$node = array(
			'@type' => $type,
			'@id'   => home_url( '/#publisher' ),
			'name'  => '' !== $name ? $name : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'url'   => home_url( '/' ),
		);

		$icon = get_site_icon_url( 512 );
		if ( $icon ) {
			$node[ 'Organization' === $type ? 'logo' : 'image' ] = $icon;
		}
		return $node;
	}
}
