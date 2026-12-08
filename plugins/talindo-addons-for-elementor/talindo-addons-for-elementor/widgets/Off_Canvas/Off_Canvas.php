<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Off Canvas widget — slide-in panel from any edge with overlay and body scroll lock.
 */
class Off_Canvas extends \Elementor\Widget_Base {

	public function get_name(): string { return 'xtra-off-canvas'; }
	public function get_title(): string { return esc_html__( 'Off Canvas', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string { return 'eicon-sidebar'; }
	public function get_categories(): array { return array( 'xtra-general' ); }
	public function get_keywords(): array { return array( 'off canvas', 'sidebar', 'panel', 'drawer', 'slide', 'xtra' ); }
	public function get_custom_help_url(): string { return 'https://xtra-addons.com/docs/off-canvas/'; }
	public function get_script_depends(): array { return array( 'xtra-off-canvas' ); }
	public function get_style_depends(): array { return array( 'xtra-off-canvas', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool { return false; }
	protected function is_dynamic_content(): bool { return false; }

	protected function register_controls(): void {
		$this->register_button_controls();
		$this->register_panel_controls();
		$this->register_style_controls();
	}

	private function register_button_controls(): void {

		$this->start_controls_section(
			'section_button',
			array(
				'label' => esc_html__( 'Trigger Button', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'button_text',
			array(
				'label'   => esc_html__( 'Button Text', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'Open Menu', 'talindo-addons-for-elementor' ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_control(
			'button_icon',
			array(
				'label'   => esc_html__( 'Button Icon', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::ICONS,
				'default' => array( 'value' => 'fas fa-bars', 'library' => 'fa-solid' ),
			)
		);

		$this->add_control(
			'button_icon_position',
			array(
				'label'   => esc_html__( 'Icon Position', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'before',
				'options' => array(
					'before' => esc_html__( 'Before Text', 'talindo-addons-for-elementor' ),
					'after'  => esc_html__( 'After Text', 'talindo-addons-for-elementor' ),
					'only'   => esc_html__( 'Icon Only', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_responsive_control(
			'button_align',
			array(
				'label'     => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array( 'title' => esc_html__( 'Left', 'talindo-addons-for-elementor' ),   'icon' => 'eicon-text-align-left' ),
					'center' => array( 'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ), 'icon' => 'eicon-text-align-center' ),
					'right'  => array( 'title' => esc_html__( 'Right', 'talindo-addons-for-elementor' ),  'icon' => 'eicon-text-align-right' ),
				),
				'default'   => 'left',
				'selectors' => array( '{{WRAPPER}} .xtra-off-canvas__btn-wrap' => 'text-align: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_panel_controls(): void {

		$this->start_controls_section(
			'section_panel',
			array(
				'label' => esc_html__( 'Panel', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'panel_position',
			array(
				'label'   => esc_html__( 'Slide From', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'left',
				'options' => array(
					'left'   => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
					'right'  => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
					'top'    => esc_html__( 'Top', 'talindo-addons-for-elementor' ),
					'bottom' => esc_html__( 'Bottom', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_responsive_control(
			'panel_width',
			array(
				'label'      => esc_html__( 'Panel Width', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'default'    => array( 'size' => 320, 'unit' => 'px' ),
				'range'      => array( 'px' => array( 'min' => 100, 'max' => 800 ) ),
				'condition'  => array( 'panel_position' => array( 'left', 'right' ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-off-canvas__panel' => 'width: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'panel_height',
			array(
				'label'      => esc_html__( 'Panel Height', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vh' ),
				'default'    => array( 'size' => 320, 'unit' => 'px' ),
				'range'      => array( 'px' => array( 'min' => 100, 'max' => 800 ) ),
				'condition'  => array( 'panel_position' => array( 'top', 'bottom' ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-off-canvas__panel' => 'height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'show_overlay',
			array(
				'label'        => esc_html__( 'Show Overlay', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'close_on_overlay',
			array(
				'label'        => esc_html__( 'Close on Overlay Click', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'show_overlay' => 'yes' ),
			)
		);

		$this->add_control(
			'lock_body_scroll',
			array(
				'label'        => esc_html__( 'Lock Body Scroll', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_close_btn',
			array(
				'label'        => esc_html__( 'Show Close Button', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'panel_title',
			array(
				'label'   => esc_html__( 'Panel Title', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '',
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_control(
			'panel_content',
			array(
				'label'   => esc_html__( 'Panel Content', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::WYSIWYG,
				'default' => '<p>' . esc_html__( 'Add your content here. This supports full HTML.', 'talindo-addons-for-elementor' ) . '</p>',
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->end_controls_section();
	}

	private function register_style_controls(): void {

		// Button style
		$this->start_controls_section(
			'section_style_button',
			array(
				'label' => esc_html__( 'Button', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'btn_typography', 'selector' => '{{WRAPPER}} .xtra-off-canvas__btn' )
		);

		$this->start_controls_tabs( 'btn_tabs' );
		$this->start_controls_tab( 'btn_normal', array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) ) );

		$this->add_control(
			'btn_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-off-canvas__btn' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'btn_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-off-canvas__btn' => 'background: {{VALUE}};' ),
			)
		);

		$this->end_controls_tab();
		$this->start_controls_tab( 'btn_hover', array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) ) );

		$this->add_control(
			'btn_hover_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-off-canvas__btn:hover' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'btn_hover_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-off-canvas__btn:hover' => 'background: {{VALUE}};' ),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_responsive_control(
			'btn_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'default'    => array( 'top' => '10', 'right' => '24', 'bottom' => '10', 'left' => '24', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-off-canvas__btn' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'btn_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array( 'top' => '6', 'right' => '6', 'bottom' => '6', 'left' => '6', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-off-canvas__btn' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		// Panel style
		$this->start_controls_section(
			'section_style_panel',
			array(
				'label' => esc_html__( 'Panel', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'panel_bg',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-off-canvas__panel',
				'fields_options' => array(
					'background' => array( 'default' => 'classic' ),
					'color'      => array( 'default' => '#ffffff' ),
				),
			)
		);

		$this->add_responsive_control(
			'panel_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'default'    => array( 'top' => '32', 'right' => '32', 'bottom' => '32', 'left' => '32', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-off-canvas__panel-inner' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array( 'name' => 'panel_border', 'selector' => '{{WRAPPER}} .xtra-off-canvas__panel' )
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array( 'name' => 'panel_shadow', 'selector' => '{{WRAPPER}} .xtra-off-canvas__panel' )
		);

		$this->end_controls_section();

		// ── Panel Header ───────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_panel_header',
			array(
				'label' => esc_html__( 'Panel Header', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'panel_title_typography', 'label' => esc_html__( 'Title Typography', 'talindo-addons-for-elementor' ), 'selector' => '{{WRAPPER}} .xtra-off-canvas__panel-title' )
		);

		$this->add_control(
			'panel_title_color',
			array(
				'label'     => esc_html__( 'Title Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-off-canvas__panel-title' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'close_btn_color',
			array(
				'label'     => esc_html__( 'Close Button Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-off-canvas__close' => 'color: {{VALUE}};' ),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'close_btn_bg',
			array(
				'label'     => esc_html__( 'Close Button Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-off-canvas__close' => 'background: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'close_btn_size',
			array(
				'label'     => esc_html__( 'Close Button Size', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'size_units'=> array( 'px' ),
				'default'   => array( 'size' => 32 ),
				'range'     => array( 'px' => array( 'min' => 20, 'max' => 60 ) ),
				'selectors' => array( '{{WRAPPER}} .xtra-off-canvas__close' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		// ── Overlay ────────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_overlay',
			array(
				'label'     => esc_html__( 'Overlay', 'talindo-addons-for-elementor' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_overlay' => 'yes' ),
			)
		);

		$this->add_control(
			'overlay_color',
			array(
				'label'     => esc_html__( 'Overlay Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => 'rgba(0,0,0,0.5)',
				'selectors' => array( '{{WRAPPER}} .xtra-off-canvas__overlay' => 'background: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();

		// ── Button (full) ──────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_btn_extra',
			array(
				'label' => esc_html__( 'Button: Border & Shadow', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array( 'name' => 'btn_border', 'selector' => '{{WRAPPER}} .xtra-off-canvas__btn' )
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array( 'name' => 'btn_shadow', 'selector' => '{{WRAPPER}} .xtra-off-canvas__btn' )
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$panel_id = 'xtra-oc-' . $this->get_id();

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'            => 'xtra-off-canvas',
				'data-position'    => esc_attr( $settings['panel_position'] ?? 'left' ),
				'data-overlay'     => ( 'yes' === ( $settings['show_overlay'] ?? 'yes' ) ) ? '1' : '0',
				'data-close-ov'    => ( 'yes' === ( $settings['close_on_overlay'] ?? 'yes' ) ) ? '1' : '0',
				'data-lock-scroll' => ( 'yes' === ( $settings['lock_body_scroll'] ?? 'yes' ) ) ? '1' : '0',
				'data-panel-id'    => esc_attr( $panel_id ),
			)
		);

		$icon_only = 'only' === ( $settings['button_icon_position'] ?? 'before' );
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<div class="xtra-off-canvas__btn-wrap">
				<button class="xtra-off-canvas__btn"
					aria-expanded="false"
					aria-controls="<?php echo esc_attr( $panel_id ); ?>"
					aria-label="<?php echo $icon_only ? esc_attr( $settings['button_text'] ?? '' ) : ''; ?>">
					<?php
					$show_text   = ! $icon_only && ! empty( $settings['button_text'] );
					$show_icon   = ! empty( $settings['button_icon']['value'] );
					$icon_before = 'before' === ( $settings['button_icon_position'] ?? 'before' );
					if ( $show_icon && $icon_before ) {
						\Elementor\Icons_Manager::render_icon( $settings['button_icon'], array( 'aria-hidden' => 'true' ) );
					}
					if ( $show_text ) {
						echo esc_html( $settings['button_text'] );
					}
					if ( $show_icon && ! $icon_before ) {
						\Elementor\Icons_Manager::render_icon( $settings['button_icon'], array( 'aria-hidden' => 'true' ) );
					}
					// Icon-only mode: the icon was already printed above (before or after the empty label).

					?>
				</button>
			</div>

			<div class="xtra-off-canvas__panel xtra-off-canvas__panel--<?php echo esc_attr( $settings['panel_position'] ?? 'left' ); ?>"
				id="<?php echo esc_attr( $panel_id ); ?>"
				role="dialog"
				aria-modal="false"
				aria-hidden="true"
				aria-label="<?php echo esc_attr( $settings['panel_title'] ?? '' ); ?>">
				<div class="xtra-off-canvas__panel-inner">
					<div class="xtra-off-canvas__panel-header">
						<?php if ( ! empty( $settings['panel_title'] ) ) : ?>
						<h3 class="xtra-off-canvas__panel-title"><?php echo esc_html( $settings['panel_title'] ); ?></h3>
						<?php endif; ?>
						<?php if ( 'yes' === ( $settings['show_close_btn'] ?? 'yes' ) ) : ?>
						<button class="xtra-off-canvas__close" aria-label="<?php esc_attr_e( 'Close panel', 'talindo-addons-for-elementor' ); ?>">
							<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
						</button>
						<?php endif; ?>
					</div>
					<div class="xtra-off-canvas__panel-body">
						<?php echo wp_kses_post( $settings['panel_content'] ?? '' ); ?>
					</div>
				</div>
			</div>

			<?php if ( 'yes' === ( $settings['show_overlay'] ?? 'yes' ) ) : ?>
			<div class="xtra-off-canvas__overlay" aria-hidden="true" tabindex="-1"></div>
			<?php endif; ?>
		</div>
		<?php
	}
}
