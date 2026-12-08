<?php

/**
 * JavaScript Code Generator
 *
 * Generates JavaScript code from parsed Twig AST for static block rendering.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */
namespace WPBitsBlockStudio;

use WPBitsBlockStudio\Traits\Singleton;
// Exit if accessed directly.
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * JavaScript Code Generator class
 *
 * Generates JavaScript code from parsed Twig AST, handling WordPress-specific
 * integrations and optimizing generated code for performance.
 *
 * @since 1.0.0
 */
class JavaScript_Code_Generator {
    use Singleton;
    /**
     * WordPress filter mappings for JavaScript equivalents.
     *
     * @var array
     */
    private $filter_mappings = array(
        'esc_html'          => null,
        'esc_attr'          => null,
        'esc_url'           => null,
        'esc_js'            => null,
        'wp_kses'           => null,
        'escape'            => null,
        'length'            => '((() || []).length)',
        'upper'             => '.toUpperCase()',
        'lower'             => '.toLowerCase()',
        'trim'              => '.trim()',
        'capitalize'        => '.charAt(0).toUpperCase() + .slice(1).toLowerCase()',
        'title'             => '.replace(/\\w\\S*/g, (txt) => txt.charAt(0).toUpperCase() + txt.substr(1).toLowerCase())',
        'default'           => '||',
        'first'             => '[0]',
        'last'              => '.slice(-1)[0]',
        'keys'              => 'Object.keys',
        'values'            => 'Object.values',
        'date'              => 'new Date().toLocaleDateString()',
        'number_format'     => '.toLocaleString()',
        'round'             => 'Math.round',
        'floor'             => 'Math.floor',
        'ceil'              => 'Math.ceil',
        'url_encode'        => 'encodeURIComponent',
        'url_decode'        => 'decodeURIComponent',
        'json_encode'       => 'JSON.stringify',
        'wp_trim_words'     => 'wp.trimWords',
        'wp_strip_all_tags' => 'wp.stripAllTags',
        'sanitize_title'    => 'wp.sanitizeTitle',
        'sanitize_key'      => 'wp.sanitizeKey',
    );

    /**
     * Debug mode flag.
     *
     * @var bool
     */
    private $debug_mode = false;

    /**
     * Error context for detailed reporting.
     *
     * @var array
     */
    private $error_context = array();

    /**
     * Initialize the class.
     */
    protected function init() {
        $this->debug_mode = defined( 'WP_DEBUG' ) && WP_DEBUG;
    }

    /**
     * Generate JavaScript save function from AST.
     *
     * @param array $ast Abstract Syntax Tree.
     * @param array $attributes_schema Block attributes schema.
     * @param array $block_config Block configuration including supports.
     * @return array Array with 'success', 'code', and optional 'error' keys.
     */
    public function generate_save_function(
        $ast,
        $attributes_schema,
        $block_config = array(),
        $is_edit = false
    ) {
        // Initialize error context
        $this->error_context = array(
            'ast_nodes_count'   => count( $ast['nodes'] ?? array() ),
            'attributes_count'  => count( $attributes_schema ),
            'block_config_keys' => array_keys( $block_config ),
            'timestamp'         => current_time( 'mysql' ),
        );
        try {
            $this->log_debug( 'Starting JavaScript generation', array(
                'ast_type'    => $ast['type'] ?? 'unknown',
                'nodes_count' => count( $ast['nodes'] ?? array() ),
                'attributes'  => array_keys( $attributes_schema ),
            ) );
            // Validate AST structure
            $ast_validation = $this->validate_ast_structure( $ast );
            if ( !$ast_validation['valid'] ) {
                return array(
                    'success' => false,
                    'error'   => $this->create_detailed_error( 'Invalid AST structure', $ast_validation['error'], array(
                        'step' => 'ast_validation',
                    ) ),
                );
            }
            $context = array(
                'attributes'   => $attributes_schema,
                'variables'    => $this->extract_variables_from_schema( $attributes_schema ),
                'filters'      => $this->filter_mappings,
                'functions'    => array(),
                'security'     => array(),
                'block_config' => $block_config,
            );
            // Generate JavaScript code from AST
            $js_elements = $this->generate_from_ast( $ast, $context );
            $this->log_debug( 'AST converted to JavaScript elements', array(
                'elements_length' => strlen( $js_elements ),
            ) );
            // Wrap in function structure with WordPress integration variables
            $js_code = $this->wrap_in_function_with_wordpress_context( $js_elements, $block_config, $is_edit );
            // Validate generated JavaScript
            $js_validation = $this->validate_generated_javascript( $js_code );
            if ( !$js_validation['valid'] ) {
                // Log the failed code for debugging
                Debug_Logger::log( "[JS Gen Error] Validation failed for code:\n" . $js_code );
                return array(
                    'success' => false,
                    'error'   => $this->create_detailed_error( 'Generated JavaScript validation failed', $js_validation['error'], array(
                        'step'                   => 'js_validation',
                        'generated_code_preview' => substr( $js_code, 0, 500 ) . '...',
                    ) ),
                );
            }
            // Optimize generated code
            $optimized_code = $this->optimize_code( $js_code );
            $this->log_debug( 'JavaScript generation completed successfully', array(
                'final_code_length' => strlen( $optimized_code ),
            ) );
            return array(
                'success' => true,
                'code'    => $optimized_code,
            );
        } catch ( \Exception $e ) {
            return array(
                'success' => false,
                'error'   => $this->create_detailed_error( 'JavaScript generation failed with exception', $e->getMessage(), array(
                    'step'           => 'exception_handling',
                    'exception_type' => get_class( $e ),
                    'file'           => $e->getFile(),
                    'line'           => $e->getLine(),
                    'trace'          => ( $this->debug_mode ? $e->getTraceAsString() : 'Enable WP_DEBUG for full trace' ),
                ) ),
            );
        }
    }

    /**
     * Generate JavaScript code from AST.
     *
     * @param array $ast Abstract Syntax Tree.
     * @param array $context Generation context.
     * @return string JavaScript code.
     */
    public function generate_from_ast( $ast, $context ) {
        // Reconstruct template with string markers for robust HTML parsing
        $html = $this->reconstruct_template_from_ast( $ast, $context );
        // Parse reconstructed HTML to React elements using DOMDocument
        return $this->convert_complete_html_to_react( $html, $context );
    }

    /**
     * Reconstruct the complete template from AST nodes.
     *
     * @param array $ast AST structure.
     * @param array $context Generation context.
     * @return string Complete HTML template with variable placeholders.
     */
    private function reconstruct_template_from_ast( $ast, $context ) {
        $template_parts = array();
        // Handle both formats: array with 'nodes' key or direct array of nodes
        if ( isset( $ast['nodes'] ) ) {
            $nodes = $ast['nodes'];
        } elseif ( is_array( $ast ) && !isset( $ast['type'] ) ) {
            // Direct array of nodes
            $nodes = $ast;
        } elseif ( is_array( $ast ) && isset( $ast['type'] ) ) {
            // Single node, wrap in array
            $nodes = array($ast);
        } else {
            $nodes = array();
        }
        foreach ( $nodes as $node ) {
            switch ( $node['type'] ?? '' ) {
                case 'html':
                    $template_parts[] = $node['content'] ?? '';
                    break;
                case 'variable':
                    $name = $node['name'] ?? '';
                    $filters = '';
                    if ( !empty( $node['filters'] ) ) {
                        // Serialize filters with their parameters
                        $filter_strings = array();
                        foreach ( $node['filters'] as $filter ) {
                            if ( is_array( $filter ) && isset( $filter['name'] ) ) {
                                // Filter with parameters - encode as JSON
                                $filter_strings[] = base64_encode( wp_json_encode( $filter ) );
                            } else {
                                // Simple filter name
                                $filter_strings[] = $filter;
                            }
                        }
                        $filters = implode( '|', $filter_strings );
                    }
                    $template_parts[] = "[[[WPBS_VAR:::{$name}:::{$filters}]]]";
                    break;
                case 'conditional':
                    $cond = $this->safe_encode_marker_data( $node['condition'] ?? array(
                        'type'  => 'literal',
                        'value' => true,
                    ) );
                    $then = $this->reconstruct_template_from_ast( $node['then'] ?? array(), $context );
                    $else = ( !empty( $node['else'] ) ? $this->reconstruct_template_from_ast( $node['else'], $context ) : '' );
                    $then_enc = $this->safe_encode_marker_data( $then );
                    $else_enc = $this->safe_encode_marker_data( $else );
                    $template_parts[] = "[[[WPBS_IF:::{$cond}:::{$then_enc}:::{$else_enc}]]]";
                    break;
                case 'loop':
                    $array = $this->safe_encode_marker_data( $node['array'] ?? array(
                        'type'  => 'literal',
                        'value' => array(),
                    ) );
                    $item = $node['item'] ?? 'item';
                    $body = $this->reconstruct_template_from_ast( $node['body'] ?? array(), $context );
                    $body_enc = $this->safe_encode_marker_data( $body );
                    $template_parts[] = "[[[WPBS_FOR:::{$array}:::{$item}:::{$body_enc}]]]";
                    break;
                case 'literal':
                case 'conditional_expr':
                case 'binary_expr':
                    $enc = $this->safe_encode_marker_data( $node );
                    $template_parts[] = "[[[WPBS_EXPR:::{$enc}]]]";
                    break;
            }
        }
        return implode( '', $template_parts );
    }

    /**
     * Convert complete HTML template to React elements.
     *
     * @param string $html Complete HTML template.
     * @param array  $context Generation context.
     * @return string JavaScript React elements.
     */
    private function convert_complete_html_to_react( $html, $context ) {
        $html = trim( $html );
        if ( empty( $html ) ) {
            return "''";
        }
        // Use DOMDocument to parse the HTML structure robustly
        $dom = new \DOMDocument();
        // Use a wrapper div to ensure single root for libxml and handle multiple top-level nodes
        // Also specify UTF-8 encoding
        $wrapped_html = '<?xml encoding="utf-8" ?><div>' . $html . '</div>';
        // Load with options to keep it clean
        @$dom->loadHTML( $wrapped_html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
        $root = $dom->documentElement;
        if ( !$root ) {
            return "''";
        }
        // Collect top-level elements from our wrapper
        $elements = array();
        foreach ( $root->childNodes as $child ) {
            $element = $this->convert_dom_node_to_react( $child, $context );
            if ( !empty( $element ) ) {
                $elements[] = $element;
            }
        }
        if ( empty( $elements ) ) {
            return "''";
        }
        if ( count( $elements ) === 1 ) {
            return $elements[0];
        }
        // Return array for React to handle multiple siblings - add keys to prevent React warnings
        $keyed_elements = array();
        foreach ( $elements as $index => $element ) {
            // Wrap each element with a key prop
            // If element is already an el() call, inject key into props
            if ( preg_match( '/^el\\(([^,]+),\\s*(\\{[^}]*\\})/s', $element, $matches ) ) {
                $tag = $matches[1];
                $props = $matches[2];
                // Add key to props object
                $new_props = rtrim( trim( $props ), '}' );
                if ( substr( $new_props, -1 ) !== '{' ) {
                    $new_props .= ', ';
                }
                $new_props .= "'key': {$index} }";
                // Replace the old props with new props
                $keyed_elements[] = 'el(' . $tag . ', ' . $new_props . substr( $element, strlen( 'el(' . $tag . ', ' . $props ) );
            } else {
                // For non-element items (strings, expressions), wrap in a span with key
                $keyed_elements[] = "el('span', { 'key': {$index} }, {$element})";
            }
        }
        return '[' . implode( ', ', $keyed_elements ) . ']';
    }

    /**
     * Recursively convert DOM node to React el() calls.
     *
     * @param \DOMNode $node DOM node.
     * @param array    $context Generation context.
     * @return string JavaScript code.
     */
    private function convert_dom_node_to_react( $node, $context ) {
        if ( $node->nodeType === XML_TEXT_NODE ) {
            $text = $node->textContent;
            if ( empty( trim( $text ) ) ) {
                return '';
            }
            return $this->parse_string_for_markers( $text, $context, false );
        }
        if ( $node->nodeType !== XML_ELEMENT_NODE ) {
            return '';
        }
        $tag_name = strtolower( $node->nodeName );
        // Regular HTML element conversion to React.createElement (el)
        $attrs = array();
        foreach ( $node->attributes as $attr ) {
            $name = $attr->nodeName;
            if ( $name === 'class' ) {
                $name = 'className';
            }
            if ( $name === 'for' ) {
                $name = 'htmlFor';
            }
            if ( $name === 'datetime' ) {
                $name = 'dateTime';
            }
            // Convert hyphenated SVG/HTML attributes to React camelCase.
            $react_attr_map = array(
                'viewbox'                     => 'viewBox',
                'stroke-width'                => 'strokeWidth',
                'stroke-linecap'              => 'strokeLinecap',
                'stroke-linejoin'             => 'strokeLinejoin',
                'stroke-dasharray'            => 'strokeDasharray',
                'stroke-dashoffset'           => 'strokeDashoffset',
                'stroke-miterlimit'           => 'strokeMiterlimit',
                'stroke-opacity'              => 'strokeOpacity',
                'fill-opacity'                => 'fillOpacity',
                'fill-rule'                   => 'fillRule',
                'clip-path'                   => 'clipPath',
                'clip-rule'                   => 'clipRule',
                'font-size'                   => 'fontSize',
                'font-family'                 => 'fontFamily',
                'font-weight'                 => 'fontWeight',
                'text-anchor'                 => 'textAnchor',
                'text-decoration'             => 'textDecoration',
                'dominant-baseline'           => 'dominantBaseline',
                'alignment-baseline'          => 'alignmentBaseline',
                'baseline-shift'              => 'baselineShift',
                'stop-color'                  => 'stopColor',
                'stop-opacity'                => 'stopOpacity',
                'flood-color'                 => 'floodColor',
                'flood-opacity'               => 'floodOpacity',
                'color-interpolation'         => 'colorInterpolation',
                'color-interpolation-filters' => 'colorInterpolationFilters',
                'marker-start'                => 'markerStart',
                'marker-mid'                  => 'markerMid',
                'marker-end'                  => 'markerEnd',
                'xlink:href'                  => 'xlinkHref',
                'xmlns:xlink'                 => 'xmlnsXlink',
                'xml:space'                   => 'xmlSpace',
                'aria-hidden'                 => 'aria-hidden',
                'tabindex'                    => 'tabIndex',
            );
            if ( isset( $react_attr_map[strtolower( $name )] ) ) {
                $name = $react_attr_map[strtolower( $name )];
            }
            if ( $name === 'style' ) {
                $value_js = $this->convert_style_attribute_to_react( $attr->nodeValue, $context );
                $attrs[] = "'style': {$value_js}";
            } else {
                $value_js = $this->parse_string_for_markers( $attr->nodeValue, $context, true );
                $attrs[] = "'{$name}': {$value_js}";
            }
        }
        $children = array();
        $has_html_filter_child = false;
        $html_filter_content = '';
        foreach ( $node->childNodes as $child ) {
            $child_js = $this->convert_dom_node_to_react( $child, $context );
            if ( !empty( $child_js ) ) {
                // Check if this child has the RAW_HTML marker (used for wp_kses_post / trusted HTML variables)
                if ( preg_match( '/\\/\\*RAW_HTML_START\\*\\/(.*?)\\/\\*RAW_HTML_END\\*\\//s', $child_js, $matches ) ) {
                    $has_html_filter_child = true;
                    $html_filter_content = $matches[1];
                    // Extract the content without markers
                    $children[] = $html_filter_content;
                    // Add without markers for now
                } else {
                    $children[] = $child_js;
                }
            }
        }
        // If element has a single child with HTML filter, use dangerouslySetInnerHTML
        if ( $has_html_filter_child && count( $children ) === 1 ) {
            $attrs[] = "'dangerouslySetInnerHTML': { __html: {$html_filter_content} || '' }";
            $attrs_js = ( !empty( $attrs ) ? '{ ' . implode( ', ', $attrs ) . ' }' : '{}' );
            return "el('{$tag_name}', {$attrs_js})";
        }
        $attrs_js = ( !empty( $attrs ) ? '{ ' . implode( ', ', $attrs ) . ' }' : '{}' );
        $children_js = ( !empty( $children ) ? ', ' . implode( ', ', $children ) : '' );
        return "el('{$tag_name}', {$attrs_js}{$children_js})";
    }

    /**
     * Convert style attribute string to React style object.
     *
     * @param string $style_str Style attribute string.
     * @param array  $context Generation context.
     * @return string JavaScript object code.
     */
    private function convert_style_attribute_to_react( $style_str, $context ) {
        $properties = array();
        $css_parts = explode( ';', $style_str );
        foreach ( $css_parts as $part ) {
            $part = trim( $part );
            if ( empty( $part ) ) {
                continue;
            }
            if ( strpos( $part, ':' ) !== false ) {
                list( $property, $value ) = explode( ':', $part, 2 );
                $property = trim( $property );
                $value = trim( $value );
                // Convert CSS property to camelCase for React
                $js_property = $this->css_property_to_camel_case( $property );
                // Parse value for markers
                $value_js = $this->parse_string_for_markers( $value, $context, true );
                $properties[] = "'{$js_property}': {$value_js}";
            }
        }
        if ( empty( $properties ) ) {
            return '{}';
        }
        // If there is only one property and it contains a full marker that might be an object
        // (though in this system style is usually a string with interpolations)
        return '{ ' . implode( ', ', $properties ) . ' }';
    }

    /**
     * Determine whether a variable name resolves to a React element (not a plain string).
     *
     * React element variables must never be joined with '+' string concatenation because
     * that coerces the element to "[object Object]". They must be passed as separate
     * comma-separated children in React.createElement() calls instead.
     *
     * @param string $var_name The variable name to check.
     * @return bool True when the variable is a React element, false otherwise.
     */
    private function is_react_element_variable( string $var_name ) : bool {
        $react_element_variables = apply_filters( 'wpbs_js_generator_react_element_variables', array() );
        return in_array( $var_name, $react_element_variables, true );
    }

    /**
     * Parse a string and convert markers to JavaScript expressions.
     *
     * @param string $str String containing markers.
     * @param array  $context Generation context.
     * @return string JavaScript code.
     */
    private function parse_string_for_markers( $str, $context, $is_attribute = false ) {
        $pattern = '/\\[\\[\\[WPBS_(\\w+):::(.*?)]]]/s';
        if ( !preg_match( $pattern, $str ) ) {
            return $this->quote_string( $str );
        }
        $js_parts = array();
        $var_names = array();
        $last_pos = 0;
        while ( preg_match(
            $pattern,
            $str,
            $matches,
            PREG_OFFSET_CAPTURE,
            $last_pos
        ) ) {
            $match_pos = $matches[0][1];
            $match_str = $matches[0][0];
            $type = $matches[1][0];
            $args = $matches[2][0];
            // Add leading text
            $leading_text = substr( $str, $last_pos, $match_pos - $last_pos );
            if ( !empty( trim( $leading_text ) ) || strlen( $leading_text ) > 0 ) {
                if ( strlen( $leading_text ) > 0 ) {
                    $js_parts[] = $this->quote_string( $leading_text );
                    $var_names[] = null;
                    // placeholder — not a variable
                }
            }
            // Add marker
            $js_parts[] = $this->convert_marker_to_js( $type, $args, $context );
            // Track the variable name for React element detection (VAR markers only).
            $arg_parts = explode( ':::', $args );
            $var_names[] = ( $type === 'VAR' ? $arg_parts[0] : null );
            $last_pos = $match_pos + strlen( $match_str );
        }
        // Add trailing text
        $trailing_text = substr( $str, $last_pos );
        if ( strlen( $trailing_text ) > 0 ) {
            $js_parts[] = $this->quote_string( $trailing_text );
            $var_names[] = null;
        }
        if ( count( $js_parts ) === 1 ) {
            return $js_parts[0];
        }
        // Check whether any part is a React element variable.
        // React elements must never be joined with '+' because that coerces them to
        // "[object Object]". They must always be passed as separate comma-separated
        // children in React.createElement() calls.
        $has_react_element = false;
        foreach ( $var_names as $vn ) {
            if ( $vn !== null && $this->is_react_element_variable( $vn ) ) {
                $has_react_element = true;
                break;
            }
        }
        if ( $has_react_element ) {
            if ( $is_attribute ) {
                // React element variables should not appear in attribute values.
                // Emit only the non-React-element string parts joined with '+' as a safe fallback,
                // dropping the React element to avoid "[object Object]" coercion.
                $string_parts = array();
                foreach ( $js_parts as $i => $part ) {
                    if ( $var_names[$i] === null || !$this->is_react_element_variable( $var_names[$i] ) ) {
                        $string_parts[] = $part;
                    }
                }
                if ( empty( $string_parts ) ) {
                    return '""';
                }
                return ( count( $string_parts ) === 1 ? $string_parts[0] : implode( ' + ', $string_parts ) );
            }
            // Child context: always use comma-separated children (correct React behavior).
            return implode( ', ', $js_parts );
        }
        return ( $is_attribute ? implode( ' + ', $js_parts ) : implode( ', ', $js_parts ) );
    }

    /**
     * Quote a string for JavaScript, handling newlines and special characters.
     *
     * @param string $str String to quote.
     * @return string Quoted JavaScript string.
     */
    private function quote_string( $str ) {
        // Use json_encode for safe cross-language string literals
        return json_encode( $str, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
    }

    /**
     * Convert a specific marker to JavaScript code.
     *
     * @param string $type Marker type (VAR, IF, FOR).
     * @param string $args Serialized arguments.
     * @param array  $context Generation context.
     * @return string JavaScript code.
     */
    private function convert_marker_to_js( $type, $args, $context ) {
        $arg_parts = explode( ':::', $args );
        switch ( $type ) {
            case 'VAR':
                $var_name = $arg_parts[0];
                $filters = ( !empty( $arg_parts[1] ) ? explode( '|', $arg_parts[1] ) : array() );
                $has_html_filter = false;
                $js_code = $this->generate_context_aware_variable_access( $var_name, $context );
                foreach ( $filters as $filter_str ) {
                    // Check if filter is base64-encoded JSON (filter with parameters)
                    if ( preg_match( '/^[A-Za-z0-9+\\/=]+$/', $filter_str ) && strlen( $filter_str ) > 10 ) {
                        $decoded = base64_decode( $filter_str, true );
                        if ( $decoded !== false ) {
                            $filter_data = json_decode( $decoded, true );
                            if ( is_array( $filter_data ) && isset( $filter_data['name'] ) ) {
                                // Filter with parameters
                                $filter_name = $filter_data['name'];
                                $filter_args = $filter_data['arguments'] ?? array();
                                $js_code = $this->apply_filter_with_parameters( $js_code, $filter_name, $filter_args );
                                if ( 'wp_kses_post' === $filter_name ) {
                                    $has_html_filter = true;
                                }
                                continue;
                            }
                        }
                    }
                    // Simple filter name
                    $filter_name = trim( $filter_str );
                    if ( 'wp_kses_post' === $filter_name ) {
                        $has_html_filter = true;
                    }
                    $js_code = $this->apply_filter_to_code( $js_code, $filter_name );
                }
                // If HTML filter is present or variable is a known safe context variable,
                // wrap with a special marker for later detection.
                // Also treat wrapper_attributes and inner_blocks as trusted HTML variables.
                // Exception: React element variables must NOT be wrapped.
                // in dangerouslySetInnerHTML — they are already React elements, not HTML strings.
                if ( !$has_html_filter && in_array( $var_name, array('wrapper_attributes', 'inner_blocks'), true ) ) {
                    $has_html_filter = true;
                }
                if ( $has_html_filter && !$this->is_react_element_variable( $var_name ) ) {
                    return "/*RAW_HTML_START*/{$js_code}/*RAW_HTML_END*/";
                }
                return $js_code;
            case 'IF':
                $condition_node = $this->safe_decode_marker_data( $arg_parts[0] );
                $then_encoded = $arg_parts[1] ?? '';
                $else_encoded = $arg_parts[2] ?? '';
                $condition_js = $this->generate_condition_code( $condition_node, $context );
                $then_code = $this->convert_complete_html_to_react( $this->safe_decode_marker_data( $then_encoded ), $context );
                $else_code = ( !empty( $else_encoded ) ? $this->convert_complete_html_to_react( $this->safe_decode_marker_data( $else_encoded ), $context ) : 'null' );
                return "({$condition_js} ? {$then_code} : {$else_code})";
            case 'FOR':
                $array_node = $this->safe_decode_marker_data( $arg_parts[0] );
                $item = $arg_parts[1];
                $body_encoded = $arg_parts[2] ?? '';
                $array_js = $this->generate_variable_access_from_node( $array_node, $context );
                $loop_context = $context;
                $loop_context['loop_item'] = $item;
                $loop_context['loop_index'] = 'index';
                $loop_context['in_loop'] = true;
                // Store the parent attribute name so sub-field date schemas can be resolved.
                $loop_context['loop_array_attr'] = $array_node['name'] ?? null;
                $body_js = $this->convert_complete_html_to_react( $this->safe_decode_marker_data( $body_encoded ), $loop_context );
                // Inject key prop into the body element(s).
                // If it's an array of elements, we should ideally inject keys into each or wrap in a fragment.
                // For the most common case (single el() call), we handle it directly.
                if ( preg_match( '/^el\\(([^,]+),\\s*(\\{.*?\\})(?=,|\\)$)/s', $body_js, $matches ) ) {
                    $tag = $matches[1];
                    $props = $matches[2];
                    // Add key to props object sustainably
                    $new_props = rtrim( trim( $props ), '}' );
                    if ( substr( $new_props, -1 ) !== '{' ) {
                        $new_props .= ', ';
                    }
                    $new_props .= "'key': index }";
                    // Replace the old props with new props
                    $body_js = substr( $body_js, 0, strlen( "el({$tag}, " ) ) . $new_props . substr( $body_js, strlen( "el({$tag}, " ) + strlen( $props ) );
                }
                return "({$array_js} || []).map(({$item}, index, array) => {$body_js})";
            case 'EXPR':
                $data = $this->safe_decode_marker_data( $arg_parts[0] );
                $expr_js = $this->generate_expression_js( $data, $context );
                return $expr_js;
        }
        return "''";
    }

    /**
     * Encode marker data safely for DOM parsing.
     *
     * @param mixed $data Data to encode.
     * @return string Safe encoded string.
     */
    private function safe_encode_marker_data( $data ) {
        if ( !is_string( $data ) ) {
            $data = wp_json_encode( $data );
        }
        $b64 = base64_encode( $data );
        // Make DOM-safe: replace characters that DOMDocument might treat as delimiters
        return str_replace( array('+', '/', '='), array('-', '_', ''), $b64 );
    }

    /**
     * Decode safe marker data.
     *
     * @param string $encoded Safe encoded string.
     * @return mixed Decoded data.
     */
    private function safe_decode_marker_data( $encoded ) {
        if ( empty( $encoded ) ) {
            return '';
        }
        // Restore base64 characters
        $b64 = str_replace( array('-', '_'), array('+', '/'), $encoded );
        // Add padding if missing
        $mod4 = strlen( $b64 ) % 4;
        if ( $mod4 ) {
            $b64 .= substr( '====', $mod4 );
        }
        $data = base64_decode( $b64 );
        // Attempt JSON decode if it looks like JSON
        if ( strpos( $data, '{' ) === 0 || strpos( $data, '[' ) === 0 ) {
            $decoded = json_decode( $data, true );
            if ( json_last_error() === JSON_ERROR_NONE ) {
                return $decoded;
            }
        }
        return $data;
    }

    /**
     * Process template content and replace variable placeholders.
     *
     * @param string $content Template content.
     * @param array  $context Generation context.
     * @return string JavaScript code.
     */
    private function process_template_content( $content, $context ) {
        $content = trim( $content );
        if ( empty( $content ) ) {
            return "''";
        }
        // Handle paragraph tags
        if ( preg_match( '/<p>(.*?)<\\/p>/s', $content, $matches ) ) {
            $p_content = trim( $matches[1] );
            // Check for variable placeholders
            if ( preg_match( '/{{VARIABLE_PLACEHOLDER_(\\w+)}}/', $p_content, $var_matches ) ) {
                $variable_name = $var_matches[1];
                $variable_js = $this->generate_context_aware_variable_access( $variable_name, $context );
                // No manual escaping needed, React handles it
                $escaped_variable = $variable_js;
                return "el('p', {}, el('span', {}, " . $escaped_variable . '))';
            } else {
                return "el('p', {}, '" . esc_js( $p_content ) . "')";
            }
        }
        // Handle variable placeholders in plain content
        if ( preg_match( '/{{VARIABLE_PLACEHOLDER_(\\w+)}}/', $content, $matches ) ) {
            $variable_name = $matches[1];
            $variable_js = $this->generate_context_aware_variable_access( $variable_name, $context );
            // No manual escaping needed, React handles it
            return $variable_js;
        }
        // Plain text content
        return "'" . esc_js( $content ) . "'";
    }

    /**
     * Generate JavaScript element from AST node.
     *
     * @param array $node AST node.
     * @param array $context Generation context.
     * @return string JavaScript element code.
     */
    private function generate_element_from_node( $node, $context ) {
        if ( !is_array( $node ) ) {
            return '';
        }
        switch ( $node['type'] ?? '' ) {
            case 'variable':
            case 'literal':
            case 'conditional_expr':
            case 'binary_expr':
                return $this->generate_wrapped_expression_element( $node, $context );
            case 'conditional':
                return $this->generate_conditional_element( $node, $context );
            case 'loop':
                return $this->generate_loop_element( $node, $context );
            default:
                return '';
        }
    }

    /**
     * Generate HTML element.
     *
     * @param array $node HTML node.
     * @param array $context Generation context.
     * @return string JavaScript code for HTML element.
     */
    private function generate_html_element( $node, $context ) {
        $content = $node['content'] ?? '';
        if ( empty( trim( $content ) ) ) {
            return '';
        }
        // Parse HTML content to generate proper el() calls
        return $this->parse_html_to_js_elements( $content );
    }

    /**
     * Generate JavaScript element code from a wrapped expression (variable, literal, ternary, binary).
     *
     * @param array $node AST node.
     * @param array $context Generation context.
     * @return string JavaScript element code.
     */
    private function generate_wrapped_expression_element( $node, $context ) {
        $js_code = $this->generate_expression_js( $node, $context );
        $filters = $node['filters'] ?? array();
        // Check if 'wp_kses_post' filter is present (indicates HTML content should not be escaped).
        $has_html_filter = false;
        foreach ( $filters as $filter ) {
            $filter_name = ( is_array( $filter ) && isset( $filter['name'] ) ? $filter['name'] : $filter );
            if ( 'wp_kses_post' === $filter_name ) {
                $has_html_filter = true;
                break;
            }
        }
        // Apply filters
        foreach ( $filters as $filter ) {
            if ( is_array( $filter ) && isset( $filter['name'] ) ) {
                // Filter with parameters
                $filter_name = $filter['name'];
                $filter_args = $filter['arguments'] ?? array();
                $js_code = $this->apply_filter_with_parameters( $js_code, $filter_name, $filter_args );
            } else {
                // Simple filter (string)
                $filter_name = ( is_string( $filter ) ? $filter : '' );
                $js_code = $this->apply_filter_to_code( $js_code, $filter_name );
            }
        }
        // If HTML filter is present or variable is a known safe context variable,
        // use dangerouslySetInnerHTML to render HTML.
        // Exception: React element variables must NOT be wrapped
        // in dangerouslySetInnerHTML — they are already React elements, not HTML strings.
        // Using dangerouslySetInnerHTML with a React element coerces it to "[object Object]".
        $var_name = ( 'variable' === ($node['type'] ?? '') ? $node['name'] ?? '' : '' );
        // wrapper_attributes and inner_blocks are pre-marked safe (Markup objects) server-side;
        // in the JS preview they are also trusted context variables.
        if ( !$has_html_filter && in_array( $var_name, array('wrapper_attributes', 'inner_blocks'), true ) ) {
            $has_html_filter = true;
        }
        if ( $has_html_filter ) {
            if ( !empty( $var_name ) && $this->is_react_element_variable( $var_name ) ) {
                // React element — return directly as a child, no wrapping needed.
                return $js_code;
            }
            return "el('div', { dangerouslySetInnerHTML: { __html: {$js_code} || '' } })";
        }
        return "el('span', {}, {$js_code})";
    }

    /**
     * Generate pure JavaScript expression code from AST node.
     *
     * @param array $node AST node.
     * @param array $context Generation context.
     * @return string JavaScript expression code.
     */
    private function generate_expression_js( $node, $context ) {
        if ( !is_array( $node ) ) {
            return "''";
        }
        $expr_js = "''";
        switch ( $node['type'] ?? '' ) {
            case 'variable':
                $expr_js = $this->generate_context_aware_variable_access( $node['name'] ?? '', $context );
                break;
            case 'literal':
                $value = $node['value'] ?? '';
                if ( is_string( $value ) ) {
                    $expr_js = $this->quote_string( $value );
                } elseif ( is_bool( $value ) ) {
                    $expr_js = ( $value ? 'true' : 'false' );
                } elseif ( is_null( $value ) ) {
                    $expr_js = 'null';
                } else {
                    $expr_js = (string) $value;
                }
                break;
            case 'conditional_expr':
                $expr1 = $this->generate_expression_js( $node['expr1'] ?? array(), $context );
                $expr2 = $this->generate_expression_js( $node['expr2'] ?? array(), $context );
                $expr3 = $this->generate_expression_js( $node['expr3'] ?? array(), $context );
                $expr_js = "({$expr1} ? {$expr2} : {$expr3})";
                break;
            case 'binary_expr':
                $left = $this->generate_expression_js( $node['left'] ?? array(), $context );
                $right = $this->generate_expression_js( $node['right'] ?? array(), $context );
                $op = $node['operator'] ?? '';
                // Map Twig operators to JS equivalents
                $operator_map = array(
                    'and'   => '&&',
                    'or'    => '||',
                    '=='    => '===',
                    '!='    => '!==',
                    'elvis' => '??',
                );
                $op = $operator_map[$op] ?? $op;
                $expr_js = "({$left} {$op} {$right})";
                break;
        }
        // Apply filters
        $filters = $node['filters'] ?? array();
        foreach ( $filters as $filter ) {
            if ( is_array( $filter ) && isset( $filter['name'] ) ) {
                // Filter with parameters
                $filter_name = $filter['name'];
                $filter_args = $filter['arguments'] ?? array();
                $expr_js = $this->apply_filter_with_parameters( $expr_js, $filter_name, $filter_args );
            } else {
                // Simple filter (string)
                $filter_name = ( is_string( $filter ) ? $filter : '' );
                $expr_js = $this->apply_filter_to_code( $expr_js, $filter_name );
            }
        }
        return $expr_js;
    }

    /**
     * Generate context-aware variable access.
     *
     * @param string $variable_name Variable name.
     * @param array  $context Generation context.
     * @return string JavaScript variable access code.
     */
    private function generate_context_aware_variable_access( $variable_name, $context ) {
        // If it's already a full path starting with attributes. or any of the WordPress vars, return as is
        if ( strpos( $variable_name, 'attributes.' ) === 0 ) {
            return $variable_name;
        }
        // Check for Twig loop variables (loop.index, loop.first, etc.)
        if ( isset( $context['in_loop'] ) && $context['in_loop'] && strpos( $variable_name, 'loop.' ) === 0 ) {
            $loop_property = substr( $variable_name, 5 );
            // Remove 'loop.' prefix
            switch ( $loop_property ) {
                case 'index':
                    // Twig loop.index is 1-based, JavaScript index is 0-based
                    return '(index + 1)';
                case 'index0':
                    // Twig loop.index0 is 0-based, same as JavaScript
                    return 'index';
                case 'first':
                    // True on first iteration
                    return '(index === 0)';
                case 'last':
                    // True on last iteration
                    return '(index === array.length - 1)';
                case 'length':
                    // Total number of items
                    return 'array.length';
                case 'revindex':
                    // Reverse 1-based index (last item is 1)
                    return '(array.length - index)';
                case 'revindex0':
                    // Reverse 0-based index (last item is 0)
                    return '(array.length - index - 1)';
                default:
                    // Unknown loop property, return as-is (will likely cause error)
                    return "loop.{$loop_property}";
            }
        }
        // Check for WordPress integration variables first
        $wordpress_vars = $this->get_wordpress_integration_variables( $context );
        foreach ( $wordpress_vars as $prefix ) {
            if ( strpos( $variable_name, $prefix . '.' ) === 0 || $variable_name === $prefix ) {
                return $variable_name;
            }
        }
        // Check for block attributes defined in schema
        if ( isset( $context['variables'][$variable_name] ) || isset( $context['attributes'][$variable_name] ) ) {
            $base_access = "attributes.{$variable_name}";
            // Check if this is a date/datetime/time field and apply automatic formatting.
            // Control type can be at $attribute_def['wpbs']['control'] (block.json format)
            // or at $attribute_def['control'] (DB / raw schema format).
            $attribute_def = $context['attributes'][$variable_name] ?? null;
            $control_type = $attribute_def['wpbs']['control'] ?? $attribute_def['wpbs']['control'] ?? $attribute_def['control'] ?? null;
            if ( $control_type && in_array( $control_type, array('date-picker', 'datetime-picker', 'time-picker'), true ) ) {
                // Build a normalized attribute_def that apply_automatic_date_formatting() expects
                // (it reads from $attribute_def['wpbs']['control'], $attribute_def['wpbs']['dateFormat'], etc.)
                $normalized_def = $attribute_def;
                if ( !isset( $normalized_def['wpbs'] ) ) {
                    // DB-format: control and format keys are at the top level — lift them into 'wpbs'.
                    $normalized_def['wpbs'] = array(
                        'control' => $control_type,
                    );
                    foreach ( array('dateFormat', 'datetimeFormat', 'timeFormat') as $fmt_key ) {
                        if ( isset( $attribute_def[$fmt_key] ) ) {
                            $normalized_def['wpbs'][$fmt_key] = $attribute_def[$fmt_key];
                        }
                    }
                }
                Debug_Logger::log( "[JS Gen] Applying automatic date formatting for {$variable_name} (control: {$control_type})" );
                return $this->apply_automatic_date_formatting( $base_access, $normalized_def, $context );
            }
            return $base_access;
        }
        // Check for function calls (e.g., helpers.get_image_url(param))
        if ( preg_match( '/^(\\w+)\\.(\\w+)\\(([^)]*)\\)$/', $variable_name, $matches ) ) {
            $object = $matches[1];
            $method = $matches[2];
            $params = $matches[3];
            // Check if this is a WordPress variable function call
            if ( isset( $wordpress_vars[$object] ) ) {
                // Convert parameters to JavaScript
                $js_params = $this->convert_function_parameters( $params, $context );
                return "{$object}.{$method}({$js_params})";
            }
        }
        // Check for property access on WordPress variables (e.g., helpers.get_image_url)
        if ( strpos( $variable_name, '.' ) !== false ) {
            $parts = explode( '.', $variable_name );
            $base_var = $parts[0];
            if ( isset( $wordpress_vars[$base_var] ) ) {
                // This is a property access on a WordPress variable
                $property_chain = implode( '?.', array_slice( $parts, 1 ) );
                return "{$base_var}?.{$property_chain}";
            }
        }
        // Default to attribute access
        return $this->generate_attribute_access( $variable_name );
    }

    /**
     * Apply automatic date formatting to a date/datetime/time field.
     *
     * Automatically formats date fields based on their attribute settings without requiring
     * manual date() filter in the template. Works for both static and dynamic blocks.
     *
     * @param string $variable_access JavaScript variable access code (e.g., "attributes.dateValue").
     * @param array  $attribute_def Attribute definition from schema.
     * @param array  $context Generation context.
     * @return string Formatted JavaScript code with date formatting applied.
     */
    private function apply_automatic_date_formatting( $variable_access, $attribute_def, $context ) {
        $control_type = $attribute_def['wpbs']['control'] ?? '';
        // Get the format setting from the attribute
        $ui_format = null;
        if ( 'date-picker' === $control_type && isset( $attribute_def['wpbs']['dateFormat'] ) ) {
            $ui_format = $attribute_def['wpbs']['dateFormat'];
        } elseif ( 'datetime-picker' === $control_type && isset( $attribute_def['wpbs']['datetimeFormat'] ) ) {
            $ui_format = $attribute_def['wpbs']['datetimeFormat'];
        } elseif ( 'time-picker' === $control_type && isset( $attribute_def['wpbs']['timeFormat'] ) ) {
            $ui_format = $attribute_def['wpbs']['timeFormat'];
        }
        Debug_Logger::log( "[JS Gen] Date formatting - control: {$control_type}, format: " . ($ui_format ?? 'none') );
        // If no format is specified, return the variable as-is.
        if ( !$ui_format ) {
            return $variable_access;
        }
        // For time picker, return the value as-is — already stored in HH:mm format.
        if ( 'time-picker' === $control_type ) {
            return $variable_access;
        }
        // Escape the format string for safe embedding in a JS string literal.
        $js_format_escaped = esc_js( $ui_format );
        // Emit a self-contained JS IIFE that performs token-by-token replacement on the
        // format string — identical logic to the dynamic PHP renderer (format_date_value /
        // date()) and the datetime-picker control's own formatDisplayValue editor helper.
        //
        // The map is ordered longest-first so that, e.g., 'MMMM' is replaced before 'MM',
        // preventing the two-letter month prefix from being double-processed.
        $formatted = "(function(v) {\n";
        $formatted .= "\t\t\t\tif (!v) return '';\n";
        $formatted .= "\t\t\t\ttry {\n";
        $formatted .= "\t\t\t\t\tvar d = new Date(v);\n";
        $formatted .= "\t\t\t\t\tif (isNaN(d.getTime())) return v;\n";
        $formatted .= "\t\t\t\t\tvar fmt = '{$js_format_escaped}';\n";
        $formatted .= "\t\t\t\t\tvar map = [\n";
        $formatted .= "\t\t\t\t\t\t['MMMM', d.toLocaleDateString('en-US', { month: 'long' })],\n";
        $formatted .= "\t\t\t\t\t\t['MMM',  d.toLocaleDateString('en-US', { month: 'short' })],\n";
        $formatted .= "\t\t\t\t\t\t['YYYY', String(d.getFullYear())],\n";
        $formatted .= "\t\t\t\t\t\t['YY',   String(d.getFullYear()).slice(-2)],\n";
        $formatted .= "\t\t\t\t\t\t['MM',   String(d.getMonth() + 1).padStart(2, '0')],\n";
        $formatted .= "\t\t\t\t\t\t['DD',   String(d.getDate()).padStart(2, '0')],\n";
        $formatted .= "\t\t\t\t\t\t['HH',   String(d.getHours()).padStart(2, '0')],\n";
        $formatted .= "\t\t\t\t\t\t['hh',   String(d.getHours() % 12 || 12).padStart(2, '0')],\n";
        $formatted .= "\t\t\t\t\t\t['h',    String(d.getHours() % 12 || 12)],\n";
        $formatted .= "\t\t\t\t\t\t['mm',   String(d.getMinutes()).padStart(2, '0')],\n";
        $formatted .= "\t\t\t\t\t\t['ss',   String(d.getSeconds()).padStart(2, '0')],\n";
        $formatted .= "\t\t\t\t\t\t['A',    d.getHours() >= 12 ? 'PM' : 'AM'],\n";
        $formatted .= "\t\t\t\t\t\t['a',    d.getHours() >= 12 ? 'pm' : 'am']\n";
        $formatted .= "\t\t\t\t\t];\n";
        $formatted .= "\t\t\t\t\tmap.forEach(function(pair) {\n";
        $formatted .= "\t\t\t\t\t\tfmt = fmt.split(pair[0]).join(pair[1]);\n";
        $formatted .= "\t\t\t\t\t});\n";
        $formatted .= "\t\t\t\t\treturn fmt;\n";
        $formatted .= "\t\t\t\t} catch(e) { return v; }\n";
        $formatted .= "\t\t\t})({$variable_access})";
        Debug_Logger::log( "[JS Gen] Generated token-based date formatting for format: {$ui_format}" );
        return $formatted;
    }

    /**
     * Convert UI date format to JavaScript toLocaleDateString/toLocaleString options.
     *
     * @param string $ui_format UI format string (e.g., "MM/DD/YYYY", "DD-MM-YYYY HH:mm").
     * @param string $control_type Control type (date-picker, datetime-picker, time-picker).
     * @return string JavaScript options object as string.
     */
    private function convert_ui_format_to_js_options( $ui_format, $control_type ) {
        $options = array();
        // Determine date format options
        if ( strpos( $ui_format, 'YYYY' ) !== false || strpos( $ui_format, 'YY' ) !== false ) {
            $options[] = "'year': 'numeric'";
        }
        // Month format
        if ( strpos( $ui_format, 'MMMM' ) !== false ) {
            $options[] = "'month': 'long'";
        } elseif ( strpos( $ui_format, 'MMM' ) !== false ) {
            $options[] = "'month': 'short'";
        } elseif ( strpos( $ui_format, 'MM' ) !== false || strpos( $ui_format, 'M' ) !== false ) {
            $options[] = "'month': '2-digit'";
        }
        // Day format
        if ( strpos( $ui_format, 'DD' ) !== false ) {
            $options[] = "'day': '2-digit'";
        } elseif ( strpos( $ui_format, 'D' ) !== false ) {
            $options[] = "'day': 'numeric'";
        }
        // Time format (for datetime-picker)
        if ( 'datetime-picker' === $control_type || $this->format_has_time_component( $ui_format ) ) {
            // Hour format
            if ( strpos( $ui_format, 'HH' ) !== false || strpos( $ui_format, 'H' ) !== false ) {
                $options[] = "'hour': '2-digit'";
                $options[] = "'hour12': false";
            } elseif ( strpos( $ui_format, 'hh' ) !== false || strpos( $ui_format, 'h' ) !== false ) {
                $options[] = "'hour': '2-digit'";
                $options[] = "'hour12': true";
            }
            // Minute format
            if ( strpos( $ui_format, 'mm' ) !== false ) {
                $options[] = "'minute': '2-digit'";
            }
            // Second format
            if ( strpos( $ui_format, 'ss' ) !== false ) {
                $options[] = "'second': '2-digit'";
            }
        }
        // If no options were determined, use defaults
        if ( empty( $options ) ) {
            if ( 'datetime-picker' === $control_type ) {
                return "{ 'year': 'numeric', 'month': 'long', 'day': 'numeric', 'hour': '2-digit', 'minute': '2-digit' }";
            } else {
                return "{ 'year': 'numeric', 'month': 'long', 'day': 'numeric' }";
            }
        }
        return '{ ' . implode( ', ', $options ) . ' }';
    }

    /**
     * Check if a format string has time components.
     *
     * @param string $format Format string.
     * @return bool True if format has time components.
     */
    private function format_has_time_component( $format ) {
        return preg_match( '/[HhmsAa]/', $format );
    }

    /**
     * Generate conditional element.
     *
     * @param array $node Conditional node.
     * @param array $context Generation context.
     * @return string JavaScript code for conditional logic.
     */
    private function generate_conditional_element( $node, $context ) {
        $condition = $node['condition'] ?? array();
        $then_nodes = $node['then'] ?? array();
        $else_nodes = $node['else'] ?? array();
        // Generate condition code with context
        $condition_code = $this->generate_condition_code( $condition, $context );
        // Generate then branch
        $then_elements = array();
        foreach ( $then_nodes as $then_node ) {
            $element = $this->generate_element_from_node( $then_node, $context );
            if ( !empty( $element ) ) {
                $then_elements[] = $element;
            }
        }
        $then_code = implode( ', ', $then_elements );
        // Generate else branch if present
        $else_code = '';
        if ( !empty( $else_nodes ) ) {
            $else_elements = array();
            foreach ( $else_nodes as $else_node ) {
                $element = $this->generate_element_from_node( $else_node, $context );
                if ( !empty( $element ) ) {
                    $else_elements[] = $element;
                }
            }
            $else_code = implode( ', ', $else_elements );
        }
        // Generate conditional JavaScript
        if ( !empty( $else_code ) ) {
            // Add keys to prevent React warnings
            return "({$condition_code} ? [el('span', { 'key': 'then' }, {$then_code})] : [el('span', { 'key': 'else' }, {$else_code})])";
        } else {
            return "({$condition_code} && [el('span', { 'key': 'then' }, {$then_code})])";
        }
    }

    /**
     * Generate loop element.
     *
     * @param array $node Loop node.
     * @param array $context Generation context.
     * @return string JavaScript code for loop iteration.
     */
    private function generate_loop_element( $node, $context ) {
        $array_var = $node['array'] ?? array();
        $item_var = $node['item'] ?? 'item';
        $body_nodes = $node['body'] ?? array();
        // Generate array access code
        $array_code = $this->generate_variable_access_from_node( $array_var, $context );
        // Generate body elements
        $body_elements = array();
        foreach ( $body_nodes as $body_node ) {
            // Update context to include loop item variable and loop metadata
            $loop_context = $context;
            $loop_context['loop_item'] = $item_var;
            $loop_context['loop_array'] = $array_code;
            $loop_context['in_loop'] = true;
            $element = $this->generate_element_from_node( $body_node, $loop_context );
            if ( !empty( $element ) ) {
                $body_elements[] = $element;
            }
        }
        $body_code = implode( ', ', $body_elements );
        // Add key to loop items to prevent React warnings
        return "({$array_code} || []).map(({$item_var}, index, array) => el('span', { 'key': index }, {$body_code}))";
    }

    /**
     * Generate attribute access code.
     *
     * @param string $variable_name Variable name.
     * @return string JavaScript attribute access code.
     */
    public function generate_attribute_access( $variable_name ) {
        // Handle dot notation for nested attributes
        if ( strpos( $variable_name, '.' ) !== false ) {
            $parts = explode( '.', $variable_name );
            $base = array_shift( $parts );
            $access_chain = "attributes.{$base}";
            foreach ( $parts as $part ) {
                $access_chain .= "?.{$part}";
            }
            return $access_chain;
        }
        return "attributes.{$variable_name}";
    }

    /**
     * Generate filter application code.
     *
     * @param array $filter_node Filter node.
     * @return string JavaScript filter application code.
     */
    public function generate_filter_application( $filter_node ) {
        $filter_name = $filter_node['name'] ?? '';
        $value = $filter_node['value'] ?? '';
        return $this->apply_filter_to_code( $value, $filter_name );
    }

    /**
     * Convert Twig variables to JavaScript mapping.
     *
     * @param array $variables Array of variable nodes from Twig AST.
     * @return array Array of JavaScript variable access patterns.
     */
    public function convert_variables( $variables ) {
        $js_variables = array();
        foreach ( $variables as $variable ) {
            if ( is_array( $variable ) && isset( $variable['name'] ) ) {
                $variable_name = $variable['name'];
                $js_access = $this->generate_attribute_access( $variable_name );
                $js_variables[$variable_name] = $js_access;
            } elseif ( is_string( $variable ) ) {
                $js_access = $this->generate_attribute_access( $variable );
                $js_variables[$variable] = $js_access;
            }
        }
        return $js_variables;
    }

    /**
     * Convert Twig filters to JavaScript function conversion.
     *
     * @param array $filters Array of filter nodes from Twig AST.
     * @return array Array of JavaScript filter functions.
     */
    public function convert_filters( $filters ) {
        $js_filters = array();
        foreach ( $filters as $filter ) {
            if ( is_array( $filter ) && isset( $filter['name'] ) ) {
                $filter_name = $filter['name'];
                $js_function = $this->get_javascript_filter_function( $filter_name );
                // Include all filters, even those that map to null (like 'escape')
                $js_filters[$filter_name] = $js_function;
            } elseif ( is_string( $filter ) ) {
                $js_function = $this->get_javascript_filter_function( $filter );
                // Include all filters, even those that map to null (like 'escape')
                $js_filters[$filter] = $js_function;
            }
        }
        return $js_filters;
    }

    /**
     * Get JavaScript equivalent function for Twig filter.
     *
     * @param string $filter_name Twig filter name.
     * @return string JavaScript function or method.
     */
    private function get_javascript_filter_function( $filter_name ) {
        if ( isset( $this->filter_mappings[$filter_name] ) ) {
            return $this->filter_mappings[$filter_name];
        }
        // Return identity function for unknown filters
        return null;
    }

    /**
     * Apply filter with parameters to JavaScript code.
     *
     * @param string $code JavaScript code to filter.
     * @param string $filter_name Filter name.
     * @param array  $parameters Filter parameters.
     * @return string Filtered JavaScript code.
     */
    public function apply_filter_with_parameters( $code, $filter_name, $parameters = array() ) {
        if ( !isset( $this->filter_mappings[$filter_name] ) ) {
            Debug_Logger::log( "Unknown Twig filter in JavaScript generation: {$filter_name}" );
            return $code;
        }
        $mapping = $this->filter_mappings[$filter_name];
        if ( null === $mapping ) {
            // No-op filter (e.g. escape) — return code unchanged
            return $code;
        }
        // Handle filters with parameters
        switch ( $filter_name ) {
            case 'default':
                $default_value = ( isset( $parameters[0] ) ? $this->quote_string( $parameters[0] ) : "''" );
                return "({$code} || {$default_value})";
            case 'date':
                // For date filter, we need to convert PHP date format to JavaScript
                // Check if the format includes time components (g, h, H, i, s, A, a)
                $format = ( isset( $parameters[0] ) ? trim( $parameters[0], "'" ) : null );
                if ( $format ) {
                    // Check if format includes time components
                    $has_time = preg_match( '/[ghHisAa]/', $format );
                    if ( $has_time ) {
                        // Format includes time - use toLocaleString for date and time
                        return "new Date({$code}).toLocaleString('en-US', { year: 'numeric', month: 'long', day: 'numeric', hour: 'numeric', minute: '2-digit' })";
                    } else {
                        // Date only - use toLocaleDateString
                        return "new Date({$code}).toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' })";
                    }
                }
                return "new Date({$code}).toLocaleDateString()";
            case 'wp_trim_words':
                $num_words = ( isset( $parameters[0] ) ? $parameters[0] : 55 );
                $more = ( isset( $parameters[1] ) ? $parameters[1] : "'...'" );
                return "wp.trimWords({$code}, {$num_words}, {$more})";
            case 'slice':
                $start = ( isset( $parameters[0] ) ? $parameters[0] : 0 );
                $length = ( isset( $parameters[1] ) ? $parameters[1] : null );
                if ( $length !== null ) {
                    return "({$code}).slice({$start}, {$start} + {$length})";
                }
                return "({$code}).slice({$start})";
            default:
                return $this->apply_filter_to_code( $code, $filter_name );
        }
    }

    /**
     * Generate conditional logic code.
     *
     * @param array $condition_node Condition node.
     * @return string JavaScript conditional logic code.
     */
    public function generate_conditional_logic( $condition_node ) {
        return $this->generate_condition_code( $condition_node );
    }

    /**
     * Generate loop iteration code.
     *
     * @param array $loop_node Loop node.
     * @return string JavaScript loop iteration code.
     */
    public function generate_loop_iteration( $loop_node ) {
        return $this->generate_loop_element( $loop_node, array() );
    }

    /**
     * Optimize generated JavaScript code.
     *
     * @param string $js_code Raw JavaScript code.
     * @return string Optimized JavaScript code.
     */
    public function optimize_code( $js_code ) {
        // Remove unnecessary whitespace while preserving newlines for // comments
        $js_code = preg_replace( '/[ \\t]+/', ' ', $js_code );
        $js_code = preg_replace( '/\\n\\s+/', "\n", $js_code );
        // Remove trailing commas
        $js_code = preg_replace( '/,\\s*\\]/', ']', $js_code );
        $js_code = preg_replace( '/,\\s*\\}/', '}', $js_code );
        // Optimize repeated attribute access
        $js_code = $this->optimize_attribute_access( $js_code );
        return trim( $js_code );
    }

    /**
     * Parse HTML content to JavaScript elements.
     *
     * @param string $html HTML content.
     * @return string JavaScript el() calls.
     */
    private function parse_html_to_js_elements( $html ) {
        // Parse HTML and convert to React el() calls
        $html = trim( $html );
        if ( empty( $html ) ) {
            return '';
        }
        // Simple HTML to React conversion
        // For now, handle basic HTML tags and convert to el() calls
        // Handle simple cases first
        if ( strpos( $html, '<' ) === false ) {
            // Plain text - return as escaped string
            return "'" . esc_js( $html ) . "'";
        }
        // Parse HTML tags and convert to el() calls
        return $this->convert_html_to_react_elements( $html );
    }

    /**
     * Convert HTML string to React el() calls.
     *
     * @param string $html HTML content.
     * @return string JavaScript el() calls.
     */
    private function convert_html_to_react_elements( $html ) {
        // Handle HTML fragments that may not be complete elements
        $html = trim( $html );
        if ( empty( $html ) ) {
            return "''";
        }
        // Remove HTML comments
        $html = preg_replace( '/<!--.*?-->/s', '', $html );
        $html = trim( $html );
        if ( empty( $html ) ) {
            return "''";
        }
        // Check if this is a complete HTML element
        if ( preg_match( '/^<(\\w+)([^>]*)>(.*?)<\\/\\1>$/s', $html, $matches ) ) {
            // Complete element: <tag attributes>content</tag>
            $tag_name = $matches[1];
            $attributes_str = trim( $matches[2] );
            $content = $matches[3];
            // Parse attributes
            $attributes_js = $this->parse_html_attributes( $attributes_str );
            // Parse content recursively
            $content_js = '';
            if ( !empty( trim( $content ) ) ) {
                $content_js = $this->convert_html_to_react_elements( $content );
            }
            if ( empty( $content_js ) ) {
                return "el('" . esc_js( $tag_name ) . "'" . (( $attributes_js ? ', ' . $attributes_js : '' )) . ')';
            } else {
                return "el('" . esc_js( $tag_name ) . "'" . (( $attributes_js ? ', ' . $attributes_js : ', {}' )) . ', ' . $content_js . ')';
            }
        }
        // Check if this is an opening tag
        if ( preg_match( '/^<(\\w+)([^>]*)>(.*)$/s', $html, $matches ) ) {
            // Opening tag with content: <tag attributes>content...
            $tag_name = $matches[1];
            $attributes_str = trim( $matches[2] );
            $content = $matches[3];
            // Parse attributes
            $attributes_js = $this->parse_html_attributes( $attributes_str );
            // For opening tags, we need to return the opening element
            // The content will be handled by subsequent nodes
            if ( empty( trim( $content ) ) ) {
                // Just the opening tag
                return "el('" . esc_js( $tag_name ) . "'" . (( $attributes_js ? ', ' . $attributes_js : '' )) . ', ';
            } else {
                // Opening tag with some content
                $content_js = $this->convert_html_to_react_elements( $content );
                return "el('" . esc_js( $tag_name ) . "'" . (( $attributes_js ? ', ' . $attributes_js : ', {}' )) . ', ' . $content_js;
            }
        }
        // Check if this is a closing tag with content
        if ( preg_match( '/^(.*?)<\\/(\\w+)>$/s', $html, $matches ) ) {
            // Content with closing tag: content...</tag>
            $content = $matches[1];
            $tag_name = $matches[2];
            if ( !empty( trim( $content ) ) ) {
                $content_js = $this->convert_html_to_react_elements( $content );
                return $content_js . ')';
            } else {
                return ')';
            }
        }
        // Plain text content - filter out whitespace-only content
        $trimmed_html = trim( $html );
        if ( empty( $trimmed_html ) || preg_match( '/^\\s*$/', $html ) ) {
            // Skip whitespace-only content to avoid React rendering issues
            return 'null';
        }
        return "'" . esc_js( $trimmed_html ) . "'";
    }

    /**
     * Parse HTML attributes string to JavaScript object.
     *
     * @param string $attributes_str HTML attributes string.
     * @return string JavaScript object string.
     */
    private function parse_html_attributes( $attributes_str ) {
        if ( empty( trim( $attributes_str ) ) ) {
            return '';
        }
        $attributes = array();
        // Parse class attribute
        if ( preg_match( '/class=["\']([^"\']*)["\']/', $attributes_str, $matches ) ) {
            $attributes[] = "className: '" . esc_js( $matches[1] ) . "'";
        }
        // Parse id attribute
        if ( preg_match( '/id=["\']([^"\']*)["\']/', $attributes_str, $matches ) ) {
            $attributes[] = "id: '" . esc_js( $matches[1] ) . "'";
        }
        // Parse style attribute - handle both static and dynamic values
        if ( preg_match( '/style=["\']([^"\']*)["\']/', $attributes_str, $matches ) ) {
            $style_content = $matches[1];
            // Check if style contains variable placeholders
            if ( strpos( $style_content, '{{VARIABLE_PLACEHOLDER_' ) !== false ) {
                // Dynamic style - convert to JavaScript object
                $style_js = $this->convert_style_string_to_js_object( $style_content );
                $attributes[] = 'style: ' . $style_js;
            } else {
                // Static style - convert to JavaScript object
                $style_js = $this->convert_static_style_to_js_object( $style_content );
                $attributes[] = 'style: ' . $style_js;
            }
        }
        // Parse other common attributes
        $common_attrs = array(
            'href',
            'src',
            'alt',
            'title',
            'data-*'
        );
        foreach ( $common_attrs as $attr ) {
            if ( $attr === 'data-*' ) {
                // Handle data attributes
                if ( preg_match_all(
                    '/data-([a-zA-Z0-9-]+)=["\']([^"\']*)["\']/',
                    $attributes_str,
                    $matches,
                    PREG_SET_ORDER
                ) ) {
                    foreach ( $matches as $match ) {
                        $data_key = str_replace( '-', '', ucwords( $match[1], '-' ) );
                        $data_key = 'data' . $data_key;
                        $attributes[] = "'" . esc_js( $data_key ) . "': '" . esc_js( $match[2] ) . "'";
                    }
                }
            } elseif ( preg_match( '/' . $attr . '=["\']([^"\']*)["\']/', $attributes_str, $matches ) ) {
                $attributes[] = "'" . esc_js( $attr ) . "': '" . esc_js( $matches[1] ) . "'";
            }
        }
        if ( empty( $attributes ) ) {
            return '{}';
        }
        return '{ ' . implode( ', ', $attributes ) . ' }';
    }

    /**
     * Convert style string with variables to JavaScript object.
     *
     * @param string $style_content Style attribute content with variables.
     * @return string JavaScript style object.
     */
    private function convert_style_string_to_js_object( $style_content ) {
        // Parse CSS properties
        $properties = array();
        $css_parts = explode( ';', $style_content );
        foreach ( $css_parts as $part ) {
            $part = trim( $part );
            if ( empty( $part ) ) {
                continue;
            }
            if ( strpos( $part, ':' ) !== false ) {
                list( $property, $value ) = explode( ':', $part, 2 );
                $property = trim( $property );
                $value = trim( $value );
                // Convert CSS property to camelCase for React
                $js_property = $this->css_property_to_camel_case( $property );
                // Handle variable placeholders in values
                if ( strpos( $value, '{{VARIABLE_PLACEHOLDER_' ) !== false ) {
                    // Replace variable placeholder with actual JavaScript variable access
                    $value = preg_replace_callback( '/\\{\\{VARIABLE_PLACEHOLDER_(\\w+)\\}\\}/', function ( $matches ) {
                        return 'attributes.' . $matches[1];
                    }, $value );
                    $properties[] = "'" . esc_js( $js_property ) . "': " . $value;
                } else {
                    $properties[] = "'" . esc_js( $js_property ) . "': '" . esc_js( $value ) . "'";
                }
            }
        }
        return '{ ' . implode( ', ', $properties ) . ' }';
    }

    /**
     * Convert static style string to JavaScript object.
     *
     * @param string $style_content Static style attribute content.
     * @return string JavaScript style object.
     */
    private function convert_static_style_to_js_object( $style_content ) {
        $properties = array();
        $css_parts = explode( ';', $style_content );
        foreach ( $css_parts as $part ) {
            $part = trim( $part );
            if ( empty( $part ) ) {
                continue;
            }
            if ( strpos( $part, ':' ) !== false ) {
                list( $property, $value ) = explode( ':', $part, 2 );
                $property = trim( $property );
                $value = trim( $value );
                // Convert CSS property to camelCase for React
                $js_property = $this->css_property_to_camel_case( $property );
                $properties[] = "'" . esc_js( $js_property ) . "': '" . esc_js( $value ) . "'";
            }
        }
        return '{ ' . implode( ', ', $properties ) . ' }';
    }

    /**
     * Convert CSS property name to camelCase for React.
     *
     * @param string $property CSS property name.
     * @return string camelCase property name.
     */
    private function css_property_to_camel_case( $property ) {
        // Convert kebab-case to camelCase
        return lcfirst( str_replace( '-', '', ucwords( $property, '-' ) ) );
    }

    /**
     * Apply filter to JavaScript code.
     *
     * @param string $code JavaScript code.
     * @param string $filter_name Filter name.
     * @return string Filtered JavaScript code.
     */
    private function apply_filter_to_code( $code, $filter_name ) {
        if ( isset( $this->filter_mappings[$filter_name] ) ) {
            $mapping = $this->filter_mappings[$filter_name];
            if ( null === $mapping ) {
                // No-op filter (e.g. escape) — return code unchanged
                return $code;
            } elseif ( strpos( $mapping, '(' ) !== false ) {
                // Function call with parentheses
                return str_replace( '()', "({$code})", $mapping );
            } elseif ( strpos( $mapping, '.' ) === 0 ) {
                // Method call or property access
                if ( strpos( $mapping, '()' ) !== false ) {
                    // Method call
                    return "({$code}){$mapping}";
                } else {
                    // Property access
                    return "({$code}){$mapping}";
                }
            } elseif ( $mapping === '||' ) {
                // Default filter
                return "({$code} || '')";
            } elseif ( strpos( $mapping, 'wp.' ) === 0 ) {
                // WordPress function wrapper
                return "{$mapping}({$code})";
            } elseif ( strpos( $mapping, 'Math.' ) === 0 ) {
                // Math function wrapper
                return "{$mapping}({$code})";
            } elseif ( in_array( $mapping, array(
                'Object.keys',
                'Object.values',
                'JSON.stringify',
                'encodeURIComponent',
                'decodeURIComponent'
            ), true ) ) {
                // Global function wrapper
                return "{$mapping}({$code})";
            } else {
                // Complex expressions - handle special cases
                switch ( $filter_name ) {
                    case 'capitalize':
                        return "({$code}).charAt(0).toUpperCase() + ({$code}).slice(1).toLowerCase()";
                    case 'title':
                        return "({$code}).replace(/\\w\\S*/g, (txt) => txt.charAt(0).toUpperCase() + txt.substr(1).toLowerCase())";
                    case 'first':
                        return "({$code})[0]";
                    case 'last':
                        return "({$code}).slice(-1)[0]";
                    default:
                        return "{$mapping}({$code})";
                }
            }
        }
        // Unknown filter - log warning and return unfiltered
        Debug_Logger::log( "Unknown Twig filter in JavaScript generation: {$filter_name}" );
        return $code;
    }

    /**
     * Generate condition code from condition node.
     *
     * @param array $condition Condition node.
     * @param array $context Generation context.
     * @return string JavaScript condition code.
     */
    private function generate_condition_code( $condition, $context = array() ) {
        if ( empty( $condition ) ) {
            return 'true';
        }
        // Handle the expression recursively using generate_expression_js
        return $this->generate_expression_js( $condition, $context );
    }

    /**
     * Generate variable access from node.
     *
     * @param array $node Variable node.
     * @param array $context Generation context.
     * @return string JavaScript variable access code.
     */
    private function generate_variable_access_from_node( $node, $context = array() ) {
        if ( !is_array( $node ) ) {
            return '[]';
        }
        $js = '[]';
        if ( isset( $node['name'] ) ) {
            $js = $this->generate_context_aware_variable_access( $node['name'], $context );
        }
        // Apply filters
        $filters = $node['filters'] ?? array();
        foreach ( $filters as $filter ) {
            if ( is_array( $filter ) && isset( $filter['name'] ) ) {
                // Filter with parameters
                $filter_name = $filter['name'];
                $filter_args = $filter['arguments'] ?? array();
                $js = $this->apply_filter_with_parameters( $js, $filter_name, $filter_args );
            } else {
                // Simple filter (string)
                $filter_name = ( is_string( $filter ) ? $filter : '' );
                $js = $this->apply_filter_to_code( $js, $filter_name );
            }
        }
        return $js;
    }

    /**
     * Wrap JavaScript elements in save function structure.
     *
     * @param string $js_elements JavaScript elements code.
     * @return string Complete save function code.
     */
    private function wrap_in_save_function( $js_elements ) {
        return "function(attributes) {\n\t\treturn [\n\t\t\t{$js_elements}\n\t\t];\n\t}";
    }

    /**
     * Wrap JavaScript elements in function structure with WordPress context.
     *
     * @param string $js_elements JavaScript elements code.
     * @param array  $block_config Block configuration.
     * @param bool   $is_edit Whether this is for the edit function.
     * @return string Complete function code with WordPress integration.
     */
    private function wrap_in_function_with_wordpress_context( $js_elements, $block_config = array(), $is_edit = false ) {
        $wordpress_vars = $this->generate_wordpress_context_variables( $block_config, $is_edit );
        // Return the React element directly, not wrapped in an array
        return "function(attributes) {\n\t\t// WordPress integration variables\n{$wordpress_vars}\n\t\treturn {$js_elements};\n\t}";
    }

    /**
     * Generate WordPress context variables for JavaScript.
     *
     * @param array $block_config Block configuration.
     * @return string JavaScript variable declarations.
     */
    private function generate_wordpress_context_variables( $block_config = array(), $is_edit = false ) {
        $variables = array();
        // wrapper_attributes - use hook in edit, static value or save() in save
        if ( $is_edit ) {
            $variables[] = "\t\tconst wrapper_attributes = {}; // Attributes are handled by the block wrapper in the editor";
        } else {
            $variables[] = "\t\tconst wrapper_attributes = {}; // Attributes are handled by the block wrapper in save()";
        }
        // post - current post context (available in editor context only)
        if ( $is_edit ) {
            $variables[] = "\t\tconst post = (wp.data && wp.data.select && wp.data.select('core/editor')) ? wp.data.select('core/editor').getCurrentPost?.() || {} : {};";
        } else {
            $variables[] = "\t\tconst post = {}; // Post context not available in save function";
        }
        // site - WordPress site information (available in editor context only)
        if ( $is_edit ) {
            $variables[] = "\t\tconst site = (wp.data && wp.data.select && wp.data.select('core')) ? wp.data.select('core').getSite?.() || {} : {};";
        } else {
            $variables[] = "\t\tconst site = {}; // Site context not available in save function";
        }
        // helpers - utility functions
        $variables[] = "\t\tconst helpers = wp.wpbsHelpers || {};";
        return implode( "\n", $variables );
    }

    /**
     * Get WordPress integration variables mapping.
     *
     * @param array $context Generation context.
     * @return array WordPress variables mapping.
     */
    private function get_wordpress_integration_variables( $context = array() ) {
        $variables = array(
            'wrapper_attributes' => 'wrapper_attributes',
            'post'               => 'post',
            'site'               => 'site',
            'helpers'            => 'helpers',
        );
        return apply_filters( 'wpbs_js_generator_integration_variables', $variables, $context );
    }

    /**
     * Convert function parameters from Twig to JavaScript.
     *
     * @param string $params Parameter string from Twig function call.
     * @param array  $context Generation context.
     * @return string JavaScript parameters.
     */
    private function convert_function_parameters( $params, $context ) {
        if ( empty( trim( $params ) ) ) {
            return '';
        }
        // Split parameters by comma (simple approach)
        $param_parts = array_map( 'trim', explode( ',', $params ) );
        $js_params = array();
        foreach ( $param_parts as $param ) {
            // Check if it's a string literal
            if ( preg_match( '/^["\'](.+)["\']$/', $param, $matches ) ) {
                $js_params[] = "'" . esc_js( $matches[1] ) . "'";
            } elseif ( is_numeric( $param ) ) {
                // Numeric literal
                $js_params[] = $param;
            } elseif ( $param === 'true' || $param === 'false' ) {
                // Boolean literal
                $js_params[] = $param;
            } else {
                // Assume it's a variable reference
                $js_params[] = $this->generate_context_aware_variable_access( $param, $context );
            }
        }
        return implode( ', ', $js_params );
    }

    /**
     * Extract variables from attributes schema.
     *
     * @param array $attributes_schema Attributes schema.
     * @return array Array of available variables.
     */
    private function extract_variables_from_schema( $attributes_schema ) {
        $variables = array();
        foreach ( $attributes_schema as $key => $attr ) {
            $variables[$key] = array(
                'type'    => $attr['type'] ?? 'string',
                'default' => $attr['default'] ?? null,
            );
        }
        return $variables;
    }

    /**
     * Optimize repeated attribute access.
     *
     * @param string $js_code JavaScript code.
     * @return string Optimized JavaScript code.
     */
    private function optimize_attribute_access( $js_code ) {
        // This is a placeholder for more sophisticated optimization
        // In a full implementation, this would cache repeated attribute access
        return $js_code;
    }

    /**
     * Validate AST structure before processing.
     *
     * @param array $ast Abstract Syntax Tree.
     * @return array Validation result with 'valid' boolean and optional 'error'.
     */
    private function validate_ast_structure( $ast ) {
        $validation_errors = array();
        // Check if AST is an array
        if ( !is_array( $ast ) ) {
            $validation_errors[] = __( 'AST must be an array', 'wpbits-block-studio' );
        } else {
            // Check for required type field
            if ( !isset( $ast['type'] ) ) {
                $validation_errors[] = __( 'AST missing required "type" field', 'wpbits-block-studio' );
            }
            // Check for nodes array
            if ( !isset( $ast['nodes'] ) ) {
                $validation_errors[] = __( 'AST missing required "nodes" field', 'wpbits-block-studio' );
            } elseif ( !is_array( $ast['nodes'] ) ) {
                $validation_errors[] = __( 'AST "nodes" field must be an array', 'wpbits-block-studio' );
            } else {
                // Validate individual nodes
                foreach ( $ast['nodes'] as $index => $node ) {
                    $node_validation = $this->validate_ast_node( $node, $index );
                    if ( !$node_validation['valid'] ) {
                        $validation_errors[] = sprintf( 
                            /* translators: %1$d: node index, %2$s: error message */
                            __( 'Node %1$d: %2$s', 'wpbits-block-studio' ),
                            $index,
                            $node_validation['error']
                         );
                    }
                }
            }
        }
        if ( empty( $validation_errors ) ) {
            return array(
                'valid' => true,
            );
        }
        return array(
            'valid' => false,
            'error' => implode( '; ', $validation_errors ),
        );
    }

    /**
     * Validate individual AST node.
     *
     * @param mixed $node AST node.
     * @param int   $index Node index for error reporting.
     * @return array Validation result.
     */
    private function validate_ast_node( $node, $index ) {
        if ( !is_array( $node ) ) {
            return array(
                'valid' => false,
                'error' => __( 'Node must be an array', 'wpbits-block-studio' ),
            );
        }
        if ( !isset( $node['type'] ) ) {
            return array(
                'valid' => false,
                'error' => __( 'Node missing required "type" field', 'wpbits-block-studio' ),
            );
        }
        $node_type = $node['type'];
        $valid_types = array(
            'html',
            'variable',
            'conditional',
            'loop',
            'literal',
            'conditional_expr',
            'binary_expr'
        );
        if ( !in_array( $node_type, $valid_types, true ) ) {
            return array(
                'valid' => false,
                'error' => sprintf( 
                    /* translators: %1$s: node type, %2$s: valid types */
                    __( 'Invalid node type "%1$s". Valid types: %2$s', 'wpbits-block-studio' ),
                    $node_type,
                    implode( ', ', $valid_types )
                 ),
            );
        }
        // Type-specific validation
        switch ( $node_type ) {
            case 'variable':
                if ( !isset( $node['name'] ) || empty( $node['name'] ) ) {
                    return array(
                        'valid' => false,
                        'error' => __( 'Variable node missing required "name" field', 'wpbits-block-studio' ),
                    );
                }
                break;
            case 'conditional':
                if ( !isset( $node['condition'] ) ) {
                    return array(
                        'valid' => false,
                        'error' => __( 'Conditional node missing required "condition" field', 'wpbits-block-studio' ),
                    );
                }
                if ( !isset( $node['then'] ) ) {
                    return array(
                        'valid' => false,
                        'error' => __( 'Conditional node missing required "then" field', 'wpbits-block-studio' ),
                    );
                }
                break;
            case 'loop':
                if ( !isset( $node['array'] ) ) {
                    return array(
                        'valid' => false,
                        'error' => __( 'Loop node missing required "array" field', 'wpbits-block-studio' ),
                    );
                }
                if ( !isset( $node['item'] ) ) {
                    return array(
                        'valid' => false,
                        'error' => __( 'Loop node missing required "item" field', 'wpbits-block-studio' ),
                    );
                }
                if ( !isset( $node['body'] ) ) {
                    return array(
                        'valid' => false,
                        'error' => __( 'Loop node missing required "body" field', 'wpbits-block-studio' ),
                    );
                }
                break;
            case 'html':
                if ( !isset( $node['content'] ) ) {
                    return array(
                        'valid' => false,
                        'error' => __( 'HTML node missing required "content" field', 'wpbits-block-studio' ),
                    );
                }
                break;
        }
        return array(
            'valid' => true,
        );
    }

    /**
     * Validate generated JavaScript code.
     *
     * @param string $js_code Generated JavaScript code.
     * @return array Validation result with 'valid' boolean and optional 'error'.
     */
    private function validate_generated_javascript( $js_code ) {
        $validation_errors = array();
        // Check for empty code
        if ( empty( trim( $js_code ) ) ) {
            $validation_errors[] = __( 'Generated JavaScript code is empty', 'wpbits-block-studio' );
        }
        // Remove strings and comments before counting braces/parens to avoid false positives
        // Replace strings with safe placeholders
        $clean_code = preg_replace( '/"([^"\\\\]|\\\\.)*"/', '""', $js_code );
        $clean_code = preg_replace( "/'([^'\\\\]|\\\\.)*'/", "''", $clean_code );
        // Remove block comments
        $clean_code = preg_replace( '/\\/\\*.*?\\*\\//s', '', $clean_code );
        // Remove single line comments
        $clean_code = preg_replace( '/\\/\\/.*/', '', $clean_code );
        // Check for balanced parentheses
        $open_parens = substr_count( $clean_code, '(' );
        $close_parens = substr_count( $clean_code, ')' );
        $paren_count = $open_parens - $close_parens;
        if ( $paren_count !== 0 ) {
            $validation_errors[] = sprintf(
                /* translators: %1$d: parentheses imbalance count */
                __( 'Unbalanced parentheses (open: %1$d, close: %2$d, diff: %3$d)', 'wpbits-block-studio' ),
                $open_parens,
                $close_parens,
                $paren_count
            );
        }
        // Check for balanced brackets
        $open_brackets = substr_count( $clean_code, '[' );
        $close_brackets = substr_count( $clean_code, ']' );
        $bracket_count = $open_brackets - $close_brackets;
        if ( $bracket_count !== 0 ) {
            $validation_errors[] = sprintf(
                /* translators: %1$d: brackets imbalance count */
                __( 'Unbalanced brackets (open: %1$d, close: %2$d, diff: %3$d)', 'wpbits-block-studio' ),
                $open_brackets,
                $close_brackets,
                $bracket_count
            );
        }
        // Check for balanced braces
        $open_braces = substr_count( $clean_code, '{' );
        $close_braces = substr_count( $clean_code, '}' );
        $brace_count = $open_braces - $close_braces;
        if ( $brace_count !== 0 ) {
            $validation_errors[] = sprintf(
                /* translators: %1$d: braces imbalance count */
                __( 'Unbalanced braces (open: %1$d, close: %2$d, diff: %3$d)', 'wpbits-block-studio' ),
                $open_braces,
                $close_braces,
                $brace_count
            );
        }
        // Check for common JavaScript syntax issues
        if ( preg_match( '/\\bundefined\\s*\\(/', $js_code ) ) {
            $validation_errors[] = __( 'Potential undefined function call detected', 'wpbits-block-studio' );
        }
        if ( preg_match( '/\\.\\s*\\.\\s*\\./', $clean_code ) ) {
            $validation_errors[] = __( 'Invalid property access pattern detected', 'wpbits-block-studio' );
        }
        // Check for required function structure
        if ( !preg_match( '/function\\s*\\(\\s*attributes\\s*\\)/', $js_code ) ) {
            $validation_errors[] = __( 'Generated code does not contain required save function structure', 'wpbits-block-studio' );
        }
        // Check for proper return statement (either array, single element, or conditional)
        if ( !preg_match( '/return\\s*[\\[\\w\'\\(]/', $js_code ) ) {
            $validation_errors[] = __( 'Generated function does not contain proper return statement', 'wpbits-block-studio' );
        }
        // Check for potential security issues
        if ( preg_match( '/eval\\s*\\(|Function\\s*\\(|setTimeout\\s*\\(.*string|setInterval\\s*\\(.*string/', $js_code ) ) {
            $validation_errors[] = __( 'Potential security issue: dynamic code execution detected', 'wpbits-block-studio' );
        }
        if ( empty( $validation_errors ) ) {
            return array(
                'valid' => true,
            );
        }
        return array(
            'valid' => false,
            'error' => implode( '; ', $validation_errors ),
        );
    }

    /**
     * Create detailed error message with context.
     *
     * @param string $message Main error message.
     * @param string $details Detailed error information.
     * @param array  $context Additional context information.
     * @return string Formatted error message.
     */
    private function create_detailed_error( $message, $details, $context = array() ) {
        $error_data = array_merge( $this->error_context, $context );
        $error_message = sprintf( 
            /* translators: %1$s: main error message, %2$s: detailed error */
            __( '%1$s: %2$s', 'wpbits-block-studio' ),
            $message,
            $details
         );
        if ( $this->debug_mode ) {
            $error_message .= "\n\n" . __( 'Debug Information:', 'wpbits-block-studio' ) . "\n";
            foreach ( $error_data as $key => $value ) {
                if ( is_array( $value ) || is_object( $value ) ) {
                    $value = wp_json_encode( $value, JSON_PRETTY_PRINT );
                }
                $error_message .= sprintf( "- %s: %s\n", ucfirst( str_replace( '_', ' ', $key ) ), $value );
            }
        }
        // Log error for debugging
        $this->log_error( $message, $details, $error_data );
        return $error_message;
    }

    /**
     * Log debug information.
     *
     * @param string $message Debug message.
     * @param array  $context Debug context.
     */
    private function log_debug( $message, $context = array() ) {
        if ( !$this->debug_mode ) {
            return;
        }
        $log_message = '[JavaScript Code Generator] ' . $message;
        if ( !empty( $context ) ) {
            $log_message .= ' | Context: ' . wp_json_encode( $context );
        }
        Debug_Logger::log( $log_message );
    }

    /**
     * Log error information.
     *
     * @param string $message Error message.
     * @param string $details Error details.
     * @param array  $context Error context.
     */
    private function log_error( $message, $details, $context = array() ) {
        $log_message = '[JavaScript Code Generator ERROR] ' . $message . ': ' . $details;
        if ( !empty( $context ) ) {
            $log_message .= ' | Context: ' . wp_json_encode( $context );
        }
        Debug_Logger::log( $log_message );
    }

}
