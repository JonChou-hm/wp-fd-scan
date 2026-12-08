<?php
/**
 * Facebook Embed Widget
 *
 * Elementor widget for Facebook Post/Video embed.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use MobiusStudio\SweipeWidgets\Elementor\Services\FacebookSDK;
use Elementor\Controls_Manager;

/**
 * Class FacebookEmbedWidget
 *
 * Facebook Embed widget for Elementor.
 */
class FacebookEmbedWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-facebook-embed';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Facebook Embed', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-facebook';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'facebook', 'embed', 'post', 'video', 'social' );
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
				'label' => esc_html__( 'Facebook Embed', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'embed_type',
			array(
				'label'   => esc_html__( 'Type', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'post'  => esc_html__( 'Post', 'sweipe-widgets-for-elementor' ),
					'video' => esc_html__( 'Video', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'post',
			)
		);

		$this->add_control(
			'url',
			array(
				'label'       => esc_html__( 'Facebook URL', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://www.facebook.com/...', 'sweipe-widgets-for-elementor' ),
				'description' => esc_html__( 'Enter the full URL of the Facebook post or video.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'include_text',
			array(
				'label'        => esc_html__( 'Show Full Post Text', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'true',
				'default'      => 'true',
				'description'  => esc_html__( 'Display the full text of the post.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'video_autoplay',
			array(
				'label'        => esc_html__( 'Autoplay', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'true',
				'default'      => '',
				'condition'    => array(
					'embed_type' => 'video',
				),
			)
		);

		$this->add_control(
			'video_allowfullscreen',
			array(
				'label'        => esc_html__( 'Allow Fullscreen', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'true',
				'default'      => 'true',
				'condition'    => array(
					'embed_type' => 'video',
				),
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
					'unit' => 'px',
					'size' => 500,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="facebook-embed"]' => 'max-width: {{SIZE}}{{UNIT}};',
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
				'default'   => 'left',
				'selectors' => array(
					'{{WRAPPER}}' => 'text-align: {{VALUE}};',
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
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<div class="elementor-alert elementor-alert-info">' . esc_html__( 'Please enter a Facebook URL.', 'sweipe-widgets-for-elementor' ) . '</div>';
			}
			return;
		}

		$embed_type      = $settings['embed_type'] ?? 'post';
		$include_text    = 'true' === $settings['include_text'] ? 'true' : 'false';
		$autoplay        = 'true' === $settings['video_autoplay'] ? 'true' : 'false';
		$allowfullscreen = 'true' === $settings['video_allowfullscreen'] ? 'true' : 'false';
		$lazy            = 'true' === $settings['lazy'] ? 'true' : 'false';

		?>
		<div data-sweipe-widget="facebook-embed" data-embed-type="<?php echo esc_attr( $embed_type ); ?>">
			<?php if ( 'video' === $embed_type ) : ?>
				<div class="fb-video"
					data-href="<?php echo esc_url( $url ); ?>"
					data-width="auto"
					data-show-text="<?php echo esc_attr( $include_text ); ?>"
					data-autoplay="<?php echo esc_attr( $autoplay ); ?>"
					data-allowfullscreen="<?php echo esc_attr( $allowfullscreen ); ?>"
					data-lazy="<?php echo esc_attr( $lazy ); ?>">
				</div>
			<?php else : ?>
				<div class="fb-post"
					data-href="<?php echo esc_url( $url ); ?>"
					data-width="auto"
					data-show-text="<?php echo esc_attr( $include_text ); ?>"
					data-lazy="<?php echo esc_attr( $lazy ); ?>">
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
