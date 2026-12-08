<?php
/*
Plugin Name: Sympl Repeater for ACF and Elementor
Plugin URI: http://wordpress.org/plugins/acf-repeater-for-elementor/
Description: Easy and simple way to use acf pro repeater in elementor.
Author: Sympl
Version: 2.3.1
Author URI: https://sympl.co.il/
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: acf-repeater-for-elementor
Requires Plugins: elementor
*/

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

// Import the Elementor settings
require_once plugin_dir_path( __FILE__ ) . 'arfe-elementor-settings.php';
// Check for required plugins on activation
function symp_conditional_plugin_activation_check() {
    // Check if ACF Pro is active
    if ( ! class_exists( 'ACF' ) || ! function_exists( 'acf_get_setting' ) ) {
        deactivate_plugins( plugin_basename( __FILE__ ) );
        wp_die(
            esc_html__( 'This plugin requires ACF Pro to be installed and active.', 'acf-repeater-for-elementor' ),
            'Plugin Activation Error',
            array( 'back_link' => true )
        );
    }

    // Check if Elementor Pro is active
    if ( ! did_action( 'elementor/loaded' ) || ! class_exists( 'ElementorPro\Plugin' ) ) {
        deactivate_plugins( plugin_basename( __FILE__ ) );
        wp_die(
            esc_html__( 'This plugin requires Elementor Pro to be installed and active.', 'acf-repeater-for-elementor' ),
            'Plugin Activation Error',
            array( 'back_link' => true )
        );
    }
}
register_activation_hook( __FILE__, 'symp_conditional_plugin_activation_check' );

// Prevent plugin from running if dependencies are not met
function symp_conditional_plugin_dependency_check() {
    if ( ! class_exists( 'ACF' ) || ! function_exists( 'acf_get_setting' ) || ! did_action( 'elementor/loaded' ) || ! class_exists( 'ElementorPro\Plugin' ) ) {
        add_action( 'admin_notices', function() {
            echo '<div class="notice notice-error"><p>This plugin requires ACF Pro and Elementor Pro to be installed and active.</p></div>';
        } );
        deactivate_plugins( plugin_basename( __FILE__ ) );
    }
}
add_action( 'admin_init', 'symp_conditional_plugin_dependency_check' );


// Add the ACF Repeater settings to Elementor widgets - use Elementor_ACF_Repeater_Settings class
$symp_arfe_elementor_settings = new Sympl_Elementor_ACF_Field_Settings();


add_action( 'elementor/widgets/register', function( $widgets_manager ) {
    require_once __DIR__ . '/widgets/arfe-repeater-carousel.php';
    $widgets_manager->register( new \SYMP_Repeater_For_Elementor\Widgets\SYMP_Repeater_Carousel() );
} );

add_action('elementor/frontend/container/before_render', 'symp_arfe_catch_output', 10, 1);
//add_action('elementor/frontend/container/before_render', 'arfe_handle_carousel', 10, 1);
add_action('elementor/frontend/column/before_render', 'symp_arfe_catch_output', 10, 1);
add_action('elementor/frontend/section/before_render', 'symp_arfe_catch_output', 10, 1);




function symp_arfe_catch_output( $section ) {
    // Catch output
    ob_start();
}

add_action('elementor/frontend/container/after_render', 'sympl_arfe_handle_wrapper', 10, 1);
add_action('elementor/frontend/column/after_render', 'sympl_arfe_handle_wrapper', 10, 1);
add_action('elementor/frontend/section/after_render', 'sympl_arfe_handle_wrapper', 10, 1);

// And then
function sympl_arfe_handle_wrapper( $section ) {
    // Collect output
    $content = ob_get_clean();

    // Alter the output anyway you want, in your case wrapping 
    // it with a classed div should be something like this
    // make sure to echo it
    	if($repeater_name = arfe_check_if_repeater_class_in_widget($section)) {
			echo symp_arfe_prepare_content_by_repeater($content, $repeater_name); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor-rendered HTML captured from the output buffer; repeater values are escaped in symp_arfe_replace_row().
	} else {
			echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor-rendered HTML captured from the output buffer; repeater values are escaped in symp_arfe_replace_row().
		}
}

function symp_arfe_prepare_content_by_repeater($content, $repeater_name) {
		$repeater = get_field($repeater_name);
		if(!is_array($repeater) || count($repeater) == 0) {
			return "";
		}

		$new_view = '';
		foreach($repeater as $row) {
			// Process the row to translate values
			$row = symp_arfe_process_repeater_row($row);

			$single_content = $content;
			$single_content = apply_filters('arfe_repeater_row_content', $single_content, $row); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- legacy public hook name kept for backward compatibility.
			$new_view = $new_view.''.$single_content;
		}
		return $new_view;
}

add_action('arfe_repeater_row_content', 'symp_arfe_repeater_row_content_fn', 10, 2);
function symp_arfe_repeater_row_content_fn ($single_content, $row)
{
    if (!is_array($row)) {
        return $single_content;
    }
    // Translate string values, then substitute every #placeholder with context-aware escaping.
    return symp_arfe_replace_row($single_content, symp_arfe_process_repeater_row($row));
}


/**
 * Check if TranslatePress is active
 *
 * @return bool True if TranslatePress is active, false otherwise
 */
function symp_arfe_is_translatepress_active() {
    return function_exists('trp_translate');
}

/**
 * Translate text if TranslatePress is active
 *
 * @param string $text Text to translate
 * @return string Translated text or original text if TranslatePress is not active
 */
function symp_arfe_translate_text($text) {
    if (symp_arfe_is_translatepress_active()) {
        return trp_translate($text, get_locale(), false);
    }
    return $text;
}

/**
 * Process a row of repeater data and translate values
 *
 * @param array $row The repeater row data
 * @return array The processed row with translated values
 */
function symp_arfe_process_repeater_row($row) {
    if (!is_array($row)) {
        return $row;
    }

    $processed_row = [];
    foreach ($row as $key => $value) {
        if (is_string($value)) {
            $processed_row[$key] = symp_arfe_translate_text($value);
        } else {
            $processed_row[$key] = $value;
        }
    }
    return $processed_row;
}

function symp_arfe_replace_content($content, $key, $value) {
    // Translate the value if it's a string and TranslatePress is active
    if (is_string($value)) {
        $value = symp_arfe_translate_text($value);
    }

    return symp_arfe_replace_row($content, array($key => $value));
}

/**
 * Attributes whose value is a URL. Values substituted into these are checked
 * for dangerous protocols (javascript:, data:, ...) after substitution.
 *
 * @return string[]
 */
function symp_arfe_url_attributes() {
    $attrs = array('href', 'src', 'action', 'formaction', 'poster', 'cite', 'data', 'xlink:href', 'background', 'longdesc', 'ping', 'codebase', 'manifest');
    return (array) apply_filters('symp_arfe_url_attributes', $attrs);
}

/**
 * HTML allowed inside repeater values that are placed in text context.
 * Defaults to the same list WordPress allows in post content (no <script>,
 * no event handlers, no <iframe>). Use the filter to extend it, e.g. to allow iframes.
 *
 * @return array
 */
function symp_arfe_allowed_html() {
    return (array) apply_filters('symp_arfe_allowed_html', wp_kses_allowed_html('post'));
}

/**
 * Coerce a repeater value to the string that will be substituted.
 * Scalars follow str_replace() coercion (false => '', true => '1').
 * Arrays/objects (sub-repeaters, image arrays) become '' instead of the literal "Array".
 *
 * @param mixed $value
 * @return string
 */
function symp_arfe_value_to_string($value) {
    if (is_string($value)) {
        return $value;
    }
    if (is_scalar($value)) {
        return (string) $value;
    }
    return '';
}

/**
 * Escape a raw repeater value for the HTML context it is being inserted into.
 *
 * Contexts: 'text' (between tags), 'attr' (quoted attribute value),
 * 'script' (inside <script>, only safe when the placeholder sits inside a JS string literal),
 * 'style' (inside <style>), 'comment' (inside <!-- -->).
 *
 * @param string $value   Raw value.
 * @param string $context One of the contexts above.
 * @param string $key     Sub-field name (for the filter).
 * @return string
 */
function symp_arfe_escape_value($value, $context, $key = '') {
    switch ($context) {
        case 'attr':
            $escaped = esc_attr($value);
            break;
        case 'script':
            // Safe inside a JS string literal of either quote style: numbers pass through,
            // everything else is JSON-string escaped (quotes, backslashes, <, >, & become \uXXXX).
            if (is_numeric($value)) {
                $escaped = (string) $value;
            } else {
                $escaped = wp_json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $escaped = is_string($escaped) ? substr($escaped, 1, -1) : '';
            }
            break;
        case 'style':
        case 'comment':
            $escaped = esc_html($value);
            break;
        case 'text':
        default:
            $escaped = wp_kses($value, symp_arfe_allowed_html());
            break;
    }

    /**
     * Filter the escaped value before it replaces a #placeholder.
     *
     * @param string $escaped The escaped value.
     * @param string $value   The raw value.
     * @param string $context 'text' | 'attr' | 'script' | 'style' | 'comment'.
     * @param string $key     The sub-field name.
     */
    return apply_filters('symp_arfe_escape_value', $escaped, $value, $context, $key);
}

/**
 * Replace every #key placeholder of a repeater row inside rendered HTML,
 * escaping each value according to where the placeholder sits.
 *
 * Placeholders are substituted in row order, exactly like the previous
 * str_replace() loop, but a value can no longer break out of the element,
 * attribute or script it was placed in (CVE-2026-10570).
 *
 * @param string $content Rendered HTML containing #placeholders.
 * @param array  $row     Repeater row: sub-field name => value.
 * @return string
 */
function symp_arfe_replace_row($content, $row) {
    if (!is_string($content) || $content === '' || !is_array($row) || empty($row) || strpos($content, '#') === false) {
        return $content;
    }

    $values = array();
    foreach ($row as $key => $value) {
        $values['#' . $key] = symp_arfe_value_to_string($value);
    }

    // Split into: comments, whole <script>/<style> blocks, tags, and text between them.
    $tokens = preg_split(
        '/(<!--.*?-->|<script\b[^>]*>.*?<\/script\s*>|<style\b[^>]*>.*?<\/style\s*>|<[^>]*>)/is',
        $content,
        -1,
        PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY
    );

    if ($tokens === false || preg_last_error() !== PREG_NO_ERROR) {
        // Could not tokenize: treat everything as text (safe fallback).
        $tokens = array($content);
    }

    $cache = array();
    $sub = function ($string, $context) use ($values, &$cache) {
        if (strpos($string, '#') === false) {
            return $string;
        }
        foreach ($values as $placeholder => $raw) {
            if (strpos($string, $placeholder) === false) {
                continue;
            }
            if (!isset($cache[$context][$placeholder])) {
                $cache[$context][$placeholder] = symp_arfe_escape_value($raw, $context, substr($placeholder, 1));
            }
            $string = str_replace($placeholder, $cache[$context][$placeholder], $string);
        }
        return $string;
    };

    $url_attributes = array_map('strtolower', symp_arfe_url_attributes());

    // Substitute only inside quoted attribute values of a single tag.
    $sub_tag = function ($tag) use ($sub, $url_attributes) {
        if (strpos($tag, '#') === false) {
            return $tag;
        }
        return preg_replace_callback(
            '/([^\s=\/<>"\'`]+)(\s*=\s*)("[^"]*"|\'[^\']*\')/s',
            function ($m) use ($sub, $url_attributes) {
                $name  = strtolower($m[1]);
                $quote = $m[3][0];
                $inner = substr($m[3], 1, -1);

                // Never substitute into event handlers or srcdoc (its value is parsed as HTML).
                if (strpos($name, 'on') === 0 || $name === 'srcdoc') {
                    return $m[0];
                }

                $new = $sub($inner, 'attr');
                if ($new === $inner) {
                    return $m[0];
                }

                if (in_array($name, $url_attributes, true)) {
                    // Check the whole resulting URL so a scheme cannot be assembled across the placeholder boundary.
                    $new = wp_kses_bad_protocol($new, wp_allowed_protocols());
                }

                return $m[1] . $m[2] . $quote . $new . $quote;
            },
            $tag
        );
    };

    $out = '';
    foreach ($tokens as $token) {
        if ($token[0] !== '<') {
            $out .= $sub($token, 'text');
        } elseif (substr($token, 0, 4) === '<!--') {
            $out .= $sub($token, 'comment');
        } elseif (preg_match('/^(<(script|style)\b[^>]*>)(.*)(<\/\2\s*>)$/is', $token, $m)) {
            $context = strtolower($m[2]) === 'script' ? 'script' : 'style';
            $out .= $sub_tag($m[1]) . $sub($m[3], $context) . $m[4];
        } else {
            $out .= $sub_tag($token);
        }
    }

    return $out;
}

function arfe_check_if_repeater_class_in_widget($widget) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- legacy public function name kept for backward compatibility.
    $classes = $widget->get_settings('_css_classes');

    if( empty($classes) ) {
        $classes = $widget->get_settings('css_classes');
    }

    //Check if there is a class name start with arfe_repeater_ - if so return the name of the repeater
    if (preg_match('/arfe_repeater_([A-Za-z0-9\-_]+)/', $classes, $matches)) {
        return $matches[1]; // Return the repeater name
    }

    //Legacy support for old class names
    //TODO: Remove this in the future
    if (preg_match('/repeater_([A-Za-z0-9\-_]+)/', $classes, $matches)) {
        // If the class name is found with the old format, fix it to the new format
        // Update the class name in the widget settings
        $elementor_data = get_post_meta( get_the_ID(), '_elementor_data', true );

        // Stringify the data
        $elementor_data = json_encode( $elementor_data, true );
        // Look for repeater_ in the data and replace it with 'arfe_repeater_'
        $elementor_data = preg_replace('/repeater_/', 'arfe_repeater_', $elementor_data, 1);

        // Update doesnt work with old versions elementor pages.
        // Update the post meta with the modified data
//        update_post_meta( get_the_ID(), '_elementor_data', json_decode($elementor_data) );

        return $matches[1];
    }



	return false;
}




//Handle print widget content from widget wrappers
add_action( 'elementor/frontend/widget/should_render', function( $should_render ) {
    ob_start();
    return $should_render;
});

add_action( 'elementor/frontend/widget/after_render', function( $widget ) {
    $widget_content_output = ob_get_clean();

    $repeater_name = arfe_check_if_repeater_class_in_widget($widget);
    // We handle the loop-carousel in the elementor/widget/render_content hook

    if($repeater_name && $widget->get_name() != "loop-carousel" && $widget->get_name() != "arfe_repeater_carousel") {
        // Special handling for accordion widget
        if($widget->get_name() == "accordion" || $widget->get_name() == "toggle") {
            echo symp_arfe_prepare_accordion_by_repeater($widget_content_output, $repeater_name); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor-rendered HTML captured from the output buffer; repeater values are escaped in symp_arfe_replace_row().
        } else if($widget->get_name() == "nested-accordion") {
            echo symp_arfe_prepare_nested_accordion_by_repeater($widget_content_output, $repeater_name); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor-rendered HTML captured from the output buffer; repeater values are escaped in symp_arfe_replace_row().
        } else {
            echo symp_arfe_prepare_content_by_repeater($widget_content_output, $repeater_name); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor-rendered HTML captured from the output buffer; repeater values are escaped in symp_arfe_replace_row().
        }
    } else {
        echo $widget_content_output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor-rendered HTML captured from the output buffer; repeater values are escaped in symp_arfe_replace_row().
    }
});


/**
 * Process accordion widget with repeater field
 * Instead of duplicating the entire accordion widget, this function adds tabs to the existing accordion
 */
function symp_arfe_prepare_accordion_by_repeater($content, $repeater_name) {
    $repeater = get_field($repeater_name);
    if(!is_array($repeater) || count($repeater) == 0) {
        return "";
    }



    // Create a DOMDocument to parse the HTML content
    $dom = new \DOMDocument();
    // Suppress warnings for HTML5 tags
    @$dom->loadHTML(mb_convert_encoding($content, 'HTML-ENTITIES', 'UTF-8'), LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    $xpath = new \DOMXPath($dom);

    // Find the main accordion container
    $accordion = $xpath->query('//div[contains(@class, "elementor-accordion")]')->item(0);

    if (!$accordion) {
        return $content; // Return original content if accordion not found
    }

    // Find the first accordion item to use as a template
    $template_item = $xpath->query('.//div[contains(@class, "elementor-accordion-item")]', $accordion)->item(0);

    if (!$template_item) {
        return $content; // Return original content if no accordion item found
    }

    // Find the title and content elements in the template item
    $title_wrapper = $xpath->query('.//*[contains(@class, "elementor-tab-title")]', $template_item)->item(0);
    $content_element = $xpath->query('.//*[contains(@class, "elementor-tab-content")]', $template_item)->item(0);

    // Extract base ID and tab count for generating unique IDs
    $base_id = '';
    $tab_count = 1;

    if ($title_wrapper && $title_wrapper->hasAttribute('id')) {
        $id_attr = $title_wrapper->getAttribute('id');
        // Parse ID like "elementor-tab-title-1231"
        if (preg_match('/elementor-tab-title-(\d+)(\d+)$/', $id_attr, $matches)) {
            $base_id = $matches[1]; // e.g., "123"
            $tab_count = intval($matches[2]); // e.g., "1"
        }
    }

    // Clone the template item for each repeater row
    $index = 0;
    foreach ($repeater as $row) {
        $new_item = $template_item->cloneNode(true);
        $index++;

        // Find elements that need unique IDs in the new item
        $new_title_wrapper = $xpath->query('.//*[contains(@class, "elementor-tab-title")]', $new_item)->item(0);
        $new_content_element = $xpath->query('.//*[contains(@class, "elementor-tab-content")]', $new_item)->item(0);
        $title_element = $xpath->query('.//a[contains(@class, "elementor-accordion-title")]', $new_item)->item(0);

        // Calculate new tab count
        $new_tab_count = $tab_count + $index;

        // Update IDs and attributes for the title wrapper
        if ($new_title_wrapper) {
            if ($new_title_wrapper->hasAttribute('id')) {
                $new_title_wrapper->setAttribute('id', 'elementor-tab-title-' . $base_id . $new_tab_count);
            }
            if ($new_title_wrapper->hasAttribute('data-tab')) {
                $new_title_wrapper->setAttribute('data-tab', $new_tab_count);
            }
            if ($new_title_wrapper->hasAttribute('aria-controls')) {
                $new_title_wrapper->setAttribute('aria-controls', 'elementor-tab-content-' . $base_id . $new_tab_count);
            }
        }

        // Update IDs and attributes for the content element
        if ($new_content_element) {
            if ($new_content_element->hasAttribute('id')) {
                $new_content_element->setAttribute('id', 'elementor-tab-content-' . $base_id . $new_tab_count);
            }
            if ($new_content_element->hasAttribute('data-tab')) {
                $new_content_element->setAttribute('data-tab', $new_tab_count);
            }
            if ($new_content_element->hasAttribute('aria-labelledby')) {
                $new_content_element->setAttribute('aria-labelledby', 'elementor-tab-title-' . $base_id . $new_tab_count);
            }
        }

        // Replace placeholders in title
        if ($title_element) {
            $title = $title_element->textContent;
            foreach ($row as $key => $value) {
                // Translate the value if it's a string
                if (is_string($value)) {
                    $value = symp_arfe_translate_text($value);
                }
                $title = str_replace("#" . $key, $value, $title);
            }
            $title_element->textContent = $title;
        }

        // Replace placeholders in content
        if ($new_content_element) {
            $content_html = $dom->saveHTML($new_content_element);

            // Replace placeholders in content HTML (context-aware escaping)
            $content_html = symp_arfe_replace_row($content_html, $row);

            // Update the content element's innerHTML
            $temp_dom = new \DOMDocument();
            @$temp_dom->loadHTML(mb_convert_encoding($content_html, 'HTML-ENTITIES', 'UTF-8'), LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
            $temp_content = $temp_dom->getElementsByTagName('div')->item(0);

            if ($temp_content) {
                // Import the node from temp_dom to our main dom
                $imported_content = $dom->importNode($temp_content, true);

                // Replace the old content with the new one
                if ($new_content_element->parentNode) {
                    $new_content_element->parentNode->replaceChild($imported_content, $new_content_element);
                }
            }
        }

        // Add the new item to the accordion
        $accordion->appendChild($new_item);
    }

    // Remove the template item (first item) as it was just used as a template
    $accordion->removeChild($template_item);

    // Get the modified HTML
    $html = $dom->saveHTML();

    return $html;
}

/**
 * Process nested-accordion widget with repeater field
 * Instead of duplicating the entire accordion widget, this function adds items to the existing nested-accordion
 */
function symp_arfe_prepare_nested_accordion_by_repeater($content, $repeater_name) {
    $repeater = get_field($repeater_name);
    if(!is_array($repeater) || count($repeater) == 0) {
        return "";
    }

    // Create a DOMDocument to parse the HTML content
    $dom = new \DOMDocument();
    // Suppress warnings for HTML5 tags
    @$dom->loadHTML(mb_convert_encoding($content, 'HTML-ENTITIES', 'UTF-8'), LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    $xpath = new \DOMXPath($dom);

    // Find the main accordion container
    $accordion = $xpath->query('//div[contains(@class, "e-n-accordion")]')->item(0);

    if (!$accordion) {
        return $content; // Return original content if accordion not found
    }

    // Find the first accordion item to use as a template
    $template_item = $xpath->query('.//details[contains(@class, "e-n-accordion-item")]', $accordion)->item(0);

    if (!$template_item) {
        return $content; // Return original content if no accordion item found
    }

    // Find the title and content elements in the template item
    $title_wrapper = $xpath->query('.//summary[contains(@class, "e-n-accordion-item-title")]', $template_item)->item(0);
    $title_text = $xpath->query('.//*[contains(@class, "e-n-accordion-item-title-text")]', $template_item)->item(0);
    $content_element = $xpath->query('.//div[@role="region"]', $template_item)->item(0);

    // Extract base ID for generating unique IDs
    $base_id = '';
    $item_count = 1;

    if ($template_item && $template_item->hasAttribute('id')) {
        $id_attr = $template_item->getAttribute('id');
        // Parse ID like "e-n-accordion-item-1440"
        if (preg_match('/e-n-accordion-item-(\d+)$/', $id_attr, $matches)) {
            $base_id = $matches[1]; // e.g., "1440"
        }
    }

    // Check if the template item has the open attribute
    $has_open_attr = $template_item->hasAttribute('open');

    // Clone the template item for each repeater row
    $index = 0;
    foreach ($repeater as $row) {
        $new_item = $template_item->cloneNode(true);
        $index++;

        // Generate a new unique ID for this item
        $new_item_id = 'e-n-accordion-item-' . ($base_id + $index);
        $new_item->setAttribute('id', $new_item_id);

        // Only keep the open attribute for the first item
        if ($has_open_attr) {
            if ($index > 1) {
                $new_item->removeAttribute('open');
            }
        }

        // Find elements that need unique IDs in the new item
        $new_title_wrapper = $xpath->query('.//summary[contains(@class, "e-n-accordion-item-title")]', $new_item)->item(0);
        $new_title_text = $xpath->query('.//*[contains(@class, "e-n-accordion-item-title-text")]', $new_item)->item(0);
        $new_content_element = $xpath->query('.//div[@role="region"]', $new_item)->item(0);

        // Update attributes for the title wrapper
        if ($new_title_wrapper) {
            $new_title_wrapper->setAttribute('aria-controls', $new_item_id);
            $new_title_wrapper->setAttribute('data-accordion-index', $item_count + $index);
        }

        // Update attributes for the content element
        if ($new_content_element) {
            $new_content_element->setAttribute('aria-labelledby', $new_item_id);
        }

        // Replace placeholders in title
        if ($new_title_text) {
            $title = $new_title_text->textContent;
            foreach ($row as $key => $value) {
                $title = str_replace("#" . $key, symp_arfe_translate_text($value), $title);
            }
            $new_title_text->textContent = $title;
        }

        // Replace placeholders in content
        if ($new_content_element) {
            $content_html = $dom->saveHTML($new_content_element);

            // Replace placeholders in content HTML (translated, context-aware escaping)
            $content_html = symp_arfe_replace_row($content_html, symp_arfe_process_repeater_row($row));

            // Update the content element's innerHTML
            $temp_dom = new \DOMDocument();
            @$temp_dom->loadHTML(mb_convert_encoding($content_html, 'HTML-ENTITIES', 'UTF-8'), LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
            $temp_content = $temp_dom->getElementsByTagName('div')->item(0);

            if ($temp_content) {
                // Import the node from temp_dom to our main dom
                $imported_content = $dom->importNode($temp_content, true);

                // Replace the old content with the new one
                if ($new_content_element->parentNode) {
                    $new_content_element->parentNode->replaceChild($imported_content, $new_content_element);
                }
            }
        }

        // Add the new item to the accordion
        $accordion->appendChild($new_item);
    }

    // Remove the template item (first item) as it was just used as a template
    $accordion->removeChild($template_item);

    // Get the modified HTML
    $html = $dom->saveHTML();

    return $html;
}
