<?php
/**
 * Core: option handling, data definitions, front-end assets and shortcode.
 *
 * @package Vivicon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
final class Vivicon {

	/**
	 * Option name used to store all settings.
	 */
	const OPTION = 'vivicon_options';

	/**
	 * Maximum number of rules stored.
	 */
	const MAX_RULES = 50;

	/**
	 * Bootstraps hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_shortcode( 'vivicon', array( __CLASS__, 'shortcode' ) );

		if ( is_admin() && class_exists( 'Vivicon_Admin' ) ) {
			Vivicon_Admin::init();
		}
	}

	/**
	 * Activation: store default options once.
	 */
	public static function activate() {
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, self::defaults() );
		}
	}

	/**
	 * Default settings. Ships with one active rule so icons animate right after activation.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'        => 1,
			'reduced_motion' => 1,
			'disable_mobile' => 0,
			'breakpoint'     => 767,
			'scroll_replay'  => 0,
			'rules'          => array(
				self::default_rule(),
				array(
					'on'        => 0,
					'target'    => 'all_buttons',
					'selector'  => '',
					'trigger'   => 'every',
					'animation' => 'pulse',
					'duration'  => 1000,
					'delay'     => 0,
					'interval'  => 5,
				),
			),
		);
	}

	/**
	 * A single default rule.
	 *
	 * @return array
	 */
	public static function default_rule() {
		return array(
			'on'        => 1,
			'target'    => 'all_icons',
			'selector'  => '',
			'trigger'   => 'card',
			'animation' => 'wiggle',
			'duration'  => 800,
			'delay'     => 0,
			'interval'  => 4,
		);
	}

	/**
	 * Saved options merged with defaults.
	 *
	 * @return array
	 */
	public static function get_options() {
		$saved = get_option( self::OPTION );
		if ( ! is_array( $saved ) ) {
			return self::defaults();
		}
		$options = wp_parse_args( $saved, self::defaults() );
		if ( ! is_array( $options['rules'] ) ) {
			$options['rules'] = array();
		}
		return $options;
	}

	/**
	 * Icon selectors per builder / library.
	 *
	 * @return array
	 */
	private static function icon_selectors() {
		return array(
			'elementor_icons'   => '.elementor-icon,.elementor-icon-list-icon,.elementor-button-icon',
			'gutenberg_icons'   => '.wp-block-social-link',
			'divi_icons'        => '.et-pb-icon',
			'beaver_icons'      => '.fl-icon i,.fl-icon svg',
			'bricks_icons'      => '.brxe-icon,.brxe-icon-box .icon',
			'oxygen_icons'      => '.ct-fancy-icon',
			'kadence_icons'     => '.kb-svg-icon-wrap',
			'fontawesome_icons' => 'i.fa,i.fas,i.far,i.fab,i.fa-solid,i.fa-regular,i.fa-brands,svg.svg-inline--fa',
			'dashicons_icons'   => '.dashicons',
		);
	}

	/**
	 * Combined selector for every supported icon type.
	 *
	 * @return string
	 */
	public static function all_icons_selector() {
		return implode( ',', self::icon_selectors() );
	}

	/**
	 * Target presets shown in the "Target" dropdown.
	 *
	 * @return array key => array( label, group, selector )
	 */
	public static function presets() {
		$icons   = self::icon_selectors();
		$smart   = __( 'Smart targets', 'vivicon' );
		$builder = __( 'Page builders', 'vivicon' );
		$library = __( 'Icon libraries', 'vivicon' );

		$presets = array(
			'all_icons'         => array( __( 'All icons (every builder)', 'vivicon' ), $smart, self::all_icons_selector() ),
			'all_buttons'       => array( __( 'All buttons (every builder)', 'vivicon' ), $smart, '.elementor-button,.wp-block-button__link,.et_pb_button,.fl-button,.brxe-button,.ct-link-button,.kb-button' ),
			'elementor_icons'   => array( __( 'Elementor icons', 'vivicon' ), $builder, $icons['elementor_icons'] ),
			'elementor_buttons' => array( __( 'Elementor buttons', 'vivicon' ), $builder, '.elementor-button' ),
			'gutenberg_icons'   => array( __( 'Gutenberg social icons', 'vivicon' ), $builder, $icons['gutenberg_icons'] ),
			'gutenberg_buttons' => array( __( 'Gutenberg buttons', 'vivicon' ), $builder, '.wp-block-button__link' ),
			'divi_icons'        => array( __( 'Divi icons', 'vivicon' ), $builder, $icons['divi_icons'] ),
			'beaver_icons'      => array( __( 'Beaver Builder icons', 'vivicon' ), $builder, $icons['beaver_icons'] ),
			'bricks_icons'      => array( __( 'Bricks icons', 'vivicon' ), $builder, $icons['bricks_icons'] ),
			'oxygen_icons'      => array( __( 'Oxygen icons', 'vivicon' ), $builder, $icons['oxygen_icons'] ),
			'kadence_icons'     => array( __( 'Kadence Blocks icons', 'vivicon' ), $builder, $icons['kadence_icons'] ),
			'fontawesome_icons' => array( __( 'Font Awesome icons', 'vivicon' ), $library, $icons['fontawesome_icons'] ),
			'dashicons_icons'   => array( __( 'Dashicons', 'vivicon' ), $library, $icons['dashicons_icons'] ),
		);

		/**
		 * Filters the target presets.
		 *
		 * Each item: key => array( label, group label, CSS selector ).
		 *
		 * @param array $presets Presets.
		 */
		$presets = apply_filters( 'vivicon_target_presets', $presets );

		return is_array( $presets ) ? $presets : array();
	}

	/**
	 * Available animations.
	 *
	 * @return array key => array( label, group, recommended duration in ms )
	 */
	public static function animations() {
		$attention = __( 'Attention seekers', 'vivicon' );
		$motion    = __( 'Motion', 'vivicon' );
		$entrance  = __( 'Entrances', 'vivicon' );
		$special   = __( 'Special effects', 'vivicon' );

		return array(
			'wiggle'         => array( __( 'Wiggle', 'vivicon' ), $attention, 800 ),
			'shake'          => array( __( 'Shake', 'vivicon' ), $attention, 700 ),
			'swing'          => array( __( 'Swing', 'vivicon' ), $attention, 900 ),
			'tada'           => array( __( 'Tada', 'vivicon' ), $attention, 1000 ),
			'jello'          => array( __( 'Jello', 'vivicon' ), $attention, 900 ),
			'rubber-band'    => array( __( 'Rubber band', 'vivicon' ), $attention, 900 ),
			'heartbeat'      => array( __( 'Heartbeat', 'vivicon' ), $attention, 1300 ),
			'pulse'          => array( __( 'Pulse', 'vivicon' ), $attention, 1000 ),
			'bounce'         => array( __( 'Bounce', 'vivicon' ), $attention, 1000 ),
			'wobble'         => array( __( 'Wobble', 'vivicon' ), $attention, 1000 ),
			'flash'          => array( __( 'Flash', 'vivicon' ), $attention, 900 ),
			'pop'            => array( __( 'Spring pop', 'vivicon' ), $motion, 700 ),
			'ring'           => array( __( 'Bell ring', 'vivicon' ), $motion, 1000 ),
			'spin'           => array( __( 'Spin', 'vivicon' ), $motion, 900 ),
			'flip'           => array( __( 'Flip', 'vivicon' ), $motion, 900 ),
			'float'          => array( __( 'Float', 'vivicon' ), $motion, 3000 ),
			'fade-in'        => array( __( 'Fade in', 'vivicon' ), $entrance, 700 ),
			'fade-in-up'     => array( __( 'Fade in up', 'vivicon' ), $entrance, 800 ),
			'zoom-in'        => array( __( 'Zoom in', 'vivicon' ), $entrance, 700 ),
			'slide-in-left'  => array( __( 'Slide in left', 'vivicon' ), $entrance, 800 ),
			'slide-in-right' => array( __( 'Slide in right', 'vivicon' ), $entrance, 800 ),
			'rotate-in'      => array( __( 'Rotate in', 'vivicon' ), $entrance, 900 ),
			'drop-in'        => array( __( 'Drop in', 'vivicon' ), $entrance, 900 ),
			'draw'           => array( __( 'Line draw (SVG icons)', 'vivicon' ), $special, 1400 ),
			'magnetic'       => array( __( 'Magnetic hover', 'vivicon' ), $special, 300 ),
		);
	}

	/**
	 * Animation keys that are entrance animations (start hidden on scroll).
	 *
	 * @return array
	 */
	public static function entrances() {
		return array( 'fade-in', 'fade-in-up', 'zoom-in', 'slide-in-left', 'slide-in-right', 'rotate-in', 'drop-in' );
	}

	/**
	 * Available triggers.
	 *
	 * @return array key => label
	 */
	public static function triggers() {
		return array(
			'card'   => __( 'Hover card / widget', 'vivicon' ),
			'hover'  => __( 'Hover element itself', 'vivicon' ),
			'scroll' => __( 'Scroll into view', 'vivicon' ),
			'load'   => __( 'Page load', 'vivicon' ),
			'click'  => __( 'Click / tap', 'vivicon' ),
			'every'  => __( 'Every few seconds', 'vivicon' ),
			'loop'   => __( 'Loop forever', 'vivicon' ),
		);
	}

	/**
	 * Builds the config object passed to the front-end script.
	 *
	 * @param array $options Options.
	 * @return array
	 */
	public static function frontend_config( $options ) {
		$presets = self::presets();
		$rules   = array();

		foreach ( (array) $options['rules'] as $rule ) {
			if ( empty( $rule['on'] ) || ! is_array( $rule ) ) {
				continue;
			}
			$target = isset( $rule['target'] ) ? $rule['target'] : '';
			if ( 'custom' === $target ) {
				$selector = isset( $rule['selector'] ) ? $rule['selector'] : '';
			} else {
				$selector = isset( $presets[ $target ][2] ) ? $presets[ $target ][2] : '';
			}
			if ( '' === trim( (string) $selector ) ) {
				continue;
			}
			$rules[] = array(
				's'     => (string) $selector,
				'a'     => (string) $rule['animation'],
				't'     => (string) $rule['trigger'],
				'dur'   => (int) $rule['duration'],
				'delay' => (int) $rule['delay'],
				'every' => (int) $rule['interval'],
			);
		}

		$durations = array();
		foreach ( self::animations() as $key => $animation ) {
			$durations[ $key ] = (int) $animation[2];
		}

		return array(
			'settings'   => array(
				'reducedMotion' => ! empty( $options['reduced_motion'] ),
				'disableMobile' => ! empty( $options['disable_mobile'] ),
				'breakpoint'    => (int) $options['breakpoint'],
				'scrollReplay'  => ! empty( $options['scroll_replay'] ),
			),
			'rules'      => $rules,
			'animations' => $durations,
			'entrances'  => self::entrances(),
			'icons'      => self::all_icons_selector(),
		);
	}

	/**
	 * Enqueues the tiny front-end CSS + JS.
	 */
	public static function enqueue() {
		$options = self::get_options();
		if ( empty( $options['enabled'] ) ) {
			return;
		}

		wp_enqueue_style( 'vivicon', VIVICON_URL . 'assets/css/vivicon.css', array(), VIVICON_VERSION );
		wp_enqueue_script(
			'vivicon',
			VIVICON_URL . 'assets/js/vivicon.js',
			array(),
			VIVICON_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script( 'vivicon', 'window.viviconConfig = ' . wp_json_encode( self::frontend_config( $options ) ) . ';', 'before' );
	}

	/**
	 * [vivicon] shortcode: wraps any content in an animated element.
	 *
	 * Example: [vivicon animation="tada" trigger="hover"]Content[/vivicon]
	 *
	 * @param array|string $atts    Attributes.
	 * @param string|null  $content Enclosed content.
	 * @return string
	 */
	public static function shortcode( $atts, $content = null ) {
		$atts = shortcode_atts(
			array(
				'animation' => 'wiggle',
				'trigger'   => 'hover',
				'duration'  => '',
				'delay'     => '',
				'interval'  => '',
				'icons'     => 'no',
				'tag'       => 'span',
			),
			$atts,
			'vivicon'
		);

		$animation = sanitize_key( $atts['animation'] );
		$trigger   = sanitize_key( $atts['trigger'] );
		if ( ! array_key_exists( $animation, self::animations() ) ) {
			$animation = 'wiggle';
		}
		if ( ! array_key_exists( $trigger, self::triggers() ) ) {
			$trigger = 'hover';
		}

		$classes = array( 'vvc-' . $trigger . '-' . $animation );
		if ( '' !== $atts['duration'] ) {
			$classes[] = 'vvc-dur-' . min( 10000, max( 100, absint( $atts['duration'] ) ) );
		}
		if ( '' !== $atts['delay'] && absint( $atts['delay'] ) > 0 ) {
			$classes[] = 'vvc-delay-' . min( 10000, absint( $atts['delay'] ) );
		}
		if ( 'every' === $trigger && '' !== $atts['interval'] ) {
			$classes[] = 'vvc-int-' . min( 60, max( 1, absint( $atts['interval'] ) ) );
		}
		if ( in_array( strtolower( (string) $atts['icons'] ), array( 'yes', '1', 'true' ), true ) ) {
			$classes[] = 'vvc-icons';
		}

		$tag = 'div' === strtolower( (string) $atts['tag'] ) ? 'div' : 'span';

		return sprintf(
			'<%1$s class="%2$s">%3$s</%1$s>',
			$tag,
			esc_attr( implode( ' ', $classes ) ),
			wp_kses( do_shortcode( (string) $content ), self::shortcode_allowed_html() )
		);
	}

	/**
	 * Allowed HTML for shortcode content: normal post HTML plus inline SVG icons.
	 *
	 * @return array
	 */
	private static function shortcode_allowed_html() {
		$allowed = wp_kses_allowed_html( 'post' );
		$common  = array(
			'class'             => true,
			'id'                => true,
			'style'             => true,
			'fill'              => true,
			'fill-opacity'      => true,
			'fill-rule'         => true,
			'clip-rule'         => true,
			'stroke'            => true,
			'stroke-width'      => true,
			'stroke-linecap'    => true,
			'stroke-linejoin'   => true,
			'stroke-opacity'    => true,
			'stroke-dasharray'  => true,
			'stroke-dashoffset' => true,
			'transform'         => true,
			'opacity'           => true,
		);
		$allowed['svg']      = array_merge(
			$common,
			array(
				'xmlns'               => true,
				'viewbox'             => true,
				'width'               => true,
				'height'              => true,
				'preserveaspectratio' => true,
				'role'                => true,
				'aria-hidden'         => true,
				'aria-label'          => true,
				'focusable'           => true,
			)
		);
		$allowed['g']        = $common;
		$allowed['title']    = array();
		$allowed['path']     = array_merge( $common, array( 'd' => true ) );
		$allowed['circle']   = array_merge( $common, array( 'cx' => true, 'cy' => true, 'r' => true ) );
		$allowed['ellipse']  = array_merge( $common, array( 'cx' => true, 'cy' => true, 'rx' => true, 'ry' => true ) );
		$allowed['rect']     = array_merge( $common, array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ) );
		$allowed['line']     = array_merge( $common, array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ) );
		$allowed['polyline'] = array_merge( $common, array( 'points' => true ) );
		$allowed['polygon']  = array_merge( $common, array( 'points' => true ) );

		/**
		 * Filters the HTML allowed inside the [vivicon] shortcode.
		 *
		 * @param array $allowed Allowed tags and attributes.
		 */
		return apply_filters( 'vivicon_shortcode_allowed_html', $allowed );
	}
}
