<?php
/**
 * Template for rendering the TripPlan Plan block
 *
 * @package TripPlan
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Render the Plan block
 *
 * @param array $attributes Block attributes
 * @return string Rendered block HTML
 */
function render_plan_block($attributes) {
    // Extract attributes with defaults
    $title = isset($attributes['title']) ? sanitize_text_field($attributes['title']) : 'Trip Itinerary';
    $heading_level = isset($attributes['headingLevel']) ? sanitize_text_field($attributes['headingLevel']) : 'h2';
    
    // Get the global POIs array or initialize it
    global $tripplan_pois;
    if (!isset($tripplan_pois) || !is_array($tripplan_pois)) {
        $tripplan_pois = array();
    }
    
    // If no POIs found, return a message
    if (empty($tripplan_pois)) {
        return '<div class="tripplan-plan tripplan-notice">No POIs found on this page. Add POI blocks to create an itinerary.</div>';
    }
    
    // Get the settings
    $settings = get_option('tripplan_options', array());
    
    // Set up container styling
    $container_style = '';
    
    // Border
    if (!empty($settings['border_width']) && !empty($settings['border_style'])) {
        $container_style .= 'border-width:' . esc_attr($settings['border_width']) . 'px;';
        $container_style .= 'border-style:' . esc_attr($settings['border_style']) . ';';
        
        if (!empty($settings['border_color'])) {
            $container_style .= 'border-color:' . esc_attr($settings['border_color']) . ';';
        }
    }
    
    // Border radius
    if (!empty($settings['border_radius'])) {
        $container_style .= 'border-radius:' . esc_attr($settings['border_radius']) . 'px;';
    }
    
    // Background color
    if (!empty($settings['background_color'])) {
        $container_style .= 'background-color:' . esc_attr($settings['background_color']) . ';';
    }
    
    // Font size
    if (!empty($settings['font_size'])) {
        switch ($settings['font_size']) {
            case 'small':
                $container_style .= 'font-size:0.9em;';
                break;
            case 'medium':
                $container_style .= 'font-size:1em;';
                break;
            case 'large':
                $container_style .= 'font-size:1.2em;';
                break;
        }
    }
    
    // Set up buttons styling
    $save_text = __('Save Trip Plan', 'tripplan');
    $save_text_color = isset($settings['button_text_color']) ? $settings['button_text_color'] : '#FFFFFF';
    $save_bg_color = isset($settings['button_background_color']) ? $settings['button_background_color'] : '#FF5722';
    $save_style = 'color:' . $save_text_color . ' !important; background-color:' . $save_bg_color . ' !important;';
    
    // Generate a unique ID for this plan block
    static $plan_counter = 0;
    $plan_counter++;
    $plan_id = 'tripplan-plan-' . $plan_counter;
    
    // Build POI items list
    $items = '';
    foreach ($tripplan_pois as $index => $poi) {
        // Validate URL if provided
        $validUrl = filter_var($poi['website'], FILTER_VALIDATE_URL);
        
        // Create the POI name element - either as a link or plain text
        $poiName = $validUrl ? 
            '<a href="' . esc_url($poi['website']) . '" target="_blank" rel="nofollow" class="tripplan-plan-poi">' . esc_html($poi['name']) . '</a>' :
            '<span class="tripplan-plan-poi">' . esc_html($poi['name']) . '</span>';
            
        $items .= '<li id="tripplan-poi-' . esc_attr($index) . '" data-poi="' . esc_attr($poi['key']) . '">' .
                 '<input type="checkbox" class="tripplan-checkbox" data-index="' . esc_attr($poi['key']) . '"/> ' .
                 ($index + 1) . '. ' . $poiName . '</li>';
    }
    
    // Source information for analytics
    $site_url = get_home_url();
    $parse_url = wp_parse_url($site_url);
    $host = $parse_url['host'];
    $source = '&utm_source=' . $host . '&utm_medium=referral&utm_campaign=tp-wordpress';
    
    // Add powered by if enabled
    $powered_by = isset($settings['powered_by']) && $settings['powered_by'] ? true : false;
    $powered = '';
    if ($powered_by) {
        $powered = '<div class="tripplan-powered">Powered By <a href="https://tripplan.com" target="_blank">TripPlan</a></div>';
    }
    
    // Instructions text
    $instructions = isset($settings['instructions_text']) && !empty($settings['instructions_text']) ? 
                    '<p class="tripplan-plan-instructions">' . wp_kses_post($settings['instructions_text']) . '</p>' : '';
    
    // Build the HTML
    $html = '
        <div id="' . esc_attr($plan_id) . '" class="tripplan-plan" style="' . esc_attr($container_style) . '">
            <' . esc_attr($heading_level) . ' class="tripplan-plan-title">' . esc_html($title) . '</' . esc_attr($heading_level) . '>
            ' . $instructions . '
            <ul class="tripplan-plan-items">' . $items . '</ul>
            <div class="tripplan-plan-buttons">
                <a href="https://tripplan.com" onclick="commandTripPlan(event, \'customize\', \'' . esc_attr($plan_id) . '\', \'' . esc_attr($source) . '\', \'' . esc_url(get_permalink()) . '\');" 
                   style="' . esc_attr($save_style) . '" class="tripplan-save tripplan-button" target="_blank" title="Trip Plan">
                   <img src="' . esc_url(TRIPPLAN_PLUGIN_URL . 'assets/images/tripplan-icon.svg') . '" width="16" height="16" class="tripplan-button-icon"> ' . esc_html($save_text) . '</a>
            </div>
            ' . $powered . '
        </div>
    ';
    
    // Enqueue required scripts and styles
    wp_enqueue_script('tripplan');
    wp_enqueue_style('tripplan');
    return $html;
} 