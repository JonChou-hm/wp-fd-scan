<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Forms {

	const ATTRIBUTE = 'data-searchdesk';

	const TAKE_OVER = 'data-searchdesk-takeover';

	const ELEMENTOR_SELECTOR = '.elementor-widget-search input.e-search-input,input.elementor-search-form__input';

	private static $counter = 0;

	public static function init() {
		add_shortcode( 'search_desk', array( __CLASS__, 'shortcode' ) );
		if ( Settings::get( 'attach_core' ) ) {
			add_filter( 'render_block_core/search', array( __CLASS__, 'core_block' ), 10, 1 );
		}
		if ( Settings::get( 'attach_wc' ) ) {
			add_filter( 'render_block_woocommerce/product-search', array( __CLASS__, 'product_block' ), 10, 1 );
		}
		if ( Settings::get( 'attach_theme' ) ) {
			add_filter( 'get_search_form', array( __CLASS__, 'theme_form' ), 20, 1 );
			add_filter( 'get_product_search_form', array( __CLASS__, 'product_form' ), 20, 1 );
		}
		if ( Settings::get( 'attach_elementor' ) ) {
			add_filter( 'elementor/widget/render_content', array( __CLASS__, 'elementor_widget' ), 10, 2 );
		}
	}

	public static function register_block() {
		wp_register_script(
			'search-desk-block-editor',
			SEARCH_DESK_URL . 'assets/js/block-editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
			SEARCH_DESK_VERSION,
			true
		);
		wp_set_script_translations( 'search-desk-block-editor', 'search-desk' );
		register_block_type( SEARCH_DESK_PATH . 'blocks/search' );
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'placeholder' => '',
				'label'       => '',
				'button'      => 'yes',
				'show_label'  => 'no',
			),
			is_array( $atts ) ? $atts : array(),
			'search_desk'
		);
		return self::render(
			array(
				'placeholder' => $atts['placeholder'],
				'label'       => $atts['label'],
				'showButton'  => 'no' !== $atts['button'],
				'showLabel'   => 'yes' === $atts['show_label'],
			)
		);
	}

	public static function render( array $attributes ) {
		$label       = isset( $attributes['label'] ) && is_string( $attributes['label'] ) && '' !== trim( $attributes['label'] ) ? $attributes['label'] : __( 'Search products', 'search-desk' );
		$placeholder = isset( $attributes['placeholder'] ) && is_string( $attributes['placeholder'] ) && '' !== trim( $attributes['placeholder'] ) ? $attributes['placeholder'] : __( 'Search products…', 'search-desk' );
		$button      = ! isset( $attributes['showButton'] ) || ! empty( $attributes['showButton'] );
		$show_label  = ! empty( $attributes['showLabel'] );
		$width       = isset( $attributes['width'] ) ? max( 0, min( 100, (int) $attributes['width'] ) ) : 0;
		$id          = 'searchdesk-input-' . ( ++self::$counter ) . '-' . substr( md5( uniqid( '', true ) ), 0, 4 );
		if ( Plugin::storefront_on() && Settings::get( 'suggestions' ) ) {
			Assets::enqueue();
		} else {
			wp_enqueue_style( Assets::HANDLE, SEARCH_DESK_URL . 'assets/css/search-desk.css', array(), SEARCH_DESK_VERSION );
		}
		$html  = '<form role="search" method="get" class="searchdesk-form wp-block-search' . ( $button ? ' wp-block-search__button-outside wp-block-search__text-button' : ' wp-block-search__no-button' ) . '" action="' . esc_url( home_url( '/' ) ) . '"' . ( $width ? ' style="width:' . (int) $width . '%"' : '' ) . '>';
		$html .= '<label class="searchdesk-label wp-block-search__label' . ( $show_label ? '' : ' is-hidden' ) . '" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		$html .= '<div class="searchdesk-field wp-block-search__inside-wrapper"><input type="search" id="' . esc_attr( $id ) . '" class="searchdesk-input wp-block-search__input" name="s" value="' . esc_attr( get_search_query() ) . '" placeholder="' . esc_attr( $placeholder ) . '" autocomplete="off" inputmode="search" enterkeyhint="search"' . ( Plugin::storefront_on() && Settings::get( 'suggestions' ) ? ' ' . self::ATTRIBUTE . '="1"' : '' ) . '>';
		$html .= '<input type="hidden" name="post_type" value="product">';
		if ( $button ) {
			$html .= '<button type="submit" class="searchdesk-button wp-block-search__button wp-element-button">' . esc_html__( 'Search', 'search-desk' ) . '</button>';
		}
		return $html . '</div></form>';
	}

	public static function allowed_html() {
		return array(
			'div'    => array(
				'id'    => true,
				'class' => true,
				'style' => true,
			),
			'form'   => array(
				'role'   => true,
				'method' => true,
				'class'  => true,
				'action' => true,
				'style'  => true,
			),
			'label'  => array(
				'class' => true,
				'for'   => true,
			),
			'input'  => array(
				'type'            => true,
				'id'              => true,
				'class'           => true,
				'name'            => true,
				'value'           => true,
				'placeholder'     => true,
				'autocomplete'    => true,
				'inputmode'       => true,
				'enterkeyhint'    => true,
				'data-searchdesk' => true,
			),
			'button' => array(
				'type'  => true,
				'class' => true,
			),
		);
	}

	public static function core_block( $html ) {
		return self::mark( $html, (bool) Settings::get( 'results_products_only' ) );
	}

	public static function product_block( $html ) {
		return self::mark( $html, false );
	}

	public static function theme_form( $html ) {
		return self::mark( $html, (bool) Settings::get( 'results_products_only' ) );
	}

	public static function product_form( $html ) {
		return self::mark( $html, false );
	}

	public static function elementor_widget( $html, $widget = null ) {
		$name = is_object( $widget ) && method_exists( $widget, 'get_name' ) ? (string) $widget->get_name() : '';
		if ( ! in_array( $name, array( 'search-form', 'search', 'e-search' ), true ) && false === strpos( (string) $html, 'e-search-input' ) && false === strpos( (string) $html, 'elementor-search-form__input' ) ) {
			return $html;
		}
		return self::mark( $html, false, true );
	}

	public static function mark( $html, $add_product_type, $take_over = false ) {
		if ( ! is_string( $html ) || '' === $html || ! Plugin::storefront_on() || ! Settings::get( 'suggestions' ) || is_admin() || ! class_exists( '\WP_HTML_Tag_Processor' ) ) {
			return $html;
		}
		$tags   = new \WP_HTML_Tag_Processor( $html );
		$marked = false;
		while ( $tags->next_tag( array( 'tag_name' => 'input' ) ) ) {
			$type = strtolower( (string) $tags->get_attribute( 'type' ) );
			$name = (string) $tags->get_attribute( 'name' );
			if ( ( 'search' === $type || ( 's' === $name && in_array( $type, array( '', 'text' ), true ) ) ) && ( $take_over || null === $tags->get_attribute( 'role' ) ) ) {
				$tags->set_attribute( self::ATTRIBUTE, '1' );
				if ( $take_over ) {
					$tags->set_attribute( self::TAKE_OVER, '1' );
				}
				$marked = true;
				break;
			}
		}
		if ( ! $marked ) {
			return $html;
		}
		$html = $tags->get_updated_html();
		if ( $add_product_type && false === strpos( $html, 'name="post_type"' ) ) {
			$html = (string) preg_replace( '#</form>#i', '<input type="hidden" name="post_type" value="product"></form>', $html, 1 );
		}
		Assets::enqueue();
		return $html;
	}
}
