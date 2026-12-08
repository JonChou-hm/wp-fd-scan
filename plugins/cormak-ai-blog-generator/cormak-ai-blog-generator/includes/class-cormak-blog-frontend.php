<?php
/**
 * Front end: FAQ structured data for imported articles and a meta description
 * when no SEO plugin manages one.
 *
 * @package CormakBlog
 */

defined( 'ABSPATH' ) || exit;

/**
 * Prints into <head> on single posts created by the plugin only.
 */
class Cormak_Blog_Frontend {

	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'head' ), 2 );
		add_filter( 'document_title_parts', array( __CLASS__, 'title' ) );
	}

	public static function title( $parts ) {
		$settings = Cormak_Blog_Settings::get();
		if ( is_singular() && $settings['meta_fallback'] && '' === Cormak_Blog_Settings::seo_plugin() && ! post_password_required() && get_post_meta( get_queried_object_id(), Cormak_Blog_Importer::META_ARTICLE, true ) ) {
			$title = get_post_meta( get_queried_object_id(), Cormak_Blog_Importer::META_SEO_TITLE, true );
			if ( $title ) {
				$parts['title'] = wp_strip_all_tags( $title );
			}
		}
		return $parts;
	}

	public static function head() {
		if ( ! is_singular() ) {
			return;
		}
		$post_id = get_queried_object_id();
		if ( ! $post_id || ! get_post_meta( $post_id, Cormak_Blog_Importer::META_ARTICLE, true ) || post_password_required( $post_id ) ) {
			return;
		}
		$settings = Cormak_Blog_Settings::get();
		if ( $settings['meta_fallback'] && '' === Cormak_Blog_Settings::seo_plugin() ) {
			$description = (string) get_post_meta( $post_id, Cormak_Blog_Importer::META_DESCRIPTION, true );
			if ( '' !== $description ) {
				echo '<meta name="description" content="' . esc_attr( $description ) . '">' . "\n";
			}
		}
		if ( ! $settings['faq_schema'] ) {
			return;
		}
		$faq = get_post_meta( $post_id, Cormak_Blog_Importer::META_FAQ, true );
		if ( ! is_array( $faq ) || ! $faq ) {
			return;
		}
		$entities = array();
		foreach ( $faq as $item ) {
			if ( ! empty( $item['question'] ) && ! empty( $item['answer'] ) ) {
				$entities[] = array(
					'@type'          => 'Question',
					'name'           => wp_strip_all_tags( (string) $item['question'] ),
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => wp_strip_all_tags( (string) $item['answer'] ),
					),
				);
			}
		}
		if ( ! $entities ) {
			return;
		}
		$schema = array(
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'mainEntity' => $entities,
		);
		echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ) . "</script>\n";
	}
}
