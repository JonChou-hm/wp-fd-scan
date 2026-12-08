<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class CBASP_Defaults {
    public static function icons() {
        return array(
            'arrows'   => array(
                'label' => __( 'Arrows', 'conobe-before-and-after-image-slider' ),
                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18-6-6 6-6"/><path d="m15 6 6 6-6 6"/></svg>',
            ),
            'chevrons' => array(
                'label' => __( 'Chevrons', 'conobe-before-and-after-image-slider' ),
                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m7 8-4 4 4 4"/><path d="m17 8 4 4-4 4"/></svg>',
            ),
            'plus'     => array(
                'label' => __( 'Plus', 'conobe-before-and-after-image-slider' ),
                'svg'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>',
            ),
            'dots'     => array(
                'label' => __( 'Dots', 'conobe-before-and-after-image-slider' ),
                'svg'   => '<svg viewBox="0 0 24 24" fill="currentColor"><circle cx="6" cy="12" r="2.2"/><circle cx="12" cy="12" r="2.2"/><circle cx="18" cy="12" r="2.2"/></svg>',
            ),
            'none'     => array(
                'label' => __( 'None', 'conobe-before-and-after-image-slider' ),
                'svg'   => '',
            ),
        );
    }

    public static function defaults() {
        $data = array(
            'image1'             => '',
            'image1_id'          => 0,
            'image1_type'        => 'image',
            'image2'             => '',
            'image2_id'          => 0,
            'image2_type'        => 'image',
            'orientation'        => 'horizontal',
            'start_position'     => '50',
            'move_on_hover'      => 'no',
            'slide_on_scroll'    => 'no',
            'autoslide'          => 'no',
            'autoslide_interval' => '5',
            'bar_color'          => '#ffffff',
            'bar_width'          => '4',
            'handle_bg'          => '#ffffff',
            'handle_border'      => '#3b82f6',
            'handle_size'        => '40',
            'icon'               => 'arrows',
            'icon_color'         => '#3b82f6',
            'label1'             => __( 'Before', 'conobe-before-and-after-image-slider' ),
            'label2'             => __( 'After', 'conobe-before-and-after-image-slider' ),
            'before_alt'         => '',
            'after_alt'          => '',
            'show_labels'        => 'yes',
            'label_bg'           => 'rgba(0,0,0,0.6)',
            'label_color'        => '#ffffff',
            'width'              => '800',
            'aspect_ratio'       => '16/9',
            'border_radius'      => '12',
            'shadow'             => 'yes',
        );
        return $data;
    }

    public static function sanitize_atts( $atts ) {
        $defaults = self::defaults();
        $atts = wp_parse_args( (array) $atts, $defaults );
        $atts['image1'] = esc_url_raw( $atts['image1'] );
        $atts['image1_id'] = absint( $atts['image1_id'] );
        $atts['image1_type'] = ( in_array( $atts['image1_type'], array('image', 'video', 'embed'), true ) ? $atts['image1_type'] : 'image' );
        $atts['image2'] = esc_url_raw( $atts['image2'] );
        $atts['image2_id'] = absint( $atts['image2_id'] );
        $atts['image2_type'] = ( in_array( $atts['image2_type'], array('image', 'video', 'embed'), true ) ? $atts['image2_type'] : 'image' );
        $atts['orientation'] = ( in_array( $atts['orientation'], array('horizontal', 'vertical'), true ) ? $atts['orientation'] : 'horizontal' );
        $atts['start_position'] = min( 100, max( 0, intval( $atts['start_position'] ) ) );
        $atts['move_on_hover'] = ( in_array( $atts['move_on_hover'], array('yes', 'no'), true ) ? $atts['move_on_hover'] : 'no' );
        $atts['slide_on_scroll'] = ( in_array( $atts['slide_on_scroll'], array('yes', 'no'), true ) ? $atts['slide_on_scroll'] : 'no' );
        $atts['autoslide'] = ( in_array( $atts['autoslide'], array('yes', 'no'), true ) ? $atts['autoslide'] : 'no' );
        $atts['autoslide_interval'] = min( 60, max( 1, intval( $atts['autoslide_interval'] ) ) );
        $atts['bar_color'] = sanitize_text_field( $atts['bar_color'] );
        $atts['bar_width'] = max( 1, intval( $atts['bar_width'] ) );
        $atts['handle_bg'] = sanitize_text_field( $atts['handle_bg'] );
        $atts['handle_border'] = sanitize_text_field( $atts['handle_border'] );
        $atts['handle_size'] = max( 10, intval( $atts['handle_size'] ) );
        $icons = array_keys( self::icons() );
        $atts['icon'] = ( in_array( $atts['icon'], $icons, true ) ? $atts['icon'] : 'arrows' );
        $atts['icon_color'] = sanitize_text_field( $atts['icon_color'] );
        $atts['label1'] = sanitize_text_field( $atts['label1'] );
        $atts['label2'] = sanitize_text_field( $atts['label2'] );
        $atts['before_alt'] = sanitize_text_field( $atts['before_alt'] );
        $atts['after_alt'] = sanitize_text_field( $atts['after_alt'] );
        $atts['show_labels'] = ( in_array( $atts['show_labels'], array('yes', 'no'), true ) ? $atts['show_labels'] : 'yes' );
        $atts['label_bg'] = sanitize_text_field( $atts['label_bg'] );
        $atts['label_color'] = sanitize_text_field( $atts['label_color'] );
        $atts['width'] = sanitize_text_field( $atts['width'] );
        $atts['aspect_ratio'] = sanitize_text_field( str_replace( ':', '/', $atts['aspect_ratio'] ) );
        $atts['border_radius'] = max( 0, intval( $atts['border_radius'] ) );
        $atts['shadow'] = ( in_array( $atts['shadow'], array('yes', 'no'), true ) ? $atts['shadow'] : 'yes' );
        return $atts;
    }

}
