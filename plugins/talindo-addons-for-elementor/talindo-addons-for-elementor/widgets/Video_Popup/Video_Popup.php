<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Video Popup widget — YouTube/Vimeo/self-hosted, 5 trigger button styles, thumbnail overlay.
 */
class Video_Popup extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-video-popup'; }
	public function get_title(): string {
		return esc_html__( 'Video Popup', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string {
		return 'eicon-youtube'; }
	public function get_categories(): array {
		return array( 'xtra-general' ); }
	public function get_keywords(): array {
		return array( 'video', 'popup', 'youtube', 'vimeo', 'lightbox', 'xtra' ); }
	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/video-popup/'; }
	public function get_script_depends(): array {
		return array( 'xtra-video-popup' ); }
	public function get_style_depends(): array {
		return array( 'xtra-video-popup', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool {
		return false; }
	protected function is_dynamic_content(): bool {
		return false; }

	protected function register_controls(): void {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'Video', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'video_type',
			array(
				'label'   => esc_html__( 'Video Type', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'youtube',
				'options' => array(
					'youtube' => esc_html__( 'YouTube', 'talindo-addons-for-elementor' ),
					'vimeo'   => esc_html__( 'Vimeo', 'talindo-addons-for-elementor' ),
					'hosted'  => esc_html__( 'Self-Hosted', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'youtube_url',
			array(
				'label'     => esc_html__( 'YouTube URL', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => 'https://www.youtube.com/watch?v=XHOmBV4js_E',
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'video_type' => 'youtube' ),
			)
		);

		$this->add_control(
			'vimeo_url',
			array(
				'label'     => esc_html__( 'Vimeo URL', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => '',
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'video_type' => 'vimeo' ),
			)
		);

		$this->add_control(
			'hosted_url',
			array(
				'label'      => esc_html__( 'Video File URL', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::MEDIA,
				'media_type' => 'video',
				'condition'  => array( 'video_type' => 'hosted' ),
			)
		);

		$this->add_control(
			'thumbnail',
			array(
				'label'     => esc_html__( 'Custom Thumbnail', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::MEDIA,
				'default'   => array( 'url' => \Elementor\Utils::get_placeholder_image_src() ),
				'dynamic'   => array( 'active' => true ),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'btn_style',
			array(
				'label'   => esc_html__( 'Button Style', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'circle',
				'options' => array(
					'circle'  => esc_html__( 'Circle', 'talindo-addons-for-elementor' ),
					'rounded' => esc_html__( 'Rounded', 'talindo-addons-for-elementor' ),
					'flat'    => esc_html__( 'Flat', 'talindo-addons-for-elementor' ),
					'outline' => esc_html__( 'Outline', 'talindo-addons-for-elementor' ),
					'minimal' => esc_html__( 'Minimal Icon', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'btn_label',
			array(
				'label'   => esc_html__( 'Button Label', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'Watch Video', 'talindo-addons-for-elementor' ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_control(
			'popup_playback_heading',
			array(
				'label'     => esc_html__( 'Popup playback', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'popup_autoplay',
			array(
				'label'        => esc_html__( 'Autoplay When Opened', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'popup_mute',
			array(
				'label'        => esc_html__( 'Start Muted', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'Recommended for autoplay (browser policies). Visitors can unmute in the player.', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'popup_loop',
			array(
				'label'        => esc_html__( 'Loop', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'popup_controls',
			array(
				'label'        => esc_html__( 'Show Player Controls', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'video_type' => 'hosted' ),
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
			'btn_size',
			array(
				'label'      => esc_html__( 'Button Size', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 40, 'max' => 120 ) ),
				'default'    => array( 'size' => 72 ),
				'selectors'  => array( '{{WRAPPER}} .xtra-video-popup__btn' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}}' ),
				'condition'  => array( 'btn_style' => 'circle' ),
			)
		);

		$this->start_controls_tabs( 'btn_color_tabs' );

		$this->start_controls_tab(
			'btn_color_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'btn_color',
			array(
				'label'     => esc_html__( 'Button Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7C3AED',
				'selectors' => array(
					'{{WRAPPER}} .xtra-video-popup__btn:not(.xtra-video-popup__btn--outline)' => 'background-color: {{VALUE}}; border-color: {{VALUE}}; --xtra-vp-btn: {{VALUE}};',
					// The outline variant stays transparent: the colour drives its border, label and icon instead.
					'{{WRAPPER}} .xtra-video-popup__btn--outline' => 'border-color: {{VALUE}}; color: {{VALUE}}; --xtra-vp-btn: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'btn_icon_color',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				// No default: the style variants pick their own (white on filled buttons, brand colour on the outline one) until the user sets one.
				'selectors' => array( '{{WRAPPER}} .xtra-video-popup__btn .xtra-video-popup__icon' => 'color: {{VALUE}}; fill: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'btn_ring_color',
			array(
				'label'       => esc_html__( 'Ring Color', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Soft ring around the round play button. Empty = a soft tint of the button colour.', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::COLOR,
				'selectors'   => array( '{{WRAPPER}} .xtra-video-popup__btn--circle' => '--xtra-vp-ring: {{VALUE}};' ),
				'condition'   => array( 'btn_style' => 'circle' ),
			)
		);

		$this->add_control(
			'btn_ring_size',
			array(
				'label'      => esc_html__( 'Ring Width', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 24 ) ),
				'default'    => array( 'size' => 8, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-video-popup__btn--circle' => '--xtra-vp-ring-size: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'btn_style' => 'circle' ),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'btn_color_tab_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'btn_color_hover',
			array(
				'label'     => esc_html__( 'Button Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-video-popup__btn:hover' => 'background-color: {{VALUE}}; border-color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'btn_icon_hover',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-video-popup__btn:hover .xtra-video-popup__icon' => 'color: {{VALUE}}; fill: {{VALUE}}' ),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_responsive_control(
			'btn_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-video-popup__btn' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
				'separator'  => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'btn_shadow',
				'selector' => '{{WRAPPER}} .xtra-video-popup__btn',
			)
		);

		$this->add_control(
			'btn_transition',
			array(
				'label'      => esc_html__( 'Transition (s)', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array( 's' => array( 'min' => 0, 'max' => 1, 'step' => 0.05 ) ),
				'default'    => array( 'size' => 0.3, 'unit' => 's' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-video-popup__btn' => 'transition: all {{SIZE}}{{UNIT}}' ),
			)
		);

		$this->end_controls_section();

		// Thumbnail style.
		$this->start_controls_section(
			'section_style_thumbnail',
			array(
				'label' => esc_html__( 'Thumbnail', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'thumb_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-video-popup__thumbnail' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}; overflow: hidden;' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'thumb_shadow',
				'selector' => '{{WRAPPER}} .xtra-video-popup__thumbnail',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Css_Filter::get_type(),
			array(
				'name'     => 'thumb_css_filter',
				'selector' => '{{WRAPPER}} .xtra-video-popup__thumbnail img',
			)
		);

		$this->end_controls_section();

		// Button Label style.
		$this->start_controls_section(
			'section_style_label',
			array(
				'label' => esc_html__( 'Button Label', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'label_typography',
				'selector' => '{{WRAPPER}} .xtra-video-popup__label',
			)
		);

		$this->add_control(
			'label_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-video-popup__label' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'label_hover_color',
			array(
				'label'     => esc_html__( 'Hover Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-video-popup__btn:hover .xtra-video-popup__label' => 'color: {{VALUE}}' ),
			)
		);

		$this->end_controls_section();

		// Lightbox & modal player (visual + layout).
		$this->start_controls_section(
			'section_style_lightbox',
			array(
				'label' => esc_html__( 'Lightbox', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'      => 'lightbox_backdrop_bg',
				'types'     => array( 'classic', 'gradient' ),
				'exclude'   => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector'  => '{{WRAPPER}} .xtra-video-popup__modal',
			)
		);

		$this->add_responsive_control(
			'lightbox_backdrop_blur',
			array(
				'label'      => esc_html__( 'Backdrop Blur (px)', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-video-popup__modal' => 'backdrop-filter: blur({{SIZE}}{{UNIT}}); -webkit-backdrop-filter: blur({{SIZE}}{{UNIT}});',
				),
			)
		);

		$this->add_control(
			'lightbox_z_index',
			array(
				'label'     => esc_html__( 'Z-Index', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'min'       => 0,
				'max'       => 9999999,
				'step'      => 1,
				'default'   => 999900,
				'selectors' => array( '{{WRAPPER}} .xtra-video-popup__modal' => 'z-index: {{VALUE}};' ),
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'lightbox_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'default'    => array(
					'top'    => '24',
					'right'  => '24',
					'bottom' => '24',
					'left'   => '24',
					'unit'   => 'px',
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-video-popup__modal' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'lightbox_align_vertical',
			array(
				'label'     => esc_html__( 'Vertical Position', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start' => array(
						'title' => esc_html__( 'Top', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-v-align-top',
					),
					'center'     => array(
						'title' => esc_html__( 'Middle', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-v-align-middle',
					),
					'flex-end'   => array(
						'title' => esc_html__( 'Bottom', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-v-align-bottom',
					),
				),
				'default'   => 'center',
				'toggle'    => true,
				'selectors' => array( '{{WRAPPER}} .xtra-video-popup__modal' => 'align-items: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'lightbox_align_horizontal',
			array(
				'label'     => esc_html__( 'Horizontal Position', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start' => array(
						'title' => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-left',
					),
					'center'     => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-center',
					),
					'flex-end'   => array(
						'title' => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-right',
					),
				),
				'default'   => 'center',
				'toggle'    => true,
				'selectors' => array( '{{WRAPPER}} .xtra-video-popup__modal' => 'justify-content: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'lightbox_player_width',
			array(
				'label'      => esc_html__( 'Player Max Width', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range'      => array(
					'px' => array( 'min' => 280, 'max' => 1600 ),
					'%'  => array( 'min' => 10, 'max' => 100 ),
					'vw' => array( 'min' => 10, 'max' => 100 ),
				),
				'default'    => array(
					'size' => 900,
					'unit' => 'px',
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-video-popup__modal-inner' => 'max-width: {{SIZE}}{{UNIT}}; width: 100%;' ),
				'separator'  => 'before',
			)
		);

		$this->add_responsive_control(
			'lightbox_player_aspect',
			array(
				'label'      => esc_html__( 'Aspect Ratio', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SELECT,
				'default'    => '16/9',
				'options'    => array(
					'16/9'  => '16:9',
					'4/3'   => '4:3',
					'1/1'   => '1:1',
					'21/9'  => '21:9',
					'auto'  => esc_html__( 'Auto (native)', 'talindo-addons-for-elementor' ),
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-video-popup__modal-inner' => 'aspect-ratio: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'lightbox_player_max_height',
			array(
				'label'      => esc_html__( 'Player Max Height', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh' ),
				'range'      => array(
					'px' => array( 'min' => 200, 'max' => 1200 ),
					'vh' => array( 'min' => 30, 'max' => 100 ),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-video-popup__modal-inner' => 'max-height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'lightbox_video_radius',
			array(
				'label'      => esc_html__( 'Player Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-video-popup__video-wrap' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
				'separator'  => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'lightbox_video_border',
				'selector' => '{{WRAPPER}} .xtra-video-popup__video-wrap',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'lightbox_video_shadow',
				'selector' => '{{WRAPPER}} .xtra-video-popup__video-wrap',
			)
		);

		$this->add_control(
			'lightbox_close_heading',
			array(
				'label'     => esc_html__( 'Close Button', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'lightbox_close_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .xtra-video-popup__close' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'lightbox_close_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-video-popup__close' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'lightbox_close_size',
			array(
				'label'      => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 12, 'max' => 48 ) ),
				'default'    => array( 'size' => 20, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-video-popup__close' => 'font-size: {{SIZE}}{{UNIT}}; width: calc({{SIZE}}{{UNIT}} + 16px); height: calc({{SIZE}}{{UNIT}} + 16px);' ),
			)
		);

		$this->add_responsive_control(
			'lightbox_close_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-video-popup__close' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'lightbox_close_offset_y',
			array(
				'label'      => esc_html__( 'Offset Y', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', '%' ),
				'range'      => array( 'px' => array( 'min' => -80, 'max' => 80 ) ),
				'default'    => array( 'size' => -40, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-video-popup__close' => 'top: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'lightbox_close_offset_x',
			array(
				'label'      => esc_html__( 'Offset X', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', '%' ),
				'range'      => array( 'px' => array( 'min' => -80, 'max' => 80 ) ),
				'default'    => array( 'size' => 0, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-video-popup__close' => 'right: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'lightbox_close_hover_color',
			array(
				'label'     => esc_html__( 'Hover Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-video-popup__close:hover' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'lightbox_close_hover_bg',
			array(
				'label'     => esc_html__( 'Hover Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-video-popup__close:hover' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Convert YouTube/Vimeo URL to embed URL.
	 *
	 * @param array<string, mixed> $settings Widget settings.
	 */
	private function get_embed_url( string $type, string $url, array $settings ): string {
		// Unset keys = legacy widgets: keep previous behavior (autoplay + mute on).
		$autoplay_on = ! isset( $settings['popup_autoplay'] ) || 'yes' === $settings['popup_autoplay'];
		$mute_on     = ! isset( $settings['popup_mute'] ) || 'yes' === $settings['popup_mute'];
		$loop_on     = isset( $settings['popup_loop'] ) && 'yes' === $settings['popup_loop'];
		$autoplay    = $autoplay_on ? '1' : '0';
		$mute        = $mute_on ? '1' : '0';
		$loop        = $loop_on ? '1' : '0';

		if ( 'youtube' === $type ) {
			preg_match( '/(?:v=|youtu\.be\/)([a-zA-Z0-9_-]{11})/', $url, $matches );
			$id = $matches[1] ?? '';
			if ( ! $id ) {
				return '';
			}
			$args = array(
				'autoplay'       => $autoplay,
				'mute'           => $mute,
				'rel'            => '0',
				'modestbranding' => '1',
				'playsinline'    => '1',
			);
			if ( '1' === $loop ) {
				$args['loop']     = '1';
				$args['playlist'] = $id;
			}
			return 'https://www.youtube.com/embed/' . rawurlencode( $id ) . '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
		}

		if ( 'vimeo' === $type ) {
			preg_match( '/vimeo\.com\/(\d+)/', $url, $matches );
			$id = $matches[1] ?? '';
			if ( ! $id ) {
				return '';
			}
			$args = array(
				'autoplay'    => $autoplay,
				'muted'       => $mute,
				'playsinline' => '1',
			);
			if ( '1' === $loop ) {
				$args['loop'] = '1';
			}
			return 'https://player.vimeo.com/video/' . rawurlencode( $id ) . '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
		}

		return '';
	}

	protected function render(): void {
		$settings  = $this->get_settings_for_display();
		$btn_style = sanitize_html_class( $settings['btn_style'] );
		$type      = $settings['video_type'];

		if ( 'youtube' === $type ) {
			$raw_url = $settings['youtube_url'];
		} elseif ( 'vimeo' === $type ) {
			$raw_url = $settings['vimeo_url'];
		} else {
			$raw_url = $settings['hosted_url']['url'] ?? '';
		}

		$embed_url = in_array( $type, array( 'youtube', 'vimeo' ), true )
			? $this->get_embed_url( $type, $raw_url, $settings )
			: '';

		$hosted_autoplay = ( ! isset( $settings['popup_autoplay'] ) || 'yes' === $settings['popup_autoplay'] ) ? '1' : '0';
		$hosted_muted    = ( ! isset( $settings['popup_mute'] ) || 'yes' === $settings['popup_mute'] ) ? '1' : '0';
		$hosted_loop     = ( isset( $settings['popup_loop'] ) && 'yes' === $settings['popup_loop'] ) ? '1' : '0';
		$hosted_controls = ( ! isset( $settings['popup_controls'] ) || 'yes' === $settings['popup_controls'] ) ? '1' : '0';

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'                 => 'xtra-video-popup',
				'data-video-type'       => esc_attr( $type ),
				'data-embed-url'        => esc_attr( $embed_url ),
				'data-hosted-url'       => esc_attr( 'hosted' === $type ? esc_url( $raw_url ) : '' ),
				'data-hosted-autoplay'  => esc_attr( 'hosted' === $type ? $hosted_autoplay : '' ),
				'data-hosted-muted'     => esc_attr( 'hosted' === $type ? $hosted_muted : '' ),
				'data-hosted-loop'      => esc_attr( 'hosted' === $type ? $hosted_loop : '' ),
				'data-hosted-controls'  => esc_attr( 'hosted' === $type ? $hosted_controls : '' ),
			)
		);
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<?php if ( ! empty( $settings['thumbnail']['url'] ) ) : ?>
				<div class="xtra-video-popup__thumbnail">
					<img
						src="<?php echo esc_url( $settings['thumbnail']['url'] ); ?>"
						alt="<?php echo esc_attr( $settings['btn_label'] ); ?>"
						loading="lazy"
					>
					<div class="xtra-video-popup__overlay"></div>
				</div>
			<?php endif; ?>

			<button
				class="xtra-video-popup__btn xtra-video-popup__btn--<?php echo esc_attr( $btn_style ); ?> xtra-focusable"
				aria-label="<?php echo esc_attr( ! empty( $settings['btn_label'] ) ? $settings['btn_label'] : esc_html__( 'Play video', 'talindo-addons-for-elementor' ) ); ?>"
			>
				<svg class="xtra-video-popup__icon" viewBox="0 0 24 24" fill="currentColor" width="30" height="30" aria-hidden="true">
					<polygon points="5,3 19,12 5,21"/>
				</svg>
				<?php if ( ! empty( $settings['btn_label'] ) && 'circle' !== $btn_style ) : ?>
					<span><?php echo esc_html( $settings['btn_label'] ); ?></span>
				<?php endif; ?>
			</button>

			<div class="xtra-video-popup__modal" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Video player', 'talindo-addons-for-elementor' ); ?>" hidden>
				<div class="xtra-video-popup__modal-inner">
					<button class="xtra-video-popup__close xtra-focusable" aria-label="<?php esc_attr_e( 'Close video', 'talindo-addons-for-elementor' ); ?>">✕</button>
					<div class="xtra-video-popup__video-wrap"></div>
				</div>
			</div>
		</div>
		<?php
	}
}
