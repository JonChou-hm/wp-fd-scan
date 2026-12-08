<?php

namespace EIBWE\ExtendedImageBox;


if ( ! defined( 'ABSPATH' ) ) {
    exit;
}



use Elementor\Controls_Manager;
use Elementor\Group_Control_Image_Size;
use Elementor\Utils;

class Widget_Image_Box_Extended extends \Elementor\Widget_Base {

    // ⚠️ DO NOT change — preserves backward compatibility
    public function get_name() {
        return 'extended_image_box';
    }

    public function get_title() {
        return __( 'Extended Image Box', 'extended-image-box-widget-for-elementor' );
    }

    public function get_icon() {
        return 'eicon-image-box';
    }

    public function get_categories() {
        return [ 'basic' ];
    }

    public function get_style_depends() {
        return [ 'eibwe-style' ];
    }

    protected function register_controls() {

        $this->start_controls_section(
            'section_content',
            [
                'label' => __( 'Content', 'extended-image-box-widget-for-elementor' ),
                'tab'   => Controls_Manager::TAB_CONTENT,
            ]
        );

        $this->add_control(
            'image',
            [
                'label'   => __( 'Choose Image', 'extended-image-box-widget-for-elementor' ),
                'type'    => Controls_Manager::MEDIA,
                'default' => [ 'url' => Utils::get_placeholder_image_src() ],
            ]
        );

        $this->add_group_control(
            Group_Control_Image_Size::get_type(),
            [
                'name'    => 'image_size',
                'default' => 'full',
            ]
        );

        $this->add_control(
            'image_link',
            [
                'label' => __( 'Image Link', 'extended-image-box-widget-for-elementor' ),
                'type'  => Controls_Manager::URL,
                'show_external' => true,
            ]
        );

        $this->add_control(
            'title',
            [
                'label'       => __( 'Title', 'extended-image-box-widget-for-elementor' ),
                'type'        => Controls_Manager::TEXT,
                'default'     => __( 'This is the heading', 'extended-image-box-widget-for-elementor' ),
                'label_block' => true,
            ]
        );

        $this->add_control(
            'title_link',
            [
                'label' => __( 'Title Link', 'extended-image-box-widget-for-elementor' ),
                'type'  => Controls_Manager::URL,
                'show_external' => true,
            ]
        );

        $this->add_control(
            'title_position',
            [
                'label' => __( 'Title Position', 'extended-image-box-widget-for-elementor' ),
                'type'  => Controls_Manager::SELECT,
                'options' => [
                    'top'    => __( 'Top', 'extended-image-box-widget-for-elementor' ),
                    'bottom' => __( 'Bottom', 'extended-image-box-widget-for-elementor' ),
                ],
                'default' => 'top',
            ]
        );

        $this->add_control(
            'show_description',
            [
                'label' => __( 'Show Description', 'extended-image-box-widget-for-elementor' ),
                'type'  => Controls_Manager::SWITCHER,
                'return_value' => 'yes',
                'default' => 'yes',
            ]
        );

        $this->add_control(
            'description',
            [
                'label' => __( 'Description', 'extended-image-box-widget-for-elementor' ),
                'type'  => Controls_Manager::TEXTAREA,
                'condition' => [ 'show_description' => 'yes' ],
            ]
        );

        $this->add_control(
            'show_button',
            [
                'label' => __( 'Show Button', 'extended-image-box-widget-for-elementor' ),
                'type'  => Controls_Manager::SWITCHER,
                'return_value' => 'yes',
                'default' => 'yes',
                'separator' => 'before',
            ]
        );

        $this->add_control(
            'button_text',
            [
                'label' => __( 'Button Text', 'extended-image-box-widget-for-elementor' ),
                'type'  => Controls_Manager::TEXT,
                'default' => __( 'Learn More', 'extended-image-box-widget-for-elementor' ),
                'condition' => [ 'show_button' => 'yes' ],
            ]
        );

        $this->add_control(
            'button_link',
            [
                'label' => __( 'Button Link', 'extended-image-box-widget-for-elementor' ),
                'type'  => Controls_Manager::URL,
                'show_external' => true,
                'condition' => [ 'show_button' => 'yes' ],
            ]
        );

        $this->add_control(
            'button_size',
            [
                'label' => __( 'Button Size', 'extended-image-box-widget-for-elementor' ),
                'type'  => Controls_Manager::SELECT,
                'options' => [
                    'sm' => __( 'Small', 'extended-image-box-widget-for-elementor' ),
                    'md' => __( 'Medium', 'extended-image-box-widget-for-elementor' ),
                    'lg' => __( 'Large', 'extended-image-box-widget-for-elementor' ),
                    'xl' => __( 'Extra Large', 'extended-image-box-widget-for-elementor' ),
                ],
                'default' => 'md',
                'condition' => [ 'show_button' => 'yes' ],
            ]
        );

        $this->add_control(
            'enable_card_link',
            [
                'label' => __( 'Enable Link On Entire Card', 'extended-image-box-widget-for-elementor' ),
                'type'  => Controls_Manager::SWITCHER,
                'return_value' => 'yes',
            ]
        );

        $this->add_control(
            'card_link',
            [
                'label' => __( 'Card Link', 'extended-image-box-widget-for-elementor' ),
                'type'  => Controls_Manager::URL,
                'show_external' => true,
                'condition' => [ 'enable_card_link' => 'yes' ],
            ]
        );

        $this->end_controls_section();
    }

    protected function render() {
        $s = $this->get_settings_for_display();
        $has_card_link = ( ! empty( $s['enable_card_link'] ) && 'yes' === $s['enable_card_link'] && ! empty( $s['card_link']['url'] ) );

        $this->add_render_attribute( 'wrapper', 'class', 'elementor-widget-image-box eibx-card' );
        $this->add_render_attribute( 'inner', 'class', 'eibx-card-inner' );
        $this->add_render_attribute( 'box_wrapper', 'class', 'elementor-image-box-wrapper' );

        $image_html = '';
        if ( ! empty( $s['image']['id'] ) ) {
            $image_html = Group_Control_Image_Size::get_attachment_image_html( $s, 'image_size', 'image' );
        } elseif ( ! empty( $s['image']['url'] ) ) {
            $image_html = '<img src="' . esc_url( $s['image']['url'] ) . '" alt="" />';
        }

        $title_linkable = $image_linkable = $button_linkable = false;
        if ( ! $has_card_link ) {
            $title_linkable  = ! empty( $s['title_link']['url'] );
            $image_linkable  = ! empty( $s['image_link']['url'] );
            $button_linkable = ! empty( $s['button_link']['url'] );
        }

        if ( $title_linkable )  { $this->add_link_attributes( 'title_link', $s['title_link'] ); }
        if ( $image_linkable )  { $this->add_link_attributes( 'image_link', $s['image_link'] ); }
        if ( $button_linkable ) { $this->add_link_attributes( 'button_link', $s['button_link'] ); }
        if ( $has_card_link )   {
            $this->add_link_attributes( 'card_link', $s['card_link'] );
            $this->add_render_attribute( 'card_link', 'class', 'eibx-card-link' );
        }

        $btn_size_cls = 'elementor-size-' . ( ! empty( $s['button_size'] ) ? $s['button_size'] : 'md' );
        $this->add_render_attribute( 'button', 'class', 'elementor-button eibx-button ' . $btn_size_cls );

        $output  = '<div ' . $this->get_render_attribute_string( 'wrapper' ) . '>';
        if ( $has_card_link ) { $output .= '<a ' . $this->get_render_attribute_string( 'card_link' ) . '>'; }
        $output .= '<div ' . $this->get_render_attribute_string( 'inner' ) . '>';
        $output .= '<div ' . $this->get_render_attribute_string( 'box_wrapper' ) . '>';

        if ( 'top' === $s['title_position'] && ! empty( $s['title'] ) ) {
            $output .= '<h3 class="elementor-image-box-title">';
            if ( $title_linkable ) { $output .= '<a ' . $this->get_render_attribute_string( 'title_link' ) . '>'; }
            $output .= esc_html( $s['title'] );
            if ( $title_linkable ) { $output .= '</a>'; }
            $output .= '</h3>';
        }

        if ( $image_html ) {
            $output .= '<figure class="elementor-image-box-img">';
            if ( $image_linkable ) { $output .= '<a ' . $this->get_render_attribute_string( 'image_link' ) . '>'; }
            $output .= $image_html;
            if ( $image_linkable ) { $output .= '</a>'; }
            $output .= '</figure>';
        }

        $output .= '<div class="elementor-image-box-content">';

        if ( 'bottom' === $s['title_position'] && ! empty( $s['title'] ) ) {
            $output .= '<h3 class="elementor-image-box-title">';
            if ( $title_linkable ) { $output .= '<a ' . $this->get_render_attribute_string( 'title_link' ) . '>'; }
            $output .= esc_html( $s['title'] );
            if ( $title_linkable ) { $output .= '</a>'; }
            $output .= '</h3>';
        }

        if ( ! empty( $s['show_description'] ) && 'yes' === $s['show_description'] && ! empty( $s['description'] ) ) {
            $output .= '<p class="elementor-image-box-description">' . esc_html( $s['description'] ) . '</p>';
        }

        // ✅ SAFE FIX: render button only if text exists
        if (
            ! empty( $s['show_button'] ) &&
            'yes' === $s['show_button'] &&
            ! empty( $s['button_text'] )
        ) {
            $output .= '<div class="eibx-button-wrap">';
            if ( $button_linkable ) {
                $output .= '<a ' . $this->get_render_attribute_string( 'button' ) . ' ' . $this->get_render_attribute_string( 'button_link' ) . '>';
            } else {
                $output .= '<span ' . $this->get_render_attribute_string( 'button' ) . '>';
            }
            $output .= '<span class="elementor-button-content-wrapper"><span class="elementor-button-text">' . esc_html( $s['button_text'] ) . '</span></span>';
            $output .= $button_linkable ? '</a>' : '</span>';
            $output .= '</div>';
        }

        $output .= '</div></div></div>';
        if ( $has_card_link ) { $output .= '</a>'; }
        $output .= '</div>';

        echo wp_kses_post( $output );
    }
}
