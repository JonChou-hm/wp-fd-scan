<?php

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class SVGPlus_Sanitizer {

    /**
     * List of allowed SVG tags
     */
    public static function get_allowed_tags() {
        return array(
            // Structure
            'svg', 'g', 'defs', 'use', 'symbol', 'mask', 'clipPath',
            
            // Shapes
            'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
            
            // Text
            'text', 'tspan', 'textPath',
            
            // Other visual elements
            'image', 'title', 'desc',
            
            // Gradients and Patterns
            'linearGradient', 'radialGradient', 'stop', 'pattern',
            
            // Filters
            'filter', 'feBlend', 'feColorMatrix', 'feComponentTransfer',
            'feComposite', 'feConvolveMatrix', 'feDiffuseLighting',
            'feDisplacementMap', 'feDistantLight', 'feFlood', 'feFuncA',
            'feFuncB', 'feFuncG', 'feFuncR', 'feGaussianBlur', 'feImage',
            'feMerge', 'feMergeNode', 'feMorphology', 'feOffset',
            'fePointLight', 'feSpecularLighting', 'feSpotLight', 'feTile',
            'feTurbulence'
        );
    }

    /**
     * List of allowed SVG attributes
     */
    public static function get_allowed_attributes() {
        return array(
            // Core attributes
            'id', 'class', 'style', 'data-name',
            
            // Presentation attributes
            'fill', 'fill-rule', 'stroke', 'stroke-width', 'stroke-linecap',
            'stroke-linejoin', 'stroke-miterlimit', 'stroke-dasharray',
            'stroke-dashoffset', 'stroke-opacity', 'fill-opacity', 'opacity',
            'transform', 'offset', 'stop-color', 'stop-opacity',
            'xmlns', 'xmlns:xlink', 'xmlns:svg',

            // Gradient attributes
            'gradientUnits', 'gradientTransform', 'href', 'xlink:href',
            'x1', 'x2', 'y1', 'y2', 'cx', 'cy', 'r', 'fx', 'fy',
            
            // Dimension attributes
            'x', 'y', 'width', 'height', 'viewBox', 'preserveAspectRatio',
            
            // Path attributes
            'd', 'pathLength',
            
            // Text attributes
            'text-anchor', 'font-family', 'font-size', 'font-weight',
            'letter-spacing', 'word-spacing', 'text-decoration',
            
            // Filter attributes
            'filterUnits', 'primitiveUnits', 'in', 'in2', 'result',
            'stdDeviation', 'mode', 'operator', 'scale', 'values',
            'flood-color', 'flood-opacity'
        );
    }

    private $logger = null;

    public function __construct() {
        $this->logger = SVGPlus_Logger::get_instance();
    }

    /**
     * Sanitize SVG content
     */
    public function sanitize_svg($content) {
        try {
            $this->logger->log_message('Starting SVG sanitization');
            
            // Load the SVG content
            $dom = new DOMDocument();
            libxml_use_internal_errors(true);
            
            // Try to load the SVG content with LIBXML_NONET to prevent external entities
            $this->logger->log_message('Loading XML content');
            if (!$dom->loadXML($content, LIBXML_NONET)) {
                $this->logger->log_message('Failed to load XML content', 'ERROR');
                $this->logger->log_xml_errors();
                return false;
            }
            
            // Get the root SVG element
            $svg = $dom->getElementsByTagName('svg')->item(0);
            if (!$svg) {
                $this->logger->log_message('No SVG element found', 'ERROR');
                return false;
            }
            
            $this->logger->log_message('Found SVG element, checking namespaces');
            
            // Get allowed tags and attributes
            $allowed_tags = self::get_allowed_tags();
            $allowed_attrs = self::get_allowed_attributes();
            
            $this->logger->log_message('Cleaning SVG element');
            // Clean the SVG
            $this->clean_svg_element($svg, $allowed_tags, $allowed_attrs);
            
            // Ensure root SVG element has proper namespaces
            if (!$svg->hasAttribute('xmlns')) {
                $this->logger->log_message('Adding xmlns namespace');
                $svg->setAttribute('xmlns', 'http://www.w3.org/2000/svg');
            }
            if (strpos($dom->saveXML(), 'xlink:') !== false && !$svg->hasAttribute('xmlns:xlink')) {
                $this->logger->log_message('Adding xmlns:xlink namespace');
                $svg->setAttribute('xmlns:xlink', 'http://www.w3.org/1999/xlink');
            }
            
            // Return the cleaned SVG
            $result = $dom->saveXML($svg);
            $this->logger->log_message('SVG sanitization completed successfully');
            $this->logger->log_message('Final SVG size: ' . strlen($result) . ' bytes');
            return $result;
            
        } catch (Exception $e) {
            $this->logger->log_message('Error during sanitization: ' . $e->getMessage(), 'ERROR');
            return false;
        }
    }
    
    /**
     * Clean SVG element recursively
     */
    private function clean_svg_element($element, $allowed_tags, $allowed_attrs) {
        try {
            $children = array();
            foreach ($element->childNodes as $child) {
                if ($child->nodeType === XML_ELEMENT_NODE) {
                    $children[] = $child;
                }
            }
            
            foreach ($children as $child) {
                // Remove if tag not allowed
                if (!in_array($child->tagName, $allowed_tags)) {
                    $this->logger->log_message("Removing disallowed tag: {$child->tagName}", 'WARNING');
                    $element->removeChild($child);
                    continue;
                }
                
                // Clean attributes
                $attributes = array();
                foreach ($child->attributes as $attr) {
                    $attributes[] = $attr;
                }
                
                foreach ($attributes as $attr) {
                    if (!in_array($attr->name, $allowed_attrs)) {
                        $this->logger->log_message("Removing disallowed attribute: {$attr->name} from {$child->tagName}", 'WARNING');
                        $child->removeAttribute($attr->name);
                    }
                }
                
                // Clean child elements
                $this->clean_svg_element($child, $allowed_tags, $allowed_attrs);
            }
        } catch (Exception $e) {
            $this->logger->log_message('Error cleaning element: ' . $e->getMessage(), 'ERROR');
        }
    }

    /**
     * Sanitizes the uploaded SVG content.
     *
     * @param string $svg_content The raw SVG content.
     * @return string|false The sanitized SVG content or false on failure.
     */
    public static function sanitize_svg_content($svg_content) {
        if (empty($svg_content)) {
            return false;
        }

        // Load the SVG content into a DOMDocument
        $dom = new DOMDocument();
        $dom->preserveWhiteSpace = true;
        $dom->formatOutput = true;

        // Suppress warnings during loading
        libxml_use_internal_errors(true);
        if (!$dom->loadXML($svg_content, LIBXML_NOBLANKS | LIBXML_NONET)) {
            libxml_clear_errors();
            return false;
        }
        libxml_clear_errors();

        // Get all elements
        $allElements = $dom->getElementsByTagName('*');
        $allowed_tags = self::get_allowed_tags();
        $allowed_attributes = self::get_allowed_attributes();

        // Check each element
        for ($i = $allElements->length - 1; $i >= 0; $i--) {
            $element = $allElements->item($i);
            
            // Remove if not in allowed tags
            if (!in_array($element->tagName, $allowed_tags)) {
                $element->parentNode->removeChild($element);
                continue;
            }

            // Check attributes
            if ($element->hasAttributes()) {
                $attributes = $element->attributes;
                for ($j = $attributes->length - 1; $j >= 0; $j--) {
                    $attr = $attributes->item($j);
                    if (!in_array($attr->name, $allowed_attributes)) {
                        $element->removeAttributeNode($attr);
                    }
                }
            }
        }

        // Ensure root SVG element has proper namespaces
        $svg = $dom->getElementsByTagName('svg')->item(0);
        if ($svg) {
            if (!$svg->hasAttribute('xmlns')) {
                $svg->setAttribute('xmlns', 'http://www.w3.org/2000/svg');
            }
            if (strpos($dom->saveXML(), 'xlink:') !== false && !$svg->hasAttribute('xmlns:xlink')) {
                $svg->setAttribute('xmlns:xlink', 'http://www.w3.org/1999/xlink');
            }
        }

        // Convert back to XML string
        $clean = $dom->saveXML($dom->documentElement);

        // Add XML declaration if missing
        if (strpos($clean, '<?xml') === false) {
            $clean = '<?xml version="1.0" encoding="UTF-8" standalone="no"?>' . $clean;
        }

        return $clean;
    }
}