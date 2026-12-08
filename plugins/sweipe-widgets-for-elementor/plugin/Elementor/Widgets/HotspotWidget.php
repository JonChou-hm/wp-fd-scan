<?php
/**
 * Hotspot Widget
 *
 * Elementor widget for image hotspots with tooltips.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;
use Elementor\Repeater;

/**
 * Class HotspotWidget
 *
 * Hotspot widget for Elementor.
 */
class HotspotWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-hotspot';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Hotspot', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-hotspot';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'hotspot', 'image', 'marker', 'tooltip', 'pin', 'point' );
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
		$this->register_image_controls();
		$this->register_hotspots_controls();
		$this->register_settings_controls();
		$this->register_image_style_controls();
		$this->register_hotspot_style_controls();
		$this->register_tooltip_style_controls();
	}

	/**
	 * Register image controls.
	 *
	 * @return void
	 */
	private function register_image_controls(): void {
		$this->start_controls_section(
			'section_image',
			array(
				'label' => esc_html__( 'Image', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'image',
			array(
				'label'   => esc_html__( 'Image', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::MEDIA,
				'default' => array(
					'url' => \Elementor\Utils::get_placeholder_image_src(),
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register hotspots controls.
	 *
	 * @return void
	 */
	private function register_hotspots_controls(): void {
		$this->start_controls_section(
			'section_hotspots',
			array(
				'label' => esc_html__( 'Hotspots', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'hotspot_label',
			array(
				'label'   => esc_html__( 'Label', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Hotspot', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_responsive_control(
			'hotspot_x',
			array(
				'label'      => esc_html__( 'Horizontal Position (%)', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( '%' ),
				'range'      => array(
					'%' => array(
						'min'  => 0,
						'max'  => 100,
						'step' => 0.1,
					),
				),
				'default'    => array(
					'unit' => '%',
					'size' => 50,
				),
			)
		);

		$repeater->add_responsive_control(
			'hotspot_y',
			array(
				'label'      => esc_html__( 'Vertical Position (%)', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( '%' ),
				'range'      => array(
					'%' => array(
						'min'  => 0,
						'max'  => 100,
						'step' => 0.1,
					),
				),
				'default'    => array(
					'unit' => '%',
					'size' => 50,
				),
			)
		);

		$repeater->add_control(
			'hotspot_icon',
			array(
				'label'   => esc_html__( 'Icon', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'plus'     => esc_html__( 'Plus', 'sweipe-widgets-for-elementor' ),
					'dot'      => esc_html__( 'Dot', 'sweipe-widgets-for-elementor' ),
					'info'     => esc_html__( 'Info', 'sweipe-widgets-for-elementor' ),
					'question' => esc_html__( 'Question', 'sweipe-widgets-for-elementor' ),
					'number'   => esc_html__( 'Number', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'plus',
			)
		);

		$repeater->add_control(
			'tooltip_heading',
			array(
				'label'     => esc_html__( 'Tooltip Content', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$repeater->add_control(
			'tooltip_title',
			array(
				'label'   => esc_html__( 'Title', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Tooltip Title', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'tooltip_content',
			array(
				'label'   => esc_html__( 'Content', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXTAREA,
				'default' => esc_html__( 'Tooltip description text goes here.', 'sweipe-widgets-for-elementor' ),
				'rows'    => 3,
			)
		);

		$repeater->add_control(
			'tooltip_image',
			array(
				'label' => esc_html__( 'Image', 'sweipe-widgets-for-elementor' ),
				'type'  => Controls_Manager::MEDIA,
			)
		);

		$repeater->add_control(
			'link',
			array(
				'label'       => esc_html__( 'Link', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://your-link.com', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'hotspots',
			array(
				'label'       => esc_html__( 'Hotspots', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array(
						'hotspot_label'   => esc_html__( 'Feature 1', 'sweipe-widgets-for-elementor' ),
						'hotspot_x'       => array(
							'size' => 30,
							'unit' => '%',
						),
						'hotspot_y'       => array(
							'size' => 40,
							'unit' => '%',
						),
						'tooltip_title'   => esc_html__( 'Feature One', 'sweipe-widgets-for-elementor' ),
						'tooltip_content' => esc_html__( 'Description for the first feature.', 'sweipe-widgets-for-elementor' ),
					),
					array(
						'hotspot_label'   => esc_html__( 'Feature 2', 'sweipe-widgets-for-elementor' ),
						'hotspot_x'       => array(
							'size' => 70,
							'unit' => '%',
						),
						'hotspot_y'       => array(
							'size' => 60,
							'unit' => '%',
						),
						'tooltip_title'   => esc_html__( 'Feature Two', 'sweipe-widgets-for-elementor' ),
						'tooltip_content' => esc_html__( 'Description for the second feature.', 'sweipe-widgets-for-elementor' ),
					),
				),
				'title_field' => '{{{ hotspot_label }}}',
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
			'trigger',
			array(
				'label'   => esc_html__( 'Tooltip Trigger', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'hover' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
					'click' => esc_html__( 'Click', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'hover',
			)
		);

		$this->add_control(
			'tooltip_position',
			array(
				'label'   => esc_html__( 'Tooltip Position', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'auto'   => esc_html__( 'Auto', 'sweipe-widgets-for-elementor' ),
					'top'    => esc_html__( 'Top', 'sweipe-widgets-for-elementor' ),
					'bottom' => esc_html__( 'Bottom', 'sweipe-widgets-for-elementor' ),
					'left'   => esc_html__( 'Left', 'sweipe-widgets-for-elementor' ),
					'right'  => esc_html__( 'Right', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'auto',
			)
		);

		$this->add_control(
			'show_animation',
			array(
				'label'        => esc_html__( 'Pulse Animation', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'sequenced_animation',
			array(
				'label'        => esc_html__( 'Sequenced Animation', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Animate hotspots one after another.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register image style controls.
	 *
	 * @return void
	 */
	private function register_image_style_controls(): void {
		$this->start_controls_section(
			'section_image_style',
			array(
				'label' => esc_html__( 'Image', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'image_width',
			array(
				'label'      => esc_html__( 'Width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range'      => array(
					'px' => array(
						'min' => 100,
						'max' => 1920,
					),
					'%'  => array(
						'min' => 10,
						'max' => 100,
					),
				),
				'default'    => array(
					'unit' => '%',
					'size' => 100,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-hotspot-image]' => 'width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_border_radius_control(
			'image_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-hotspot-image]'
		);

		$this->add_box_shadow_control( 'image_shadow', '[data-hotspot-image]' );

		$this->end_controls_section();
	}

	/**
	 * Register hotspot style controls.
	 *
	 * @return void
	 */
	private function register_hotspot_style_controls(): void {
		$this->start_controls_section(
			'section_hotspot_style',
			array(
				'label' => esc_html__( 'Hotspot', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'hotspot_size',
			array(
				'label'      => esc_html__( 'Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 20,
						'max' => 80,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 36,
				),
				'selectors'  => array(
					// #193: set the PROPERTY, not the box. Writing width/height here put an
					// unbreakpointed desktop rule on the marker that beat the stylesheet's
					// <=767 cap, which is half of why the control looked like it did nothing.
					// `-c` (control) is read FIRST by the stylesheet: the widget prints
					// `--sweipe-hotspot-size` inline as a no-CSS fallback, and an inline
					// custom property would otherwise beat this rule at every breakpoint.
					'{{WRAPPER}} [data-sweipe-widget="hotspot"]' => '--sweipe-hotspot-size-c: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->start_controls_tabs( 'hotspot_tabs' );

		$this->start_controls_tab(
			'hotspot_normal_tab',
			array(
				'label' => esc_html__( 'Normal', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'hotspot_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-hotspot-marker]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'hotspot_background',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-hotspot-marker]' => 'background-color: {{VALUE}};',
					'{{WRAPPER}} [data-hotspot-marker]::before' => 'border-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'hotspot_hover_tab',
			array(
				'label' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'hotspot_hover_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-hotspot-marker]:hover' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'hotspot_hover_background',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#1d4ed8',
				'selectors' => array(
					'{{WRAPPER}} [data-hotspot-marker]:hover' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_control(
			'hotspot_border_radius',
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
					'unit' => '%',
					'size' => 50,
				),
				'separator'  => 'before',
				'selectors'  => array(
					'{{WRAPPER}} [data-hotspot-marker]' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register tooltip style controls.
	 *
	 * @return void
	 */
	private function register_tooltip_style_controls(): void {
		$this->start_controls_section(
			'section_tooltip_style',
			array(
				'label' => esc_html__( 'Tooltip', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'tooltip_width',
			array(
				'label'      => esc_html__( 'Width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 150,
						'max' => 500,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 280,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-hotspot-tooltip]' => 'width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'tooltip_background',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-hotspot-tooltip]' => 'background-color: {{VALUE}};',
					'{{WRAPPER}} [data-hotspot-tooltip]::before' => 'border-bottom-color: {{VALUE}};',
				),
			)
		);

		$this->add_padding_control(
			'tooltip_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-hotspot-tooltip]'
		);

		$this->add_border_radius_control(
			'tooltip_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-hotspot-tooltip]'
		);

		$this->add_box_shadow_control( 'tooltip_shadow', '[data-hotspot-tooltip]' );

		$this->add_heading( 'tooltip_title_heading', esc_html__( 'Title', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'tooltip_title_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-tooltip-title]',
			'color',
			'#111111'
		);

		$this->add_typography_section(
			'tooltip_title',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-tooltip-title]'
		);

		$this->add_heading( 'tooltip_content_heading', esc_html__( 'Content', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'tooltip_content_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-tooltip-content]',
			'color',
			'#666666'
		);

		$this->add_typography_section(
			'tooltip_content',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-tooltip-content]'
		);

		$this->end_controls_section();
	}

	/**
	 * Get hotspot icon SVG.
	 *
	 * @param string $icon   Icon type.
	 * @param int    $number Number for numbered icon.
	 * @return string
	 */
	private function get_hotspot_icon( string $icon, int $number = 1, int $size = 36 ): string {
		// Round-12 (#193): an inline <svg> with only a viewBox has NO intrinsic size — the
		// replaced-element default is 300x150 only for a *sized* container; inside a
		// `display:flex` button with `padding:0` it collapses to width:0 the moment the
		// widget stylesheet is missing or out-ordered, which is exactly what shipped (every
		// chip rendered as a blank pill). Explicit width/height attributes are the intrinsic
		// size and cannot be lost; the CSS below still overrides them when it loads.
		$icon_size = max( 8, (int) round( $size * 0.5 ) );
		$attrs     = sprintf(
			'viewBox="0 0 24 24" width="%1$d" height="%1$d" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"',
			$icon_size
		);

		switch ( $icon ) {
			case 'dot':
				return '<span data-hotspot-icon="dot"></span>';

			case 'info':
				return '<svg ' . $attrs . '><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg>';

			case 'question':
				return '<svg ' . $attrs . '><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3M12 17h.01"/></svg>';

			case 'number':
				return '<span data-hotspot-number>' . esc_html( $number ) . '</span>';

			case 'plus':
			default:
				return '<svg ' . $attrs . '><path d="M12 5v14M5 12h14"/></svg>';
		}
	}

	/**
	 * Render widget output.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$image             = $settings['image'] ?? array();
		$hotspots          = $settings['hotspots'] ?? array();
		$trigger           = $settings['trigger'] ?? 'hover';
		$tooltip_position  = $settings['tooltip_position'] ?? 'auto';
		$show_animation    = 'yes' === $settings['show_animation'];
		$sequenced         = 'yes' === $settings['sequenced_animation'];

		if ( empty( $image['url'] ) || empty( $hotspots ) ) {
			return;
		}

		$widget_config = array(
			'trigger'         => $trigger,
			'tooltipPosition' => $tooltip_position,
		);

		// Round-12 (#193): `hotspot_size` never reached the marker. The control's only
		// selector wrote width/height on `[data-hotspot-marker]`, which a `<button>`'s own
		// UA metrics and the theme's button rules beat — the chips measured 64x36 whatever
		// the control said. The size is now ONE custom property on the widget root that the
		// stylesheet, the marker box and the icon all read, so the control, the responsive
		// breakpoints and the inline fallback can never disagree.
		$size = (int) ( $settings['hotspot_size']['size'] ?? 36 );
		$size = $size > 0 ? $size : 36;

		?>
		<div data-sweipe-widget="hotspot"
			style="--sweipe-hotspot-size: <?php echo esc_attr( (string) $size ); ?>px;"
			data-hotspot-config="<?php echo esc_attr( wp_json_encode( $widget_config ) ); ?>"
			<?php if ( $show_animation ) : ?>
				data-animate="pulse"
			<?php endif; ?>
			<?php if ( $sequenced ) : ?>
				data-sequenced="true"
			<?php endif; ?>
		>
			<div data-hotspot-image>
				<img src="<?php echo esc_url( $image['url'] ); ?>"
					alt="<?php echo esc_attr( $settings['image']['alt'] ?? '' ); ?>" />

				<?php foreach ( $hotspots as $index => $hotspot ) : ?>
					<?php
					$x_position = $hotspot['hotspot_x']['size'] ?? 50;
					$y_position = $hotspot['hotspot_y']['size'] ?? 50;
					$icon_type  = $hotspot['hotspot_icon'] ?? 'plus';
					$link       = $hotspot['link'] ?? array();
					$has_link   = ! empty( $link['url'] );
					?>
					<div data-hotspot
						data-index="<?php echo esc_attr( $index ); ?>"
						style="left: <?php echo esc_attr( $x_position ); ?>%; top: <?php echo esc_attr( $y_position ); ?>%;"
						<?php if ( $sequenced ) : ?>
							style="--hotspot-delay: <?php echo esc_attr( $index * 0.2 ); ?>s;"
						<?php endif; ?>
					>
						<button data-hotspot-marker
							aria-label="<?php echo esc_attr( $hotspot['hotspot_label'] ?? '' ); ?>"
							aria-expanded="false">
							<?php echo wp_kses( $this->get_hotspot_icon( $icon_type, $index + 1, $size ), self::html_allowed() ); ?>
						</button>

						<div data-hotspot-tooltip role="tooltip">
							<?php if ( ! empty( $hotspot['tooltip_image']['url'] ) ) : ?>
								<div data-tooltip-image>
									<img src="<?php echo esc_url( $hotspot['tooltip_image']['url'] ); ?>"
										alt="<?php echo esc_attr( $hotspot['tooltip_title'] ?? '' ); ?>" />
								</div>
							<?php endif; ?>

							<div data-tooltip-body>
								<?php if ( ! empty( $hotspot['tooltip_title'] ) ) : ?>
									<h4 data-tooltip-title><?php echo esc_html( $hotspot['tooltip_title'] ); ?></h4>
								<?php endif; ?>

								<?php if ( ! empty( $hotspot['tooltip_content'] ) ) : ?>
									<p data-tooltip-content><?php echo esc_html( $hotspot['tooltip_content'] ); ?></p>
								<?php endif; ?>

								<?php if ( $has_link ) : ?>
									<a href="<?php echo esc_url( $link['url'] ); ?>"
										data-tooltip-link
										<?php if ( ! empty( $link['is_external'] ) ) : ?>
											target="_blank"
										<?php endif; ?>
										<?php if ( ! empty( $link['nofollow'] ) ) : ?>
											rel="nofollow"
										<?php endif; ?>
									>
										<?php esc_html_e( 'Learn More', 'sweipe-widgets-for-elementor' ); ?>
										<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2">
											<path d="M5 12h14M12 5l7 7-7 7"/>
										</svg>
									</a>
								<?php endif; ?>
							</div>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}
}
