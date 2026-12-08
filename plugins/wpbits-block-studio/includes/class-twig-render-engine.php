<?php

/**
 * Twig Render Engine
 *
 * Handles rendering of Twig templates for blocks with error handling and security.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */
namespace WPBitsBlockStudio;

use WPBitsBlockStudio\Traits\Singleton;
use WPBitsBlockStudio\Vendor\Twig\Environment;
use WPBitsBlockStudio\Vendor\Twig\Extension\SandboxExtension;
use WPBitsBlockStudio\Vendor\Twig\Sandbox\SecurityPolicy;
use WPBitsBlockStudio\Vendor\Twig\TwigFilter;
use WPBitsBlockStudio\Vendor\Twig\TwigFunction;
use WPBitsBlockStudio\Vendor\Twig\Markup;
use WPBitsBlockStudio\Vendor\Twig\Error\Error as TwigError;
// Exit if accessed directly.
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Twig Render Engine class
 *
 * Renders blocks using Twig templates with WordPress context and security sandbox.
 *
 * @since 1.0.0
 */
class Twig_Render_Engine {
    use Singleton;
    /**
     * Track if extensions have been registered
     *
     * @var bool
     */
    private $extensions_registered = false;

    /**
     * Render block using Twig template
     *
     * @since 1.0.0
     *
     * @param string $template   Twig template code.
     * @param array  $attributes Block attributes.
     * @param string $content    Block content.
     * @param object $block      WP_Block instance.
     * @param bool   $is_dynamic Whether the block is dynamic. Default true for backward compatibility.
     * @return string Rendered HTML output.
     */
    public function render_block(
        $template,
        $attributes,
        $content,
        $block,
        $is_dynamic = true
    ) {
        // Start performance monitoring.
        $start_time = microtime( true );
        $memory_start = memory_get_usage();
        $query_start = 0;
        // Track query count if available.
        global $wpdb;
        if ( isset( $wpdb->num_queries ) ) {
            $query_start = $wpdb->num_queries;
        }
        try {
            // Get Timber integration instance (lazy loading).
            $timber = Timber_Integration::instance();
            // Check if Timber is available.
            if ( !$timber->is_timber_available() ) {
                return $this->get_fallback_message();
            }
            // Get Twig environment (cached per request).
            // Extensions and sandbox are already applied in Timber_Integration during initialization.
            $twig = $timber->get_twig_environment();
            if ( !$twig ) {
                return $this->get_fallback_message();
            }
            // Prepare context data.
            $context = $this->prepare_context(
                $attributes,
                $content,
                $block,
                $is_dynamic
            );
            // Render template.
            if ( str_ends_with( $template, '.twig' ) && !str_contains( $template, "\n" ) ) {
                $output = $twig->render( $template, $context );
            } else {
                $output = '';
                $output = '<!-- String templates are not supported -->';
            }
            // Log performance metrics if WP_DEBUG is enabled.
            $this->log_performance_metrics(
                $start_time,
                $memory_start,
                $query_start,
                $block
            );
            return $output;
        } catch ( \WPBitsBlockStudio\Vendor\Twig\Sandbox\SecurityNotAllowedTagError $e ) {
            // Handle blocked tag violations.
            $this->handle_security_violation( $e, $template, $attributes );
            return $this->get_security_error_message( $e );
        } catch ( \WPBitsBlockStudio\Vendor\Twig\Sandbox\SecurityNotAllowedFunctionError $e ) {
            // Handle blocked function violations.
            $this->handle_security_violation( $e, $template, $attributes );
            return $this->get_security_error_message( $e );
        } catch ( \WPBitsBlockStudio\Vendor\Twig\Sandbox\SecurityNotAllowedFilterError $e ) {
            // Handle blocked filter violations.
            $this->handle_security_violation( $e, $template, $attributes );
            return $this->get_security_error_message( $e );
        } catch ( \WPBitsBlockStudio\Vendor\Twig\Sandbox\SecurityError $e ) {
            // Handle other security violations.
            $this->handle_security_violation( $e, $template, $attributes );
            return $this->get_security_error_message( $e );
        } catch ( TwigError $e ) {
            // Log Twig-specific errors.
            // Twig-specific error.
            return $this->get_fallback_message( $e );
        } catch ( \Exception $e ) {
            // Log general exceptions.
            // General exception.
            return $this->get_fallback_message( $e );
        }
    }

    /**
     * Prepare context data for Twig template
     *
     * Builds context array with block attributes, WordPress data, and helper functions.
     *
     * @since 1.0.0
     *
     * @param array  $attributes Block attributes.
     * @param string $content    Block content.
     * @param object $block      WP_Block instance.
     * @param bool   $is_dynamic Whether the block is dynamic. Default true for backward compatibility.
     * @return array Context data array.
     */
    public function prepare_context(
        $attributes,
        $content,
        $block,
        $is_dynamic = true
    ) {
        $context = array();
        // Add block content first (can be overridden by attributes).
        $context['content'] = $content;
        // Process block attributes and apply lazy loading/formatting.
        // Use optimized method with lazy loading and caching.
        if ( is_array( $attributes ) ) {
            $processed_attributes = $this->enhance_block_attributes_optimized( $attributes, $block );
            $context = array_merge( $context, $processed_attributes );
        }
        // Add wrapper attributes (safe-marked so autoescape leaves them intact).
        $context['wrapper_attributes'] = new Markup(\get_block_wrapper_attributes(), 'UTF-8');
        // Add WordPress post context.
        $context['post'] = $this->get_post_context();
        // Add site context.
        $context['site'] = $this->get_site_context();
        // Add helper functions.
        $context['helpers'] = $this->get_helper_functions();
        /**
         * Filter the Twig template context data.
         *
         * @since 1.0.0
         *
         * @param array  $context    Context data array.
         * @param array  $attributes Block attributes.
         * @param string $content    Block content.
         * @param object $block      WP_Block instance.
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        return \apply_filters(
            'wpbs_twig_context',
            $context,
            $attributes,
            $content,
            $block
        );
    }

    /**
     * Enhance block attributes (OPTIMIZED VERSION)
     *
     * Converts array and custom lookup fields to lazy loadable object proxies.
     * Uses Schema_Cache_Manager for O(1) schema lookup and Request_Cache for data caching.
     * Also applies automatic date formatting for date/datetime/time fields.
     *
     * @since 1.0.0
     *
     * @param array  $attributes Block attributes.
     * @param object $block      WP_Block instance.
     * @return array Processed attributes with proxies and formatted dates.
     */
    private function enhance_block_attributes_optimized( $attributes, $block ) {
        // Get schema manager instance.
        $schema_manager = Schema_Cache_Manager::instance();
        $block_name = ( isset( $block->name ) ? $block->name : '' );
        // O(1) schema lookup with caching.
        $block_schema = $schema_manager->get_schema( $block_name );
        // If no schema found, try fallback to block.json.
        if ( !$block_schema || empty( $block_schema['attributes'] ) ) {
            // Try to get schema from block type registration.
            $registry = \WP_Block_Type_Registry::get_instance();
            $block_type = $registry->get_registered( $block_name );
            if ( $block_type && !empty( $block_type->attributes ) ) {
                // Use attributes from block.json.
                $block_schema = array(
                    'attributes' => array(),
                );
                // Convert WP_Block_Type attributes to our schema format.
                // IMPORTANT: Keep the attribute name as the array key
                foreach ( $block_type->attributes as $attr_name => $attr_config ) {
                    if ( isset( $attr_config['wpbs'] ) ) {
                        $block_schema['attributes'][$attr_name] = array_merge( array(
                            'name' => $attr_name,
                        ), $attr_config['wpbs'] );
                    }
                }
                Debug_Logger::log( "[Twig Render] Using block.json schema, found " . count( $block_schema['attributes'] ) . " attributes" );
            }
            // If still no schema, return attributes as-is.
            if ( empty( $block_schema['attributes'] ) ) {
                Debug_Logger::log( sprintf( '[Twig_Render_Engine] No schema found for block: %s', $block_name ) );
                return $attributes;
            }
        } else {
            Debug_Logger::log( "[Twig Render] Using cached schema, found " . count( $block_schema['attributes'] ) . " attributes" );
        }
        $processed_attributes = $attributes;
        // Process each attribute to check for fields needing formatting.
        foreach ( $block_schema['attributes'] as $attr_key => $attr_config ) {
            $control_type = ( isset( $attr_config['control'] ) ? $attr_config['control'] : null );
            // Get the attribute name - try multiple possible keys.
            // IMPORTANT: For block.json format, the attribute name is the array KEY, not a property
            $attr_name = null;
            if ( isset( $attr_config['name'] ) && !empty( $attr_config['name'] ) ) {
                $attr_name = $attr_config['name'];
            } elseif ( is_string( $attr_key ) && !is_numeric( $attr_key ) ) {
                // Use the array key as the attribute name (this is the case for block.json)
                $attr_name = $attr_key;
            } elseif ( isset( $attr_config['key'] ) && !empty( $attr_config['key'] ) ) {
                $attr_name = $attr_config['key'];
            } elseif ( isset( $attr_config['label'] ) && !empty( $attr_config['label'] ) ) {
                // Fallback to label if name/key not available.
                $attr_name = $attr_config['label'];
            }
            // Process date/datetime/time fields with automatic formatting
            if ( in_array( $control_type, array('date-picker', 'datetime-picker', 'time-picker'), true ) && $attr_name ) {
                $date_value = ( isset( $attributes[$attr_name] ) ? $attributes[$attr_name] : null );
                if ( $date_value && !empty( $date_value ) ) {
                    // Get the format setting from the attribute config
                    $ui_format = null;
                    if ( $control_type === 'date-picker' && isset( $attr_config['dateFormat'] ) ) {
                        $ui_format = $attr_config['dateFormat'];
                    } elseif ( $control_type === 'datetime-picker' && isset( $attr_config['datetimeFormat'] ) ) {
                        $ui_format = $attr_config['datetimeFormat'];
                    } elseif ( $control_type === 'time-picker' && isset( $attr_config['timeFormat'] ) ) {
                        $ui_format = $attr_config['timeFormat'];
                    }
                    // Apply automatic date formatting
                    if ( $ui_format ) {
                        $formatted_value = $this->format_date_value( $date_value, $ui_format, $control_type );
                        $processed_attributes[$attr_name] = $formatted_value;
                    }
                }
            }
        }
        // end foreach $block_schema['attributes']
        return $processed_attributes;
    }

    /**
     * Format date value based on UI format setting.
     *
     * Automatically formats date/datetime/time values based on the attribute's format setting.
     * Converts UI format (like "MM/DD/YYYY") to PHP date format and applies it.
     *
     * @since 1.0.0
     *
     * @param string $date_value   Date value (ISO 8601 format or HH:mm for time).
     * @param string $ui_format    UI format string (e.g., "MM/DD/YYYY", "DD-MM-YYYY HH:mm").
     * @param string $control_type Control type (date-picker, datetime-picker, time-picker).
     * @return string Formatted date string.
     */
    private function format_date_value( $date_value, $ui_format, $control_type ) {
        // For time picker, return as-is since it's already in HH:mm format
        if ( $control_type === 'time-picker' ) {
            return $date_value;
        }
        // Convert UI format to PHP date format
        $php_format = $this->convert_ui_date_format_to_php( $ui_format );
        // Parse the date value
        $timestamp = strtotime( $date_value );
        if ( $timestamp === false ) {
            // If parsing fails, return original value
            return $date_value;
        }
        // Format the date using PHP date function
        $formatted = gmdate( $php_format, $timestamp );
        return $formatted;
    }

    /**
     * Convert UI date format to PHP date format.
     *
     * Converts common UI date format strings (like "MM/DD/YYYY") to PHP date() format strings (like "m/d/Y").
     *
     * @since 1.0.0
     *
     * @param string $ui_format UI date format string.
     * @return string PHP date format string.
     */
    private function convert_ui_date_format_to_php( $ui_format ) {
        // Common UI format to PHP format mappings
        $format_map = array(
            'YYYY' => 'Y',
            'YY'   => 'y',
            'MMMM' => 'F',
            'MMM'  => 'M',
            'MM'   => 'm',
            'M'    => 'n',
            'DD'   => 'd',
            'D'    => 'j',
            'HH'   => 'H',
            'H'    => 'G',
            'hh'   => 'h',
            'h'    => 'g',
            'mm'   => 'i',
            'ss'   => 's',
            'A'    => 'A',
            'a'    => 'a',
        );
        // Sort by length (longest first) to avoid partial replacements
        $patterns = array_keys( $format_map );
        usort( $patterns, function ( $a, $b ) {
            return strlen( $b ) - strlen( $a );
        } );
        $php_format = $ui_format;
        foreach ( $patterns as $pattern ) {
            $php_format = str_replace( $pattern, $format_map[$pattern], $php_format );
        }
        return $php_format;
    }

    /**
     * Get post context data
     *
     * @since 1.0.0
     *
     * @return array Post context data.
     */
    private function get_post_context() {
        $post_data = array();
        if ( \is_singular() ) {
            $post = \get_post();
            if ( $post ) {
                $post_data = array(
                    'ID'        => $post->ID,
                    'title'     => \get_the_title( $post ),
                    'permalink' => \get_permalink( $post ),
                    'excerpt'   => \get_the_excerpt( $post ),
                    'date'      => \get_the_date( '', $post ),
                    'author'    => array(
                        'ID'   => $post->post_author,
                        'name' => \get_the_author_meta( 'display_name', $post->post_author ),
                    ),
                );
            }
        }
        return $post_data;
    }

    /**
     * Get site context data
     *
     * @since 1.0.0
     *
     * @return array Site context data.
     */
    private function get_site_context() {
        return array(
            'name'        => \get_bloginfo( 'name' ),
            'description' => \get_bloginfo( 'description' ),
            'url'         => \get_bloginfo( 'url' ),
            'language'    => \get_bloginfo( 'language' ),
        );
    }

    /**
     * Get helper functions for templates
     *
     * @since 1.0.0
     *
     * @return array Helper functions.
     */
    private function get_helper_functions() {
        return array(
            'get_image_url' => function ( $id, $size = 'full' ) {
                return \wp_get_attachment_image_url( $id, $size );
            },
            'format_date'   => function ( $date, $format = '' ) {
                if ( empty( $format ) ) {
                    $format = \get_option( 'date_format' );
                }
                return \date_i18n( $format, strtotime( $date ) );
            },
            'get_post_meta' => function ( $post_id, $key = '', $single = false ) {
                return \get_post_meta( $post_id, $key, $single );
            },
            'get_post'      => function ( $post_id ) {
                $post = \get_post( $post_id );
                if ( $post ) {
                    $basic_data = array(
                        'id'        => $post->ID,
                        'title'     => \get_the_title( $post ),
                        'url'       => \get_permalink( $post ),
                        'thumbnail' => ( \get_the_post_thumbnail_url( $post, 'medium' ) ?: '' ),
                    );
                    return $basic_data;
                }
                return null;
            },
            'get_posts'     => function ( $args = array() ) {
                $defaults = array(
                    'numberposts' => 5,
                    'post_status' => 'publish',
                );
                $args = array_merge( $defaults, $args );
                $posts = \get_posts( $args );
                $post_objects = array();
                foreach ( $posts as $post ) {
                    $basic_data = array(
                        'id'        => $post->ID,
                        'title'     => \get_the_title( $post ),
                        'url'       => \get_permalink( $post ),
                        'thumbnail' => ( \get_the_post_thumbnail_url( $post, 'medium' ) ?: '' ),
                    );
                    $post_objects[] = $basic_data;
                }
                return $post_objects;
            },
            'truncate'      => function ( $text, $length = 100, $suffix = '...' ) {
                if ( strlen( $text ) <= $length ) {
                    return $text;
                }
                return substr( $text, 0, $length ) . $suffix;
            },
        );
    }

    /**
     * Apply sandbox restrictions to Twig environment
     *
     * Configures security policy to restrict dangerous operations.
     * Now uses Twig_Security_Manager for centralized security policy management.
     *
     * @since 1.0.0
     *
     * @param Environment $twig Twig environment instance.
     * @return void
     */
    public function apply_sandbox( $twig ) {
        // Check if sandbox extension is already registered.
        if ( $twig->hasExtension( SandboxExtension::class ) ) {
            return;
        }
        // Use centralized security policy from Twig_Security_Manager.
        $this->apply_security_policy( $twig );
    }

    /**
     * Apply security policy to Twig environment
     *
     * Configures Twig sandbox with current security policy from Twig_Security_Manager.
     * Removes dangerous tags (include, source, extends) by default.
     *
     * @since 1.0.0
     *
     * @param Environment $twig Twig environment instance.
     * @return void
     */
    public function apply_security_policy( $twig ) {
        // Get security manager instance.
        $security_manager = Twig_Security_Manager::instance();
        // Get current security policy.
        $policy_config = $security_manager->get_security_policy();
        // Extract policy components.
        $allowed_tags = ( isset( $policy_config['tags'] ) ? $policy_config['tags'] : array() );
        $allowed_filters = ( isset( $policy_config['filters'] ) ? $policy_config['filters'] : array() );
        $allowed_functions = ( isset( $policy_config['functions'] ) ? $policy_config['functions'] : array() );
        $allowed_methods = ( isset( $policy_config['methods'] ) ? $policy_config['methods'] : array() );
        $allowed_properties = ( isset( $policy_config['properties'] ) ? $policy_config['properties'] : array() );
        /**
         * Filter allowed Twig tags.
         *
         * This filter allows developers to customize which Twig control structures
         * and tags are permitted in templates. By default, dangerous tags like
         * 'include', 'source', and 'extends' are excluded for security.
         *
         * WARNING: Adding file inclusion tags (include, source, extends) can introduce
         * security vulnerabilities. Only enable these with strict path validation.
         *
         * @since 1.0.0
         *
         * @param array $allowed_tags Array of allowed tag names.
         *
         * @example
         * ```php
         * add_filter( 'wpbs_twig_allowed_tags', function( $tags ) {
         *     // Add a custom tag (ensure it's safe first)
         *     $tags[] = 'my_custom_tag';
         *     return $tags;
         * } );
         * ```
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        $allowed_tags = \apply_filters( 'wpbs_twig_allowed_tags', $allowed_tags );
        /**
         * Filter allowed Twig filters.
         *
         * This filter allows developers to customize which Twig filters are
         * permitted in templates. By default, safe WordPress escaping filters
         * and common Twig filters are included.
         *
         * @since 1.0.0
         *
         * @param array $allowed_filters Array of allowed filter names.
         *
         * @example
         * ```php
         * add_filter( 'wpbs_twig_allowed_filters', function( $filters ) {
         *     // Add a custom safe filter
         *     $filters[] = 'my_safe_filter';
         *     return $filters;
         * } );
         * ```
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        $allowed_filters = \apply_filters( 'wpbs_twig_allowed_filters', $allowed_filters );
        /**
         * Filter allowed Twig functions.
         *
         * This filter allows developers to customize which PHP functions can be
         * called from Twig templates. By default, only safe WordPress functions
         * and basic Twig functions are included.
         *
         * WARNING: Adding functions that access the file system, execute code,
         * or perform network operations can introduce serious security vulnerabilities.
         * Only add functions you have thoroughly vetted for security.
         *
         * @since 1.0.0
         *
         * @param array $allowed_functions Array of allowed function names.
         *
         * @example
         * ```php
         * add_filter( 'wpbs_twig_allowed_functions', function( $functions ) {
         *     // Add a custom safe WordPress function
         *     $functions[] = 'get_post_meta';
         *     return $functions;
         * } );
         * ```
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        $allowed_functions = \apply_filters( 'wpbs_twig_allowed_functions', $allowed_functions );
        // Create security policy.
        $policy = new SecurityPolicy(
            $allowed_tags,
            $allowed_filters,
            $allowed_methods,
            $allowed_properties,
            $allowed_functions
        );
        // Add sandbox extension.
        $sandbox = new SandboxExtension($policy, true);
        $twig->addExtension( $sandbox );
        // Enable sandbox.
        $sandbox->enableSandbox();
        /**
         * Action hook after sandbox is applied.
         *
         * @since 1.0.0
         *
         * @param Environment     $twig   Twig environment.
         * @param SecurityPolicy  $policy Security policy.
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        \do_action( 'wpbs_twig_sandbox_applied', $twig, $policy );
    }

    /**
     * Validate template against security rules before rendering
     *
     * Performs pre-render validation to detect security violations early.
     *
     * @since 1.0.0
     *
     * @param string $template Template code to validate.
     * @return array {
     *     Validation result.
     *
     *     @type bool  $valid      Whether template is valid.
     *     @type array $violations Array of violation details.
     * }
     */
    public function validate_template_security( $template ) {
        $violations = array();
        // Get security manager instance.
        $security_manager = Twig_Security_Manager::instance();
        // Check for dangerous tags.
        $dangerous_tags = array('include', 'source', 'extends');
        foreach ( $dangerous_tags as $tag ) {
            if ( !$security_manager->is_tag_allowed( $tag ) ) {
                // Check if template contains this tag.
                if ( preg_match( '/\\{%\\s*' . preg_quote( $tag, '/' ) . '\\s+/i', $template ) ) {
                    $violations[] = array(
                        'type'    => 'blocked_tag',
                        'item'    => $tag,
                        'message' => sprintf( 
                            /* translators: %1$s: tag name */
                            \__( 'The tag "%1$s" is not allowed in templates for security reasons.', 'wpbits-block-studio' ),
                            $tag
                         ),
                    );
                }
            }
        }
        // Check for dangerous functions.
        $dangerous_functions = $security_manager->get_dangerous_functions();
        foreach ( $dangerous_functions as $function ) {
            // Check if template contains this function call.
            if ( preg_match( '/\\b' . preg_quote( $function, '/' ) . '\\s*\\(/i', $template ) ) {
                $violations[] = array(
                    'type'    => 'blocked_function',
                    'item'    => $function,
                    'message' => sprintf( 
                        /* translators: %1$s: function name */
                        \__( 'The function "%1$s" is blocked for security reasons.', 'wpbits-block-studio' ),
                        $function
                     ),
                );
            }
        }
        return array(
            'valid'      => empty( $violations ),
            'violations' => $violations,
        );
    }

    /**
     * Register custom WordPress extensions
     *
     * Adds WordPress-specific filters and functions to Twig.
     *
     * @since 1.0.0
     *
     * @param Environment $twig Twig environment instance.
     * @return void
     */
    public function register_custom_extensions( $twig ) {
        // Check if custom filters are already registered by checking for one of them.
        $filters = $twig->getFilters();
        if ( isset( $filters['wp_kses_post'] ) ) {
            return;
        }
        // Add custom filters.
        $twig->addFilter( new TwigFilter('wp_kses_post', function ( $content ) {
            return \wp_kses_post( $content );
        }, array(
            'is_safe' => array('html'),
        )) );
        $twig->addFilter( new TwigFilter('esc_html', function ( $text ) {
            return \esc_html( $text );
        }, array(
            'is_safe' => array('html'),
        )) );
        $twig->addFilter( new TwigFilter('esc_attr', function ( $text ) {
            return \esc_attr( $text );
        }, array(
            'is_safe' => array('html'),
        )) );
        $twig->addFilter( new TwigFilter('esc_url', function ( $url ) {
            return \esc_url( $url );
        }, array(
            'is_safe' => array('html'),
        )) );
        // Add custom functions.
        $twig->addFunction( new TwigFunction('get_permalink', function ( $post = 0 ) {
            return \get_permalink( $post );
        }) );
        $twig->addFunction( new TwigFunction('get_the_title', function ( $post = 0 ) {
            return \get_the_title( $post );
        }) );
        $twig->addFunction( new TwigFunction('wpbs_first_truthy', function ( $a, $b ) {
            return ( $a ?: $b );
        }) );
        // Register the Or Node Visitor to transform OrBinary nodes in output context.
        require_once WPBS_PLUGIN_DIR . 'includes/class-twig-or-node-visitor.php';
        $twig->addNodeVisitor( new Twig_Or_Node_Visitor() );
        /**
         * Action hook after custom extensions are registered.
         *
         * @since 1.0.0
         *
         * @param Environment $twig Twig environment.
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        \do_action( 'wpbs_twig_extensions_registered', $twig );
    }

    /**
     * Handle security violation with enhanced logging
     *
     * Logs detailed information about security policy violations using Twig_Violation_Logger.
     *
     * @since 1.0.0
     *
     * @param \WPBitsBlockStudio\Vendor\Twig\Sandbox\SecurityError $exception Security exception.
     * @param string                      $template  Template code that caused violation.
     * @param array                       $attributes Block attributes.
     * @return void
     */
    private function handle_security_violation( $exception, $template, $attributes ) {
        // Get current user info.
        $user_id = \get_current_user_id();
        $user_info = ( $user_id ? \get_userdata( $user_id ) : null );
        // Determine violation type based on exception class.
        $violation_type = 'security_error';
        if ( $exception instanceof \WPBitsBlockStudio\Vendor\Twig\Sandbox\SecurityNotAllowedTagError ) {
            $violation_type = 'blocked_tag';
        } elseif ( $exception instanceof \WPBitsBlockStudio\Vendor\Twig\Sandbox\SecurityNotAllowedFunctionError ) {
            $violation_type = 'blocked_function';
        } elseif ( $exception instanceof \WPBitsBlockStudio\Vendor\Twig\Sandbox\SecurityNotAllowedFilterError ) {
            $violation_type = 'blocked_filter';
        }
        // Build violation data for logger.
        $violation_data = array(
            'type'          => $violation_type,
            'message'       => $exception->getMessage(),
            'template_hash' => md5( $template ),
            'line_number'   => ( method_exists( $exception, 'getTemplateLine' ) ? $exception->getTemplateLine() : null ),
            'user_id'       => $user_id,
            'ip_address'    => $this->get_client_ip(),
        );
        // Log to violation logger if available.
        if ( class_exists( 'WPBitsBlockStudio\\Twig_Violation_Logger' ) ) {
            $violation_logger = Twig_Violation_Logger::instance();
            $violation_logger->log_violation( $violation_data );
        }
        // Security violation detected.
        /**
         * Action hook when security violation is detected.
         *
         * This action fires whenever a Twig template violates the security policy,
         * such as attempting to use blocked tags, functions, or filters. Use this
         * hook to implement custom monitoring, alerting, or logging.
         *
         * @since 1.0.0
         *
         * @param \WPBitsBlockStudio\Vendor\Twig\Sandbox\SecurityError $exception Security exception object.
         * @param array                       $violation_data {
         *     Violation details.
         *
         *     @type string $type          Violation type (blocked_tag, blocked_function, blocked_filter).
         *     @type string $message       Exception message.
         *     @type string $template_hash MD5 hash of the template code.
         *     @type int    $line_number   Line number where violation occurred.
         *     @type int    $user_id       User ID who triggered the violation.
         *     @type string $ip_address    IP address of the request.
         * }
         * @param string                      $template Template code that caused the violation.
         *
         * @example
         * ```php
         * add_action( 'wpbs_twig_security_violation', function( $exception, $data, $template ) {
         *     // Send alert email to admin
         *     if ( $data['type'] === 'blocked_function' ) {
         *         wp_mail(
         *             get_option( 'admin_email' ),
         *             'Security Alert: Blocked Function Attempt',
         *             sprintf( 'User %d attempted to use blocked function: %s', $data['user_id'], $exception->getMessage() )
         *         );
         *     }
         * }, 10, 3 );
         * ```
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        \do_action(
            'wpbs_twig_security_violation',
            $exception,
            $violation_data,
            $template
        );
    }

    /**
     * Get user-friendly security error message
     *
     * Returns appropriate error message based on user capabilities and violation type.
     *
     * @since 1.0.0
     *
     * @param \WPBitsBlockStudio\Vendor\Twig\Sandbox\SecurityError $exception Security exception.
     * @return string Error message HTML.
     */
    private function get_security_error_message( $exception ) {
        // For non-privileged users, return minimal error.
        if ( !\current_user_can( 'edit_posts' ) ) {
            return '<!-- Template rendering error: Security policy violation -->';
        }
        // Determine violation type and get specific details.
        $violation_type = \esc_html_x( 'Security Policy Violation', 'default violation type', 'wpbits-block-studio' );
        $violation_item = '';
        $solution = '';
        if ( $exception instanceof \WPBitsBlockStudio\Vendor\Twig\Sandbox\SecurityNotAllowedTagError ) {
            $violation_type = \esc_html__( 'Blocked Tag', 'wpbits-block-studio' );
            // Try to extract tag name from exception message.
            if ( preg_match( '/Tag "([^"]+)"/', $exception->getMessage(), $matches ) ) {
                $violation_item = $matches[1];
            }
            $solution = \esc_html__( 'Remove the blocked tag from your template or contact your administrator to enable it with proper security controls.', 'wpbits-block-studio' );
        } elseif ( $exception instanceof \WPBitsBlockStudio\Vendor\Twig\Sandbox\SecurityNotAllowedFunctionError ) {
            $violation_type = \esc_html__( 'Blocked Function', 'wpbits-block-studio' );
            // Try to extract function name.
            if ( method_exists( $exception, 'getFunctionName' ) ) {
                $violation_item = $exception->getFunctionName();
            } elseif ( preg_match( '/function "([^"]+)"/', $exception->getMessage(), $matches ) ) {
                $violation_item = $matches[1];
            }
            $solution = \esc_html__( 'Use an allowed WordPress function instead, or contact your administrator to whitelist this function if it is safe.', 'wpbits-block-studio' );
        } elseif ( $exception instanceof \WPBitsBlockStudio\Vendor\Twig\Sandbox\SecurityNotAllowedFilterError ) {
            $violation_type = \esc_html__( 'Blocked Filter', 'wpbits-block-studio' );
            // Try to extract filter name.
            if ( method_exists( $exception, 'getFilterName' ) ) {
                $violation_item = $exception->getFilterName();
            } elseif ( preg_match( '/filter "([^"]+)"/', $exception->getMessage(), $matches ) ) {
                $violation_item = $matches[1];
            }
            /* translators: "Twig" is a template engine name and should not be translated */
            $solution = \esc_html__( 'Use an allowed Twig filter instead, or contact your administrator to whitelist this filter.', 'wpbits-block-studio' );
        } else {
            $solution = \esc_html__( 'Review your template for security violations and contact your administrator if you need additional permissions.', 'wpbits-block-studio' );
        }
        // Get line number if available.
        $line_number = ( method_exists( $exception, 'getTemplateLine' ) ? $exception->getTemplateLine() : null );
        // Build detailed error message for administrators.
        $error_html = '<div class="wpbs-security-error" style="padding: 1rem; background: #fff3cd; border: 1px solid #ffc107; border-left: 4px solid #ff9800; border-radius: 4px; color: #856404; margin: 1rem 0;">';
        $error_html .= '<h4 style="margin: 0 0 0.5rem 0; color: #856404;">' . \esc_html_x( 'Security Policy Violation', 'error message heading', 'wpbits-block-studio' ) . '</h4>';
        /* translators: %1$s: violation type */
        $error_html .= sprintf( '<p style="margin: 0.5rem 0;"><strong>%1$s</strong></p>', sprintf( \esc_html__( 'Type: %1$s', 'wpbits-block-studio' ), \esc_html( $violation_type ) ) );
        if ( $violation_item ) {
            /* translators: %1$s: violation item */
            $error_html .= sprintf( '<p style="margin: 0.5rem 0;"><strong>%1$s</strong> <code>%2$s</code></p>', \esc_html__( 'Item:', 'wpbits-block-studio' ), \esc_html( $violation_item ) );
        }
        /* translators: %1$s: error details */
        $error_html .= sprintf( '<p style="margin: 0.5rem 0;"><strong>%1$s</strong> %2$s</p>', \esc_html__( 'Details:', 'wpbits-block-studio' ), \esc_html( $exception->getMessage() ) );
        if ( $line_number ) {
            /* translators: %1$s: line number */
            $error_html .= sprintf( '<p style="margin: 0.5rem 0;"><strong>%1$s</strong> %2$s</p>', \esc_html__( 'Line:', 'wpbits-block-studio' ), \esc_html( $line_number ) );
        }
        if ( $solution ) {
            /* translators: %1$s: solution text */
            $error_html .= sprintf( '<p style="margin: 0.5rem 0;"><strong>%1$s</strong> %2$s</p>', \esc_html__( 'Solution:', 'wpbits-block-studio' ), $solution );
        }
        $error_html .= '<p style="margin: 0.5rem 0 0 0; font-size: 0.875rem; opacity: 0.8;">' . \esc_html__( 'This violation has been logged for security review.', 'wpbits-block-studio' ) . '</p>';
        $error_html .= '</div>';
        return $error_html;
    }

    /**
     * Get client IP address
     *
     * @since 1.0.0
     *
     * @return string Client IP address.
     */
    private function get_client_ip() {
        $ip = '';
        if ( !empty( $_SERVER['HTTP_CLIENT_IP'] ) ) {
            $ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CLIENT_IP'] ) );
        } elseif ( !empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
            $ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
        } elseif ( !empty( $_SERVER['REMOTE_ADDR'] ) ) {
            $ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
        }
        return $ip;
    }

    /**
     * Get list of dangerous PHP functions that should be blocked
     *
     * Returns array of PHP function names that pose security risks.
     *
     * @since 1.0.0
     *
     * @return array Array of dangerous function names.
     */
    public function get_dangerous_functions() {
        $dangerous_functions = array(
            // Code execution.
            'eval',
            'exec',
            'system',
            'shell_exec',
            'passthru',
            'popen',
            'proc_open',
            'pcntl_exec',
            'assert',
            'create_function',
            // File system access.
            'file_get_contents',
            'file_put_contents',
            'fopen',
            'fwrite',
            'fread',
            'readfile',
            'unlink',
            'rmdir',
            'mkdir',
            'chmod',
            'chown',
            'rename',
            'copy',
            'move_uploaded_file',
            'tmpfile',
            'tempnam',
            // Database access (outside WordPress APIs).
            'mysql_query',
            'mysqli_query',
            'pg_query',
            'sqlite_query',
            // Network access.
            'curl_exec',
            'curl_multi_exec',
            'fsockopen',
            'pfsockopen',
            'socket_create',
            'stream_socket_client',
            'stream_socket_server',
            // Information disclosure.
            'phpinfo',
            'posix_getpwuid',
            'posix_getgrgid',
            'get_current_user',
            'getenv',
            'putenv',
            // Other dangerous functions.
            'dl',
            'extract',
            'parse_str',
            'mail',
            'mb_send_mail',
            'header',
            'setcookie',
            'session_start',
        );
        /**
         * Filter dangerous PHP functions list.
         *
         * @since 1.0.0
         *
         * @param array $dangerous_functions Array of dangerous function names.
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        return \apply_filters( 'wpbs_twig_dangerous_functions', $dangerous_functions );
    }

    /**
     * Get fallback message for rendering errors
     *
     * Returns appropriate error message based on user capabilities.
     *
     * @since 1.0.0
     *
     * @param \Exception|null $exception Optional exception for detailed error.
     * @return string Fallback HTML message.
     */
    private function get_fallback_message( $exception = null ) {
        // Show detailed error to users who can edit posts.
        if ( \current_user_can( 'edit_posts' ) && $exception ) {
            $error_type = ( $exception instanceof \WPBitsBlockStudio\Vendor\Twig\Sandbox\SecurityError ? \esc_html_x( 'Security Policy Violation', 'fallback error type label', 'wpbits-block-studio' ) : \esc_html__( 'Template Rendering Error', 'wpbits-block-studio' ) );
            /* translators: 1: error type heading, 2: error message, 3: debug hint */
            return sprintf(
                '<div class="wpbs-render-error" style="padding: 1rem; background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 4px; color: #721c24;">
					<p><strong>%s</strong></p>
					<p>%s</p>
					<p><small>%s</small></p>
				</div>',
                $error_type,
                \esc_html( $exception->getMessage() ),
                \esc_html__( 'Check the debug log for more details.', 'wpbits-block-studio' )
            );
        }
        // Return empty comment for non-privileged users.
        return '<!-- Block rendering error -->';
    }

    /**
     * Log performance metrics for template rendering
     *
     * Logs comprehensive performance metrics including memory usage, query count,
     * render time, and cache statistics when WP_DEBUG is enabled.
     *
     * @since 1.0.0
     *
     * @param float  $start_time   Start time from microtime(true).
     * @param int    $memory_start Memory usage at start in bytes.
     * @param int    $query_start  Query count at start.
     * @param object $block        WP_Block instance.
     * @return void
     */
    private function log_performance_metrics(
        $start_time,
        $memory_start,
        $query_start,
        $block
    ) {
        // Only log performance in debug mode.
        if ( !defined( 'WP_DEBUG' ) || !WP_DEBUG ) {
            return;
        }
        // Calculate metrics.
        $end_time = microtime( true );
        $memory_end = memory_get_usage();
        $render_time = ($end_time - $start_time) * 1000;
        // Convert to milliseconds.
        $memory_used = $memory_end - $memory_start;
        // Calculate query count.
        global $wpdb;
        $query_count = 0;
        if ( isset( $wpdb->num_queries ) ) {
            $query_count = $wpdb->num_queries - $query_start;
        }
        // Get block name.
        $block_name = ( isset( $block->name ) ? $block->name : 'unknown' );
        // Get cache statistics.
        $cache_stats = array();
        if ( class_exists( 'WPBitsBlockStudio\\Request_Cache' ) ) {
            $cache = Request_Cache::instance();
            $cache_stats = $cache->get_stats();
        }
        // Convert memory to MB for readability.
        $memory_mb = $memory_used / 1024 / 1024;
        // Build log message.
        $log_message = sprintf(
            '[Twig_Render_Engine] Block: %s | Time: %.2f ms | Memory: %.2f MB | Queries: %d',
            $block_name,
            $render_time,
            $memory_mb,
            $query_count
        );
        // Add cache statistics if available.
        if ( !empty( $cache_stats ) ) {
            $log_message .= sprintf(
                ' | Cache - Schema: %d hits/%d misses | Post: %d hits/%d misses',
                $cache_stats['schema_hits'] ?? 0,
                $cache_stats['schema_misses'] ?? 0,
                $cache_stats['post_hits'] ?? 0,
                $cache_stats['post_misses'] ?? 0
            );
        }
        // Log the metrics.
        Debug_Logger::log( $log_message );
        // Add warning if memory usage exceeds 10MB per block.
        if ( $memory_mb > 10 ) {
            Debug_Logger::log( sprintf( '[Twig_Render_Engine] WARNING: High memory usage detected for block %s: %.2f MB (threshold: 10 MB)', $block_name, $memory_mb ) );
        }
        /**
         * Action hook for performance monitoring.
         *
         * Allows developers to implement custom performance monitoring and alerting.
         *
         * @since 1.0.0
         *
         * @param array  $metrics Performance metrics array.
         * @param string $block_name Block name.
         * @param object $block WP_Block instance.
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        \do_action(
            'wpbs_twig_render_performance',
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
            array(
                'render_time' => $render_time,
                'memory_used' => $memory_used,
                'memory_mb'   => $memory_mb,
                'query_count' => $query_count,
                'cache_stats' => $cache_stats,
                'block_name'  => $block_name,
            ),
            $block_name,
            $block
        );
    }

}
