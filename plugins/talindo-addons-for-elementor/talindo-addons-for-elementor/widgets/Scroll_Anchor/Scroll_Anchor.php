<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scroll Anchor widget — floating dot-nav or sidebar link-nav for one-page sites.
 */
class Scroll_Anchor extends \Elementor\Widget_Base {

	public function get_name(): string { return 'xtra-scroll-anchor'; }
	public function get_title(): string { return esc_html__( 'Scroll Anchor Nav', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string { return 'eicon-navigation-horizontal'; }
	public function get_categories(): array { return array( 'xtra-general' ); }
	public function get_keywords(): array { return array( 'scroll', 'anchor', 'navigation', 'one page', 'dots', 'xtra' ); }
	public function get_custom_help_url(): string { return 'https://xtra-addons.com/docs/scroll-anchor/'; }
	public function get_script_depends(): array { return array( 'xtra-scroll-anchor' ); }
	public function get_style_depends(): array { return array( 'xtra-scroll-anchor', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool { return false; }
	protected function is_dynamic_content(): bool { return false; }

	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	private function register_content_controls(): void {

		$this->start_controls_section(
			'section_sections',
			array(
				'label' => esc_html__( 'Sections', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new \Elementor\Repeater();

		$repeater->add_control(
			'section_id',
			array(
				'label'       => esc_html__( 'Section ID (without #)', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => 'section-1',
				'label_block' => true,
				'description' => esc_html__( 'Add this ID to the Elementor section\'s CSS ID field.', 'talindo-addons-for-elementor' ),
			)
		);

		$repeater->add_control(
			'label',
			array(
				'label'       => esc_html__( 'Label', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => esc_html__( 'Section', 'talindo-addons-for-elementor' ),
				'label_block' => true,
			)
		);

		$repeater->add_control(
			'icon',
			array(
				'label' => esc_html__( 'Icon (optional)', 'talindo-addons-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::ICONS,
			)
		);

		$this->add_control(
			'sections',
			array(
				'label'       => esc_html__( 'Sections', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array( 'section_id' => 'hero',    'label' => esc_html__( 'Hero', 'talindo-addons-for-elementor' ) ),
					array( 'section_id' => 'features', 'label' => esc_html__( 'Features', 'talindo-addons-for-elementor' ) ),
					array( 'section_id' => 'contact',  'label' => esc_html__( 'Contact', 'talindo-addons-for-elementor' ) ),
				),
				'title_field' => '{{ label }} — #{{ section_id }}',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_settings',
			array(
				'label' => esc_html__( 'Settings', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'nav_style',
			array(
				'label'   => esc_html__( 'Nav Style', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'dots',
				'options' => array(
					'dots'    => esc_html__( 'Dots', 'talindo-addons-for-elementor' ),
					'lines'   => esc_html__( 'Lines', 'talindo-addons-for-elementor' ),
					'squares' => esc_html__( 'Squares', 'talindo-addons-for-elementor' ),
					'labels'  => esc_html__( 'Labels', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'position',
			array(
				'label'   => esc_html__( 'Fixed Position', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'right',
				'options' => array(
					'right'    => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
					'left'     => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
					'none'     => esc_html__( 'Not Fixed (inline)', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'show_tooltip',
			array(
				'label'        => esc_html__( 'Show Label Tooltip', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'nav_style' => array( 'dots', 'lines', 'squares' ) ),
			)
		);

		$this->add_control(
			'smooth_scroll',
			array(
				'label'        => esc_html__( 'Smooth Scroll', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'scroll_offset',
			array(
				'label'   => esc_html__( 'Scroll Offset (px)', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 0,
				'min'     => -200,
				'max'     => 500,
			)
		);

		$this->end_controls_section();
	}

	private function register_style_controls(): void {

		$this->start_controls_section(
			'section_style',
			array(
				'label' => esc_html__( 'Navigation', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'dot_color',
			array(
				'label'     => esc_html__( 'Dot Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => 'rgba(0,0,0,0.35)',
				'selectors' => array( '{{WRAPPER}} .xtra-scroll-anchor__dot' => 'background: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'dot_active_color',
			array(
				'label'     => esc_html__( 'Active Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7c3aed',
				'selectors' => array(
					'{{WRAPPER}} .xtra-scroll-anchor__dot.is-active'   => 'background: {{VALUE}};',
					'{{WRAPPER}} .xtra-scroll-anchor__label.is-active' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'dot_size',
			array(
				'label'     => esc_html__( 'Dot Size (px)', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'default'   => array( 'size' => 10 ),
				'range'     => array( 'px' => array( 'min' => 4, 'max' => 32 ) ),
				'selectors' => array( '{{WRAPPER}} .xtra-scroll-anchor__dot' => 'width: {{SIZE}}px; height: {{SIZE}}px;' ),
			)
		);

		$this->add_responsive_control(
			'gap',
			array(
				'label'     => esc_html__( 'Gap Between Dots', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'size_units'=> array( 'px' ),
				'default'   => array( 'size' => 10 ),
				'range'     => array( 'px' => array( 'min' => 2, 'max' => 40 ) ),
				'selectors' => array( '{{WRAPPER}} .xtra-scroll-anchor__nav' => 'gap: {{SIZE}}px;' ),
			)
		);

		$this->add_control(
			'dot_active_scale',
			array(
				'label'     => esc_html__( 'Active Dot Scale', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array( 'px' => array( 'min' => 1, 'max' => 2.5, 'step' => 0.05 ) ),
				'default'   => array( 'size' => 1.4 ),
				'selectors' => array( '{{WRAPPER}} .xtra-scroll-anchor__dot.is-active' => 'transform: scale({{SIZE}});' ),
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'dot_border',
				'label'    => esc_html__( 'Dot Border', 'talindo-addons-for-elementor' ),
				'selector' => '{{WRAPPER}} .xtra-scroll-anchor__dot',
			)
		);

		$this->end_controls_section();

		// ── Tooltip ────────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_tooltip',
			array(
				'label'     => esc_html__( 'Tooltip', 'talindo-addons-for-elementor' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_tooltip' => 'yes' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'tooltip_typography', 'selector' => '{{WRAPPER}} .xtra-scroll-anchor__label' )
		);

		$this->add_control(
			'tooltip_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .xtra-scroll-anchor__label' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'tooltip_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => 'rgba(0,0,0,0.7)',
				'selectors' => array( '{{WRAPPER}} .xtra-scroll-anchor__label' => 'background: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'tooltip_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'default'    => array( 'top' => '4', 'right' => '10', 'bottom' => '4', 'left' => '10', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-scroll-anchor__label' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'tooltip_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array( 'top' => '4', 'right' => '4', 'bottom' => '4', 'left' => '4', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-scroll-anchor__label' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$position = esc_attr( $settings['position'] ?? 'right' );

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'          => array( 'xtra-scroll-anchor', 'xtra-scroll-anchor--' . $position, 'xtra-scroll-anchor--' . esc_attr( $settings['nav_style'] ?? 'dots' ) ),
				'data-style'     => esc_attr( $settings['nav_style'] ?? 'dots' ),
				'data-position'  => $position,
				'data-tooltip'   => ( 'yes' === ( $settings['show_tooltip'] ?? 'yes' ) ) ? '1' : '0',
				'data-smooth'    => ( 'yes' === ( $settings['smooth_scroll'] ?? 'yes' ) ) ? '1' : '0',
				'data-offset'    => absint( $settings['scroll_offset'] ?? 0 ),
			)
		);
		?>
		<nav <?php $this->print_render_attribute_string( 'wrapper' ); ?> aria-label="<?php esc_attr_e( 'Page sections', 'talindo-addons-for-elementor' ); ?>">
			<ol class="xtra-scroll-anchor__nav">
				<?php foreach ( $settings['sections'] as $index => $item ) :
					$sec_id    = (string) ( $item['section_id'] ?? '' );
					$label     = (string) ( $item['label'] ?? '' );
					$has_icon  = ! empty( $item['icon']['value'] );
					$show_tooltip = 'yes' === ( $settings['show_tooltip'] ?? 'yes' ) && 'labels' !== ( $settings['nav_style'] ?? 'dots' );
				?>
				<li class="xtra-scroll-anchor__item">
					<a href="#<?php echo esc_attr( $sec_id ); ?>"
						class="xtra-scroll-anchor__dot<?php echo 0 === $index ? ' is-active' : ''; ?>"
						data-target="<?php echo esc_attr( $sec_id ); ?>"
						aria-label="<?php echo esc_attr( $label ); ?>"
						aria-current="<?php echo 0 === $index ? 'true' : 'false'; ?>">
						<?php if ( $has_icon ) : ?>
							<?php \Elementor\Icons_Manager::render_icon( $item['icon'], array( 'aria-hidden' => 'true' ) ); ?>
						<?php endif; ?>
						<?php if ( 'labels' === ( $settings['nav_style'] ?? 'dots' ) ) : ?>
							<span class="xtra-scroll-anchor__label"><?php echo esc_html( $label ); ?></span>
						<?php elseif ( $show_tooltip ) : ?>
							<span class="xtra-scroll-anchor__tooltip" aria-hidden="true"><?php echo esc_html( $label ); ?></span>
						<?php endif; ?>
					</a>
				</li>
				<?php endforeach; ?>
			</ol>
		</nav>
		<?php
	}
}
