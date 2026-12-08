<?php
namespace EssentialBlocks\Blocks;

use EssentialBlocks\Core\Block;
use EssentialBlocks\Utils\Helper;
class LottieAnimation extends Block
{
    protected $frontend_scripts = [ 'essential-blocks-lottie-animation' ];

    /**
     * Allowed values for the playOn setting.
     *
     * @var string[]
     */
    private $play_on_options = [ 'none', 'viewport', 'scroll', 'hover', 'click' ];

    /**
     * Unique name of the block.
     *
     * @return string
     */
    public function get_name()
    {
        return 'lottie-animation';
    }

    public function register_scripts()
    {
        $this->assets_manager->register(
            'lottie-animation',
            $this->path() . '/frontend.js',
            [ 'essential-blocks-blocks-localize' ]
        );
    }

    /**
     * Hand the animation settings to the frontend from the server.
     *
     * The frontend only starts wrappers that carry a key printed here, and
     * reads their settings from `window.ebLottieAnimations[key]`, never from
     * the markup. Lottie markup that this block did not render (for example
     * inside a comment) is ignored.
     *
     * @param array  $attributes
     * @param string $content
     * @param mixed  $block
     *
     * @return string
     */
    public function render_callback( $attributes, $content, $block = null )
    {
        if ( empty( $content ) || false === strpos( $content, 'eb-lottie-animation-wrapper' ) ) {
            return $content;
        }

        $key = wp_unique_id( 'eb-lottie-' );

        if ( class_exists( 'WP_HTML_Tag_Processor' ) ) {
            $processor = new \WP_HTML_Tag_Processor( $content );
            if ( ! $processor->next_tag( [ 'class_name' => 'eb-lottie-animation-wrapper' ] ) ) {
                return $content;
            }
            $raw_settings = $processor->get_attribute( 'data-settings' );
            $processor->remove_attribute( 'data-settings' );
            $processor->set_attribute( 'data-eb-lottie-key', $key );
            $content = $processor->get_updated_html();
        } else {
            // WordPress < 6.2: no HTML API.
            $wrapper_pattern = '/<div\b[^>]*\bclass="[^"]*\beb-lottie-animation-wrapper\b[^"]*"[^>]*>/';
            if ( ! preg_match( $wrapper_pattern, $content, $wrapper ) ) {
                return $content;
            }
            $raw_settings = null;
            if ( preg_match( '/\sdata-settings="([^"]*)"/', $wrapper[ 0 ], $match ) ) {
                $raw_settings = html_entity_decode( $match[ 1 ], ENT_QUOTES, 'UTF-8' );
            }
            $new_wrapper = preg_replace( '/\sdata-settings="[^"]*"/', '', $wrapper[ 0 ] );
            $new_wrapper = substr( $new_wrapper, 0, -1 ) . ' data-eb-lottie-key="' . esc_attr( $key ) . '">';
            $content     = preg_replace( $wrapper_pattern, addcslashes( $new_wrapper, '\\$' ), $content, 1 );
        }

        $settings = $this->sanitize_settings( is_string( $raw_settings ) ? json_decode( $raw_settings, true ) : null );
        if ( empty( $settings ) ) {
            return $content;
        }

        $script = sprintf(
            'window.ebLottieAnimations=window.ebLottieAnimations||{};window.ebLottieAnimations[%s]=%s;',
            wp_json_encode( $key ),
            wp_json_encode( $settings, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT )
        );

        return $content . wp_get_inline_script_tag( $script );
    }

    /**
     * Keep only known settings, with their expected types.
     *
     * @param mixed $raw
     *
     * @return array Empty when the animation URL is missing or not http(s).
     */
    private function sanitize_settings( $raw )
    {
        if ( ! is_array( $raw ) || empty( $raw[ 'lottieURl' ] ) || ! is_string( $raw[ 'lottieURl' ] ) ) {
            return [  ];
        }

        $url = esc_url_raw( trim( $raw[ 'lottieURl' ] ), [ 'http', 'https' ] );
        if ( empty( $url ) ) {
            return [  ];
        }

        $settings = [ 'lottieURl' => $url ];

        foreach ( [ 'loop', 'reverse' ] as $name ) {
            if ( isset( $raw[ $name ] ) ) {
                $settings[ $name ] = (bool) $raw[ $name ];
            }
        }

        if ( isset( $raw[ 'loopCount' ] ) && is_numeric( $raw[ 'loopCount' ] ) ) {
            $settings[ 'loopCount' ] = max( 0, (int) $raw[ 'loopCount' ] );
        }

        foreach ( [ 'speed', 'delay' ] as $name ) {
            if ( isset( $raw[ $name ] ) && is_numeric( $raw[ $name ] ) ) {
                $settings[ $name ] = $this->to_number( max( 0, (float) $raw[ $name ] ) );
            }
        }

        foreach ( [ 'startSegment', 'endSegment', 'scrollTopPoint', 'scrollBottomPoint' ] as $name ) {
            if ( isset( $raw[ $name ] ) && is_numeric( $raw[ $name ] ) ) {
                $settings[ $name ] = $this->to_number( min( 100, max( 0, (float) $raw[ $name ] ) ) );
            }
        }

        if ( isset( $raw[ 'playOn' ] ) && in_array( $raw[ 'playOn' ], $this->play_on_options, true ) ) {
            $settings[ 'playOn' ] = $raw[ 'playOn' ];
        }

        return $settings;
    }

    /**
     * Whole numbers as int, so the frontend's `=== 0` checks still match.
     *
     * @param float $value
     *
     * @return int|float
     */
    private function to_number( $value )
    {
        return floor( $value ) === $value ? (int) $value : $value;
    }
}
