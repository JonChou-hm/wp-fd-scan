<?php

/**
 * Twig Security Manager
 *
 * Manages security whitelist configuration for Twig templates.
 * Controls which tags, functions, and filters are allowed in templates.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */
namespace WPBitsBlockStudio;

use WPBitsBlockStudio\Traits\Singleton;
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Class Twig_Security_Manager
 *
 * Manages security policies for Twig template rendering.
 */
class Twig_Security_Manager {
    use Singleton;
    /**
     * Cached security policy
     *
     * @var array|null
     */
    private static $cached_policy = null;

    /**
     * WordPress option name for security policy
     *
     * @var string
     */
    const OPTION_NAME = 'wpbs_security_policy';

    /**
     * Get current security policy configuration
     *
     * Retrieves the security policy from database or uses default policy.
     * Applies filters to allow customization via hooks.
     *
     * @since 1.0.0
     *
     * @return array Security policy configuration with keys:
     *               - tags: array of allowed Twig tags
     *               - filters: array of allowed Twig filters
     *               - functions: array of allowed PHP functions
     *               - methods: array of allowed object methods
     *               - properties: array of allowed object properties
     *               - file_inclusion_enabled: bool whether file inclusion is enabled
     *               - allowed_directories: array of allowed directories for file inclusion
     */
    public function get_security_policy() {
        if ( null !== self::$cached_policy ) {
            return self::$cached_policy;
        }
        $policy = \get_option( self::OPTION_NAME );
        if ( !$policy || !\is_array( $policy ) ) {
            $policy = $this->get_default_policy();
            \update_option( self::OPTION_NAME, $policy );
        }
        /**
         * Filter the complete security policy configuration.
         *
         * This filter allows developers to modify the entire security policy
         * including tags, filters, functions, and file inclusion settings.
         *
         * WARNING: Modifying the security policy can introduce security vulnerabilities.
         * Only add items you have thoroughly vetted for security.
         *
         * @since 1.0.0
         *
         * @param array $policy Complete security policy configuration.
         *
         * @example
         * ```php
         * add_filter( 'wpbs_twig_security_policy', function( $policy ) {
         *     // Add a custom safe function
         *     $policy['functions'][] = 'my_safe_custom_function';
         *     return $policy;
         * } );
         * ```
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        $policy = \apply_filters( 'wpbs_twig_security_policy', $policy );
        self::$cached_policy = $policy;
        return self::$cached_policy;
    }

    /**
     * Get default security policy with strict defaults
     *
     * @return array Default security policy
     */
    public function get_default_policy() {
        $plugin_methods = array();
        $plugin_properties = array();
        $policy = array(
            'tags'                   => array(
                'if',
                'elseif',
                'else',
                'endif',
                'for',
                'endfor',
                'set',
                'block',
                'endblock',
                'filter',
                'endfilter',
                'spaceless',
                'endspaceless',
                'autoescape',
                'endautoescape',
                'do',
                'flush',
                'with',
                'endwith',
                'apply',
                'endapply',
                'deprecated'
            ),
            'filters'                => array(
                // Twig core filters.
                'escape',
                'e',
                'upper',
                'lower',
                'title',
                'capitalize',
                'date',
                'format',
                'replace',
                'trim',
                'length',
                'join',
                'split',
                'slice',
                'first',
                'last',
                'keys',
                'reverse',
                'sort',
                'merge',
                'abs',
                'round',
                'number_format',
                'url_encode',
                'json_encode',
                'default',
                'batch',
                'column',
                'filter',
                'map',
                'reduce',
                'nl2br',
                // WordPress escaping filters.
                'esc_html',
                'esc_attr',
                'esc_url',
                'wp_kses_post',
            ),
            'functions'              => array(
                // Twig core functions.
                'range',
                'cycle',
                'constant',
                'date',
                'max',
                'min',
                'random',
                // Safe WordPress functions.
                'get_permalink',
                'get_the_title',
                'wp_get_attachment_url',
                'wp_get_attachment_image_url',
                'get_bloginfo',
                // Custom WPBits Block Studio functions.
                'wpbs_first_truthy',
            ),
            'methods'                => $plugin_methods,
            'properties'             => $plugin_properties,
            'file_inclusion_enabled' => false,
            'allowed_directories'    => array(),
            'version'                => '1.0.0',
            'last_updated'           => \current_time( 'mysql' ),
            'updated_by'             => \get_current_user_id(),
        );
        /**
         * Filter the default security policy.
         *
         * This filter allows developers to customize the default security policy
         * that is used when no policy exists in the database (first installation).
         *
         * @since 1.0.0
         *
         * @param array $policy Default security policy configuration.
         *
         * @example
         * ```php
         * add_filter( 'wpbs_twig_default_security_policy', function( $policy ) {
         *     // Add custom functions to default policy
         *     $policy['functions'][] = 'my_safe_function';
         *     return $policy;
         * } );
         * ```
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        return \apply_filters( 'wpbs_twig_default_security_policy', $policy );
    }

    /**
     * Update security whitelist
     *
     * @param array $whitelist Whitelist configuration to update.
     * @return array Result with success status and any errors.
     */
    public function update_whitelist( $whitelist ) {
        // Validate the whitelist first.
        $validation = $this->validate_whitelist( $whitelist );
        if ( !$validation['valid'] ) {
            return array(
                'success' => false,
                'errors'  => $validation['warnings'],
            );
        }
        // Get current policy.
        $current_policy = $this->get_security_policy();
        // Merge with current policy.
        $updated_policy = array_merge( $current_policy, $whitelist );
        // Update metadata.
        $updated_policy['last_updated'] = \current_time( 'mysql' );
        $updated_policy['updated_by'] = \get_current_user_id();
        $updated_policy['version'] = '1.0.0';
        // Save to database.
        $result = \update_option( self::OPTION_NAME, $updated_policy );
        if ( $result ) {
            // Clear cache.
            self::$cached_policy = null;
            /**
             * Action fired when security policy is updated.
             *
             * This action allows developers to respond to security policy changes,
             * such as clearing caches, logging changes, or triggering notifications.
             *
             * @since 1.0.0
             *
             * @param array $updated_policy The new security policy configuration.
             * @param array $current_policy The previous security policy configuration.
             *
             * @example
             * ```php
             * add_action( 'wpbs_twig_security_policy_updated', function( $new_policy, $old_policy ) {
             *     error_log( 'Security policy updated by user ' . get_current_user_id() );
             *     // Clear any custom caches
             *     wp_cache_delete( 'my_custom_twig_cache' );
             * }, 10, 2 );
             * ```
             */
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
            \do_action( 'wpbs_twig_security_policy_updated', $updated_policy, $current_policy );
            return array(
                'success'  => true,
                'errors'   => array(),
                'warnings' => $validation['warnings'],
            );
        }
        return array(
            'success' => false,
            'errors'  => array(array(
                'type'    => 'database_error',
                'message' => __( 'Failed to save security policy to database.', 'wpbits-block-studio' ),
            )),
        );
    }

    /**
     * Validate whitelist configuration
     *
     * @param array $whitelist Whitelist to validate.
     * @return array Validation result with valid status and warnings.
     */
    public function validate_whitelist( $whitelist ) {
        $warnings = array();
        $dangerous_funcs = $this->get_dangerous_functions();
        $dangerous_tags = array(
            'include',
            'source',
            'extends',
            'import',
            'from',
            'macro',
            'embed',
            'use'
        );
        // Check for dangerous tags.
        if ( isset( $whitelist['tags'] ) && \is_array( $whitelist['tags'] ) ) {
            foreach ( $whitelist['tags'] as $tag ) {
                if ( in_array( $tag, $dangerous_tags, true ) ) {
                    $warnings[] = array(
                        'type'     => 'dangerous_tag',
                        'item'     => $tag,
                        'severity' => 'critical',
                        'message'  => sprintf( 
                            /* translators: %1$s: tag name */
                            __( 'The tag "%1$s" can be used for file inclusion attacks and should not be whitelisted.', 'wpbits-block-studio' ),
                            $tag
                         ),
                    );
                }
            }
        }
        // Check for dangerous functions.
        if ( isset( $whitelist['functions'] ) && \is_array( $whitelist['functions'] ) ) {
            foreach ( $whitelist['functions'] as $function ) {
                if ( in_array( $function, $dangerous_funcs, true ) ) {
                    $warnings[] = array(
                        'type'     => 'dangerous_function',
                        'item'     => $function,
                        'severity' => 'critical',
                        'message'  => sprintf( 
                            /* translators: %1$s: function name */
                            __( 'The function "%1$s" is extremely dangerous and should never be whitelisted.', 'wpbits-block-studio' ),
                            $function
                         ),
                    );
                }
            }
        }
        /**
         * Filter whitelist validation results.
         *
         * This filter allows developers to add custom validation logic for
         * security whitelist modifications. You can add additional warnings
         * or change the validation status based on custom security requirements.
         *
         * @since 1.0.0
         *
         * @param array $validation {
         *     Validation result array.
         *
         *     @type bool  $valid    Whether the whitelist is valid.
         *     @type array $warnings Array of warning messages.
         * }
         * @param array $whitelist Whitelist configuration being validated.
         *
         * @example
         * ```php
         * add_filter( 'wpbs_twig_whitelist_validation', function( $validation, $whitelist ) {
         *     // Block specific functions based on site policy
         *     if ( isset( $whitelist['functions'] ) && in_array( 'my_blocked_function', $whitelist['functions'] ) ) {
         *         $validation['valid'] = false;
         *         $validation['warnings'][] = array(
         *             'type' => 'custom_policy',
         *             'message' => 'This function is blocked by site policy.'
         *         );
         *     }
         *     return $validation;
         * }, 10, 2 );
         * ```
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        $validation = \apply_filters( 
            'wpbs_twig_whitelist_validation',
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
            array(
                'valid'    => empty( $warnings ),
                'warnings' => $warnings,
            ),
            $whitelist
         );
        return $validation;
    }

    /**
     * Get predefined security presets
     *
     * @return array Security preset configurations.
     */
    public function get_security_presets() {
        $presets = array(
            'strict'     => array(
                'name'                   => __( 'Strict Security', 'wpbits-block-studio' ),
                'description'            => __( 'Maximum security with minimal features. Recommended for untrusted users.', 'wpbits-block-studio' ),
                'tags'                   => array(
                    'if',
                    'elseif',
                    'else',
                    'endif',
                    'for',
                    'endfor',
                    'set'
                ),
                'filters'                => array(
                    'escape',
                    'e',
                    'esc_html',
                    'esc_attr',
                    'esc_url',
                    'upper',
                    'lower',
                    'trim',
                    'length'
                ),
                'functions'              => array(),
                'methods'                => array(),
                'properties'             => array(),
                'file_inclusion_enabled' => false,
                'allowed_directories'    => array(),
            ),
            'balanced'   => array(
                'name'                   => __( 'Balanced Security', 'wpbits-block-studio' ),
                'description'            => __( 'Good balance of security and functionality. Recommended for most sites.', 'wpbits-block-studio' ),
                'tags'                   => array(
                    'if',
                    'elseif',
                    'else',
                    'endif',
                    'for',
                    'endfor',
                    'set',
                    'block',
                    'endblock',
                    'filter',
                    'endfilter',
                    'with',
                    'endwith'
                ),
                'filters'                => array(
                    'escape',
                    'e',
                    'upper',
                    'lower',
                    'title',
                    'capitalize',
                    'date',
                    'format',
                    'replace',
                    'trim',
                    'length',
                    'join',
                    'split',
                    'slice',
                    'first',
                    'last',
                    'nl2br',
                    'esc_html',
                    'esc_attr',
                    'esc_url',
                    'wp_kses_post'
                ),
                'functions'              => array(
                    'range',
                    'date',
                    'get_permalink',
                    'get_the_title',
                    'wp_get_attachment_url',
                    'wpbs_first_truthy'
                ),
                'methods'                => array(),
                'properties'             => array(),
                'file_inclusion_enabled' => false,
                'allowed_directories'    => array(),
            ),
            'permissive' => array(
                'name'                   => __( 'Permissive Security', 'wpbits-block-studio' ),
                'description'            => __( 'More features enabled. Only use with trusted users and strict path validation.', 'wpbits-block-studio' ),
                'tags'                   => array(
                    'if',
                    'elseif',
                    'else',
                    'endif',
                    'for',
                    'endfor',
                    'set',
                    'block',
                    'endblock',
                    'filter',
                    'endfilter',
                    'spaceless',
                    'endspaceless',
                    'with',
                    'endwith',
                    'apply',
                    'endapply',
                    'include'
                ),
                'filters'                => array(
                    'escape',
                    'e',
                    'upper',
                    'lower',
                    'title',
                    'capitalize',
                    'date',
                    'format',
                    'replace',
                    'trim',
                    'length',
                    'join',
                    'split',
                    'slice',
                    'first',
                    'last',
                    'keys',
                    'reverse',
                    'sort',
                    'merge',
                    'abs',
                    'round',
                    'number_format',
                    'url_encode',
                    'json_encode',
                    'default',
                    'nl2br',
                    'esc_html',
                    'esc_attr',
                    'esc_url',
                    'wp_kses_post'
                ),
                'functions'              => array(
                    'range',
                    'cycle',
                    'constant',
                    'date',
                    'max',
                    'min',
                    'get_permalink',
                    'get_the_title',
                    'wp_get_attachment_url',
                    'wp_get_attachment_image_url',
                    'get_bloginfo',
                    'wpbs_first_truthy'
                ),
                'methods'                => array(),
                'properties'             => array(),
                'file_inclusion_enabled' => true,
                'allowed_directories'    => array(WPBS_PLUGIN_DIR . 'templates/twig-includes/'),
            ),
        );
        /**
         * Filter security presets.
         *
         * This filter allows developers to add custom security presets or modify
         * existing ones (strict, balanced, permissive).
         *
         * @since 1.0.0
         *
         * @param array $presets {
         *     Array of security presets keyed by preset name.
         *
         *     @type array $preset_name {
         *         Preset configuration.
         *
         *         @type string $name                   Display name.
         *         @type string $description            Description.
         *         @type array  $tags                   Allowed tags.
         *         @type array  $filters                Allowed filters.
         *         @type array  $functions              Allowed functions.
         *         @type bool   $file_inclusion_enabled Whether file inclusion is enabled.
         *         @type array  $allowed_directories    Allowed directories for file inclusion.
         *     }
         * }
         *
         * @example
         * ```php
         * add_filter( 'wpbs_twig_security_presets', function( $presets ) {
         *     // Add a custom preset
         *     $presets['custom'] = array(
         *         'name' => 'Custom Security',
         *         'description' => 'Custom security configuration',
         *         'tags' => array( 'if', 'for', 'set' ),
         *         'filters' => array( 'escape', 'upper', 'lower' ),
         *         'functions' => array(),
         *         'file_inclusion_enabled' => false,
         *         'allowed_directories' => array(),
         *     );
         *     return $presets;
         * } );
         * ```
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        return \apply_filters( 'wpbs_twig_security_presets', $presets );
    }

    /**
     * Apply security preset
     *
     * @param string $preset_name Preset name (strict, balanced, permissive).
     * @return bool Success status.
     */
    public function apply_preset( $preset_name ) {
        $presets = $this->get_security_presets();
        if ( !isset( $presets[$preset_name] ) ) {
            return false;
        }
        $preset = $presets[$preset_name];
        // Remove name and description from preset before saving.
        unset($preset['name']);
        unset($preset['description']);
        // Add metadata.
        $preset['version'] = '1.0.0';
        $preset['last_updated'] = \current_time( 'mysql' );
        $preset['updated_by'] = \get_current_user_id();
        $preset['preset_name'] = $preset_name;
        // Save to database.
        $result = \update_option( self::OPTION_NAME, $preset );
        if ( $result ) {
            // Clear cache.
            self::$cached_policy = null;
            /**
             * Action fired when security preset is applied.
             *
             * This action fires when an administrator applies a predefined security
             * preset (strict, balanced, or permissive) to the Twig security policy.
             *
             * @since 1.0.0
             *
             * @param string $preset_name Name of the applied preset (strict, balanced, permissive).
             * @param array  $preset      Preset configuration array.
             *
             * @example
             * ```php
             * add_action( 'wpbs_twig_security_preset_applied', function( $preset_name, $preset ) {
             *     error_log( "Security preset '{$preset_name}' applied by user " . get_current_user_id() );
             * }, 10, 2 );
             * ```
             */
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
            \do_action( 'wpbs_twig_security_preset_applied', $preset_name, $preset );
            return true;
        }
        return false;
    }

    /**
     * Check if a specific tag is allowed
     *
     * @param string $tag Tag name.
     * @return bool Allowed status.
     */
    public function is_tag_allowed( $tag ) {
        $policy = $this->get_security_policy();
        if ( !isset( $policy['tags'] ) || !\is_array( $policy['tags'] ) ) {
            return false;
        }
        return in_array( $tag, $policy['tags'], true );
    }

    /**
     * Check if a specific function is allowed
     *
     * @param string $func Function name.
     * @return bool Allowed status.
     */
    public function is_function_allowed( $func ) {
        $policy = $this->get_security_policy();
        if ( !isset( $policy['functions'] ) || !\is_array( $policy['functions'] ) ) {
            return false;
        }
        $allowed = in_array( $func, $policy['functions'], true );
        /**
         * Filter whether a specific function is allowed.
         *
         * This filter allows developers to override the function whitelist check
         * for specific functions. Use with caution as this can bypass security restrictions.
         *
         * @since 1.0.0
         *
         * @param bool   $allowed Whether the function is allowed by default.
         * @param string $func    Function name being checked.
         *
         * @example
         * ```php
         * add_filter( 'wpbs_twig_is_function_allowed', function( $allowed, $func ) {
         *     // Allow a specific safe function
         *     if ( $func === 'my_safe_function' ) {
         *         return true;
         *     }
         *     return $allowed;
         * }, 10, 2 );
         * ```
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        return \apply_filters( 'wpbs_twig_is_function_allowed', $allowed, $func );
    }

    /**
     * Check if a specific filter is allowed
     *
     * @param string $filter Filter name.
     * @return bool Allowed status.
     */
    public function is_filter_allowed( $filter ) {
        $policy = $this->get_security_policy();
        if ( !isset( $policy['filters'] ) || !\is_array( $policy['filters'] ) ) {
            return false;
        }
        $allowed = in_array( $filter, $policy['filters'], true );
        /**
         * Filter whether a specific filter is allowed.
         *
         * This filter allows developers to override the filter whitelist check
         * for specific Twig filters. Use with caution as this can bypass security restrictions.
         *
         * @since 1.0.0
         *
         * @param bool   $allowed Whether the filter is allowed by default.
         * @param string $filter  Filter name being checked.
         *
         * @example
         * ```php
         * add_filter( 'wpbs_twig_is_filter_allowed', function( $allowed, $filter ) {
         *     // Allow a specific safe filter
         *     if ( $filter === 'my_safe_filter' ) {
         *         return true;
         *     }
         *     return $allowed;
         * }, 10, 2 );
         * ```
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        return \apply_filters( 'wpbs_twig_is_filter_allowed', $allowed, $filter );
    }

    /**
     * Get comprehensive list of dangerous functions
     *
     * @return array Array of dangerous function names.
     */
    public function get_dangerous_functions() {
        $dangerous = array(
            // Code execution.
            'eval',
            'assert',
            'exec',
            'system',
            'shell_exec',
            'passthru',
            'proc_open',
            'popen',
            'pcntl_exec',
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
            'chgrp',
            'rename',
            'copy',
            'move_uploaded_file',
            'file',
            'glob',
            'scandir',
            'opendir',
            'readdir',
            'is_dir',
            'is_file',
            'file_exists',
            'realpath',
            // Network access.
            'curl_exec',
            'curl_multi_exec',
            'fsockopen',
            'pfsockopen',
            'socket_create',
            'socket_connect',
            'stream_socket_client',
            'stream_socket_server',
            // Database access.
            'mysql_query',
            'mysqli_query',
            'pg_query',
            'sqlite_query',
            // Information disclosure.
            'phpinfo',
            'get_current_user',
            'posix_getpwuid',
            'posix_getgrgid',
            'getenv',
            'putenv',
            'ini_get',
            'ini_set',
            'ini_restore',
            'get_cfg_var',
            'get_defined_constants',
            'get_defined_functions',
            'get_defined_vars',
            'get_loaded_extensions',
            // Debug functions.
            'dump',
            // Reflection.
            'call_user_func',
            'call_user_func_array',
            'register_shutdown_function',
            'register_tick_function',
        );
        /**
         * Filter the list of dangerous functions.
         *
         * This filter allows developers to add or remove functions from the
         * dangerous functions list. Functions in this list will trigger warnings
         * if added to the security whitelist.
         *
         * WARNING: Removing functions from this list may introduce security vulnerabilities.
         * Only modify this list if you fully understand the security implications.
         *
         * @since 1.0.0
         *
         * @param array $dangerous Array of dangerous function names.
         *
         * @example
         * ```php
         * add_filter( 'wpbs_twig_dangerous_functions', function( $dangerous ) {
         *     // Add a custom function to the dangerous list
         *     $dangerous[] = 'my_dangerous_function';
         *     return $dangerous;
         * } );
         * ```
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        return \apply_filters( 'wpbs_twig_dangerous_functions', $dangerous );
    }

    /**
     * Clear cached security policy
     *
     * @return void
     */
    public function clear_cache() {
        self::$cached_policy = null;
    }

}
