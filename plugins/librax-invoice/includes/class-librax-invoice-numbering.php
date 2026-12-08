<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class Librax_Invoice_Numbering {

    protected $plugin;
    private static $generated_numbers = [];
    public function __construct( $plugin ) {
        $this->plugin = $plugin;

        add_action( 'woocommerce_order_status_completed', [ $this, 'handle_completed_order' ], 5, 1 );
    }

    public function handle_completed_order( $order_id ) {
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return;
        }
        $this->get_invoice_number($order);
    }

    private function get_invoice_number( $order ) {

        if ( ! $order ) {
            return '';
        }

        if ( $order->get_status() !== 'completed' || $order->get_total() <= 0 ) {
            return (string) $order->get_id();
        }
        
        $existing = $order->get_meta( '_librax_invoice_number', true );
            if ( $existing ) {
                return $existing;
            }
            
        $order_id     = $order->get_id();
        if ( isset( self::$generated_numbers[ $order_id ] ) ) {
                return self::$generated_numbers[ $order_id ];
            }

        $invoice_number = $order->get_meta( '_librax_invoice_number', true );
        if ( $invoice_number ) {
            self::$generated_numbers[ $order_id ] = $invoice_number;
            return $invoice_number;
        }

        $order_status = $order->get_status();

        $options      = get_option( 'librax_invoice_settings', [] );
        $prefix       = $options['librax_invoice_prefix']        ?? '';
        $mode         = $options['librax_invoice_number_mode']   ?? 'order_id';
        $start_number = (int) ( $options['librax_invoice_start_number'] ?? 1000 );
        $date         = $order->get_date_completed();
        $year         = $date ? $date->date( 'Y' ) : current_time( 'Y' );

        // MODE 1: ORDER ID
        if ( $mode === 'order_id' ) {
            $invoice_number = $prefix
                ? "{$prefix}-{$order_id}"
                : "{$order_id}";

            $order->update_meta_data( '_librax_invoice_number', $invoice_number );
            $order->save();

            return $invoice_number;
        }

        // MODE 2: SEQUENTIAL
        if ( $mode === 'sequential' ) {
            $invoice_number = $this->generate_sequential_number( $year, $start_number, $prefix );

            self::$generated_numbers[ $order_id ] = $invoice_number;

            $order->update_meta_data( '_librax_invoice_number', $invoice_number );
            $order->save();

            return $invoice_number;
        }

        // If mode is an unknown value
        $invoice_number = "{$order_id}";
        $order->update_meta_data( '_librax_invoice_number', $invoice_number );
        $order->save();

        return $invoice_number;
    }

    private function generate_sequential_number( $year, $start_number, $prefix ) {
        $key    = 'librax_invoice_seq_' . $year;
        $number = (int) get_option( $key, $start_number );

        update_option( $key, $number + 1, false );

        return $prefix ? "{$prefix}-{$year}{$number}" : "{$year}{$number}";
    }

    public function get_existing_invoice_number( $order ) {
        $invoice_number = $order->get_meta( '_librax_invoice_number', true );
        return $invoice_number ? $invoice_number : $order->get_id();
    }

    public function ensure_invoice_number( $order ) {
        if ( ! $order ) {
            return '';
        }

        $order_id = $order->get_id();

        if ( isset( self::$generated_numbers[ $order_id ] ) ) {
            $number = self::$generated_numbers[ $order_id ];
            $order->update_meta_data( '_librax_invoice_number', $number );
            $order->save();
            return $number;
        }

        $order->read_meta_data( true );
        $existing = $order->get_meta( '_librax_invoice_number', true );
        if ( $existing ) {
            self::$generated_numbers[ $order_id ] = $existing;
            return $existing;
        }

        return $this->get_invoice_number( $order );
    }

}
