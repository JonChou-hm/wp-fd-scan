<?php
/**
 * Template for rendering the TripPlan Map block
 *
 * @package TripPlan
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Render the Map block
 *
 * @param array $attributes Block attributes
 * @return string Rendered block HTML
 */
function render_map_block($attributes) {
    // Extract attributes with defaults
    $height = isset($attributes['height']) ? sanitize_text_field($attributes['height']) : '400px';
    
    // Get the global POIs array or initialize it
    global $tripplan_pois;
    if (!isset($tripplan_pois) || !is_array($tripplan_pois)) {
        $tripplan_pois = array();
    }
    
    // If no POIs found, return a message
    if (empty($tripplan_pois)) {
        return '<div class="tripplan-map tripplan-notice">No POIs found on this page. Add POI blocks to create a map.</div>';
    }
    
    // Get the settings
    $settings = get_option('tripplan_options', array());
    $mapbox_api_key = isset($settings['mapbox_api_key']) ? $settings['mapbox_api_key'] : '';
    
    // If no API key, return an error message
    if (empty($mapbox_api_key)) {
        return '<div class="tripplan-map tripplan-error">MapBox API key is required. Please configure it in the TripPlan settings.</div>';
    }
    
    // Generate a unique ID for this map block
    static $map_counter = 0;
    $map_counter++;
    $map_id = 'tripplan-map-' . $map_counter;
    
    // Enqueue the MapBox scripts and styles
    wp_enqueue_style('mapbox-gl', 'https://api.mapbox.com/mapbox-gl-js/v2.14.1/mapbox-gl.css', array(), '2.14.1');
    wp_enqueue_script('mapbox-gl', 'https://api.mapbox.com/mapbox-gl-js/v2.14.1/mapbox-gl.js', array(), '2.14.1', true);
    
    // Enqueue our custom map script
    wp_enqueue_script(
        'tripplan-map',
        TRIPPLAN_PLUGIN_URL . 'assets/js/tripplan-map.js',
        array('mapbox-gl'),
        filemtime(TRIPPLAN_PLUGIN_DIR . 'assets/js/tripplan-map.js'),
        true
    );
    
    // Prepare POIs data for JavaScript
    $pois_data = array();
    foreach ($tripplan_pois as $index => $poi) {
        $poi_data = array(
            'id' => 'poi-' . $index,
            'name' => $poi['name'],
            'lng' => (float) $poi['lng'],
            'lat' => (float) $poi['lat'],
            'properties' => array(
                'name' => $poi['name'],
                'description' => '',
                'index' => $index + 1,
            )
        );
        
        // Add website if available
        if (!empty($poi['website'])) {
            $poi_data['properties']['website'] = $poi['website'];
        }
        
        // Add duration if available
        if (!empty($poi['duration'])) {
            $poi_data['properties']['duration'] = $poi['duration'];
        }
        
        // Add tags if available
        if (!empty($poi['tags'])) {
            $poi_data['properties']['tags'] = $poi['tags'];
        }
        
        $pois_data[] = $poi_data;
    }
    
    // Localize the script with our data
    wp_localize_script(
        'tripplan-map',
        'tripplanMap',
        array(
            'mapId' => $map_id,
            'mapboxApiKey' => $mapbox_api_key,
            'pois' => $pois_data
        )
    );
    
    // Return the map container
    return sprintf(
        '<div class="tripplan-map-container">
            <div id="%s" class="tripplan-map" style="height:%s;"></div>
        </div>',
        esc_attr($map_id),
        esc_attr($height)
    );
}
