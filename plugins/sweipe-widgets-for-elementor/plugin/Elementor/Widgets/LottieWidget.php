<?php
/**
 * Lottie Widget
 *
 * Elementor widget for playing Lottie JSON animations.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;

/**
 * Class LottieWidget
 *
 * Lottie animation widget for Elementor.
 */
class LottieWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-lottie';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Lottie', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-lottie';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'lottie', 'animation', 'json', 'motion' );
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
		$this->register_animation_controls();
		$this->register_style_controls();
		$this->register_caption_style_controls();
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
			'source',
			array(
				'label'   => esc_html__( 'Source', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'media_file'   => esc_html__( 'Media File', 'sweipe-widgets-for-elementor' ),
					'external_url' => esc_html__( 'External URL', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'media_file',
			)
		);

		$this->add_control(
			'source_json',
			array(
				'label'       => esc_html__( 'Upload JSON File', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::MEDIA,
				'media_types' => array( 'application/json' ),
				'condition'   => array(
					'source' => 'media_file',
				),
			)
		);

		$this->add_control(
			'source_external_url',
			array(
				'label'       => esc_html__( 'Animation JSON URL', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://example.com/animation.json', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'source' => 'external_url',
				),
			)
		);

		$this->add_control(
			'link',
			array(
				'label'       => esc_html__( 'Link', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://your-link.com', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'caption_source',
			array(
				'label'   => esc_html__( 'Caption', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'none'   => esc_html__( 'None', 'sweipe-widgets-for-elementor' ),
					'custom' => esc_html__( 'Custom', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'none',
			)
		);

		$this->add_control(
			'caption',
			array(
				'label'       => esc_html__( 'Custom Caption', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => esc_html__( 'Enter caption', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'caption_source' => 'custom',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register animation controls.
	 *
	 * @return void
	 */
	private function register_animation_controls(): void {
		$this->start_controls_section(
			'section_animation',
			array(
				'label' => esc_html__( 'Animation', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'trigger',
			array(
				'label'   => esc_html__( 'Trigger', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'none'     => esc_html__( 'Autoplay', 'sweipe-widgets-for-elementor' ),
					'viewport' => esc_html__( 'Viewport', 'sweipe-widgets-for-elementor' ),
					'click'    => esc_html__( 'On Click', 'sweipe-widgets-for-elementor' ),
					'hover'    => esc_html__( 'On Hover', 'sweipe-widgets-for-elementor' ),
					'scroll'   => esc_html__( 'Scroll', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'none',
			)
		);

		$this->add_control(
			'viewport_offset',
			array(
				'label'     => esc_html__( 'Viewport Offset (%)', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array(
					'%' => array(
						'min' => 0,
						'max' => 100,
					),
				),
				'default'   => array(
					'unit' => '%',
					'size' => 0,
				),
				'condition' => array(
					'trigger' => 'viewport',
				),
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
			)
		);

		$this->add_control(
			'play_speed',
			array(
				'label'   => esc_html__( 'Play Speed', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SLIDER,
				'range'   => array(
					'px' => array(
						'min'  => 0.1,
						'max'  => 5,
						'step' => 0.1,
					),
				),
				'default' => array(
					'unit' => 'px',
					'size' => 1,
				),
			)
		);

		$this->add_control(
			'reverse',
			array(
				'label'        => esc_html__( 'Reverse', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		// No Renderer control: the bundled player is lottie-web's light build, which has the
		// SVG renderer only (and no expression eval). A saved `canvas` from before is ignored.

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
				'label' => esc_html__( 'Animation', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'width',
			array(
				'label'      => esc_html__( 'Width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range'      => array(
					'px' => array(
						'min' => 50,
						'max' => 1000,
					),
					'%'  => array(
						'min' => 10,
						'max' => 100,
					),
					'vw' => array(
						'min' => 10,
						'max' => 100,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="lottie"]' => 'width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'max_width',
			array(
				'label'      => esc_html__( 'Max Width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range'      => array(
					'px' => array(
						'min' => 50,
						'max' => 1000,
					),
					'%'  => array(
						'min' => 10,
						'max' => 100,
					),
					'vw' => array(
						'min' => 10,
						'max' => 100,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="lottie"]' => 'max-width: {{SIZE}}{{UNIT}};',
				),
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
					'{{WRAPPER}}' => 'text-align: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'opacity',
			array(
				'label'     => esc_html__( 'Opacity', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min'  => 0,
						'max'  => 1,
						'step' => 0.1,
					),
				),
				'default'   => array(
					'unit' => 'px',
					'size' => 1,
				),
				'selectors' => array(
					'{{WRAPPER}} [data-lottie-container]' => 'opacity: {{SIZE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register caption style controls.
	 *
	 * @return void
	 */
	private function register_caption_style_controls(): void {
		$this->start_controls_section(
			'section_caption_style',
			array(
				'label'     => esc_html__( 'Caption', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'caption_source' => 'custom',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'caption_typography',
				'selector' => '{{WRAPPER}} [data-lottie-caption]',
			)
		);

		$this->add_control(
			'caption_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#666666',
				'selectors' => array(
					'{{WRAPPER}} [data-lottie-caption]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'caption_spacing',
			array(
				'label'      => esc_html__( 'Spacing', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 50,
					),
					'em' => array(
						'min' => 0,
						'max' => 3,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 10,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-lottie-caption]' => 'margin-top: {{SIZE}}{{UNIT}};',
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

		// Get animation source URL.
		$source     = $settings['source'] ?? 'media_file';
		$source_url = '';

		if ( 'media_file' === $source ) {
			$source_json = $settings['source_json'] ?? array();
			$source_url  = $source_json['url'] ?? '';
		} else {
			$external_url = $settings['source_external_url'] ?? array();
			$source_url   = $external_url['url'] ?? '';
		}

		if ( empty( $source_url ) ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<div class="elementor-alert elementor-alert-info">';
				echo esc_html__( 'Please select a Lottie JSON file or enter a URL.', 'sweipe-widgets-for-elementor' );
				echo '</div>';
			}
			return;
		}

		// Animation settings.
		$trigger  = $settings['trigger'] ?? 'none';
		$loop     = 'yes' === ( $settings['loop'] ?? 'yes' );
		$speed    = $settings['play_speed']['size'] ?? 1;
		$reverse  = 'yes' === ( $settings['reverse'] ?? '' );
		$offset   = $settings['viewport_offset']['size'] ?? 0;
		$autoplay = 'none' === $trigger;

		// Link settings.
		$link = $settings['link'] ?? array();

		// Caption settings.
		$caption_source = $settings['caption_source'] ?? 'none';
		$caption        = $settings['caption'] ?? '';

		// Build config JSON.
		$config = array(
			'src'      => $source_url,
			'loop'     => $loop,
			'autoplay' => $autoplay,
			'renderer' => 'svg',
			'speed'    => (float) $speed,
			'reverse'  => $reverse,
		);

		?>
		<div data-sweipe-widget="lottie"
			data-lottie-config="<?php echo esc_attr( wp_json_encode( $config ) ); ?>"
			data-lottie-trigger="<?php echo esc_attr( $trigger ); ?>"
			data-lottie-offset="<?php echo esc_attr( $offset ); ?>">

			<?php if ( ! empty( $link['url'] ) ) : ?>
				<a href="<?php echo esc_url( $link['url'] ); ?>"
					<?php if ( ! empty( $link['is_external'] ) ) : ?>
						target="_blank"
					<?php endif; ?>
					<?php if ( ! empty( $link['nofollow'] ) ) : ?>
						rel="nofollow"
					<?php endif; ?>
				>
			<?php endif; ?>

			<div data-lottie-container></div>

			<?php if ( ! empty( $link['url'] ) ) : ?>
				</a>
			<?php endif; ?>

			<?php if ( 'custom' === $caption_source && ! empty( $caption ) ) : ?>
				<figcaption data-lottie-caption>
					<?php echo esc_html( $caption ); ?>
				</figcaption>
			<?php endif; ?>
		</div>
		<?php
	}
}
