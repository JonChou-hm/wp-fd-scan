<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Image Stack widget — layered photos with 3D tilt hover effect.
 */
class Image_Stack extends \Elementor\Widget_Base {

	public function get_name(): string { return 'xtra-image-stack'; }
	public function get_title(): string { return esc_html__( 'Image Stack', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string { return 'eicon-image-box'; }
	public function get_categories(): array { return array( 'xtra-creative' ); }
	public function get_keywords(): array { return array( 'image', 'stack', '3d', 'tilt', 'layered', 'gallery', 'xtra' ); }
	public function get_custom_help_url(): string { return 'https://xtra-addons.com/docs/image-stack/'; }
	public function get_script_depends(): array { return array( 'xtra-image-stack' ); }
	public function get_style_depends(): array { return array( 'xtra-image-stack', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool { return false; }
	protected function is_dynamic_content(): bool { return false; }

	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	private function register_content_controls(): void {

		$this->start_controls_section(
			'section_images',
			array(
				'label' => esc_html__( 'Images', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new \Elementor\Repeater();

		$repeater->add_control(
			'image',
			array(
				'label'   => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::MEDIA,
				'default' => array( 'url' => \Elementor\Utils::get_placeholder_image_src() ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'alt',
			array(
				'label'       => esc_html__( 'Alt Text', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'link',
			array(
				'label'   => esc_html__( 'Link', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::URL,
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_control(
			'images',
			array(
				'label'       => esc_html__( 'Images', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array( 'image' => array( 'url' => \Elementor\Utils::get_placeholder_image_src() ) ),
					array( 'image' => array( 'url' => \Elementor\Utils::get_placeholder_image_src() ) ),
					array( 'image' => array( 'url' => \Elementor\Utils::get_placeholder_image_src() ) ),
				),
				'title_field' => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Image_Size::get_type(),
			array( 'name' => 'image_size', 'default' => 'large' )
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_settings',
			array(
				'label' => esc_html__( 'Layout & Behaviour', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'stack_style',
			array(
				'label'   => esc_html__( 'Stack Style', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'cascade',
				'options' => array(
					'cascade' => esc_html__( 'Cascade (staggered offset)', 'talindo-addons-for-elementor' ),
					'fan'     => esc_html__( 'Fan (rotated spread)', 'talindo-addons-for-elementor' ),
					'stack'   => esc_html__( 'Flat Stack', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'tilt_on_hover',
			array(
				'label'        => esc_html__( '3D Tilt on Hover', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'tilt_intensity',
			array(
				'label'     => esc_html__( 'Tilt Intensity', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'default'   => array( 'size' => 15 ),
				'range'     => array( 'px' => array( 'min' => 1, 'max' => 40 ) ),
				'condition' => array( 'tilt_on_hover' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'stack_align',
			array(
				'label'     => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array( 'title' => esc_html__( 'Left', 'talindo-addons-for-elementor' ),   'icon' => 'eicon-text-align-left' ),
					'center' => array( 'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ), 'icon' => 'eicon-text-align-center' ),
					'right'  => array( 'title' => esc_html__( 'Right', 'talindo-addons-for-elementor' ),  'icon' => 'eicon-text-align-right' ),
				),
				'default'   => 'center',
				'selectors' => array( '{{WRAPPER}} .xtra-image-stack' => 'text-align: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_style_controls(): void {

		$this->start_controls_section(
			'section_style',
			array(
				'label' => esc_html__( 'Image Style', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'image_width',
			array(
				'label'      => esc_html__( 'Image Width', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'default'    => array( 'size' => 320, 'unit' => 'px' ),
				'range'      => array( 'px' => array( 'min' => 80, 'max' => 800 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-image-stack__item img' => 'width: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'border_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array( 'top' => '12', 'right' => '12', 'bottom' => '12', 'left' => '12', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-image-stack__item img' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'image_border',
				'selector' => '{{WRAPPER}} .xtra-image-stack__item img',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'image_shadow',
				'selector' => '{{WRAPPER}} .xtra-image-stack__item img',
				'fields_options' => array(
					'box_shadow_type' => array( 'default' => 'yes' ),
					'box_shadow'      => array( 'default' => array( 'horizontal' => 0, 'vertical' => 20, 'blur' => 50, 'spread' => 0, 'color' => 'rgba(0,0,0,0.2)' ) ),
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Css_Filter::get_type(),
			array(
				'name'     => 'image_css_filter',
				'selector' => '{{WRAPPER}} .xtra-image-stack__item img',
			)
		);

		$this->add_control(
			'hover_heading',
			array(
				'label'     => esc_html__( 'Hover State', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'image_shadow_hover',
				'label'    => esc_html__( 'Box Shadow (Hover)', 'talindo-addons-for-elementor' ),
				'selector' => '{{WRAPPER}} .xtra-image-stack__item:hover img',
			)
		);

		$this->add_control(
			'image_transition',
			array(
				'label'     => esc_html__( 'Transition Duration (ms)', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'default'   => array( 'size' => 300 ),
				'range'     => array( 'px' => array( 'min' => 0, 'max' => 1000 ) ),
				'selectors' => array( '{{WRAPPER}} .xtra-image-stack__item' => 'transition-duration: {{SIZE}}ms;' ),
			)
		);

		$this->add_control(
			'offset_x',
			array(
				'label'     => esc_html__( 'Cascade Offset X (px)', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'default'   => 20,
				'min'       => 0,
				'max'       => 100,
				'condition' => array( 'stack_style' => 'cascade' ),
			)
		);

		$this->add_control(
			'offset_y',
			array(
				'label'     => esc_html__( 'Cascade Offset Y (px)', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'default'   => 20,
				'min'       => 0,
				'max'       => 100,
				'condition' => array( 'stack_style' => 'cascade' ),
			)
		);

		$this->add_control(
			'fan_rotation',
			array(
				'label'     => esc_html__( 'Fan Rotation (deg)', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'default'   => 8,
				'min'       => 1,
				'max'       => 45,
				'condition' => array( 'stack_style' => 'fan' ),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'        => array( 'xtra-image-stack', 'xtra-image-stack--' . esc_attr( $settings['stack_style'] ?? 'cascade' ) ),
				'data-style'   => esc_attr( $settings['stack_style'] ?? 'cascade' ),
				'data-tilt'    => ( 'yes' === ( $settings['tilt_on_hover'] ?? '' ) ) ? '1' : '0',
				'data-intensity'=> esc_attr( $settings['tilt_intensity']['size'] ?? 15 ),
				'data-offset-x' => absint( $settings['offset_x'] ?? 20 ),
				'data-offset-y' => absint( $settings['offset_y'] ?? 20 ),
				'data-rotation' => absint( $settings['fan_rotation'] ?? 8 ),
			)
		);
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<div class="xtra-image-stack__inner">
				<?php foreach ( $settings['images'] as $index => $item ) :
					$img_url = ! empty( $item['image']['url'] ) ? $item['image']['url'] : \Elementor\Utils::get_placeholder_image_src();
					$alt     = ! empty( $item['alt'] ) ? $item['alt'] : '';
					$has_link = ! empty( $item['link']['url'] );
					$tag      = $has_link ? 'a' : 'span';

					$this->add_render_attribute( 'item-link-' . $index, 'class', 'xtra-image-stack__item' );
					if ( $has_link ) {
						$this->add_link_attributes( 'item-link-' . $index, $item['link'] );
					}
				?>
				<<?php echo esc_attr( $tag ); ?> <?php $this->print_render_attribute_string( 'item-link-' . $index ); ?>>
					<img src="<?php echo esc_url( $img_url ); ?>" alt="<?php echo esc_attr( $alt ); ?>" loading="lazy">
				</<?php echo esc_attr( $tag ); ?>>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}
}
