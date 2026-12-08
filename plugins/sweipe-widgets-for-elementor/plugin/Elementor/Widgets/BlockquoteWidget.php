<?php
/**
 * Blockquote Widget
 *
 * Elementor widget for styled blockquotes.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use MobiusStudio\SweipeWidgets\Render\BlockquoteRenderer;
use Elementor\Controls_Manager;

/**
 * Class BlockquoteWidget
 *
 * Blockquote widget for Elementor.
 */
class BlockquoteWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-blockquote';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Blockquote', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-blockquote';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'blockquote', 'quote', 'testimonial', 'cite' );
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
		$this->register_quote_mark_style_controls();
		$this->register_author_style_controls();
	}

	/**
	 * Register content controls.
	 *
	 * @return void
	 */
	private function register_content_controls(): void {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'Blockquote', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'quote_content',
			array(
				'label'   => esc_html__( 'Quote', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXTAREA,
				'default' => esc_html__( 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Ut elit tellus, luctus nec ullamcorper mattis, pulvinar dapibus leo.', 'sweipe-widgets-for-elementor' ),
				'rows'    => 5,
			)
		);

		$this->add_control(
			'author_name',
			array(
				'label'   => esc_html__( 'Author Name', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'John Doe', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'author_title',
			array(
				'label'   => esc_html__( 'Author Title', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'CEO, Company Name', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'skin',
			array(
				'label'   => esc_html__( 'Skin', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'classic'   => esc_html__( 'Classic', 'sweipe-widgets-for-elementor' ),
					'boxed'     => esc_html__( 'Boxed', 'sweipe-widgets-for-elementor' ),
					'border'    => esc_html__( 'Border', 'sweipe-widgets-for-elementor' ),
					'clean'     => esc_html__( 'Clean', 'sweipe-widgets-for-elementor' ),
					'quotation' => esc_html__( 'Quotation', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'classic',
			)
		);

		$this->add_responsive_control(
			'alignment',
			array(
				'label'     => esc_html__( 'Alignment', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array(
						'title' => esc_html__( 'Left', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => esc_html__( 'Right', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'   => 'left',
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="blockquote"]' => 'text-align: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'show_tweet_button',
			array(
				'label'        => esc_html__( 'Tweet Button', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'tweet_button_text',
			array(
				'label'     => esc_html__( 'Button Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Tweet', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'show_tweet_button' => 'yes',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register style controls.
	 *
	 * @return void
	 */
	private function register_style_controls(): void {
		$this->start_controls_section(
			'section_quote_style',
			array(
				'label' => esc_html__( 'Quote', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_background_control(
			'box_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-blockquote-box]'
		);

		$this->add_padding_control(
			'box_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-blockquote-box]'
		);

		$this->add_border_control( 'box_border', '[data-blockquote-box]' );

		$this->add_border_radius_control(
			'box_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-blockquote-box]'
		);

		$this->add_box_shadow_control( 'box_shadow', '[data-blockquote-box]' );

		$this->add_control(
			'border_accent_color',
			array(
				'label'     => esc_html__( 'Accent Border Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-blockquote-skin="border"] [data-blockquote-box]' => 'border-left-color: {{VALUE}};',
				),
				'condition' => array(
					'skin' => 'border',
				),
			)
		);

		$this->add_responsive_control(
			'border_accent_width',
			array(
				'label'      => esc_html__( 'Accent Border Width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 1,
						'max' => 20,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 4,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-blockquote-skin="border"] [data-blockquote-box]' => 'border-left-width: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array(
					'skin' => 'border',
				),
			)
		);

		$this->add_heading( 'quote_text_heading', esc_html__( 'Quote Text', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'quote_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-blockquote-content]'
		);

		$this->add_typography_section(
			'quote',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-blockquote-content]'
		);

		$this->add_responsive_control(
			'quote_spacing',
			array(
				'label'      => esc_html__( 'Spacing', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 100,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-blockquote-content]' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register quote mark style controls.
	 *
	 * @return void
	 */
	private function register_quote_mark_style_controls(): void {
		$this->start_controls_section(
			'section_quote_mark_style',
			array(
				'label'     => esc_html__( 'Quote Mark', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'skin' => array( 'classic', 'quotation' ),
				),
			)
		);

		$this->add_control(
			'quote_mark_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(0, 0, 0, 0.1)',
				'selectors' => array(
					'{{WRAPPER}} [data-blockquote-mark]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'quote_mark_size',
			array(
				'label'      => esc_html__( 'Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 20,
						'max' => 200,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 60,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-blockquote-mark]' => 'font-size: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register author style controls.
	 *
	 * @return void
	 */
	private function register_author_style_controls(): void {
		$this->start_controls_section(
			'section_author_style',
			array(
				'label' => esc_html__( 'Author', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_heading( 'author_name_heading', esc_html__( 'Name', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'author_name_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-blockquote-author-name]'
		);

		$this->add_typography_section(
			'author_name',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-blockquote-author-name]'
		);

		$this->add_heading( 'author_title_heading', esc_html__( 'Title', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'author_title_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-blockquote-author-title]'
		);

		$this->add_typography_section(
			'author_title',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-blockquote-author-title]'
		);

		$this->add_responsive_control(
			'author_gap',
			array(
				'label'      => esc_html__( 'Gap Between Name & Title', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 30,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-blockquote-author]' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Render widget output.
	 *
	 * @return void
	 */
	protected function render(): void {
		echo BlockquoteRenderer::render( $this->get_settings_for_display() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is escaped inside the renderer.
	}
}
