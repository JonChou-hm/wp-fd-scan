<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;
use Elementor\Icons_Manager;

/**
 * Creative Button — single or dual button with 30+ hover effects, badge, loading state.
 *
 * Markup contract (SCSS and JS rely on it):
 *   .xtra-cbtn[data-effect]
 *     .xtra-cbtn__group
 *       .xtra-cbtn__item.xtra-cbtn__item--a
 *         a|button.xtra-cbtn__btn.xtra-cbtn__btn--a
 *           .xtra-cbtn__bg, .xtra-cbtn__content > (.xtra-cbtn__icon, .xtra-cbtn__text > .xtra-cbtn__label[, .xtra-cbtn__label-alt]),
 *           .xtra-cbtn__spinner
 *         .xtra-cbtn__badge
 *       .xtra-cbtn__divider (dual only)
 *       .xtra-cbtn__item.xtra-cbtn__item--b
 */
class Creative_Button extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-creative-button';
	}

	public function get_title(): string {
		return esc_html__( 'Creative Button', 'talindo-addons-for-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-button';
	}

	public function get_categories(): array {
		return array( 'xtra-marketing' );
	}

	public function get_keywords(): array {
		return array( 'button', 'creative', 'dual', 'cta', 'hover', 'effect', 'animated', 'magnetic', 'ripple', 'xtra' );
	}

	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/creative-button/';
	}

	public function get_script_depends(): array {
		return array( 'xtra-creative-button' );
	}

	public function get_style_depends(): array {
		return array( 'xtra-creative-button', 'xtra-base' );
	}

	public function has_widget_inner_wrapper(): bool {
		return false;
	}

	protected function is_dynamic_content(): bool {
		return false;
	}

	/**
	 * Hover effect presets, grouped for the SELECT control.
	 *
	 * @return array<string, array{label: string, options: array<string, string>}|string>
	 */
	private function get_effect_groups(): array {
		return array(
			'none'             => esc_html__( 'None (colour change only)', 'talindo-addons-for-elementor' ),
			'fade'             => esc_html__( 'Fade to hover background', 'talindo-addons-for-elementor' ),
			'group_fill'       => array(
				'label'   => esc_html__( 'Background fill', 'talindo-addons-for-elementor' ),
				'options' => array(
					'fill-left'     => esc_html__( 'Slide from left', 'talindo-addons-for-elementor' ),
					'fill-right'    => esc_html__( 'Slide from right', 'talindo-addons-for-elementor' ),
					'fill-up'       => esc_html__( 'Slide from bottom', 'talindo-addons-for-elementor' ),
					'fill-down'     => esc_html__( 'Slide from top', 'talindo-addons-for-elementor' ),
					'fill-diagonal' => esc_html__( 'Slide diagonal', 'talindo-addons-for-elementor' ),
					'fill-center-h' => esc_html__( 'Center-out (horizontal)', 'talindo-addons-for-elementor' ),
					'fill-center-v' => esc_html__( 'Center-out (vertical)', 'talindo-addons-for-elementor' ),
					'fill-radial'   => esc_html__( 'Radial burst from center', 'talindo-addons-for-elementor' ),
					'fill-ripple'   => esc_html__( 'Ripple from pointer', 'talindo-addons-for-elementor' ),
					'fill-liquid'   => esc_html__( 'Liquid wave rise', 'talindo-addons-for-elementor' ),
				),
			),
			'group_border'     => array(
				'label'   => esc_html__( 'Border & outline', 'talindo-addons-for-elementor' ),
				'options' => array(
					'border-draw' => esc_html__( 'Outline trace (draws around)', 'talindo-addons-for-elementor' ),
					'border-grow' => esc_html__( 'Outline ring grows out', 'talindo-addons-for-elementor' ),
				),
			),
			'group_light'      => array(
				'label'   => esc_html__( 'Light & glow', 'talindo-addons-for-elementor' ),
				'options' => array(
					'shine'          => esc_html__( 'Shine sweep', 'talindo-addons-for-elementor' ),
					'glow'           => esc_html__( 'Soft glow', 'talindo-addons-for-elementor' ),
					'pulse'          => esc_html__( 'Pulse ring', 'talindo-addons-for-elementor' ),
					'gradient-shift' => esc_html__( 'Gradient position shift (needs gradient background)', 'talindo-addons-for-elementor' ),
				),
			),
			'group_motion'     => array(
				'label'   => esc_html__( '3D & motion', 'talindo-addons-for-elementor' ),
				'options' => array(
					'lift'     => esc_html__( 'Lift with shadow', 'talindo-addons-for-elementor' ),
					'press-3d' => esc_html__( '3D press', 'talindo-addons-for-elementor' ),
					'skew'     => esc_html__( 'Skew', 'talindo-addons-for-elementor' ),
					'magnetic' => esc_html__( 'Magnetic (follows pointer)', 'talindo-addons-for-elementor' ),
				),
			),
			'group_text'       => array(
				'label'   => esc_html__( 'Text', 'talindo-addons-for-elementor' ),
				'options' => array(
					'text-roll'      => esc_html__( 'Text roll (same text)', 'talindo-addons-for-elementor' ),
					'text-slide'     => esc_html__( 'Text slide to second label', 'talindo-addons-for-elementor' ),
					'text-flip'      => esc_html__( 'Text flip to second label', 'talindo-addons-for-elementor' ),
					'text-underline' => esc_html__( 'Underline expand', 'talindo-addons-for-elementor' ),
					'text-glitch'    => esc_html__( 'Glitch (lite)', 'talindo-addons-for-elementor' ),
				),
			),
			'group_icon'       => array(
				'label'   => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'options' => array(
					'icon-slide-in' => esc_html__( 'Icon slides in', 'talindo-addons-for-elementor' ),
					'icon-swap'     => esc_html__( 'Icon swap (arrow reveal)', 'talindo-addons-for-elementor' ),
					'icon-rotate'   => esc_html__( 'Icon rotate', 'talindo-addons-for-elementor' ),
					'icon-bounce'   => esc_html__( 'Icon bounce', 'talindo-addons-for-elementor' ),
				),
			),
			'group_click'      => array(
				'label'   => esc_html__( 'Click', 'talindo-addons-for-elementor' ),
				'options' => array(
					'click-ripple' => esc_html__( 'Material ripple on click', 'talindo-addons-for-elementor' ),
				),
			),
		);
	}

	/**
	 * Flat list of allowed effect values.
	 *
	 * @return string[]
	 */
	private function get_effect_values(): array {
		$values = array();
		foreach ( $this->get_effect_groups() as $key => $option ) {
			if ( is_array( $option ) ) {
				$values = array_merge( $values, array_keys( $option['options'] ) );
			} else {
				$values[] = $key;
			}
		}
		return $values;
	}

	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	/**
	 * Content controls shared by button 1 and 2.
	 *
	 * @param string $key      a|b.
	 * @param array  $defaults Default values.
	 */
	private function register_button_content_controls( string $key, array $defaults ): void {
		$this->add_control(
			'text_' . $key,
			array(
				'label'       => esc_html__( 'Text', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => $defaults['text'],
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'text2_' . $key,
			array(
				'label'       => esc_html__( 'Second Text (hover)', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => $defaults['text2'],
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
				'description' => esc_html__( 'Shown by the "Text slide" and "Text flip" effects.', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'effect' => array( 'text-slide', 'text-flip' ) ),
			)
		);

		$this->add_control(
			'icon_' . $key,
			array(
				'label'   => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::ICONS,
				'default' => $defaults['icon'],
			)
		);

		$this->add_control(
			'icon_pos_' . $key,
			array(
				'label'     => esc_html__( 'Icon Position', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => $defaults['icon_pos'],
				'options'   => array(
					'left'  => esc_html__( 'Before text', 'talindo-addons-for-elementor' ),
					'right' => esc_html__( 'After text', 'talindo-addons-for-elementor' ),
					'only'  => esc_html__( 'Icon only (text becomes screen-reader label)', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'icon_' . $key . '[value]!' => '' ),
			)
		);

		$this->add_control(
			'link_' . $key,
			array(
				'label'       => esc_html__( 'Link', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'dynamic'     => array( 'active' => true ),
				'placeholder' => 'https://your-link.com',
				'default'     => array( 'url' => '#' ),
				'separator'   => 'before',
				'description' => esc_html__( 'Leave empty to render a real <button> element.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'download_' . $key,
			array(
				'label'        => esc_html__( 'Download Link', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'description'  => esc_html__( 'Adds the download attribute so the file is saved instead of opened.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'aria_' . $key,
			array(
				'label'       => esc_html__( 'Accessible Label', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
				'description' => esc_html__( 'Optional aria-label. Use it when the visible text is not descriptive enough ("Read more" becomes "Read more about pricing").', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'badge_type_' . $key,
			array(
				'label'     => esc_html__( 'Notification Badge', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'none',
				'options'   => array(
					'none'  => esc_html__( 'None', 'talindo-addons-for-elementor' ),
					'dot'   => esc_html__( 'Dot', 'talindo-addons-for-elementor' ),
					'count' => esc_html__( 'Counter / text', 'talindo-addons-for-elementor' ),
				),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'badge_text_' . $key,
			array(
				'label'     => esc_html__( 'Badge Text', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => '3',
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'badge_type_' . $key => 'count' ),
			)
		);

		$this->add_control(
			'badge_label_' . $key,
			array(
				'label'       => esc_html__( 'Badge Screen-reader Text', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'new notifications', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Read aloud after the button text, e.g. "Inbox, 3 new notifications".', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'badge_type_' . $key . '!' => 'none' ),
			)
		);
	}

	private function register_content_controls(): void {
		// Mode.
		$this->start_controls_section(
			'section_mode',
			array(
				'label' => esc_html__( 'Mode', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'mode',
			array(
				'label'   => esc_html__( 'Button Mode', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'single',
				'options' => array(
					'single' => esc_html__( 'Single button', 'talindo-addons-for-elementor' ),
					'dual'   => esc_html__( 'Dual button (two joined buttons)', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'dual_style',
			array(
				'label'     => esc_html__( 'Dual Style', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'gap',
				'options'   => array(
					'gap'    => esc_html__( 'Separate with gap', 'talindo-addons-for-elementor' ),
					'merged' => esc_html__( 'Merged (attached, row layout)', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'mode' => 'dual' ),
			)
		);

		$this->end_controls_section();

		// Button 1.
		$this->start_controls_section(
			'section_button_a',
			array(
				'label' => esc_html__( 'Button', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);
		$this->register_button_content_controls(
			'a',
			array(
				'text'     => esc_html__( 'Get Started', 'talindo-addons-for-elementor' ),
				'text2'    => esc_html__( "Let's Go!", 'talindo-addons-for-elementor' ),
				'icon'     => array(
					'value'   => 'fas fa-arrow-right',
					'library' => 'fa-solid',
				),
				'icon_pos' => 'right',
			)
		);
		$this->end_controls_section();

		// Button 2.
		$this->start_controls_section(
			'section_button_b',
			array(
				'label'     => esc_html__( 'Button 2', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_CONTENT,
				'condition' => array( 'mode' => 'dual' ),
			)
		);
		$this->register_button_content_controls(
			'b',
			array(
				'text'     => esc_html__( 'Learn More', 'talindo-addons-for-elementor' ),
				'text2'    => esc_html__( 'Watch demo', 'talindo-addons-for-elementor' ),
				'icon'     => array(
					'value'   => 'fas fa-play',
					'library' => 'fa-solid',
				),
				'icon_pos' => 'left',
			)
		);
		$this->end_controls_section();

		// Divider.
		$this->start_controls_section(
			'section_divider',
			array(
				'label'     => esc_html__( 'Center Divider', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_CONTENT,
				'condition' => array( 'mode' => 'dual' ),
			)
		);

		$this->add_control(
			'divider_show',
			array(
				'label'        => esc_html__( 'Show Divider', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'divider_type',
			array(
				'label'     => esc_html__( 'Divider Content', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'text',
				'options'   => array(
					'text' => esc_html__( 'Text', 'talindo-addons-for-elementor' ),
					'icon' => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'divider_show' => 'yes' ),
			)
		);

		$this->add_control(
			'divider_text',
			array(
				'label'     => esc_html__( 'Divider Text', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'OR', 'talindo-addons-for-elementor' ),
				'dynamic'   => array( 'active' => true ),
				'condition' => array(
					'divider_show' => 'yes',
					'divider_type' => 'text',
				),
			)
		);

		$this->add_control(
			'divider_icon',
			array(
				'label'     => esc_html__( 'Divider Icon', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::ICONS,
				'default'   => array(
					'value'   => 'fas fa-bolt',
					'library' => 'fa-solid',
				),
				'condition' => array(
					'divider_show' => 'yes',
					'divider_type' => 'icon',
				),
			)
		);

		$this->end_controls_section();

		// Layout.
		$this->start_controls_section(
			'section_layout',
			array(
				'label' => esc_html__( 'Size & Layout', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'size',
			array(
				'label'   => esc_html__( 'Size Preset', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'md',
				'options' => array(
					'xs' => esc_html__( 'Extra small', 'talindo-addons-for-elementor' ),
					'sm' => esc_html__( 'Small', 'talindo-addons-for-elementor' ),
					'md' => esc_html__( 'Medium', 'talindo-addons-for-elementor' ),
					'lg' => esc_html__( 'Large', 'talindo-addons-for-elementor' ),
					'xl' => esc_html__( 'Extra large', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_responsive_control(
			'align',
			array(
				'label'     => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start' => array(
						'title' => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center'     => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'flex-end'   => array(
						'title' => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'   => 'flex-start',
				'selectors' => array( '{{WRAPPER}} .xtra-cbtn' => 'justify-content: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'full_width',
			array(
				'label'       => esc_html__( 'Full Width', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SWITCHER,
				'return_value' => '100%',
				'selectors'   => array(
					'{{WRAPPER}} .xtra-cbtn__group' => 'width: {{VALUE}};',
					'{{WRAPPER}} .xtra-cbtn__item'  => 'flex-basis: {{VALUE}};',
					'{{WRAPPER}} .xtra-cbtn__btn'   => 'width: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'dual_direction',
			array(
				'label'     => esc_html__( 'Dual Direction', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'row'    => array(
						'title' => esc_html__( 'Row', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-arrow-right',
					),
					'column' => array(
						'title' => esc_html__( 'Column', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-arrow-down',
					),
				),
				'default'   => 'row',
				'selectors' => array( '{{WRAPPER}} .xtra-cbtn__group' => 'flex-direction: {{VALUE}};' ),
				'condition' => array( 'mode' => 'dual' ),
			)
		);

		$this->add_responsive_control(
			'dual_gap',
			array(
				'label'      => esc_html__( 'Gap Between Buttons', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 80 ) ),
				'default'    => array( 'size' => 14, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cbtn:not(.xtra-cbtn--merged) .xtra-cbtn__group' => 'gap: {{SIZE}}{{UNIT}};' ),
				'condition'  => array(
					'mode'       => 'dual',
					'dual_style' => 'gap',
				),
			)
		);

		$this->end_controls_section();

		// Effect.
		$this->start_controls_section(
			'section_effect',
			array(
				'label' => esc_html__( 'Hover Effect', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'effect',
			array(
				'label'       => esc_html__( 'Effect', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'fill-left',
				'options'     => $this->get_effect_groups(),
				'description' => esc_html__( 'Fill effects use the Hover background of each button. Effects also run on keyboard focus.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'effect_speed',
			array(
				'label'      => esc_html__( 'Effect Speed (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 100, 'max' => 2000, 'step' => 50 ) ),
				'default'    => array( 'size' => 450, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cbtn' => '--xtra-cbtn-speed: {{SIZE}}ms;' ),
			)
		);

		$this->add_control(
			'effect_easing',
			array(
				'label'     => esc_html__( 'Easing', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'smooth',
				'options'   => array(
					'smooth'   => esc_html__( 'Smooth (ease-out expo)', 'talindo-addons-for-elementor' ),
					'ease'     => esc_html__( 'Ease', 'talindo-addons-for-elementor' ),
					'ease-in-out' => esc_html__( 'Ease in-out', 'talindo-addons-for-elementor' ),
					'overshoot' => esc_html__( 'Overshoot (springy)', 'talindo-addons-for-elementor' ),
					'linear'   => esc_html__( 'Linear', 'talindo-addons-for-elementor' ),
				),
				'selectors_dictionary' => array(
					'smooth'      => 'cubic-bezier(.22,1,.36,1)',
					'ease'        => 'ease',
					'ease-in-out' => 'ease-in-out',
					'overshoot'   => 'cubic-bezier(.34,1.56,.64,1)',
					'linear'      => 'linear',
				),
				'selectors' => array( '{{WRAPPER}} .xtra-cbtn' => '--xtra-cbtn-ease: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'magnetic_strength',
			array(
				'label'       => esc_html__( 'Magnetic Strength', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'range'       => array( 'px' => array( 'min' => 0.1, 'max' => 0.8, 'step' => 0.05 ) ),
				'default'     => array( 'size' => 0.3 ),
				'description' => esc_html__( 'Disabled automatically on touch devices and for visitors who prefer reduced motion.', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'effect' => 'magnetic' ),
			)
		);

		$this->add_control(
			'loading_on_click',
			array(
				'label'        => esc_html__( 'Loading State on Click', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'separator'    => 'before',
				'description'  => esc_html__( 'Visual only: shows a spinner after a click, then restores the button.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'loading_duration',
			array(
				'label'      => esc_html__( 'Loading Duration (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 300, 'max' => 10000, 'step' => 100 ) ),
				'default'    => array( 'size' => 1800, 'unit' => 'px' ),
				'condition'  => array( 'loading_on_click' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Normal / Hover colour, background, border and shadow controls for one button.
	 *
	 * @param string $key      a|b.
	 * @param array  $defaults Default colours.
	 */
	private function register_colour_controls( string $key, array $defaults ): void {
		$base  = '{{WRAPPER}} .xtra-cbtn__btn--' . $key;
		$hover = $base . ':hover, ' . $base . ':focus-visible';
		$layer = $base . ' .xtra-cbtn__bg';

		$this->start_controls_tabs( 'btn_' . $key . '_tabs' );

		$this->start_controls_tab(
			'btn_' . $key . '_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'btn_' . $key . '_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => $defaults['color'],
				'selectors' => array( $base => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'           => 'btn_' . $key . '_bg',
				'types'          => array( 'classic', 'gradient' ),
				'selector'       => $base,
				'fields_options' => array(
					'background' => array( 'default' => 'classic' ),
					'color'      => array( 'default' => $defaults['bg'] ),
				),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'           => 'btn_' . $key . '_border',
				'selector'       => $base,
				'fields_options' => array(
					'border' => array( 'default' => 'solid' ),
					'width'  => array(
						'default' => array(
							'top'      => '2',
							'right'    => '2',
							'bottom'   => '2',
							'left'     => '2',
							'isLinked' => true,
						),
					),
					'color'  => array( 'default' => $defaults['border'] ),
				),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'btn_' . $key . '_shadow',
				'selector' => $base,
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'btn_' . $key . '_tab_hover',
			array( 'label' => esc_html__( 'Hover / Focus', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'btn_' . $key . '_color_hover',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => $defaults['color_hover'],
				'selectors' => array( $hover => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'           => 'btn_' . $key . '_bg_hover',
				'label'          => esc_html__( 'Hover Background / Fill', 'talindo-addons-for-elementor' ),
				'types'          => array( 'classic', 'gradient' ),
				'selector'       => $layer,
				'fields_options' => array(
					'background' => array( 'default' => 'classic' ),
					'color'      => array( 'default' => $defaults['bg_hover'] ),
				),
			)
		);

		$this->add_control(
			'btn_' . $key . '_border_color_hover',
			array(
				'label'     => esc_html__( 'Border Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => $defaults['border_hover'],
				'selectors' => array( $hover => 'border-color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'btn_' . $key . '_shadow_hover',
				'selector' => $hover,
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();
	}

	private function register_style_controls(): void {
		// Button base.
		$this->start_controls_section(
			'section_style_button',
			array(
				'label' => esc_html__( 'Button', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'           => 'btn_typography',
				'selector'       => '{{WRAPPER}} .xtra-cbtn__btn',
				'fields_options' => array(
					'typography'  => array( 'default' => 'custom' ),
					'font_weight' => array( 'default' => '600' ),
				),
			)
		);

		$this->add_responsive_control(
			'btn_min_width',
			array(
				'label'      => esc_html__( 'Min Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 500 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cbtn__btn' => 'min-width: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'btn_min_height',
			array(
				'label'      => esc_html__( 'Min Height', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 200 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cbtn__btn' => 'min-height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'btn_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem', '%' ),
				'description' => esc_html__( 'Overrides the size preset.', 'talindo-addons-for-elementor' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cbtn__btn' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'btn_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'default'    => array(
					'top'      => '14',
					'right'    => '14',
					'bottom'   => '14',
					'left'     => '14',
					'unit'     => 'px',
					'isLinked' => true,
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-cbtn__btn, {{WRAPPER}} .xtra-cbtn__item' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'btn_focus_color',
			array(
				'label'     => esc_html__( 'Focus Ring Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#2563EB',
				'selectors' => array( '{{WRAPPER}} .xtra-cbtn__btn:focus-visible' => 'outline-color: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();

		// Button 1 colours.
		$this->start_controls_section(
			'section_style_a',
			array(
				'label' => esc_html__( 'Button Colors', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->register_colour_controls(
			'a',
			array(
				'color'        => '#FFFFFF',
				'bg'           => '#111827',
				'border'       => '#111827',
				'color_hover'  => '#FFFFFF',
				'bg_hover'     => '#7C3AED',
				'border_hover' => '#7C3AED',
			)
		);
		$this->end_controls_section();

		// Button 2 colours.
		$this->start_controls_section(
			'section_style_b',
			array(
				'label'     => esc_html__( 'Button 2 Colors', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'mode' => 'dual' ),
			)
		);
		$this->register_colour_controls(
			'b',
			array(
				'color'        => '#111827',
				'bg'           => '#FFFFFF',
				'border'       => '#111827',
				'color_hover'  => '#FFFFFF',
				'bg_hover'     => '#111827',
				'border_hover' => '#111827',
			)
		);
		$this->end_controls_section();

		// Icon.
		$this->start_controls_section(
			'section_style_icon',
			array(
				'label' => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'icon_size',
			array(
				'label'      => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 8, 'max' => 80 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cbtn__icon' => 'font-size: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'icon_spacing',
			array(
				'label'      => esc_html__( 'Spacing', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'default'    => array( 'size' => 10, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cbtn' => '--xtra-cbtn-gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->start_controls_tabs( 'icon_tabs' );

		$this->start_controls_tab(
			'icon_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'icon_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-cbtn__icon' => 'color: {{VALUE}};' ),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'icon_tab_hover',
			array( 'label' => esc_html__( 'Hover / Focus', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'icon_color_hover',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-cbtn__btn:hover .xtra-cbtn__icon, {{WRAPPER}} .xtra-cbtn__btn:focus-visible .xtra-cbtn__icon' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->end_controls_section();

		// Effect colours.
		$this->start_controls_section(
			'section_style_effect',
			array(
				'label' => esc_html__( 'Effect Colors', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'effect_accent',
			array(
				'label'       => esc_html__( 'Accent Color', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::COLOR,
				'default'     => '#7C3AED',
				'description' => esc_html__( 'Used by the ring, glow and pulse effects (and as the glitch shadow).', 'talindo-addons-for-elementor' ),
				'selectors'   => array( '{{WRAPPER}} .xtra-cbtn' => '--xtra-cbtn-accent: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'effect_accent_2',
			array(
				'label'       => esc_html__( 'Accent Color 2', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::COLOR,
				'default'     => '#EC4899',
				'description' => esc_html__( 'Used by the outline trace, glitch shadow and click ripple.', 'talindo-addons-for-elementor' ),
				'selectors'   => array( '{{WRAPPER}} .xtra-cbtn' => '--xtra-cbtn-accent-2: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'effect_edge',
			array(
				'label'       => esc_html__( '3D Edge Color', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::COLOR,
				'default'     => '#4C1D95',
				'description' => esc_html__( 'Bottom edge of the "3D press" effect.', 'talindo-addons-for-elementor' ),
				'selectors'   => array( '{{WRAPPER}} .xtra-cbtn' => '--xtra-cbtn-edge: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'effect_glow_blur',
			array(
				'label'      => esc_html__( 'Glow / Lift Shadow Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 2, 'max' => 60 ) ),
				'default'    => array( 'size' => 14, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cbtn' => '--xtra-cbtn-blur: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		// Divider style.
		$this->start_controls_section(
			'section_style_divider',
			array(
				'label'     => esc_html__( 'Center Divider', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'mode'         => 'dual',
					'divider_show' => 'yes',
				),
			)
		);

		$this->add_responsive_control(
			'divider_size',
			array(
				'label'      => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 16, 'max' => 90 ) ),
				'default'    => array( 'size' => 38, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cbtn' => '--xtra-cbtn-divider: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'           => 'divider_typography',
				'selector'       => '{{WRAPPER}} .xtra-cbtn__divider',
				'fields_options' => array(
					'typography'  => array( 'default' => 'custom' ),
					'font_size'   => array( 'default' => array( 'size' => 12, 'unit' => 'px' ) ),
					'font_weight' => array( 'default' => '700' ),
				),
			)
		);

		$this->add_control(
			'divider_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#111827',
				'selectors' => array( '{{WRAPPER}} .xtra-cbtn__divider' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'           => 'divider_bg',
				'types'          => array( 'classic', 'gradient' ),
				'selector'       => '{{WRAPPER}} .xtra-cbtn__divider',
				'fields_options' => array(
					'background' => array( 'default' => 'classic' ),
					'color'      => array( 'default' => '#FFFFFF' ),
				),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'divider_border',
				'selector' => '{{WRAPPER}} .xtra-cbtn__divider',
			)
		);

		$this->add_responsive_control(
			'divider_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cbtn__divider' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'divider_shadow',
				'selector' => '{{WRAPPER}} .xtra-cbtn__divider',
			)
		);

		$this->end_controls_section();

		// Badge style.
		$this->start_controls_section(
			'section_style_badge',
			array(
				'label'      => esc_html__( 'Notification Badge', 'talindo-addons-for-elementor' ),
				'tab'        => Controls_Manager::TAB_STYLE,
				'conditions' => array(
					'relation' => 'or',
					'terms'    => array(
						array(
							'name'     => 'badge_type_a',
							'operator' => '!==',
							'value'    => 'none',
						),
						array(
							'terms' => array(
								array(
									'name'     => 'mode',
									'operator' => '===',
									'value'    => 'dual',
								),
								array(
									'name'     => 'badge_type_b',
									'operator' => '!==',
									'value'    => 'none',
								),
							),
						),
					),
				),
			)
		);

		$this->add_control(
			'badge_position',
			array(
				'label'   => esc_html__( 'Position', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'top-right',
				'options' => array(
					'top-right'    => esc_html__( 'Top right', 'talindo-addons-for-elementor' ),
					'top-left'     => esc_html__( 'Top left', 'talindo-addons-for-elementor' ),
					'bottom-right' => esc_html__( 'Bottom right', 'talindo-addons-for-elementor' ),
					'bottom-left'  => esc_html__( 'Bottom left', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_responsive_control(
			'badge_offset_x',
			array(
				'label'      => esc_html__( 'Offset X', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => -30, 'max' => 30 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cbtn__badge' => '--xtra-cbtn-bx: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'badge_offset_y',
			array(
				'label'      => esc_html__( 'Offset Y', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => -30, 'max' => 30 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cbtn__badge' => '--xtra-cbtn-by: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'           => 'badge_typography',
				'selector'       => '{{WRAPPER}} .xtra-cbtn__badge',
				'fields_options' => array(
					'typography'  => array( 'default' => 'custom' ),
					'font_size'   => array( 'default' => array( 'size' => 12, 'unit' => 'px' ) ),
					'font_weight' => array( 'default' => '700' ),
				),
			)
		);

		$this->add_control(
			'badge_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#FFFFFF',
				'selectors' => array( '{{WRAPPER}} .xtra-cbtn__badge' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'           => 'badge_bg',
				'types'          => array( 'classic', 'gradient' ),
				'selector'       => '{{WRAPPER}} .xtra-cbtn__badge',
				'fields_options' => array(
					'background' => array( 'default' => 'classic' ),
					'color'      => array( 'default' => '#E11D48' ),
				),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'           => 'badge_border',
				'selector'       => '{{WRAPPER}} .xtra-cbtn__badge',
				'fields_options' => array(
					'border' => array( 'default' => 'solid' ),
					'width'  => array(
						'default' => array(
							'top'      => '2',
							'right'    => '2',
							'bottom'   => '2',
							'left'     => '2',
							'isLinked' => true,
						),
					),
					'color'  => array( 'default' => '#FFFFFF' ),
				),
			)
		);

		$this->add_responsive_control(
			'badge_size',
			array(
				'label'      => esc_html__( 'Dot Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 6, 'max' => 40 ) ),
				'default'    => array( 'size' => 14, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cbtn__badge--dot' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'badge_padding',
			array(
				'label'      => esc_html__( 'Counter Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cbtn__badge--count' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'badge_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cbtn__badge' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'badge_shadow',
				'selector' => '{{WRAPPER}} .xtra-cbtn__badge',
			)
		);

		$this->add_control(
			'badge_pulse',
			array(
				'label'        => esc_html__( 'Pulse Animation', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Gently pulses the badge (disabled for reduced-motion visitors).', 'talindo-addons-for-elementor' ),
			)
		);

		$this->end_controls_section();

		// Spinner style.
		$this->start_controls_section(
			'section_style_loading',
			array(
				'label'     => esc_html__( 'Loading Spinner', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'loading_on_click' => 'yes' ),
			)
		);

		$this->add_control(
			'spinner_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-cbtn__spinner' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'spinner_size',
			array(
				'label'      => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 10, 'max' => 60 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cbtn__spinner' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'spinner_thickness',
			array(
				'label'      => esc_html__( 'Thickness', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 1, 'max' => 8 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-cbtn__spinner' => 'border-width: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Renders one button (link or <button>) with its badge.
	 *
	 * @param string $key      a|b.
	 * @param array  $settings Widget settings.
	 * @param string $effect   Validated effect slug.
	 */
	private function render_button( string $key, array $settings, string $effect ): void {
		$text      = isset( $settings[ 'text_' . $key ] ) ? (string) $settings[ 'text_' . $key ] : '';
		$text2     = isset( $settings[ 'text2_' . $key ] ) ? (string) $settings[ 'text2_' . $key ] : '';
		$icon      = isset( $settings[ 'icon_' . $key ] ) && is_array( $settings[ 'icon_' . $key ] ) ? $settings[ 'icon_' . $key ] : array();
		$has_icon  = ! empty( $icon['value'] );
		$icon_pos  = isset( $settings[ 'icon_pos_' . $key ] ) ? (string) $settings[ 'icon_pos_' . $key ] : 'right';
		$icon_pos  = in_array( $icon_pos, array( 'left', 'right', 'only' ), true ) ? $icon_pos : 'right';
		$icon_only = $has_icon && 'only' === $icon_pos;
		$link      = isset( $settings[ 'link_' . $key ] ) && is_array( $settings[ 'link_' . $key ] ) ? $settings[ 'link_' . $key ] : array();
		$btn_key   = 'btn_' . $key;
		$has_link  = ! empty( $link['url'] ) && '' !== esc_url( $link['url'], array_merge( wp_allowed_protocols(), array( 'skype', 'viber' ) ) );

		$classes = array( 'xtra-cbtn__btn', 'xtra-cbtn__btn--' . $key, 'xtra-cbtn__btn--icon-' . ( $has_icon ? $icon_pos : 'none' ) );
		$this->add_render_attribute( $btn_key, 'class', $classes );

		if ( $has_link ) {
			$this->add_link_attributes( $btn_key, $link );
			if ( ! empty( $link['is_external'] ) ) {
				$this->add_render_attribute( $btn_key, 'rel', 'noopener' );
			}
			if ( 'yes' === ( $settings[ 'download_' . $key ] ?? '' ) ) {
				$this->add_render_attribute( $btn_key, 'download', '' );
			}
		} else {
			$this->add_render_attribute( $btn_key, 'type', 'button' );
		}

		$aria = isset( $settings[ 'aria_' . $key ] ) ? trim( (string) $settings[ 'aria_' . $key ] ) : '';
		if ( '' !== $aria ) {
			$this->add_render_attribute( $btn_key, 'aria-label', $aria );
		} elseif ( $icon_only && '' === trim( $text ) ) {
			$this->add_render_attribute( $btn_key, 'aria-label', esc_html__( 'Button', 'talindo-addons-for-elementor' ) );
		}

		// Alt label for the text-swap effects.
		$alt = '';
		if ( in_array( $effect, array( 'text-roll', 'text-slide', 'text-flip' ), true ) && ! $icon_only ) {
			$alt = ( 'text-roll' !== $effect && '' !== trim( $text2 ) ) ? $text2 : $text;
		}

		$badge_type = isset( $settings[ 'badge_type_' . $key ] ) ? (string) $settings[ 'badge_type_' . $key ] : 'none';
		$badge_type = in_array( $badge_type, array( 'dot', 'count' ), true ) ? $badge_type : 'none';
		$badge_text = isset( $settings[ 'badge_text_' . $key ] ) ? (string) $settings[ 'badge_text_' . $key ] : '';
		$badge_sr   = isset( $settings[ 'badge_label_' . $key ] ) ? (string) $settings[ 'badge_label_' . $key ] : '';
		if ( 'count' === $badge_type && '' === trim( $badge_text ) ) {
			$badge_type = 'none';
		}

		$tag = $has_link ? 'a' : 'button';
		?>
		<span class="xtra-cbtn__item xtra-cbtn__item--<?php echo esc_attr( $key ); ?>">
			<<?php echo esc_html( $tag ); ?> <?php $this->print_render_attribute_string( $btn_key ); ?>>
				<span class="xtra-cbtn__bg" aria-hidden="true"></span>
				<span class="xtra-cbtn__content">
					<?php if ( $has_icon ) : ?>
						<span class="xtra-cbtn__icon" aria-hidden="true">
							<span class="xtra-cbtn__icon-main"><?php Icons_Manager::render_icon( $icon, array( 'aria-hidden' => 'true' ) ); ?></span>
							<?php if ( 'icon-swap' === $effect ) : ?>
								<span class="xtra-cbtn__icon-alt"><?php Icons_Manager::render_icon( $icon, array( 'aria-hidden' => 'true' ) ); ?></span>
							<?php endif; ?>
						</span>
					<?php endif; ?>
					<?php if ( '' !== trim( $text ) ) : ?>
						<span class="xtra-cbtn__text<?php echo $icon_only ? ' xtra-sr-only' : ''; ?>">
							<span class="xtra-cbtn__label"><?php echo esc_html( $text ); ?></span>
							<?php if ( '' !== $alt ) : ?>
								<span class="xtra-cbtn__label-alt" aria-hidden="true"><?php echo esc_html( $alt ); ?></span>
							<?php endif; ?>
						</span>
					<?php endif; ?>
				</span>
				<span class="xtra-cbtn__spinner" aria-hidden="true"></span>
				<?php if ( 'none' !== $badge_type ) : ?>
					<span class="xtra-sr-only">
						<?php
						echo esc_html( trim( ', ' . ( 'count' === $badge_type ? $badge_text . ' ' : '' ) . $badge_sr ) );
						?>
					</span>
				<?php endif; ?>
			</<?php echo esc_html( $tag ); ?>>
			<?php if ( 'none' !== $badge_type ) : ?>
				<span class="xtra-cbtn__badge xtra-cbtn__badge--<?php echo esc_attr( $badge_type ); ?>" aria-hidden="true"><?php echo 'count' === $badge_type ? esc_html( $badge_text ) : ''; ?></span>
			<?php endif; ?>
		</span>
		<?php
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$effect = isset( $settings['effect'] ) ? (string) $settings['effect'] : 'fill-left';
		$effect = in_array( $effect, $this->get_effect_values(), true ) ? $effect : 'fill-left';

		$mode  = ( isset( $settings['mode'] ) && 'dual' === $settings['mode'] ) ? 'dual' : 'single';
		$size  = isset( $settings['size'] ) && in_array( $settings['size'], array( 'xs', 'sm', 'md', 'lg', 'xl' ), true ) ? $settings['size'] : 'md';
		$merge = 'dual' === $mode && isset( $settings['dual_style'] ) && 'merged' === $settings['dual_style'];

		$badge_pos = isset( $settings['badge_position'] ) && in_array( $settings['badge_position'], array( 'top-right', 'top-left', 'bottom-right', 'bottom-left' ), true ) ? $settings['badge_position'] : 'top-right';

		$classes = array(
			'xtra-cbtn',
			'xtra-cbtn--mode-' . $mode,
			'xtra-cbtn--fx-' . $effect,
			'xtra-cbtn--size-' . $size,
			'xtra-cbtn--badge-' . $badge_pos,
		);
		if ( $merge ) {
			$classes[] = 'xtra-cbtn--merged';
		}
		if ( 'yes' === ( $settings['badge_pulse'] ?? '' ) ) {
			$classes[] = 'xtra-cbtn--badge-pulse';
		}

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'       => $classes,
				'data-effect' => $effect,
			)
		);

		if ( 'yes' === ( $settings['loading_on_click'] ?? '' ) ) {
			$duration = isset( $settings['loading_duration']['size'] ) ? (int) $settings['loading_duration']['size'] : 1800;
			$this->add_render_attribute(
				'wrapper',
				array(
					'data-loading'    => 'yes',
					'data-loading-ms' => (string) max( 300, min( 10000, $duration ) ),
				)
			);
		}

		if ( 'magnetic' === $effect ) {
			$strength = isset( $settings['magnetic_strength']['size'] ) ? (float) $settings['magnetic_strength']['size'] : 0.3;
			$this->add_render_attribute( 'wrapper', 'data-magnetic', (string) max( 0.05, min( 1, $strength ) ) );
		}

		$show_divider = 'dual' === $mode && 'yes' === ( $settings['divider_show'] ?? 'yes' );
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<div class="xtra-cbtn__group"<?php echo 'dual' === $mode ? ' role="group"' : ''; ?>>
				<?php $this->render_button( 'a', $settings, $effect ); ?>
				<?php if ( $show_divider ) : ?>
					<?php if ( isset( $settings['divider_type'] ) && 'icon' === $settings['divider_type'] && ! empty( $settings['divider_icon']['value'] ) ) : ?>
						<span class="xtra-cbtn__divider xtra-cbtn__divider--icon" aria-hidden="true"><?php Icons_Manager::render_icon( $settings['divider_icon'], array( 'aria-hidden' => 'true' ) ); ?></span>
					<?php elseif ( ! empty( $settings['divider_text'] ) ) : ?>
						<span class="xtra-cbtn__divider xtra-cbtn__divider--text"><?php echo esc_html( $settings['divider_text'] ); ?></span>
					<?php endif; ?>
				<?php endif; ?>
				<?php
				if ( 'dual' === $mode ) {
					$this->render_button( 'b', $settings, $effect );
				}
				?>
			</div>
		</div>
		<?php
	}
}
