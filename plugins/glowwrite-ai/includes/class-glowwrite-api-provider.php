<?php
/**
 * API Provider Interface / Abstract Base
 *
 * @package GlowWrite_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

abstract class GlowWrite_API_Provider {
    /**
     * API Key.
     *
     * @var string
     */
    protected $api_key;
    
    /**
     * Constructor.
     *
     * @param string $api_key API key.
     */
    public function __construct( $api_key = '' ) {
        $this->api_key = $api_key;
    }
    
    /**
     * Generate text based on a prompt
     * 
     * @param string $prompt
     * @param array $args
     * @return string|WP_Error
     */
    abstract public function generate( $prompt, $args = [] );
    
    /**
     * Factory method to get a provider instance.
     *
     * @param string|null $requested_provider Optional override for active provider.
     * @return GlowWrite_API_Provider|WP_Error
     */
    public static function get_instance( $requested_provider = null ) {
        $provider = ! empty( $requested_provider ) ? sanitize_text_field( $requested_provider ) : \GlowWrite_Settings::get_provider();

        // 1. Zero-config Free Instant Mode
        if ( $provider === 'pollinations' ) {
            return new \GlowWrite_API_Pollinations();
        }

        // 2. Multi-provider key lookup
        $api_key = \GlowWrite_Settings::get_api_key( $provider );
        
        if ( empty( $api_key ) ) {
            // If the user explicitly requested a specific commercial provider without a key
            if ( ! empty( $requested_provider ) && $requested_provider !== 'pollinations' ) {
                $labels = [
                    'openai'    => 'OpenAI',
                    'anthropic' => 'Anthropic Claude',
                    'gemini'    => 'Google Gemini',
                ];
                $name = isset( $labels[ $provider ] ) ? $labels[ $provider ] : ucfirst( $provider );
                return new \WP_Error(
                    'missing_api_key',
                    sprintf(
                        /* translators: %s: provider name */
                        __( 'API key for %s is not configured. Add your key in Settings or switch to Free Instant Mode.', 'glowwrite-ai' ),
                        esc_html( $name )
                    ),
                    [ 'status' => 400 ]
                );
            }

            // If global provider has no key configured yet, gracefully fallback to Free Instant Mode
            return new \GlowWrite_API_Pollinations();
        }
        
        switch ( $provider ) {
            case 'openai':
                return new \GlowWrite_API_OpenAI( $api_key );
            case 'anthropic':
                return new \GlowWrite_API_Anthropic( $api_key );
            case 'gemini':
                return new \GlowWrite_API_Gemini( $api_key );
            default:
                return new \GlowWrite_API_Pollinations();
        }
    }

    /**
     * Inspects a WP_Error for common firewall/connection blocks and returns a user-friendly error.
     *
     * @param WP_Error|mixed $response
     * @return WP_Error|mixed
     */
    public static function handle_connection_error( $response ) {
        if ( is_wp_error( $response ) ) {
            $msg = strtolower( $response->get_error_message() );
            if ( strpos( $msg, 'curl error' ) !== false || strpos( $msg, 'transports available' ) !== false || strpos( $msg, 'timed out' ) !== false || strpos( $msg, 'could not resolve' ) !== false || strpos( $msg, 'failed to connect' ) !== false ) {
                return new \WP_Error(
                    'api_blocked',
                    __( 'Action blocked due to port restrictions on your server. Your host might be blocking outgoing API connections on port 443. Please contact your host or switch to Free Instant Mode.', 'glowwrite-ai' ),
                    [ 'status' => 502 ]
                );
            }
        }
        return $response;
    }
}
