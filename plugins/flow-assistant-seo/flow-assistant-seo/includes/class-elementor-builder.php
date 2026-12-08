<?php
namespace FlowAssistantSEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns a generated article into Elementor widgets: one Heading widget for the
 * title and for each H2/H3/H4, one Text Editor widget for the content that
 * follows each heading.
 *
 * With a model page, the look of the model (fonts, colours, spacing, layout)
 * is kept: its Heading and Text Editor widgets are used as patterns.
 */
class Elementor_Builder {

	public static function is_active() {
		return defined( 'ELEMENTOR_VERSION' );
	}

	/**
	 * Data to save with the post so that Elementor opens it in its editor.
	 */
	public static function meta( array $tree ) {
		return array(
			'_elementor_data'          => wp_json_encode( $tree ),
			'_elementor_edit_mode'     => 'builder',
			'_elementor_version'       => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '',
			'_elementor_template_type' => 'wp-post',
		);
	}

	/**
	 * Builds everything Elementor needs to open the article: the widgets and
	 * the page layout settings. Returns an empty array when nothing can be built.
	 */
	public static function create( $title, $html, $model_id = 0 ) {
		$blocks = self::blocks( $title, $html );
		if ( count( $blocks ) < 2 ) {
			return array();
		}

		$tree = null;
		$used = 0;
		if ( $model_id ) {
			$tree = self::from_model( (int) $model_id, $blocks );
			if ( $tree ) {
				$used = (int) $model_id;
			}
		}
		if ( ! $tree ) {
			$tree = self::default_tree( $blocks );
		}

		return array_merge( self::meta( $tree ), self::page_meta( $used ) );
	}

	/**
	 * Page layout of the article. With a model, its layout is copied (page
	 * template, Elementor page settings such as "hide title"), so that the title
	 * is not shown twice. Without a model, the user chooses in the settings:
	 * Elementor's Full Width template (no sidebar, no theme title), or the layout
	 * of the theme, which shows its sidebar when it has one.
	 */
	private static function page_meta( $model_id ) {
		$meta = array();
		if ( ! $model_id ) {
			if ( 'sidebar' !== Settings::get()['elementor_layout'] ) {
				$meta['_wp_page_template'] = 'elementor_header_footer';
			}
		} else {
			foreach ( array( '_wp_page_template', '_elementor_page_settings' ) as $key ) {
				if ( metadata_exists( 'post', $model_id, $key ) ) {
					$meta[ $key ] = get_post_meta( $model_id, $key, true );
				}
			}
		}

		// Elementor's own "Hide Title" page setting (the theme title is also removed on the site, see Theme_Title).
		if ( Settings::get()['hide_theme_title'] ) {
			$page_settings                    = isset( $meta['_elementor_page_settings'] ) && is_array( $meta['_elementor_page_settings'] ) ? $meta['_elementor_page_settings'] : array();
			$page_settings['hide_title']      = 'yes';
			$meta['_elementor_page_settings'] = $page_settings;
		}
		return $meta;
	}

	/**
	 * Splits the article into a list of headings and content blocks.
	 */
	private static function blocks( $title, $html ) {
		$blocks = array(
			array(
				'type'  => 'heading',
				'level' => 'h1',
				'text'  => $title,
			),
		);

		$parts = preg_split( '#(<h[2-4]\b[^>]*>.*?</h[2-4]>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
		foreach ( (array) $parts as $part ) {
			$part = trim( $part );
			if ( preg_match( '#^<h([2-4])\b[^>]*>(.*?)</h[2-4]>$#is', $part, $match ) ) {
				$text = trim( html_entity_decode( wp_strip_all_tags( $match[2] ), ENT_QUOTES, 'UTF-8' ) );
				if ( '' !== $text ) {
					$blocks[] = array(
						'type'  => 'heading',
						'level' => 'h' . $match[1],
						'text'  => $text,
					);
				}
			} elseif ( '' !== trim( wp_strip_all_tags( $part ) ) ) {
				$blocks[] = array(
					'type' => 'content',
					'html' => $part,
				);
			}
		}
		return $blocks;
	}

	private static function id() {
		return substr( bin2hex( random_bytes( 4 ) ), 0, 7 );
	}

	private static function widget( $type, array $settings ) {
		return array(
			'id'         => self::id(),
			'elType'     => 'widget',
			'widgetType' => $type,
			'settings'   => $settings,
			'elements'   => array(),
		);
	}

	/**
	 * Creates the widgets, using the patterns of the model when there are some.
	 */
	private static function make_widgets( array $blocks, array $patterns ) {
		$widgets = array();

		foreach ( $blocks as $block ) {
			if ( 'heading' === $block['type'] ) {
				$pattern = null;
				// The pattern of the same level first, then the closest levels.
				$fallbacks = array(
					'h1' => array( 'h1', 'h2', 'h3', 'h4' ),
					'h2' => array( 'h2', 'h3', 'h1', 'h4' ),
					'h3' => array( 'h3', 'h2', 'h4', 'h1' ),
					'h4' => array( 'h4', 'h3', 'h2', 'h1' ),
				);
				foreach ( $fallbacks[ $block['level'] ] as $key ) {
					if ( isset( $patterns[ $key ] ) ) {
						$pattern = $patterns[ $key ];
						break;
					}
				}
				$widget                            = $pattern ? $pattern : self::widget( 'heading', array() );
				$widget['id']                      = self::id();
				$widget['elements']                = array();
				$widget['settings']                = isset( $widget['settings'] ) && is_array( $widget['settings'] ) ? $widget['settings'] : array();
				$widget['settings']['title']       = $block['text'];
				$widget['settings']['header_size'] = $block['level'];
				unset( $widget['settings']['__dynamic__']['title'] );
				if ( isset( $widget['settings']['__dynamic__'] ) && empty( $widget['settings']['__dynamic__'] ) ) {
					unset( $widget['settings']['__dynamic__'] );
				}
			} else {
				$widget                       = isset( $patterns['content'] ) ? $patterns['content'] : self::widget( 'text-editor', array() );
				$widget['id']                 = self::id();
				$widget['elements']           = array();
				$widget['settings']           = isset( $widget['settings'] ) && is_array( $widget['settings'] ) ? $widget['settings'] : array();
				$widget['settings']['editor'] = $block['html'];
				unset( $widget['settings']['__dynamic__']['editor'] );
				if ( isset( $widget['settings']['__dynamic__'] ) && empty( $widget['settings']['__dynamic__'] ) ) {
					unset( $widget['settings']['__dynamic__'] );
				}
			}
			$widgets[] = $widget;
		}
		return $widgets;
	}

	private static function containers_enabled() {
		try {
			if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->experiments ) && method_exists( \Elementor\Plugin::$instance->experiments, 'is_feature_active' ) ) {
				return (bool) \Elementor\Plugin::$instance->experiments->is_feature_active( 'container' );
			}
		} catch ( \Throwable $e ) {
			return true;
		}
		return true;
	}

	private static function default_tree( array $blocks ) {
		$widgets = self::make_widgets( $blocks, array() );

		if ( self::containers_enabled() ) {
			return array(
				array(
					'id'       => self::id(),
					'elType'   => 'container',
					'settings' => array(),
					'elements' => $widgets,
					'isInner'  => false,
				),
			);
		}

		return array(
			array(
				'id'       => self::id(),
				'elType'   => 'section',
				'settings' => array(),
				'elements' => array(
					array(
						'id'       => self::id(),
						'elType'   => 'column',
						'settings' => array( '_column_size' => 100 ),
						'elements' => $widgets,
						'isInner'  => false,
					),
				),
				'isInner'  => false,
			),
		);
	}

	/**
	 * Fills a model page: the first Heading widget of each size and the first
	 * Text Editor widget are kept as patterns, the article takes their place.
	 *
	 * When the model puts its headings and texts in several containers (one per
	 * section), the article gets one container per section too, each copying
	 * the container of the model that holds the same heading level.
	 */
	private static function from_model( $model_id, array $blocks ) {
		if ( ! metadata_exists( 'post', $model_id, '_elementor_data' ) ) {
			return null;
		}

		$raw  = get_post_meta( $model_id, '_elementor_data', true );
		$tree = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		if ( ! is_array( $tree ) || empty( $tree ) ) {
			return null;
		}

		$patterns = array();
		$anchor   = null;
		$holders  = array();
		self::collect( $tree, null, $patterns, $anchor, $holders );
		if ( null === $anchor ) {
			return null;
		}

		$context = array(
			'anchor'   => $anchor,
			'sections' => count( $holders ) > 1 && isset( $holders[ $anchor ] ) && 'container' === $holders[ $anchor ]['element']['elType'],
			'inserted' => false,
		);
		if ( $context['sections'] ) {
			$context['replacement'] = self::section_containers( $blocks, $patterns, $holders, $anchor );
		} else {
			$context['replacement'] = self::make_widgets( $blocks, $patterns );
		}

		$result = self::rebuild( $tree, '', $context );
		return $context['inserted'] ? $result : null;
	}

	/**
	 * One container per section of the article (a heading and the text that
	 * follows it), copied from the container of the model of the same level.
	 */
	private static function section_containers( array $blocks, array $patterns, array $holders, $anchor ) {
		$by_level = array();
		foreach ( $holders as $holder ) {
			if ( '' !== $holder['level'] && ! isset( $by_level[ $holder['level'] ] ) ) {
				$by_level[ $holder['level'] ] = $holder['element'];
			}
		}
		$fallbacks = array(
			'h1' => array( 'h1', 'h2', 'h3', 'h4' ),
			'h2' => array( 'h2', 'h3', 'h1', 'h4' ),
			'h3' => array( 'h3', 'h2', 'h4', 'h1' ),
			'h4' => array( 'h4', 'h3', 'h2', 'h1' ),
		);

		$groups = array();
		foreach ( $blocks as $block ) {
			if ( 'heading' === $block['type'] || empty( $groups ) ) {
				$groups[] = array();
			}
			$groups[ count( $groups ) - 1 ][] = $block;
		}

		$containers = array();
		foreach ( $groups as $group ) {
			$pattern = $holders[ $anchor ]['element'];
			if ( 'heading' === $group[0]['type'] ) {
				foreach ( $fallbacks[ $group[0]['level'] ] as $key ) {
					if ( isset( $by_level[ $key ] ) ) {
						$pattern = $by_level[ $key ];
						break;
					}
				}
			}
			$pattern['id']       = self::id();
			$pattern['settings'] = isset( $pattern['settings'] ) && is_array( $pattern['settings'] ) ? $pattern['settings'] : array();
			$pattern['elements'] = self::make_widgets( $group, $patterns );
			$containers[]        = $pattern;
		}
		return $containers;
	}

	private static function is_text_widget( $element ) {
		return isset( $element['elType'], $element['widgetType'] )
			&& 'widget' === $element['elType']
			&& in_array( $element['widgetType'], array( 'heading', 'text-editor' ), true );
	}

	/**
	 * Finds the patterns, the container that holds the first heading or text
	 * widget (anchor), and every container that holds some (holders), with the
	 * level of its first heading.
	 */
	private static function collect( array $elements, $parent, array &$patterns, &$anchor, array &$holders ) {
		$parent_id = is_array( $parent ) && isset( $parent['id'] ) ? (string) $parent['id'] : '';
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			if ( self::is_text_widget( $element ) ) {
				if ( null === $anchor ) {
					$anchor = $parent_id;
				}
				if ( 'text-editor' === $element['widgetType'] ) {
					$key = 'content';
				} else {
					$key = isset( $element['settings']['header_size'] ) ? $element['settings']['header_size'] : 'h2';
				}
				if ( ! isset( $patterns[ $key ] ) ) {
					$patterns[ $key ] = $element;
				}
				if ( is_array( $parent ) && ! isset( $holders[ $parent_id ] ) ) {
					$holders[ $parent_id ] = array(
						'element' => $parent,
						'level'   => 'content' === $key ? '' : $key,
					);
				}
			} elseif ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				self::collect( $element['elements'], $element, $patterns, $anchor, $holders );
			}
		}
	}

	private static function is_empty_column( $element ) {
		return is_array( $element ) && isset( $element['elType'] ) && 'column' === $element['elType'] && empty( $element['elements'] );
	}

	/**
	 * Removes every heading and text widget of the model and puts the article
	 * where the first one was: its widgets inside the anchor container, or its
	 * section containers in place of the anchor container. A container left
	 * empty by the removal is dropped (a column is kept, for the layout of its
	 * row, unless the whole row is left empty).
	 */
	private static function rebuild( array $elements, $parent_id, array &$context ) {
		$out = array();
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				$out[] = $element;
				continue;
			}
			$id = isset( $element['id'] ) ? (string) $element['id'] : '';
			if ( self::is_text_widget( $element ) ) {
				if ( ! $context['sections'] && ! $context['inserted'] && $parent_id === $context['anchor'] ) {
					$out                 = array_merge( $out, $context['replacement'] );
					$context['inserted'] = true;
				}
				continue;
			}
			if ( $context['sections'] && ! $context['inserted'] && $id === $context['anchor'] ) {
				$out                 = array_merge( $out, $context['replacement'] );
				$context['inserted'] = true;
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$element['elements'] = self::rebuild( $element['elements'], $id, $context );
				$type                = isset( $element['elType'] ) ? $element['elType'] : '';
				if ( empty( $element['elements'] ) && 'column' !== $type ) {
					continue;
				}
				if ( 'section' === $type && count( array_filter( $element['elements'], array( __CLASS__, 'is_empty_column' ) ) ) === count( $element['elements'] ) ) {
					continue;
				}
			}
			$out[] = $element;
		}
		return $out;
	}
}
