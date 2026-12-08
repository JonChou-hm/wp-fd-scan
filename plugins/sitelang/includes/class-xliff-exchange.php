<?php
/**
 * XLIFF translation exchange.
 *
 * @package SiteLangWC
 */

namespace SiteLangWC;

defined( 'ABSPATH' ) || exit;

/**
 * Export and import mapped post fields without publishing or changing mappings.
 */
final class XLIFF_Exchange {
	/** @var Languages */
	private $languages;

	/** @var Mapping_Repository */
	private $mapping;

	/**
	 * Constructor.
	 *
	 * @param Languages          $languages Language service.
	 * @param Mapping_Repository $mapping Mapping repository.
	 */
	public function __construct( Languages $languages, Mapping_Repository $mapping ) {
		$this->languages = $languages;
		$this->mapping   = $mapping;
	}

	/**
	 * Stream an XLIFF 1.2 export for one enabled language.
	 *
	 * @param string $language Language code.
	 * @return void
	 */
	public function export( $language ) {
		$language = $this->languages->sanitize_code( $language );
		if ( ! $this->languages->is_enabled( $language ) ) {
			wp_die( esc_html__( 'The selected language is not enabled.', 'sitelang' ), '', array( 'response' => 400 ) );
		}

		$rows = $this->mapping->get_for_language( $language );
		$xml  = array(
			'<?xml version="1.0" encoding="UTF-8"?>',
			'<xliff version="1.2" xmlns="urn:oasis:names:tc:xliff:document:1.2">',
			'<file source-language="' . esc_attr( $this->languages->get_default_code() ) . '" target-language="' . esc_attr( $language ) . '" datatype="x-wp-sitelang">',
			'<body>',
		);

		foreach ( $rows as $row ) {
			if ( ! in_array( sanitize_key( $row->content_type ), array( 'page', 'post' ), true ) ) {
				continue;
			}
			$original    = get_post( absint( $row->original_id ) );
			$translation = get_post( absint( $row->translation_id ) );
			if ( ! $original || ! $translation ) {
				continue;
			}

			$fields = array(
				'post_title'   => array( $original->post_title, $translation->post_title ),
				'post_content' => array( $original->post_content, $translation->post_content ),
				'post_excerpt' => array( $original->post_excerpt, $translation->post_excerpt ),
				'post_name'    => array( $original->post_name, $translation->post_name ),
			);

			foreach ( $fields as $field => $values ) {
				$id    = absint( $row->original_id ) . ':' . sanitize_key( $field );
				$xml[] = '<trans-unit id="' . esc_attr( $id ) . '" resname="' . esc_attr( $field ) . '">';
				$xml[] = '<source>' . $this->cdata( (string) $values[0] ) . '</source>';
				$xml[] = '<target>' . $this->cdata( (string) $values[1] ) . '</target>';
				$xml[] = '</trans-unit>';
			}
		}

		$xml[]    = '</body></file></xliff>';
		$contents = implode( '', $xml );
		$filename = 'sitelang-' . sanitize_file_name( $language ) . '-' . gmdate( 'Y-m-d' ) . '.xlf';

		nocache_headers();
		header( 'Content-Type: application/xliff+xml; charset=' . get_option( 'blog_charset' ) );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . strlen( $contents ) );
		echo $contents; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- generated XML is escaped/CDATA-wrapped.
		exit;
	}

	/**
	 * Import translated fields into existing mappings.
	 *
	 * @param string $xml XLIFF document.
	 * @return int|\WP_Error Number of updated posts.
	 */
	public function import( $xml ) {
		$parsed = $this->parse_updates( $xml );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}
		$updates = $parsed['updates'];
		$count = 0;
		foreach ( $updates as $translation_id => $fields ) {
			$current = get_post( $translation_id );
			if ( ! $current ) {
				continue;
			}
			$post_update = array( 'ID' => absint( $translation_id ) );
			if ( isset( $fields['post_title'] ) ) {
				$post_update['post_title'] = wp_strip_all_tags( $fields['post_title'] );
			}
			if ( isset( $fields['post_content'] ) ) {
				$post_update['post_content'] = wp_kses_post( $fields['post_content'] );
			}
			if ( isset( $fields['post_excerpt'] ) ) {
				$post_update['post_excerpt'] = wp_kses_post( $fields['post_excerpt'] );
			}
			if ( isset( $fields['post_name'] ) ) {
				$post_update['post_name'] = sanitize_title( $fields['post_name'] );
			}
			$has_change = false;
			foreach ( $post_update as $field => $value ) {
				if ( 'ID' !== $field && (string) $current->{$field} !== (string) $value ) {
					$has_change = true;
					break;
				}
			}
			if ( ! $has_change ) {
				continue;
			}
			$result = wp_update_post( wp_slash( $post_update ), true );
			if ( ! is_wp_error( $result ) ) {
				$this->mapping->invalidate_translation( absint( $translation_id ) );
				++$count;
			}
		}
		return $count;
	}

	/** Validate an upload and list existing mapped records that would change. */
	public function preview( $xml ) {
		$parsed = $this->parse_updates( $xml );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}
		$changes = array();
		foreach ( $parsed['updates'] as $translation_id => $fields ) {
			$post = get_post( $translation_id );
			if ( ! $post ) {
				continue;
			}
			$changed = array();
			foreach ( $fields as $field => $value ) {
				$sanitized = 'post_title' === $field ? wp_strip_all_tags( $value ) : ( 'post_name' === $field ? sanitize_title( $value ) : wp_kses_post( $value ) );
				if ( $sanitized !== (string) $post->{$field} ) {
					$changed[] = $field;
				}
			}
			if ( $changed ) {
				$changes[] = array( 'translation_id' => absint( $translation_id ), 'title' => get_the_title( $translation_id ), 'fields' => $changed );
			}
		}
		return array( 'language' => $parsed['language'], 'changes' => $changes, 'count' => count( $changes ) );
	}

	/** @return array<string,mixed>|\WP_Error */
	private function parse_updates( $xml ) {
		$xml = is_string( $xml ) ? trim( $xml ) : '';
		if ( '' === $xml || strlen( $xml ) > 5 * MB_IN_BYTES ) {
			return new \WP_Error( 'sitelang_xliiff_invalid_size', __( 'The XLIFF file is empty or larger than 5 MB.', 'sitelang' ) );
		}
		if ( ! class_exists( '\DOMDocument' ) ) {
			return new \WP_Error( 'sitelang_xliiff_dom_missing', __( 'This server does not have the PHP XML extension required for XLIFF import.', 'sitelang' ) );
		}

		if ( preg_match( '/<!\s*DOCTYPE/i', $xml ) ) {
			return new \WP_Error( 'sitelang_xliiff_doctype', __( 'XLIFF files containing a document type declaration are not supported.', 'sitelang' ) );
		}

		$dom = new \DOMDocument();
		$dom->preserveWhiteSpace = true;
		$dom->resolveExternals = false;
		$dom->substituteEntities = false;
		$previous                = libxml_use_internal_errors( true );
		$loaded                  = $dom->loadXML( $xml, LIBXML_NONET | LIBXML_NOCDATA );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		if ( ! $loaded ) {
			return new \WP_Error( 'sitelang_xliiff_invalid_xml', __( 'The uploaded file is not valid XLIFF/XML.', 'sitelang' ) );
		}

		$file = $dom->getElementsByTagName( 'file' )->item( 0 );
		if ( ! $file ) {
			return new \WP_Error( 'sitelang_xliiff_missing_file', __( 'The XLIFF document does not contain a translation file.', 'sitelang' ) );
		}

		if ( '1.2' !== $dom->documentElement->getAttribute( 'version' ) ) {
			return new \WP_Error( 'sitelang_xliiff_version', __( 'Only XLIFF 1.2 files are supported.', 'sitelang' ) );
		}
		$language = $this->languages->sanitize_code( $file->getAttribute( 'target-language' ) );
		if ( ! $this->languages->is_enabled( $language ) ) {
			return new \WP_Error( 'sitelang_xliiff_language', __( 'The XLIFF target language is not enabled in SiteLang.', 'sitelang' ) );
		}
		if ( $this->languages->sanitize_code( $file->getAttribute( 'source-language' ) ) !== $this->languages->get_default_code() ) {
			return new \WP_Error( 'sitelang_xliiff_source_language', __( 'The XLIFF source language does not match this site.', 'sitelang' ) );
		}

		$updates = array();
		foreach ( $dom->getElementsByTagName( 'trans-unit' ) as $unit ) {
			$id     = $unit->getAttribute( 'id' );
			$field  = sanitize_key( $unit->getAttribute( 'resname' ) );
			$parts  = explode( ':', $id, 2 );
			$has_target = false;
			foreach ( $unit->childNodes as $child ) {
				if ( XML_ELEMENT_NODE === $child->nodeType && 'target' === $child->localName ) {
					$has_target = true;
					break;
				}
			}
			$target = $this->child_text( $unit, 'target' );
			if ( ! $has_target || 2 !== count( $parts ) || ! absint( $parts[0] ) || ! in_array( $field, array( 'post_title', 'post_content', 'post_excerpt', 'post_name' ), true ) ) {
				continue;
			}

			$original_id    = absint( $parts[0] );
			$translation_id = $this->mapping->get_translation_id( $original_id, $language );
			if ( ! $translation_id || ! get_post( $translation_id ) ) {
				continue;
			}
			$mapping = $this->mapping->get_by_translation_id( $translation_id );
			if ( ! $mapping || ! in_array( sanitize_key( $mapping->content_type ), array( 'page', 'post' ), true ) ) {
				continue;
			}

			if ( ! isset( $updates[ $translation_id ] ) ) {
				$updates[ $translation_id ] = array();
			}
			$updates[ $translation_id ][ $field ] = $target;
		}

		return array( 'language' => $language, 'updates' => $updates );
	}

	/**
	 * Get child element text without XPath namespace assumptions.
	 *
	 * @param \DOMElement $parent Parent node.
	 * @param string      $tag Tag name.
	 * @return string
	 */
	private function child_text( \DOMElement $parent, $tag ) {
		foreach ( $parent->childNodes as $child ) {
			if ( XML_ELEMENT_NODE === $child->nodeType && $tag === $child->localName ) {
				return (string) $child->textContent;
			}
		}

		return '';
	}

	/**
	 * Wrap arbitrary content safely in CDATA.
	 *
	 * @param string $value Text.
	 * @return string
	 */
	private function cdata( $value ) {
		return '<![CDATA[' . str_replace( ']]>', ']]]]><![CDATA[>', (string) $value ) . ']]>';
	}
}
