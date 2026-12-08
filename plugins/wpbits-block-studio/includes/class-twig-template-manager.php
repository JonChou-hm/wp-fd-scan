<?php

/**
 * Twig Template Manager Class
 *
 * Manages Twig template storage, validation, and retrieval.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */
namespace WPBitsBlockStudio;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Manages Twig template operations for blocks
 */
class Twig_Template_Manager {
    use Traits\Singleton;
    /**
     * Maximum template size in bytes (100KB)
     *
     * @var int
     */
    const MAX_TEMPLATE_SIZE = 102400;

    /**
     * Suspicious patterns to detect in templates
     *
     * @var array
     */
    private $suspicious_patterns = array(
        '/<\\?php/i',
        '/<\\?=/i',
        '/<script[^>]*>/i',
        '/eval\\s*\\(/i',
        '/exec\\s*\\(/i',
        '/system\\s*\\(/i',
        '/shell_exec\\s*\\(/i',
        '/passthru\\s*\\(/i',
        '/proc_open\\s*\\(/i',
        '/popen\\s*\\(/i'
    );

    /**
     * Validate Twig template syntax
     *
     * @param string $template Twig template code.
     * @return array {
     *     Validation result.
     *
     *     @type bool  $success Whether validation passed.
     *     @type array $errors  Array of error messages with line numbers.
     * }
     */
    public function validate_twig_syntax( $template ) {
        // Check template size.
        if ( strlen( $template ) > self::MAX_TEMPLATE_SIZE ) {
            return array(
                'success' => false,
                'errors'  => array(array(
                    'line'    => 0,
                    'message' => sprintf( 
                        /* translators: %1$d: maximum template size in KB */
                        __( 'Template size exceeds maximum allowed size of %1$d KB.', 'wpbits-block-studio' ),
                        self::MAX_TEMPLATE_SIZE / 1024
                     ),
                    'type'    => 'size',
                )),
            );
        }
        // Check for suspicious patterns.
        $suspicious_found = $this->detect_suspicious_patterns( $template );
        if ( !empty( $suspicious_found ) ) {
            return array(
                'success' => false,
                'errors'  => array(array(
                    'line'    => 0,
                    'message' => sprintf( 
                        /* translators: %1$s: list of suspicious patterns found */
                        __( 'Template contains suspicious patterns: %1$s', 'wpbits-block-studio' ),
                        implode( ', ', $suspicious_found )
                     ),
                    'type'    => 'security',
                )),
            );
        }
        // Get Timber integration instance.
        $timber = Timber_Integration::instance();
        if ( !$timber->is_timber_available() ) {
            return array(
                'success' => false,
                'errors'  => array(array(
                    'line'    => 0,
                    'message' => __( 'Timber library is not available. Please install Timber to use Twig templates.', 'wpbits-block-studio' ),
                    'type'    => 'dependency',
                )),
            );
        }
        // Get Twig environment.
        $twig = $timber->get_twig_environment();
        if ( null === $twig ) {
            return array(
                'success' => false,
                'errors'  => array(array(
                    'line'    => 0,
                    'message' => __( 'Failed to initialize Twig environment.', 'wpbits-block-studio' ),
                    'type'    => 'initialization',
                )),
            );
        }
        // Validate Twig syntax by parsing the template.
        try {
            $twig->parse( $twig->tokenize( new \WPBitsBlockStudio\Vendor\Twig\Source($template, 'template') ) );
            return array(
                'success' => true,
                'errors'  => array(),
            );
        } catch ( \WPBitsBlockStudio\Vendor\Twig\Error\SyntaxError $e ) {
            return array(
                'success' => false,
                'errors'  => array(array(
                    'line'    => $e->getTemplateLine(),
                    'message' => $e->getRawMessage(),
                    'type'    => 'syntax',
                )),
            );
        } catch ( \Exception $e ) {
            return array(
                'success' => false,
                'errors'  => array(array(
                    'line'    => 0,
                    'message' => $e->getMessage(),
                    'type'    => 'error',
                )),
            );
        }
    }

    /**
     * Store template in block schema
     *
     * @param string $block_id Block ID.
     * @param string $template Template code.
     * @param string $mode     Template mode.
     * @return bool Success status.
     */
    public function store_template( $block_id, $template, $mode = 'twig' ) {
        return false;
    }

    /**
     * Retrieve template from block schema
     *
     * @param string $block_id Block ID.
     * @return array {
     *     Template data.
     *
     *     @type string $template Template code.
     *     @type string $mode     Template mode.
     * }
     */
    public function retrieve_template( $block_id ) {
        return array(
            'template' => '',
            'mode'     => 'twig',
        );
    }

    /**
     * Get template mode for a block
     *
     * @param string $block_id Block ID.
     * @return string Template mode ('twig' or 'php').
     */
    public function get_template_mode( $block_id ) {
        $template_data = $this->retrieve_template( $block_id );
        return $template_data['mode'];
    }

    /**
     * Detect suspicious patterns in template
     *
     * @param string $template Template code.
     * @return array Array of detected pattern descriptions.
     */
    private function detect_suspicious_patterns( $template ) {
        $found = array();
        foreach ( $this->suspicious_patterns as $pattern ) {
            if ( preg_match( $pattern, $template ) ) {
                // Extract pattern description from regex.
                $description = $this->get_pattern_description( $pattern );
                $found[] = $description;
            }
        }
        return $found;
    }

    /**
     * Get human-readable description for a pattern
     *
     * @param string $pattern Regex pattern.
     * @return string Pattern description.
     */
    private function get_pattern_description( $pattern ) {
        $descriptions = array(
            '/<\\?php/i'           => 'PHP opening tag',
            '/<\\?=/i'             => 'PHP short echo tag',
            '/<script[^>]*>/i'     => 'Script tag',
            '/eval\\s*\\(/i'       => 'eval() function',
            '/exec\\s*\\(/i'       => 'exec() function',
            '/system\\s*\\(/i'     => 'system() function',
            '/shell_exec\\s*\\(/i' => 'shell_exec() function',
            '/passthru\\s*\\(/i'   => 'passthru() function',
            '/proc_open\\s*\\(/i'  => 'proc_open() function',
            '/popen\\s*\\(/i'      => 'popen() function',
        );
        return ( isset( $descriptions[$pattern] ) ? $descriptions[$pattern] : 'suspicious pattern' );
    }

}
