<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Counter Up widget — animated number counter with prefix/suffix, milestone triggers.
 */
class Counter_Up extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-counter-up'; }
	public function get_title(): string {
		return esc_html__( 'Counter Up', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string {
		return 'eicon-counter'; }
	public function get_categories(): array {
		return array( 'xtra-general' ); }
	public function get_keywords(): array {
		return array( 'counter', 'number', 'stat', 'animate', 'xtra' ); }
	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/counter-up/'; }
	public function get_script_depends(): array {
		return array( 'xtra-counter-up' ); }
	public function get_style_depends(): array {
		return array( 'xtra-counter-up', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool {
		return false; }
	protected function is_dynamic_content(): bool {
		return false; }

	protected function register_controls(): void {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'Counter', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'number',
			array(
				'label'   => esc_html__( 'Target Number', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 250,
				'min'     => 0,
				'step'    => 'any',
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_control(
			'decimals',
			array(
				'label'       => esc_html__( 'Decimal Places', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'default'     => '',
				'min'         => 0,
				'max'         => 6,
				'placeholder' => esc_html__( 'Auto (from the number)', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Leave empty to use the decimals typed in the target number (4.9 shows 4.9, 99.9 shows 99.9).', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'prefix',
			array(
				'label'       => esc_html__( 'Prefix', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => esc_html__( 'e.g. $', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'suffix',
			array(
				'label'       => esc_html__( 'Suffix', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '+',
				'placeholder' => esc_html__( 'e.g. %', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'separator',
			array(
				'label'       => esc_html__( 'Thousands Separator', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'default'     => 'none',
				'options'     => array(
					'none'  => esc_html__( 'None (15000)', 'talindo-addons-for-elementor' ),
					'comma' => esc_html__( 'Comma (15,000)', 'talindo-addons-for-elementor' ),
					'dot'   => esc_html__( 'Dot (15.000)', 'talindo-addons-for-elementor' ),
					'space' => esc_html__( 'Space (15 000)', 'talindo-addons-for-elementor' ),
				),
				'description' => esc_html__( 'Always the same on every visitor device; it does not depend on the browser language. With the dot separator the decimal mark becomes a comma.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'duration',
			array(
				'label'   => esc_html__( 'Animation Duration (ms)', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 2000,
				'min'     => 500,
				'max'     => 10000,
				'step'    => 100,
			)
		);

		$this->add_control(
			'title',
			array(
				'label'       => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => esc_html__( 'Happy Clients', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
				'separator'   => 'before',
			)
		);

		$this->add_control(
			'description',
			array(
				'label'   => esc_html__( 'Description', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '',
				'dynamic' => array( 'active' => true ),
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
			'text_align',
			array(
				'label'     => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array(
						'title' => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'   => 'center',
				'selectors' => array( '{{WRAPPER}} .xtra-counter-up' => 'text-align: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'number_color',
			array(
				'label'     => esc_html__( 'Number Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7C3AED',
				'selectors' => array( '{{WRAPPER}} .xtra-counter-up__number' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'number_typography',
				'selector' => '{{WRAPPER}} .xtra-counter-up__number',
			)
		);

		$this->add_control(
			'prefix_suffix_color',
			array(
				'label'     => esc_html__( 'Prefix / Suffix Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-counter-up__prefix' => 'color: {{VALUE}}',
					'{{WRAPPER}} .xtra-counter-up__suffix' => 'color: {{VALUE}}',
				),
			)
		);

		$this->add_control(
			'title_heading',
			array(
				'label'     => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'selector' => '{{WRAPPER}} .xtra-counter-up__title',
			)
		);

		$this->add_control(
			'title_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-counter-up__title' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'desc_heading',
			array(
				'label'     => esc_html__( 'Description', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'desc_typography',
				'selector' => '{{WRAPPER}} .xtra-counter-up__desc',
			)
		);

		$this->add_control(
			'desc_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-counter-up__desc' => 'color: {{VALUE}}' ),
			)
		);

		$this->end_controls_section();

		// Wrapper style.
		$this->start_controls_section(
			'section_style_wrap',
			array(
				'label' => esc_html__( 'Wrapper', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'wrap_bg',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-counter-up',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'wrap_border',
				'selector' => '{{WRAPPER}} .xtra-counter-up',
			)
		);

		$this->add_responsive_control(
			'wrap_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-counter-up' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'wrap_shadow',
				'selector' => '{{WRAPPER}} .xtra-counter-up',
			)
		);

		$this->add_responsive_control(
			'wrap_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-counter-up' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Normalises the separator setting (also accepts the legacy 'yes' switcher value).
	 *
	 * @param string $value Saved setting.
	 * @return string One of none|comma|dot|space.
	 */
	private static function resolve_separator( string $value ): string {
		if ( 'yes' === $value ) {
			return 'comma';
		}
		return in_array( $value, array( 'comma', 'dot', 'space' ), true ) ? $value : 'none';
	}

	/**
	 * Decimal places: explicit control value, otherwise inferred from the typed number (max 6).
	 *
	 * @param mixed  $explicit Control value ('' = auto).
	 * @param string $raw      Raw target number as typed.
	 */
	private static function resolve_decimals( $explicit, string $raw ): int {
		if ( '' !== (string) $explicit && is_numeric( $explicit ) ) {
			return max( 0, min( 6, (int) $explicit ) );
		}
		$pos = strpos( $raw, '.' );
		return false === $pos ? 0 : min( 6, strlen( rtrim( substr( $raw, $pos + 1 ), '0' ) ) );
	}

	/**
	 * Locale independent number formatting (mirrors formatNumber() in index.js).
	 *
	 * @param float  $value    Number.
	 * @param int    $decimals Decimal places.
	 * @param string $sep      none|comma|dot|space.
	 */
	private static function format_number( float $value, int $decimals, string $sep ): string {
		$marks = array(
			'comma' => array( ',', '.' ),
			'dot'   => array( '.', ',' ),
			'space' => array( "\u{00A0}", '.' ),
		);
		$m     = $marks[ $sep ] ?? array( '', '.' );
		return number_format( $value, $decimals, $m[1], $m[0] );
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$target   = is_numeric( $settings['number'] ?? '' ) ? (float) $settings['number'] : 0.0;
		$decimals = self::resolve_decimals( $settings['decimals'] ?? '', (string) ( $settings['number'] ?? '' ) );
		$sep      = self::resolve_separator( (string) ( $settings['separator'] ?? '' ) );

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'          => 'xtra-counter-up',
				'data-target'    => (string) $target,
				'data-decimals'  => (string) $decimals,
				'data-duration'  => (string) absint( $settings['duration'] ),
				'data-separator' => $sep,
			)
		);
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<div class="xtra-counter-up__number-wrap">
				<?php if ( ! empty( $settings['prefix'] ) ) : ?>
					<span class="xtra-counter-up__prefix"><?php echo esc_html( $settings['prefix'] ); ?></span>
				<?php endif; ?>
				<span class="xtra-counter-up__number"><?php echo esc_html( self::format_number( $target, $decimals, $sep ) ); ?></span>
				<?php if ( ! empty( $settings['suffix'] ) ) : ?>
					<span class="xtra-counter-up__suffix"><?php echo esc_html( $settings['suffix'] ); ?></span>
				<?php endif; ?>
			</div>
			<?php if ( ! empty( $settings['title'] ) ) : ?>
				<p class="xtra-counter-up__title"><?php echo esc_html( $settings['title'] ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $settings['description'] ) ) : ?>
				<p class="xtra-counter-up__desc"><?php echo esc_html( $settings['description'] ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}
}
