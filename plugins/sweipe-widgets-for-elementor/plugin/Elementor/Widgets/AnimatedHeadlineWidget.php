<?php
/**
 * Animated Headline Widget
 *
 * Elementor widget for animated text headlines.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use MobiusStudio\SweipeWidgets\Elementor\Services\HtmlTag;
use Elementor\Controls_Manager;
use Elementor\Repeater;

/**
 * Class AnimatedHeadlineWidget
 *
 * Animated headline widget for Elementor.
 */
class AnimatedHeadlineWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-animated-headline';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Animated Headline', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-animated-headline';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'animated', 'headline', 'text', 'typing', 'rotating' );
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
		$this->register_style_controls();
		$this->register_animated_text_style_controls();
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
				'label' => esc_html__( 'Headline', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'headline_style',
			array(
				'label'   => esc_html__( 'Style', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'rotating'  => esc_html__( 'Rotating', 'sweipe-widgets-for-elementor' ),
					'typing'    => esc_html__( 'Typing', 'sweipe-widgets-for-elementor' ),
					'highlight' => esc_html__( 'Highlighted', 'sweipe-widgets-for-elementor' ),
					'clip'      => esc_html__( 'Clip', 'sweipe-widgets-for-elementor' ),
					'zoom'      => esc_html__( 'Zoom', 'sweipe-widgets-for-elementor' ),
					'slide'     => esc_html__( 'Slide', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'rotating',
			)
		);

		$this->add_control(
			'rotating_effect',
			array(
				'label'     => esc_html__( 'Animation Effect', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'options'   => array(
					'fade'      => esc_html__( 'Fade', 'sweipe-widgets-for-elementor' ),
					'flip'      => esc_html__( 'Flip', 'sweipe-widgets-for-elementor' ),
					'slide-up'  => esc_html__( 'Slide Up', 'sweipe-widgets-for-elementor' ),
					'slide-down' => esc_html__( 'Slide Down', 'sweipe-widgets-for-elementor' ),
					'bounce'    => esc_html__( 'Bounce', 'sweipe-widgets-for-elementor' ),
				),
				'default'   => 'fade',
				'condition' => array(
					'headline_style' => 'rotating',
				),
			)
		);

		$this->add_control(
			'before_text',
			array(
				'label'       => esc_html__( 'Before Text', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'We create', 'sweipe-widgets-for-elementor' ),
				'placeholder' => esc_html__( 'Enter text before animated', 'sweipe-widgets-for-elementor' ),
				'label_block' => true,
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'text',
			array(
				'label'   => esc_html__( 'Text', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'amazing', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'target',
			array(
				'label'       => esc_html__( 'Section (scroll trigger)', 'sweipe-widgets-for-elementor' ),
				'description' => esc_html__( 'A CSS selector, e.g. #brunch — this word shows while that section is under the headline. Used when Trigger is "Scroll".', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
			)
		);

		$this->add_control(
			'rotating_text',
			array(
				'label'       => esc_html__( 'Rotating Text', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array( 'text' => esc_html__( 'amazing', 'sweipe-widgets-for-elementor' ) ),
					array( 'text' => esc_html__( 'beautiful', 'sweipe-widgets-for-elementor' ) ),
					array( 'text' => esc_html__( 'creative', 'sweipe-widgets-for-elementor' ) ),
				),
				'title_field' => '{{{ text }}}',
			)
		);

		$this->add_control(
			'after_text',
			array(
				'label'       => esc_html__( 'After Text', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'websites', 'sweipe-widgets-for-elementor' ),
				'placeholder' => esc_html__( 'Enter text after animated', 'sweipe-widgets-for-elementor' ),
				'label_block' => true,
			)
		);

		$this->add_control(
			'tag',
			array(
				'label'   => esc_html__( 'HTML Tag', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'h1'   => 'H1',
					'h2'   => 'H2',
					'h3'   => 'H3',
					'h4'   => 'H4',
					'h5'   => 'H5',
					'h6'   => 'H6',
					'div'  => 'div',
					'span' => 'span',
					'p'    => 'p',
				),
				'default' => 'h2',
			)
		);

		$this->add_responsive_control(
			'alignment',
			array(
				'label'     => esc_html__( 'Alignment', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array(
						'title' => esc_html__( 'Left', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => esc_html__( 'Right', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'   => 'center',
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="animated-headline"]' => 'text-align: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'trigger',
			array(
				'label'       => esc_html__( 'Trigger', 'sweipe-widgets-for-elementor' ),
				'description' => esc_html__( 'Timer rotates the words; Scroll swaps to the word whose section is under the headline (#372: a sticky H1 that names the band you are in).', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'timer',
				'options'     => array(
					'timer'  => esc_html__( 'Timer', 'sweipe-widgets-for-elementor' ),
					'scroll' => esc_html__( 'Scroll', 'sweipe-widgets-for-elementor' ),
				),
				'separator'   => 'before',
			)
		);

		$this->add_control(
			'loop',
			array(
				'label'        => esc_html__( 'Loop', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'animation_duration',
			array(
				'label'   => esc_html__( 'Animation Duration (ms)', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 2500,
				'min'     => 500,
				'max'     => 10000,
				'step'    => 100,
			)
		);

		$this->add_control(
			'typing_speed',
			array(
				'label'     => esc_html__( 'Typing Speed (ms)', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 100,
				'min'       => 20,
				'max'       => 500,
				'step'      => 10,
				'condition' => array(
					'headline_style' => 'typing',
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
		$this->start_controls_section(
			'section_style',
			array(
				'label' => esc_html__( 'Headline', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_color_control(
			'headline_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-headline]'
		);

		$this->add_typography_section(
			'headline',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-headline]'
		);

		$this->end_controls_section();
	}

	/**
	 * Register animated text style controls.
	 *
	 * @return void
	 */
	private function register_animated_text_style_controls(): void {
		$this->start_controls_section(
			'section_animated_style',
			array(
				'label' => esc_html__( 'Animated Text', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_color_control(
			'animated_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-headline-animated]'
		);

		$this->add_control(
			'highlight_color',
			array(
				'label'     => esc_html__( 'Highlight Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#fef08a',
				'selectors' => array(
					'{{WRAPPER}} [data-headline-style="highlight"] [data-headline-animated]::after' => 'background-color: {{VALUE}};',
				),
				'condition' => array(
					'headline_style' => 'highlight',
				),
			)
		);

		$this->add_control(
			'cursor_color',
			array(
				'label'     => esc_html__( 'Cursor Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#333',
				'selectors' => array(
					'{{WRAPPER}} [data-headline-cursor]' => 'background-color: {{VALUE}};',
				),
				'condition' => array(
					'headline_style' => 'typing',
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

		$headline_style   = $settings['headline_style'] ?? 'rotating';
		$rotating_effect  = $settings['rotating_effect'] ?? 'fade';
		$tag              = HtmlTag::validate( $settings['tag'] ?? 'h2', 'h2' );
		$loop             = 'yes' === $settings['loop'];
		$duration         = absint( $settings['animation_duration'] ?? 2500 );
		$typing_speed     = absint( $settings['typing_speed'] ?? 100 );

		$rotating_texts = array();
		$targets        = array();
		if ( ! empty( $settings['rotating_text'] ) ) {
			foreach ( $settings['rotating_text'] as $item ) {
				if ( ! empty( $item['text'] ) ) {
					$rotating_texts[] = $item['text'];
					$targets[]        = (string) ( $item['target'] ?? '' );
				}
			}
		}

		if ( empty( $rotating_texts ) ) {
			$rotating_texts = array( 'amazing', 'beautiful', 'creative' );
		}

		$data_attrs = array(
			'data-headline-style="' . esc_attr( $headline_style ) . '"',
			'data-rotating-effect="' . esc_attr( $rotating_effect ) . '"',
			'data-words="' . esc_attr( wp_json_encode( $rotating_texts ) ) . '"',
			'data-loop="' . ( $loop ? 'true' : 'false' ) . '"',
			'data-duration="' . esc_attr( $duration ) . '"',
			'data-trigger="' . esc_attr( (string) ( $settings['trigger'] ?? 'timer' ) ) . '"',
			'data-targets="' . esc_attr( wp_json_encode( $targets ) ) . '"',
		);

		if ( 'typing' === $headline_style ) {
			$data_attrs[] = 'data-typing-speed="' . esc_attr( $typing_speed ) . '"';
		}

		echo wp_kses_post( '<div data-sweipe-widget="animated-headline" ' . implode( ' ', $data_attrs ) . '>' );
		?>
			<<?php echo esc_attr( $tag ); ?> data-headline>
				<?php if ( ! empty( $settings['before_text'] ) ) : ?>
					<span data-headline-before><?php echo esc_html( $settings['before_text'] ); ?></span>
				<?php endif; ?>

				<span data-headline-animated>
					<?php foreach ( $rotating_texts as $index => $text ) : ?>
						<span data-headline-word <?php echo 0 === $index ? 'data-active' : ''; ?>><?php echo esc_html( $text ); ?></span>
					<?php endforeach; ?>
				</span>

				<?php if ( 'typing' === $headline_style ) : ?>
					<span data-headline-cursor></span>
				<?php endif; ?>

				<?php if ( ! empty( $settings['after_text'] ) ) : ?>
					<span data-headline-after><?php echo esc_html( $settings['after_text'] ); ?></span>
				<?php endif; ?>
			</<?php echo esc_attr( $tag ); ?>>
		</div>
		<?php
	}
}
