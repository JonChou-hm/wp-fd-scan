<?php
/**
 * Facebook Button Widget
 *
 * Elementor widget for Facebook Like/Share button.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use MobiusStudio\SweipeWidgets\Elementor\Services\FacebookSDK;
use Elementor\Controls_Manager;

/**
 * Class FacebookButtonWidget
 *
 * Facebook Like/Share button widget for Elementor.
 */
class FacebookButtonWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-facebook-button';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Facebook Button', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-facebook-like-box';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'facebook', 'like', 'share', 'social', 'button' );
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
				'label' => esc_html__( 'Facebook Button', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'button_type',
			array(
				'label'   => esc_html__( 'Button Type', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'like'      => esc_html__( 'Like', 'sweipe-widgets-for-elementor' ),
					'recommend' => esc_html__( 'Recommend', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'like',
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
			'layout',
			array(
				'label'   => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'standard'     => esc_html__( 'Standard', 'sweipe-widgets-for-elementor' ),
					'box_count'    => esc_html__( 'Box Count', 'sweipe-widgets-for-elementor' ),
					'button_count' => esc_html__( 'Button Count', 'sweipe-widgets-for-elementor' ),
					'button'       => esc_html__( 'Button Only', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'standard',
			)
		);

		$this->add_control(
			'size',
			array(
				'label'   => esc_html__( 'Size', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'small' => esc_html__( 'Small', 'sweipe-widgets-for-elementor' ),
					'large' => esc_html__( 'Large', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'small',
			)
		);

		$this->add_control(
			'show_share',
			array(
				'label'        => esc_html__( 'Include Share Button', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'true',
				'default'      => '',
			)
		);

		$this->add_control(
			'show_faces',
			array(
				'label'        => esc_html__( 'Show Friends\' Faces', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'true',
				'default'      => '',
				'description'  => esc_html__( 'Show profile photos of friends who like this.', 'sweipe-widgets-for-elementor' ),
				'condition'    => array(
					'layout' => 'standard',
				),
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
			'alignment',
			array(
				'label'                => esc_html__( 'Alignment', 'sweipe-widgets-for-elementor' ),
				'type'                 => Controls_Manager::CHOOSE,
				'options'              => array(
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
				'default'              => 'left',
				'selectors'            => array(
					'{{WRAPPER}} [data-sweipe-widget="facebook-button"]' => 'justify-content: {{VALUE}};',
				),
				'selectors_dictionary' => array(
					'left'   => 'flex-start',
					'center' => 'center',
					'right'  => 'flex-end',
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
		$button_type = $settings['button_type'] ?? 'like';
		$layout      = $settings['layout'] ?? 'standard';
		$size        = $settings['size'] ?? 'small';
		$show_share  = 'true' === $settings['show_share'] ? 'true' : 'false';
		$show_faces  = 'true' === $settings['show_faces'] ? 'true' : 'false';

		?>
		<div data-sweipe-widget="facebook-button">
			<div class="fb-like"
				data-href="<?php echo esc_url( $url ); ?>"
				data-layout="<?php echo esc_attr( $layout ); ?>"
				data-action="<?php echo esc_attr( $button_type ); ?>"
				data-size="<?php echo esc_attr( $size ); ?>"
				data-share="<?php echo esc_attr( $show_share ); ?>"
				data-show-faces="<?php echo esc_attr( $show_faces ); ?>">
			</div>
		</div>
		<?php
	}
}
