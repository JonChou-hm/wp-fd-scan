<?php
/**
 * Facebook Page Widget
 *
 * Elementor widget for Facebook Page plugin.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use MobiusStudio\SweipeWidgets\Elementor\Services\FacebookSDK;
use Elementor\Controls_Manager;

/**
 * Class FacebookPageWidget
 *
 * Facebook Page widget for Elementor.
 */
class FacebookPageWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-facebook-page';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Facebook Page', 'sweipe-widgets-for-elementor' );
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
		return array( 'sweipe', 'facebook', 'page', 'like', 'social', 'feed' );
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
				'label' => esc_html__( 'Facebook Page', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$default_page_url = FacebookSDK::get_default_page_url();

		$this->add_control(
			'url',
			array(
				'label'       => esc_html__( 'Facebook Page URL', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://www.facebook.com/YourPage', 'sweipe-widgets-for-elementor' ),
				'default'     => array(
					'url' => $default_page_url,
				),
				'description' => esc_html__( 'Enter the full URL of your Facebook Page.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'tabs',
			array(
				'label'       => esc_html__( 'Tabs', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'options'     => array(
					'timeline' => esc_html__( 'Timeline', 'sweipe-widgets-for-elementor' ),
					'events'   => esc_html__( 'Events', 'sweipe-widgets-for-elementor' ),
					'messages' => esc_html__( 'Messages', 'sweipe-widgets-for-elementor' ),
				),
				'default'     => array( 'timeline' ),
				'description' => esc_html__( 'Select which tabs to display on the page plugin.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'small_header',
			array(
				'label'        => esc_html__( 'Small Header', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'true',
				'default'      => '',
				'description'  => esc_html__( 'Use the smaller header.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'hide_cover',
			array(
				'label'        => esc_html__( 'Hide Cover Photo', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'true',
				'default'      => '',
			)
		);

		$this->add_control(
			'show_facepile',
			array(
				'label'        => esc_html__( 'Show Friend Faces', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'true',
				'default'      => 'true',
				'description'  => esc_html__( 'Show profile photos of friends who like this page.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'hide_cta',
			array(
				'label'        => esc_html__( 'Hide Call To Action', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'true',
				'default'      => '',
				'description'  => esc_html__( 'Hide the custom call to action button.', 'sweipe-widgets-for-elementor' ),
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
				'label'       => esc_html__( 'Width', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'range'       => array(
					'px' => array(
						'min' => 180,
						'max' => 500,
					),
				),
				'default'     => array(
					'unit' => 'px',
					'size' => 340,
				),
				'description' => esc_html__( 'Facebook Page plugin width (180-500px).', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_responsive_control(
			'height',
			array(
				'label'      => esc_html__( 'Height', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 70,
						'max' => 800,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 500,
				),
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
					'{{WRAPPER}} [data-sweipe-widget="facebook-page"]' => 'justify-content: {{VALUE}};',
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

		$url = $settings['url']['url'] ?? '';
		if ( empty( $url ) ) {
			$url = FacebookSDK::get_default_page_url();
		}

		if ( empty( $url ) ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<div class="elementor-alert elementor-alert-info">' . esc_html__( 'Please enter a Facebook Page URL.', 'sweipe-widgets-for-elementor' ) . '</div>';
			}
			return;
		}

		// Build tabs string.
		$tabs = $settings['tabs'] ?? array( 'timeline' );
		if ( is_array( $tabs ) ) {
			$tabs = implode( ',', $tabs );
		}

		// Get dimensions.
		$width  = $settings['width']['size'] ?? 340;
		$height = $settings['height']['size'] ?? 500;

		// Build boolean attributes.
		$small_header  = 'true' === $settings['small_header'] ? 'true' : 'false';
		$hide_cover    = 'true' === $settings['hide_cover'] ? 'true' : 'false';
		$show_facepile = 'true' === $settings['show_facepile'] ? 'true' : 'false';
		$hide_cta      = 'true' === $settings['hide_cta'] ? 'true' : 'false';
		$lazy          = 'true' === $settings['lazy'] ? 'true' : 'false';

		?>
		<div data-sweipe-widget="facebook-page">
			<div class="fb-page"
				data-href="<?php echo esc_url( $url ); ?>"
				data-tabs="<?php echo esc_attr( $tabs ); ?>"
				data-width="<?php echo esc_attr( $width ); ?>"
				data-height="<?php echo esc_attr( $height ); ?>"
				data-small-header="<?php echo esc_attr( $small_header ); ?>"
				data-adapt-container-width="true"
				data-hide-cover="<?php echo esc_attr( $hide_cover ); ?>"
				data-show-facepile="<?php echo esc_attr( $show_facepile ); ?>"
				data-hide-cta="<?php echo esc_attr( $hide_cta ); ?>"
				data-lazy="<?php echo esc_attr( $lazy ); ?>">
			</div>
		</div>
		<?php
	}
}
