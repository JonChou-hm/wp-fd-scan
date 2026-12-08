<?php
/**
 * Minimal DOCX package builder for WordPress post exports.
 *
 * @package Postora_Export_For_DOCX
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Postora_DOCX_Builder {

	const MAX_IMAGES             = 50;
	const MAX_SINGLE_IMAGE_BYTES = 20971520;
	const MAX_TOTAL_IMAGE_BYTES  = 104857600;

	/** @var array<int,array<string,mixed>> */
	private $images = array();

	/** @var array<string,array<string,mixed>> */
	private $image_registry = array();

	/** @var array<string,string> */
	private $content_types = array();

	/** @var int */
	private $relationship_id = 1;

	/** @var int */
	private $drawing_id = 1;

	/** @var int */
	private $total_image_bytes = 0;

	/** @var array<int,string> */
	private $temporary_images = array();

	/**
	 * Create a DOCX file from a WordPress post.
	 *
	 * @param WP_Post $post        Post to export.
	 * @param string  $output_path Absolute destination path.
	 * @throws Exception When the package cannot be created.
	 */
	public function build_from_post( $post, $output_path ) {
		if ( ! $post instanceof WP_Post ) {
			throw new Exception( 'Invalid post object.' );
		}

		$this->images             = array();
		$this->image_registry     = array();
		$this->content_types      = array();
		$this->relationship_id    = 1;
		$this->drawing_id         = 1;
		$this->total_image_bytes  = 0;
		$this->temporary_images   = array();

		$document_body = $this->build_document_body( $post );
		$zip           = new ZipArchive();
		$result        = $zip->open( $output_path, ZipArchive::CREATE | ZipArchive::OVERWRITE );

		if ( true !== $result ) {
			throw new Exception( 'Unable to open the DOCX package for writing.' );
		}

		try {
			$this->add_string_to_zip( $zip, '[Content_Types].xml', $this->content_types_xml() );
			$this->add_string_to_zip( $zip, '_rels/.rels', $this->package_relationships_xml() );
			$this->add_string_to_zip( $zip, 'docProps/core.xml', $this->core_properties_xml( $post ) );
			$this->add_string_to_zip( $zip, 'docProps/app.xml', $this->app_properties_xml() );
			$this->add_string_to_zip( $zip, 'word/document.xml', $this->document_xml( $document_body ) );
			$this->add_string_to_zip( $zip, 'word/styles.xml', $this->styles_xml() );
			$this->add_string_to_zip( $zip, 'word/_rels/document.xml.rels', $this->document_relationships_xml() );

			foreach ( $this->images as $image ) {
				if ( ! $zip->addFile( $image['path'], 'word/media/' . $image['package_name'] ) ) {
					throw new Exception( 'Unable to add an image to the DOCX package.' );
				}
			}

			if ( ! $zip->close() ) {
				throw new Exception( 'Unable to finish the DOCX package.' );
			}
		} catch ( Throwable $exception ) {
			$zip->close();
			$this->cleanup_temporary_images();
			throw $exception;
		}

		$this->cleanup_temporary_images();
	}

	/**
	 * Build all content inside w:body.
	 *
	 * @param WP_Post $post Post to export.
	 * @return string
	 */
	private function build_document_body( $post ) {
		$xml   = '';
		$title = $post->post_title ? $post->post_title : sprintf( __( 'Post %d', 'postora-export-for-docx' ), $post->ID );

		$xml .= $this->paragraph_xml( array( $this->text_run( $title, array( 'bold' => true, 'size' => 34 ) ) ), 'Title' );

		$status_object = get_post_status_object( $post->post_status );
		$status_label  = $status_object && isset( $status_object->label ) ? $status_object->label : ucfirst( $post->post_status );
		$author_name   = get_the_author_meta( 'display_name', $post->post_author );
		$categories    = wp_get_post_categories( $post->ID, array( 'fields' => 'names' ) );
		$modified      = get_post_modified_time( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), false, $post, true );

		$metadata_settings = apply_filters(
			'postora_docx_metadata_settings',
			array(
				'status'        => true,
				'author'        => true,
				'last_modified' => true,
				'categories'    => true,
			),
			$post
		);

		$metadata = array();
		if ( ! empty( $metadata_settings['status'] ) ) {
			$metadata[] = sprintf( __( 'Status: %s', 'postora-export-for-docx' ), $status_label );
		}
		if ( ! empty( $metadata_settings['author'] ) ) {
			$metadata[] = sprintf( __( 'Author: %s', 'postora-export-for-docx' ), $author_name ? $author_name : __( 'Unknown', 'postora-export-for-docx' ) );
		}
		if ( ! empty( $metadata_settings['last_modified'] ) ) {
			$metadata[] = sprintf( __( 'Last modified: %s', 'postora-export-for-docx' ), $modified ? $modified : '' );
		}
		if ( ! empty( $metadata_settings['categories'] ) && ! empty( $categories ) ) {
			$metadata[] = sprintf( __( 'Categories: %s', 'postora-export-for-docx' ), implode( ', ', $categories ) );
		}

		$metadata = apply_filters( 'postora_docx_metadata_lines', $metadata, $post );
		foreach ( (array) $metadata as $line ) {
			$xml .= $this->paragraph_xml( array( $this->text_run( $line, array( 'italic' => true, 'color' => '666666', 'size' => 18 ) ) ), 'Meta' );
		}

		if ( ! empty( $metadata ) ) {
			$xml .= $this->empty_paragraph_xml();
		}

		$featured_image_id = get_post_thumbnail_id( $post->ID );
		if ( $featured_image_id ) {
			$featured_path = $this->validate_upload_image_path( get_attached_file( $featured_image_id ) );
			if ( $featured_path ) {
				$image_xml = $this->image_paragraph_xml( $featured_path, get_the_title( $featured_image_id ) );
				if ( $image_xml ) {
					$xml .= $image_xml;
				}
			}
		}

		$content = $this->render_post_content( $post );
		$xml    .= $this->html_to_word_xml( $content );

		if ( '' === trim( wp_strip_all_tags( $content ) ) && false === stripos( $content, '<img' ) ) {
			$xml .= $this->paragraph_xml( array( $this->text_run( __( 'This post has no saved content.', 'postora-export-for-docx' ), array( 'italic' => true ) ) ) );
		}

		return $xml;
	}

	/**
	 * Render saved post content without running the complete global the_content pipeline.
	 *
	 * Shortcodes are disabled by default. Developers can enable them with the
	 * postora_docx_process_shortcodes filter when the site's shortcodes are trusted.
	 *
	 * @param WP_Post $post Post to render.
	 * @return string
	 */
	private function render_post_content( $post ) {
		$content = (string) $post->post_content;

		if ( has_blocks( $content ) ) {
			$content = do_blocks( $content );
		} else {
			$content = wpautop( $content );
		}

		if ( apply_filters( 'postora_docx_process_shortcodes', false, $post ) ) {
			$content = do_shortcode( $content );
		}

		return (string) apply_filters( 'postora_docx_rendered_content', $content, $post );
	}

	/**
	 * Convert post HTML into WordprocessingML.
	 *
	 * @param string $html Post HTML.
	 * @return string
	 */
	private function html_to_word_xml( $html ) {
		if ( '' === trim( $html ) ) {
			return '';
		}

		if ( ! class_exists( 'DOMDocument' ) ) {
			return $this->html_to_word_xml_without_dom( $html );
		}

		$previous_libxml_setting = libxml_use_internal_errors( true );
		$dom                     = new DOMDocument( '1.0', 'UTF-8' );
		$loaded                  = $dom->loadHTML(
			'<?xml encoding="utf-8" ?><!DOCTYPE html><html><body>' . $html . '</body></html>',
			LIBXML_HTML_NODEFDTD | LIBXML_NONET
		);
		libxml_clear_errors();
		libxml_use_internal_errors( $previous_libxml_setting );

		if ( ! $loaded ) {
			return $this->html_to_word_xml_without_dom( $html );
		}

		$body = $dom->getElementsByTagName( 'body' )->item( 0 );
		if ( ! $body ) {
			return '';
		}

		$xml = '';
		foreach ( $body->childNodes as $node ) {
			$xml .= $this->block_node_xml( $node );
		}

		return $xml;
	}


	/**
	 * Convert HTML without relying on the optional PHP DOM extension.
	 *
	 * This tokenizer is intentionally conservative. It preserves the common
	 * elements used in WordPress articles while ignoring scripts and unsupported
	 * markup rather than flattening the whole post into one paragraph.
	 *
	 * @param string $html Post HTML.
	 * @return string
	 */
	private function html_to_word_xml_without_dom( $html ) {
		$html = preg_replace( '#<(script|style|noscript|svg)\b[^>]*>.*?</\1>#is', '', $html );
		$html = preg_replace( '/<!--.*?-->/s', '', $html );
		$tokens = preg_split( '/(<[^>]+>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );

		if ( ! is_array( $tokens ) ) {
			$text = trim( wp_strip_all_tags( $html ) );
			return $text ? $this->paragraph_xml( array( $this->text_run( $text ) ) ) : '';
		}

		$xml               = '';
		$current_runs      = array();
		$current_style     = 'Normal';
		$current_left      = 0;
		$base_style        = 'Normal';
		$base_style_stack  = array();
		$list_stack        = array();
		$inline_stack      = array();
		$format            = array();
		$in_pre            = false;
		$in_table          = false;
		$table_rows        = array();
		$current_row       = array();
		$current_cell_runs = array();
		$current_cell_head = false;
		$in_cell           = false;

		$flush_paragraph = function () use ( &$xml, &$current_runs, &$current_style, &$current_left ) {
			if ( ! empty( $current_runs ) ) {
				$meaningful = false;
				foreach ( $current_runs as $run ) {
					if ( isset( $run['type'] ) && 'break' === $run['type'] ) {
						$meaningful = true;
						break;
					}
					if ( ! empty( $run['text'] ) && '' !== trim( $run['text'] ) ) {
						$meaningful = true;
						break;
					}
				}
				if ( $meaningful ) {
					$xml .= $this->paragraph_xml( $current_runs, $current_style, $current_left );
				}
			}
			$current_runs  = array();
			$current_style = 'Normal';
			$current_left  = 0;
		};

		$append_run = function ( $run ) use ( &$current_runs, &$current_cell_runs, &$in_table, &$in_cell ) {
			if ( $in_table && $in_cell ) {
				$current_cell_runs[] = $run;
			} elseif ( ! $in_table ) {
				$current_runs[] = $run;
			}
		};

		foreach ( $tokens as $token ) {
			if ( '<' !== substr( $token, 0, 1 ) ) {
				$text = html_entity_decode( $token, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				if ( ! $in_pre ) {
					$text = preg_replace( '/[\x{00A0}\t\r\n ]+/u', ' ', $text );
				}

				if ( '' === $text || ( '' === trim( $text ) && empty( $current_runs ) && ! $in_cell ) ) {
					continue;
				}

				$text_format = $format;
				if ( $in_pre ) {
					$text_format['font'] = 'Courier New';
					$text_format['size'] = 18;
					$pre_runs = $this->text_with_breaks_runs( $text, $text_format );
					foreach ( $pre_runs as $pre_run ) {
						$append_run( $pre_run );
					}
				} else {
					$append_run( $this->text_run( $text, $text_format ) );
				}
				continue;
			}

			$is_end = (bool) preg_match( '/^<\s*\//', $token );
			if ( ! preg_match( '/^<\s*\/?\s*([a-z0-9]+)/i', $token, $match ) ) {
				continue;
			}

			$tag        = strtolower( $match[1] );
			$attributes = $this->parse_html_tag_attributes( $token );

			if ( $is_end ) {
				if ( in_array( $tag, array( 'strong', 'b', 'em', 'i', 'cite', 'u', 's', 'strike', 'del', 'code', 'kbd', 'samp', 'mark', 'a', 'span' ), true ) ) {
					for ( $i = count( $inline_stack ) - 1; $i >= 0; --$i ) {
						if ( $inline_stack[ $i ]['tag'] !== $tag ) {
							continue;
						}

						$entry = $inline_stack[ $i ];
						if ( 'a' === $tag && ! empty( $entry['href'] ) ) {
							$target_runs = ( $in_table && $in_cell ) ? $current_cell_runs : $current_runs;
							$anchor_text = '';
							for ( $j = $entry['start_index']; $j < count( $target_runs ); ++$j ) {
								if ( isset( $target_runs[ $j ]['text'] ) ) {
									$anchor_text .= $target_runs[ $j ]['text'];
								}
							}
							if ( false === strpos( $anchor_text, $entry['href'] ) ) {
								$append_run( $this->text_run( ' (' . $entry['href'] . ')', array( 'color' => '777777', 'size' => 18 ) ) );
							}
						}

						$format       = $entry['previous_format'];
						$inline_stack = array_slice( $inline_stack, 0, $i );
						break;
					}
					continue;
				}

				switch ( $tag ) {
					case 'p':
					case 'h1':
					case 'h2':
					case 'h3':
					case 'h4':
					case 'h5':
					case 'h6':
					case 'li':
					case 'figcaption':
						if ( ! $in_table ) {
							$flush_paragraph();
							$current_style = $base_style;
						}
						break;

					case 'pre':
						if ( ! $in_table ) {
							$flush_paragraph();
						}
						$in_pre = false;
						$format = array();
						break;

					case 'blockquote':
						if ( ! $in_table ) {
							$flush_paragraph();
						}
						$base_style = ! empty( $base_style_stack ) ? array_pop( $base_style_stack ) : 'Normal';
						break;

					case 'ul':
					case 'ol':
						if ( ! $in_table ) {
							$flush_paragraph();
						}
						array_pop( $list_stack );
						break;

					case 'td':
					case 'th':
						if ( $in_table && $in_cell ) {
							$current_row[] = array(
								'header' => $current_cell_head,
								'runs'   => $current_cell_runs,
							);
							$current_cell_runs = array();
							$current_cell_head = false;
							$in_cell           = false;
						}
						break;

					case 'tr':
						if ( $in_table && ! empty( $current_row ) ) {
							$table_rows[] = $current_row;
							$current_row  = array();
						}
						break;

					case 'table':
						if ( $in_table ) {
							if ( $in_cell ) {
								$current_row[] = array( 'header' => $current_cell_head, 'runs' => $current_cell_runs );
							}
							if ( ! empty( $current_row ) ) {
								$table_rows[] = $current_row;
							}
							$xml .= $this->table_rows_xml( $table_rows );
						}
						$in_table          = false;
						$table_rows        = array();
						$current_row       = array();
						$current_cell_runs = array();
						$in_cell           = false;
						break;
				}
				continue;
			}

			if ( in_array( $tag, array( 'script', 'style', 'noscript', 'svg' ), true ) ) {
				continue;
			}

			if ( in_array( $tag, array( 'strong', 'b', 'em', 'i', 'cite', 'u', 's', 'strike', 'del', 'code', 'kbd', 'samp', 'mark', 'a', 'span' ), true ) ) {
				$target_runs = ( $in_table && $in_cell ) ? $current_cell_runs : $current_runs;
				$entry       = array(
					'tag'             => $tag,
					'previous_format' => $format,
					'href'            => isset( $attributes['href'] ) ? trim( $attributes['href'] ) : '',
					'start_index'     => count( $target_runs ),
				);
				$inline_stack[] = $entry;

				if ( in_array( $tag, array( 'strong', 'b' ), true ) ) {
					$format['bold'] = true;
				}
				if ( in_array( $tag, array( 'em', 'i', 'cite' ), true ) ) {
					$format['italic'] = true;
				}
				if ( 'u' === $tag ) {
					$format['underline'] = true;
				}
				if ( in_array( $tag, array( 's', 'strike', 'del' ), true ) ) {
					$format['strike'] = true;
				}
				if ( in_array( $tag, array( 'code', 'kbd', 'samp' ), true ) ) {
					$format['font']    = 'Courier New';
					$format['shading'] = 'F2F2F2';
				}
				if ( 'mark' === $tag ) {
					$format['highlight'] = 'yellow';
				}
				if ( 'a' === $tag ) {
					$format['color']     = '0563C1';
					$format['underline'] = true;
				}
				if ( 'span' === $tag && ! empty( $attributes['style'] ) ) {
					$style = strtolower( $attributes['style'] );
					if ( false !== strpos( $style, 'font-weight:bold' ) || preg_match( '/font-weight\s*:\s*[6-9]00/', $style ) ) {
						$format['bold'] = true;
					}
					if ( false !== strpos( $style, 'font-style:italic' ) ) {
						$format['italic'] = true;
					}
					if ( false !== strpos( $style, 'text-decoration:underline' ) ) {
						$format['underline'] = true;
					}
				}
				continue;
			}

			switch ( $tag ) {
				case 'br':
					$append_run( array( 'type' => 'break' ) );
					break;

				case 'h1':
				case 'h2':
				case 'h3':
				case 'h4':
				case 'h5':
				case 'h6':
					if ( ! $in_table ) {
						$flush_paragraph();
						$current_style = 'Heading' . min( 6, max( 1, (int) substr( $tag, 1 ) ) );
					}
					break;

				case 'p':
					if ( ! $in_table ) {
						$flush_paragraph();
						$current_style = $base_style;
					}
					break;

				case 'div':
				case 'section':
				case 'article':
				case 'main':
				case 'header':
				case 'footer':
				case 'aside':
				case 'figure':
					if ( ! $in_table && ! empty( $current_runs ) ) {
						$flush_paragraph();
					}
					break;

				case 'figcaption':
					if ( ! $in_table ) {
						$flush_paragraph();
						$current_style = 'Caption';
					}
					break;

				case 'blockquote':
					if ( ! $in_table ) {
						$flush_paragraph();
					}
					$base_style_stack[] = $base_style;
					$base_style         = 'Quote';
					$current_style      = 'Quote';
					break;

				case 'pre':
					if ( ! $in_table ) {
						$flush_paragraph();
						$current_style = 'Code';
					}
					$in_pre = true;
					break;

				case 'ul':
				case 'ol':
					if ( ! $in_table ) {
						$flush_paragraph();
					}
					$list_stack[] = array( 'ordered' => 'ol' === $tag, 'counter' => 1 );
					break;

				case 'li':
					if ( ! $in_table ) {
						$flush_paragraph();
						$current_style = 'ListParagraph';
						$current_left  = max( 360, count( $list_stack ) * 360 );
						$prefix        = '• ';
						if ( ! empty( $list_stack ) ) {
							$last = count( $list_stack ) - 1;
							if ( $list_stack[ $last ]['ordered'] ) {
								$prefix = $list_stack[ $last ]['counter'] . '. ';
								++$list_stack[ $last ]['counter'];
							}
						}
						$current_runs[] = $this->text_run( $prefix );
					}
					break;

				case 'img':
					if ( ! $in_table ) {
						$flush_paragraph();
						$src = isset( $attributes['src'] ) ? trim( $attributes['src'] ) : '';
						$alt = isset( $attributes['alt'] ) ? trim( $attributes['alt'] ) : '';
						if ( $src ) {
							$path = $this->resolve_local_image_path( $src );
							if ( $path ) {
								$xml .= $this->image_paragraph_xml( $path, $alt );
							} elseif ( $alt ) {
								$xml .= $this->paragraph_xml( array( $this->text_run( '[' . $alt . ']', array( 'italic' => true, 'color' => '777777' ) ) ) );
							}
						}
					}
					break;

				case 'hr':
					if ( ! $in_table ) {
						$flush_paragraph();
						$xml .= $this->horizontal_rule_xml();
					}
					break;

				case 'table':
					$flush_paragraph();
					$in_table          = true;
					$table_rows        = array();
					$current_row       = array();
					$current_cell_runs = array();
					$in_cell           = false;
					break;

				case 'tr':
					if ( $in_table ) {
						$current_row = array();
					}
					break;

				case 'td':
				case 'th':
					if ( $in_table ) {
						$current_cell_runs = array();
						$current_cell_head = 'th' === $tag;
						$in_cell           = true;
					}
					break;
			}
		}

		if ( $in_table ) {
			if ( $in_cell ) {
				$current_row[] = array( 'header' => $current_cell_head, 'runs' => $current_cell_runs );
			}
			if ( ! empty( $current_row ) ) {
				$table_rows[] = $current_row;
			}
			$xml .= $this->table_rows_xml( $table_rows );
		} else {
			$flush_paragraph();
		}

		return $xml;
	}

	/**
	 * Parse attributes from a single HTML tag token.
	 *
	 * @param string $tag_html Raw tag.
	 * @return array<string,string>
	 */
	private function parse_html_tag_attributes( $tag_html ) {
		$attributes = array();
		$pattern    = '/([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/';

		if ( preg_match_all( $pattern, $tag_html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$name  = strtolower( $match[1] );
				$value = '';
				if ( isset( $match[2] ) && '' !== $match[2] ) {
					$value = $match[2];
				} elseif ( isset( $match[3] ) && '' !== $match[3] ) {
					$value = $match[3];
				} elseif ( isset( $match[4] ) ) {
					$value = $match[4];
				}
				$attributes[ $name ] = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
		}

		return $attributes;
	}

	/**
	 * Convert a block-level DOM node.
	 *
	 * @param DOMNode $node DOM node.
	 * @return string
	 */
	private function block_node_xml( $node ) {
		if ( XML_TEXT_NODE === $node->nodeType ) {
			$text = $this->normalise_text( $node->nodeValue );
			return '' !== $text ? $this->paragraph_xml( array( $this->text_run( $text ) ) ) : '';
		}

		if ( XML_ELEMENT_NODE !== $node->nodeType ) {
			return '';
		}

		$tag = strtolower( $node->nodeName );

		switch ( $tag ) {
			case 'h1':
			case 'h2':
			case 'h3':
			case 'h4':
			case 'h5':
			case 'h6':
				$level = (int) substr( $tag, 1 );
				return $this->paragraph_xml( $this->inline_runs( $node ), 'Heading' . min( 6, max( 1, $level ) ) );

			case 'p':
				return $this->paragraph_with_inline_images_xml( $node );

			case 'ul':
				return $this->list_xml( $node, false );

			case 'ol':
				return $this->list_xml( $node, true );

			case 'blockquote':
				return $this->blockquote_xml( $node );

			case 'pre':
				$text = rtrim( $node->textContent );
				return '' !== $text ? $this->paragraph_xml( $this->text_with_breaks_runs( $text, array( 'font' => 'Courier New', 'size' => 18 ) ), 'Code' ) : '';

			case 'table':
				return $this->table_xml( $node );

			case 'img':
				return $this->image_node_xml( $node );

			case 'hr':
				return $this->horizontal_rule_xml();

			case 'figure':
			case 'figcaption':
			case 'div':
			case 'section':
			case 'article':
			case 'main':
			case 'header':
			case 'footer':
			case 'aside':
			case 'details':
			case 'summary':
				return $this->container_node_xml( $node );

			case 'script':
			case 'style':
			case 'noscript':
			case 'svg':
				return '';

			default:
				$runs = $this->inline_runs( $node );
				return ! empty( $runs ) ? $this->paragraph_xml( $runs ) : $this->container_node_xml( $node );
		}
	}

	/**
	 * Convert a generic container and preserve nested blocks.
	 *
	 * @param DOMNode $node Container node.
	 * @return string
	 */
	private function container_node_xml( $node ) {
		$xml             = '';
		$has_block_child = false;
		$block_tags      = array( 'p', 'div', 'section', 'article', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'blockquote', 'pre', 'table', 'figure', 'img', 'hr' );

		foreach ( $node->childNodes as $child ) {
			if ( XML_ELEMENT_NODE === $child->nodeType && in_array( strtolower( $child->nodeName ), $block_tags, true ) ) {
				$has_block_child = true;
				break;
			}
		}

		if ( ! $has_block_child ) {
			$runs = $this->inline_runs( $node );
			return ! empty( $runs ) ? $this->paragraph_xml( $runs ) : '';
		}

		foreach ( $node->childNodes as $child ) {
			$xml .= $this->block_node_xml( $child );
		}

		return $xml;
	}

	/**
	 * Convert a paragraph and split out inline images into their own paragraphs.
	 *
	 * @param DOMNode $node Paragraph node.
	 * @return string
	 */
	private function paragraph_with_inline_images_xml( $node ) {
		$xml          = '';
		$current_runs = array();

		foreach ( $node->childNodes as $child ) {
			if ( XML_ELEMENT_NODE === $child->nodeType && 'img' === strtolower( $child->nodeName ) ) {
				if ( ! empty( $current_runs ) ) {
					$xml         .= $this->paragraph_xml( $current_runs );
					$current_runs = array();
				}
				$xml .= $this->image_node_xml( $child );
			} else {
				$current_runs = array_merge( $current_runs, $this->inline_runs( $child ) );
			}
		}

		if ( ! empty( $current_runs ) ) {
			$xml .= $this->paragraph_xml( $current_runs );
		}

		return $xml;
	}

	/**
	 * Convert a list.
	 *
	 * @param DOMNode $node    List node.
	 * @param bool    $ordered Whether the list is numbered.
	 * @param int     $depth   Zero-based nesting depth.
	 * @return string
	 */
	private function list_xml( $node, $ordered, $depth = 0 ) {
		$xml   = '';
		$index = 1;
		$left  = ( $depth + 1 ) * 360;

		foreach ( $node->childNodes as $child ) {
			if ( XML_ELEMENT_NODE !== $child->nodeType || 'li' !== strtolower( $child->nodeName ) ) {
				continue;
			}

			$prefix = $ordered ? $index . '. ' : '• ';
			$runs   = array( $this->text_run( $prefix, array( 'bold' => $ordered ) ) );

			foreach ( $child->childNodes as $li_child ) {
				if ( XML_ELEMENT_NODE === $li_child->nodeType && in_array( strtolower( $li_child->nodeName ), array( 'ul', 'ol' ), true ) ) {
					continue;
				}
				$runs = array_merge( $runs, $this->inline_runs( $li_child ) );
			}

			$xml .= $this->paragraph_xml( $runs, 'ListParagraph', $left );

			foreach ( $child->childNodes as $li_child ) {
				if ( XML_ELEMENT_NODE === $li_child->nodeType && 'ul' === strtolower( $li_child->nodeName ) ) {
					$xml .= $this->list_xml( $li_child, false, $depth + 1 );
				} elseif ( XML_ELEMENT_NODE === $li_child->nodeType && 'ol' === strtolower( $li_child->nodeName ) ) {
					$xml .= $this->list_xml( $li_child, true, $depth + 1 );
				}
			}

			++$index;
		}

		return $xml;
	}

	/**
	 * Convert a blockquote.
	 *
	 * @param DOMNode $node Blockquote node.
	 * @return string
	 */
	private function blockquote_xml( $node ) {
		$xml = '';

		foreach ( $node->childNodes as $child ) {
			if ( XML_ELEMENT_NODE === $child->nodeType && 'p' === strtolower( $child->nodeName ) ) {
				$xml .= $this->paragraph_xml( $this->inline_runs( $child ), 'Quote' );
			}
		}

		if ( '' === $xml ) {
			$xml = $this->paragraph_xml( $this->inline_runs( $node ), 'Quote' );
		}

		return $xml;
	}

	/**
	 * Convert an HTML table into a basic Word table.
	 *
	 * @param DOMNode $table Table node.
	 * @return string
	 */
	private function table_xml( $table ) {
		$rows = array();

		foreach ( $table->getElementsByTagName( 'tr' ) as $tr ) {
			$cells = array();
			foreach ( $tr->childNodes as $cell ) {
				if ( XML_ELEMENT_NODE === $cell->nodeType && in_array( strtolower( $cell->nodeName ), array( 'td', 'th' ), true ) ) {
					$cells[] = array(
						'header' => 'th' === strtolower( $cell->nodeName ),
						'runs'   => $this->inline_runs( $cell ),
					);
				}
			}
			if ( ! empty( $cells ) ) {
				$rows[] = $cells;
			}
		}

		return $this->table_rows_xml( $rows );
	}

	/**
	 * Convert normalised table rows into WordprocessingML.
	 *
	 * @param array<int,array<int,array<string,mixed>>> $rows Table rows.
	 * @return string
	 */
	private function table_rows_xml( $rows ) {
		if ( empty( $rows ) ) {
			return '';
		}

		$xml = '<w:tbl>';
		$xml .= '<w:tblPr><w:tblW w:w="0" w:type="auto"/><w:tblBorders>';
		$xml .= '<w:top w:val="single" w:sz="4" w:space="0" w:color="B7B7B7"/>';
		$xml .= '<w:left w:val="single" w:sz="4" w:space="0" w:color="B7B7B7"/>';
		$xml .= '<w:bottom w:val="single" w:sz="4" w:space="0" w:color="B7B7B7"/>';
		$xml .= '<w:right w:val="single" w:sz="4" w:space="0" w:color="B7B7B7"/>';
		$xml .= '<w:insideH w:val="single" w:sz="4" w:space="0" w:color="D9D9D9"/>';
		$xml .= '<w:insideV w:val="single" w:sz="4" w:space="0" w:color="D9D9D9"/>';
		$xml .= '</w:tblBorders></w:tblPr>';

		foreach ( $rows as $row ) {
			$column_count = max( 1, count( $row ) );
			$cell_width   = (int) floor( 9360 / $column_count );
			$xml         .= '<w:tr>';
			foreach ( $row as $cell ) {
				$runs = $cell['runs'];
				if ( $cell['header'] ) {
					foreach ( $runs as &$run ) {
						if ( isset( $run['type'] ) && 'text' === $run['type'] ) {
							$run['bold'] = true;
						}
					}
					unset( $run );
				}

				$xml .= '<w:tc><w:tcPr><w:tcW w:w="' . $cell_width . '" w:type="dxa"/></w:tcPr>';
				$xml .= $this->paragraph_xml( $runs );
				$xml .= '</w:tc>';
			}
			$xml .= '</w:tr>';
		}

		$xml .= '</w:tbl>';
		$xml .= $this->empty_paragraph_xml();

		return $xml;
	}

	/**
	 * Generate inline runs recursively.
	 *
	 * @param DOMNode $node    Current node.
	 * @param array   $format  Inherited formatting.
	 * @return array<int,array<string,mixed>>
	 */
	private function inline_runs( $node, $format = array() ) {
		$runs = array();

		if ( XML_TEXT_NODE === $node->nodeType ) {
			$text = $this->normalise_text( $node->nodeValue );
			if ( '' !== $text ) {
				$runs[] = $this->text_run( $text, $format );
			}
			return $runs;
		}

		if ( XML_ELEMENT_NODE !== $node->nodeType ) {
			return $runs;
		}

		$tag = strtolower( $node->nodeName );

		if ( in_array( $tag, array( 'script', 'style', 'noscript', 'svg' ), true ) ) {
			return $runs;
		}

		if ( in_array( $tag, array( 'strong', 'b' ), true ) ) {
			$format['bold'] = true;
		}
		if ( in_array( $tag, array( 'em', 'i', 'cite' ), true ) ) {
			$format['italic'] = true;
		}
		if ( 'u' === $tag ) {
			$format['underline'] = true;
		}
		if ( in_array( $tag, array( 's', 'strike', 'del' ), true ) ) {
			$format['strike'] = true;
		}
		if ( in_array( $tag, array( 'code', 'kbd', 'samp' ), true ) ) {
			$format['font']    = 'Courier New';
			$format['shading'] = 'F2F2F2';
		}
		if ( 'mark' === $tag ) {
			$format['highlight'] = 'yellow';
		}
		if ( 'a' === $tag ) {
			$format['color']     = '0563C1';
			$format['underline'] = true;
		}

		if ( 'br' === $tag ) {
			return array( array( 'type' => 'break' ) );
		}

		if ( 'img' === $tag ) {
			$alt = $node instanceof DOMElement ? trim( $node->getAttribute( 'alt' ) ) : '';
			if ( $alt ) {
				$runs[] = $this->text_run( '[' . $alt . ']', array_merge( $format, array( 'italic' => true, 'color' => '777777' ) ) );
			}
			return $runs;
		}

		foreach ( $node->childNodes as $child ) {
			$runs = array_merge( $runs, $this->inline_runs( $child, $format ) );
		}

		if ( 'a' === $tag && $node instanceof DOMElement ) {
			$href = trim( $node->getAttribute( 'href' ) );
			$text = trim( $node->textContent );
			if ( $href && 0 !== strpos( $href, '#' ) && false === strpos( $text, $href ) ) {
				$runs[] = $this->text_run( ' (' . $href . ')', array( 'color' => '777777', 'size' => 18 ) );
			}
		}

		return $runs;
	}

	/**
	 * Convert an image DOM node.
	 *
	 * @param DOMNode $node Image node.
	 * @return string
	 */
	private function image_node_xml( $node ) {
		if ( ! $node instanceof DOMElement ) {
			return '';
		}

		$src = trim( $node->getAttribute( 'src' ) );
		$alt = trim( $node->getAttribute( 'alt' ) );

		if ( ! $src ) {
			return '';
		}

		$path = $this->resolve_local_image_path( $src );
		if ( ! $path ) {
			return $alt ? $this->paragraph_xml( array( $this->text_run( '[' . $alt . ']', array( 'italic' => true, 'color' => '777777' ) ) ) ) : '';
		}

		return $this->image_paragraph_xml( $path, $alt );
	}

	/**
	 * Resolve an image URL to a safe local file path.
	 *
	 * @param string $src Image URL.
	 * @return string|false
	 */
	private function resolve_local_image_path( $src ) {
		$uploads = wp_get_upload_dir();
		if ( empty( $uploads['baseurl'] ) || empty( $uploads['basedir'] ) ) {
			return false;
		}

		$candidate     = false;
		$attachment_id = attachment_url_to_postid( $src );

		if ( $attachment_id ) {
			$candidate = get_attached_file( $attachment_id );
		} else {
			$baseurl   = rtrim( (string) $uploads['baseurl'], '/' );
			$clean_src = strtok( html_entity_decode( $src, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), '?' );

			if ( ! is_string( $clean_src ) || 0 !== strpos( $clean_src, $baseurl . '/' ) ) {
				return false;
			}

			$relative  = rawurldecode( ltrim( substr( $clean_src, strlen( $baseurl ) ), '/' ) );
			$candidate = trailingslashit( $uploads['basedir'] ) . $relative;
		}

		return $this->validate_upload_image_path( $candidate );
	}

	/**
	 * Validate that an image resolves to a readable file inside uploads.
	 *
	 * @param mixed $candidate Candidate file path.
	 * @return string|false
	 */
	private function validate_upload_image_path( $candidate ) {
		if ( ! is_string( $candidate ) || '' === $candidate ) {
			return false;
		}

		$uploads = wp_get_upload_dir();
		if ( empty( $uploads['basedir'] ) ) {
			return false;
		}

		$real_basedir = realpath( $uploads['basedir'] );
		$real_path    = realpath( $candidate );

		if ( false === $real_basedir || false === $real_path || ! is_file( $real_path ) || ! is_readable( $real_path ) ) {
			return false;
		}

		$real_basedir = wp_normalize_path( trailingslashit( $real_basedir ) );
		$real_path    = wp_normalize_path( $real_path );

		if ( 0 !== strpos( $real_path, $real_basedir ) ) {
			return false;
		}

		return $real_path;
	}

	/**
	 * Register an image and return its drawing paragraph.
	 *
	 * @param string $path Image path.
	 * @param string $alt  Alternate text.
	 * @return string
	 */
	private function image_paragraph_xml( $path, $alt = '' ) {
		$image = $this->register_image( $path );
		if ( ! $image ) {
			return '';
		}

		$cx = $image['cx'];
		$cy = $image['cy'];
		$id = $this->drawing_id++;

		$drawing  = '<w:p><w:pPr><w:jc w:val="center"/><w:spacing w:after="160"/></w:pPr><w:r><w:drawing>';
		$drawing .= '<wp:inline distT="0" distB="0" distL="0" distR="0">';
		$drawing .= '<wp:extent cx="' . (int) $cx . '" cy="' . (int) $cy . '"/>';
		$drawing .= '<wp:effectExtent l="0" t="0" r="0" b="0"/>';
		$drawing .= '<wp:docPr id="' . (int) $id . '" name="Picture ' . (int) $id . '" descr="' . $this->xml_attr( $alt ) . '"/>';
		$drawing .= '<wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr>';
		$drawing .= '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">';
		$drawing .= '<pic:pic><pic:nvPicPr><pic:cNvPr id="0" name="' . $this->xml_attr( $image['package_name'] ) . '"/><pic:cNvPicPr/></pic:nvPicPr>';
		$drawing .= '<pic:blipFill><a:blip r:embed="' . $this->xml_attr( $image['rel_id'] ) . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>';
		$drawing .= '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . (int) $cx . '" cy="' . (int) $cy . '"/></a:xfrm>';
		$drawing .= '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic>';
		$drawing .= '</a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';

		if ( $alt ) {
			$drawing .= $this->paragraph_xml( array( $this->text_run( $alt, array( 'italic' => true, 'color' => '777777', 'size' => 18 ) ) ), 'Caption' );
		}

		return $drawing;
	}

	/**
	 * Add an image to the package manifest.
	 *
	 * @param string $path Image file path.
	 * @return array<string,mixed>|false
	 */
	private function register_image( $path ) {
		$path = $this->validate_upload_image_path( $path );
		if ( ! $path ) {
			return false;
		}

		$registry_key = wp_normalize_path( $path );
		if ( isset( $this->image_registry[ $registry_key ] ) ) {
			return $this->image_registry[ $registry_key ];
		}

		if ( count( $this->images ) >= self::MAX_IMAGES ) {
			return false;
		}

		$file_size = filesize( $path );
		if ( false === $file_size || $file_size > self::MAX_SINGLE_IMAGE_BYTES ) {
			return false;
		}

		if ( $this->total_image_bytes + $file_size > self::MAX_TOTAL_IMAGE_BYTES ) {
			return false;
		}

		$info = wp_getimagesize( $path );
		if ( ! is_array( $info ) || empty( $info[0] ) || empty( $info[1] ) ) {
			return false;
		}

		$mime = isset( $info['mime'] ) ? strtolower( $info['mime'] ) : '';
		$map  = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/gif'  => 'gif',
			'image/bmp'  => 'bmp',
			'image/tiff' => 'tif',
			'image/webp' => 'webp',
		);

		if ( ! isset( $map[ $mime ] ) ) {
			return false;
		}

		$package_path = $this->maybe_strip_image_metadata( $path, $mime );
		if ( ! $package_path ) {
			return false;
		}

		$extension = $map[ $mime ];
		$index     = count( $this->images ) + 1;
		$rel_id    = 'rId' . $this->relationship_id++;

		$max_width_emu = 5943600; // 6.5 inches.
		$width_emu     = (int) round( $info[0] * 9525 );
		$height_emu    = (int) round( $info[1] * 9525 );

		if ( $width_emu > $max_width_emu ) {
			$ratio      = $max_width_emu / $width_emu;
			$width_emu  = $max_width_emu;
			$height_emu = (int) round( $height_emu * $ratio );
		}

		$image = array(
			'path'         => $package_path,
			'package_name' => 'image' . $index . '.' . $extension,
			'extension'    => $extension,
			'mime'         => $mime,
			'rel_id'       => $rel_id,
			'cx'           => $width_emu,
			'cy'           => $height_emu,
		);

		$this->images[]                       = $image;
		$this->image_registry[ $registry_key ] = $image;
		$this->content_types[ $extension ]    = $mime;
		$this->total_image_bytes             += $file_size;

		return $image;
	}

	/**
	 * Optionally create a JPEG copy without EXIF, IPTC, or comment segments.
	 *
	 * Metadata stripping is disabled by default because removing EXIF orientation
	 * can alter how some photographs display. It can be enabled for controlled
	 * sharing workflows with the postora_docx_strip_image_metadata filter.
	 *
	 * @param string $path Image path.
	 * @param string $mime Image MIME type.
	 * @return string|false
	 */
	private function maybe_strip_image_metadata( $path, $mime ) {
		if ( 'image/jpeg' !== $mime || ! apply_filters( 'postora_docx_strip_image_metadata', false, $path ) ) {
			return $path;
		}

		$data = file_get_contents( $path );
		if ( false === $data || strlen( $data ) < 4 || "\xFF\xD8" !== substr( $data, 0, 2 ) ) {
			return false;
		}

		$length = strlen( $data );
		$offset = 2;
		$output = "\xFF\xD8";

		while ( $offset < $length ) {
			if ( 0xFF !== ord( $data[ $offset ] ) ) {
				return false;
			}

			$marker_start = $offset;
			while ( $offset < $length && 0xFF === ord( $data[ $offset ] ) ) {
				++$offset;
			}

			if ( $offset >= $length ) {
				return false;
			}

			$marker = ord( $data[ $offset ] );
			++$offset;

			if ( 0xDA === $marker || 0xD9 === $marker ) {
				$output .= substr( $data, $marker_start );
				break;
			}

			if ( in_array( $marker, array( 0x01, 0xD0, 0xD1, 0xD2, 0xD3, 0xD4, 0xD5, 0xD6, 0xD7 ), true ) ) {
				$output .= substr( $data, $marker_start, $offset - $marker_start );
				continue;
			}

			if ( $offset + 2 > $length ) {
				return false;
			}

			$segment_length_data = unpack( 'nlength', substr( $data, $offset, 2 ) );
			$segment_length      = isset( $segment_length_data['length'] ) ? (int) $segment_length_data['length'] : 0;
			if ( $segment_length < 2 || $offset + $segment_length > $length ) {
				return false;
			}

			$segment_end = $offset + $segment_length;
			if ( ! in_array( $marker, array( 0xE1, 0xED, 0xFE ), true ) ) {
				$output .= substr( $data, $marker_start, $segment_end - $marker_start );
			}
			$offset = $segment_end;
		}

		$temp_path = wp_tempnam( 'dtd-image.jpg' );
		if ( ! $temp_path || false === file_put_contents( $temp_path, $output, LOCK_EX ) ) {
			return false;
		}

		$this->temporary_images[] = $temp_path;
		return $temp_path;
	}

	/**
	 * Generate a paragraph.
	 *
	 * @param array<int,array<string,mixed>> $runs  Runs.
	 * @param string                         $style Paragraph style ID.
	 * @param int                            $left  Left indentation in twips.
	 * @return string
	 */
	private function paragraph_xml( $runs, $style = 'Normal', $left = 0 ) {
		$runs = array_values( array_filter( $runs ) );
		if ( empty( $runs ) ) {
			return '';
		}

		$xml  = '<w:p><w:pPr><w:pStyle w:val="' . $this->xml_attr( $style ) . '"/>';
		$xml .= '<w:spacing w:after="140" w:line="276" w:lineRule="auto"/>';
		if ( $left > 0 ) {
			$xml .= '<w:ind w:left="' . (int) $left . '" w:hanging="0"/>';
		}
		$xml .= '</w:pPr>';

		foreach ( $runs as $run ) {
			if ( isset( $run['type'] ) && 'break' === $run['type'] ) {
				$xml .= '<w:r><w:br/></w:r>';
			} else {
				$xml .= $this->run_xml( $run );
			}
		}

		$xml .= '</w:p>';
		return $xml;
	}

	/**
	 * Generate a Word run.
	 *
	 * @param array<string,mixed> $run Run data.
	 * @return string
	 */
	private function run_xml( $run ) {
		$text = isset( $run['text'] ) ? (string) $run['text'] : '';
		if ( '' === $text ) {
			return '';
		}

		$properties = '';
		if ( ! empty( $run['bold'] ) ) {
			$properties .= '<w:b/>';
		}
		if ( ! empty( $run['italic'] ) ) {
			$properties .= '<w:i/>';
		}
		if ( ! empty( $run['underline'] ) ) {
			$properties .= '<w:u w:val="single"/>';
		}
		if ( ! empty( $run['strike'] ) ) {
			$properties .= '<w:strike/>';
		}
		if ( ! empty( $run['color'] ) ) {
			$properties .= '<w:color w:val="' . $this->xml_attr( preg_replace( '/[^A-Fa-f0-9]/', '', $run['color'] ) ) . '"/>';
		}
		if ( ! empty( $run['size'] ) ) {
			$size        = max( 12, min( 96, (int) $run['size'] ) );
			$properties .= '<w:sz w:val="' . $size . '"/><w:szCs w:val="' . $size . '"/>';
		}
		if ( ! empty( $run['font'] ) ) {
			$font        = $this->xml_attr( $run['font'] );
			$properties .= '<w:rFonts w:ascii="' . $font . '" w:hAnsi="' . $font . '" w:cs="' . $font . '"/>';
		}
		if ( ! empty( $run['shading'] ) ) {
			$properties .= '<w:shd w:val="clear" w:color="auto" w:fill="' . $this->xml_attr( $run['shading'] ) . '"/>';
		}
		if ( ! empty( $run['highlight'] ) ) {
			$properties .= '<w:highlight w:val="' . $this->xml_attr( $run['highlight'] ) . '"/>';
		}

		$space = preg_match( '/^\s|\s$/u', $text ) ? ' xml:space="preserve"' : '';

		return '<w:r>' . ( $properties ? '<w:rPr>' . $properties . '</w:rPr>' : '' ) . '<w:t' . $space . '>' . $this->xml_text( $text ) . '</w:t></w:r>';
	}


	/**
	 * Convert newline-delimited text into Word runs with explicit line breaks.
	 *
	 * @param string $text   Text containing optional newlines.
	 * @param array  $format Run formatting.
	 * @return array<int,array<string,mixed>>
	 */
	private function text_with_breaks_runs( $text, $format = array() ) {
		$parts = preg_split( '/\r\n|\r|\n/', (string) $text );
		$runs  = array();

		if ( ! is_array( $parts ) ) {
			return array( $this->text_run( (string) $text, $format ) );
		}

		foreach ( $parts as $index => $part ) {
			if ( $index > 0 ) {
				$runs[] = array( 'type' => 'break' );
			}
			if ( '' !== $part ) {
				$runs[] = $this->text_run( $part, $format );
			}
		}

		return $runs;
	}

	/**
	 * Create a text run data structure.
	 *
	 * @param string $text   Run text.
	 * @param array  $format Formatting.
	 * @return array<string,mixed>
	 */
	private function text_run( $text, $format = array() ) {
		return array_merge( array( 'type' => 'text', 'text' => $text ), $format );
	}

	/**
	 * Empty paragraph.
	 *
	 * @return string
	 */
	private function empty_paragraph_xml() {
		return '<w:p><w:pPr><w:spacing w:after="80"/></w:pPr></w:p>';
	}

	/**
	 * Horizontal rule paragraph.
	 *
	 * @return string
	 */
	private function horizontal_rule_xml() {
		return '<w:p><w:pPr><w:pBdr><w:bottom w:val="single" w:sz="6" w:space="1" w:color="B7B7B7"/></w:pBdr><w:spacing w:after="160"/></w:pPr></w:p>';
	}

	/**
	 * Add an XML part to the DOCX archive and verify the operation.
	 *
	 * @param ZipArchive $zip     Open archive.
	 * @param string     $name    Package path.
	 * @param string     $content XML content.
	 * @throws Exception When the part cannot be added.
	 */
	private function add_string_to_zip( $zip, $name, $content ) {
		if ( ! $zip->addFromString( $name, $content ) ) {
			throw new Exception( 'Unable to add a required file to the DOCX package.' );
		}
	}

	/**
	 * Package document XML.
	 *
	 * @param string $body Body XML.
	 * @return string
	 */
	private function document_xml( $body ) {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" '
			. 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" '
			. 'xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" '
			. 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
			. 'xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">'
			. '<w:body>' . $body
			. '<w:sectPr><w:pgSz w:w="12240" w:h="15840"/><w:pgMar w:top="1080" w:right="1080" w:bottom="1080" w:left="1080" w:header="720" w:footer="720" w:gutter="0"/></w:sectPr>'
			. '</w:body></w:document>';
	}

	/**
	 * Styles used by the generated DOCX.
	 *
	 * @return string
	 */
	private function styles_xml() {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
			. '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Aptos" w:hAnsi="Aptos" w:cs="Aptos"/><w:sz w:val="22"/><w:szCs w:val="22"/><w:lang w:val="en-US"/></w:rPr></w:rPrDefault>'
			. '<w:pPrDefault><w:pPr><w:spacing w:after="140" w:line="276" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
			. $this->style_definition( 'Normal', 'Normal', 22, false, 0, 140 )
			. $this->style_definition( 'Title', 'Title', 34, true, 0, 240 )
			. $this->style_definition( 'Heading1', 'Heading 1', 30, true, 0, 180, '2F5597' )
			. $this->style_definition( 'Heading2', 'Heading 2', 27, true, 0, 160, '2F5597' )
			. $this->style_definition( 'Heading3', 'Heading 3', 25, true, 0, 140, '404040' )
			. $this->style_definition( 'Heading4', 'Heading 4', 23, true, 0, 120, '404040' )
			. $this->style_definition( 'Heading5', 'Heading 5', 22, true, 0, 100, '555555' )
			. $this->style_definition( 'Heading6', 'Heading 6', 22, true, 0, 100, '666666' )
			. $this->style_definition( 'Meta', 'Metadata', 18, false, 0, 40, '666666', true )
			. $this->style_definition( 'ListParagraph', 'List Paragraph', 22, false, 360, 80 )
			. $this->style_definition( 'Quote', 'Quote', 22, false, 420, 140, '555555', true )
			. $this->style_definition( 'Code', 'Code', 18, false, 240, 120, '333333', false, 'Courier New', 'F2F2F2' )
			. $this->style_definition( 'Caption', 'Caption', 18, false, 0, 140, '777777', true )
			. '</w:styles>';
	}

	/**
	 * Build a paragraph style definition.
	 *
	 * @param string $id       Style ID.
	 * @param string $name     Style name.
	 * @param int    $size     Font size in half-points.
	 * @param bool   $bold     Bold.
	 * @param int    $left     Left indent.
	 * @param int    $after    Paragraph spacing after.
	 * @param string $color    Font colour.
	 * @param bool   $italic   Italic.
	 * @param string $font     Font name.
	 * @param string $shading  Paragraph shading.
	 * @return string
	 */
	private function style_definition( $id, $name, $size, $bold, $left, $after, $color = '000000', $italic = false, $font = 'Aptos', $shading = '' ) {
		$xml  = '<w:style w:type="paragraph" w:styleId="' . $this->xml_attr( $id ) . '">';
		$xml .= '<w:name w:val="' . $this->xml_attr( $name ) . '"/>';
		if ( 'Normal' !== $id ) {
			$xml .= '<w:basedOn w:val="Normal"/>';
		}
		$xml .= '<w:qFormat/>';
		$xml .= '<w:pPr><w:spacing w:after="' . (int) $after . '"/>';
		if ( $left > 0 ) {
			$xml .= '<w:ind w:left="' . (int) $left . '"/>';
		}
		if ( $shading ) {
			$xml .= '<w:shd w:val="clear" w:color="auto" w:fill="' . $this->xml_attr( $shading ) . '"/>';
		}
		$xml .= '</w:pPr><w:rPr><w:rFonts w:ascii="' . $this->xml_attr( $font ) . '" w:hAnsi="' . $this->xml_attr( $font ) . '"/>';
		if ( $bold ) {
			$xml .= '<w:b/>';
		}
		if ( $italic ) {
			$xml .= '<w:i/>';
		}
		$xml .= '<w:color w:val="' . $this->xml_attr( $color ) . '"/><w:sz w:val="' . (int) $size . '"/><w:szCs w:val="' . (int) $size . '"/></w:rPr></w:style>';
		return $xml;
	}

	/**
	 * Package relationships.
	 *
	 * @return string
	 */
	private function package_relationships_xml() {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
			. '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
			. '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
			. '</Relationships>';
	}

	/**
	 * Relationships used by document.xml.
	 *
	 * @return string
	 */
	private function document_relationships_xml() {
		$xml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
		$xml .= '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
		$xml .= '<Relationship Id="rIdStyles" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

		foreach ( $this->images as $image ) {
			$xml .= '<Relationship Id="' . $this->xml_attr( $image['rel_id'] ) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/' . $this->xml_attr( $image['package_name'] ) . '"/>';
		}

		$xml .= '</Relationships>';
		return $xml;
	}

	/**
	 * Content types manifest.
	 *
	 * @return string
	 */
	private function content_types_xml() {
		$xml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
		$xml .= '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">';
		$xml .= '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>';
		$xml .= '<Default Extension="xml" ContentType="application/xml"/>';

		foreach ( $this->content_types as $extension => $mime ) {
			$xml .= '<Default Extension="' . $this->xml_attr( $extension ) . '" ContentType="' . $this->xml_attr( $mime ) . '"/>';
		}

		$xml .= '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>';
		$xml .= '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>';
		$xml .= '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>';
		$xml .= '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>';
		$xml .= '</Types>';
		return $xml;
	}

	/**
	 * Core document properties.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private function core_properties_xml( $post ) {
		$author       = get_the_author_meta( 'display_name', $post->post_author );
		$zero_date    = '0000-00-00 00:00:00';
		$created_gmt  = $post->post_date_gmt && $zero_date !== $post->post_date_gmt ? $post->post_date_gmt : current_time( 'mysql', true );
		$modified_gmt = $post->post_modified_gmt && $zero_date !== $post->post_modified_gmt ? $post->post_modified_gmt : current_time( 'mysql', true );
		$created      = mysql2date( 'Y-m-d\TH:i:s\Z', $created_gmt, false );
		$updated      = mysql2date( 'Y-m-d\TH:i:s\Z', $modified_gmt, false );

		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
			. 'xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" '
			. 'xmlns:dcmitype="http://purl.org/dc/dcmitype/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
			. '<dc:title>' . $this->xml_text( $post->post_title ) . '</dc:title>'
			. '<dc:creator>' . $this->xml_text( $author ) . '</dc:creator>'
			. '<cp:lastModifiedBy>' . $this->xml_text( $author ) . '</cp:lastModifiedBy>'
			. '<dcterms:created xsi:type="dcterms:W3CDTF">' . $this->xml_text( $created ) . '</dcterms:created>'
			. '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $this->xml_text( $updated ) . '</dcterms:modified>'
			. '</cp:coreProperties>';
	}

	/**
	 * Extended document properties.
	 *
	 * @return string
	 */
	private function app_properties_xml() {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" '
			. 'xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
			. '<Application>WordPress Postora Export for DOCX</Application><DocSecurity>0</DocSecurity><ScaleCrop>false</ScaleCrop>'
			. '<Company></Company><LinksUpToDate>false</LinksUpToDate><SharedDoc>false</SharedDoc><HyperlinksChanged>false</HyperlinksChanged><AppVersion>1.1</AppVersion>'
			. '</Properties>';
	}

	/**
	 * Normalise HTML text without destroying meaningful spaces.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function normalise_text( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/[\x{00A0}\t\r\n ]+/u', ' ', $text );
		return (string) $text;
	}

	/**
	 * Escape XML element text and remove invalid control characters.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private function xml_text( $value ) {
		$value = preg_replace( '/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $value );
		return htmlspecialchars( $value, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Escape an XML attribute.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private function xml_attr( $value ) {
		return $this->xml_text( $value );
	}

	/**
	 * Remove temporary converted images, if any.
	 */
	private function cleanup_temporary_images() {
		foreach ( $this->temporary_images as $path ) {
			if ( ! is_file( $path ) ) {
				continue;
			}

			wp_delete_file( $path );
			if ( is_file( $path ) ) {
				$message = 'Postora Export for DOCX could not remove a temporary image: ' . $path;
				do_action( 'postora_docx_cleanup_warning', $path, $message );
				error_log( $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}
		$this->temporary_images = array();
	}
}
