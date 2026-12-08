<?php
/**
 * Off-Canvas Widget
 *
 * Elementor widget for slide-out off-canvas panels.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;

/**
 * Class OffCanvasWidget
 *
 * Off-canvas panel widget for Elementor.
 */
class OffCanvasWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-off-canvas';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Off-Canvas', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-sidebar';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'off-canvas', 'sidebar', 'drawer', 'panel', 'menu' );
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
		$this->register_settings_controls();
		$this->register_button_style_controls();
		$this->register_panel_style_controls();
		$this->register_overlay_style_controls();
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
			'content_type',
			array(
				'label'   => esc_html__( 'Content Type', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'custom'    => esc_html__( 'Custom Content', 'sweipe-widgets-for-elementor' ),
					'shortcode' => esc_html__( 'Shortcode', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'custom',
			)
		);

		$this->add_control(
			'content',
			array(
				'label'     => esc_html__( 'Content', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::WYSIWYG,
				'default'   => esc_html__( 'Add your content here', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'content_type' => 'custom',
				),
			)
		);

		$this->add_control(
			'shortcode',
			array(
				'label'       => esc_html__( 'Shortcode', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => '[your_shortcode]',
				'condition'   => array(
					'content_type' => 'shortcode',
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

		$this->add_control(
			'position',
			array(
				'label'   => esc_html__( 'Position', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'left'   => esc_html__( 'Left', 'sweipe-widgets-for-elementor' ),
					'right'  => esc_html__( 'Right', 'sweipe-widgets-for-elementor' ),
					'top'    => esc_html__( 'Top', 'sweipe-widgets-for-elementor' ),
					'bottom' => esc_html__( 'Bottom', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'left',
			)
		);

		$this->add_control(
			'open_trigger',
			array(
				'label'   => esc_html__( 'Open Trigger', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'button'    => esc_html__( 'Button', 'sweipe-widgets-for-elementor' ),
					'page_load' => esc_html__( 'Page Load', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'button',
			)
		);

		$this->add_control(
			'button_text',
			array(
				'label'     => esc_html__( 'Button Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Open', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'open_trigger' => 'button',
				),
			)
		);

		$this->add_control(
			'button_icon',
			array(
				'label'     => esc_html__( 'Button Icon', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::ICONS,
				'default'   => array(
					'value'   => 'fas fa-bars',
					'library' => 'fa-solid',
				),
				'condition' => array(
					'open_trigger' => 'button',
				),
			)
		);

		$this->add_control(
			'button_icon_position',
			array(
				'label'     => esc_html__( 'Icon Position', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'options'   => array(
					'before' => esc_html__( 'Before', 'sweipe-widgets-for-elementor' ),
					'after'  => esc_html__( 'After', 'sweipe-widgets-for-elementor' ),
				),
				'default'   => 'before',
				'condition' => array(
					'open_trigger' => 'button',
				),
			)
		);

		$this->add_control(
			'close_button',
			array(
				'label'        => esc_html__( 'Show Close Button', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'close_on_overlay',
			array(
				'label'        => esc_html__( 'Close on Overlay Click', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'close_on_esc',
			array(
				'label'        => esc_html__( 'Close on ESC Key', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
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
				'label'     => esc_html__( 'Button', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'open_trigger' => 'button',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'button_typography',
				'selector' => '{{WRAPPER}} [data-offcanvas-trigger]',
			)
		);

		$this->add_responsive_control(
			'button_padding',
			array(
				'label'      => esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'default'    => array(
					'top'    => 12,
					'right'  => 24,
					'bottom' => 12,
					'left'   => 24,
					'unit'   => 'px',
				),
				'selectors'  => array(
					// phpcs:ignore Generic.Files.LineLength.TooLong
					'{{WRAPPER}} [data-offcanvas-trigger]' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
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

		$this->add_control(
			'button_text_color',
			array(
				'label'     => esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-offcanvas-trigger]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'button_background',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-offcanvas-trigger]' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'button_hover_tab',
			array(
				'label' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'button_hover_text_color',
			array(
				'label'     => esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-offcanvas-trigger]:hover' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'button_hover_background',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-offcanvas-trigger]:hover' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'      => 'button_border',
				'selector'  => '{{WRAPPER}} [data-offcanvas-trigger]',
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'button_border_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 50,
					),
					'%'  => array(
						'min' => 0,
						'max' => 50,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 4,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-offcanvas-trigger]' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register panel style controls.
	 *
	 * @return void
	 */
	private function register_panel_style_controls(): void {
		$this->start_controls_section(
			'section_panel_style',
			array(
				'label' => esc_html__( 'Panel', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'panel_width',
			array(
				'label'      => esc_html__( 'Width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range'      => array(
					'px' => array(
						'min' => 200,
						'max' => 800,
					),
					'%'  => array(
						'min' => 20,
						'max' => 100,
					),
					'vw' => array(
						'min' => 20,
						'max' => 100,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 300,
				),
				'condition'  => array(
					'position' => array( 'left', 'right' ),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-offcanvas-panel]' => '--sweipe-offcanvas-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'panel_height',
			array(
				'label'      => esc_html__( 'Height', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vh' ),
				'range'      => array(
					'px' => array(
						'min' => 100,
						'max' => 800,
					),
					'%'  => array(
						'min' => 20,
						'max' => 100,
					),
					'vh' => array(
						'min' => 20,
						'max' => 100,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 300,
				),
				'condition'  => array(
					'position' => array( 'top', 'bottom' ),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-offcanvas-panel]' => '--sweipe-offcanvas-height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 'panel_background',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} [data-offcanvas-panel]',
			)
		);

		$this->add_responsive_control(
			'panel_padding',
			array(
				'label'      => esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'default'    => array(
					'top'    => 20,
					'right'  => 20,
					'bottom' => 20,
					'left'   => 20,
					'unit'   => 'px',
				),
				'selectors'  => array(
					// phpcs:ignore Generic.Files.LineLength.TooLong
					'{{WRAPPER}} [data-offcanvas-content]' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'panel_box_shadow',
				'selector' => '{{WRAPPER}} [data-offcanvas-panel]',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register overlay style controls.
	 *
	 * @return void
	 */
	private function register_overlay_style_controls(): void {
		$this->start_controls_section(
			'section_overlay_style',
			array(
				'label' => esc_html__( 'Overlay', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'overlay_background',
			array(
				'label'     => esc_html__( 'Background Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(0, 0, 0, 0.5)',
				'selectors' => array(
					'{{WRAPPER}} [data-offcanvas-overlay]' => '--sweipe-offcanvas-overlay-bg: {{VALUE}};',
				),
			)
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

		$widget_id        = $this->get_id();
		$position         = $settings['position'] ?? 'left';
		$open_trigger     = $settings['open_trigger'] ?? 'button';
		$button_text      = $settings['button_text'] ?? '';
		$button_icon      = $settings['button_icon'] ?? array();
		$icon_position    = $settings['button_icon_position'] ?? 'before';
		$show_close       = 'yes' === ( $settings['close_button'] ?? 'yes' );
		$close_on_overlay = 'yes' === ( $settings['close_on_overlay'] ?? 'yes' );
		$close_on_esc     = 'yes' === ( $settings['close_on_esc'] ?? 'yes' );
		$content_type     = $settings['content_type'] ?? 'custom';
		$content          = $settings['content'] ?? '';
		$shortcode        = $settings['shortcode'] ?? '';

		$panel_id = 'offcanvas-panel-' . $widget_id;

		?>
		<div data-sweipe-widget="off-canvas"
			data-offcanvas-position="<?php echo esc_attr( $position ); ?>"
			data-offcanvas-close-overlay="<?php echo esc_attr( $close_on_overlay ? 'true' : 'false' ); ?>"
			data-offcanvas-close-esc="<?php echo esc_attr( $close_on_esc ? 'true' : 'false' ); ?>"
			data-offcanvas-auto-open="<?php echo esc_attr( 'page_load' === $open_trigger ? 'true' : 'false' ); ?>">

			<?php if ( 'button' === $open_trigger ) : ?>
				<button data-offcanvas-trigger
					aria-expanded="false"
					aria-controls="<?php echo esc_attr( $panel_id ); ?>">
					<?php if ( ! empty( $button_icon['value'] ) && 'before' === $icon_position ) : ?>
						<span data-offcanvas-icon>
							<i class="<?php echo esc_attr( $button_icon['value'] ); ?>" aria-hidden="true"></i>
						</span>
					<?php endif; ?>

					<?php if ( ! empty( $button_text ) ) : ?>
						<span data-offcanvas-text><?php echo esc_html( $button_text ); ?></span>
					<?php endif; ?>

					<?php if ( ! empty( $button_icon['value'] ) && 'after' === $icon_position ) : ?>
						<span data-offcanvas-icon>
							<i class="<?php echo esc_attr( $button_icon['value'] ); ?>" aria-hidden="true"></i>
						</span>
					<?php endif; ?>
				</button>
			<?php endif; ?>

			<div data-offcanvas-overlay aria-hidden="true"></div>

			<div data-offcanvas-panel
				id="<?php echo esc_attr( $panel_id ); ?>"
				role="dialog"
				aria-modal="true"
				aria-hidden="true">

				<?php if ( $show_close ) : ?>
					<button data-offcanvas-close
						aria-label="<?php esc_attr_e( 'Close', 'sweipe-widgets-for-elementor' ); ?>">
						&times;
					</button>
				<?php endif; ?>

				<div data-offcanvas-content>
					<?php if ( 'shortcode' === $content_type && ! empty( $shortcode ) ) : ?>
						<?php
						// Shortcode output is markup the shortcode owns; kses would strip it.
						echo do_shortcode( $shortcode );
						?>
					<?php else : ?>
						<?php echo wp_kses_post( $content ); ?>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}
}
