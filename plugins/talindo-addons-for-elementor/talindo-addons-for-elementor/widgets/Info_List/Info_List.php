<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Info List widget — icon + text list with connecting lines/timeline style, 3 marker types.
 */
class Info_List extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-info-list'; }
	public function get_title(): string {
		return esc_html__( 'Info List', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string {
		return 'eicon-bullet-list'; }
	public function get_categories(): array {
		return array( 'xtra-general' ); }
	public function get_keywords(): array {
		return array( 'list', 'info', 'icon', 'timeline', 'xtra' ); }
	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/info-list/'; }
	public function get_script_depends(): array {
		return array( 'xtra-info-list' ); }
	public function get_style_depends(): array {
		return array( 'xtra-info-list', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool {
		return false; }
	protected function is_dynamic_content(): bool {
		return false; }

	protected function register_controls(): void {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'List Items', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'list_style',
			array(
				'label'   => esc_html__( 'List Style', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'icon',
				'options' => array(
					'icon'     => esc_html__( 'Icon Marker', 'talindo-addons-for-elementor' ),
					'number'   => esc_html__( 'Number Marker', 'talindo-addons-for-elementor' ),
					'timeline' => esc_html__( 'Timeline', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'connector',
			array(
				'label'        => esc_html__( 'Show Connector Line', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'list_layout',
			array(
				'label'       => esc_html__( 'Layout', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Horizontal stacks items in rows (wrap). Connector line applies to vertical layout only.', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'default'     => 'vertical',
				'options'     => array(
					'vertical'   => esc_html__( 'Vertical', 'talindo-addons-for-elementor' ),
					'horizontal' => esc_html__( 'Horizontal', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$repeater = new \Elementor\Repeater();

		$repeater->add_control(
			'item_icon',
			array(
				'label'   => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::ICONS,
				'default' => array(
					'value'   => 'fas fa-check-circle',
					'library' => 'fa-solid',
				),
			)
		);

		$repeater->add_control(
			'item_title',
			array(
				'label'   => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'List Item', 'talindo-addons-for-elementor' ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'item_description',
			array(
				'label'   => esc_html__( 'Description', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXTAREA,
				'default' => '',
				'rows'    => 2,
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'item_icon_color',
			array(
				'label'        => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::COLOR,
				'default'      => '',
				'selectors'    => array( '{{WRAPPER}} {{CURRENT_ITEM}} .xtra-info-list__icon' => 'color: {{VALUE}}' ),
				'render_type'  => 'ui',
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
						'item_title'       => esc_html__( 'First Item', 'talindo-addons-for-elementor' ),
						'item_description' => esc_html__( 'Description here.', 'talindo-addons-for-elementor' ),
					),
					array(
						'item_title'       => esc_html__( 'Second Item', 'talindo-addons-for-elementor' ),
						'item_description' => esc_html__( 'Description here.', 'talindo-addons-for-elementor' ),
					),
					array(
						'item_title'       => esc_html__( 'Third Item', 'talindo-addons-for-elementor' ),
						'item_description' => esc_html__( 'Description here.', 'talindo-addons-for-elementor' ),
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

		$this->add_control(
			'connector_color',
			array(
				'label'        => esc_html__( 'Connector Color', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::COLOR,
				'default'      => '#E5E7EB',
				'selectors'    => array( '{{WRAPPER}} .xtra-info-list__item:not(:last-child)::after' => 'background-color: {{VALUE}}' ),
				'condition'    => array( 'connector' => 'yes' ),
				'render_type'  => 'ui',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'        => 'title_typography',
				'selector'    => '{{WRAPPER}} .xtra-info-list__title',
				'render_type' => 'ui',
			)
		);

		$this->add_control(
			'title_color',
			array(
				'label'        => esc_html__( 'Title Color', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::COLOR,
				'selectors'    => array( '{{WRAPPER}} .xtra-info-list__title' => 'color: {{VALUE}}' ),
				'render_type'  => 'ui',
			)
		);

		$this->add_control(
			'desc_heading',
			array(
				'label'     => esc_html__( 'Description', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'        => 'desc_typography',
				'selector'    => '{{WRAPPER}} .xtra-info-list__desc',
				'render_type' => 'ui',
			)
		);

		$this->add_control(
			'desc_color',
			array(
				'label'        => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::COLOR,
				'selectors'    => array( '{{WRAPPER}} .xtra-info-list__desc' => 'color: {{VALUE}}' ),
				'render_type'  => 'ui',
			)
		);

		$this->add_responsive_control(
			'item_spacing',
			array(
				'label'        => esc_html__( 'Item Spacing', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SLIDER,
				'size_units'   => array( 'px', 'em' ),
				'range'        => array( 'px' => array( 'min' => 0, 'max' => 60 ) ),
				'default'      => array( 'size' => 16, 'unit' => 'px' ),
				'selectors'    => array( '{{WRAPPER}} .xtra-info-list' => 'gap: {{SIZE}}{{UNIT}};' ),
				'separator'    => 'before',
				'render_type'  => 'ui',
			)
		);

		$this->add_responsive_control(
			'connector_width',
			array(
				'label'        => esc_html__( 'Connector Width', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SLIDER,
				'size_units'   => array( 'px' ),
				'range'        => array( 'px' => array( 'min' => 1, 'max' => 6 ) ),
				'default'      => array( 'size' => 2 ),
				'selectors'    => array( '{{WRAPPER}} .xtra-info-list__item:not(:last-child)::after' => 'width: {{SIZE}}{{UNIT}}' ),
				'condition'    => array( 'connector' => 'yes' ),
				'render_type'  => 'ui',
			)
		);

		$this->end_controls_section();

		// Icon style.
		$this->start_controls_section(
			'section_style_icon',
			array(
				'label' => esc_html__( 'Icon / Marker', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'icon_dimensions_heading',
			array(
				'label'     => esc_html__( 'Icon glyph', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'condition' => array( 'list_style!' => 'number' ),
			)
		);

		$this->add_responsive_control(
			'icon_width',
			array(
				'label'        => esc_html__( 'Width', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SLIDER,
				'size_units'   => array( 'px', 'em', 'rem', '%' ),
				'range'        => array(
					'px' => array(
						'min' => 8,
						'max' => 120,
					),
				),
				'default'      => array(
					'size' => 22,
					'unit' => 'px',
				),
				'selectors'    => array( '{{WRAPPER}} .xtra-info-list__icon' => 'width: {{SIZE}}{{UNIT}}; min-width: {{SIZE}}{{UNIT}};' ),
				'render_type'  => 'ui',
				'condition'    => array( 'list_style!' => 'number' ),
			)
		);

		$this->add_responsive_control(
			'icon_height',
			array(
				'label'        => esc_html__( 'Height', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SLIDER,
				'size_units'   => array( 'px', 'em', 'rem', '%' ),
				'range'        => array(
					'px' => array(
						'min' => 8,
						'max' => 120,
					),
				),
				'default'      => array(
					'size' => 22,
					'unit' => 'px',
				),
				'selectors'    => array( '{{WRAPPER}} .xtra-info-list__icon' => 'height: {{SIZE}}{{UNIT}}; min-height: {{SIZE}}{{UNIT}};' ),
				'render_type'  => 'ui',
				'condition'    => array( 'list_style!' => 'number' ),
			)
		);

		$this->add_responsive_control(
			'icon_size',
			array(
				'label'        => esc_html__( 'Font Size', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'For icon fonts (e.g. Font Awesome). SVG icons use width and height above.', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SLIDER,
				'size_units'   => array( 'px', 'em', 'rem' ),
				'range'        => array( 'px' => array( 'min' => 8, 'max' => 80 ) ),
				'default'      => array(
					'size' => 22,
					'unit' => 'px',
				),
				'selectors'    => array( '{{WRAPPER}} .xtra-info-list__icon' => 'font-size: {{SIZE}}{{UNIT}};' ),
				'render_type'  => 'ui',
				'condition'    => array( 'list_style!' => 'number' ),
			)
		);

		$this->add_control(
			'icon_color',
			array(
				'label'        => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::COLOR,
				'default'      => '#7C3AED',
				'selectors'    => array( '{{WRAPPER}} .xtra-info-list__icon' => 'color: {{VALUE}};' ),
				'render_type'  => 'ui',
				'condition'    => array( 'list_style!' => 'number' ),
			)
		);

		$this->add_control(
			'icon_marker_heading',
			array(
				'label'     => esc_html__( 'Marker box', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'icon_box_size',
			array(
				'label'        => esc_html__( 'Box Size', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SLIDER,
				'size_units'   => array( 'px', 'em' ),
				'range'        => array( 'px' => array( 'min' => 24, 'max' => 100 ) ),
				'default'      => array(
					'size' => 40,
					'unit' => 'px',
				),
				'selectors'    => array( '{{WRAPPER}} .xtra-info-list__marker' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}}; min-width: {{SIZE}}{{UNIT}};' ),
				'render_type'  => 'ui',
			)
		);

		$this->add_control(
			'icon_bg_color',
			array(
				'label'        => esc_html__( 'Box Background', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::COLOR,
				'selectors'    => array( '{{WRAPPER}} .xtra-info-list__marker' => 'background-color: {{VALUE}}' ),
				'render_type'  => 'ui',
			)
		);

		$this->add_responsive_control(
			'icon_box_radius',
			array(
				'label'        => esc_html__( 'Box Radius', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units'   => array( 'px', '%', 'em' ),
				'selectors'    => array( '{{WRAPPER}} .xtra-info-list__marker' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
				'render_type'  => 'ui',
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings       = $this->get_settings_for_display();
		$list_style     = sanitize_html_class( $settings['list_style'] );
		$list_layout    = isset( $settings['list_layout'] ) ? sanitize_html_class( $settings['list_layout'] ) : 'vertical';
		$list_layout    = in_array( $list_layout, array( 'vertical', 'horizontal' ), true ) ? $list_layout : 'vertical';
		$has_connector  = 'yes' === $settings['connector'];

		$this->add_render_attribute(
			'list',
			'class',
			array(
				'xtra-info-list',
				'xtra-info-list--' . $list_style,
				'xtra-info-list--layout-' . $list_layout,
				$has_connector ? 'xtra-info-list--connected' : '',
			)
		);
		?>
		<ul <?php $this->print_render_attribute_string( 'list' ); ?>>
			<?php
			foreach ( $settings['items'] as $index => $item ) :
				$item_key = 'item_' . $index;
				$this->add_render_attribute( $item_key, 'class', array( 'xtra-info-list__item', 'elementor-repeater-item-' . $item['_id'] ) );
				?>
				<li <?php $this->print_render_attribute_string( $item_key ); ?>>
					<span class="xtra-info-list__marker">
						<?php if ( 'number' === $settings['list_style'] ) : ?>
							<span class="xtra-info-list__number"><?php echo esc_html( $index + 1 ); ?></span>
						<?php else : ?>
							<span class="xtra-info-list__icon">
								<?php \Elementor\Icons_Manager::render_icon( $item['item_icon'], array( 'aria-hidden' => 'true' ) ); ?>
							</span>
						<?php endif; ?>
					</span>
					<div class="xtra-info-list__content">
						<?php if ( ! empty( $item['item_title'] ) ) : ?>
							<span class="xtra-info-list__title"><?php echo esc_html( $item['item_title'] ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $item['item_description'] ) ) : ?>
							<p class="xtra-info-list__desc"><?php echo esc_html( $item['item_description'] ); ?></p>
						<?php endif; ?>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}
}
