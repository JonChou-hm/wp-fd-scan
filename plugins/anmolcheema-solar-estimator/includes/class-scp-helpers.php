<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ACSE_Helpers {
    public static function format_currency( $amount ) {
        $symbol   = get_option( 'acse_currency_symbol', '$' );
        $position = get_option( 'acse_currency_position', 'left' );

        $formatted_amount = number_format_i18n( $amount, 2 );

        if ( $position === 'right' ) {
            return $formatted_amount . ' ' . $symbol;
        }
        return $symbol . $formatted_amount;
    }

    public static function get_default_settings() {
        return array(
            'panel_price'    => 250,
            'inverter_price' => 1500,
            'battery_price'  => 0,
            'labour_cost'    => 1000,
            'tax_pct'        => 5,
            'margin_pct'     => 20,
        );
    }
}