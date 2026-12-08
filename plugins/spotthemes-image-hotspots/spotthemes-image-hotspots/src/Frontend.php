<?php
/**
 * Front-end output: [spotthemes_hotspots id="123"] and the block.
 * Without JavaScript, dots are links to a numbered list of cards under the image.
 *
 * @package SpotThemes\Hotspots
 */

namespace SpotThemes\Hotspots;

defined( 'ABSPATH' ) || exit;

final class Frontend {

	/** @var int */
	private static $n = 0;

	public static function boot() {
		add_action( 'init', array( __CLASS__, 'register_assets' ) );
		add_shortcode( 'spotthemes_hotspots', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_early' ) );
	}

	public static function register_assets() {
		wp_register_style( 'spotthemes-image-hotspots', SPOTTHEMES_HS_URL . 'assets/css/front.css', array(), SPOTTHEMES_HS_VERSION );
		wp_register_script(
			'spotthemes-image-hotspots',
			SPOTTHEMES_HS_URL . 'assets/js/front.js',
			array(),
			SPOTTHEMES_HS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	public static function maybe_enqueue_early() {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_post();
		if ( $post && ( has_shortcode( $post->post_content, 'spotthemes_hotspots' ) || has_block( 'spotthemes/hotspots', $post ) ) ) {
			wp_enqueue_style( 'spotthemes-image-hotspots' );
		}
	}

	public static function enqueue() {
		wp_enqueue_style( 'spotthemes-image-hotspots' );
		wp_enqueue_script( 'spotthemes-image-hotspots' );
		do_action( 'spotthemes_hs_enqueue' );
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'spotthemes_hotspots' );
		return self::render( (int) $atts['id'] );
	}

	/**
	 * @param int    $id    Hotspot image post ID.
	 * @param string $extra Extra class for the figure (block alignment).
	 */
	public static function render( $id, $extra = '' ) {
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || Plugin::CPT !== $post->post_type ) {
			return current_user_can( 'edit_posts' ) ? '<p class="spotthemes-hs-note">' . esc_html__( 'Hotspot image not found. Pick one in the block settings.', 'spotthemes-image-hotspots' ) . '</p>' : '';
		}
		if ( 'publish' !== $post->post_status && ! current_user_can( 'edit_post', $post->ID ) ) {
			return '';
		}
		$d = Data::get( $post->ID );
		if ( ! $d['image_id'] ) {
			return current_user_can( 'edit_post', $post->ID ) ? '<p class="spotthemes-hs-note">' . esc_html__( 'This hotspot image has no picture yet.', 'spotthemes-image-hotspots' ) . '</p>' : '';
		}
		self::enqueue();
		++self::$n;
		$uid  = 'spotthemes-hs-' . (int) $post->ID . '-' . self::$n;
		$set  = Settings::get();
		$cls  = array( 'spotthemes-hs', 'spotthemes-t-' . sanitize_html_class( $d['theme'] ) );
		if ( 'theme' === $set['font'] ) {
			$cls[] = 'spotthemes-tf';
		}
		if ( '' !== $extra ) {
			$cls[] = sanitize_html_class( $extra );
		}
		$total = count( $d['spots'] );
		$i18n  = array(
			'close' => __( 'Close', 'spotthemes-image-hotspots' ),
			/* translators: 1: dot number, 2: total dots */
			'of'    => __( '%1$s of %2$s', 'spotthemes-image-hotspots' ),
		);

		$img = wp_get_attachment_image(
			$d['image_id'],
			'large',
			false,
			array(
				'class'    => 'spotthemes-hs-img',
				'sizes'    => '(max-width: 1100px) 100vw, 1100px',
				'decoding' => 'async',
			)
		);

		$cls = (array) apply_filters( 'spotthemes_hs_classes', $cls, $d );

		// Image + dots live in their own box, so dot positions never change when the card opens below (phones).
		$stage = '<div class="spotthemes-hs-stage"><div class="spotthemes-hs-pic">' . $img;
		foreach ( $d['spots'] as $i => $s ) {
			$label  = '' !== $s['title'] ? $s['title'] : sprintf( $i18n['of'], $i + 1, $total );
			// Add-ons may add attributes to a dot. They return escaped HTML.
			$extra  = self::dot_attrs( (string) apply_filters( 'spotthemes_hs_dot_attrs', '', $s, $i, $d ) );
			$stage .= '<a class="spotthemes-hs-dot" href="#' . esc_attr( $uid . '-' . $i ) . '" style="left:' . esc_attr( $s['x'] ) . '%;top:' . esc_attr( $s['y'] ) . '%" data-i="' . (int) $i . '" aria-label="' . esc_attr( $label ) . '" aria-expanded="false" role="button"' . $extra . '><span class="spotthemes-hs-n" aria-hidden="true">' . esc_html( str_pad( (string) ( $i + 1 ), 2, '0', STR_PAD_LEFT ) ) . '</span></a>';
		}
		// Add-ons may add parts inside the picture and on the stage. They return escaped HTML.
		$stage .= self::kses( apply_filters( 'spotthemes_hs_pic_html', '', $d, $uid ) );
		$stage .= '</div><div class="spotthemes-hs-card" role="dialog" hidden></div>' . self::kses( apply_filters( 'spotthemes_hs_stage_html', '', $d, $uid ) ) . '</div>';

		$list = '<ol class="spotthemes-hs-list">';
		foreach ( $d['spots'] as $i => $s ) {
			$list .= '<li id="' . esc_attr( $uid . '-' . $i ) . '" class="spotthemes-hs-item">' . self::card( $s, $i, $total, $i18n ) . '</li>';
		}
		$list .= '</ol>';

		$out = '<figure class="' . esc_attr( implode( ' ', $cls ) ) . '" id="' . esc_attr( $uid ) . '" data-spotthemes-hs="' . esc_attr( wp_json_encode( $i18n ) ) . '">';

		// Add-ons may arrange the parts differently. They return escaped HTML.
		$parts  = array(
			'stage' => $stage,
			'list'  => $list,
			'uid'   => $uid,
			'total' => $total,
			'title' => get_the_title( $post ),
		);
		$custom = self::kses( apply_filters( 'spotthemes_hs_html', '', $parts, $d, $post ) );
		if ( '' !== $custom ) {
			return $out . $custom . '</figure>';
		}

		return $out . $stage . $list . '</figure>';
	}

	/** Card body: title, text, link. Add-ons may replace it with a card of their own. */
	public static function card( array $s, $i, $total, array $i18n ) {
		$custom = self::kses( apply_filters( 'spotthemes_hs_card_html', '', $s, $i, $total ) );
		if ( '' !== $custom ) {
			return $custom;
		}
		$h  = '<div class="spotthemes-hs-c spotthemes-hs-i">';
		$h .= '<div class="spotthemes-hs-h">' . esc_html( '' !== $s['title'] ? $s['title'] : sprintf( $i18n['of'], $i + 1, $total ) ) . '</div>';
		if ( '' !== $s['html'] ) {
			$h .= '<div class="spotthemes-hs-m">' . wp_kses_post( $s['html'] ) . '</div>';
		}
		if ( '' !== $s['url'] ) {
			$h .= '<a class="spotthemes-hs-go" href="' . esc_url( $s['url'] ) . '">' . esc_html__( 'View', 'spotthemes-image-hotspots' ) . ' <span aria-hidden="true">&rarr;</span></a>';
		}
		return $h . '</div>';
	}

	/** HTML that add-ons return through the filters above, escaped here before it is printed. */
	public static function kses( $html ) {
		$html = (string) $html;
		return '' === $html ? '' : wp_kses( $html, self::allowed_html() );
	}

	/** Extra attributes an add-on puts on a dot: only data-* and hidden are kept. */
	private static function dot_attrs( $attrs ) {
		if ( '' === trim( $attrs ) ) {
			return '';
		}
		$tag = wp_kses(
			'<a' . $attrs . '>',
			array(
				'a' => array(
					'data-*' => true,
					'hidden' => true,
				),
			)
		);
		return 0 === strpos( $tag, '<a' ) ? rtrim( substr( $tag, 2 ), '>' ) : '';
	}

	/** Tags allowed in add-on HTML: post HTML plus form parts and simple SVG shapes. */
	public static function allowed_html() {
		static $a = null;
		if ( null !== $a ) {
			return $a;
		}
		$g = array(
			'class'            => true,
			'id'               => true,
			'hidden'           => true,
			'style'            => true,
			'role'             => true,
			'tabindex'         => true,
			'title'            => true,
			'aria-label'       => true,
			'aria-labelledby'  => true,
			'aria-describedby' => true,
			'aria-hidden'      => true,
			'aria-expanded'    => true,
			'aria-controls'    => true,
			'aria-live'        => true,
			'aria-pressed'     => true,
			'aria-current'     => true,
			'data-*'           => true,
		);
		$a = wp_kses_allowed_html( 'post' );
		$f = array(
			'form'     => array( 'action', 'method', 'enctype' ),
			'input'    => array( 'type', 'name', 'value', 'min', 'max', 'step', 'checked', 'placeholder', 'disabled', 'readonly', 'inputmode', 'autocomplete' ),
			'select'   => array( 'name', 'disabled' ),
			'option'   => array( 'value', 'selected', 'disabled' ),
			'button'   => array( 'type', 'name', 'value', 'disabled' ),
			'label'    => array( 'for' ),
			'img'      => array( 'srcset', 'sizes', 'decoding', 'loading', 'fetchpriority' ),
			'template' => array(),
			'svg'      => array( 'viewbox', 'xmlns', 'width', 'height', 'preserveaspectratio', 'focusable', 'fill', 'stroke' ),
			'g'        => array( 'fill', 'stroke', 'transform' ),
			'path'     => array( 'd', 'fill', 'stroke', 'stroke-width', 'transform' ),
			'rect'     => array( 'x', 'y', 'width', 'height', 'rx', 'ry', 'fill', 'stroke', 'stroke-width', 'transform' ),
			'polygon'  => array( 'points', 'fill', 'stroke', 'stroke-width', 'transform' ),
			'polyline' => array( 'points', 'fill', 'stroke', 'stroke-width', 'transform' ),
			'circle'   => array( 'cx', 'cy', 'r', 'fill', 'stroke', 'stroke-width', 'transform' ),
			'ellipse'  => array( 'cx', 'cy', 'rx', 'ry', 'fill', 'stroke', 'stroke-width', 'transform' ),
			'line'     => array( 'x1', 'y1', 'x2', 'y2', 'stroke', 'stroke-width', 'transform' ),
		);
		foreach ( $f as $t => $at ) {
			$a[ $t ] = array_merge( isset( $a[ $t ] ) ? $a[ $t ] : array(), $g, array_fill_keys( $at, true ) );
		}
		$a = (array) apply_filters( 'spotthemes_hs_allowed_html', $a );
		return $a;
	}
}
