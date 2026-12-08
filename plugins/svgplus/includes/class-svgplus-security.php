<?php

if (!defined('ABSPATH')) {
    exit;
}

class SVGPlus_Security {
    /**
     * Known malicious patterns in SVG files
     */
    private static $malicious_patterns = [
        // Script injection patterns
        '/<script[\s\S]*?>[\s\S]*?<\/script>/i',
        '/(javascript|eval|alert|prompt|cookie|document|window)\s*:/i',
        '/on\w+\s*=\s*["\'][^"\']*["\']/',
        
        // External resource patterns
        '/<\s*iframe/i',
        '/<\s*embed/i',
        '/<\s*object/i',
        
        // Data URI patterns that might contain malicious content
        '/data:\s*text\/html/i',
        '/data:\s*text\/javascript/i',
        
        // PHP code injection patterns
        '/<\?php/i',
        '/<\?=/i',
        
        // Remote file inclusion patterns
        '/xlink:href\s*=\s*["\'](?!#)[^"\']*["\']/',
        '/href\s*=\s*["\'](?!#)[^"\']*["\']/'
    ];

    /**
     * Maximum allowed SVG file size in bytes (default: 1MB)
     */
    private static $max_svg_size = 1048576;

    /**
     * Initialize security features
     */
    public static function init() {
        // Add filters for security checks
        add_filter('svgplus_pre_sanitize', [__CLASS__, 'check_file_size'], 10, 1);
        add_filter('svgplus_pre_sanitize', [__CLASS__, 'detect_malware'], 20, 1);
        add_filter('svgplus_post_sanitize', [__CLASS__, 'strip_metadata'], 10, 1);
        add_filter('svgplus_post_sanitize', [__CLASS__, 'validate_namespaces'], 20, 1);
    }

    /**
     * Check if file size is within allowed limits
     * 
     * @param array $file File data array
     * @return array|WP_Error File data array or WP_Error on failure
     */
    public static function check_file_size($file) {
        if (!isset($file['tmp_name'])) {
            return new WP_Error('invalid_file', __('Invalid file data.', 'svgplus'));
        }

        $size = filesize($file['tmp_name']);
        if ($size > self::$max_svg_size) {
            return new WP_Error(
                'file_too_large',
                sprintf(
                    __('SVG file size (%1$s) exceeds the maximum allowed size (%2$s).', 'svgplus'),
                    size_format($size),
                    size_format(self::$max_svg_size)
                )
            );
        }

        return $file;
    }

    /**
     * Detect potential malware in SVG content
     * 
     * @param array $file File data array
     * @return array|WP_Error File data array or WP_Error on failure
     */
    public static function detect_malware($file) {
        if (!isset($file['tmp_name'])) {
            return new WP_Error('invalid_file', __('Invalid file data.', 'svgplus'));
        }

        $content = file_get_contents($file['tmp_name']);
        if ($content === false) {
            return new WP_Error('read_error', __('Unable to read SVG file.', 'svgplus'));
        }

        foreach (self::$malicious_patterns as $pattern) {
            if (preg_match($pattern, $content)) {
                return new WP_Error(
                    'malicious_content',
                    __('Potential security threat detected in SVG file. The file contains potentially malicious content.', 'svgplus')
                );
            }
        }

        return $file;
    }

    /**
     * Strip metadata from SVG content
     * 
     * @param string $content SVG content
     * @return string Cleaned SVG content
     */
    public static function strip_metadata($content) {
        // Remove metadata tags while preserving essential elements
        $content = preg_replace('/<metadata(?!\s+id="gradient)[\s\S]*?<\/metadata>/i', '', $content);
        
        // Remove comments except those containing gradient information
        $content = preg_replace('/<!--(?!.*gradient)[\s\S]*?-->/i', '', $content);
        
        // Preserve whitespace in gradient definitions
        $content = preg_replace('/(?<!gradient)>\s+</s', '><', $content);
        
        return $content;
    }

    /**
     * Validate SVG namespaces
     * 
     * @param string $content SVG content
     * @return string|WP_Error Validated SVG content or WP_Error on failure
     */
    public static function validate_namespaces($content) {
        // Required SVG namespace
        $required_ns = 'http://www.w3.org/2000/svg';
        
        // Check if SVG namespace is present
        if (!preg_match('/xmlns\s*=\s*["\']' . preg_quote($required_ns, '/') . '["\']/', $content)) {
            // Add SVG namespace if missing
            $content = preg_replace('/<svg/', '<svg xmlns="' . $required_ns . '"', $content);
        }

        // Allowed namespaces
        $allowed_ns = [
            'http://www.w3.org/2000/svg',
            'http://www.w3.org/1999/xlink',  // Required for gradients
            'http://www.w3.org/XML/1998/namespace'
        ];

        // Remove any namespaces not in the allowed list
        if (preg_match_all('/xmlns:[a-z]+\s*=\s*["\']([^"\']+)["\']/', $content, $matches)) {
            foreach ($matches[1] as $index => $ns) {
                if (!in_array($ns, $allowed_ns)) {
                    $content = str_replace($matches[0][$index], '', $content);
                }
            }
        }

        // Ensure xlink namespace is present for gradients
        if (strpos($content, 'xlink:href') !== false && !preg_match('/xmlns:xlink\s*=/', $content)) {
            $content = preg_replace('/<svg/', '<svg xmlns:xlink="http://www.w3.org/1999/xlink"', $content);
        }

        return $content;
    }

    /**
     * Set maximum allowed SVG file size
     * 
     * @param int $size Size in bytes
     */
    public static function set_max_file_size($size) {
        self::$max_svg_size = (int) $size;
    }

    /**
     * Add custom malicious pattern
     * 
     * @param string $pattern Regular expression pattern
     */
    public static function add_malicious_pattern($pattern) {
        self::$malicious_patterns[] = $pattern;
    }
}
