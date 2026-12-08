<?php

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class SVGPlus_Upload {
    private static $sanitizer = null;
    private static $logger = null;

    /**
     * Initialize the upload handler
     */
    public static function init() {
        // Initialize security features
        SVGPlus_Security::init();

        // Initialize logger
        self::$logger = SVGPlus_Logger::get_instance();
        self::$logger->log_message('SVGPlus Upload Handler Initialized');

        $options = get_option('svgplus_settings');
        $is_svg_enabled = isset($options['enable_svg_support']) ? $options['enable_svg_support'] : 0;

        if ($is_svg_enabled) {
            // Register SVG block
            add_action('init', array(__CLASS__, 'register_svg_block'));

            add_filter('upload_mimes', array(__CLASS__, 'add_svg_mime_type'));
            add_filter('wp_check_filetype_and_ext', array(__CLASS__, 'fix_mime_type_svg'), 10, 4);
            add_filter('wp_handle_upload_prefilter', array(__CLASS__, 'handle_upload_prefilter'));
            add_filter('wp_prepare_attachment_for_js', array(__CLASS__, 'fix_admin_preview'), 10, 3);
            add_filter('wp_get_attachment_image_src', array(__CLASS__, 'fix_thumbnail_display'), 10, 4);
            
            // Add filters for alt text handling
            add_filter('post_thumbnail_html', array(__CLASS__, 'filter_post_thumbnail_html'), 10, 5);
            add_filter('the_content', array(__CLASS__, 'filter_content_images'), 10, 1);
            add_filter('wp_get_attachment_image_attributes', array(__CLASS__, 'filter_image_attributes'), 10, 2);
            
            // Add media editor support
            add_filter('image_send_to_editor', array(__CLASS__, 'svg_media_send_to_editor'), 10, 8);
            add_filter('wp_ajax_image-editor', array(__CLASS__, 'svg_media_editor_response'), 1);
            add_filter('wp_get_attachment_metadata', array(__CLASS__, 'svg_get_attachment_metadata'), 10, 2);
            add_filter('wp_generate_attachment_metadata', array(__CLASS__, 'svg_generate_metadata'), 10, 2);

            // Bypass image processing for SVGs
            add_filter('wp_image_editors', array(__CLASS__, 'disable_svg_image_editors'));

            self::$logger->log_message('SVG support enabled and filters registered');
        } else {
            self::$logger->log_message('SVG support is disabled');
        }
    }

    /**
     * Add SVG mime type to allowed upload types
     */
    public static function add_svg_mime_type($mimes) {
        try {
            self::$logger->log_message('Adding SVG mime type to allowed types');
            $mimes['svg'] = 'image/svg+xml';
            return $mimes;
        } catch (Exception $e) {
            self::$logger->log_message('Error adding mime type: ' . $e->getMessage(), 'ERROR');
            return $mimes;
        }
    }

    /**
     * Fix mime type for SVG files
     */
    public static function fix_mime_type_svg($data, $file, $filename, $mimes) {
        try {
            self::$logger->log_message("Checking mime type for file: $filename");
            self::$logger->log_array($data, 'Current data: ');
            
            $ext = isset($data['ext']) ? $data['ext'] : '';
            if (strlen($ext) < 1) {
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            }
            
            if ($ext === 'svg') {
                self::$logger->log_message('File is SVG, checking content');
                
                // Check file content
                $content = file_get_contents($file);
                if ($content && strpos($content, '<svg') !== false) {
                    self::$logger->log_message('Valid SVG content found');
                    $data['type'] = 'image/svg+xml';
                    $data['ext'] = 'svg';
                } else {
                    self::$logger->log_message('Invalid SVG content', 'WARNING');
                    self::$logger->log_message('File content: ' . substr($content, 0, 100) . '...', 'DEBUG');
                    $data['type'] = false;
                    $data['ext'] = false;
                }
            }
            
            self::$logger->log_array($data, 'Final data: ');
            return $data;
            
        } catch (Exception $e) {
            self::$logger->log_message('Error in mime type check: ' . $e->getMessage(), 'ERROR');
            return $data;
        }
    }

    /**
     * Handle SVG upload and sanitization
     */
    public static function handle_upload_prefilter($file) {
        try {
            self::$logger->log_message("Processing upload: {$file['name']}");
            self::$logger->log_array($file, 'Upload data: ');
            
            // Check if this is an SVG upload
            if (!in_array($file['type'], array('image/svg+xml', 'image/svg'))) {
                self::$logger->log_message("Not an SVG file: {$file['type']}", 'DEBUG');
                return $file;
            }

            // Read file content
            $content = file_get_contents($file['tmp_name']);
            if ($content === false) {
                self::$logger->log_message("Could not read file: {$file['tmp_name']}", 'ERROR');
                $file['error'] = __('Could not read SVG file.', 'svgplus');
                return $file;
            }

            self::$logger->log_message('File content length: ' . strlen($content));
            self::$logger->log_message('First 100 bytes: ' . substr($content, 0, 100));

            // Quick validation check
            if (strpos($content, '<svg') === false) {
                self::$logger->log_message('No SVG tag found in file', 'ERROR');
                $file['error'] = __('Invalid SVG file format.', 'svgplus');
                return $file;
            }

            // Initialize sanitizer if needed
            if (self::$sanitizer === null) {
                self::$sanitizer = new SVGPlus_Sanitizer();
            }

            // Sanitize SVG content
            $sanitized = self::$sanitizer->sanitize_svg($content);
            if ($sanitized === false) {
                self::$logger->log_message('SVG sanitization failed', 'ERROR');
                $file['error'] = __('Invalid SVG file format.', 'svgplus');
                return $file;
            }

            self::$logger->log_message('Sanitized content length: ' . strlen($sanitized));

            // Write sanitized content back to file
            if (file_put_contents($file['tmp_name'], $sanitized) === false) {
                self::$logger->log_message('Could not write sanitized content', 'ERROR');
                $file['error'] = __('Could not write sanitized SVG file.', 'svgplus');
                return $file;
            }

            // Add a filter to prevent WordPress from trying to create image subsizes
            add_filter('wp_image_editors', function($editors) use ($file) {
                if (in_array($file['type'], array('image/svg+xml', 'image/svg'))) {
                    self::$logger->log_message('Disabled image editors for SVG');
                    return array();
                }
                return $editors;
            });

            self::$logger->log_message("Successfully processed SVG: {$file['name']}");
            return $file;

        } catch (Exception $e) {
            self::$logger->log_message('Error processing SVG: ' . $e->getMessage(), 'ERROR');
            $file['error'] = __('Error processing SVG file: ', 'svgplus') . $e->getMessage();
            return $file;
        }
    }

    /**
     * Fix SVG preview in media library
     */
    public static function fix_admin_preview($response, $attachment, $meta) {
        if ($response['mime'] === 'image/svg+xml') {
            $svg_path = get_attached_file($attachment->ID);
            
            if (!file_exists($svg_path)) {
                return $response;
            }

            try {
                $dimensions = self::get_svg_dimensions($svg_path);
                
                if ($dimensions) {
                    // Get original dimensions
                    $original_width = $dimensions['width'];
                    $original_height = $dimensions['height'];
                    $aspect_ratio = $original_width / $original_height;
                    
                    // Get current dimensions (if being resized)
                    $width = isset($_POST['width']) ? intval($_POST['width']) : $original_width;
                    $height = isset($_POST['height']) ? intval($_POST['height']) : $original_height;
                    
                    // If width is being changed, adjust height to maintain aspect ratio
                    if (isset($_POST['width']) && !isset($_POST['height'])) {
                        $height = round($width / $aspect_ratio);
                    }
                    // If height is being changed, adjust width to maintain aspect ratio
                    else if (!isset($_POST['width']) && isset($_POST['height'])) {
                        $width = round($height * $aspect_ratio);
                    }
                    
                    // Update response with new dimensions
                    $response['width'] = $width;
                    $response['height'] = $height;
                    
                    // For SVGs, we don't need multiple sizes
                    $response['sizes'] = array(
                        'full' => array(
                            'url' => $response['url'],
                            'width' => $width,
                            'height' => $height,
                            'orientation' => $width >= $height ? 'landscape' : 'portrait'
                        )
                    );
                    
                    // Add SVG-specific metadata
                    $response['svgplus'] = array(
                        'originalWidth' => $original_width,
                        'originalHeight' => $original_height,
                        'aspectRatio' => $aspect_ratio,
                        'preserveAspectRatio' => true
                    );
                    
                    // Add custom CSS class for SVG handling
                    $response['classes'] = isset($response['classes']) ? $response['classes'] . ' svgplus-widget' : 'svgplus-widget';
                }
            } catch (Exception $e) {
                // Log error but don't break the upload
                self::$logger->log_message('Error processing SVG preview: ' . $e->getMessage(), 'ERROR');
            }
        }
        return $response;
    }

    /**
     * Get SVG dimensions from file
     */
    private static function get_svg_dimensions($file_path) {
        if (!file_exists($file_path)) {
            return false;
        }

        $svg = file_get_contents($file_path);
        if (!$svg) {
            return false;
        }

        $dimensions = array('width' => null, 'height' => null);

        // Create new DOMDocument instance
        $xml = new DOMDocument();
        
        // Disable errors temporarily
        $internal_errors = libxml_use_internal_errors(true);
        
        // Load SVG content
        if ($xml->loadXML($svg)) {
            $svg_element = $xml->documentElement;
            
            // Get width and height attributes
            $width = $svg_element->getAttribute('width');
            $height = $svg_element->getAttribute('height');
            
            // If width/height are percentages or missing, try viewBox
            if (empty($width) || empty($height) || strpos($width, '%') !== false || strpos($height, '%') !== false) {
                $viewBox = $svg_element->getAttribute('viewBox');
                if ($viewBox) {
                    $viewBoxValues = preg_split('/[\s,]+/', trim($viewBox));
                    if (count($viewBoxValues) === 4) {
                        $width = $viewBoxValues[2];
                        $height = $viewBoxValues[3];
                    }
                }
            }
            
            // Convert to numeric values
            $width = $width ? floatval($width) : 150;  // Default width if not specified
            $height = $height ? floatval($height) : 150;  // Default height if not specified
            
            // Ensure minimum dimensions
            $width = max(50, $width);
            $height = max(50, $height);
            
            $dimensions['width'] = round($width);
            $dimensions['height'] = round($height);
        }
        
        // Restore error handling
        libxml_use_internal_errors($internal_errors);

        return $dimensions;
    }

    /**
     * Fix SVG thumbnail display
     */
    public static function fix_thumbnail_display($image, $attachment_id, $size, $icon) {
        if (get_post_mime_type($attachment_id) === 'image/svg+xml') {
            $image[0] = wp_get_attachment_url($attachment_id);
        }
        return $image;
    }

    /**
     * Filter post thumbnail HTML for SVG images
     */
    public static function filter_post_thumbnail_html($html, $post_id, $post_thumbnail_id, $size, $attr) {
        if (get_post_mime_type($post_thumbnail_id) === 'image/svg+xml') {
            $attr = wp_parse_args($attr, array());
            $url = wp_get_attachment_url($post_thumbnail_id);
            $html = sprintf(
                '<img src="%s" %s>',
                esc_url($url),
                self::build_attributes($attr)
            );
        }
        return $html;
    }

    /**
     * Filter content images for SVG
     */
    public static function filter_content_images($content) {
        if (!has_blocks($content)) {
            return $content;
        }
        return $content;
    }

    /**
     * Filter image attributes for SVG
     */
    public static function filter_image_attributes($attr, $attachment) {
        if (get_post_mime_type($attachment->ID) === 'image/svg+xml') {
            $attr['class'] = isset($attr['class']) ? $attr['class'] . ' svg-image' : 'svg-image';
        }
        return $attr;
    }

    /**
     * Handle SVG in media editor
     */
    public static function svg_media_editor_response() {
        if (isset($_POST['postid'])) {
            $post_id = intval($_POST['postid']);
            if (get_post_mime_type($post_id) === 'image/svg+xml') {
                wp_send_json_error(array(
                    'message' => __('SVG files cannot be edited directly in WordPress. Please use an SVG editor.', 'svgplus')
                ));
            }
        }
    }

    /**
     * Handle SVG metadata generation
     */
    public static function svg_generate_metadata($metadata, $attachment_id) {
        if (get_post_mime_type($attachment_id) === 'image/svg+xml') {
            $svg_path = get_attached_file($attachment_id);
            $dimensions = self::get_svg_dimensions($svg_path);
            
            if ($dimensions) {
                $metadata = array(
                    'width' => $dimensions['width'],
                    'height' => $dimensions['height'],
                    'file' => _wp_relative_upload_path($svg_path),
                    'filesize' => filesize($svg_path),
                    'sizes' => array(),
                    'svg' => true
                );
            }
        }
        return $metadata;
    }

    /**
     * Get SVG metadata for existing attachments
     */
    public static function svg_get_attachment_metadata($data, $attachment_id) {
        if (get_post_mime_type($attachment_id) === 'image/svg+xml') {
            if (empty($data)) {
                $data = self::svg_generate_metadata(array(), $attachment_id);
            }
            // Ensure we have the filesize
            if (empty($data['filesize'])) {
                $file = get_attached_file($attachment_id);
                if (file_exists($file)) {
                    $data['filesize'] = filesize($file);
                }
            }
        }
        return $data;
    }

    /**
     * Handle SVG in media send to editor
     */
    public static function svg_media_send_to_editor($html, $id, $caption, $title, $align, $url, $size, $alt) {
        if (get_post_mime_type($id) === 'image/svg+xml') {
            $dimensions = self::get_svg_dimensions(get_attached_file($id));
            if ($dimensions) {
                // Get the original aspect ratio
                $aspect_ratio = $dimensions['width'] / $dimensions['height'];
                
                // Get current dimensions
                $width = isset($_POST['width']) ? intval($_POST['width']) : $dimensions['width'];
                $height = isset($_POST['height']) ? intval($_POST['height']) : $dimensions['height'];
                
                // Maintain aspect ratio
                if (isset($_POST['width']) && !isset($_POST['height'])) {
                    $height = round($width / $aspect_ratio);
                } elseif (!isset($_POST['width']) && isset($_POST['height'])) {
                    $width = round($height * $aspect_ratio);
                }
                
                // Build attributes array
                $attributes = array(
                    'src' => $url,
                    'alt' => $alt,
                    'width' => $width,
                    'height' => $height,
                    'class' => 'svgplus-widget' . ($align ? " align$align" : ''),
                    'preserveAspectRatio' => 'xMidYMid meet'
                );
                
                // Create new HTML with proper attributes
                $html = sprintf(
                    '<img %s />',
                    self::build_attributes($attributes)
                );
                
                // Handle caption if present
                if ($caption) {
                    $html = "[caption id='attachment_$id' align='align$align' width='{$width}']" . $html . ' ' . $caption . '[/caption]';
                }
            }
        }
        return $html;
    }

    /**
     * Build HTML attributes string
     */
    private static function build_attributes($attributes) {
        $html = '';
        foreach ($attributes as $name => $value) {
            if ($value === true) {
                $html .= ' ' . $name;
            } elseif ($value !== false && $value !== '') {
                $html .= sprintf(' %s="%s"', $name, esc_attr($value));
            }
        }
        return $html;
    }

    /**
     * Disable image editors for SVG files
     */
    public static function disable_svg_image_editors($editors) {
        // Get the current file being processed
        $current_filter = current_filter();
        
        if ($current_filter === 'wp_image_editors') {
            // Check if we're processing an SVG file
            if (isset($_REQUEST['post_id'])) {
                $post_id = intval($_REQUEST['post_id']);
                if (get_post_mime_type($post_id) === 'image/svg+xml') {
                    return array();
                }
            }
            
            // Check file extension in upload if available
            if (isset($_FILES['async-upload']['name'])) {
                if (preg_match('/\.svg$/i', $_FILES['async-upload']['name'])) {
                    return array();
                }
            }
        }
        
        return $editors;
    }

    /**
     * Register SVG block
     */
    public static function register_svg_block() {
        register_block_type(plugin_dir_path(SVGPLUS_FILE) . 'blocks/svg-block/block.json');
    }
}
