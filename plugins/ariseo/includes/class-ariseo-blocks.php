<?php
/**
 * FAQ and table-of-contents blocks, plus FAQ/HowTo blocks left behind by Rank Math and Yoast.
 *
 * Google stopped showing FAQ rich results in May 2026 and HowTo rich results in 2023, so the
 * schema here describes the page for any reader of schema.org; it promises no search feature.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Blocks.
 */
class AriSEO_Blocks {

	/**
	 * Heading ids handed out during the current content render, by slug.
	 *
	 * @var array<string,int>
	 */
	private static $used_ids = array();

	/**
	 * Whether post content is being rendered (theme template headings are left alone).
	 *
	 * @var bool
	 */
	private static $in_content = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		// After other plugins have registered theirs, so ours only fill the gap.
		add_action( 'init', array( __CLASS__, 'register_legacy' ), 99 );
		add_filter( 'the_content', array( __CLASS__, 'reset_ids' ), 8 );
		add_filter( 'the_content', array( __CLASS__, 'end_content' ), 10 );
		add_filter( 'render_block_core/heading', array( __CLASS__, 'heading_id' ), 10, 2 );
		add_filter( 'ariseo_schema_graph', array( __CLASS__, 'schema' ), 10, 2 );
	}

	/**
	 * Register AriSEO's blocks.
	 */
	public static function register() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type( ARISEO_DIR . 'blocks/faq' );
		register_block_type(
			ARISEO_DIR . 'blocks/toc',
			array( 'render_callback' => array( __CLASS__, 'render_toc' ) )
		);
	}

	/**
	 * Render Rank Math FAQ and HowTo blocks once Rank Math is gone.
	 *
	 * Rank Math versions before its static save kept the questions only in the block comment, so
	 * without Rank Math those pages show nothing. Yoast's blocks store their HTML and need no help.
	 */
	public static function register_legacy() {
		if ( ! class_exists( 'WP_Block_Type_Registry' ) ) {
			return;
		}
		$registry = WP_Block_Type_Registry::get_instance();
		$legacy   = array(
			'rank-math/faq-block'   => array( __CLASS__, 'render_rank_math_faq' ),
			'rank-math/howto-block' => array( __CLASS__, 'render_rank_math_howto' ),
		);
		foreach ( $legacy as $name => $callback ) {
			if ( ! $registry->is_registered( $name ) ) {
				register_block_type( $name, array( 'render_callback' => $callback ) );
			}
		}
	}

	// --------------------------------------------------------------------- TOC

	/**
	 * Start heading ids afresh for each content render.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function reset_ids( $content ) {
		self::$used_ids   = array();
		self::$in_content = true;
		return $content;
	}

	/**
	 * Post content is done (do_blocks runs at priority 9).
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function end_content( $content ) {
		self::$in_content = false;
		return $content;
	}

	/**
	 * Unique heading id, in document order.
	 *
	 * @param string $text Heading text.
	 * @return string
	 */
	private static function next_id( $text ) {
		$slug = sanitize_title( $text );
		if ( '' === $slug ) {
			$slug = 'section';
		}
		if ( isset( self::$used_ids[ $slug ] ) ) {
			++self::$used_ids[ $slug ];
			return $slug . '-' . self::$used_ids[ $slug ];
		}
		self::$used_ids[ $slug ] = 1;
		return $slug;
	}

	/**
	 * Give headings an id on pages with a table of contents, so its links have somewhere to go.
	 *
	 * @param string $html  Rendered heading.
	 * @param array  $block Block.
	 * @return string
	 */
	public static function heading_id( $html, $block ) {
		if ( ! self::$in_content ) {
			return $html;
		}
		$post = get_post();
		if ( ! $post || ! has_block( 'ariseo/toc', $post ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return $html;
		}
		$tags = new WP_HTML_Tag_Processor( $html );
		if ( ! $tags->next_tag( array( 'tag_name' => 'H' . self::level( $block ) ) ) ) {
			return $html;
		}
		if ( null !== $tags->get_attribute( 'id' ) ) {
			return $html;
		}
		$tags->set_attribute( 'id', self::next_id( wp_strip_all_tags( $html ) ) );
		return $tags->get_updated_html();
	}

	/**
	 * Heading level of a core/heading block.
	 *
	 * @param array $block Block.
	 * @return int
	 */
	private static function level( $block ) {
		$level = isset( $block['attrs']['level'] ) ? (int) $block['attrs']['level'] : 2;
		return max( 1, min( 6, $level ) );
	}

	/**
	 * Headings of a post, with the ids heading_id() gives them.
	 *
	 * @param string $content Post content.
	 * @return array<int,array{level:int,text:string,id:string}>
	 */
	public static function headings( $content ) {
		$saved          = self::$used_ids;
		self::$used_ids = array();
		$out            = array();
		self::collect( parse_blocks( $content ), $out );
		self::$used_ids = $saved;
		return $out;
	}

	/**
	 * Walk blocks in document order.
	 *
	 * @param array $blocks Blocks.
	 * @param array $out    Headings found.
	 */
	private static function collect( array $blocks, array &$out ) {
		foreach ( $blocks as $block ) {
			if ( 'core/heading' === $block['blockName'] ) {
				$text = trim( wp_strip_all_tags( $block['innerHTML'] ) );
				if ( ! empty( $block['attrs']['anchor'] ) ) {
					$id = (string) $block['attrs']['anchor'];
				} elseif ( preg_match( '/<h[1-6][^>]*\sid=(["\'])(.*?)\1/i', $block['innerHTML'], $m ) ) {
					$id = html_entity_decode( $m[2], ENT_QUOTES );
				} else {
					$id = self::next_id( $text );
				}
				if ( '' !== $text ) {
					$out[] = array(
						'level' => self::level( $block ),
						'text'  => $text,
						'id'    => $id,
					);
				}
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				self::collect( $block['innerBlocks'], $out );
			}
		}
	}

	/**
	 * Nested list markup for headings.
	 *
	 * @param array $items Headings (level, text, id).
	 * @return string
	 */
	public static function toc_list( array $items ) {
		if ( ! $items ) {
			return '';
		}
		$base  = min( wp_list_pluck( $items, 'level' ) );
		$html  = '<ol>';
		$depth = 0;
		$open  = false;
		foreach ( $items as $item ) {
			$want = $item['level'] - $base;
			while ( $depth < $want ) {
				// A list may only sit inside a list item.
				$html .= ( $open ? '' : '<li>' ) . '<ol>';
				++$depth;
				$open  = false;
			}
			while ( $depth > $want ) {
				$html .= '</li></ol>';
				--$depth;
				$open  = true;
			}
			if ( $open ) {
				$html .= '</li>';
			}
			$html .= '<li><a href="#' . esc_attr( $item['id'] ) . '">' . esc_html( $item['text'] ) . '</a>';
			$open  = true;
		}
		while ( $depth > 0 ) {
			$html .= '</li></ol>';
			--$depth;
		}
		return $html . '</li></ol>';
	}

	/**
	 * Render the table of contents.
	 *
	 * @param array    $attributes Attributes.
	 * @param string   $content    Saved content (none).
	 * @param WP_Block $block      Block instance.
	 * @return string
	 */
	public static function render_toc( $attributes, $content = '', $block = null ) {
		$post_id = $block instanceof WP_Block && ! empty( $block->context['postId'] ) ? (int) $block->context['postId'] : get_the_ID();
		$post    = $post_id ? get_post( $post_id ) : null;
		if ( ! $post ) {
			return '';
		}
		$max   = isset( $attributes['maxLevel'] ) ? max( 2, min( 6, (int) $attributes['maxLevel'] ) ) : 3;
		$items = array_values(
			array_filter(
				self::headings( $post->post_content ),
				function ( $item ) use ( $max ) {
					return $item['level'] >= 2 && $item['level'] <= $max;
				}
			)
		);
		if ( ! $items ) {
			return '';
		}
		$title   = isset( $attributes['title'] ) ? trim( (string) $attributes['title'] ) : '';
		$wrapper = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes( array( 'class' => 'ariseo-toc' ) ) : 'class="ariseo-toc"';
		$label   = '' !== $title ? $title : __( 'Table of contents', 'ariseo' );
		$html    = '<nav ' . $wrapper . ' aria-label="' . esc_attr( wp_strip_all_tags( $label ) ) . '">';
		if ( '' !== $title ) {
			$html .= '<p class="ariseo-toc__title">' . esc_html( $title ) . '</p>';
		}
		return $html . self::toc_list( $items ) . '</nav>';
	}

	// --------------------------------------------------------------- Rank Math

	/**
	 * Saved HTML when the block has it, else null.
	 *
	 * @param string $content Saved content.
	 * @return string|null
	 */
	private static function saved( $content ) {
		return '' !== trim( wp_strip_all_tags( (string) $content ) ) ? $content : null;
	}

	/**
	 * Heading tag Rank Math allowed for titles.
	 *
	 * @param array  $attributes Attributes.
	 * @param string $fallback   Default tag.
	 * @return string
	 */
	private static function title_tag( $attributes, $fallback ) {
		$tag = isset( $attributes['titleWrapper'] ) ? strtolower( (string) $attributes['titleWrapper'] ) : $fallback;
		return in_array( $tag, array( 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div' ), true ) ? $tag : $fallback;
	}

	/**
	 * Rank Math FAQ block without Rank Math.
	 *
	 * @param array  $attributes Attributes.
	 * @param string $content    Saved content.
	 * @return string
	 */
	public static function render_rank_math_faq( $attributes, $content = '' ) {
		$saved = self::saved( $content );
		if ( null !== $saved ) {
			return wp_kses_post( $saved );
		}
		$items = self::rank_math_items( isset( $attributes['questions'] ) ? $attributes['questions'] : array(), 'title', 'content' );
		if ( ! $items ) {
			return '';
		}
		$tag  = self::title_tag( $attributes, 'h3' );
		$html = '<div class="ariseo-faq rank-math-block">';
		foreach ( $items as $item ) {
			$html .= '<div class="ariseo-faq__item" id="' . esc_attr( $item['id'] ) . '">';
			$html .= '<' . $tag . ' class="ariseo-faq__question">' . wp_kses_post( $item['name'] ) . '</' . $tag . '>';
			$html .= '<div class="ariseo-faq__answer">' . wpautop( wp_kses_post( $item['text'] ) ) . '</div></div>';
		}
		return $html . '</div>';
	}

	/**
	 * Rank Math HowTo block without Rank Math.
	 *
	 * @param array  $attributes Attributes.
	 * @param string $content    Saved content.
	 * @return string
	 */
	public static function render_rank_math_howto( $attributes, $content = '' ) {
		$saved = self::saved( $content );
		if ( null !== $saved ) {
			return wp_kses_post( $saved );
		}
		$steps = self::rank_math_items( isset( $attributes['steps'] ) ? $attributes['steps'] : array(), 'title', 'content', true );
		if ( ! $steps ) {
			return '';
		}
		$tag  = self::title_tag( $attributes, 'h3' );
		$html = '<div class="ariseo-howto rank-math-block">';
		if ( ! empty( $attributes['description'] ) ) {
			$html .= '<div class="ariseo-howto__description">' . wpautop( wp_kses_post( $attributes['description'] ) ) . '</div>';
		}
		$total = self::duration_text( $attributes );
		if ( '' !== $total ) {
			$html .= '<p class="ariseo-howto__time">' . esc_html( $total ) . '</p>';
		}
		$html .= '<ol class="ariseo-howto__steps">';
		foreach ( $steps as $step ) {
			$html .= '<li id="' . esc_attr( $step['id'] ) . '">';
			if ( '' !== $step['name'] ) {
				$html .= '<' . $tag . ' class="ariseo-howto__step-title">' . wp_kses_post( $step['name'] ) . '</' . $tag . '>';
			}
			if ( '' !== $step['text'] ) {
				$html .= '<div class="ariseo-howto__step-text">' . wpautop( wp_kses_post( $step['text'] ) ) . '</div>';
			}
			$html .= '</li>';
		}
		return $html . '</ol></div>';
	}

	/**
	 * Visible Rank Math questions or steps.
	 *
	 * @param mixed  $list      Questions or steps.
	 * @param string $name_key  Title key.
	 * @param string $text_key  Content key.
	 * @param bool   $either    Keep items with only a title or only content (steps).
	 * @return array<int,array{id:string,name:string,text:string}>
	 */
	private static function rank_math_items( $list, $name_key, $text_key, $either = false ) {
		$out = array();
		foreach ( is_array( $list ) ? $list : array() as $i => $item ) {
			if ( ! is_array( $item ) || empty( $item['visible'] ) ) {
				continue;
			}
			$name = isset( $item[ $name_key ] ) ? trim( (string) $item[ $name_key ] ) : '';
			$text = isset( $item[ $text_key ] ) ? trim( (string) $item[ $text_key ] ) : '';
			if ( $either ? ( '' === $name && '' === $text ) : ( '' === $name || '' === $text ) ) {
				continue;
			}
			$id    = ! empty( $item['id'] ) ? (string) $item['id'] : ( $either ? 'howto-step-' . ( $i + 1 ) : 'rm-faq-' . md5( $name ) );
			$out[] = array(
				'id'   => $id,
				'name' => $name,
				'text' => $text,
			);
		}
		return $out;
	}

	/**
	 * Human total time from Rank Math / Yoast duration attributes.
	 *
	 * @param array $attributes Attributes.
	 * @return string
	 */
	private static function duration_text( $attributes ) {
		$parts = self::duration_parts( $attributes );
		if ( ! $parts ) {
			return '';
		}
		$out = array();
		if ( $parts['d'] ) {
			/* translators: %d: days */
			$out[] = sprintf( _n( '%d day', '%d days', $parts['d'], 'ariseo' ), $parts['d'] );
		}
		if ( $parts['h'] ) {
			/* translators: %d: hours */
			$out[] = sprintf( _n( '%d hour', '%d hours', $parts['h'], 'ariseo' ), $parts['h'] );
		}
		if ( $parts['m'] ) {
			/* translators: %d: minutes */
			$out[] = sprintf( _n( '%d minute', '%d minutes', $parts['m'], 'ariseo' ), $parts['m'] );
		}
		/* translators: %s: duration such as "1 hour 30 minutes" */
		return sprintf( __( 'Total time: %s', 'ariseo' ), implode( ' ', $out ) );
	}

	/**
	 * Days, hours and minutes, or null when no duration is set.
	 *
	 * @param array $attributes Attributes.
	 * @return array{d:int,h:int,m:int}|null
	 */
	private static function duration_parts( $attributes ) {
		if ( empty( $attributes['hasDuration'] ) ) {
			return null;
		}
		$parts = array(
			'd' => isset( $attributes['days'] ) ? max( 0, (int) $attributes['days'] ) : 0,
			'h' => isset( $attributes['hours'] ) ? max( 0, (int) $attributes['hours'] ) : 0,
			'm' => isset( $attributes['minutes'] ) ? max( 0, (int) $attributes['minutes'] ) : 0,
		);
		return array_sum( $parts ) > 0 ? $parts : null;
	}

	// ------------------------------------------------------------------ Schema

	/**
	 * Answer and step text as schema.org allows it: a few inline and list tags.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function schema_text( $html ) {
		$allowed = array(
			'a'      => array( 'href' => true ),
			'br'     => array(),
			'p'      => array(),
			'ol'     => array(),
			'ul'     => array(),
			'li'     => array(),
			'b'      => array(),
			'strong' => array(),
			'i'      => array(),
			'em'     => array(),
			'h2'     => array(),
			'h3'     => array(),
			'h4'     => array(),
			'h5'     => array(),
			'h6'     => array(),
		);
		// Script and style bodies go with their tags; kses would keep their text.
		$html = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', strip_shortcodes( (string) $html ) );
		return trim( preg_replace( '/\s+/', ' ', wp_kses( $html, $allowed ) ) );
	}

	/**
	 * Plain text for names.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function plain( $html ) {
		return trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( strip_shortcodes( (string) $html ) ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	/**
	 * All blocks of a post, nested ones included, by name.
	 *
	 * @param string $content Post content.
	 * @return array<string,array>
	 */
	public static function find( $content ) {
		$found = array();
		$walk  = function ( $blocks ) use ( &$walk, &$found ) {
			foreach ( $blocks as $block ) {
				if ( $block['blockName'] ) {
					$found[ $block['blockName'] ][] = $block;
				}
				if ( ! empty( $block['innerBlocks'] ) ) {
					$walk( $block['innerBlocks'] );
				}
			}
		};
		$walk( parse_blocks( (string) $content ) );
		return $found;
	}

	/**
	 * Questions from AriSEO, Rank Math and Yoast FAQ blocks.
	 *
	 * @param array $found Blocks by name.
	 * @return array<int,array{id:string,name:string,text:string}>
	 */
	public static function faq_items( array $found ) {
		$out = array();
		foreach ( isset( $found['ariseo/faq'] ) ? $found['ariseo/faq'] : array() as $block ) {
			foreach ( isset( $block['attrs']['questions'] ) && is_array( $block['attrs']['questions'] ) ? $block['attrs']['questions'] : array() as $q ) {
				$out[] = array(
					'id'   => isset( $q['id'] ) ? (string) $q['id'] : '',
					'name' => isset( $q['question'] ) ? (string) $q['question'] : '',
					'text' => isset( $q['answer'] ) ? (string) $q['answer'] : '',
				);
			}
		}
		foreach ( isset( $found['rank-math/faq-block'] ) ? $found['rank-math/faq-block'] : array() as $block ) {
			$out = array_merge( $out, self::rank_math_items( isset( $block['attrs']['questions'] ) ? $block['attrs']['questions'] : array(), 'title', 'content' ) );
		}
		foreach ( isset( $found['yoast/faq-block'] ) ? $found['yoast/faq-block'] : array() as $block ) {
			foreach ( isset( $block['attrs']['questions'] ) && is_array( $block['attrs']['questions'] ) ? $block['attrs']['questions'] : array() as $q ) {
				$out[] = array(
					'id'   => isset( $q['id'] ) ? (string) $q['id'] : '',
					'name' => isset( $q['jsonQuestion'] ) ? (string) $q['jsonQuestion'] : '',
					'text' => isset( $q['jsonAnswer'] ) ? (string) $q['jsonAnswer'] : '',
				);
			}
		}
		return array_values(
			array_filter(
				$out,
				function ( $item ) {
					return '' !== self::plain( $item['name'] ) && '' !== self::plain( $item['text'] );
				}
			)
		);
	}

	/**
	 * Add FAQPage and HowTo to the page graph.
	 *
	 * @param array $graph Nodes.
	 * @param array $ctx   Context.
	 * @return array
	 */
	public static function schema( $graph, $ctx ) {
		$post = isset( $ctx['post'] ) ? $ctx['post'] : null;
		if ( ! $post instanceof WP_Post || 'singular' !== $ctx['kind'] || post_password_required( $post ) || ! is_array( $graph ) ) {
			return $graph;
		}
		if ( false === strpos( $post->post_content, '<!-- wp:' ) ) {
			return $graph;
		}
		$found = self::find( $post->post_content );
		$page  = null;
		foreach ( $graph as $i => $node ) {
			if ( isset( $node['@id'] ) && '#webpage' === substr( $node['@id'], -8 ) ) {
				$page = $i;
				break;
			}
		}
		if ( null === $page ) {
			return $graph;
		}
		$url = $graph[ $page ]['url'];

		$questions = self::faq_items( $found );
		if ( $questions ) {
			$types                    = (array) $graph[ $page ]['@type'];
			$graph[ $page ]['@type']  = array_values( array_unique( array_merge( $types, array( 'FAQPage' ) ) ) );
			$refs                     = array();
			$seen                     = array();
			foreach ( $questions as $n => $q ) {
				$id = '' !== $q['id'] ? $q['id'] : 'faq-' . ( $n + 1 );
				if ( isset( $seen[ $id ] ) ) {
					continue;
				}
				$seen[ $id ] = true;
				$node        = array(
					'@type'          => 'Question',
					'@id'            => $url . '#' . rawurlencode( $id ),
					'name'           => self::plain( $q['name'] ),
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => self::schema_text( $q['text'] ),
					),
				);
				$graph[]     = $node;
				$refs[]      = array( '@id' => $node['@id'] );
			}
			$graph[ $page ]['mainEntity'] = $refs;
		}

		$howto = self::howto_node( $found, $url, $post );
		if ( $howto ) {
			$graph[] = $howto;
		}
		return $graph;
	}

	/**
	 * HowTo node from the first Rank Math or Yoast HowTo block.
	 *
	 * @param array   $found Blocks by name.
	 * @param string  $url   Page URL.
	 * @param WP_Post $post  Post.
	 * @return array|null
	 */
	public static function howto_node( array $found, $url, WP_Post $post ) {
		$steps = array();
		$attrs = array();
		$desc  = '';
		if ( ! empty( $found['rank-math/howto-block'] ) ) {
			$attrs = (array) $found['rank-math/howto-block'][0]['attrs'];
			$steps = self::rank_math_items( isset( $attrs['steps'] ) ? $attrs['steps'] : array(), 'title', 'content', true );
			$desc  = isset( $attrs['description'] ) ? (string) $attrs['description'] : '';
		} elseif ( ! empty( $found['yoast/how-to-block'] ) ) {
			$attrs = (array) $found['yoast/how-to-block'][0]['attrs'];
			foreach ( isset( $attrs['steps'] ) && is_array( $attrs['steps'] ) ? $attrs['steps'] : array() as $i => $s ) {
				$steps[] = array(
					'id'   => ! empty( $s['id'] ) ? (string) $s['id'] : 'how-to-step-' . ( $i + 1 ),
					'name' => isset( $s['jsonName'] ) ? (string) $s['jsonName'] : '',
					'text' => isset( $s['jsonText'] ) ? (string) $s['jsonText'] : '',
				);
			}
			$desc = isset( $attrs['jsonDescription'] ) ? (string) $attrs['jsonDescription'] : '';
		}
		$nodes = array();
		foreach ( $steps as $s ) {
			$name = self::plain( $s['name'] );
			$text = self::schema_text( $s['text'] );
			if ( '' === $name && '' === self::plain( $text ) ) {
				continue;
			}
			$step = array(
				'@type' => 'HowToStep',
				'url'   => $url . '#' . rawurlencode( $s['id'] ),
				'text'  => '' !== self::plain( $text ) ? $text : $name,
			);
			if ( '' !== $name && '' !== self::plain( $text ) ) {
				$step['name'] = $name;
			}
			$nodes[] = $step;
		}
		if ( ! $nodes ) {
			return null;
		}
		$node = array(
			'@type'            => 'HowTo',
			'@id'              => $url . '#howto',
			'name'             => self::plain( get_the_title( $post ) ),
			'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
			'step'             => $nodes,
		);
		if ( '' !== self::plain( $desc ) ) {
			$node['description'] = self::schema_text( $desc );
		}
		$parts = self::duration_parts( $attrs );
		if ( $parts ) {
			$node['totalTime'] = 'P' . ( $parts['d'] ? $parts['d'] . 'D' : '' ) . ( $parts['h'] || $parts['m'] ? 'T' . ( $parts['h'] ? $parts['h'] . 'H' : '' ) . ( $parts['m'] ? $parts['m'] . 'M' : '' ) : '' );
		}
		return $node;
	}
}
