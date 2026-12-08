<?php
namespace Xtra\Addons\Widgets;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Css_Filter;
use Elementor\Group_Control_Image_Size;
use Elementor\Group_Control_Typography;
use Elementor\Icons_Manager;
use Elementor\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Flip Box — two-faced card with 10 CSS effects (3D flips, door, cube, slide, push, zoom, fade, spin),
 * hover / click / keyboard-focus / scroll triggers, touch affordance and full a11y.
 */
class Flip_Box extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-flip-box';
	}

	public function get_title(): string {
		return esc_html__( 'Flip Box', 'talindo-addons-for-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-flip-box';
	}

	public function get_categories(): array {
		return array( 'xtra-creative' );
	}

	public function get_keywords(): array {
		return array( 'flip', 'box', 'card', 'cube', 'door', 'reveal', '3d', 'hover', 'xtra' );
	}

	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/flip-box/';
	}

	public function get_script_depends(): array {
		return array( 'xtra-flip-box' );
	}

	public function get_style_depends(): array {
		return array( 'xtra-flip-box', 'xtra-base' );
	}

	public function has_widget_inner_wrapper(): bool {
		return false;
	}

	protected function is_dynamic_content(): bool {
		return false;
	}

	/**
	 * Effect slug => label.
	 *
	 * @return array<string,string>
	 */
	private function get_effects(): array {
		return array(
			'flip-h'        => esc_html__( 'Flip Horizontal', 'talindo-addons-for-elementor' ),
			'flip-v'        => esc_html__( 'Flip Vertical', 'talindo-addons-for-elementor' ),
			'flip-diagonal' => esc_html__( 'Flip Diagonal', 'talindo-addons-for-elementor' ),
			'door'          => esc_html__( 'Door (3D Swing)', 'talindo-addons-for-elementor' ),
			'cube'          => esc_html__( 'Cube (3D Rotate)', 'talindo-addons-for-elementor' ),
			'slide'         => esc_html__( 'Slide Over', 'talindo-addons-for-elementor' ),
			'push'          => esc_html__( 'Push', 'talindo-addons-for-elementor' ),
			'zoom'          => esc_html__( 'Zoom In', 'talindo-addons-for-elementor' ),
			'fade'          => esc_html__( 'Fade', 'talindo-addons-for-elementor' ),
			'spin'          => esc_html__( 'Spin', 'talindo-addons-for-elementor' ),
		);
	}

	/**
	 * Build a `{{TOP}}{{UNIT}} ...` dimensions declaration.
	 */
	private function box( string $prop ): string {
		return $prop . ': {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};';
	}

	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	/* ---------------------------------------------------------------------
	 * CONTENT TAB
	 * ------------------------------------------------------------------ */

	private function register_content_controls(): void {
		$this->register_face_content(
			'front',
			esc_html__( 'Front Face', 'talindo-addons-for-elementor' ),
			array(
				'media_type'  => 'icon',
				'icon'        => array(
					'value'   => 'fas fa-rocket',
					'library' => 'fa-solid',
				),
				'badge'       => '',
				'title'       => esc_html__( 'Launch Faster', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Everything you need to build beautiful pages, minus the busywork. Hover to see how.', 'talindo-addons-for-elementor' ),
				'show_button' => '',
				'button_text' => esc_html__( 'Learn More', 'talindo-addons-for-elementor' ),
				'button_url'  => array( 'url' => '' ),
			)
		);

		$this->register_face_content(
			'back',
			esc_html__( 'Back Face', 'talindo-addons-for-elementor' ),
			array(
				'media_type'  => 'none',
				'icon'        => array(
					'value'   => 'fas fa-bolt',
					'library' => 'fa-solid',
				),
				'badge'       => '',
				'title'       => esc_html__( 'Ship in Days, Not Weeks', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Pre-built blocks, responsive by default and accessible out of the box. Start from a template and make it yours.', 'talindo-addons-for-elementor' ),
				'show_button' => 'yes',
				'button_text' => esc_html__( 'Get Started', 'talindo-addons-for-elementor' ),
				'button_url'  => array( 'url' => '#' ),
			)
		);

		$this->register_behavior_controls();
		$this->register_size_controls();
		$this->register_a11y_controls();
	}

	/**
	 * Content controls for one face (front / back).
	 *
	 * @param string               $face     front|back.
	 * @param string               $label    Section label.
	 * @param array<string,mixed>  $defaults Demo content.
	 */
	private function register_face_content( string $face, string $label, array $defaults ): void {
		$p = $face . '_';

		$this->start_controls_section(
			'section_' . $face,
			array(
				'label' => $label,
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			$p . 'media_type',
			array(
				'label'   => esc_html__( 'Media', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::CHOOSE,
				'toggle'  => false,
				'default' => $defaults['media_type'],
				'options' => array(
					'none'  => array(
						'title' => esc_html__( 'None', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-ban',
					),
					'icon'  => array(
						'title' => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-star',
					),
					'image' => array(
						'title' => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-image',
					),
				),
			)
		);

		$this->add_control(
			$p . 'icon',
			array(
				'label'     => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::ICONS,
				'default'   => $defaults['icon'],
				'condition' => array( $p . 'media_type' => 'icon' ),
			)
		);

		$this->add_control(
			$p . 'image',
			array(
				'label'     => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::MEDIA,
				'default'   => array( 'url' => Utils::get_placeholder_image_src() ),
				'dynamic'   => array( 'active' => true ),
				'condition' => array( $p . 'media_type' => 'image' ),
			)
		);

		$this->add_group_control(
			Group_Control_Image_Size::get_type(),
			array(
				'name'      => $p . 'image',
				'default'   => 'medium_large',
				'separator' => 'none',
				'condition' => array( $p . 'media_type' => 'image' ),
			)
		);

		$this->add_control(
			$p . 'badge',
			array(
				'label'       => esc_html__( 'Badge', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => $defaults['badge'],
				'placeholder' => esc_html__( 'e.g. New, -20%, Hot', 'talindo-addons-for-elementor' ),
				'dynamic'     => array( 'active' => true ),
				'separator'   => 'before',
			)
		);

		$this->add_control(
			$p . 'badge_position',
			array(
				'label'     => esc_html__( 'Badge Position', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'inline',
				'options'   => array(
					'inline' => esc_html__( 'Above Title', 'talindo-addons-for-elementor' ),
					'start'  => esc_html__( 'Corner: Start', 'talindo-addons-for-elementor' ),
					'end'    => esc_html__( 'Corner: End', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( $p . 'badge!' => '' ),
			)
		);

		$this->add_control(
			$p . 'title',
			array(
				'label'       => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => $defaults['title'],
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
				'separator'   => 'before',
			)
		);

		$this->add_control(
			$p . 'title_tag',
			array(
				'label'   => esc_html__( 'Title HTML Tag', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'h3',
				'options' => array(
					'h1'   => 'H1',
					'h2'   => 'H2',
					'h3'   => 'H3',
					'h4'   => 'H4',
					'h5'   => 'H5',
					'h6'   => 'H6',
					'div'  => 'div',
					'span' => 'span',
					'p'    => 'p',
				),
			)
		);

		$this->add_control(
			$p . 'description',
			array(
				'label'       => esc_html__( 'Description', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXTAREA,
				'default'     => $defaults['description'],
				'rows'        => 4,
				'dynamic'     => array( 'active' => true ),
				'description' => esc_html__( 'Basic HTML is allowed.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			$p . 'show_button',
			array(
				'label'        => esc_html__( 'Show Button', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => $defaults['show_button'],
				'separator'    => 'before',
			)
		);

		$this->add_control(
			$p . 'button_text',
			array(
				'label'     => esc_html__( 'Button Text', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => $defaults['button_text'],
				'dynamic'   => array( 'active' => true ),
				'condition' => array( $p . 'show_button' => 'yes' ),
			)
		);

		$this->add_control(
			$p . 'button_link',
			array(
				'label'       => esc_html__( 'Button Link', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'default'     => $defaults['button_url'],
				'placeholder' => esc_html__( 'https://your-link.com', 'talindo-addons-for-elementor' ),
				'dynamic'     => array( 'active' => true ),
				'condition'   => array( $p . 'show_button' => 'yes' ),
			)
		);

		$this->add_control(
			$p . 'button_icon',
			array(
				'label'        => esc_html__( 'Button Icon', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::ICONS,
				'skip_default' => true,
				'condition'    => array( $p . 'show_button' => 'yes' ),
			)
		);

		$this->add_control(
			$p . 'button_icon_pos',
			array(
				'label'     => esc_html__( 'Icon Position', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'after',
				'options'   => array(
					'before' => esc_html__( 'Before Text', 'talindo-addons-for-elementor' ),
					'after'  => esc_html__( 'After Text', 'talindo-addons-for-elementor' ),
				),
				'condition' => array(
					$p . 'show_button'         => 'yes',
					$p . 'button_icon[value]!' => '',
				),
			)
		);

		$this->end_controls_section();
	}

	private function register_behavior_controls(): void {
		$this->start_controls_section(
			'section_behavior',
			array(
				'label' => esc_html__( 'Flip Behavior', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'trigger',
			array(
				'label'       => esc_html__( 'Flip Trigger', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'hover',
				'options'     => array(
					'hover'  => esc_html__( 'Hover (also on keyboard focus)', 'talindo-addons-for-elementor' ),
					'click'  => esc_html__( 'Click / Tap', 'talindo-addons-for-elementor' ),
					'focus'  => esc_html__( 'Focus Within (keyboard)', 'talindo-addons-for-elementor' ),
					'scroll' => esc_html__( 'Auto-flip Once on Scroll Into View', 'talindo-addons-for-elementor' ),
				),
				'description' => esc_html__( 'On touch devices a tap always flips the card and a flip button is shown.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'effect',
			array(
				'label'   => esc_html__( 'Effect', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'flip-h',
				'options' => $this->get_effects(),
			)
		);

		$this->add_control(
			'flip_direction',
			array(
				'label'     => esc_html__( 'Flip Direction', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'fwd',
				'options'   => array(
					'fwd' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ),
					'rev' => esc_html__( 'Reverse', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'effect' => array( 'flip-h', 'flip-v', 'flip-diagonal', 'spin' ) ),
			)
		);

		$this->add_control(
			'direction',
			array(
				'label'       => esc_html__( 'Direction', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'right',
				'options'     => array(
					'right' => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
					'left'  => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
					'up'    => esc_html__( 'Up', 'talindo-addons-for-elementor' ),
					'down'  => esc_html__( 'Down', 'talindo-addons-for-elementor' ),
				),
				'description' => esc_html__( 'Slide / Push: the way the back face travels. Door: the free edge swings toward this side. Cube: the way the cube turns.', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'effect' => array( 'slide', 'push', 'door', 'cube' ) ),
			)
		);

		$this->add_control(
			'sticky',
			array(
				'label'        => esc_html__( 'Stay Flipped on Click', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Hover mode: a click pins the card flipped until clicked again. Click mode: off means the card flips back when you click outside it or press Esc.', 'talindo-addons-for-elementor' ),
				'condition'    => array( 'trigger' => array( 'hover', 'click' ) ),
			)
		);

		$this->add_control(
			'auto_delay',
			array(
				'label'      => esc_html__( 'Flip Delay (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 0,
						'max'  => 5000,
						'step' => 100,
					),
				),
				'default'    => array(
					'size' => 600,
					'unit' => 'px',
				),
				'condition'  => array( 'trigger' => 'scroll' ),
			)
		);

		$this->add_control(
			'auto_threshold',
			array(
				'label'      => esc_html__( 'Visible Before Flipping (%)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( '%' ),
				'range'      => array(
					'%' => array(
						'min' => 10,
						'max' => 100,
					),
				),
				'default'    => array(
					'size' => 60,
					'unit' => '%',
				),
				'condition'  => array( 'trigger' => 'scroll' ),
			)
		);

		$this->add_control(
			'animation_heading',
			array(
				'label'     => esc_html__( 'Motion', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'perspective',
			array(
				'label'       => esc_html__( 'Perspective', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'range'       => array(
					'px' => array(
						'min'  => 300,
						'max'  => 3000,
						'step' => 50,
					),
				),
				'default'     => array(
					'size' => 1200,
					'unit' => 'px',
				),
				'description' => esc_html__( 'Lower = more dramatic depth.', 'talindo-addons-for-elementor' ),
				'selectors'   => array( '{{WRAPPER}} .xtra-flip-box' => '--xtra-fb-persp: {{SIZE}}{{UNIT}};' ),
				'condition'   => array( 'effect' => array( 'flip-h', 'flip-v', 'flip-diagonal', 'door', 'cube' ) ),
			)
		);

		$this->add_control(
			'xtra_flip_duration',
			array(
				'label'      => esc_html__( 'Duration (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 100,
						'max'  => 2000,
						'step' => 50,
					),
				),
				'default'    => array(
					'size' => 650,
					'unit' => 'px',
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-flip-box' => '--xtra-fb-dur: {{SIZE}}ms;' ),
			)
		);

		$this->add_control(
			'xtra_flip_easing',
			array(
				'label'                => esc_html__( 'Easing', 'talindo-addons-for-elementor' ),
				'type'                 => Controls_Manager::SELECT,
				'default'              => 'smooth',
				'options'              => array(
					'smooth' => esc_html__( 'Smooth', 'talindo-addons-for-elementor' ),
					'ease'   => esc_html__( 'Ease', 'talindo-addons-for-elementor' ),
					'in-out' => esc_html__( 'Ease In-Out', 'talindo-addons-for-elementor' ),
					'out'    => esc_html__( 'Ease Out', 'talindo-addons-for-elementor' ),
					'expo'   => esc_html__( 'Expo Out', 'talindo-addons-for-elementor' ),
					'bounce' => esc_html__( 'Back (Overshoot)', 'talindo-addons-for-elementor' ),
					'linear' => esc_html__( 'Linear', 'talindo-addons-for-elementor' ),
				),
				'selectors_dictionary' => array(
					'smooth' => 'cubic-bezier(.4, 0, .2, 1)',
					'ease'   => 'ease',
					'in-out' => 'ease-in-out',
					'out'    => 'ease-out',
					'expo'   => 'cubic-bezier(.16, 1, .3, 1)',
					'bounce' => 'cubic-bezier(.34, 1.56, .64, 1)',
					'linear' => 'linear',
				),
				'selectors'            => array( '{{WRAPPER}} .xtra-flip-box' => '--xtra-fb-ease: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'show_toggle',
			array(
				'label'       => esc_html__( 'Flip Button', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'auto',
				'options'     => array(
					'auto'   => esc_html__( 'Auto (Click mode & touch devices)', 'talindo-addons-for-elementor' ),
					'always' => esc_html__( 'Always Visible', 'talindo-addons-for-elementor' ),
				),
				'description' => esc_html__( 'A small corner button that flips the card. It is the keyboard / touch affordance.', 'talindo-addons-for-elementor' ),
				'separator'   => 'before',
			)
		);

		$this->add_control(
			'toggle_position',
			array(
				'label'   => esc_html__( 'Flip Button Position', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'br',
				'options' => array(
					'tr' => esc_html__( 'Top End', 'talindo-addons-for-elementor' ),
					'tl' => esc_html__( 'Top Start', 'talindo-addons-for-elementor' ),
					'br' => esc_html__( 'Bottom End', 'talindo-addons-for-elementor' ),
					'bl' => esc_html__( 'Bottom Start', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->end_controls_section();
	}

	private function register_size_controls(): void {
		$this->start_controls_section(
			'section_size',
			array(
				'label' => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_responsive_control(
			'box_height',
			array(
				'label'       => esc_html__( 'Height', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px', 'vh', 'em', 'rem' ),
				'range'       => array(
					'px'  => array(
						'min' => 120,
						'max' => 900,
					),
					'vh'  => array(
						'min' => 10,
						'max' => 100,
					),
					'em'  => array(
						'min' => 8,
						'max' => 60,
					),
					'rem' => array(
						'min' => 8,
						'max' => 60,
					),
				),
				'default'     => array(
					'size' => 340,
					'unit' => 'px',
				),
				'description' => esc_html__( 'Minimum height. The box grows automatically when either face has more content.', 'talindo-addons-for-elementor' ),
				'selectors'   => array( '{{WRAPPER}} .xtra-flip-box' => '--xtra-fb-height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'fixed_height',
			array(
				'label'        => esc_html__( 'Fixed Height (scroll if needed)', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Locks the box to exactly the height above; overflowing content scrolls inside the face.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_a11y_controls(): void {
		$this->start_controls_section(
			'section_a11y',
			array(
				'label' => esc_html__( 'Accessibility & Editing', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'aria_label',
			array(
				'label'       => esc_html__( 'Accessible Label', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => esc_html__( 'Defaults to the front title', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'toggle_label',
			array(
				'label'       => esc_html__( 'Flip Button Label', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Flip card', 'talindo-addons-for-elementor' ),
				'label_block' => true,
			)
		);

		$this->add_control(
			'preview_back',
			array(
				'label'        => esc_html__( 'Show Back Face (editor only)', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Keeps the card flipped while editing so you can style the back face. Ignored on the live page.', 'talindo-addons-for-elementor' ),
				'separator'    => 'before',
			)
		);

		$this->end_controls_section();
	}

	/* ---------------------------------------------------------------------
	 * STYLE TAB
	 * ------------------------------------------------------------------ */

	private function register_style_controls(): void {
		$this->register_card_style();

		$faces = array(
			'front' => esc_html__( 'Front', 'talindo-addons-for-elementor' ),
			'back'  => esc_html__( 'Back', 'talindo-addons-for-elementor' ),
		);
		foreach ( $faces as $face => $label ) {
			$this->register_face_style( $face, $label );
		}

		$this->register_toggle_style();
	}

	private function register_card_style(): void {
		$root = '{{WRAPPER}} .xtra-flip-box';

		$this->start_controls_section(
			'section_style_card',
			array(
				'label' => esc_html__( 'Card', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'card_radius',
			array(
				'label'       => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::DIMENSIONS,
				'size_units'  => array( 'px', '%', 'em', 'rem' ),
				'selectors'   => array( $root => $this->box( 'border-radius' ) ),
				'description' => esc_html__( 'Clips both faces; shared by the slide / push / zoom effects.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->start_controls_tabs( 'card_tabs' );

		$this->start_controls_tab(
			'card_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'card_shadow',
				'selector' => $root,
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'card_tab_flipped',
			array( 'label' => esc_html__( 'Flipped', 'talindo-addons-for-elementor' ) )
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'card_shadow_flipped',
				'selector' => $root . '.is-flipped',
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->end_controls_section();
	}

	/**
	 * All style sections for one face.
	 *
	 * @param string $face  front|back.
	 * @param string $label Human label.
	 */
	private function register_face_style( string $face, string $label ): void {
		$p    = $face . '_';
		$f    = '{{WRAPPER}} .xtra-flip-box__face--' . $face;
		$body = $f . ' .xtra-flip-box__body';

		$section_label = static function ( string $what ) use ( $label ) {
			/* translators: 1: face name (Front / Back), 2: element name. */
			return sprintf( esc_html__( '%1$s: %2$s', 'talindo-addons-for-elementor' ), $label, $what );
		};

		/* ---- Box ---- */
		$this->start_controls_section(
			'section_style_' . $p . 'box',
			array(
				'label' => $section_label( esc_html__( 'Box', 'talindo-addons-for-elementor' ) ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			$p . 'align',
			array(
				'label'                => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
				'type'                 => Controls_Manager::CHOOSE,
				'options'              => array(
					'left'   => array(
						'title' => esc_html__( 'Start', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => esc_html__( 'End', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'              => 'center',
				'selectors_dictionary' => array(
					'left'   => 'align-items: flex-start; text-align: start;',
					'center' => 'align-items: center; text-align: center;',
					'right'  => 'align-items: flex-end; text-align: end;',
				),
				'selectors'            => array( $body => '{{VALUE}}' ),
			)
		);

		$this->add_responsive_control(
			$p . 'valign',
			array(
				'label'                => esc_html__( 'Vertical Alignment', 'talindo-addons-for-elementor' ),
				'type'                 => Controls_Manager::CHOOSE,
				'options'              => array(
					'flex-start'    => array(
						'title' => esc_html__( 'Top', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-v-align-top',
					),
					'center'        => array(
						'title' => esc_html__( 'Middle', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-v-align-middle',
					),
					'flex-end'      => array(
						'title' => esc_html__( 'Bottom', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-v-align-bottom',
					),
					'space-between' => array(
						'title' => esc_html__( 'Space Between', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-v-align-stretch',
					),
				),
				'default'              => 'center',
				'selectors_dictionary' => array(
					'flex-start'    => 'flex-start',
					'center'        => 'safe center',
					'flex-end'      => 'safe flex-end',
					'space-between' => 'space-between',
				),
				'selectors'            => array( $body => 'justify-content: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			$p . 'gap',
			array(
				'label'      => esc_html__( 'Content Gap', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 60,
					),
				),
				'selectors'  => array( $body => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'      => $p . 'bg',
				'types'     => array( 'classic', 'gradient' ),
				'selector'  => $f,
				'separator' => 'before',
			)
		);

		$this->add_control(
			$p . 'overlay_heading',
			array(
				'label'     => esc_html__( 'Overlay (over background image)', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => $p . 'overlay',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => $f . '::before',
			)
		);

		$this->add_control(
			$p . 'overlay_opacity',
			array(
				'label'     => esc_html__( 'Overlay Opacity', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min'  => 0,
						'max'  => 1,
						'step' => 0.05,
					),
				),
				'selectors' => array( $f . '::before' => 'opacity: {{SIZE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'      => $p . 'border',
				'selector'  => $f,
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			$p . 'radius',
			array(
				'label'       => esc_html__( 'Border Radius (override)', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::DIMENSIONS,
				'size_units'  => array( 'px', '%', 'em', 'rem' ),
				'selectors'   => array( $f . ', ' . $f . '::before' => $this->box( 'border-radius' ) ),
				'description' => esc_html__( 'Leave empty to follow the Card radius.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'      => $p . 'shadow',
				'selector'  => $f,
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			$p . 'padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem', '%' ),
				'selectors'  => array( $body => $this->box( 'padding' ) ),
				'separator'  => 'before',
			)
		);

		$this->end_controls_section();

		/* ---- Icon / Image ---- */
		$this->start_controls_section(
			'section_style_' . $p . 'media',
			array(
				'label'     => $section_label( esc_html__( 'Icon & Image', 'talindo-addons-for-elementor' ) ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( $p . 'media_type!' => 'none' ),
			)
		);

		$icon = $f . ' .xtra-flip-box__icon';
		$img  = $f . ' .xtra-flip-box__image';

		$this->add_responsive_control(
			$p . 'icon_size',
			array(
				'label'      => esc_html__( 'Icon Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px' => array(
						'min' => 12,
						'max' => 160,
					),
				),
				'selectors'  => array(
					$icon          => 'font-size: {{SIZE}}{{UNIT}};',
					$icon . ' svg' => 'width: 1em; height: 1em;',
				),
				'condition'  => array( $p . 'media_type' => 'icon' ),
			)
		);

		$this->add_control(
			$p . 'icon_color',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					$icon          => 'color: {{VALUE}};',
					$icon . ' svg' => 'fill: currentColor;',
				),
				'condition' => array( $p . 'media_type' => 'icon' ),
			)
		);

		$this->add_control(
			$p . 'icon_bg',
			array(
				'label'     => esc_html__( 'Icon Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $icon => 'background-color: {{VALUE}};' ),
				'condition' => array( $p . 'media_type' => 'icon' ),
			)
		);

		$this->add_responsive_control(
			$p . 'icon_box',
			array(
				'label'       => esc_html__( 'Icon Box Size', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px', 'em', 'rem' ),
				'range'       => array(
					'px' => array(
						'min' => 24,
						'max' => 240,
					),
				),
				'description' => esc_html__( 'Width and height of the icon background.', 'talindo-addons-for-elementor' ),
				'selectors'   => array( $icon => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
				'condition'   => array( $p . 'media_type' => 'icon' ),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'      => $p . 'icon_border',
				'selector'  => $icon,
				'condition' => array( $p . 'media_type' => 'icon' ),
			)
		);

		$this->add_responsive_control(
			$p . 'icon_radius',
			array(
				'label'      => esc_html__( 'Icon Box Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( $icon => $this->box( 'border-radius' ) ),
				'condition'  => array( $p . 'media_type' => 'icon' ),
			)
		);

		$this->add_responsive_control(
			$p . 'image_width',
			array(
				'label'      => esc_html__( 'Image Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'rem' ),
				'range'      => array(
					'px' => array(
						'min' => 20,
						'max' => 600,
					),
					'%'  => array(
						'min' => 10,
						'max' => 100,
					),
				),
				'selectors'  => array( $img => 'width: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( $p . 'media_type' => 'image' ),
			)
		);

		$this->add_responsive_control(
			$p . 'image_height',
			array(
				'label'      => esc_html__( 'Image Height', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'rem', 'vh' ),
				'range'      => array(
					'px' => array(
						'min' => 20,
						'max' => 600,
					),
				),
				'selectors'  => array( $img . ' img' => 'height: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( $p . 'media_type' => 'image' ),
			)
		);

		$this->add_control(
			$p . 'image_fit',
			array(
				'label'     => esc_html__( 'Object Fit', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'cover',
				'options'   => array(
					'cover'   => esc_html__( 'Cover', 'talindo-addons-for-elementor' ),
					'contain' => esc_html__( 'Contain', 'talindo-addons-for-elementor' ),
					'fill'    => esc_html__( 'Fill', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array( $img . ' img' => 'object-fit: {{VALUE}};' ),
				'condition' => array( $p . 'media_type' => 'image' ),
			)
		);

		$this->add_responsive_control(
			$p . 'image_radius',
			array(
				'label'      => esc_html__( 'Image Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( $img . ', ' . $img . ' img' => $this->box( 'border-radius' ) ),
				'condition'  => array( $p . 'media_type' => 'image' ),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'      => $p . 'image_border',
				'selector'  => $img . ' img',
				'condition' => array( $p . 'media_type' => 'image' ),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'      => $p . 'image_shadow',
				'selector'  => $img . ' img',
				'condition' => array( $p . 'media_type' => 'image' ),
			)
		);

		$this->add_group_control(
			Group_Control_Css_Filter::get_type(),
			array(
				'name'      => $p . 'image_filter',
				'selector'  => $img . ' img',
				'condition' => array( $p . 'media_type' => 'image' ),
			)
		);

		$this->add_responsive_control(
			$p . 'media_spacing',
			array(
				'label'      => esc_html__( 'Spacing Below', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 80,
					),
				),
				'selectors'  => array( $f . ' .xtra-flip-box__media' => 'margin-block-end: {{SIZE}}{{UNIT}};' ),
				'separator'  => 'before',
			)
		);

		$this->end_controls_section();

		/* ---- Badge ---- */
		$badge = $f . ' .xtra-flip-box__badge';

		$this->start_controls_section(
			'section_style_' . $p . 'badge',
			array(
				'label'     => $section_label( esc_html__( 'Badge', 'talindo-addons-for-elementor' ) ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( $p . 'badge!' => '' ),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => $p . 'badge_typography',
				'selector' => $badge,
			)
		);

		$this->add_control(
			$p . 'badge_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $badge => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			$p . 'badge_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $badge => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => $p . 'badge_border',
				'selector' => $badge,
			)
		);

		$this->add_responsive_control(
			$p . 'badge_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( $badge => $this->box( 'border-radius' ) ),
			)
		);

		$this->add_responsive_control(
			$p . 'badge_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array( $badge => $this->box( 'padding' ) ),
			)
		);

		$this->add_responsive_control(
			$p . 'badge_offset',
			array(
				'label'       => esc_html__( 'Corner Offset', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px', 'em', 'rem' ),
				'range'       => array(
					'px' => array(
						'min' => 0,
						'max' => 60,
					),
				),
				'description' => esc_html__( 'Distance from the card edge when the badge is placed in a corner.', 'talindo-addons-for-elementor' ),
				'selectors'   => array(
					$f . ' .xtra-flip-box__badge--start' => 'inset-block-start: {{SIZE}}{{UNIT}}; inset-inline-start: {{SIZE}}{{UNIT}};',
					$f . ' .xtra-flip-box__badge--end'   => 'inset-block-start: {{SIZE}}{{UNIT}}; inset-inline-end: {{SIZE}}{{UNIT}};',
				),
				'condition'   => array( $p . 'badge_position!' => 'inline' ),
			)
		);

		$this->end_controls_section();

		/* ---- Title ---- */
		$this->start_controls_section(
			'section_style_' . $p . 'title',
			array(
				'label'     => $section_label( esc_html__( 'Title', 'talindo-addons-for-elementor' ) ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( $p . 'title!' => '' ),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => $p . 'title_typography',
				'selector' => $f . ' .xtra-flip-box__title',
			)
		);

		$this->add_control(
			$p . 'title_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $f . ' .xtra-flip-box__title' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Text_Shadow::get_type(),
			array(
				'name'     => $p . 'title_text_shadow',
				'selector' => $f . ' .xtra-flip-box__title',
			)
		);

		$this->add_responsive_control(
			$p . 'title_margin',
			array(
				'label'      => esc_html__( 'Margin', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array( $f . ' .xtra-flip-box__title' => $this->box( 'margin' ) ),
			)
		);

		$this->end_controls_section();

		/* ---- Description ---- */
		$this->start_controls_section(
			'section_style_' . $p . 'desc',
			array(
				'label'     => $section_label( esc_html__( 'Description', 'talindo-addons-for-elementor' ) ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( $p . 'description!' => '' ),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => $p . 'desc_typography',
				'selector' => $f . ' .xtra-flip-box__desc',
			)
		);

		$this->add_control(
			$p . 'desc_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $f . ' .xtra-flip-box__desc' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			$p . 'desc_margin',
			array(
				'label'      => esc_html__( 'Margin', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array( $f . ' .xtra-flip-box__desc' => $this->box( 'margin' ) ),
			)
		);

		$this->end_controls_section();

		/* ---- Button ---- */
		$btn = $f . ' .xtra-flip-box__btn';

		$this->start_controls_section(
			'section_style_' . $p . 'button',
			array(
				'label'     => $section_label( esc_html__( 'Button', 'talindo-addons-for-elementor' ) ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( $p . 'show_button' => 'yes' ),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => $p . 'btn_typography',
				'selector' => $btn,
			)
		);

		$this->start_controls_tabs( $p . 'btn_tabs' );

		$this->start_controls_tab(
			$p . 'btn_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			$p . 'btn_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $btn => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => $p . 'btn_bg',
				'types'    => array( 'classic', 'gradient' ),
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector' => $btn,
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			$p . 'btn_tab_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			$p . 'btn_color_hover',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $btn . ':hover, ' . $btn . ':focus-visible' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => $p . 'btn_bg_hover',
				'types'    => array( 'classic', 'gradient' ),
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector' => $btn . ':hover, ' . $btn . ':focus-visible',
			)
		);

		$this->add_control(
			$p . 'btn_border_hover',
			array(
				'label'     => esc_html__( 'Border Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $btn . ':hover, ' . $btn . ':focus-visible' => 'border-color: {{VALUE}};' ),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'      => $p . 'btn_border',
				'selector'  => $btn,
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			$p . 'btn_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( $btn => $this->box( 'border-radius' ) ),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => $p . 'btn_shadow',
				'selector' => $btn,
			)
		);

		$this->add_responsive_control(
			$p . 'btn_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array( $btn => $this->box( 'padding' ) ),
			)
		);

		$this->add_responsive_control(
			$p . 'btn_margin',
			array(
				'label'      => esc_html__( 'Margin', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array( $btn => $this->box( 'margin' ) ),
			)
		);

		$this->add_responsive_control(
			$p . 'btn_icon_gap',
			array(
				'label'      => esc_html__( 'Icon Gap', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 30,
					),
				),
				'selectors'  => array( $btn => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			$p . 'btn_transition',
			array(
				'label'      => esc_html__( 'Transition (s)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array(
					's' => array(
						'min'  => 0,
						'max'  => 1,
						'step' => 0.05,
					),
				),
				'default'    => array(
					'size' => 0.25,
					'unit' => 's',
				),
				'selectors'  => array( $btn => 'transition-duration: {{SIZE}}{{UNIT}};' ),
				'separator'  => 'before',
			)
		);

		$this->end_controls_section();
	}

	private function register_toggle_style(): void {
		$btn = '{{WRAPPER}} .xtra-flip-box__toggle';

		$this->start_controls_section(
			'section_style_toggle',
			array(
				'label' => esc_html__( 'Flip Button', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'toggle_size',
			array(
				'label'      => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 28,
						'max' => 72,
					),
				),
				'selectors'  => array( $btn => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'toggle_icon_size',
			array(
				'label'      => esc_html__( 'Icon Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 10,
						'max' => 40,
					),
				),
				'selectors'  => array( $btn . ' svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'toggle_offset',
			array(
				'label'      => esc_html__( 'Offset', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 60,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-flip-box' => '--xtra-fb-toggle-offset: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->start_controls_tabs( 'toggle_tabs' );

		$this->start_controls_tab(
			'toggle_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'toggle_color',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $btn => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'toggle_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $btn => 'background-color: {{VALUE}};' ),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'toggle_tab_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'toggle_color_hover',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $btn . ':hover, ' . $btn . ':focus-visible' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'toggle_bg_hover',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $btn . ':hover, ' . $btn . ':focus-visible' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'      => 'toggle_border',
				'selector'  => $btn,
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'toggle_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( $btn => $this->box( 'border-radius' ) ),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'toggle_shadow',
				'selector' => $btn,
			)
		);

		$this->end_controls_section();
	}

	/* ---------------------------------------------------------------------
	 * RENDER
	 * ------------------------------------------------------------------ */

	protected function render(): void {
		$s = $this->get_settings_for_display();

		$effect = isset( $s['effect'] ) && array_key_exists( $s['effect'], $this->get_effects() ) ? $s['effect'] : 'flip-h';

		$trigger = isset( $s['trigger'] ) && in_array( $s['trigger'], array( 'hover', 'click', 'focus', 'scroll' ), true ) ? $s['trigger'] : 'hover';

		if ( in_array( $effect, array( 'slide', 'push', 'door', 'cube' ), true ) ) {
			$dir = isset( $s['direction'] ) && in_array( $s['direction'], array( 'right', 'left', 'up', 'down' ), true ) ? $s['direction'] : 'right';
		} else {
			$dir = isset( $s['flip_direction'] ) && 'rev' === $s['flip_direction'] ? 'rev' : 'fwd';
		}

		$toggle_mode = ( isset( $s['show_toggle'] ) && 'always' === $s['show_toggle'] ) || in_array( $trigger, array( 'click', 'scroll' ), true ) ? 'always' : 'touch';
		$toggle_pos  = isset( $s['toggle_position'] ) && in_array( $s['toggle_position'], array( 'tr', 'tl', 'br', 'bl' ), true ) ? $s['toggle_position'] : 'br';
		$sticky      = ! empty( $s['sticky'] ) && 'yes' === $s['sticky'];
		$fixed       = ! empty( $s['fixed_height'] ) && 'yes' === $s['fixed_height'];
		$preview     = ! empty( $s['preview_back'] ) && 'yes' === $s['preview_back'] && \Elementor\Plugin::$instance->editor->is_edit_mode();

		$delay     = isset( $s['auto_delay']['size'] ) ? max( 0, min( 10000, absint( $s['auto_delay']['size'] ) ) ) : 600;
		$threshold = isset( $s['auto_threshold']['size'] ) ? max( 10, min( 100, absint( $s['auto_threshold']['size'] ) ) ) : 60;

		$label = isset( $s['aria_label'] ) ? trim( wp_strip_all_tags( (string) $s['aria_label'] ) ) : '';
		if ( '' === $label && isset( $s['front_title'] ) ) {
			$label = trim( wp_strip_all_tags( (string) $s['front_title'] ) );
		}
		if ( '' === $label ) {
			$label = esc_html__( 'Flip card', 'talindo-addons-for-elementor' );
		}

		$toggle_label = isset( $s['toggle_label'] ) && '' !== trim( (string) $s['toggle_label'] ) ? (string) $s['toggle_label'] : esc_html__( 'Flip card', 'talindo-addons-for-elementor' );

		$classes = array(
			'xtra-flip-box',
			'xtra-flip-box--effect-' . $effect,
			'xtra-flip-box--dir-' . $dir,
			'xtra-flip-box--trigger-' . $trigger,
			'xtra-flip-box--toggle-' . $toggle_mode,
		);
		if ( $fixed ) {
			$classes[] = 'xtra-flip-box--fixed';
		}
		if ( $preview ) {
			$classes[] = 'is-flipped';
		}

		$this->add_render_attribute(
			'root',
			array(
				'class'          => $classes,
				'role'           => 'group',
				'aria-label'     => $label,
				'data-trigger'   => $trigger,
				'data-effect'    => $effect,
				'data-sticky'    => $sticky ? 'yes' : 'no',
				'data-delay'     => (string) $delay,
				'data-threshold' => (string) $threshold,
			)
		);
		if ( $preview ) {
			$this->add_render_attribute( 'root', 'data-preview', '1' );
		}
		if ( in_array( $trigger, array( 'hover', 'focus' ), true ) ) {
			$this->add_render_attribute( 'root', 'tabindex', '0' );
		}
		?>
		<div <?php $this->print_render_attribute_string( 'root' ); ?>>
			<button type="button" class="xtra-flip-box__toggle xtra-flip-box__toggle--<?php echo esc_attr( $toggle_pos ); ?> xtra-focusable" aria-pressed="<?php echo $preview ? 'true' : 'false'; ?>" aria-label="<?php echo esc_attr( $toggle_label ); ?>">
				<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/></svg>
			</button>
			<div class="xtra-flip-box__inner">
				<?php
				$this->render_face( $s, 'front', $preview );
				$this->render_face( $s, 'back', ! $preview );
				?>
			</div>
			<span class="xtra-flip-box__live xtra-sr-only" aria-live="polite" aria-atomic="true"></span>
		</div>
		<?php
	}

	/**
	 * Render one face.
	 *
	 * @param array<string,mixed> $s      Settings for display.
	 * @param string              $face   front|back.
	 * @param bool                $hidden Whether the face starts hidden (aria-hidden + inert).
	 */
	private function render_face( array $s, string $face, bool $hidden ): void {
		$p   = $face . '_';
		$key = 'face_' . $face;

		// A classic (solid colour) face background must replace the built-in gradient — Elementor only emits background-color for it.
		$bg_type = isset( $s[ $p . 'bg_background' ] ) ? $s[ $p . 'bg_background' ] : '';
		$classes = array( 'xtra-flip-box__face', 'xtra-flip-box__face--' . $face );
		if ( 'classic' === $bg_type && empty( $s[ $p . 'bg_image' ]['url'] ) ) {
			$classes[] = 'has-solid-bg';
		}

		$this->add_render_attribute(
			$key,
			array(
				'class'       => $classes,
				'data-face'   => $face,
				'aria-hidden' => $hidden ? 'true' : 'false',
			)
		);
		if ( $hidden ) {
			$this->add_render_attribute( $key, 'inert', '' );
		}

		$media    = isset( $s[ $p . 'media_type' ] ) ? $s[ $p . 'media_type' ] : 'none';
		$badge    = isset( $s[ $p . 'badge' ] ) ? trim( (string) $s[ $p . 'badge' ] ) : '';
		$badge_at = isset( $s[ $p . 'badge_position' ] ) && in_array( $s[ $p . 'badge_position' ], array( 'inline', 'start', 'end' ), true ) ? $s[ $p . 'badge_position' ] : 'inline';
		$title    = isset( $s[ $p . 'title' ] ) ? (string) $s[ $p . 'title' ] : '';
		$tag      = Utils::validate_html_tag( isset( $s[ $p . 'title_tag' ] ) ? $s[ $p . 'title_tag' ] : 'h3' );
		$desc     = isset( $s[ $p . 'description' ] ) ? (string) $s[ $p . 'description' ] : '';
		$has_btn  = ! empty( $s[ $p . 'show_button' ] ) && 'yes' === $s[ $p . 'show_button' ] && ! empty( $s[ $p . 'button_text' ] );
		?>
		<div <?php $this->print_render_attribute_string( $key ); ?>>
			<?php if ( '' !== $badge && 'inline' !== $badge_at ) : ?>
				<span class="xtra-flip-box__badge xtra-flip-box__badge--<?php echo esc_attr( $badge_at ); ?>"><?php echo esc_html( $badge ); ?></span>
			<?php endif; ?>
			<div class="xtra-flip-box__body">
				<?php if ( 'icon' === $media && ! empty( $s[ $p . 'icon' ]['value'] ) ) : ?>
					<div class="xtra-flip-box__media xtra-flip-box__media--icon">
						<span class="xtra-flip-box__icon"><?php Icons_Manager::render_icon( $s[ $p . 'icon' ], array( 'aria-hidden' => 'true' ) ); ?></span>
					</div>
				<?php elseif ( 'image' === $media && ! empty( $s[ $p . 'image' ]['url'] ) ) : ?>
					<div class="xtra-flip-box__media xtra-flip-box__media--image">
						<div class="xtra-flip-box__image">
							<?php echo Group_Control_Image_Size::get_attachment_image_html( $s, $p . 'image', $p . 'image' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</div>
					</div>
				<?php endif; ?>

				<?php if ( '' !== $badge && 'inline' === $badge_at ) : ?>
					<span class="xtra-flip-box__badge xtra-flip-box__badge--inline"><?php echo esc_html( $badge ); ?></span>
				<?php endif; ?>

				<?php if ( '' !== $title ) : ?>
					<<?php echo esc_html( $tag ); ?> class="xtra-flip-box__title"><?php echo wp_kses_post( $title ); ?></<?php echo esc_html( $tag ); ?>>
				<?php endif; ?>

				<?php if ( '' !== $desc ) : ?>
					<div class="xtra-flip-box__desc"><?php echo wp_kses_post( nl2br( $desc ) ); ?></div>
				<?php endif; ?>

				<?php
				if ( $has_btn ) {
					$this->render_button( $s, $face );
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the face button (anchor when a URL is set, span otherwise).
	 *
	 * @param array<string,mixed> $s    Settings.
	 * @param string              $face front|back.
	 */
	private function render_button( array $s, string $face ): void {
		$p        = $face . '_';
		$key      = 'btn_' . $face;
		$link     = isset( $s[ $p . 'button_link' ] ) && is_array( $s[ $p . 'button_link' ] ) ? $s[ $p . 'button_link' ] : array();
		$has_link = ! empty( $link['url'] );
		$icon     = isset( $s[ $p . 'button_icon' ] ) && is_array( $s[ $p . 'button_icon' ] ) && ! empty( $s[ $p . 'button_icon' ]['value'] ) ? $s[ $p . 'button_icon' ] : null;
		$icon_pos = isset( $s[ $p . 'button_icon_pos' ] ) && 'before' === $s[ $p . 'button_icon_pos' ] ? 'before' : 'after';

		$this->add_render_attribute( $key, 'class', array( 'xtra-flip-box__btn', 'xtra-focusable' ) );
		if ( $has_link ) {
			$this->add_link_attributes( $key, $link );
			if ( ! empty( $link['is_external'] ) ) {
				$this->add_render_attribute( $key, 'rel', 'noopener' );
			}
		}
		$tag = $has_link ? 'a' : 'span';
		?>
		<<?php echo esc_html( $tag ); ?> <?php $this->print_render_attribute_string( $key ); ?>>
			<?php if ( $icon && 'before' === $icon_pos ) : ?>
				<span class="xtra-flip-box__btn-icon"><?php Icons_Manager::render_icon( $icon, array( 'aria-hidden' => 'true' ) ); ?></span>
			<?php endif; ?>
			<span class="xtra-flip-box__btn-text"><?php echo esc_html( $s[ $p . 'button_text' ] ); ?></span>
			<?php if ( $icon && 'after' === $icon_pos ) : ?>
				<span class="xtra-flip-box__btn-icon"><?php Icons_Manager::render_icon( $icon, array( 'aria-hidden' => 'true' ) ); ?></span>
			<?php endif; ?>
		</<?php echo esc_html( $tag ); ?>>
		<?php
	}
}
