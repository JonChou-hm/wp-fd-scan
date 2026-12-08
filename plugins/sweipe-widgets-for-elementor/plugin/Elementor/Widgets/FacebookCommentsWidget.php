<?php
/**
 * Facebook Comments Widget
 *
 * Elementor widget for Facebook Comments embed.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use MobiusStudio\SweipeWidgets\Elementor\Services\FacebookSDK;
use Elementor\Controls_Manager;

/**
 * Class FacebookCommentsWidget
 *
 * Facebook Comments widget for Elementor.
 */
class FacebookCommentsWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-facebook-comments';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Facebook Comments', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-comments';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'facebook', 'comments', 'social', 'discussion' );
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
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
				'label' => esc_html__( 'Facebook Comments', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'url_type',
			array(
				'label'   => esc_html__( 'URL', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'current' => esc_html__( 'Current Page', 'sweipe-widgets-for-elementor' ),
					'custom'  => esc_html__( 'Custom URL', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'current',
			)
		);

		$this->add_control(
			'url',
			array(
				'label'       => esc_html__( 'URL', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://example.com', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'url_type' => 'custom',
				),
			)
		);

		$this->add_control(
			'num_posts',
			array(
				'label'   => esc_html__( 'Number of Comments', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 1,
				'max'     => 50,
				'default' => 5,
			)
		);

		$this->add_control(
			'order_by',
			array(
				'label'   => esc_html__( 'Order By', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'social'       => esc_html__( 'Social (Top comments first)', 'sweipe-widgets-for-elementor' ),
					'reverse_time' => esc_html__( 'Newest First', 'sweipe-widgets-for-elementor' ),
					'time'         => esc_html__( 'Oldest First', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'social',
			)
		);

		$this->add_control(
			'colorscheme',
			array(
				'label'   => esc_html__( 'Color Scheme', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'light' => esc_html__( 'Light', 'sweipe-widgets-for-elementor' ),
					'dark'  => esc_html__( 'Dark', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'light',
			)
		);

		$this->add_control(
			'lazy',
			array(
				'label'        => esc_html__( 'Lazy Load', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'true',
				'default'      => 'true',
				'description'  => esc_html__( 'Lazy load comments for better page performance.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'sdk_notice',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => sprintf(
					/* translators: %s: Link to customizer settings */
					esc_html__( 'Facebook App ID is required for this widget to work. %s', 'sweipe-widgets-for-elementor' ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=sweipe-plugin#/customization/social_integrations' ) ) . '" target="_blank">' . esc_html__( 'Configure in Settings', 'sweipe-widgets-for-elementor' ) . '</a>'
				),
				'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
				'separator'       => 'before',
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
				'label' => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'width',
			array(
				'label'      => esc_html__( 'Width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array(
						'min' => 200,
						'max' => 1200,
					),
					'%'  => array(
						'min' => 50,
						'max' => 100,
					),
				),
				'default'    => array(
					'unit' => '%',
					'size' => 100,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="facebook-comments"]' => 'max-width: {{SIZE}}{{UNIT}};',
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

		// Enqueue Facebook SDK.
		FacebookSDK::enqueue_sdk();

		// Determine URL.
		$url = 'current' === $settings['url_type'] ? get_permalink() : ( $settings['url']['url'] ?? '' );
		if ( empty( $url ) ) {
			$url = get_permalink();
		}

		// Build attributes.
		$num_posts   = absint( $settings['num_posts'] ?? 5 );
		$order_by    = $settings['order_by'] ?? 'social';
		$colorscheme = $settings['colorscheme'] ?? 'light';
		$lazy        = 'true' === $settings['lazy'] ? 'true' : 'false';

		?>
		<div data-sweipe-widget="facebook-comments">
			<div class="fb-comments"
				data-href="<?php echo esc_url( $url ); ?>"
				data-width="100%"
				data-numposts="<?php echo esc_attr( $num_posts ); ?>"
				data-order-by="<?php echo esc_attr( $order_by ); ?>"
				data-colorscheme="<?php echo esc_attr( $colorscheme ); ?>"
				data-lazy="<?php echo esc_attr( $lazy ); ?>">
			</div>
		</div>
		<?php
	}
}
