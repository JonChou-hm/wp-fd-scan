<?php
/**
 * Flip Box Widget
 *
 * Elementor widget for 3D flip boxes.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;
use Elementor\Icons_Manager;
use Elementor\Group_Control_Image_Size;
use Elementor\Utils;

/**
 * Class FlipBoxWidget
 *
 * Flip box widget for Elementor.
 */
class FlipBoxWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-flip-box';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Flip Box', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-flip-box';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'flip', 'box', 'card', '3d', 'hover' );
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_front_side_controls();
		$this->register_back_side_controls();
		$this->register_settings_controls();
		$this->register_front_style_controls();
		$this->register_back_style_controls();
		$this->register_button_style_controls();
	}

	/**
	 * Register front side controls.
	 *
	 * @return void
	 */
	private function register_front_side_controls(): void {
		$this->start_controls_section(
			'section_front',
			array(
				'label' => esc_html__( 'Front Side', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'front_graphic_type',
			array(
				'label'   => esc_html__( 'Graphic Element', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::CHOOSE,
				'options' => array(
					'none'  => array(
						'title' => esc_html__( 'None', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-ban',
					),
					'image' => array(
						'title' => esc_html__( 'Image', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-image-bold',
					),
					'icon'  => array(
						'title' => esc_html__( 'Icon', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-star',
					),
				),
				'default' => 'icon',
			)
		);

		$this->add_control(
			'front_image',
			array(
				'label'     => esc_html__( 'Choose Image', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::MEDIA,
				'default'   => array(
					'url' => Utils::get_placeholder_image_src(),
				),
				'condition' => array(
					'front_graphic_type' => 'image',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Image_Size::get_type(),
			array(
				'name'      => 'front_image',
				'default'   => 'thumbnail',
				'condition' => array(
					'front_graphic_type' => 'image',
				),
			)
		);

		$this->add_control(
			'front_icon',
			array(
				'label'     => esc_html__( 'Icon', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::ICONS,
				'default'   => array(
					'value'   => 'fas fa-star',
					'library' => 'fa-solid',
				),
				'condition' => array(
					'front_graphic_type' => 'icon',
				),
			)
		);

		$this->add_control(
			'front_title',
			array(
				'label'   => esc_html__( 'Title', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'This is the heading', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'front_description',
			array(
				'label'   => esc_html__( 'Description', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXTAREA,
				'default' => esc_html__( 'Lorem ipsum dolor sit amet, consectetur adipiscing elit.', 'sweipe-widgets-for-elementor' ),
				'rows'    => 3,
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register back side controls.
	 *
	 * @return void
	 */
	private function register_back_side_controls(): void {
		$this->start_controls_section(
			'section_back',
			array(
				'label' => esc_html__( 'Back Side', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'back_graphic_type',
			array(
				'label'   => esc_html__( 'Graphic Element', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::CHOOSE,
				'options' => array(
					'none'  => array(
						'title' => esc_html__( 'None', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-ban',
					),
					'image' => array(
						'title' => esc_html__( 'Image', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-image-bold',
					),
					'icon'  => array(
						'title' => esc_html__( 'Icon', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-star',
					),
				),
				'default' => 'none',
			)
		);

		$this->add_control(
			'back_image',
			array(
				'label'     => esc_html__( 'Choose Image', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::MEDIA,
				'default'   => array(
					'url' => Utils::get_placeholder_image_src(),
				),
				'condition' => array(
					'back_graphic_type' => 'image',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Image_Size::get_type(),
			array(
				'name'      => 'back_image',
				'default'   => 'thumbnail',
				'condition' => array(
					'back_graphic_type' => 'image',
				),
			)
		);

		$this->add_control(
			'back_icon',
			array(
				'label'     => esc_html__( 'Icon', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::ICONS,
				'default'   => array(
					'value'   => 'fas fa-check',
					'library' => 'fa-solid',
				),
				'condition' => array(
					'back_graphic_type' => 'icon',
				),
			)
		);

		$this->add_control(
			'back_title',
			array(
				'label'   => esc_html__( 'Title', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'This is the back', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'back_description',
			array(
				'label'   => esc_html__( 'Description', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXTAREA,
				'default' => esc_html__( 'Ut elit tellus, luctus nec ullamcorper mattis, pulvinar dapibus leo.', 'sweipe-widgets-for-elementor' ),
				'rows'    => 3,
			)
		);

		$this->add_control(
			'button_text',
			array(
				'label'     => esc_html__( 'Button Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Click Here', 'sweipe-widgets-for-elementor' ),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'button_link',
			array(
				'label'       => esc_html__( 'Link', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://your-link.com', 'sweipe-widgets-for-elementor' ),
				'default'     => array(
					'url' => '#',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register settings controls.
	 *
	 * @return void
	 */
	private function register_settings_controls(): void {
		$this->start_controls_section(
			'section_settings',
			array(
				'label' => esc_html__( 'Settings', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_responsive_control(
			'height',
			array(
				'label'      => esc_html__( 'Height', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh' ),
				'range'      => array(
					'px' => array(
						'min' => 100,
						'max' => 600,
					),
					'vh' => array(
						'min' => 10,
						'max' => 100,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 280,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="flip-box"]' => 'height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'flip_direction',
			array(
				'label'   => esc_html__( 'Flip Direction', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'horizontal' => esc_html__( 'Horizontal', 'sweipe-widgets-for-elementor' ),
					'vertical'   => esc_html__( 'Vertical', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'horizontal',
			)
		);

		$this->add_control(
			'flip_effect',
			array(
				'label'   => esc_html__( 'Flip Effect', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'flip'     => esc_html__( 'Flip', 'sweipe-widgets-for-elementor' ),
					'slide'    => esc_html__( 'Slide', 'sweipe-widgets-for-elementor' ),
					'push'     => esc_html__( 'Push', 'sweipe-widgets-for-elementor' ),
					'zoom-in'  => esc_html__( 'Zoom In', 'sweipe-widgets-for-elementor' ),
					'zoom-out' => esc_html__( 'Zoom Out', 'sweipe-widgets-for-elementor' ),
					'fade'     => esc_html__( 'Fade', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'flip',
			)
		);

		$this->add_border_radius_control(
			'border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-flipbox-front], [data-flipbox-back]'
		);

		$this->end_controls_section();
	}

	/**
	 * Register front side style controls.
	 *
	 * @return void
	 */
	private function register_front_style_controls(): void {
		$this->start_controls_section(
			'section_front_style',
			array(
				'label' => esc_html__( 'Front Side', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_background_control(
			'front_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-flipbox-front]'
		);

		$this->add_padding_control(
			'front_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-flipbox-front]'
		);

		$this->add_control(
			'front_vertical_position',
			array(
				'label'     => esc_html__( 'Vertical Position', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'top'    => array(
						'title' => esc_html__( 'Top', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-v-align-top',
					),
					'middle' => array(
						'title' => esc_html__( 'Middle', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-v-align-middle',
					),
					'bottom' => array(
						'title' => esc_html__( 'Bottom', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-v-align-bottom',
					),
				),
				'default'   => 'middle',
				'selectors' => array(
					'{{WRAPPER}} [data-flipbox-front]' => 'justify-content: {{VALUE}};',
				),
				'selectors_dictionary' => array(
					'top'    => 'flex-start',
					'middle' => 'center',
					'bottom' => 'flex-end',
				),
			)
		);

		$this->add_heading( 'front_icon_heading', esc_html__( 'Icon', 'sweipe-widgets-for-elementor' ) );

		$this->add_responsive_control(
			'front_icon_size',
			array(
				'label'      => esc_html__( 'Icon Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 20,
						'max' => 150,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 50,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-flipbox-front] [data-flipbox-icon]' => 'font-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} [data-flipbox-front] [data-flipbox-icon] svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array(
					'front_graphic_type' => 'icon',
				),
			)
		);

		$this->add_color_control(
			'front_icon_color',
			esc_html__( 'Icon Color', 'sweipe-widgets-for-elementor' ),
			'[data-flipbox-front] [data-flipbox-icon]'
		);

		$this->add_heading( 'front_title_heading', esc_html__( 'Title', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'front_title_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-flipbox-front] [data-flipbox-title]'
		);

		$this->add_typography_section(
			'front_title',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-flipbox-front] [data-flipbox-title]'
		);

		$this->add_heading( 'front_desc_heading', esc_html__( 'Description', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'front_description_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-flipbox-front] [data-flipbox-description]'
		);

		$this->add_typography_section(
			'front_description',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-flipbox-front] [data-flipbox-description]'
		);

		$this->end_controls_section();
	}

	/**
	 * Register back side style controls.
	 *
	 * @return void
	 */
	private function register_back_style_controls(): void {
		$this->start_controls_section(
			'section_back_style',
			array(
				'label' => esc_html__( 'Back Side', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_background_control(
			'back_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-flipbox-back]'
		);

		$this->add_padding_control(
			'back_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-flipbox-back]'
		);

		$this->add_control(
			'back_vertical_position',
			array(
				'label'     => esc_html__( 'Vertical Position', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'top'    => array(
						'title' => esc_html__( 'Top', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-v-align-top',
					),
					'middle' => array(
						'title' => esc_html__( 'Middle', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-v-align-middle',
					),
					'bottom' => array(
						'title' => esc_html__( 'Bottom', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-v-align-bottom',
					),
				),
				'default'   => 'middle',
				'selectors' => array(
					'{{WRAPPER}} [data-flipbox-back]' => 'justify-content: {{VALUE}};',
				),
				'selectors_dictionary' => array(
					'top'    => 'flex-start',
					'middle' => 'center',
					'bottom' => 'flex-end',
				),
			)
		);

		$this->add_heading( 'back_icon_heading', esc_html__( 'Icon', 'sweipe-widgets-for-elementor' ) );

		$this->add_responsive_control(
			'back_icon_size',
			array(
				'label'      => esc_html__( 'Icon Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 20,
						'max' => 150,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 50,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-flipbox-back] [data-flipbox-icon]' => 'font-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} [data-flipbox-back] [data-flipbox-icon] svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array(
					'back_graphic_type' => 'icon',
				),
			)
		);

		$this->add_color_control(
			'back_icon_color',
			esc_html__( 'Icon Color', 'sweipe-widgets-for-elementor' ),
			'[data-flipbox-back] [data-flipbox-icon]'
		);

		$this->add_heading( 'back_title_heading', esc_html__( 'Title', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'back_title_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-flipbox-back] [data-flipbox-title]'
		);

		$this->add_typography_section(
			'back_title',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-flipbox-back] [data-flipbox-title]'
		);

		$this->add_heading( 'back_desc_heading', esc_html__( 'Description', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'back_description_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-flipbox-back] [data-flipbox-description]'
		);

		$this->add_typography_section(
			'back_description',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-flipbox-back] [data-flipbox-description]'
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
			'[data-flipbox-button]'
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
			'[data-flipbox-button]',
			'color',
			'#ffffff'
		);

		$this->add_background_control(
			'button_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-flipbox-button]'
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
			'[data-flipbox-button]:hover'
		);

		$this->add_background_control(
			'button_hover_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-flipbox-button]:hover'
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_padding_control(
			'button_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-flipbox-button]'
		);

		$this->add_border_radius_control(
			'button_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-flipbox-button]'
		);

		$this->end_controls_section();
	}

	/**
	 * Render front or back side content.
	 *
	 * @param string $side     Side identifier ('front' or 'back').
	 * @param array  $settings Widget settings.
	 * @return void
	 */
	private function render_side_content( string $side, array $settings ): void {
		$graphic_type = $settings[ $side . '_graphic_type' ] ?? 'none';
		$title        = $settings[ $side . '_title' ] ?? '';
		$description  = $settings[ $side . '_description' ] ?? '';

		// Render graphic element.
		if ( 'icon' === $graphic_type && ! empty( $settings[ $side . '_icon' ]['value'] ) ) {
			?>
			<div data-flipbox-icon>
				<?php Icons_Manager::render_icon( $settings[ $side . '_icon' ], array( 'aria-hidden' => 'true' ) ); ?>
			</div>
			<?php
		} elseif ( 'image' === $graphic_type ) {
			$image_url = '';
			if ( ! empty( $settings[ $side . '_image' ]['id'] ) ) {
				$image_url = Group_Control_Image_Size::get_attachment_image_src( $settings[ $side . '_image' ]['id'], $side . '_image', $settings );
			} elseif ( ! empty( $settings[ $side . '_image' ]['url'] ) ) {
				$image_url = $settings[ $side . '_image' ]['url'];
			}

			if ( $image_url ) {
				?>
				<div data-flipbox-image>
					<img src="<?php echo esc_url( $image_url ); ?>" alt="" />
				</div>
				<?php
			}
		}

		// Render title.
		if ( ! empty( $title ) ) {
			?>
			<h3 data-flipbox-title><?php echo esc_html( $title ); ?></h3>
			<?php
		}

		// Render description.
		if ( ! empty( $description ) ) {
			?>
			<p data-flipbox-description><?php echo esc_html( $description ); ?></p>
			<?php
		}
	}

	/**
	 * Render widget output.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$flip_direction = $settings['flip_direction'] ?? 'horizontal';
		$flip_effect    = $settings['flip_effect'] ?? 'flip';

		$button_link = $settings['button_link'];
		$button_url  = ! empty( $button_link['url'] ) ? $button_link['url'] : '#';

		?>
		<div data-sweipe-widget="flip-box" data-flip-direction="<?php echo esc_attr( $flip_direction ); ?>" data-flip-effect="<?php echo esc_attr( $flip_effect ); ?>">
			<div data-flipbox-container>
				<div data-flipbox-front>
					<?php $this->render_side_content( 'front', $settings ); ?>
				</div>
				<div data-flipbox-back>
					<?php $this->render_side_content( 'back', $settings ); ?>

					<?php if ( ! empty( $settings['button_text'] ) ) : ?>
						<a href="<?php echo esc_url( $button_url ); ?>"
							data-flipbox-button
							<?php echo ! empty( $button_link['is_external'] ) ? 'target="_blank"' : ''; ?>
							<?php echo ! empty( $button_link['nofollow'] ) ? 'rel="nofollow"' : ''; ?>>
							<?php echo esc_html( $settings['button_text'] ); ?>
						</a>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}
}
