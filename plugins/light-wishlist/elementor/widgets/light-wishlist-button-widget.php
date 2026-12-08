<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

class Light_Wishlist_Elementor_Widget extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'light-wishlist-button-widget';
	}

	public function get_title(): string {
		return esc_html__( 'Light Wishlist Button', 'light-wishlist' );
	}

	public function get_icon(): string {
		return 'eicon-heart';
	}

	public function get_categories(): array {
		return [ 'basic' ];
	}

	public function get_keywords(): array {
		return [ 'light', 'wishlist' ];
	}
	
	protected function register_controls() {
        $this->start_controls_section(
            'section_content',
            [
                'label' => __('Contents', 'light-wishlist'),
            ]
        );

        $this->add_control(
            'hide_icon',
            [
                'label' => __('Hide Icon', 'light-wishlist'),
                'type' => \Elementor\Controls_Manager::SWITCHER,
                'label_on' => __('Yes', 'light-wishlist'),
                'label_off' => __('No', 'light-wishlist'),
                'return_value' => 'yes',
                'default' => '',
            ]
        );

        $this->add_control(
            'hide_text',
            [
                'label' => __('Hide Text', 'light-wishlist'),
                'type' => \Elementor\Controls_Manager::SWITCHER,
                'label_on' => __('Yes', 'light-wishlist'),
                'label_off' => __('No', 'light-wishlist'),
                'return_value' => 'yes',
                'default' => '',
            ]
        );

        $this->end_controls_section();
    }
	
    protected function render() {
        $settings = $this->get_settings_for_display();

        $hide_icon = ($settings['hide_icon'] === 'yes');
        $hide_text = ($settings['hide_text'] === 'yes');

        $shortcode_atts = [];

        $shortcode_atts[] = 'show_icon=' . ($hide_icon ? 'false' : 'true');
        $shortcode_atts[] = 'show_text=' . ($hide_text ? 'false' : 'true');

        $shortcode = '[light-wishlist-add-item ' . implode(' ', $shortcode_atts) . ']';

        echo do_shortcode($shortcode);
    }

	/*
	protected function render(): void {
		echo do_shortcode('[light-wishlist-add-item]');
	}*/

	protected function content_template(): void {
        echo do_shortcode('[light-wishlist-add-item]');
	}
}
