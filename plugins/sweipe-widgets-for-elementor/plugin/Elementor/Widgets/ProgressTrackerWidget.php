<?php
/**
 * Progress Tracker Widget
 *
 * Elementor widget for displaying step-by-step progress tracking.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;
use Elementor\Repeater;
use Elementor\Icons_Manager;
use Elementor\Group_Control_Typography;

/**
 * Class ProgressTrackerWidget
 *
 * Progress tracker widget for Elementor.
 */
class ProgressTrackerWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-progress-tracker';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Progress Tracker', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-progress-tracker';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'progress', 'tracker', 'steps', 'timeline', 'wizard' );
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_layout_controls();
		$this->register_style_controls();
	}

	/**
	 * Register content controls.
	 *
	 * @return void
	 */
	private function register_content_controls(): void {
		$this->start_controls_section(
			'section_steps',
			array(
				'label' => esc_html__( 'Steps', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'step_label',
			array(
				'label'   => esc_html__( 'Label', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Step', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'step_description',
			array(
				'label' => esc_html__( 'Description', 'sweipe-widgets-for-elementor' ),
				'type'  => Controls_Manager::TEXTAREA,
				'rows'  => 2,
			)
		);

		$repeater->add_control(
			'step_icon',
			array(
				'label'   => esc_html__( 'Icon', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::ICONS,
				'default' => array(
					'value'   => '',
					'library' => '',
				),
			)
		);

		$repeater->add_control(
			'step_status',
			array(
				'label'   => esc_html__( 'Status', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'upcoming',
				'options' => array(
					'completed' => esc_html__( 'Completed', 'sweipe-widgets-for-elementor' ),
					'current'   => esc_html__( 'Current', 'sweipe-widgets-for-elementor' ),
					'upcoming'  => esc_html__( 'Upcoming', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'steps_list',
			array(
				'label'       => esc_html__( 'Steps', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array(
						'step_label'  => esc_html__( 'Step 1', 'sweipe-widgets-for-elementor' ),
						'step_status' => 'completed',
					),
					array(
						'step_label'  => esc_html__( 'Step 2', 'sweipe-widgets-for-elementor' ),
						'step_status' => 'current',
					),
					array(
						'step_label'  => esc_html__( 'Step 3', 'sweipe-widgets-for-elementor' ),
						'step_status' => 'upcoming',
					),
				),
				'title_field' => '{{{ step_label }}}',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register layout controls.
	 *
	 * @return void
	 */
	private function register_layout_controls(): void {
		$this->start_controls_section(
			'section_layout',
			array(
				'label' => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'horizontal',
				'options' => array(
					'horizontal' => esc_html__( 'Horizontal', 'sweipe-widgets-for-elementor' ),
					'vertical'   => esc_html__( 'Vertical', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'show_connectors',
			array(
				'label'        => esc_html__( 'Show Connectors', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_numbers',
			array(
				'label'        => esc_html__( 'Show Numbers', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'indicator_alignment',
			array(
				'label'     => esc_html__( 'Indicator Alignment', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'start'  => array(
						'title' => esc_html__( 'Start', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-h-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-h-align-center',
					),
					'end'    => array(
						'title' => esc_html__( 'End', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-h-align-right',
					),
				),
				'default'   => 'center',
				'condition' => array(
					'layout' => 'horizontal',
				),
				'selectors' => array(
					'{{WRAPPER}} [data-step]' => '--sweipe-progress-indicator-align: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register style controls.
	 *
	 * @return void
	 */
	private function register_style_controls(): void {
		$this->register_indicator_style_controls();
		$this->register_connector_style_controls();
		$this->register_label_style_controls();
		$this->register_colors_style_controls();
	}

	/**
	 * Register indicator style controls.
	 *
	 * @return void
	 */
	private function register_indicator_style_controls(): void {
		$this->start_controls_section(
			'section_indicator_style',
			array(
				'label' => esc_html__( 'Indicator', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'indicator_size',
			array(
				'label'      => esc_html__( 'Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 24,
						'max' => 80,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 40,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="progress-tracker"]' => '--sweipe-progress-indicator-size: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'indicator_font_size',
			array(
				'label'      => esc_html__( 'Font Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 10,
						'max' => 40,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-step-indicator]' => 'font-size: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'indicator_border_width',
			array(
				'label'      => esc_html__( 'Border Width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 8,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 2,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="progress-tracker"]' => '--sweipe-progress-indicator-border-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'indicator_border_radius',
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
				'selectors'  => array(
					'{{WRAPPER}} [data-step-indicator]' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register connector style controls.
	 *
	 * @return void
	 */
	private function register_connector_style_controls(): void {
		$this->start_controls_section(
			'section_connector_style',
			array(
				'label'     => esc_html__( 'Connector', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_connectors' => 'yes',
				),
			)
		);

		$this->add_responsive_control(
			'connector_width',
			array(
				'label'      => esc_html__( 'Width/Height', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 1,
						'max' => 10,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 2,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="progress-tracker"]' => '--sweipe-progress-connector-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'connector_style',
			array(
				'label'     => esc_html__( 'Style', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'solid',
				'options'   => array(
					'solid'  => esc_html__( 'Solid', 'sweipe-widgets-for-elementor' ),
					'dashed' => esc_html__( 'Dashed', 'sweipe-widgets-for-elementor' ),
					'dotted' => esc_html__( 'Dotted', 'sweipe-widgets-for-elementor' ),
				),
				'selectors' => array(
					'{{WRAPPER}} [data-connector]' => 'border-style: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register label style controls.
	 *
	 * @return void
	 */
	private function register_label_style_controls(): void {
		$this->start_controls_section(
			'section_label_style',
			array(
				'label' => esc_html__( 'Labels', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'label_typography',
				'label'    => esc_html__( 'Label Typography', 'sweipe-widgets-for-elementor' ),
				'selector' => '{{WRAPPER}} [data-step-label]',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'description_typography',
				'label'    => esc_html__( 'Description Typography', 'sweipe-widgets-for-elementor' ),
				'selector' => '{{WRAPPER}} [data-step-description]',
			)
		);

		$this->add_responsive_control(
			'label_spacing',
			array(
				'label'      => esc_html__( 'Spacing', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 40,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 10,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="progress-tracker"]' => '--sweipe-progress-label-spacing: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register colors style controls.
	 *
	 * @return void
	 */
	private function register_colors_style_controls(): void {
		$this->start_controls_section(
			'section_colors_style',
			array(
				'label' => esc_html__( 'Colors', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		// Completed state colors.
		$this->add_heading( 'completed_heading', esc_html__( 'Completed', 'sweipe-widgets-for-elementor' ) );

		$this->add_control(
			'completed_indicator_bg',
			array(
				'label'     => esc_html__( 'Indicator Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#10B981',
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="progress-tracker"]' => '--sweipe-progress-completed-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'completed_indicator_color',
			array(
				'label'     => esc_html__( 'Indicator Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="progress-tracker"]' => '--sweipe-progress-completed-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'completed_indicator_border',
			array(
				'label'     => esc_html__( 'Indicator Border', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#10B981',
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="progress-tracker"]' => '--sweipe-progress-completed-border: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'completed_label_color',
			array(
				'label'     => esc_html__( 'Label Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} [data-step][data-status="completed"] [data-step-label]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'completed_connector_color',
			array(
				'label'     => esc_html__( 'Connector Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#10B981',
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="progress-tracker"]' => '--sweipe-progress-completed-connector: {{VALUE}};',
				),
			)
		);

		// Current state colors.
		$this->add_heading( 'current_heading', esc_html__( 'Current', 'sweipe-widgets-for-elementor' ) );

		$this->add_control(
			'current_indicator_bg',
			array(
				'label'     => esc_html__( 'Indicator Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#3B82F6',
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="progress-tracker"]' => '--sweipe-progress-current-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'current_indicator_color',
			array(
				'label'     => esc_html__( 'Indicator Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="progress-tracker"]' => '--sweipe-progress-current-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'current_indicator_border',
			array(
				'label'     => esc_html__( 'Indicator Border', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#3B82F6',
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="progress-tracker"]' => '--sweipe-progress-current-border: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'current_label_color',
			array(
				'label'     => esc_html__( 'Label Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} [data-step][data-status="current"] [data-step-label]' => 'color: {{VALUE}};',
				),
			)
		);

		// Upcoming state colors.
		$this->add_heading( 'upcoming_heading', esc_html__( 'Upcoming', 'sweipe-widgets-for-elementor' ) );

		$this->add_control(
			'upcoming_indicator_bg',
			array(
				'label'     => esc_html__( 'Indicator Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="progress-tracker"]' => '--sweipe-progress-upcoming-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'upcoming_indicator_color',
			array(
				'label'     => esc_html__( 'Indicator Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#9CA3AF',
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="progress-tracker"]' => '--sweipe-progress-upcoming-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'upcoming_indicator_border',
			array(
				'label'     => esc_html__( 'Indicator Border', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#D1D5DB',
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="progress-tracker"]' => '--sweipe-progress-upcoming-border: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'upcoming_label_color',
			array(
				'label'     => esc_html__( 'Label Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} [data-step][data-status="upcoming"] [data-step-label]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'upcoming_connector_color',
			array(
				'label'     => esc_html__( 'Connector Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#D1D5DB',
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="progress-tracker"]' => '--sweipe-progress-upcoming-connector: {{VALUE}};',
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

		$layout          = $settings['layout'];
		$show_connectors = 'yes' === $settings['show_connectors'];
		$show_numbers    = 'yes' === $settings['show_numbers'];
		$steps           = $settings['steps_list'];
		$total_steps     = count( $steps );

		if ( empty( $steps ) ) {
			return;
		}

		$wrapper_class = 'sweipe-progress-tracker';
		if ( $show_connectors ) {
			$wrapper_class .= ' has-connectors';
		}
		if ( $show_numbers ) {
			$wrapper_class .= ' has-numbers';
		}

		?>
		<div data-sweipe-widget="progress-tracker" data-layout="<?php echo esc_attr( $layout ); ?>" class="<?php echo esc_attr( $wrapper_class ); ?>">
			<?php
			$step_index = 0;
			foreach ( $steps as $index => $step ) :
				$step_index++;
				$status      = ! empty( $step['step_status'] ) ? $step['step_status'] : 'upcoming';
				$has_icon    = ! empty( $step['step_icon']['value'] );
				$is_last     = $step_index === $total_steps;
				$next_status = ! $is_last && isset( $steps[ $index + 1 ] ) ? $steps[ $index + 1 ]['step_status'] : '';

				// Determine connector status (completed if current step is completed).
				$connector_status = 'completed' === $status ? 'completed' : 'upcoming';
				?>
				<div data-step data-status="<?php echo esc_attr( $status ); ?>">
					<span data-step-indicator>
						<?php if ( $has_icon ) : ?>
							<?php Icons_Manager::render_icon( $step['step_icon'], array( 'aria-hidden' => 'true' ) ); ?>
						<?php elseif ( $show_numbers ) : ?>
							<?php
							if ( 'completed' === $status ) :
								// Show checkmark for completed steps.
								?>
								<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
							<?php else : ?>
								<?php echo esc_html( $step_index ); ?>
							<?php endif; ?>
						<?php endif; ?>
					</span>
					<div data-step-content>
						<?php if ( ! empty( $step['step_label'] ) ) : ?>
							<span data-step-label><?php echo esc_html( $step['step_label'] ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $step['step_description'] ) ) : ?>
							<span data-step-description><?php echo esc_html( $step['step_description'] ); ?></span>
						<?php endif; ?>
					</div>
				</div>
				<?php if ( $show_connectors && ! $is_last ) : ?>
					<div data-connector data-status="<?php echo esc_attr( $connector_status ); ?>"></div>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
		<?php
	}
}
