<?php
/**
 * Front end: arrow, label dialog, fiche link and credit.
 *
 * @package Labelpijl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class.
 */
class Labelpijl_Plugin {

	const META_REG   = '_labelpijl_reg';
	const META_GTIN  = '_labelpijl_gtin';
	const META_CLASS = '_labelpijl_class';
	const META_SCALE = '_labelpijl_scale';
	const OPTION     = 'labelpijl_settings';

	/**
	 * Singleton.
	 *
	 * @var Labelpijl_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the instance.
	 *
	 * @return Labelpijl_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hook up.
	 */
	private function __construct() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		if ( is_admin() ) {
			new Labelpijl_Admin();
		}
		$s = self::settings();
		add_action( 'woocommerce_single_product_summary', array( $this, 'single' ), (int) $s['single_priority'] );
		if ( $s['show_loop'] ) {
			add_action( 'woocommerce_after_shop_loop_item_title', array( $this, 'loop' ), 15 );
		}
		if ( $s['show_cart'] ) {
			add_filter( 'woocommerce_get_item_data', array( $this, 'cart_item' ), 10, 2 );
		}
		add_shortcode( 'labelpijl', array( $this, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'woocommerce_available_variation', array( $this, 'variation_data' ), 10, 3 );
	}

	/**
	 * Settings with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$defaults = array(
			'single_priority' => 11,
			'show_loop'       => 1,
			'show_cart'       => 1,
			'label_format'    => 'PNG',
			'fiche_lang'      => 'auto',
			'fallback_lang'   => 'EN',
		);
		$saved    = get_option( self::OPTION, array() );
		return array_merge( $defaults, is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Energy data for a product or variation, falling back to the parent.
	 *
	 * @param WC_Product|int $product Product.
	 * @return array|null reg, gtin, class, scale.
	 */
	public static function data( $product ) {
		$product = is_numeric( $product ) ? wc_get_product( $product ) : $product;
		if ( ! $product instanceof WC_Product ) {
			return null;
		}
		$ids = array( $product->get_id() );
		if ( $product->get_parent_id() ) {
			$ids[] = $product->get_parent_id();
		}
		$out = array(
			'reg'   => '',
			'gtin'  => '',
			'class' => '',
			'scale' => 'ag',
		);
		foreach ( array_reverse( $ids ) as $id ) {
			foreach ( array(
				'reg'   => self::META_REG,
				'gtin'  => self::META_GTIN,
				'class' => self::META_CLASS,
				'scale' => self::META_SCALE,
			) as $k => $meta ) {
				$v = get_post_meta( $id, $meta, true );
				if ( '' !== $v && false !== $v ) {
					$out[ $k ] = (string) $v;
				}
			}
		}
		if ( '' === $out['gtin'] && method_exists( $product, 'get_global_unique_id' ) ) {
			$out['gtin'] = Labelpijl_Eprel::sanitize_gtin( $product->get_global_unique_id() );
		}
		/**
		 * Filter the energy data for a product. Add-ons can fill in data here.
		 *
		 * @param array      $out     reg, gtin, class, scale.
		 * @param WC_Product $product Product.
		 */
		$out = apply_filters( 'labelpijl_product_data', $out, $product );
		if ( '' === $out['reg'] || ! Labelpijl_Eprel::valid_class( $out['scale'], $out['class'] ) ) {
			return null;
		}
		return $out;
	}

	/**
	 * Fiche language for the current visitor.
	 *
	 * @return string
	 */
	public static function fiche_lang() {
		$s = self::settings();
		if ( 'auto' !== $s['fiche_lang'] ) {
			return Labelpijl_Eprel::lang_from_locale( $s['fiche_lang'], $s['fallback_lang'] );
		}
		return Labelpijl_Eprel::lang_from_locale( determine_locale(), $s['fallback_lang'] );
	}

	/**
	 * Render the block for a product.
	 *
	 * @param WC_Product|int $product Product.
	 * @param string         $context single|loop|shortcode.
	 * @return string HTML.
	 */
	public static function render( $product, $context = 'single' ) {
		$d = self::data( $product );
		if ( ! $d ) {
			return '';
		}
		$s     = self::settings();
		$title = sprintf(
			/* translators: %s: energy efficiency class, for example A or A++ */
			__( 'Energy efficiency class %s. Open the energy label.', 'labelpijl' ),
			$d['class']
		);
		$label = Labelpijl_Eprel::label_url( $d['reg'], 'PDF' === $s['label_format'] ? 'PNG' : $s['label_format'] );
		$fiche = Labelpijl_Eprel::fiche_url( $d['reg'], self::fiche_lang() );
		$uid   = wp_unique_id( 'labelpijl-' );

		$svg = Labelpijl_Eprel::arrow_svg( $d['scale'], $d['class'], $title );

		$html  = '<div class="labelpijl labelpijl--' . esc_attr( $context ) . '">';
		$html .= '<button type="button" class="labelpijl-open" aria-haspopup="dialog" aria-controls="' . esc_attr( $uid ) . '" data-label="' . esc_url( $label ) . '">';
		$html .= wp_kses( $svg, self::svg_kses() ) . '<span class="screen-reader-text">' . esc_html( $title ) . '</span></button>';
		$html .= ' <a class="labelpijl-fiche" href="' . esc_url( $fiche ) . '" target="_blank" rel="noopener">' . esc_html__( 'Product information sheet', 'labelpijl' ) . '</a>';
		$html .= '<dialog id="' . esc_attr( $uid ) . '" class="labelpijl-dialog">';
		$html .= '<button type="button" class="labelpijl-close" aria-label="' . esc_attr__( 'Close', 'labelpijl' ) . '">&times;</button>';
		$html .= '<img class="labelpijl-img" alt="' . esc_attr(
			sprintf(
				/* translators: %s: energy efficiency class */
				__( 'EU energy label, class %s', 'labelpijl' ),
				$d['class']
			)
		) . '" src="" width="300" height="600" decoding="async">';
		$html .= '<p class="labelpijl-links"><a href="' . esc_url( $fiche ) . '" target="_blank" rel="noopener">' . esc_html__( 'Product information sheet', 'labelpijl' ) . '</a> &middot; <a href="' . esc_url( Labelpijl_Eprel::product_url( $d['reg'] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View in the EU product registry', 'labelpijl' ) . '</a></p>';
		$html .= '<p class="labelpijl-credit">' . wp_kses(
			sprintf(
				/* translators: %s: link to the European Product Registry for Energy Labelling */
				__( 'Label and product information sheet: %s, European Commission.', 'labelpijl' ),
				'<a href="https://eprel.ec.europa.eu/" target="_blank" rel="noopener">' . esc_html__( 'European Product Registry for Energy Labelling (EPREL)', 'labelpijl' ) . '</a>'
			),
			array(
				'a' => array(
					'href'   => array(),
					'target' => array(),
					'rel'    => array(),
				),
			)
		) . '</p>';
		$html .= '</dialog></div>';
		return $html;
	}

	/**
	 * Allowed SVG tags for wp_kses.
	 *
	 * @return array
	 */
	public static function svg_kses() {
		$common = array(
			'x'            => true,
			'y'            => true,
			'fill'         => true,
			'stroke'       => true,
			'stroke-width' => true,
			'font-size'    => true,
			'font-family'  => true,
			'font-weight'  => true,
			'text-anchor'  => true,
			'width'        => true,
			'height'       => true,
			'd'            => true,
		);
		return array(
			'svg'   => array(
				'class'   => true,
				'xmlns'   => true,
				'role'    => true,
				'width'   => true,
				'height'  => true,
				'viewbox' => true,
			),
			'title' => array(),
			'rect'  => $common,
			'text'  => $common,
			'path'  => $common,
		);
	}

	/**
	 * Single product hook.
	 */
	public function single() {
		global $product;
		echo self::render( $product, 'single' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render() escapes every part.
	}

	/**
	 * Shop loop hook.
	 */
	public function loop() {
		global $product;
		echo self::render( $product, 'loop' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render() escapes every part.
	}

	/**
	 * Shortcode [labelpijl id="123"].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'labelpijl' );
		$id   = absint( $atts['id'] ) ? absint( $atts['id'] ) : get_the_ID();
		return self::render( (int) $id, 'shortcode' );
	}

	/**
	 * Show the class in the cart and checkout.
	 *
	 * @param array $item_data Item data.
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	public function cart_item( $item_data, $cart_item ) {
		$d = isset( $cart_item['data'] ) ? self::data( $cart_item['data'] ) : null;
		if ( $d ) {
			$item_data[] = array(
				'key'   => __( 'Energy class', 'labelpijl' ),
				'value' => $d['class'],
			);
		}
		return $item_data;
	}

	/**
	 * Pass variation label markup to the variation form.
	 *
	 * @param array                $data      Data.
	 * @param WC_Product           $parent_product Parent.
	 * @param WC_Product_Variation $variation Variation.
	 * @return array
	 */
	public function variation_data( $data, $parent_product, $variation ) {
		$data['labelpijl_html'] = self::render( $variation, 'variation' );
		return $data;
	}

	/**
	 * Front-end assets (only on WooCommerce pages or where the shortcode is used).
	 */
	public function assets() {
		wp_register_style( 'labelpijl', plugins_url( 'assets/labelpijl.css', LABELPIJL_FILE ), array(), LABELPIJL_VERSION );
		wp_register_script( 'labelpijl', plugins_url( 'assets/labelpijl.js', LABELPIJL_FILE ), array(), LABELPIJL_VERSION, array( 'in_footer' => true ) );
		$post = get_post();
		if ( is_woocommerce() || is_cart() || ( $post && has_shortcode( $post->post_content, 'labelpijl' ) ) ) {
			wp_enqueue_style( 'labelpijl' );
			wp_enqueue_script( 'labelpijl' );
		}
	}
}
