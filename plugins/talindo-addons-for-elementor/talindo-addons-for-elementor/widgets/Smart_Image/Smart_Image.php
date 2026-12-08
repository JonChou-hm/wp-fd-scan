<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Smart Image widget — 10+ hover overlay styles, lazy load, aspect ratio lock, caption styles.
 */
class Smart_Image extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-smart-image'; }
	public function get_title(): string {
		return esc_html__( 'Smart Image', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string {
		return 'eicon-image'; }
	public function get_categories(): array {
		return array( 'xtra-general' ); }
	public function get_keywords(): array {
		return array( 'image', 'hover', 'overlay', 'caption', 'xtra' ); }
	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/smart-image/'; }
	public function get_script_depends(): array {
		return array( 'xtra-smart-image' ); }
	public function get_style_depends(): array {
		return array( 'xtra-smart-image', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool {
		return false; }
	protected function is_dynamic_content(): bool {
		return false; }

	protected function register_controls(): void {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'image',
			array(
				'label'   => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::MEDIA,
				'default' => array( 'url' => \Elementor\Utils::get_placeholder_image_src() ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Image_Size::get_type(),
			array(
				'name'    => 'image',
				'default' => 'large',
			)
		);

		$this->add_control(
			'hover_effect',
			array(
				'label'   => esc_html__( 'Hover Effect', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'zoom',
				'options' => array(
					'none'      => esc_html__( 'None', 'talindo-addons-for-elementor' ),
					'zoom'      => esc_html__( 'Zoom In', 'talindo-addons-for-elementor' ),
					'zoom-out'  => esc_html__( 'Zoom Out', 'talindo-addons-for-elementor' ),
					'slide-up'  => esc_html__( 'Overlay Slide Up', 'talindo-addons-for-elementor' ),
					'fade'      => esc_html__( 'Overlay Fade', 'talindo-addons-for-elementor' ),
					'blur'      => esc_html__( 'Blur', 'talindo-addons-for-elementor' ),
					'grayscale' => esc_html__( 'Grayscale', 'talindo-addons-for-elementor' ),
					'rotate'    => esc_html__( 'Rotate', 'talindo-addons-for-elementor' ),
					'flip-h'    => esc_html__( 'Flip Horizontal', 'talindo-addons-for-elementor' ),
					'flip-v'    => esc_html__( 'Flip Vertical', 'talindo-addons-for-elementor' ),
					'push-up'   => esc_html__( 'Push Up', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'aspect_ratio',
			array(
				'label'   => esc_html__( 'Aspect Ratio', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto' => esc_html__( 'Auto', 'talindo-addons-for-elementor' ),
					'1/1'  => '1:1',
					'4/3'  => '4:3',
					'16/9' => '16:9',
					'3/2'  => '3:2',
					'21/9' => '21:9',
				),
			)
		);

		$this->add_control(
			'caption',
			array(
				'label'   => esc_html__( 'Caption', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '',
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_control(
			'link',
			array(
				'label'   => esc_html__( 'Link', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::URL,
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_control(
			'overlay_title',
			array(
				'label'     => esc_html__( 'Overlay Title', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => '',
				'separator' => 'before',
				'condition' => array( 'hover_effect' => array( 'slide-up', 'fade' ) ),
			)
		);

		$this->add_control(
			'overlay_desc',
			array(
				'label'     => esc_html__( 'Overlay Description', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::TEXTAREA,
				'default'   => '',
				'rows'      => 2,
				'condition' => array( 'hover_effect' => array( 'slide-up', 'fade' ) ),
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
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'overlay_bg',
				'label'    => esc_html__( 'Overlay Background', 'talindo-addons-for-elementor' ),
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-smart-image__overlay',
			)
		);

		$this->add_control(
			'overlay_color',
			array(
				'label'     => esc_html__( 'Overlay Color (Simple)', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => 'rgba(0,0,0,0.5)',
				'selectors' => array( '{{WRAPPER}} .xtra-smart-image__overlay' => 'background-color: {{VALUE}}' ),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'border_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-smart-image__wrap' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}; overflow: hidden' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'image_border',
				'selector' => '{{WRAPPER}} .xtra-smart-image__wrap',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'image_shadow',
				'selector' => '{{WRAPPER}} .xtra-smart-image__wrap',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Css_Filter::get_type(),
			array(
				'name'      => 'image_css_filter',
				'selector'  => '{{WRAPPER}} .xtra-smart-image__wrap img',
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Css_Filter::get_type(),
			array(
				'name'     => 'image_css_filter_hover',
				'label'    => esc_html__( 'CSS Filter (Hover)', 'talindo-addons-for-elementor' ),
				'selector' => '{{WRAPPER}} .xtra-smart-image__wrap:hover img',
			)
		);

		$this->end_controls_section();

		// Overlay text style.
		$this->start_controls_section(
			'section_style_overlay_text',
			array(
				'label'     => esc_html__( 'Overlay Text', 'talindo-addons-for-elementor' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'hover_effect' => array( 'slide-up', 'fade' ) ),
			)
		);

		$this->add_control(
			'overlay_title_heading',
			array(
				'label' => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::HEADING,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'overlay_title_typography',
				'selector' => '{{WRAPPER}} .xtra-smart-image__overlay-title',
			)
		);

		$this->add_control(
			'overlay_title_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .xtra-smart-image__overlay-title' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'overlay_desc_heading',
			array(
				'label'     => esc_html__( 'Description', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'overlay_desc_typography',
				'selector' => '{{WRAPPER}} .xtra-smart-image__overlay-desc',
			)
		);

		$this->add_control(
			'overlay_desc_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => 'rgba(255,255,255,0.85)',
				'selectors' => array( '{{WRAPPER}} .xtra-smart-image__overlay-desc' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_responsive_control(
			'overlay_padding',
			array(
				'label'      => esc_html__( 'Overlay Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-smart-image__overlay' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->end_controls_section();

		// Caption style.
		$this->start_controls_section(
			'section_style_caption',
			array(
				'label' => esc_html__( 'Caption', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'caption_typography',
				'selector' => '{{WRAPPER}} .xtra-smart-image__caption',
			)
		);

		$this->add_control(
			'caption_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-smart-image__caption' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_responsive_control(
			'caption_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-smart-image__caption' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings     = $this->get_settings_for_display();
		$hover_effect = sanitize_html_class( $settings['hover_effect'] );
		$aspect_ratio = $settings['aspect_ratio'];

		$style = '';
		if ( in_array( $aspect_ratio, array( '1/1', '4/3', '16/9', '3/2', '21/9' ), true ) ) {
			$style = 'aspect-ratio:' . $aspect_ratio . ';';
		}

		$this->add_render_attribute(
			'wrap',
			array(
				'class' => array( 'xtra-smart-image__wrap', 'xtra-smart-image--' . $hover_effect ),
				'style' => $style,
			)
		);

		$img_html = \Elementor\Group_Control_Image_Size::get_attachment_image_html( $settings, 'image', 'image' );

		$has_link    = ! empty( $settings['link']['url'] );
		$has_overlay = in_array( $hover_effect, array( 'slide-up', 'fade' ), true );
		?>
		<figure class="xtra-smart-image">
			<?php
			if ( $has_link ) :
				$this->add_link_attributes( 'link', $settings['link'] );
				$this->add_render_attribute( 'link', 'class', 'xtra-smart-image__link xtra-focusable' );
				?>
				<a <?php $this->print_render_attribute_string( 'link' ); ?>>
			<?php endif; ?>

			<div <?php $this->print_render_attribute_string( 'wrap' ); ?>>
				<?php echo $img_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

				<?php if ( $has_overlay ) : ?>
					<div class="xtra-smart-image__overlay">
						<?php if ( ! empty( $settings['overlay_title'] ) ) : ?>
							<h4 class="xtra-smart-image__overlay-title"><?php echo esc_html( $settings['overlay_title'] ); ?></h4>
						<?php endif; ?>
						<?php if ( ! empty( $settings['overlay_desc'] ) ) : ?>
							<p class="xtra-smart-image__overlay-desc"><?php echo esc_html( $settings['overlay_desc'] ); ?></p>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>

			<?php
			if ( $has_link ) :
				?>
				</a><?php endif; ?>

			<?php if ( ! empty( $settings['caption'] ) ) : ?>
				<figcaption class="xtra-smart-image__caption"><?php echo esc_html( $settings['caption'] ); ?></figcaption>
			<?php endif; ?>
		</figure>
		<?php
	}
}
