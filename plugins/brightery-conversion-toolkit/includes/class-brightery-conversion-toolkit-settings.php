<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Brightery_Conversion_Toolkit_Settings {
    const OPTION_KEY = 'brightery_conversion_toolkit_settings';

    public function get_all() {
        $stored   = get_option( self::OPTION_KEY, array() );
        $defaults = $this->get_defaults();

        return $this->deep_merge( $defaults, is_array( $stored ) ? $stored : array() );
    }

    public function get( $path, $default = null ) {
        $settings = $this->get_all();
        $segments = is_array( $path ) ? $path : explode( '.', (string) $path );

        foreach ( $segments as $segment ) {
            if ( ! is_array( $settings ) || ! array_key_exists( $segment, $settings ) ) {
                return $default;
            }

            $settings = $settings[ $segment ];
        }

        return $settings;
    }

    public function is_module_enabled( $module_key ) {
        return (bool) $this->get( array( 'modules', $module_key ), false );
    }

    public function get_defaults() {
        return array(
            'modules'   => array(
                'sales_pop'  => 1,
                'sticky_atc' => 1,
                'countdown'  => 1,
                'exit_intent'=> 1,
            ),
            'targeting' => array(
                'pages'   => 'wc_all',
                'devices' => 'all',
            ),
            'sales_pop' => array(
                'interval'   => 8,
                'max_toasts' => 5,
                'position'   => 'bottom_left',
                'template'   => 'classic',
            ),
            'countdown' => array(
                'global_end' => '',
            ),
            'exit_intent' => array(
                'title'            => 'Wait! Before you go...',
                'message'          => 'Get 10% off your first order.',
                'button_text'      => 'Shop Now',
                'delay'            => 3,
                'once_per_session' => 1,
                'exclude_checkout' => 1,
            ),
        );
    }

    private function deep_merge( $defaults, $stored ) {
        foreach ( $defaults as $key => $value ) {
            if ( is_array( $value ) ) {
                $defaults[ $key ] = $this->deep_merge(
                    $value,
                    isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ? $stored[ $key ] : array()
                );
            } elseif ( array_key_exists( $key, $stored ) ) {
                $defaults[ $key ] = $stored[ $key ];
            }
        }

        return $defaults;
    }
}
