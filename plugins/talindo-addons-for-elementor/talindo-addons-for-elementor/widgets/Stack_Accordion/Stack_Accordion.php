<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stack Accordion widget — FAQ accordion with icon animations, nested items, schema markup.
 */
class Stack_Accordion extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-stack-accordion'; }
	public function get_title(): string {
		return esc_html__( 'Stack Accordion', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string {
		return 'eicon-accordion'; }
	public function get_categories(): array {
		return array( 'xtra-general' ); }
	public function get_keywords(): array {
		return array( 'accordion', 'faq', 'toggle', 'collapse', 'xtra' ); }
	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/stack-accordion/'; }
	public function get_script_depends(): array {
		return array( 'xtra-stack-accordion' ); }
	public function get_style_depends(): array {
		return array( 'xtra-stack-accordion', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool {
		return false; }
	protected function is_dynamic_content(): bool {
		return false; }

	protected function register_controls(): void {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'Accordion Items', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'faq_schema',
			array(
				'label'        => esc_html__( 'FAQ Schema Markup', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Outputs structured data for Google FAQ rich results.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'allow_multiple',
			array(
				'label'        => esc_html__( 'Allow Multiple Open', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$repeater = new \Elementor\Repeater();

		$repeater->add_control(
			'item_title',
			array(
				'label'   => esc_html__( 'Question', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'What is your question?', 'talindo-addons-for-elementor' ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'item_content',
			array(
				'label'   => esc_html__( 'Answer', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::WYSIWYG,
				'default' => esc_html__( 'Your answer goes here. Be clear and concise.', 'talindo-addons-for-elementor' ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'item_open',
			array(
				'label'        => esc_html__( 'Open by Default', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'items',
			array(
				'label'       => esc_html__( 'Items', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array(
						'item_title'   => esc_html__( 'Is this plugin free?', 'talindo-addons-for-elementor' ),
						'item_content' => esc_html__( 'Yes, the core plugin is completely free.', 'talindo-addons-for-elementor' ),
						'item_open'    => 'yes',
					),
					array(
						'item_title'   => esc_html__( 'Does it require Elementor Pro?', 'talindo-addons-for-elementor' ),
						'item_content' => esc_html__( 'No, it works with the free version of Elementor.', 'talindo-addons-for-elementor' ),
					),
					array(
						'item_title'   => esc_html__( 'Where can I get support?', 'talindo-addons-for-elementor' ),
						'item_content' => esc_html__( 'Via the WordPress.org support forum.', 'talindo-addons-for-elementor' ),
					),
				),
				'title_field' => '{{ item_title }}',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_style',
			array(
				'label' => esc_html__( 'Style', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'selector' => '{{WRAPPER}} .xtra-accordion__title',
			)
		);

		$this->start_controls_tabs( 'header_tabs' );

		$this->start_controls_tab(
			'header_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'header_text_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-accordion__header' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'header_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-accordion__header' => 'background-color: {{VALUE}}' ),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'header_tab_active',
			array( 'label' => esc_html__( 'Active', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'active_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7C3AED',
				'selectors' => array(
					'{{WRAPPER}} .xtra-accordion__header.is-active .xtra-accordion__title' => 'color: {{VALUE}}',
					'{{WRAPPER}} .xtra-accordion__header.is-active'                        => 'border-color: {{VALUE}}',
					'{{WRAPPER}} .xtra-accordion__icon'                                    => 'color: {{VALUE}}',
				),
			)
		);

		$this->add_control(
			'header_bg_active',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-accordion__header.is-active' => 'background-color: {{VALUE}}' ),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_responsive_control(
			'header_padding',
			array(
				'label'      => esc_html__( 'Header Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-accordion__header' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
				'separator'  => 'before',
			)
		);

		$this->add_responsive_control(
			'item_spacing',
			array(
				'label'      => esc_html__( 'Item Spacing', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'default'    => array( 'size' => 8 ),
				'selectors'  => array( '{{WRAPPER}} .xtra-accordion__item + .xtra-accordion__item' => 'margin-top: {{SIZE}}{{UNIT}}' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'item_border',
				'selector' => '{{WRAPPER}} .xtra-accordion__item',
			)
		);

		$this->add_responsive_control(
			'item_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-accordion__item' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}; overflow: hidden;' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'item_shadow',
				'selector' => '{{WRAPPER}} .xtra-accordion__item',
			)
		);

		$this->add_control(
			'header_transition',
			array(
				'label'      => esc_html__( 'Transition (s)', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array( 's' => array( 'min' => 0, 'max' => 1, 'step' => 0.05 ) ),
				'default'    => array( 'size' => 0.25, 'unit' => 's' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-accordion__header' => 'transition: all {{SIZE}}{{UNIT}}' ),
				'separator'  => 'before',
			)
		);

		$this->add_control(
			'icon_heading',
			array(
				'label'     => esc_html__( 'Toggle Icon', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'icon_size',
			array(
				'label'      => esc_html__( 'Icon Size', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 10, 'max' => 40 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-accordion__icon' => 'font-size: {{SIZE}}{{UNIT}}' ),
			)
		);

		$this->end_controls_section();

		// Content panel style.
		$this->start_controls_section(
			'section_style_content',
			array(
				'label' => esc_html__( 'Content', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'content_typography',
				'selector' => '{{WRAPPER}} .xtra-accordion__body',
			)
		);

		$this->add_control(
			'content_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-accordion__body'            => 'color: {{VALUE}}',
					'{{WRAPPER}} .xtra-accordion__content'         => 'color: {{VALUE}}',
					'{{WRAPPER}} .xtra-accordion__content p'       => 'color: {{VALUE}}',
					'{{WRAPPER}} .xtra-accordion__content li'      => 'color: {{VALUE}}',
				),
			)
		);

		$this->add_control(
			'content_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-accordion__body' => 'background-color: {{VALUE}}' ),
			)
		);

		$this->add_responsive_control(
			'content_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-accordion__body' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings       = $this->get_settings_for_display();
		$faq_schema     = 'yes' === $settings['faq_schema'];
		$allow_multiple = 'yes' === $settings['allow_multiple'];
		$widget_id      = $this->get_id();

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'         => 'xtra-accordion',
				'data-multiple' => $allow_multiple ? 'yes' : 'no',
			)
		);

		if ( $faq_schema ) {
			$faq_items = array();
			foreach ( $settings['items'] as $item ) {
				$faq_items[] = array(
					'@type'          => 'Question',
					'name'           => wp_strip_all_tags( $item['item_title'] ),
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => wp_strip_all_tags( $item['item_content'] ),
					),
				);
			}
			wp_print_inline_script_tag(
				(string) wp_json_encode(
					array(
						'@context'   => 'https://schema.org',
						'@type'      => 'FAQPage',
						'mainEntity' => $faq_items,
					),
					JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES
				),
				array( 'type' => 'application/ld+json' )
			);
		}
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<?php
			foreach ( $settings['items'] as $index => $item ) :
				$is_open = 'yes' === $item['item_open'];
				$item_id = 'xtra-acc-' . $widget_id . '-' . $index;
				?>
				<div class="xtra-accordion__item<?php echo $is_open ? ' is-open' : ''; ?>">
					<button
						class="xtra-accordion__header<?php echo $is_open ? ' is-active' : ''; ?>"
						aria-expanded="<?php echo $is_open ? 'true' : 'false'; ?>"
						aria-controls="<?php echo esc_attr( $item_id ); ?>"
					>
						<span class="xtra-accordion__title"><?php echo esc_html( $item['item_title'] ); ?></span>
						<span class="xtra-accordion__icon" aria-hidden="true">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="18" height="18">
								<polyline points="6 9 12 15 18 9"></polyline>
							</svg>
						</span>
					</button>
					<div
						id="<?php echo esc_attr( $item_id ); ?>"
						class="xtra-accordion__body"
						role="region"
						<?php
						if ( ! $is_open ) :
							?>
							hidden<?php endif; ?>
					>
						<div class="xtra-accordion__content">
							<?php echo wp_kses_post( $item['item_content'] ); ?>
						</div>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}
}
