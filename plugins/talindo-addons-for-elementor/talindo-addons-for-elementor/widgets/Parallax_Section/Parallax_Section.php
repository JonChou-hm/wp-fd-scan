<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parallax Section widget — multi-layer scroll and mouse-tracking parallax.
 */
class Parallax_Section extends \Elementor\Widget_Base {

	public function get_name(): string { return 'xtra-parallax-section'; }
	public function get_title(): string { return esc_html__( 'Parallax Section', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string { return 'eicon-device-desktop'; }
	public function get_categories(): array { return array( 'xtra-creative' ); }
	public function get_keywords(): array { return array( 'parallax', 'scroll', 'mouse', 'background', 'depth', 'xtra' ); }
	public function get_custom_help_url(): string { return 'https://xtra-addons.com/docs/parallax-section/'; }
	public function get_script_depends(): array { return array( 'xtra-parallax-section' ); }
	public function get_style_depends(): array { return array( 'xtra-parallax-section', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool { return false; }
	protected function is_dynamic_content(): bool { return false; }

	protected function register_controls(): void {
		$this->register_background_controls();
		$this->register_parallax_controls();
		$this->register_content_controls();
		$this->register_style_controls();
	}

	private function register_background_controls(): void {

		$this->start_controls_section(
			'section_background',
			array(
				'label' => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'bg_type',
			array(
				'label'   => esc_html__( 'Background Type', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'image',
				'options' => array(
					'image'    => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
					'gradient' => esc_html__( 'Gradient', 'talindo-addons-for-elementor' ),
					'color'    => esc_html__( 'Solid Color', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'bg_image',
			array(
				'label'     => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::MEDIA,
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'bg_type' => 'image' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'      => 'bg_gradient',
				'types'     => array( 'gradient' ),
				'selector'  => '{{WRAPPER}} .xtra-parallax__bg',
				'condition' => array( 'bg_type' => 'gradient' ),
			)
		);

		$this->add_control(
			'bg_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'condition' => array( 'bg_type' => 'color' ),
				'selectors' => array( '{{WRAPPER}} .xtra-parallax__bg' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'bg_size',
			array(
				'label'     => esc_html__( 'Background Size', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'cover',
				'options'   => array(
					'cover'   => 'Cover',
					'contain' => 'Contain',
					'auto'    => 'Auto',
				),
				'condition' => array( 'bg_type' => 'image' ),
				'selectors' => array( '{{WRAPPER}} .xtra-parallax__bg' => 'background-size: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'bg_position',
			array(
				'label'     => esc_html__( 'Background Position', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'center center',
				'options'   => array(
					'top left'      => 'Top Left',
					'top center'    => 'Top Center',
					'top right'     => 'Top Right',
					'center left'   => 'Center Left',
					'center center' => 'Center Center',
					'center right'  => 'Center Right',
					'bottom left'   => 'Bottom Left',
					'bottom center' => 'Bottom Center',
					'bottom right'  => 'Bottom Right',
				),
				'condition' => array( 'bg_type' => 'image' ),
				'selectors' => array( '{{WRAPPER}} .xtra-parallax__bg' => 'background-position: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_parallax_controls(): void {

		$this->start_controls_section(
			'section_parallax',
			array(
				'label' => esc_html__( 'Parallax Settings', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'parallax_type',
			array(
				'label'   => esc_html__( 'Parallax Type', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'scroll',
				'options' => array(
					'scroll' => esc_html__( 'Scroll', 'talindo-addons-for-elementor' ),
					'mouse'  => esc_html__( 'Mouse Move', 'talindo-addons-for-elementor' ),
					'both'   => esc_html__( 'Scroll + Mouse', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'scroll_speed',
			array(
				'label'   => esc_html__( 'Scroll Speed', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SLIDER,
				'default' => array( 'size' => 0.4 ),
				'range'   => array( 'px' => array( 'min' => -1, 'max' => 1, 'step' => 0.05 ) ),
				'condition' => array( 'parallax_type' => array( 'scroll', 'both' ) ),
			)
		);

		$this->add_control(
			'mouse_speed',
			array(
				'label'   => esc_html__( 'Mouse Sensitivity', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SLIDER,
				'default' => array( 'size' => 30 ),
				'range'   => array( 'px' => array( 'min' => 1, 'max' => 100 ) ),
				'condition' => array( 'parallax_type' => array( 'mouse', 'both' ) ),
			)
		);

		$this->add_control(
			'disable_on_mobile',
			array(
				'label'        => esc_html__( 'Disable on Mobile', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->end_controls_section();
	}

	private function register_content_controls(): void {

		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'Content', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'content_text',
			array(
				'label'   => esc_html__( 'Content', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::WYSIWYG,
				'default' => '<h2>Your Content Here</h2><p>Place your text or elements inside this section.</p>',
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_responsive_control(
			'min_height',
			array(
				'label'      => esc_html__( 'Min Height', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh' ),
				'default'    => array( 'size' => 400, 'unit' => 'px' ),
				'range'      => array( 'px' => array( 'min' => 100, 'max' => 1200 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-parallax' => 'min-height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'content_align',
			array(
				'label'     => esc_html__( 'Content Alignment', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array( 'title' => esc_html__( 'Left', 'talindo-addons-for-elementor' ),   'icon' => 'eicon-text-align-left' ),
					'center' => array( 'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ), 'icon' => 'eicon-text-align-center' ),
					'right'  => array( 'title' => esc_html__( 'Right', 'talindo-addons-for-elementor' ),  'icon' => 'eicon-text-align-right' ),
				),
				'default'   => 'center',
				'selectors' => array( '{{WRAPPER}} .xtra-parallax__content' => 'text-align: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_style_controls(): void {

		$this->start_controls_section(
			'section_style_overlay',
			array(
				'label' => esc_html__( 'Overlay', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'overlay_bg',
				'label'    => esc_html__( 'Overlay', 'talindo-addons-for-elementor' ),
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-parallax__overlay',
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
			)
		);

		$this->add_control(
			'overlay_opacity',
			array(
				'label'     => esc_html__( 'Opacity', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array( 'px' => array( 'min' => 0, 'max' => 1, 'step' => 0.01 ) ),
				'default'   => array( 'size' => 0 ),
				'selectors' => array( '{{WRAPPER}} .xtra-parallax__overlay' => 'opacity: {{SIZE}};' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_style_content',
			array(
				'label' => esc_html__( 'Content', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'content_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'default'    => array( 'top' => '80', 'right' => '40', 'bottom' => '80', 'left' => '40', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-parallax__content' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'content_typography', 'selector' => '{{WRAPPER}} .xtra-parallax__content' )
		);

		$this->add_control(
			'content_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .xtra-parallax__content' => 'color: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$bg_url = '';
		if ( 'image' === ( $settings['bg_type'] ?? 'image' ) && ! empty( $settings['bg_image']['url'] ) ) {
			$bg_url = $settings['bg_image']['url'];
		}

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'              => 'xtra-parallax',
				'data-type'          => esc_attr( $settings['parallax_type'] ?? 'scroll' ),
				'data-scroll-speed'  => esc_attr( $settings['scroll_speed']['size'] ?? 0.4 ),
				'data-mouse-speed'   => esc_attr( $settings['mouse_speed']['size'] ?? 30 ),
				'data-disable-mobile'=> ( 'yes' === ( $settings['disable_on_mobile'] ?? 'yes' ) ) ? '1' : '0',
			)
		);
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<div class="xtra-parallax__bg"<?php if ( \Xtra\Addons\Css::url( $bg_url ) ) : ?> style="<?php echo esc_attr( 'background-image:' . \Xtra\Addons\Css::url( $bg_url ) ); ?>"<?php endif; ?> aria-hidden="true"></div>
			<div class="xtra-parallax__overlay" aria-hidden="true"></div>
			<div class="xtra-parallax__content">
				<?php echo wp_kses_post( $settings['content_text'] ?? '' ); ?>
			</div>
		</div>
		<?php
	}
}
