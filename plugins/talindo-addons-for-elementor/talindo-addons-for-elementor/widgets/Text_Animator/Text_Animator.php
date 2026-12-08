<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Text Animator widget — typewriter, word-swap, morphing and split-reveal effects.
 */
class Text_Animator extends \Elementor\Widget_Base {

	public function get_name(): string { return 'xtra-text-animator'; }
	public function get_title(): string { return esc_html__( 'Text Animator', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string { return 'eicon-animation-text'; }
	public function get_categories(): array { return array( 'xtra-creative' ); }
	public function get_keywords(): array { return array( 'text', 'animate', 'typewriter', 'morphing', 'word swap', 'xtra' ); }
	public function get_custom_help_url(): string { return 'https://xtra-addons.com/docs/text-animator/'; }
	public function get_script_depends(): array { return array( 'xtra-text-animator' ); }
	public function get_style_depends(): array { return array( 'xtra-text-animator', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool { return false; }
	protected function is_dynamic_content(): bool { return false; }

	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	private function register_content_controls(): void {

		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'Text Animator', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'before_text',
			array(
				'label'       => esc_html__( 'Before Text', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => esc_html__( 'We build', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater = new \Elementor\Repeater();

		$repeater->add_control(
			'text',
			array(
				'label'       => esc_html__( 'Animated Word', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => esc_html__( 'Websites', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'color',
			array(
				'label' => esc_html__( 'Word Color', 'talindo-addons-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::COLOR,
			)
		);

		$this->add_control(
			'animated_words',
			array(
				'label'       => esc_html__( 'Animated Words', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array( 'text' => esc_html__( 'Websites', 'talindo-addons-for-elementor' ) ),
					array( 'text' => esc_html__( 'Apps', 'talindo-addons-for-elementor' ) ),
					array( 'text' => esc_html__( 'Experiences', 'talindo-addons-for-elementor' ) ),
				),
				'title_field' => '{{ text }}',
			)
		);

		$this->add_control(
			'after_text',
			array(
				'label'       => esc_html__( 'After Text', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'effect',
			array(
				'label'   => esc_html__( 'Animation Effect', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'typewriter',
				'options' => array(
					'typewriter'   => esc_html__( 'Typewriter', 'talindo-addons-for-elementor' ),
					'word-swap'    => esc_html__( 'Word Swap (Fade)', 'talindo-addons-for-elementor' ),
					'slide-up'     => esc_html__( 'Slide Up', 'talindo-addons-for-elementor' ),
					'slide-down'   => esc_html__( 'Slide Down', 'talindo-addons-for-elementor' ),
					'morphing'     => esc_html__( 'Morphing / Blur', 'talindo-addons-for-elementor' ),
					'split-reveal' => esc_html__( 'Split Reveal (Letter)', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'show_cursor',
			array(
				'label'        => esc_html__( 'Show Cursor', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'effect' => 'typewriter' ),
			)
		);

		$this->add_control(
			'cursor_char',
			array(
				'label'     => esc_html__( 'Cursor Character', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => '|',
				'condition' => array( 'effect' => 'typewriter', 'show_cursor' => 'yes' ),
			)
		);

		$this->add_control(
			'type_speed',
			array(
				'label'   => esc_html__( 'Type Speed (ms)', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 80,
				'min'     => 10,
				'max'     => 500,
				'step'    => 10,
				'condition' => array( 'effect' => 'typewriter' ),
			)
		);

		$this->add_control(
			'delete_speed',
			array(
				'label'   => esc_html__( 'Delete Speed (ms)', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 40,
				'min'     => 10,
				'max'     => 500,
				'step'    => 10,
				'condition' => array( 'effect' => 'typewriter' ),
			)
		);

		$this->add_control(
			'pause_duration',
			array(
				'label'   => esc_html__( 'Pause Between Words (ms)', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 1500,
				'min'     => 200,
				'max'     => 10000,
				'step'    => 100,
			)
		);

		$this->add_control(
			'swap_duration',
			array(
				'label'   => esc_html__( 'Swap Duration (ms)', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 500,
				'min'     => 100,
				'max'     => 2000,
				'condition' => array( 'effect!' => 'typewriter' ),
			)
		);

		$this->add_control(
			'html_tag',
			array(
				'label'   => esc_html__( 'HTML Tag', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'h2',
				'options' => array(
					'h1'   => 'H1',
					'h2'   => 'H2',
					'h3'   => 'H3',
					'h4'   => 'H4',
					'h5'   => 'H5',
					'h6'   => 'H6',
					'p'    => 'p',
					'div'  => 'div',
					'span' => 'span',
				),
			)
		);

		$this->end_controls_section();
	}

	private function register_style_controls(): void {

		// ── Layout ─────────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_layout',
			array(
				'label' => esc_html__( 'Layout', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'text_align',
			array(
				'label'     => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array( 'title' => esc_html__( 'Left', 'talindo-addons-for-elementor' ),   'icon' => 'eicon-text-align-left' ),
					'center' => array( 'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ), 'icon' => 'eicon-text-align-center' ),
					'right'  => array( 'title' => esc_html__( 'Right', 'talindo-addons-for-elementor' ),  'icon' => 'eicon-text-align-right' ),
				),
				'selectors' => array( '{{WRAPPER}} .xtra-text-animator' => 'text-align: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();

		// ── Static Text ────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_static',
			array(
				'label' => esc_html__( 'Static Text', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'static_typography',
				'label'    => esc_html__( 'Typography', 'talindo-addons-for-elementor' ),
				'selector' => '{{WRAPPER}} .xtra-text-animator__static',
			)
		);

		$this->add_control(
			'static_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-text-animator__static' => 'color: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();

		// ── Animated Word ──────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_animated',
			array(
				'label' => esc_html__( 'Animated Word', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'animated_typography',
				'label'    => esc_html__( 'Typography', 'talindo-addons-for-elementor' ),
				'selector' => '{{WRAPPER}} .xtra-text-animator__word',
			)
		);

		$this->add_control(
			'animated_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-text-animator__word' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'animated_word_bg',
				'label'    => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-text-animator__word',
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
			)
		);

		$this->add_responsive_control(
			'animated_word_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-text-animator__word' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'animated_word_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-text-animator__word' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'cursor_color',
			array(
				'label'     => esc_html__( 'Cursor Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-text-animator__cursor' => 'color: {{VALUE}};' ),
				'condition' => array( 'effect' => 'typewriter', 'show_cursor' => 'yes' ),
				'separator' => 'before',
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$words     = array();
		$word_data = array();
		foreach ( $settings['animated_words'] as $item ) {
			$words[]     = (string) $item['text'];
			$word_data[] = array(
				'text'  => (string) $item['text'],
				'color' => \Xtra\Addons\Css::color( $item['color'] ?? '' ),
			);
		}

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'           => 'xtra-text-animator',
				'data-effect'     => esc_attr( $settings['effect'] ),
				'data-words'      => wp_json_encode( $word_data ),
				'data-type-speed' => absint( $settings['type_speed'] ?? 80 ),
				'data-del-speed'  => absint( $settings['delete_speed'] ?? 40 ),
				'data-pause'      => absint( $settings['pause_duration'] ?? 1500 ),
				'data-duration'   => absint( $settings['swap_duration'] ?? 500 ),
				'data-cursor'     => ! empty( $settings['cursor_char'] ) ? esc_attr( $settings['cursor_char'] ) : '|',
				'data-show-cursor'=> ( 'yes' === $settings['show_cursor'] ) ? '1' : '0',
			)
		);

		$tag = in_array( $settings['html_tag'], array( 'h1','h2','h3','h4','h5','h6','p','div','span' ), true ) ? $settings['html_tag'] : 'h2';
		?>
		<<?php echo esc_attr( $tag ); ?> <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<?php if ( ! empty( $settings['before_text'] ) ) : ?>
				<?php // No whitespace between the inline spans below, so the gap before the animated word is exactly one non-breaking space. ?>
				<span class="xtra-text-animator__static xtra-text-animator__static--before"><?php echo esc_html( rtrim( $settings['before_text'] ) ); ?><?php if ( ! empty( $words ) ) : ?>&nbsp;<?php endif; ?></span><?php endif; ?><span class="xtra-text-animator__animated-wrap"><span class="xtra-text-animator__word"><?php echo esc_html( $words[0] ?? '' ); ?></span>
				<?php if ( 'typewriter' === $settings['effect'] && 'yes' === $settings['show_cursor'] ) : ?>
					<span class="xtra-text-animator__cursor" aria-hidden="true"><?php echo esc_html( $settings['cursor_char'] ?? '|' ); ?></span>
				<?php endif; ?>
			</span>
			<?php if ( ! empty( $settings['after_text'] ) ) : ?>
				<span class="xtra-text-animator__static xtra-text-animator__static--after">&nbsp;<?php echo esc_html( $settings['after_text'] ); ?></span>
			<?php endif; ?>
		</<?php echo esc_attr( $tag ); ?>>
		<?php
	}
}
