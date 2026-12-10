<?php
namespace LSDPACCON;

class Base
{
    const PTYPE_INQUIRY = 'listdom-connect';

    public function include_html_file($file = '', $args = [])
    {
        // File is empty
        if (!trim($file)) return esc_html__('HTML file is empty.', 'listdom-connect');

        // Core File
        $path = dirname(__FILE__) . '/../html/' . ltrim($file, '/');

        // Apply Filter
        $path = apply_filters('lsdaddcon_include_html_file', $path, $file, $args);

        // File does not exist
        if (!file_exists($path)) return esc_html__('HTML file does not exist! Check the file path.', 'listdom-connect');

        // Return the File Path
        if (isset($args['return_path']) && $args['return_path']) return $path;

        // Parameters passed
        if (isset($args['parameters']) && is_array($args['parameters']) && count($args['parameters'])) extract($args['parameters']);

        // Start buffering
        ob_start();

        // Include Once
        if (isset($args['include_once']) && $args['include_once']) include_once $path;
        else include $path;

        // Get Buffer
        $output = ob_get_clean();

        // Return the file output
        if (isset($args['return_output']) && $args['return_output']) return $output;

        // Print the output
        echo $output;
        return '';
    }

    public function template($tpl, $override = true)
    {
        $path = dirname(__FILE__) . '/../templates/' . ltrim($tpl, '/');

        if ($override)
        {
            // Main Theme
            $theme = get_template_directory();
            $theme_path = $theme . '/listdom-connect/' . ltrim($tpl, '/');

            if (is_file($theme_path)) $path = $theme_path;

            // Child Theme
            if (is_child_theme())
            {
                $child_theme = get_stylesheet_directory();
                $child_theme_path = $child_theme . '/listdom-connect/' . ltrim($tpl, '/');

                if (is_file($child_theme_path)) $path = $child_theme_path;
            }
        }

        // Apply Filter
        return apply_filters('lsd_template', $path, $tpl, $override);
    }

    public function response(array $response)
    {
        echo wp_json_encode($response, JSON_NUMERIC_CHECK);
        exit;
    }
}
