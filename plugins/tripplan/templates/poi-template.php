<?php
/**
 * Template for rendering the TripPlan POI block
 *
 * @package TripPlan
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Render the POI block
 *
 * @param array $attributes Block attributes
 * @return string Rendered block HTML
 */
function render_poi_block($attributes) {
    // Get the POI data from attributes
    $poi = array(
        'key' => isset($attributes['key']) ? $attributes['key'] : '',
        'name' => isset($attributes['name']) ? $attributes['name'] : '',
        'country' => isset($attributes['country']) ? $attributes['country'] : '',
        'countryCode' => isset($attributes['countryCode']) ? $attributes['countryCode'] : '',
        'state' => isset($attributes['state']) ? $attributes['state'] : '',
        'city' => isset($attributes['city']) ? $attributes['city'] : '',
        'lng' => isset($attributes['lng']) ? $attributes['lng'] : 0,
        'lat' => isset($attributes['lat']) ? $attributes['lat'] : 0,
        'tags' => isset($attributes['tags']) ? $attributes['tags'] : '',
        'website' => isset($attributes['website']) ? $attributes['website'] : '',
        'duration' => isset($attributes['duration']) ? $attributes['duration'] : '',
        'presentation' => isset($attributes['presentation']) ? $attributes['presentation'] : 'inline'
    );

    // Add this POI to the global POIs array for use in the plan block
    global $tripplan_pois;
    if (!isset($tripplan_pois) || !is_array($tripplan_pois)) {
        $tripplan_pois = array();
    }
    $tripplan_pois[] = $poi;

    // Validate URL if provided
    $validUrl = filter_var($poi['website'], FILTER_VALIDATE_URL);

    // Get the settings
    $settings = get_option('tripplan_options', array());
    
    // Get button colors from settings
    $button_bg_color = isset($settings['button_background_color']) ? $settings['button_background_color'] : '#4a89dc';
    $button_text_color = isset($settings['button_text_color']) ? $settings['button_text_color'] : '#FFFFFF';

    // Generate schema.org markup
    $schemaUrl = $validUrl ? '"url" : "' . esc_url($poi['website']) . '"' : '';
    $schema = '
    <script type="application/ld+json">
    {
      "@context": "http://schema.org",
      "@type": "Place",
      "geo": {
        "@type": "GeoCoordinates",
        "latitude": "' . esc_attr($poi['lat']) . '",
        "longitude": "' . esc_attr($poi['lng']) . '"
        ' . $schemaUrl . '
      },
      "name": "' . esc_attr($poi['name']) . '"
    }
    </script>
    ';

    // Generate data attributes
    $data = '';
    if ($validUrl) {
        $data .= ' data-url="' . esc_attr($poi['website']) . '"';
    }
    if ($poi['lng']) {
        $data .= ' data-long="' . esc_attr($poi['lng']) . '"';
    }
    if ($poi['lat']) {
        $data .= ' data-lat="' . esc_attr($poi['lat']) . '"';
    }
    if ($poi['duration']) {
        $data .= ' data-duration="' . esc_attr($poi['duration']) . '"';
    }
    if ($poi['tags']) {
        $data .= ' data-tags="' . esc_attr($poi['tags']) . '"';
    }
    
    // Add button colors to data attributes
    $data .= ' data-button-bg="' . esc_attr($button_bg_color) . '"';
    $data .= ' data-button-text="' . esc_attr($button_text_color) . '"';

    // Generate the POI HTML based on presentation style
    if ($poi['presentation'] === 'inline') {
        // Inline presentation
        if ($validUrl) {
            $elemName = '<span><a href="' . esc_url($poi['website']) . '" target="_blank" rel="nofollow" class="tripplan-poi-name">' . esc_html($poi['name']) . '</a></span>';
        } else {
            $elemName = '<span class="tripplan-poi-name">' . esc_html($poi['name']) . '</span>';
        }
        return $schema . '<span class="tripplan-poi"' . $data . '>' . $elemName . '</span>';
    } else {
        // Block presentation (h1-h6)
        if ($validUrl) {
            $elemName = '<' . esc_attr($poi['presentation']) . '><input type="checkbox" class="tripplan-checkbox" data-index="' . esc_attr($poi['key']) . '"/><a href="' . esc_url($poi['website']) . '" target="_blank" rel="nofollow" class="tripplan-poi-name">' . esc_html($poi['name']) . '</a></' . esc_attr($poi['presentation']) . '>';
        } else {
            $elemName = '<' . esc_attr($poi['presentation']) . ' class="tripplan-poi-name"><input type="checkbox" class="tripplan-checkbox" data-index="' . esc_attr($poi['key']) . '"/>' . esc_html($poi['name']) . '</' . esc_attr($poi['presentation']) . '>';
        }

        // Generate tags HTML
        $tags = '';
        if ($poi['tags']) {
            $arrayTags = explode(',', $poi['tags']);
            foreach ($arrayTags as $tag) {
                $tags .= '<li><a href="#" class="tripplan-poi-tag">' . esc_html(trim($tag)) . '</a></li>';
            }
        }

        // Generate duration HTML
        $duration = '';
        if ($poi['duration']) {
            $duration = '<li><a href="#" class="tripplan-poi-tag">' . esc_html($poi['duration']) . '</a></li>';
        }

        return '<div class="tripplan-poi"' . $data . '>
                ' . $elemName . '
                <ul class="tripplan-poi-tags">
                    ' . $duration . $tags . '
                </ul>
                ' . $schema . '
            </div>';
    }
} 