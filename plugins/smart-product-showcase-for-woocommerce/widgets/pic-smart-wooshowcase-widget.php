<?php
use Elementor\Controls_Manager;
use Elementor\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Elementor Smart Product Widget.
 *
 * Elementor widget that inserts an embbedable content into the page, from any given URL.
 *
 * @since 1.0.0
 */
class Elementor_PicsmartwooProduct_Widget extends \Elementor\Widget_Base {

	/**
	 * Get widget name.
	 *
	 * Retrieve Smart Product widget name.
	 *
	 * @since 1.0.0
	 * @access public
	 * @return string Widget name.
	 */
	public function get_name() {
		return 'oembed';
	}

	/**
	 * Get widget title.
	 *
	 * Retrieve Smart Product widget title.
	 *
	 * @since 1.0.0
	 * @access public
	 * @return string Widget title.
	 */
	public function get_title() {
		return esc_html__( 'Smart Product Showcase', 'smart-product-showcase' );
	}

	/**
	 * Get widget icon.
	 *
	 * Retrieve Smart Product widget icon.
	 *
	 * @since 1.0.0
	 * @access public
	 * @return string Widget icon.
	 */
	public function get_icon() {
		return 'eicon-code';
	}

	/**
	 * Get widget categories.
	 *
	 * Retrieve the list of categories the Smart Product widget belongs to.
	 *
	 * @since 1.0.0
	 * @access public
	 * @return array Widget categories.
	 */
	public function get_categories() {
		return [ 'general' ];
	}

	/**
	 * Get widget keywords.
	 *
	 * Retrieve the list of keywords the Smart Product widget belongs to.
	 *
	 * @since 1.0.0
	 * @access public
	 * @return array Widget keywords.
	 */
	public function get_keywords() {
		return [ 'product', 'showcase', 'woo' , 'woocommerce' ];
	}

	/**
	 * Register Smart Product widget controls.
	 *
	 * Add input fields to allow the user to customize the widget settings.
	 *
	 * @since 1.0.0
	 * @access protected
	 */
	protected function register_controls() {

		$this->start_controls_section(
			'content_section',
			[
				'label' => esc_html__( 'Smart Product Showcase', 'smart-product-showcase' ),
				'tab' => Controls_Manager::TAB_CONTENT,
			]
		);

        $this->add_control(
            'selected_form_id',
            [
                'label' => esc_html__( 'Chosse Your Shortcode', 'smart-product-showcase' ),
                'type' => Controls_Manager::SELECT,
                'label_block' => true,
                'options' => ['' => esc_html__( '', 'smart-product-showcase' ) ] + \smart_wooshowcase_post_forms(),
            ]
        );

		$this->end_controls_section();
	}

	/**
	 * Render Smart Product widget output on the frontend.
	 *
	 * Written in PHP and used to generate the final HTML.
	 *
	 * @since 1.0.0
	 * @access protected
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
        if ( ! empty( $settings['selected_form_id'] ) ) {
            echo do_shortcode( '[picsmartwoo id="'.$settings['selected_form_id'].'"]');
        }
	}
}

function smart_wooshowcase_post_forms() {
    $forms = get_posts( [
        'post_type'      => 'smartproductshowcase',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'order'          => 'ASC',
    ] );

    if ( ! empty( $forms ) ) {
        return wp_list_pluck( $forms, 'post_title', 'ID' );
    }
    return [];
}