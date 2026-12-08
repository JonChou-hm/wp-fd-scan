<?php

/**
 * Timber Integration Class
 *
 * Handles Timber/Twig integration for template rendering.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */
namespace WPBitsBlockStudio;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Manages Timber library integration and Twig environment configuration
 */
class Timber_Integration {
    use Traits\Singleton;
    /**
     * Twig environment instance
     *
     * @var \WPBitsBlockStudio\Vendor\Twig\Environment|null
     */
    private $twig_environment = null;

    /**
     * Cache directory path
     *
     * @var string
     */
    private $cache_dir = '';

    /**
     * Whether persistent Twig filesystem cache is available.
     *
     * @var bool
     */
    private $cache_enabled = false;

    /**
     * Whether Timber is available
     *
     * @var bool|null
     */
    private $timber_available = null;

    /**
     * Constructor
     */
    private function __construct() {
        $upload_dir = wp_upload_dir();
        if ( empty( $upload_dir['error'] ) && !empty( $upload_dir['basedir'] ) ) {
            $this->cache_dir = wp_normalize_path( trailingslashit( $upload_dir['basedir'] ) . 'wpbits-block-studio/twig-cache/' );
            $this->cache_enabled = true;
        }
        $this->setup_hooks();
    }

    /**
     * Setup WordPress hooks
     *
     * @return void
     */
    private function setup_hooks() {
        // Schedule cache cleanup task.
        add_action( 'wpbs_twig_cache_cleanup', array($this, 'cleanup_old_cache') );
        // Schedule the event if not already scheduled.
        if ( !wp_next_scheduled( 'wpbs_twig_cache_cleanup' ) ) {
            wp_schedule_event( time(), 'daily', 'wpbs_twig_cache_cleanup' );
        }
    }

    /**
     * Initialize Timber with WordPress-specific configuration
     *
     * @return bool Success status.
     */
    public function initialize() {
        if ( !$this->is_timber_available() ) {
            return false;
        }
        try {
            // Create cache directory if it doesn't exist.
            if ( $this->cache_enabled && !file_exists( $this->cache_dir ) ) {
                wp_mkdir_p( $this->cache_dir );
            }
            // Timber will be initialized on-demand when get_twig_environment() is called.
            return true;
        } catch ( \Exception $e ) {
            return false;
        }
    }

    /**
     * Check if Timber library is available
     *
     * @return bool Availability status.
     */
    public function is_timber_available() {
        if ( null !== $this->timber_available ) {
            return $this->timber_available;
        }
        // Check if Twig class exists.
        $this->timber_available = class_exists( '\\WPBitsBlockStudio\\Vendor\\Twig\\Environment' );
        return $this->timber_available;
    }

    /**
     * Get configured Twig environment
     *
     * @return \WPBitsBlockStudio\Vendor\Twig\Environment|null Twig environment instance or null if unavailable.
     */
    public function get_twig_environment() {
        if ( !$this->is_timber_available() ) {
            return null;
        }
        // Return cached instance if available.
        if ( null !== $this->twig_environment ) {
            return $this->twig_environment;
        }
        try {
            // Create Twig loader.
            $output_dir = wpbs_get_output_directory();
            if ( !file_exists( $output_dir ) ) {
                wp_mkdir_p( $output_dir );
            }
            $loaders = array(new \WPBitsBlockStudio\Vendor\Twig\Loader\FilesystemLoader($output_dir));
            $loader = new \WPBitsBlockStudio\Vendor\Twig\Loader\ChainLoader($loaders);
            // Create Twig environment with cache configuration.
            $cache_option = ( $this->cache_enabled && (!defined( 'WP_DEBUG' ) || !WP_DEBUG) ? $this->cache_dir : false );
            $this->twig_environment = new \WPBitsBlockStudio\Vendor\Twig\Environment($loader, array(
                'cache'       => $cache_option,
                'auto_reload' => true,
                'autoescape'  => 'html',
                'debug'       => defined( 'WP_DEBUG' ) && WP_DEBUG,
            ));
            // Register custom WordPress filters and functions.
            $this->register_wordpress_extensions( $this->twig_environment );
            // Apply sandbox security policy.
            $this->apply_sandbox_policy( $this->twig_environment );
            return $this->twig_environment;
        } catch ( \Exception $e ) {
            return null;
        }
    }

    /**
     * Get cache directory path
     *
     * @return string Cache directory path.
     */
    public function get_cache_dir() {
        return $this->cache_dir;
    }

    /**
     * Clear Twig template cache
     *
     * @param string $template_hash Optional. Hash of specific template to clear. If empty, clears all cache.
     * @return bool Success status.
     */
    public function clear_cache( $template_hash = '' ) {
        if ( !$this->cache_enabled || empty( $this->cache_dir ) ) {
            return true;
        }
        if ( !file_exists( $this->cache_dir ) ) {
            return true;
        }
        try {
            // Use WordPress filesystem API for safe file operations.
            require_once ABSPATH . 'wp-admin/includes/file.php';
            // Initialize filesystem.
            if ( !WP_Filesystem() ) {
                return false;
            }
            global $wp_filesystem;
            // If specific template hash provided, clear only that template's cache.
            if ( !empty( $template_hash ) ) {
                $cache_files = $this->find_cache_files_by_hash( $template_hash );
                $deleted = true;
                foreach ( $cache_files as $cache_file ) {
                    if ( !$wp_filesystem->delete( $cache_file ) ) {
                        $deleted = false;
                    }
                }
                return $deleted;
            }
            // Delete entire cache directory contents.
            $deleted = $wp_filesystem->delete( $this->cache_dir, true );
            // Recreate cache directory.
            if ( $deleted ) {
                wp_mkdir_p( $this->cache_dir );
            }
            // Clear Twig environment cache if available.
            if ( null !== $this->twig_environment ) {
                $this->twig_environment = null;
            }
            return $deleted;
        } catch ( \Exception $e ) {
            return false;
        }
    }

    /**
     * Find cache files by template hash
     *
     * @param string $template_hash Template hash to search for.
     * @return array Array of cache file paths.
     */
    private function find_cache_files_by_hash( $template_hash ) {
        $cache_files = array();
        if ( !file_exists( $this->cache_dir ) ) {
            return $cache_files;
        }
        // Recursively search for cache files containing the template hash.
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->cache_dir, \RecursiveDirectoryIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ( $iterator as $file ) {
            if ( $file->isFile() && strpos( $file->getFilename(), $template_hash ) !== false ) {
                $cache_files[] = $file->getPathname();
            }
        }
        return $cache_files;
    }

    /**
     * Cleanup old cache files (30-day retention)
     *
     * Removes cache files older than 30 days.
     *
     * @return int Number of files deleted.
     */
    public function cleanup_old_cache() {
        if ( !$this->cache_enabled || empty( $this->cache_dir ) ) {
            return 0;
        }
        if ( !file_exists( $this->cache_dir ) ) {
            return 0;
        }
        $deleted_count = 0;
        $retention = 30 * DAY_IN_SECONDS;
        // 30 days.
        $current_time = time();
        try {
            // Use WordPress filesystem API.
            require_once ABSPATH . 'wp-admin/includes/file.php';
            if ( !WP_Filesystem() ) {
                return 0;
            }
            global $wp_filesystem;
            // Recursively iterate through cache directory.
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->cache_dir, \RecursiveDirectoryIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ( $iterator as $file ) {
                if ( $file->isFile() ) {
                    $file_age = $current_time - $file->getMTime();
                    // Delete files older than retention period.
                    if ( $file_age > $retention ) {
                        if ( $wp_filesystem->delete( $file->getPathname() ) ) {
                            ++$deleted_count;
                        }
                    }
                }
            }
            // Log cleanup activity.
            if ( $deleted_count > 0 ) {
            }
            return $deleted_count;
        } catch ( \Exception $e ) {
            return 0;
        }
    }

    /**
     * Invalidate cache for specific template
     *
     * @param string $template Template code to invalidate cache for.
     * @return bool Success status.
     */
    public function invalidate_template_cache( $template ) {
        $template_hash = md5( $template );
        return $this->clear_cache( $template_hash );
    }

    /**
     * Get cache statistics
     *
     * @return array {
     *     Cache statistics.
     *
     *     @type int    $file_count  Number of cache files.
     *     @type int    $total_size  Total cache size in bytes.
     *     @type string $cache_dir   Cache directory path.
     *     @type bool   $enabled     Whether cache is enabled.
     * }
     */
    public function get_cache_stats() {
        $stats = array(
            'file_count' => 0,
            'total_size' => 0,
            'cache_dir'  => $this->cache_dir,
            'enabled'    => $this->cache_enabled && (!defined( 'WP_DEBUG' ) || !WP_DEBUG),
        );
        if ( !$this->cache_enabled || empty( $this->cache_dir ) || !file_exists( $this->cache_dir ) ) {
            return $stats;
        }
        try {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->cache_dir, \RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ( $iterator as $file ) {
                if ( $file->isFile() ) {
                    ++$stats['file_count'];
                    $stats['total_size'] += $file->getSize();
                }
            }
        } catch ( \Exception $e ) {
            // Error retrieving stats.
        }
        return $stats;
    }

    /**
     * Register WordPress-specific Twig extensions
     *
     * @param \WPBitsBlockStudio\Vendor\Twig\Environment $twig Twig environment instance.
     * @return void
     */
    private function register_wordpress_extensions( $twig ) {
        // Add custom filters.
        $twig->addFilter( new \WPBitsBlockStudio\Vendor\Twig\TwigFilter('wp_kses_post', function ( $content ) {
            return wp_kses_post( $content );
        }, array(
            'is_safe' => array('html'),
        )) );
        $twig->addFilter( new \WPBitsBlockStudio\Vendor\Twig\TwigFilter('esc_html', function ( $text ) {
            return esc_html( $text );
        }, array(
            'is_safe' => array('html'),
        )) );
        $twig->addFilter( new \WPBitsBlockStudio\Vendor\Twig\TwigFilter('esc_attr', function ( $text ) {
            return esc_attr( $text );
        }, array(
            'is_safe' => array('html'),
        )) );
        $twig->addFilter( new \WPBitsBlockStudio\Vendor\Twig\TwigFilter('esc_url', function ( $url ) {
            return esc_url( $url );
        }, array(
            'is_safe' => array('html'),
        )) );
        // Add custom functions.
        $twig->addFunction( new \WPBitsBlockStudio\Vendor\Twig\TwigFunction('get_permalink', function ( $post = 0 ) {
            return get_permalink( $post );
        }) );
        $twig->addFunction( new \WPBitsBlockStudio\Vendor\Twig\TwigFunction('get_the_title', function ( $post = 0 ) {
            return get_the_title( $post );
        }) );
        $twig->addFunction( new \WPBitsBlockStudio\Vendor\Twig\TwigFunction('wpbs_first_truthy', function ( $a, $b ) {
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
         * @param \WPBitsBlockStudio\Vendor\Twig\Environment $twig Twig environment.
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        do_action( 'wpbs_twig_extensions_registered', $twig );
    }

    /**
     * Apply sandbox security policy to Twig environment
     *
     * Uses centralized security policy from Twig_Security_Manager.
     * Removes dangerous tags (include, source, extends) by default.
     *
     * @param \WPBitsBlockStudio\Vendor\Twig\Environment $twig Twig environment instance.
     * @return void
     */
    private function apply_sandbox_policy( $twig ) {
        // Use Twig_Render_Engine's apply_security_policy method for consistency.
        if ( class_exists( 'WPBitsBlockStudio\\Twig_Render_Engine' ) ) {
            $render_engine = Twig_Render_Engine::instance();
            $render_engine->apply_security_policy( $twig );
        } else {
            // Fallback to basic security policy if Twig_Render_Engine is not available.
            $this->apply_basic_sandbox_policy( $twig );
        }
    }

    /**
     * Apply basic sandbox security policy (fallback)
     *
     * Used when Twig_Render_Engine is not available.
     *
     * @param \Twig\Environment $twig Twig environment instance.
     * @return void
     */
    private function apply_basic_sandbox_policy( $twig ) {
        // Define allowed tags (excluding dangerous file inclusion tags).
        $allowed_tags = array(
            'if',
            'for',
            'set',
            'block'
        );
        // Define allowed filters (including custom WordPress filters).
        $allowed_filters = array(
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
            // Custom WordPress filters.
            'wp_kses_post',
            'esc_html',
            'esc_attr',
            'esc_url',
        );
        // Define allowed functions.
        $allowed_functions = array(
            'range',
            'cycle',
            'constant',
            'date',
            // Custom WordPress functions.
            'get_permalink',
            'get_the_title',
            'wpbs_first_truthy',
        );
        // Define allowed methods (empty to restrict object method calls).
        $allowed_methods = array();
        // Define allowed properties (empty to restrict object property access).
        $allowed_properties = array();
        /**
         * Filter allowed Twig tags.
         *
         * @since 1.0.0
         *
         * @param array $allowed_tags Array of allowed tag names.
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        $allowed_tags = apply_filters( 'wpbs_twig_allowed_tags', $allowed_tags );
        /**
         * Filter allowed Twig filters.
         *
         * @since 1.0.0
         *
         * @param array $allowed_filters Array of allowed filter names.
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        $allowed_filters = apply_filters( 'wpbs_twig_allowed_filters', $allowed_filters );
        /**
         * Filter allowed Twig functions.
         *
         * @since 1.0.0
         *
         * @param array $allowed_functions Array of allowed function names.
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        $allowed_functions = apply_filters( 'wpbs_twig_allowed_functions', $allowed_functions );
        // Create security policy.
        $policy = new \WPBitsBlockStudio\Vendor\Twig\Sandbox\SecurityPolicy(
            $allowed_tags,
            $allowed_filters,
            $allowed_methods,
            $allowed_properties,
            $allowed_functions
        );
        // Add sandbox extension.
        $sandbox = new \WPBitsBlockStudio\Vendor\Twig\Extension\SandboxExtension($policy, true);
        $twig->addExtension( $sandbox );
        // Enable sandbox.
        $sandbox->enableSandbox();
        /**
         * Action hook after sandbox is applied.
         *
         * @since 1.0.0
         *
         * @param \Twig\Environment            $twig   Twig environment.
         * @param \Twig\Sandbox\SecurityPolicy $policy Security policy.
         */
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        do_action( 'wpbs_twig_sandbox_applied', $twig, $policy );
    }

}
