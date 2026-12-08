<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Before After widget — drag-reveal image comparison with touch support.
 */
class Before_After extends \Elementor\Widget_Base {

	public function get_name(): string { return 'xtra-before-after'; }
	public function get_title(): string { return esc_html__( 'Before / After', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string { return 'eicon-image-before-after'; }
	public function get_categories(): array { return array( 'xtra-creative' ); }
	public function get_keywords(): array { return array( 'before', 'after', 'comparison', 'slider', 'reveal', 'image', 'xtra' ); }
	public function get_custom_help_url(): string { return 'https://xtra-addons.com/docs/before-after/'; }
	public function get_script_depends(): array { return array( 'xtra-before-after' ); }
	public function get_style_depends(): array { return array( 'xtra-before-after', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool { return false; }
	protected function is_dynamic_content(): bool { return false; }

	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	private function register_content_controls(): void {

		// ── Images ─────────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_images',
			array(
				'label' => esc_html__( 'Images', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'before_image',
			array(
				'label'   => esc_html__( 'Before Image', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::MEDIA,
				'default' => array( 'url' => \Elementor\Utils::get_placeholder_image_src() ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_control(
			'before_label',
			array(
				'label'   => esc_html__( 'Before Label', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'Before', 'talindo-addons-for-elementor' ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_control(
			'after_image',
			array(
				'label'   => esc_html__( 'After Image', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::MEDIA,
				'default' => array( 'url' => \Elementor\Utils::get_placeholder_image_src() ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_control(
			'after_label',
			array(
				'label'   => esc_html__( 'After Label', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'After', 'talindo-addons-for-elementor' ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Image_Size::get_type(),
			array(
				'name'    => 'image_size',
				'default' => 'large',
			)
		);

		$this->end_controls_section();

		// ── Settings ───────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_settings',
			array(
				'label' => esc_html__( 'Settings', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'orientation',
			array(
				'label'   => esc_html__( 'Orientation', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'horizontal',
				'options' => array(
					'horizontal' => esc_html__( 'Horizontal', 'talindo-addons-for-elementor' ),
					'vertical'   => esc_html__( 'Vertical', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'initial_position',
			array(
				'label'      => esc_html__( 'Initial Position (%)', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( '%' ),
				'default'    => array(
					'size' => 50,
					'unit' => '%',
				),
				'range'      => array(
					'%' => array(
						'min' => 5,
						'max' => 95,
					),
				),
			)
		);

		$this->add_control(
			'handle_style',
			array(
				'label'   => esc_html__( 'Handle Style', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'circle',
				'options' => array(
					'circle' => esc_html__( 'Circle with Arrows', 'talindo-addons-for-elementor' ),
					'line'   => esc_html__( 'Line Only', 'talindo-addons-for-elementor' ),
					'square' => esc_html__( 'Square', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'show_labels',
			array(
				'label'        => esc_html__( 'Show Labels', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'label_position',
			array(
				'label'     => esc_html__( 'Label Position', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'edge',
				'options'   => array(
					'edge'   => esc_html__( 'Edges', 'talindo-addons-for-elementor' ),
					'center' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'show_labels' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_style_controls(): void {

		$this->start_controls_section(
			'section_style_handle',
			array(
				'label' => esc_html__( 'Handle', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'handle_color',
			array(
				'label'     => esc_html__( 'Handle Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .xtra-ba__handle-circle' => 'background: {{VALUE}}; border-color: {{VALUE}};',
					'{{WRAPPER}} .xtra-ba__handle-line'   => 'background: {{VALUE}};',
					'{{WRAPPER}} .xtra-ba__arrow'         => 'border-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'handle_size',
			array(
				'label'     => esc_html__( 'Handle Circle Size', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'size_units'=> array( 'px' ),
				'default'   => array( 'size' => 48 ),
				'range'     => array( 'px' => array( 'min' => 24, 'max' => 100 ) ),
				'selectors' => array(
					'{{WRAPPER}} .xtra-ba__handle-circle' => 'width: {{SIZE}}px; height: {{SIZE}}px;',
				),
			)
		);

		$this->add_control(
			'handle_circle_bg',
			array(
				'label'     => esc_html__( 'Circle Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .xtra-ba__handle-circle' => 'background: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'handle_circle_shadow',
				'selector' => '{{WRAPPER}} .xtra-ba__handle-circle',
				'fields_options' => array(
					'box_shadow_type' => array( 'default' => 'yes' ),
					'box_shadow'      => array( 'default' => array( 'horizontal' => 0, 'vertical' => 2, 'blur' => 8, 'spread' => 0, 'color' => 'rgba(0,0,0,0.35)' ) ),
				),
			)
		);

		$this->add_control(
			'handle_line_width',
			array(
				'label'     => esc_html__( 'Divider Line Width (px)', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'default'   => array( 'size' => 2 ),
				'range'     => array( 'px' => array( 'min' => 1, 'max' => 8 ) ),
				'selectors' => array( '{{WRAPPER}} .xtra-ba__handle-line' => 'width: {{SIZE}}px;' ),
				'separator' => 'before',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_style_labels',
			array(
				'label'     => esc_html__( 'Labels', 'talindo-addons-for-elementor' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_labels' => 'yes' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'label_typography', 'selector' => '{{WRAPPER}} .xtra-ba__label' )
		);

		$this->add_control(
			'label_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .xtra-ba__label' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'label_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => 'rgba(0,0,0,0.45)',
				'selectors' => array( '{{WRAPPER}} .xtra-ba__label' => 'background: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'label_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'default'    => array( 'top' => '5', 'right' => '12', 'bottom' => '5', 'left' => '12', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-ba__label' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'label_border_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array( 'top' => '4', 'right' => '4', 'bottom' => '4', 'left' => '4', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-ba__label' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_style_image',
			array(
				'label' => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'max_height',
			array(
				'label'      => esc_html__( 'Max Height', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh' ),
				'range'      => array(
					'px' => array( 'min' => 100, 'max' => 1000 ),
					'vh' => array( 'min' => 20, 'max' => 100 ),
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-ba__container' => 'max-height: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .xtra-ba__img--after' => 'max-height: {{SIZE}}{{UNIT}};',
				),
				'description' => esc_html__( 'Limits overall height; images scale within the box (use Object fit to control cropping).', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'image_object_fit_heading',
			array(
				'label'     => esc_html__( 'Object fit', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'image_object_fit',
			array(
				'label'     => esc_html__( 'Fit', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'cover',
				'options'   => array(
					'fill'    => esc_html__( 'Fill', 'talindo-addons-for-elementor' ),
					'contain' => esc_html__( 'Contain', 'talindo-addons-for-elementor' ),
					'cover'   => esc_html__( 'Cover', 'talindo-addons-for-elementor' ),
					'none'    => esc_html__( 'None', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array(
					'{{WRAPPER}} .xtra-ba__img--before' => 'object-fit: {{VALUE}};',
					'{{WRAPPER}} .xtra-ba__img--after'  => 'object-fit: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'image_object_position',
			array(
				'label'     => esc_html__( 'Object position', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'center center',
				'options'   => array(
					'center center'       => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
					'center top'          => esc_html__( 'Top', 'talindo-addons-for-elementor' ),
					'center bottom'       => esc_html__( 'Bottom', 'talindo-addons-for-elementor' ),
					'left center'         => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
					'right center'        => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
					'left top'            => esc_html__( 'Top Left', 'talindo-addons-for-elementor' ),
					'right top'           => esc_html__( 'Top Right', 'talindo-addons-for-elementor' ),
					'left bottom'         => esc_html__( 'Bottom Left', 'talindo-addons-for-elementor' ),
					'right bottom'        => esc_html__( 'Bottom Right', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array(
					'{{WRAPPER}} .xtra-ba__img--before' => 'object-position: {{VALUE}};',
					'{{WRAPPER}} .xtra-ba__img--after'  => 'object-position: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'border_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-ba__container' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'container_border',
				'selector' => '{{WRAPPER}} .xtra-ba__container',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array( 'name' => 'image_shadow', 'selector' => '{{WRAPPER}} .xtra-ba__container' )
		);

		$this->end_controls_section();
	}

	/**
	 * Build <img> for comparison layer (Elementor image size + required BEM classes).
	 *
	 * @param array<string, mixed> $settings   Widget settings.
	 * @param string               $media_key  Control key: before_image | after_image.
	 * @param string               $layer      before | after.
	 */
	private function get_layer_image_html( array $settings, string $media_key, string $layer ): string {
		$media = isset( $settings[ $media_key ] ) && is_array( $settings[ $media_key ] ) ? $settings[ $media_key ] : array();
		$url   = ! empty( $media['url'] ) ? $media['url'] : '';
		$id    = ! empty( $media['id'] ) ? (int) $media['id'] : 0;

		$alt_key = 'before_image' === $media_key ? 'before_label' : 'after_label';
		$alt     = isset( $settings[ $alt_key ] ) ? $settings[ $alt_key ] : ( 'before' === $layer ? 'Before' : 'After' );

		$html = '';
		if ( $id ) {
			$html = \Elementor\Group_Control_Image_Size::get_attachment_image_html( $settings, 'image_size', $media_key );
			if ( $html ) {
				if ( false !== strpos( $html, 'class="' ) ) {
					$html = preg_replace( '/class="/', 'class="xtra-ba__img xtra-ba__img--' . $layer . ' ', $html, 1 );
				} else {
					$html = preg_replace( '/<img\s/i', '<img class="xtra-ba__img xtra-ba__img--' . $layer . '" ', $html, 1 );
				}
				if ( false === strpos( $html, 'draggable=' ) ) {
					$html = preg_replace( '/<img\s/i', '<img draggable="false" ', $html, 1 );
				}
			}
		}

		if ( ! $html && $url ) {
			$html = sprintf(
				'<img class="xtra-ba__img xtra-ba__img--%1$s" src="%2$s" alt="%3$s" draggable="false" />',
				esc_attr( $layer ),
				esc_url( $url ),
				esc_attr( $alt )
			);
		}

		return $html;
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$before_html = $this->get_layer_image_html( $settings, 'before_image', 'before' );
		$after_html  = $this->get_layer_image_html( $settings, 'after_image', 'after' );

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'              => array( 'xtra-before-after', 'xtra-ba--' . esc_attr( $settings['orientation'] ?? 'horizontal' ), 'xtra-ba--handle-' . esc_attr( $settings['handle_style'] ?? 'circle' ) ),
				'data-orientation'   => esc_attr( $settings['orientation'] ?? 'horizontal' ),
				'data-initial'       => absint( $settings['initial_position']['size'] ?? 50 ),
				'data-handle'        => esc_attr( $settings['handle_style'] ?? 'circle' ),
				'data-show-labels'   => ( 'yes' === $settings['show_labels'] ) ? '1' : '0',
				'data-label-pos'     => esc_attr( $settings['label_position'] ?? 'edge' ),
			)
		);
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<div class="xtra-ba__container" role="img" aria-label="<?php echo esc_attr( $settings['before_label'] ?? 'Before' ); ?> / <?php echo esc_attr( $settings['after_label'] ?? 'After' ); ?>">

				<?php // The "after" image is the full-size base layer (it sets the box height); the "before" image sits on top, clipped from the right, so both always share the same size and position. ?>
				<?php if ( $after_html ) : ?>
					<?php echo $after_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor / wp_get_attachment_image markup. ?>
				<?php endif; ?>

				<div class="xtra-ba__before-wrap">
					<?php if ( $before_html ) : ?>
						<?php echo $before_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php endif; ?>
				</div>

				<?php if ( 'yes' === $settings['show_labels'] ) : ?>
				<span class="xtra-ba__label xtra-ba__label--before" aria-hidden="true"><?php echo esc_html( $settings['before_label'] ?? 'Before' ); ?></span>
				<span class="xtra-ba__label xtra-ba__label--after" aria-hidden="true"><?php echo esc_html( $settings['after_label'] ?? 'After' ); ?></span>
				<?php endif; ?>

				<div class="xtra-ba__handle" role="slider" aria-label="<?php esc_attr_e( 'Image comparison handle', 'talindo-addons-for-elementor' ); ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo absint( $settings['initial_position']['size'] ?? 50 ); ?>" tabindex="0">
					<div class="xtra-ba__handle-line"></div>
					<div class="xtra-ba__handle-circle">
						<span class="xtra-ba__arrow xtra-ba__arrow--left" aria-hidden="true"></span>
						<span class="xtra-ba__arrow xtra-ba__arrow--right" aria-hidden="true"></span>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
