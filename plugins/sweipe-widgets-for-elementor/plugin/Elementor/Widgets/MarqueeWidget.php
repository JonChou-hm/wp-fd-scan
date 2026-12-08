<?php
/**
 * Marquee Widget
 *
 * A looping strip of words — client names, values, locations. Pauses until the
 * page has settled (html.sd-ready) and becomes a static, wrapping line when the
 * visitor prefers reduced motion.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;
use Elementor\Repeater;

/**
 * Class MarqueeWidget
 */
class MarqueeWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-marquee';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Marquee', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-slider-push';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'marquee', 'ticker', 'scrolling', 'strip', 'logos' );
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'Marquee', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new Repeater();
		$repeater->add_control(
			'text',
			array(
				'label'   => esc_html__( 'Text', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Strategy', 'sweipe-widgets-for-elementor' ),
			)
		);

		// RS-6 #366 (rs-pizza): a photo strip is the same loop with a picture per item. The
		// text stays as the image's alt (or a caption when there is no image), so a demo
		// whose brief says "photo marquee of the oven" composes this widget instead of
		// hand-writing a keyframe strip.
		$repeater->add_control(
			'image',
			array(
				'label'   => esc_html__( 'Image', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::MEDIA,
				'default' => array( 'url' => '' ),
			)
		);

		$this->add_control(
			'items',
			array(
				'label'       => esc_html__( 'Items', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'title_field' => '{{{ text }}}',
				'default'     => array(
					array( 'text' => 'Strategy' ),
					array( 'text' => 'Operations' ),
					array( 'text' => 'Growth' ),
					array( 'text' => 'Transformation' ),
				),
			)
		);

		$this->add_control(
			'separator',
			array(
				'label'   => esc_html__( 'Separator', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => '✦',
			)
		);

		$this->add_control(
			'image_height',
			array(
				'label'       => esc_html__( 'Image height (px)', 'sweipe-widgets-for-elementor' ),
				'description' => esc_html__( 'Items that carry an image render at this height; the width follows the picture.', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 40,
				'max'         => 800,
				'default'     => 160,
			)
		);

		$this->add_control(
			'speed',
			array(
				'label'       => esc_html__( 'Loop duration (s)', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 5,
				'max'         => 200,
				'default'     => 40,
				'description' => esc_html__( 'Seconds for one full loop — higher is slower.', 'sweipe-widgets-for-elementor' ),
			)
		);

		// FM-5 #283: the marquee had no mobile behaviour at all. A demo whose assignment
		// says "the mobile ticker reduces to a single non-scrolling line" could only kill
		// the animation with a media query, which leaves the long string clipped at the
		// viewport edge — the first item stays legible and the rest is unreachable on a
		// phone. `static_on_mobile` stops the scroll AND lets the line wrap; `items_mobile`
		// supplies a SHORTER, COMPLETE line to show instead of a truncated long one.
		$this->add_control(
			'static_on_mobile',
			array(
				'label'        => esc_html__( 'Static on mobile', 'sweipe-widgets-for-elementor' ),
				'description'  => esc_html__( 'Below 768px the line stops scrolling and wraps instead of running off the edge.', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$mobile_repeater = new Repeater();
		$mobile_repeater->add_control(
			'text',
			array(
				'label' => esc_html__( 'Text', 'sweipe-widgets-for-elementor' ),
				'type'  => Controls_Manager::TEXT,
			)
		);

		$this->add_control(
			'items_mobile',
			array(
				'label'       => esc_html__( 'Mobile Items', 'sweipe-widgets-for-elementor' ),
				'description' => esc_html__( 'Optional shorter line for phones. Leave empty to use the same items.', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $mobile_repeater->get_controls(),
				'title_field' => '{{{ text }}}',
				'default'     => array(),
				'condition'   => array(
					'static_on_mobile' => 'yes',
				),
			)
		);

		$this->add_control(
			'reverse',
			array(
				'label'        => esc_html__( 'Reverse direction', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'tilt',
			array(
				'label'        => esc_html__( 'Tilt the strip', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'outline',
			array(
				'label'        => esc_html__( 'Outlined type', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'rules',
			array(
				'label'        => esc_html__( 'Hairlines above and below', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_style',
			array(
				'label' => esc_html__( 'Type', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_color_control( 'color', esc_html__( 'Color', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="marquee"]' );
		$this->add_typography_section( 'text', esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="marquee"]' );

		$this->add_responsive_control(
			'padding',
			array(
				'label'      => esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="marquee"]' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Render.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$items    = is_array( $settings['items'] ?? null ) ? $settings['items'] : array();
		$sep      = (string) ( $settings['separator'] ?? '✦' );

		$has_images = false;

		// #571: the looping track wants a separator after its last item (the next copy of the
		// set follows); the static phone line does not, or it ends in a glyph pointing at nothing.
		$build = static function ( array $list, bool $loop = true ) use ( $sep, &$has_images ): string {
			$out = '';
			foreach ( $list as $it ) {
				$text   = trim( (string) ( $it['text'] ?? '' ) );
				$img_id = (int) ( $it['image']['id'] ?? 0 );
				$img    = $img_id > 0 ? wp_get_attachment_image( $img_id, 'large', false, array( 'class' => 'sd-marquee__img', 'alt' => $text, 'loading' => 'lazy' ) ) : '';
				if ( '' === $text && '' === $img ) {
					continue;
				}
				$has_images = $has_images || '' !== $img;
				// One item per line so the reduced-motion fallback can wrap between items. An
				// image item prints the picture and keeps the text as its alt; the separator is
				// dropped between pictures (a glyph between photos reads as a typo).
				$item = '' !== $img ? '<span class="sd-marquee__item">' . $img . '</span>' : '<span>' . esc_html( $text ) . '</span>';
				$out .= ( '' === $out ? '' : "\n" ) . $item . ( '' !== $img || '' === $sep ? '' : "\n" . '<span aria-hidden="true">' . esc_html( $sep ) . '</span>' );
			}
			if ( ! $loop && '' !== $sep ) {
				$tail = "\n" . '<span aria-hidden="true">' . esc_html( $sep ) . '</span>';
				if ( str_ends_with( $out, $tail ) ) {
					$out = substr( $out, 0, -strlen( $tail ) );
				}
			}
			return $out;
		};

		$line = $build( $items );

		if ( '' === $line ) {
			return;
		}

		// FM-5 #283: the phone line, when one was given. Both are printed and CSS shows one,
		// because the widget has no viewport knowledge at render time and a JS swap would
		// flash the wrong string on a cached page.
		$mobile_items = is_array( $settings['items_mobile'] ?? null ) ? $settings['items_mobile'] : array();
		$mobile_line  = $mobile_items ? $build( $mobile_items, false ) : '';

		$classes = array( 'sd-marquee' );

		if ( 'yes' === ( $settings['static_on_mobile'] ?? '' ) ) {
			$classes[] = 'sd-marquee--static-mobile';
		}

		if ( '' !== $mobile_line ) {
			$classes[] = 'sd-marquee--has-mobile';
		}

		foreach ( array( 'reverse' => 'sd-marquee--rev', 'tilt' => 'sd-marquee--tilt', 'outline' => 'sd-marquee--outline', 'rules' => 'sd-marquee--rules' ) as $key => $class ) {
			if ( 'yes' === ( $settings[ $key ] ?? '' ) ) {
				$classes[] = $class;
			}
		}
		$speed = max( 5, (int) ( $settings['speed'] ?? 40 ) );
		$img_h = max( 40, (int) ( $settings['image_height'] ?? 160 ) );

		if ( $has_images ) {
			$classes[] = 'sd-marquee--images';
		}

		echo '<div data-sweipe-widget="marquee" class="' . esc_attr( implode( ' ', $classes ) ) . '" style="--sd-marquee-speed:' . esc_attr( (string) $speed ) . 's;--sd-marquee-img:' . esc_attr( (string) $img_h ) . 'px">';
		echo wp_kses_post( '<div class="sd-marquee__track"><span class="sd-marquee__set">' . $line . '</span><span class="sd-marquee__set" aria-hidden="true">' . $line . '</span></div>' );

		if ( '' !== $mobile_line ) {
			echo wp_kses_post( '<p class="sd-marquee__mobile">' . $mobile_line . '</p>' );
		}

		echo '</div>';
	}
}
