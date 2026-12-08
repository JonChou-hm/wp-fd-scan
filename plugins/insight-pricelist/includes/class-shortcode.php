<?php
/**
 * Front-end shortcode.
 *
 * @package InsightPricelist
 */

namespace InsightPricelist;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Shortcode {
	public static function register_assets() {
		wp_register_style(
			'insight-pricelist',
			IPLST_URL . 'assets/css/frontend.css',
			array(),
			IPLST_VERSION
		);
	}

	public static function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'id' => '',
			),
			$atts,
			'insight_pricelist'
		);
		$id = trim( (string) $atts['id'] );
		if ( '' === $id ) {
			return self::notice( __( 'Add the id of a price list to the shortcode.', 'insight-pricelist' ) );
		}

		$post = self::find( $id );
		if ( ! $post ) {
			return self::notice( __( 'Price list not found.', 'insight-pricelist' ) );
		}
		if ( 'publish' !== $post->post_status && ! current_user_can( 'edit_post', $post->ID ) ) {
			return '';
		}

		$data = Data::get( $post->ID );
		$html = self::html( $post, $data );
		if ( false === strpos( $html, 'id="iplst-' ) ) {
			return $html;
		}
		self::enqueue();
		return $html;
	}

	private static function find( $id ) {
		if ( ctype_digit( $id ) ) {
			$post = get_post( (int) $id );
			if ( $post instanceof \WP_Post && Data::POST_TYPE === $post->post_type ) {
				return $post;
			}
			return null;
		}

		$posts = get_posts(
			array(
				'name'             => sanitize_title( $id ),
				'post_type'        => Data::POST_TYPE,
				'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'numberposts'      => 1,
			)
		);
		return $posts ? $posts[0] : null;
	}

	private static function enqueue() {
		if ( ! wp_style_is( 'insight-pricelist', 'registered' ) ) {
			self::register_assets();
		}
		if ( wp_style_is( 'insight-pricelist', 'done' ) ) {
			return;
		}
		wp_enqueue_style( 'insight-pricelist' );
		if ( did_action( 'wp_print_styles' ) ) {
			wp_print_styles( 'insight-pricelist' );
		}
	}

	private static function notice( $message ) {
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		return '<p class="iplst-missing">' . esc_html( $message ) . '</p>';
	}

	private static function html( \WP_Post $post, array $data ) {
		$sections = array();
		foreach ( $data['sections'] as $section ) {
			if ( self::section_visible( $section ) ) {
				$sections[] = $section;
			}
		}
		$show_title = ! empty( $data['show_title'] ) && '' !== get_the_title( $post );
		if ( ! $sections && ! $show_title ) {
			return self::notice( __( 'This price list has no sections yet.', 'insight-pricelist' ) );
		}

		$layout  = 'two' === $data['layout'] ? 'two' : 'one';
		$line    = in_array( $data['line'], array( 'none', 'under', 'between' ), true ) ? $data['line'] : 'under';
		$width   = Data::width( isset( $data['width'] ) ? $data['width'] : 'container' );
		$classes = array( 'iplst', 'iplst--' . $layout, 'iplst--line-' . $line );
		if ( 'container' !== $width ) {
			$classes[] = 'iplst--width-' . $width;
		}
		if ( '' !== $data['wrapper_class'] ) {
			$classes = array_merge( $classes, preg_split( '/\s+/', $data['wrapper_class'] ) );
		}

		$html = '<div id="iplst-' . (int) $post->ID . '" class="' . esc_attr( implode( ' ', $classes ) ) . '"';
		if ( ! empty( $data['line_color'] ) ) {
			$html .= ' style="' . esc_attr( '--iplst-line:' . $data['line_color'] ) . '"';
		}
		$html .= '>';
		if ( $show_title ) {
			$html .= self::piece( 'h2', 'iplst__list-name', $data['styles']['list_name'], get_the_title( $post ) );
		}
		foreach ( $sections as $section ) {
			$html .= self::section( $section, $data );
		}
		$html .= '</div>';
		return $html;
	}

	private static function section( array $section, array $data ) {
		$html = '<section class="iplst__section">';
		if ( '' !== $section['name'] ) {
			$html .= self::piece( 'h3', 'iplst__section-name', $data['styles']['section_name'], $section['name'] );
		}
		if ( '' !== $section['slogan'] ) {
			$html .= self::piece( 'p', 'iplst__slogan', $data['styles']['slogan'], $section['slogan'] );
		}
		$items = array();
		foreach ( $section['items'] as $item ) {
			if ( self::item_visible( $item ) ) {
				$items[] = $item;
			}
		}
		if ( $items ) {
			$html .= '<ul class="iplst__items">';
			foreach ( $items as $item ) {
				$html .= self::item( $item, $data );
			}
			$html .= '</ul>';
		}
		$html .= '</section>';
		return $html;
	}

	private static function item( array $item, array $data ) {
		$price = Data::format_price( $item['price'], $data['currency'], $data['currency_position'] );
		$html  = '<li class="iplst__item"><div class="iplst__row">';
		if ( '' !== $item['name'] ) {
			$html .= self::piece( 'span', 'iplst__name', $data['styles']['product_name'], $item['name'] );
		}
		if ( 'between' === $data['line'] && '' !== $item['name'] && '' !== $price ) {
			$html .= '<span class="iplst__leader" aria-hidden="true"></span>';
		}
		if ( '' !== $price ) {
			$html .= self::piece( 'span', 'iplst__price', $data['styles']['price'], $price );
		}
		$html .= '</div>';
		if ( '' !== $item['description'] ) {
			$html .= self::piece( 'p', 'iplst__desc', $data['styles']['description'], $item['description'], true );
		}
		$html .= '</li>';
		return $html;
	}

	private static function piece( $tag, $class, array $style, $text, $multiline = false ) {
		$classes = trim( $class . ' ' . ( isset( $style['class'] ) ? $style['class'] : '' ) );
		$attr    = Data::style_attr( $style );
		$html    = '<' . $tag . ' class="' . esc_attr( $classes ) . '"';
		if ( '' !== $attr ) {
			$html .= ' style="' . esc_attr( $attr ) . '"';
		}
		$html .= '>';
		if ( $multiline ) {
			$html .= nl2br( esc_html( $text ), false );
		} else {
			$html .= esc_html( $text );
		}
		$html .= '</' . $tag . '>';
		return $html;
	}

	private static function section_visible( array $section ) {
		if ( '' !== trim( (string) $section['name'] ) || '' !== trim( (string) $section['slogan'] ) ) {
			return true;
		}
		foreach ( $section['items'] as $item ) {
			if ( self::item_visible( $item ) ) {
				return true;
			}
		}
		return false;
	}

	private static function item_visible( array $item ) {
		return '' !== trim( (string) $item['name'] ) || '' !== trim( (string) $item['description'] ) || '' !== trim( (string) $item['price'] );
	}
}
