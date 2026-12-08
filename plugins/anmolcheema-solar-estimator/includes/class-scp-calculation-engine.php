<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ACSE_Calculation_Engine {

    public static function calculate_system_size( $monthly_kwh, $offset_pct, $peak_sun_hours, $pr = 0.8 ) {
        $monthly_kwh = (float) $monthly_kwh;
        $offset_pct  = (float) $offset_pct;
        $daily_kwh   = ( $monthly_kwh * ( $offset_pct / 100 ) ) / 30;
        return round( $daily_kwh / ( (float) $peak_sun_hours * (float) $pr ), 2 );
    }

    public static function calculate_panels( $capacity_kw, $panel_wattage ) {
        $wattage = (float) $panel_wattage ?: 400;
        return ceil( ( (float) $capacity_kw * 1000 ) / $wattage );
    }

    public static function calculate_cost( $panels, $panel_price, $inverter_price, $labour_cost, $addons = 0, $tax_pct = 0, $margin_pct = 0 ) {
        $base        = ( (int) $panels * (float) $panel_price ) + (float) $inverter_price + (float) $labour_cost + (float) $addons;
        $with_margin = $base * ( 1 + ( (float) $margin_pct / 100 ) );
        return round( $with_margin + ( $with_margin * ( (float) $tax_pct / 100 ) ), 2 );
    }

    public static function calculate_savings( $monthly_kwh, $system_capacity_kw, $electricity_rate, $peak_sun_hours, $pr = 0.8 ) {
        $monthly_generation_kwh = (float) $system_capacity_kw * (float) $peak_sun_hours * 30 * (float) $pr;
        $usable_kwh             = min( (float) $monthly_kwh, $monthly_generation_kwh );
        $monthly_savings        = $usable_kwh * (float) $electricity_rate;
        return array(
            'monthly' => round( $monthly_savings, 2 ),
            'annual'  => round( $monthly_savings * 12, 2 ),
        );
    }

    public static function calculate_loan_payment( $principal, $apr, $years ) {
        if ( $apr <= 0 || $years <= 0 ) return 0;
        $monthly_rate = ( $apr / 100 ) / 12;
        $num_payments = $years * 12;
        $payment      = $principal * ( $monthly_rate * pow( 1 + $monthly_rate, $num_payments ) ) / ( pow( 1 + $monthly_rate, $num_payments ) - 1 );
        return round( $payment, 2 );
    }

    public static function calculate_roi( $net_cost, $annual_savings, $lifespan_years = 25 ) {
        if ( (float) $annual_savings <= 0 ) {
            return array( 'payback_years' => 0, 'roi_pct' => 0, 'lifetime_savings' => 0 );
        }
        $payback_years    = round( (float) $net_cost / (float) $annual_savings, 1 );
        $lifetime_savings = ( (float) $annual_savings * (float) $lifespan_years ) - (float) $net_cost;
        $roi_pct          = round( ( $lifetime_savings / (float) $net_cost ) * 100, 1 );

        return array(
            'payback_years'    => $payback_years,
            'roi_pct'          => $roi_pct,
            'lifetime_savings' => round( $lifetime_savings, 2 ),
        );
    }
}