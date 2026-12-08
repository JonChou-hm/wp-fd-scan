<?php
/**
 * "Mobile carousel" section in the Layout tab of Elementor containers and
 * sections. Every option becomes a class or a CSS custom property on the
 * element (prefix_class / selectors), which is what assets/js/carousel.js
 * already reads, so the editor preview and the front end stay in sync and the
 * classes users added by hand keep working.
 */

use Elementor\Controls_Manager;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'elementor/element/container/section_layout_container/after_section_end', 'openvault_mobile_carousel_register_controls', 10, 2 );
add_action( 'elementor/element/section/section_layout/after_section_end', 'openvault_mobile_carousel_register_controls', 10, 2 );

/**
 * @param \Elementor\Element_Base $element Container or section.
 */
function openvault_mobile_carousel_register_controls( $element ) {
    $element->start_controls_section(
        'emc_section',
        array(
            'label' => __( 'Mobile carousel', 'openvault-mobile-carousel-for-elementor' ),
            'tab'   => Controls_Manager::TAB_LAYOUT,
        )
    );

    $element->add_control(
        'emc_enable',
        array(
            'label'        => __( 'Carousel on mobile', 'openvault-mobile-carousel-for-elementor' ),
            'type'         => Controls_Manager::SWITCHER,
            'return_value' => 'mobile-carousel',
            'prefix_class' => '',
            'render_type'  => 'template',
            'description'  => __( 'On phones the items inside this container become swipeable slides with arrows and dots. The desktop layout stays as it is. Preview it with the mobile view of the editor.', 'openvault-mobile-carousel-for-elementor' ),
        )
    );

    $element->add_control(
        'emc_pro_teaser',
        array(
            'type'            => Controls_Manager::RAW_HTML,
            'raw'             => '<p>' . esc_html__( 'Pro adds the options for each carousel here: cards per view, peek, arrows and dots style, a "2 / 8" counter or progress bar, autoplay with pause, infinite loop, centre mode and carousels on tablet or desktop.', 'openvault-mobile-carousel-for-elementor' ) . '</p><p><a href="https://openvault.pro/plugins/openvault-mobile-carousel?utm_source=wp-plugin&amp;utm_medium=panel&amp;utm_campaign=mobile-carousel-free" target="_blank" rel="noopener">' . esc_html__( 'See Mobile Carousel Pro', 'openvault-mobile-carousel-for-elementor' ) . ' &rarr;</a></p>',
            'content_classes' => 'elementor-descriptor',
            'condition'       => array( 'emc_enable' => 'mobile-carousel' ),
        )
    );


    $element->end_controls_section();
}
