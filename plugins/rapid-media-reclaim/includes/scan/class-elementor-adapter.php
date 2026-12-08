<?php
/**
 * Bounded Elementor extraction without runtime dependencies.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Scan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Read raw Elementor JSON or exported document arrays. */
final class Elementor_Adapter {
	/**
	 * References.
	 *
	 * @var array
	 */
	private $refs = array();
	/**
	 * Coverage issues.
	 *
	 * @var array
	 */
	private $issues = array();
	/**
	 * Visited nodes.
	 *
	 * @var int
	 */
	private $nodes = 0;
	/**
	 * Input bytes.
	 *
	 * @var int
	 */
	private $bytes = 0;

	/**
	 * Extract unresolved references.
	 *
	 * @param mixed $value Raw data.
	 * @return array Result.
	 */
	public static function extract( $value ): array {
		$self = new self();
		if ( is_string( $value ) ) {
			if ( strlen( $value ) > 524288 ) {
				return array(
					'refs'   => array(),
					'issues' => array( 'elementor_input_limit' ),
				);
			}
			$value = json_decode( $value, true, 25 );
			if ( JSON_ERROR_NONE !== json_last_error() ) {
				return array(
					'refs'   => array(),
					'issues' => array( JSON_ERROR_DEPTH === json_last_error() ? 'elementor_depth_limit' : 'elementor_malformed_json' ),
				);
			}
		}
		if ( ! is_array( $value ) ) {
			$self->issues[] = 'elementor_unsupported_data';
		} elseif ( $self->validate( $value, 0 ) ) {
			if ( isset( $value['content'] ) || isset( $value['page_settings'] ) ) {
				$self->elements( $value['content'] ?? array(), 'content' );
				$self->controls( $value['page_settings'] ?? array(), 'page_settings', 'document' );
			} else {
				$self->elements( $value, 'elements' );
			}
		}
		return array(
			'refs'   => $self->refs,
			'issues' => array_values( array_unique( $self->issues ) ),
		);
	}

	/**
	 * Reject unsupported or excessive input before extraction.
	 *
	 * @param mixed $value Value.
	 * @param int   $depth Depth.
	 * @return bool Valid.
	 */
	private function validate( $value, int $depth ): bool {
		++$this->nodes;
		if ( $depth > 24 || $this->nodes > 5000 || is_object( $value ) || is_resource( $value ) ) {
			$this->issues[] = $depth > 24 ? 'elementor_depth_limit' : ( $this->nodes > 5000 ? 'elementor_node_limit' : 'elementor_unsupported_data' );
			return false;
		}
		$this->bytes += is_string( $value ) ? strlen( $value ) : 8;
		if ( $this->bytes > 524288 ) {
			$this->issues[] = 'elementor_input_limit';
			return false;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $child ) {
				$this->bytes += strlen( (string) $key );
				if ( ! $this->validate( $child, $depth + 1 ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Inspect structural elements without treating their IDs as media.
	 *
	 * @param mixed  $elements Elements.
	 * @param string $path Path.
	 */
	private function elements( $elements, string $path ): void {
		if ( ! is_array( $elements ) ) {
			$this->issues[] = 'elementor_unsupported_elements';
			return;
		}
		foreach ( $elements as $index => $element ) {
			if ( ! is_array( $element ) ) {
				$this->issues[] = 'elementor_unsupported_element';
				continue;
			}
			if ( ! array_key_exists( 'settings', $element ) && ! array_key_exists( 'elements', $element ) ) {
				$this->issues[] = 'elementor_unsupported_element';
				continue;
			}
			$type = $element['widgetType'] ?? $element['elType'] ?? 'element';
			$type = is_scalar( $type ) ? substr( (string) $type, 0, 40 ) : 'element';
			$here = $path . '[' . $index . ']';
			$this->controls( $element['settings'] ?? array(), $here . '.settings', $type );
			if ( isset( $element['elements'] ) ) {
				$this->elements( $element['elements'], $here . '.elements' );
			}
		}
	}

	/**
	 * Inspect nested settings and repeaters with exact control paths.
	 *
	 * @param mixed  $values Settings.
	 * @param string $path Path.
	 * @param string $type Widget type.
	 * @param bool   $media Known media control ancestry.
	 */
	private function controls( $values, string $path, string $type, bool $media = false ): void {
		if ( ! is_array( $values ) ) {
			$this->issues[] = 'elementor_unsupported_settings';
			return;
		}
		foreach ( $values as $key => $value ) {
			$here = $path . ( is_int( $key ) ? '[' . $key . ']' : '.' . $key );
			if ( in_array( $key, array( '__dynamic__', 'template_id', '_template_id' ), true ) ) {
				if ( ! empty( $value ) ) {
					$this->issues[] = '__dynamic__' === $key ? 'elementor_dynamic_tags' : 'elementor_template_reference';
				}
				continue;
			}
			$known   = (bool) preg_match( '/^(image|background_image|gallery|images|background_slideshow_gallery)(_(tablet|mobile|laptop|widescreen|tablet_extra|mobile_extra))?$/D', (string) $key );
			$context = 'Elementor · ' . $here . ' · ' . $type;
			if ( is_array( $value ) ) {
				$this->controls( $value, $here, $type, $known || ( $media && is_int( $key ) ) );
			} elseif ( is_scalar( $value ) ) {
				if ( $known && '' !== (string) $value ) {
					$this->issues[] = 'elementor_unsupported_media_control';
				}
				$digits  = (string) $value;
				$max_id  = (string) PHP_INT_MAX;
				$numeric = preg_match( '/^[1-9][0-9]*$/D', $digits ) && ( strlen( $digits ) < strlen( $max_id ) || ( strlen( $digits ) === strlen( $max_id ) && strcmp( $digits, $max_id ) <= 0 ) );
				if ( $numeric && ( $media && ( 'id' === $key || is_int( $key ) ) ) ) {
					$this->add( (int) $value, 'strong', 'id', $context );
				} elseif ( $numeric && in_array( $key, array( 'id', 'image_id', 'attachment_id', 'media_id' ), true ) ) {
					$this->add( (int) $value, 'weak', 'id', $context );
				}
				if ( is_string( $value ) && false !== strpos( $value, '[elementor-tag' ) ) {
					$this->issues[] = 'elementor_dynamic_tags';
				}
				if ( ! is_string( $value ) ) {
					continue;
				}
				if ( preg_match_all( '~https?://[^\s<>"\x27]+|(?:/?[\w.%-]+/)*uploads/[^\s<>"\x27]+|(?<![\w/])\d{4}/\d{2}/[^\s<>"\x27]+~i', $value, $matches ) ) {
					foreach ( $matches[0] as $url ) {
						$this->add( $url, $media || $known ? 'strong' : 'weak', 'url', $context );
					}
				}
				if ( preg_match_all( '/wp-image-(\d+)|(?<![\w\/])([\w%.-]+\.(?:jpe?g|png|gif|webp|avif|svg|pdf|mp4|mp3))(?![\w])/i', $value, $matches, PREG_SET_ORDER ) ) {
					foreach ( $matches as $match ) {
						$this->add( ! empty( $match[1] ) ? (int) $match[1] : $match[2], 'weak', ! empty( $match[1] ) ? 'id' : 'filename', $context );
					}
				}
			}
		}
	}

	/**
	 * Append a bounded reference.
	 *
	 * @param mixed  $value Reference.
	 * @param string $strength Strength.
	 * @param string $match_type Match type.
	 * @param string $context Control path.
	 */
	private function add( $value, string $strength, string $match_type, string $context ): void {
		if ( count( $this->refs ) >= 1000 ) {
			$this->issues[] = 'elementor_reference_limit';
			return;
		}
		$this->refs[] = array(
			'value'      => $value,
			'strength'   => $strength,
			'match_type' => $match_type,
			'context'    => $context,
		);
	}
}
