<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Countdown Timer widget — evergreen + fixed-date modes, redirect-on-zero, flip-clock style.
 */
class Countdown extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-countdown'; }
	public function get_title(): string {
		return esc_html__( 'Countdown', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string {
		return 'eicon-countdown'; }
	public function get_categories(): array {
		return array( 'xtra-marketing' ); }
	public function get_keywords(): array {
		return array( 'countdown', 'timer', 'deadline', 'xtra' ); }
	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/countdown/'; }
	public function get_script_depends(): array {
		return array( 'xtra-countdown' ); }
	public function get_style_depends(): array {
		return array( 'xtra-countdown', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool {
		return false; }
	protected function is_dynamic_content(): bool {
		return false; }

	protected function register_controls(): void {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'Countdown', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'countdown_type',
			array(
				'label'   => esc_html__( 'Type', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'fixed',
				'options' => array(
					'fixed'     => esc_html__( 'Fixed Date', 'talindo-addons-for-elementor' ),
					'evergreen' => esc_html__( 'Evergreen (minutes from first visit)', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'end_date',
			array(
				'label'     => esc_html__( 'End Date & Time', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::DATE_TIME,
				'default'   => gmdate( 'Y-m-d H:i', strtotime( '+7 days' ) ),
				'condition' => array( 'countdown_type' => 'fixed' ),
			)
		);

		$this->add_control(
			'evergreen_minutes',
			array(
				'label'     => esc_html__( 'Minutes from First Visit', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'default'   => 60,
				'min'       => 1,
				'condition' => array( 'countdown_type' => 'evergreen' ),
			)
		);

		$this->add_control(
			'display_style',
			array(
				'label'   => esc_html__( 'Display Style', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'boxes',
				'options' => array(
					'boxes'   => esc_html__( 'Boxes', 'talindo-addons-for-elementor' ),
					'flip'    => esc_html__( 'Flip Clock', 'talindo-addons-for-elementor' ),
					'minimal' => esc_html__( 'Minimal', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'show_days',
			array(
				'label'        => esc_html__( 'Show Days', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_hours',
			array(
				'label'        => esc_html__( 'Show Hours', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_minutes',
			array(
				'label'        => esc_html__( 'Show Minutes', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_seconds',
			array(
				'label'        => esc_html__( 'Show Seconds', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'redirect_url',
			array(
				'label'       => esc_html__( 'Redirect URL on Zero', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'placeholder' => esc_html__( 'Optional', 'talindo-addons-for-elementor' ),
				'separator'   => 'before',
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

		$this->add_responsive_control(
			'alignment',
			array(
				'label'     => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start' => array(
						'title' => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center'     => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'flex-end'   => array(
						'title' => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'   => 'center',
				'selectors' => array( '{{WRAPPER}} .xtra-countdown__units' => 'justify-content: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'number_heading',
			array(
				'label' => esc_html__( 'Number', 'talindo-addons-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::HEADING,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'number_typography',
				'selector' => '{{WRAPPER}} .xtra-countdown__number',
			)
		);

		$this->add_control(
			'number_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7C3AED',
				'selectors' => array( '{{WRAPPER}} .xtra-countdown__number' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'label_heading',
			array(
				'label'     => esc_html__( 'Label', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'label_typography',
				'selector' => '{{WRAPPER}} .xtra-countdown__label',
			)
		);

		$this->add_control(
			'label_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-countdown__label' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'separator_color',
			array(
				'label'     => esc_html__( 'Separator Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-countdown__sep' => 'color: {{VALUE}}' ),
				'separator' => 'before',
			)
		);

		$this->end_controls_section();

		// Box style.
		$this->start_controls_section(
			'section_style_box',
			array(
				'label' => esc_html__( 'Unit Box', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'box_bg',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-countdown__unit',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'box_border',
				'selector' => '{{WRAPPER}} .xtra-countdown__unit',
			)
		);

		$this->add_responsive_control(
			'box_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-countdown__unit' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'box_shadow',
				'selector' => '{{WRAPPER}} .xtra-countdown__unit',
			)
		);

		$this->add_responsive_control(
			'box_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-countdown__unit' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->add_responsive_control(
			'box_gap',
			array(
				'label'      => esc_html__( 'Gap Between Units', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 4, 'max' => 60 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-countdown__units' => 'gap: {{SIZE}}{{UNIT}}' ),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$type     = $settings['countdown_type'];
		$style    = sanitize_html_class( $settings['display_style'] );

		$redirect = ! empty( $settings['redirect_url']['url'] ) ? esc_url( $settings['redirect_url']['url'] ) : '';

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'              => array( 'xtra-countdown', 'xtra-countdown--' . $style ),
				'data-type'          => esc_attr( $type ),
				'data-end-date'      => esc_attr( 'fixed' === $type ? $settings['end_date'] : '' ),
				'data-evergreen-min' => esc_attr( 'evergreen' === $type ? absint( $settings['evergreen_minutes'] ) : 0 ),
				'data-redirect'      => esc_attr( $redirect ),
			)
		);

		$units = array(
			'days'    => array(
				'show'  => 'yes' === $settings['show_days'],
				'label' => esc_html__( 'Days', 'talindo-addons-for-elementor' ),
			),
			'hours'   => array(
				'show'  => 'yes' === $settings['show_hours'],
				'label' => esc_html__( 'Hours', 'talindo-addons-for-elementor' ),
			),
			'minutes' => array(
				'show'  => 'yes' === $settings['show_minutes'],
				'label' => esc_html__( 'Minutes', 'talindo-addons-for-elementor' ),
			),
			'seconds' => array(
				'show'  => 'yes' === $settings['show_seconds'],
				'label' => esc_html__( 'Seconds', 'talindo-addons-for-elementor' ),
			),
		);
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<div class="xtra-countdown__units">
				<?php
				foreach ( $units as $key => $unit ) :
					if ( ! $unit['show'] ) {
						continue; }
					?>
					<div class="xtra-countdown__unit" data-unit="<?php echo esc_attr( $key ); ?>">
						<span class="xtra-countdown__number" aria-live="polite">00</span>
						<span class="xtra-countdown__label"><?php echo esc_html( $unit['label'] ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}
}
