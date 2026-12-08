<?php
/**
 * The Elementor widget. This file is only included once Elementor's classes exist.
 *
 * @package Photoproof
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;

/**
 * Drag-and-drop photoproof.io gallery.
 */
class Photoproof_Elementor_Widget extends Widget_Base {

	/**
	 * Widget slug.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'photoproof_gallery';
	}

	/**
	 * Widget title.
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'photoproof.io gallery', 'proovora-client-galleries' );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-gallery-grid';
	}

	/**
	 * Widget categories.
	 *
	 * @return string[]
	 */
	public function get_categories() {
		return array( 'general' );
	}

	/**
	 * Search keywords.
	 *
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'photoproof', 'gallery', 'client', 'proofing', 'photos' );
	}

	/**
	 * The gallery choices. The API is only called in the editor or the admin, never for a visitor.
	 *
	 * @return array<string,string>
	 */
	private function gallery_options() {
		$options = array( '' => esc_html__( 'Choose a gallery…', 'proovora-client-galleries' ) );
		$editing = is_admin() || ( class_exists( '\Elementor\Plugin' ) && \Elementor\Plugin::$instance->editor && \Elementor\Plugin::$instance->editor->is_edit_mode() );
		if ( ! $editing || ! current_user_can( 'edit_posts' ) || ! Photoproof_API::has_token() ) {
			return $options;
		}
		$list = Photoproof_API::galleries();
		if ( is_wp_error( $list ) ) {
			return $options;
		}
		foreach ( $list as $g ) {
			$options[ $g['slug'] ] = $g['title'];
		}
		return $options;
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'section_gallery',
			array( 'label' => esc_html__( 'Gallery', 'proovora-client-galleries' ) )
		);

		$this->add_control(
			'gallery_pick',
			array(
				'label'   => esc_html__( 'Your galleries', 'proovora-client-galleries' ),
				'type'    => Controls_Manager::SELECT,
				'options' => $this->gallery_options(),
				'default' => '',
			)
		);

		$this->add_control(
			'gallery_manual',
			array(
				'label'       => esc_html__( 'Or paste a gallery link or code', 'proovora-client-galleries' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => 'https://photoproof.io/g/…',
				'dynamic'     => array( 'active' => false ),
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => esc_html__( 'Layout', 'proovora-client-galleries' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'button' => esc_html__( 'Button', 'proovora-client-galleries' ),
					'grid'   => esc_html__( 'Embedded gallery', 'proovora-client-galleries' ),
					'link'   => esc_html__( 'Text link', 'proovora-client-galleries' ),
				),
				'default' => 'button',
			)
		);

		$this->add_control(
			'label',
			array(
				'label'       => esc_html__( 'Button text', 'proovora-client-galleries' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => esc_html__( 'View your gallery', 'proovora-client-galleries' ),
				'condition'   => array( 'layout!' => 'grid' ),
			)
		);

		$this->add_control(
			'height',
			array(
				'label'     => esc_html__( 'Height (px)', 'proovora-client-galleries' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 300,
				'max'       => 2000,
				'default'   => 720,
				'condition' => array( 'layout' => 'grid' ),
			)
		);

		$this->add_responsive_control(
			'align',
			array(
				'label'     => esc_html__( 'Alignment', 'proovora-client-galleries' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array(
						'title' => esc_html__( 'Left', 'proovora-client-galleries' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'proovora-client-galleries' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => esc_html__( 'Right', 'proovora-client-galleries' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'   => 'left',
				'selectors' => array(
					'{{WRAPPER}} .photoproof-button-wrap, {{WRAPPER}} .photoproof-link-wrap' => 'text-align: {{VALUE}};',
				),
				'condition' => array( 'layout!' => 'grid' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Front-end and preview output. Escaped inside Photoproof_Render.
	 *
	 * @return void
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$gallery  = ! empty( $settings['gallery_manual'] ) ? $settings['gallery_manual'] : ( isset( $settings['gallery_pick'] ) ? $settings['gallery_pick'] : '' );
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped in Photoproof_Render::gallery().
		echo Photoproof_Render::gallery(
			array(
				'gallery' => $gallery,
				'layout'  => isset( $settings['layout'] ) ? $settings['layout'] : 'button',
				'label'   => isset( $settings['label'] ) ? $settings['label'] : '',
				'height'  => isset( $settings['height'] ) ? $settings['height'] : 720,
				'align'   => 'left',
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
