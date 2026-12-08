<?php
/**
 * Builds share button markup for every placement. The admin live preview
 * mirrors this markup in admin/src/components/LivePreview.js — keep them in sync.
 *
 * @package BrigadeThemes\SocialShare
 */

namespace BrigadeThemes\SocialShare;

defined( 'ABSPATH' ) || exit;

class Renderer {

	/** @var Settings */
	private $settings;

	/** @var Networks */
	private $networks;

	/** @var Analytics */
	private $analytics;

	/** @var Assets */
	private $assets;

	/** @var int */
	private static $sheet_id = 0;

	public function __construct( Settings $settings, Networks $networks, Analytics $analytics, Assets $assets ) {
		$this->settings  = $settings;
		$this->networks  = $networks;
		$this->analytics = $analytics;
		$this->assets    = $assets;
	}

	/**
	 * Share data for a post, with per-post overrides applied.
	 */
	public function share_data( $post = null ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return array(
				'post_id' => 0,
				'url'     => home_url( add_query_arg( array() ) ),
				'title'   => wp_get_document_title(),
				'excerpt' => get_bloginfo( 'description' ),
				'image'   => '',
				'tweet'   => '',
				'pin'     => '',
			);
		}
		$meta  = Post_Meta::get( $post->ID );
		$title = '' !== $meta['title'] ? $meta['title'] : get_the_title( $post );
		$image = $meta['image'] ? wp_get_attachment_image_url( $meta['image'], 'large' ) : get_the_post_thumbnail_url( $post, 'large' );
		$pin   = $meta['pinterest_image'] ? wp_get_attachment_image_url( $meta['pinterest_image'], 'large' ) : $image;

		return array(
			'post_id' => (int) $post->ID,
			'url'     => get_permalink( $post ),
			'title'   => html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES, 'UTF-8' ),
			'excerpt' => '' !== $meta['description'] ? $meta['description'] : self::excerpt( $post ),
			'image'   => $image ? $image : '',
			'tweet'   => $meta['tweet'],
			'pin'     => $pin ? $pin : '',
		);
	}

	/**
	 * Plain-text excerpt built from the raw post content.
	 *
	 * Deliberately not get_the_excerpt(): without a manual excerpt it runs the
	 * the_content filters, which include the inline placement that is rendering
	 * this bar, so the two would call each other forever.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function excerpt( $post ) {
		if ( has_excerpt( $post ) ) {
			return wp_strip_all_tags( $post->post_excerpt );
		}
		$text = excerpt_remove_blocks( strip_shortcodes( $post->post_content ) );
		return wp_trim_words( wp_strip_all_tags( $text ), 30, '…' );
	}

	/**
	 * Render a share bar.
	 *
	 * @param array $args {
	 *     @type string $context  inline|sidebar|block|shortcode.
	 *     @type array  $networks Network ids to use instead of the saved list.
	 *     @type string $title    Heading text (inline/block/shortcode).
	 *     @type array  $design   Design overrides.
	 *     @type int    $post_id  Post to share; defaults to the current post.
	 * }
	 * @return string HTML.
	 */
	public function render( array $args = array() ) {
		$s    = $this->settings->get();
		$args = wp_parse_args(
			$args,
			array(
				'context'  => 'inline',
				'networks' => null,
				'title'    => $s['placements']['inline']['title'],
				'design'   => array(),
				'post_id'  => null,
			)
		);

		$design = Settings::sanitize_design( array_merge( $s['design'], (array) $args['design'] ) );
		$data   = $this->share_data( $args['post_id'] );
		$items  = $this->items( $args['networks'], $s );
		if ( ! $items ) {
			return '';
		}

		$context = sanitize_key( $args['context'] );
		$sidebar = 'sidebar' === $context;
		$labels  = $design['labels'] && ! $sidebar && 'circle' !== $design['shape'];
		if ( 'tiles' === $design['style'] ) {
			$labels = ! $sidebar;
		}
		$visible = $sidebar ? 0 : (int) $s['visible_count'];
		$total   = $design['show_count'] && $data['post_id'] ? $this->analytics->post_total( $data['post_id'] ) : 0;

		$classes = array(
			'bss',
			'bss--' . $context,
			'bss--shape-' . $design['shape'],
			'bss--size-' . $design['size'],
			'bss--style-' . $design['style'],
			'bss--hover-' . $design['hover'],
			'bss--anim-' . $design['animation'],
			'bss--layout-' . $design['layout'],
			$labels ? 'bss--labels' : 'bss--icons',
		);
		if ( $sidebar ) {
			$classes[] = 'bss--side-' . $s['placements']['sidebar']['side'];
		}

		$mono = null;
		if ( 'mono' === $design['color_mode'] ) {
			$mono = '#232439';
		} elseif ( 'custom' === $design['color_mode'] ) {
			$mono = Color::accessible( $design['custom_color'] );
		}

		$this->assets->need();

		$attrs = array(
			'class'         => implode( ' ', $classes ),
			'data-bss'      => '',
			'data-bss-post' => $data['post_id'],
			'data-bss-url'  => $data['url'],
			'data-bss-text' => $data['title'],
		);
		if ( $sidebar ) {
			$attrs['data-bss-offset']     = (int) $s['placements']['sidebar']['offset'];
			$attrs['data-bss-hide-below'] = (int) $s['placements']['sidebar']['hide_below'];
			$attrs['data-bss-no-overlap'] = $s['placements']['sidebar']['no_overlap'] ? '1' : '0';
		}

		$html = $sidebar
			? '<aside aria-label="' . esc_attr__( 'Share this article', 'brigade-social-share' ) . '"' . $this->attrs( $attrs ) . '>'
			: '<div' . $this->attrs( $attrs ) . '>';

		if ( $sidebar ) {
			if ( $s['placements']['sidebar']['show_total'] && $total ) {
				$html .= '<div class="bss__total-box"><span class="bss__total-num" data-bss-count="' . esc_attr( $total ) . '">' . esc_html( self::short_number( $total ) ) . '</span><span class="bss__total-label">' . esc_html__( 'Shares', 'brigade-social-share' ) . '</span></div>';
			}
		} elseif ( '' !== $args['title'] || $total ) {
			$html .= '<div class="bss__head">';
			if ( '' !== $args['title'] ) {
				$html .= '<span class="bss__title">' . esc_html( $args['title'] ) . '</span>';
			}
			if ( $total ) {
				/* translators: %s: formatted share count, e.g. 1.2K */
				$html .= '<span class="bss__total">· <span data-bss-count="' . esc_attr( $total ) . '">' . esc_html( self::short_number( $total ) ) . '</span> ' . esc_html( _n( 'share', 'shares', $total, 'brigade-social-share' ) ) . '</span>';
			}
			$html .= '</div>';
		}

		$html .= '<ul class="bss__list">';
		$i     = 0;
		foreach ( $items as $item ) {
			$overflow = $visible > 0 && $i >= $visible;
			$html    .= $this->button( $item, $data, $labels, $mono, $overflow, $i );
			$i++;
		}

		$has_overflow = $visible > 0 && count( $items ) > $visible;
		if ( ! $sidebar && ( $has_overflow || $design['native_share'] ) ) {
			++self::$sheet_id;
			$li_class = 'bss__item bss__item--more' . ( $has_overflow ? '' : ' bss__item--native-only' );
			$html    .= '<li class="' . esc_attr( $li_class ) . '" style="--bss-i:' . (int) $i . '"><button type="button" class="bss__btn bss__btn--more" data-bss-more="' . ( $has_overflow ? 'sheet' : 'native' ) . '" data-bss-native="' . ( $design['native_share'] ? '1' : '0' ) . '" aria-haspopup="dialog" aria-label="' . esc_attr__( 'More ways to share', 'brigade-social-share' ) . '" style="--bss-c:#6d7174">'
				. '<span class="bss__icon" aria-hidden="true">' . self::svg( 'more' ) . '</span>'
				. ( $labels ? '<span class="bss__label">' . esc_html__( 'More', 'brigade-social-share' ) . '</span>' : '' )
				. '</button></li>';
		}
		$html .= '</ul>';
		$html .= $sidebar ? '</aside>' : '</div>';

		/**
		 * Filter the rendered share bar.
		 *
		 * @param string $html    Markup.
		 * @param array  $args    Render arguments.
		 * @param array  $design  Resolved design.
		 */
		return apply_filters( 'brigade_share_render', $html, $args, $design );
	}

	/**
	 * Resolve the ordered list of network rows to show.
	 */
	private function items( $override, array $s ) {
		$rows = array();
		if ( is_array( $override ) ) {
			foreach ( $override as $id ) {
				$rows[] = array( 'id' => $id, 'label' => '', 'device' => 'all' );
			}
		} else {
			$rows = $s['networks'];
		}
		$items = array();
		foreach ( $rows as $row ) {
			$net = $this->networks->get( $row['id'] );
			if ( ! $net ) {
				continue;
			}
			$net['label_text'] = '' !== $row['label'] ? $row['label'] : $net['label'];
			$net['device']     = $row['device'];
			$items[]           = $net;
		}
		return $items;
	}

	private function button( array $net, array $data, $labels, $mono, $overflow, $index ) {
		$color = $mono ? $mono : $net['color'];
		$li    = 'bss__item';
		if ( 'all' !== $net['device'] ) {
			$li .= ' bss__item--' . $net['device'];
		}
		if ( $overflow ) {
			$li .= ' bss__item--overflow';
		}
		if ( 'native' === $net['kind'] ) {
			$li .= ' bss__item--native';
		}

		$icon  = '<span class="bss__icon" aria-hidden="true">' . $this->icon( $net ) . '</span>';
		$label = $labels ? '<span class="bss__label">' . esc_html( $net['label_text'] ) . '</span>' : '';
		$base  = array(
			'class'         => 'bss__btn bss__btn--' . $net['id'],
			'data-bss-net'  => $net['id'],
			'data-bss-kind' => $net['kind'],
			'data-bss-name' => $net['name'],
			'style'         => '--bss-c:' . $color,
		);

		if ( 'link' === $net['kind'] ) {
			$tpl = $net['url'];
			$d   = $data;
			if ( 'x' === $net['id'] && '' !== $data['tweet'] ) {
				$d['title'] = $data['tweet'];
			}
			if ( 'pinterest' === $net['id'] ) {
				$d['image'] = $data['pin'];
			}
			$href   = Networks::build_url( $tpl, $d );
			$opens  = $net['opens'];
			$new    = 'same' !== $opens;
			$aria   = $new
				/* translators: %s: network name */
				? sprintf( __( 'Share on %s (opens in new window)', 'brigade-social-share' ), $net['name'] )
				/* translators: %s: network name */
				: sprintf( __( 'Share by %s', 'brigade-social-share' ), $net['name'] );
			$attrs  = array_merge(
				$base,
				array(
					'href'           => $href,
					'aria-label'     => $aria,
					'rel'            => 'noopener noreferrer nofollow',
					'data-bss-opens' => $opens,
				)
			);
			if ( $new ) {
				$attrs['target'] = '_blank';
			}
			$el = '<a' . $this->attrs( $attrs, array( 'href' ) ) . '>' . $icon . $label . '</a>';
		} else {
			$aria = array(
				'copy'     => __( 'Copy link', 'brigade-social-share' ),
				'print'    => __( 'Print this page', 'brigade-social-share' ),
				'native'   => __( 'Share with an app on this device', 'brigade-social-share' ),
				/* translators: %s: network name */
				'mastodon' => sprintf( __( 'Share on %s (opens in new window)', 'brigade-social-share' ), $net['name'] ),
			);
			$attrs = array_merge(
				$base,
				array(
					'type'       => 'button',
					'aria-label' => isset( $aria[ $net['kind'] ] ) ? $aria[ $net['kind'] ] : $net['name'],
				)
			);
			if ( 'mastodon' === $net['kind'] ) {
				$attrs['data-bss-path'] = Networks::build_url( $net['url'], $data );
			}
			$el = '<button' . $this->attrs( $attrs ) . '>' . $icon . $label . '</button>';
		}

		return '<li class="' . esc_attr( $li ) . '" style="--bss-i:' . (int) $index . '">' . $el . '</li>';
	}

	private function icon( array $net ) {
		if ( ! empty( $net['icon'] ) && 'svg' === $net['icon']['type'] && ! empty( $net['icon']['paths'] ) ) {
			$paths = '';
			foreach ( $net['icon']['paths'] as $d ) {
				$paths .= '<path d="' . esc_attr( $d ) . '"/>';
			}
			return '<svg viewBox="' . esc_attr( $net['icon']['viewBox'] ) . '" width="1em" height="1em" fill="currentColor" focusable="false">' . $paths . '</svg>';
		}
		if ( in_array( $net['kind'], array( 'copy', 'print', 'native' ), true ) || 'email' === $net['id'] ) {
			return self::svg( 'email' === $net['id'] ? 'email' : $net['kind'] );
		}
		return '<span class="bss__glyph">' . esc_html( $net['glyph'] ) . '</span>';
	}

	/**
	 * Icon reference into the sprite printed once per page by Assets.
	 */
	public static function svg( $name ) {
		return '<svg width="1em" height="1em" focusable="false"><use href="#bss-i-' . esc_attr( $name ) . '"></use></svg>';
	}

	public static function short_number( $n ) {
		$n = (int) $n;
		if ( $n >= 1000000 ) {
			return rtrim( rtrim( number_format_i18n( $n / 1000000, 1 ), '0' ), '.,' ) . 'M';
		}
		if ( $n >= 1000 ) {
			return rtrim( rtrim( number_format_i18n( $n / 1000, 1 ), '0' ), '.,' ) . 'K';
		}
		return number_format_i18n( $n );
	}

	/**
	 * Build an attribute string. Values in $urls are escaped with esc_url.
	 */
	private function attrs( array $attrs, array $urls = array() ) {
		$out = '';
		foreach ( $attrs as $key => $value ) {
			if ( in_array( $key, $urls, true ) ) {
				$value = esc_url( $value, array( 'http', 'https', 'mailto', 'sms', 'tel' ) );
			} else {
				$value = esc_attr( (string) $value );
			}
			$out .= ( 'data-bss' === $key && '' === $value ) ? ' data-bss' : ' ' . $key . '="' . $value . '"';
		}
		return $out;
	}
}
