<?php
/**
 * Search Widget
 *
 * Elementor widget for enhanced search forms.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;
use Elementor\Icons_Manager;

/**
 * Class SearchWidget
 *
 * Enhanced search form widget for Elementor.
 */
class SearchWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-search';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Search', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-search';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'search', 'form', 'find', 'query' );
	}

	/**
	 * Get script dependencies.
	 *
	 * @return array<string>
	 */
	public function get_script_depends(): array {
		return array( $this->get_js_handle() );
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_layout_controls();
		$this->register_post_type_controls();
		$this->register_form_style_controls();
		$this->register_input_style_controls();
		$this->register_button_style_controls();
		$this->register_icon_style_controls();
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
				'label' => esc_html__( 'Content', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'placeholder',
			array(
				'label'   => esc_html__( 'Placeholder', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Search...', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'button_type',
			array(
				'label'   => esc_html__( 'Button Type', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'text'      => esc_html__( 'Text', 'sweipe-widgets-for-elementor' ),
					'icon'      => esc_html__( 'Icon Only', 'sweipe-widgets-for-elementor' ),
					'text_icon' => esc_html__( 'Text & Icon', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'icon',
			)
		);

		$this->add_control(
			'button_text',
			array(
				'label'     => esc_html__( 'Button Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Search', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'button_type' => array( 'text', 'text_icon' ),
				),
			)
		);

		$this->add_control(
			'show_search_icon',
			array(
				'label'        => esc_html__( 'Show Input Icon', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register layout controls.
	 *
	 * @return void
	 */
	private function register_layout_controls(): void {
		$this->start_controls_section(
			'section_layout',
			array(
				'label' => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'inline'      => esc_html__( 'Inline', 'sweipe-widgets-for-elementor' ),
					'stacked'     => esc_html__( 'Stacked', 'sweipe-widgets-for-elementor' ),
					'icon-toggle' => esc_html__( 'Icon Toggle', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'inline',
			)
		);

		$this->add_control(
			'button_position',
			array(
				'label'     => esc_html__( 'Button Position', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'options'   => array(
					'inside'  => esc_html__( 'Inside', 'sweipe-widgets-for-elementor' ),
					'outside' => esc_html__( 'Outside', 'sweipe-widgets-for-elementor' ),
				),
				'default'   => 'inside',
				'condition' => array(
					'layout!' => 'icon-toggle',
				),
			)
		);

		$this->add_responsive_control(
			'form_width',
			array(
				'label'      => esc_html__( 'Width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range'      => array(
					'px' => array(
						'min' => 100,
						'max' => 1000,
					),
					'%'  => array(
						'min' => 10,
						'max' => 100,
					),
					'vw' => array(
						'min' => 10,
						'max' => 100,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="search"]' => 'max-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'form_alignment',
			array(
				'label'     => esc_html__( 'Alignment', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start' => array(
						'title' => esc_html__( 'Left', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center'     => array(
						'title' => esc_html__( 'Center', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'flex-end'   => array(
						'title' => esc_html__( 'Right', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'   => 'flex-start',
				'selectors' => array(
					'{{WRAPPER}}' => 'display: flex; justify-content: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register post type controls.
	 *
	 * @return void
	 */
	private function register_post_type_controls(): void {
		$this->start_controls_section(
			'section_post_types',
			array(
				'label' => esc_html__( 'Search Settings', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'search_post_types',
			array(
				'label'       => esc_html__( 'Post Types', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'options'     => $this->get_post_types(),
				'default'     => array(),
				'multiple'    => true,
				'label_block' => true,
				'description' => esc_html__( 'Leave empty to search all post types.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register form style controls.
	 *
	 * @return void
	 */
	private function register_form_style_controls(): void {
		$this->start_controls_section(
			'section_form_style',
			array(
				'label' => esc_html__( 'Form', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_background_control(
			'form_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-sweipe-widget="search"]'
		);

		$this->add_padding_control(
			'form_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-sweipe-widget="search"]'
		);

		$this->add_border_control( 'form_border', '[data-sweipe-widget="search"]' );

		$this->add_border_radius_control(
			'form_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-sweipe-widget="search"]'
		);

		$this->add_box_shadow_control( 'form_shadow', '[data-sweipe-widget="search"]' );

		$this->end_controls_section();
	}

	/**
	 * Register input style controls.
	 *
	 * @return void
	 */
	private function register_input_style_controls(): void {
		$this->start_controls_section(
			'section_input_style',
			array(
				'label' => esc_html__( 'Input', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_color_control(
			'input_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-search-input]',
			'color',
			'#1f2937'
		);

		$this->add_color_control(
			'input_placeholder_color',
			esc_html__( 'Placeholder Color', 'sweipe-widgets-for-elementor' ),
			'[data-search-input]::placeholder',
			'color',
			'#9ca3af'
		);

		$this->add_background_control(
			'input_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-search-input]',
			'#f9fafb'
		);

		$this->add_typography_section(
			'input',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-search-input]'
		);

		$this->add_responsive_control(
			'input_height',
			array(
				'label'      => esc_html__( 'Height', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 30,
						'max' => 80,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 48,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-search-input]' => 'height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_border_control( 'input_border', '[data-search-input]' );

		$this->add_border_radius_control(
			'input_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-search-input]'
		);

		$this->add_padding_control(
			'input_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-search-input]'
		);

		$this->add_heading( 'input_focus_heading', esc_html__( 'Focus State', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'input_focus_border_color',
			esc_html__( 'Border Color', 'sweipe-widgets-for-elementor' ),
			'[data-search-input]:focus',
			'border-color',
			''
		);

		$this->add_background_control(
			'input_focus_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-search-input]:focus',
			'#ffffff'
		);

		$this->end_controls_section();
	}

	/**
	 * Register button style controls.
	 *
	 * @return void
	 */
	private function register_button_style_controls(): void {
		$this->start_controls_section(
			'section_button_style',
			array(
				'label' => esc_html__( 'Button', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_typography_section(
			'button',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-search-button]'
		);

		$this->add_responsive_control(
			'button_size',
			array(
				'label'      => esc_html__( 'Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 30,
						'max' => 80,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-search-button]' => 'min-width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->start_controls_tabs( 'button_tabs' );

		$this->start_controls_tab(
			'button_normal_tab',
			array(
				'label' => esc_html__( 'Normal', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_color_control(
			'button_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-search-button]',
			'color',
			'#ffffff'
		);

		$this->add_background_control(
			'button_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-search-button]',
			''
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'button_hover_tab',
			array(
				'label' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_color_control(
			'button_hover_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-search-button]:hover'
		);

		$this->add_background_control(
			'button_hover_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-search-button]:hover',
			''
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_padding_control(
			'button_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-search-button]'
		);

		$this->add_border_control( 'button_border', '[data-search-button]' );

		$this->add_border_radius_control(
			'button_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-search-button]'
		);

		$this->end_controls_section();
	}

	/**
	 * Register icon style controls.
	 *
	 * @return void
	 */
	private function register_icon_style_controls(): void {
		$this->start_controls_section(
			'section_icon_style',
			array(
				'label' => esc_html__( 'Icon', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'icon_size',
			array(
				'label'      => esc_html__( 'Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 12,
						'max' => 40,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 18,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-search-icon] svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} [data-search-button] svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_color_control(
			'input_icon_color',
			esc_html__( 'Input Icon Color', 'sweipe-widgets-for-elementor' ),
			'[data-search-icon]',
			'color',
			'#9ca3af'
		);

		$this->add_color_control(
			'button_icon_color',
			esc_html__( 'Button Icon Color', 'sweipe-widgets-for-elementor' ),
			'[data-search-button] svg',
			'color',
			'#ffffff'
		);

		$this->end_controls_section();
	}

	/**
	 * Render widget output.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$layout           = $settings['layout'] ?? 'inline';
		$button_position  = $settings['button_position'] ?? 'inside';
		$placeholder      = $settings['placeholder'] ?? '';
		$button_type      = $settings['button_type'] ?? 'icon';
		$button_text      = $settings['button_text'] ?? esc_html__( 'Search', 'sweipe-widgets-for-elementor' );
		$show_search_icon = 'yes' === ( $settings['show_search_icon'] ?? 'yes' );
		$post_types       = $settings['search_post_types'] ?? array();

		$widget_attrs = array(
			'data-sweipe-widget' => 'search',
			'data-layout'        => $layout,
			'data-button-pos'    => $button_position,
		);

		$widget_attrs_string = '';
		foreach ( $widget_attrs as $attr => $value ) {
			$widget_attrs_string .= sprintf( ' %s="%s"', esc_attr( $attr ), esc_attr( $value ) );
		}

		echo wp_kses_post( '<div' . $widget_attrs_string . '>' );
		?>
			<form role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" data-search-form>
				<div data-search-wrapper>
					<?php if ( $show_search_icon && 'icon-toggle' !== $layout ) : ?>
						<span data-search-icon aria-hidden="true">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<circle cx="11" cy="11" r="8"/>
								<line x1="21" y1="21" x2="16.65" y2="16.65"/>
							</svg>
						</span>
					<?php endif; ?>

					<input
						type="search"
						data-search-input
						name="s"
						placeholder="<?php echo esc_attr( $placeholder ); ?>"
						value="<?php echo esc_attr( get_search_query() ); ?>"
						aria-label="<?php echo esc_attr( $placeholder ); ?>"
					/>

					<?php if ( 'icon-toggle' === $layout ) : ?>
						<button type="button" data-search-toggle aria-label="<?php esc_attr_e( 'Open search', 'sweipe-widgets-for-elementor' ); ?>">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<circle cx="11" cy="11" r="8"/>
								<line x1="21" y1="21" x2="16.65" y2="16.65"/>
							</svg>
						</button>
					<?php endif; ?>

					<button type="submit" data-search-button>
						<?php if ( 'text' === $button_type || 'text_icon' === $button_type ) : ?>
							<span data-button-text><?php echo esc_html( $button_text ); ?></span>
						<?php endif; ?>
						<?php if ( 'icon' === $button_type || 'text_icon' === $button_type ) : ?>
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<circle cx="11" cy="11" r="8"/>
								<line x1="21" y1="21" x2="16.65" y2="16.65"/>
							</svg>
						<?php endif; ?>
					</button>
				</div>

				<?php if ( ! empty( $post_types ) ) : ?>
					<?php foreach ( $post_types as $post_type ) : ?>
						<input type="hidden" name="post_type[]" value="<?php echo esc_attr( $post_type ); ?>" />
					<?php endforeach; ?>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}
}
