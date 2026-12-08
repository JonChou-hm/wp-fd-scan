<?php
namespace ChileShippingFW;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Rate_Storage {
    const OPTIONS = array(
        'general' => 'chileshippingfw_commune_rates',
        'courier' => 'chileshippingfw_courier_rates',
    );
    const NONCE = 'chileshippingfw_save_rates';
    const MAX_BYTES = 1048576;
    const MAX_ROWS = 8000;
    const AMOUNTS = array( 'cost', 'weight_min', 'weight_max', 'subtotal_min', 'subtotal_max' );

    public static function ajax_save() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            self::respond( self::error( 'permission', __( 'Tu cuenta no puede guardar tarifas.', 'chile-shipping-for-woocommerce' ), 403 ) );
        }

        $nonce = isset( $_POST['nonce'] ) && is_string( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
            self::respond( self::error( 'nonce', __( 'La sesión de edición venció. Abre la pantalla de tarifas de nuevo.', 'chile-shipping-for-woocommerce' ), 403 ) );
        }

        if ( array_diff( array_keys( $_POST ), array( 'action', 'nonce', 'payload' ) ) ||
            ! isset( $_POST['payload'] ) || ! is_string( $_POST['payload'] ) ) {
            self::respond( self::incomplete() );
        }

        // Decode and validate the JSON envelope without altering escaped field values.
        $raw = wp_unslash( $_POST['payload'] );
        if ( strlen( $raw ) > self::MAX_BYTES ) {
            self::respond( self::error( 'size', __( 'La solicitud supera el tamaño admitido. Guarda un conjunto menor de cambios.', 'chile-shipping-for-woocommerce' ), 413 ) );
        }
        self::respond( self::save( json_decode( $raw, false, 8 ) ) );
    }

    private static function respond( $result ) {
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'code' => $result->get_error_code(), 'message' => $result->get_error_message() ), $result->get_error_data() );
        }
        wp_send_json_success( $result );
    }

    private static function error( $code, $message, $status ) {
        return new \WP_Error( $code, $message, $status );
    }

    private static function incomplete() {
        return self::error( 'incomplete', __( 'La solicitud está incompleta. Conservamos las tarifas guardadas. Vuelve a intentar el guardado.', 'chile-shipping-for-woocommerce' ), 400 );
    }

    private static function validation_error( $row ) {
        return self::error( 'validation', sprintf(
            /* translators: %d: position of the invalid rate in the request. */
            __( 'Revisa los datos de la tarifa %d. No se guardó este conjunto.', 'chile-shipping-for-woocommerce' ), $row
        ), 422 );
    }

    private static function persistence_error() {
        return self::error( 'persistence', __( 'WordPress no pudo confirmar el guardado. Vuelve a intentar antes de cerrar esta pantalla.', 'chile-shipping-for-woocommerce' ), 500 );
    }

    private static function conflict( $commune = '' ) {
        return self::error( 'conflict', '' === $commune
            ? __( 'Las tarifas cambiaron durante el guardado. Abre una copia actualizada y compara tus cambios.', 'chile-shipping-for-woocommerce' )
            : sprintf(
                /* translators: %s: commune whose rate changed during editing. */
                __( 'La tarifa de %s cambió desde que abriste la pantalla. Abre una copia actualizada y compara antes de volver a guardar.', 'chile-shipping-for-woocommerce' ), $commune
            ), 409 );
    }

    private static function canonical( $number ) {
        if ( '' === $number ) {
            return '';
        }
        $parts = explode( '.', $number, 2 );
        $integer = ltrim( $parts[0], '0' );
        $decimals = isset( $parts[1] ) ? rtrim( $parts[1], '0' ) : '';
        return ( '' === $integer ? '0' : $integer ) . ( '' === $decimals ? '' : '.' . $decimals );
    }

    private static function parse_values( $value, $fields, $allow_empty ) {
        if ( ! is_array( $value ) || count( $value ) !== count( $fields ) ) {
            return false;
        }
        $parsed = array();
        foreach ( $fields as $index => $field ) {
            $raw = $value[ $index ];
            if ( ! is_string( $raw ) || ( '' === $raw ? ( ! $allow_empty && 0 === $index ) : ! preg_match( '/\A[0-9]{1,12}(?:\.[0-9]{1,2})?\z/D', $raw ) ) ) {
                return false;
            }
            $parsed[ $field ] = self::canonical( $raw );
        }
        return $parsed;
    }

    private static function payload( $payload ) {
        if ( ! is_array( $payload ) || 4 !== count( $payload ) || 1 !== $payload[0] ||
            ! is_string( $payload[1] ) || ! is_array( $payload[3] ) || ! is_int( $payload[2] ) ||
            $payload[2] !== count( $payload[3] ) ) {
            return self::incomplete();
        }

        $mode = $payload[1];
        if ( ! in_array( $mode, array( 'general', 'courier', 'pro-courier' ), true ) ||
            ( 'pro-courier' === $mode && ! class_exists( '\ChileShippingPro\Admin' ) ) ) {
            return self::validation_error( 1 );
        }
        if ( $payload[2] > self::MAX_ROWS ) {
            return self::error( 'size', __( 'El conjunto supera el número de tarifas admitido. Divídelo en guardados menores.', 'chile-shipping-for-woocommerce' ), 413 );
        }

        $courier = 'general' !== $mode;
        $catalog = Data::commune_catalog_index();
        $carriers = Data::carrier_options( true );
        if ( $courier && is_callable( array( '\ChileShippingPro\Admin', 'available_carrier_options' ) ) ) {
            $carriers += \ChileShippingPro\Admin::available_carrier_options();
        }
        $fields = 'pro-courier' === $mode ? self::AMOUNTS : array( 'cost' );
        $changes = array();
        foreach ( $payload[3] as $i => $row ) {
            if ( ! is_array( $row ) || 5 !== count( $row ) || ! is_string( $row[0] ) ||
                ! is_string( $row[1] ) || ! is_string( $row[2] ) || strlen( $row[2] ) > 120 || strlen( $row[0] ) > 100 ||
                ( $courier ? ! isset( $carriers[ $row[0] ] ) : '' !== $row[0] ) ) {
                return self::validation_error( $i + 1 );
            }
            $commune = Data::normalize_commune_name( $row[2] );
            $key = $row[0] . '|' . $commune;
            if ( isset( $changes[ $key ] ) || ! isset( $catalog[ $commune ] ) || $catalog[ $commune ]['region_code'] !== $row[1] ||
                $catalog[ $commune ]['commune'] !== $row[2] ) {
                return self::validation_error( $i + 1 );
            }

            $before = self::parse_values( $row[3], $fields, true );
            $next = null === $row[4] ? null : self::parse_values( $row[4], $fields, false );
            if ( false === $before || false === $next || ( null === $next && '' === $before['cost'] ) ) {
                return self::validation_error( $i + 1 );
            }
            if ( 'pro-courier' === $mode && null !== $next &&
                ( self::invalid_bounds( $next, 'weight' ) || self::invalid_bounds( $next, 'subtotal' ) ) ) {
                return self::validation_error( $i + 1 );
            }
            $changes[ $key ] = array( 'catalog' => $catalog[ $commune ], 'carrier' => $row[0], 'before' => $before, 'next' => $next );
        }

        return array( self::OPTIONS[ $courier ? 'courier' : 'general' ], $courier, $fields, $changes );
    }

    private static function invalid_bounds( $row, $field ) {
        $min = $row[ $field . '_min' ];
        $max = $row[ $field . '_max' ];
        return '' !== $min && '' !== $max && (float) $min > (float) $max;
    }

    private static function merge( $rows, $courier, $fields, $changes ) {
        $positions = array();
        foreach ( $rows as $index => $row ) {
            if ( ! is_array( $row ) || empty( $row['commune'] ) || ! is_string( $row['commune'] ) ||
                ( $courier && ( empty( $row['carrier_slug'] ) || ! is_string( $row['carrier_slug'] ) ) ) ) {
                continue;
            }
            $key = ( $courier ? $row['carrier_slug'] : '' ) . '|' . Data::normalize_commune_name( $row['commune'] );
            if ( isset( $changes[ $key ] ) ) {
                $positions[ $key ][] = $index;
            }
        }

        $changed = 0;
        foreach ( $changes as $key => $change ) {
            $matches = $positions[ $key ] ?? array();
            $commune = $change['catalog']['commune'];
            if ( count( $matches ) > 1 ) {
                return self::conflict( $commune );
            }
            $index = $matches[0] ?? null;
            $found = null === $index ? array() : $rows[ $index ];
            $prior = array();
            foreach ( $fields as $field ) {
                if ( isset( $found[ $field ] ) && ! is_scalar( $found[ $field ] ) ) {
                    return self::conflict( $commune );
                }
                $prior[ $field ] = isset( $found[ $field ] ) ? self::canonical( wc_format_decimal( $found[ $field ] ) ) : '';
            }

            $next = $change['next'];
            if ( $next === $prior || ( null === $next && '' === $prior['cost'] ) ) {
                continue;
            }
            if ( $prior !== $change['before'] ) {
                return self::conflict( $commune );
            }
            if ( null === $next && $courier ) {
                if ( array( 'cost' ) === $fields && array_filter( array_intersect_key( $found, array_flip( array_slice( self::AMOUNTS, 1 ) ) ), static function ( $value ) {
                    return '' !== $value && null !== $value;
                } ) ) {
                    return self::error( 'conflict', __( 'La tarifa tiene condiciones PRO. Elimínala desde el panel PRO para conservar el alcance de la edición.', 'chile-shipping-for-woocommerce' ), 409 );
                }
                unset( $rows[ $index ] );
            } else {
                $base = $found ?: $change['catalog'];
                if ( $courier && ! $found ) {
                    $base = array_merge( array( 'enabled' => 'yes', 'carrier_slug' => $change['carrier'] ), $base );
                }
                $row = array_merge( $base, $next ?? array( 'cost' => '' ) );
                if ( null === $index ) {
                    $rows[] = $row;
                } else {
                    $rows[ $index ] = $row;
                }
            }
            ++$changed;
        }

        return array( array_values( $rows ), $changed );
    }

    private static function read( $name ) {
        global $wpdb;
        // A cached option cannot act as the comparison value for a concurrent write.
        $raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
        return $wpdb->last_error ? self::persistence_error() : $raw;
    }

    private static function replace( $name, $previous, $expected ) {
        global $wpdb;
        if ( null === $previous ) {
            // The unique option_name index prevents two first writes from creating two rows.
            return $wpdb->query( $wpdb->prepare(
                "INSERT INTO {$wpdb->options} (option_name, option_value, autoload)
                 SELECT %s, %s, 'no' WHERE NOT EXISTS (SELECT 1 FROM {$wpdb->options} WHERE option_name = %s)",
                $name, $expected, $name
            ) );
        }

        // HEX compares serialized bytes independently of the option_value collation.
        return $wpdb->query( $wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND HEX(option_value) = HEX(%s)",
            $expected, $name, $previous
        ) );
    }

    public static function save( $payload ) {
        $parsed = self::payload( $payload );
        if ( is_wp_error( $parsed ) ) {
            return $parsed;
        }
        list( $name, $courier, $fields, $changes ) = $parsed;
        if ( ! $changes ) {
            return self::status( 0 );
        }

        for ( $attempt = 0; $attempt < 4; ++$attempt ) {
            $previous = self::read( $name );
            if ( is_wp_error( $previous ) ) {
                return $previous;
            }
            $rows = null === $previous ? array() : maybe_unserialize( $previous );
            if ( ! is_array( $rows ) ) {
                return self::persistence_error();
            }
            $merged = self::merge( $rows, $courier, $fields, $changes );
            if ( is_wp_error( $merged ) ) {
                return $merged;
            }
            list( $next, $count ) = $merged;
            if ( ! $count ) {
                return self::status( 0 );
            }

            $expected = maybe_serialize( $next );
            $affected = self::replace( $name, $previous, $expected );
            if ( false === $affected ) {
                $actual = self::read( $name );
                if ( ! is_wp_error( $actual ) && $actual !== $previous ) {
                    continue;
                }
                return self::persistence_error();
            }
            if ( 0 === $affected ) {
                continue;
            }

            wp_cache_delete( $name, 'options' );
            wp_cache_delete( 'alloptions', 'options' );
            wp_cache_delete( 'notoptions', 'options' );
            if ( class_exists( '\WC_Cache_Helper' ) ) {
                \WC_Cache_Helper::get_transient_version( 'shipping', true );
            }

            $actual = self::read( $name );
            if ( is_wp_error( $actual ) ) {
                return $actual;
            }
            if ( $expected !== $actual ) {
                $observed = maybe_unserialize( $actual );
                if ( ! is_array( $observed ) ) {
                    return self::persistence_error();
                }
                $verification = self::merge( $observed, $courier, $fields, $changes );
                if ( is_wp_error( $verification ) || 0 !== $verification[1] ) {
                    return self::conflict();
                }
            }

            if ( null === $previous ) {
                do_action( "add_option_{$name}", $name, $next );
                do_action( 'added_option', $name, $next );
            } else {
                do_action( "update_option_{$name}", $rows, $next, $name );
                do_action( 'updated_option', $name, $rows, $next );
            }

            return self::status( $count );
        }
        return self::conflict();
    }

    private static function status( $changed ) {
        return array(
            'changed' => $changed,
            'message' => $changed ? sprintf(
                /* translators: %d: number of saved rates. */
                _n( 'Se guardó %d tarifa.', 'Se guardaron %d tarifas.', $changed, 'chile-shipping-for-woocommerce' ), $changed
            ) : __( 'Sin cambios pendientes en estas tarifas.', 'chile-shipping-for-woocommerce' ),
        );
    }
}
