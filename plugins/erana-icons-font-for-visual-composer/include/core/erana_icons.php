<?php

add_action('init', 'create_erana_icons');
add_shortcode('erana_icons', 'erana_icons');

function create_erana_icons()
{
    if (!function_exists('vc_map'))
    {
        return;
    }

    vc_map(array(
        "name" => __("Erana Icons"),
        "icon" => "erana-icon",
        "base" => "erana_icons",
        "show_settings_on_create" => true,
        "description" => "Add Erana Icons",
        "category" => erana_name,
        "params" => array(
            array(
                "type" => "erana_icons_select",
                "class" => "",
                "heading" => "Icon",
                "param_name" => "erana_icon",
                "admin_label" => true,
                "value" => "ea-calendar-clock",
                "description" => "Select the icon from the list."
            ),

            array(
                "type" => "textfield",
                "class" => "",
                "heading" => "Size",
                "param_name" => "icon_size",
                "description" => "Icon Size",
                "value" => "15"
            ),

            array(
                "type" => "colorpicker",
                "heading" => "Icon Color",
                "param_name" => "icon_color",
                "value" => "#89BA49",
                "description" => "Select the icon color",
            ),

            array(
                "type" => "dropdown",
                "class" => "",
                "heading" => "Icon alignment",
                "param_name" => "icon_alignment",
                "value" => array(
                    "Left" => "left",
                    "Center" => "center",
                    "Right" => "right",
                ),
                "description" => "Select icon position",
                "std" => "left"
            ),

            array(
                "type" => "textfield",
                "heading" => "Extra Class",
                "param_name" => "extra_class",
                "value" => "",
                "description" => "Add extra class name that will be applied to the icon"
            ),

            array(
                'type' => 'css_editor',
                'heading' => "Css",
                'param_name' => 'css',
                'group' => "Design Options"
            ),
        )
    ));
}

function erana_icons($atts, $content = null)
{
    extract(shortcode_atts(array(
        "erana_icon" => "ea-calendar-clock",
        "icon_size" => "15",
        "icon_color" => "#89BA49",
        "icon_alignment" => "left",
        "extra_class" => "",
        "css" => ""
    ), $atts));

    $css_class = apply_filters( VC_SHORTCODE_CUSTOM_CSS_FILTER_TAG, vc_shortcode_custom_css_class( $css, '' ), '', $atts );

    $output = '<i class="fif '.$erana_icon.' '.$extra_class.' '.$css_class.'" style="display: block; font-size: '.$icon_size.'px; color: '.$icon_color.'; text-align: '.$icon_alignment.';"></i>';

    return $output;
}