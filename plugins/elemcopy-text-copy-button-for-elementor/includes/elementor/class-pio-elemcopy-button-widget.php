<?php
/**
 * A custom Elementor widget that extends the default Button widget.
 *
 * @link       https://pluginable.dev/
 * @since      1.0.0
 *
 * @package    Pio_Elemcopy
 * @subpackage Pio_Elemcopy/includes/elementor
 */

/**
 *
 * A custom Elementor widget that extends the default Button widget.
 *
 * @since      1.0.0
 * @package    Pio_Elemcopy
 * @subpackage Pio_Elemcopy/includes/elementor
 * @author     Pluginable <hello@pluginable.dev>
 */
class Pio_ElemCopy_Button_Widget extends \Elementor\Widget_Button {

	/**
	 * Get widget unique name.
	 *
	 * @return string Widget name.
	 */
	public function get_name() {
		return 'pio-elemcopy-widget';
	}

	/**
	 * Get widget title.
	 *
	 * @return string Translatable widget title.
	 */
	public function get_title() {
		return __( 'ElemCopy - Copy to Clipboard', 'elemcopy-text-copy-button-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string Elementor icon class.
	 */
	public function get_icon() {
		return 'eicon-button';
	}

	/**
	 * Register custom widget controls.
	 *
	 * Adds new settings for "Text to Copy" and "Button Text After Copied".
	 *
	 * @return void
	 */
	protected function _register_controls() {

		$options = array(); // Reserved for potential use.

		$this->start_controls_section(
			'section_ycpc_settings',
			array(
				'label' => esc_html__( 'ElemCopy Settings', 'elemcopy-text-copy-button-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		// Choose control for Text or Image.
		$this->add_control(
			'copy_type',
			array(
				'label'   => esc_html__( 'Copy Type', 'elemcopy-text-copy-button-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::CHOOSE,
				'options' => array(
					'text'  => array(
						'title' => esc_html__( 'Text', 'elemcopy-text-copy-button-for-elementor' ),
						'icon'  => 'eicon-t-letter-bold',
					),
					'image' => array(
						'title' => esc_html__( 'Image (Pro Version)', 'elemcopy-text-copy-button-for-elementor' ),
						'icon'  => 'eicon-image-bold',
					),
					'code'  => array(
						'title' => esc_html__( 'Code (Pro Version)', 'elemcopy-text-copy-button-for-elementor' ),
						'icon'  => 'eicon-code-bold',
					),
				),
				'default' => 'text',
				'toggle'  => true,
			)
		);

		$this->add_control(
			'text_to_copy',
			array(
				'label'       => esc_html__( 'Text to Copy', 'elemcopy-text-copy-button-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'placeholder' => esc_html__( 'Example: your@email.com', 'elemcopy-text-copy-button-for-elementor' ),
				'condition'   => array(
					'copy_type' => 'text',
				),
			),
		);

		$this->add_control(
			'pro_feature_notice',
			array(
				'type'        => \Elementor\Controls_Manager::NOTICE,
				'notice_type' => 'warning',
				'dismissible' => false,
				'heading'     => esc_html__( 'Pro Feature', 'elemcopy-text-copy-button-for-elementor' ),
				'content'     => wp_kses_post(
					__( 'This feature is available in the Pro version.<br><a class="elementor-button elementor-size-sm" href="https://www.pluginable.dev/plugin/elemcopy-pro/?buypro=true" target="_blank">Upgrade to Pro</a>', 'elemcopy-text-copy-button-for-elementor' )
				),
				'condition'   => array(
					'copy_type' => array( 'image', 'code' ),
				),
			)
		);

		$this->add_control(
			'button_text_after_copied',
			array(
				'label'       => esc_html__( 'Button text after copy', 'elemcopy-text-copy-button-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'placeholder' => esc_html__( 'Copied!', 'elemcopy-text-copy-button-for-elementor' ),
			)
		);

		$this->add_control(
			'hr',
			array(
				'type' => \Elementor\Controls_Manager::DIVIDER,
			)
		);

		$this->add_control(
			'enable_toast',
			array(
				'label'        => esc_html__( 'Enable Toast', 'elemcopy-text-copy-button-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'elemcopy-text-copy-button-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'elemcopy-text-copy-button-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'no',
			)
		);

		$this->add_control(
			'toast_pro_feature_notice',
			array(
				'type'        => \Elementor\Controls_Manager::NOTICE,
				'notice_type' => 'warning',
				'dismissible' => false,
				'heading'     => esc_html__( 'Pro Feature', 'elemcopy-text-copy-button-for-elementor' ),
				'content'     => wp_kses_post(
					__( 'This feature is available in the Pro version.<br><a class="elementor-button elementor-size-sm" href="https://www.pluginable.dev/plugin/elemcopy-pro/?buypro=true" target="_blank">Upgrade to Pro</a>', 'elemcopy-text-copy-button-for-elementor' )
				),
				'condition'   => array(
					'enable_toast' => array( 'yes' ),
				),
			)
		);
		$this->end_controls_section();

		// Call parent to register base controls.
		parent::_register_controls();
	}

	/**
	 * Render the widget output on the frontend.
	 *
	 * Adds custom attributes required for JS clipboard functionality,
	 * and falls back to parent render logic for button HTML.
	 *
	 * @return void
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();

		$this->add_render_attribute( 'button', 'pioec-id', uniqid( 'pioec_' ) );
		$this->add_render_attribute( 'button', 'class', 'pio-elementor-copy-btn' );

		if ( ! empty( $settings['text_to_copy'] ) ) {
			$this->add_render_attribute( 'button', 'pioec-copy-text', $settings['text_to_copy'] );
		}

		if ( ! empty( $settings['button_text_after_copied'] ) ) {
			$this->add_render_attribute( 'button', 'pioec-button-text', $settings['button_text_after_copied'] );
		}

		parent::render();
	}
}
