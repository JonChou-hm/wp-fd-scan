<?php
/**
 * Plugin Name: ZoneSift Shipping Audit
 * Description: Bulk-check WooCommerce shipping zone matches and configured fixed flat-rate base prices against expected values.
 * Version: 0.1.0
 * Author: soham2993
 * Author URI: https://profiles.wordpress.org/soham2993/
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * License: GPL-2.0-or-later
 * Text Domain: zonesift-shipping-audit
 */
namespace ZoneSiftShippingAudit;
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/includes/audit.php';

add_action( 'admin_menu', __NAMESPACE__ . '\\menu' );
function menu(): void {
    if ( class_exists( 'WooCommerce' ) ) {
        $hook = add_submenu_page( 'woocommerce', 'ZoneSift Shipping Audit', 'ZoneSift', 'manage_woocommerce', 'zonesift-shipping-audit', __NAMESPACE__ . '\\page' );
        if ( $hook ) { add_action( 'admin_print_styles-' . $hook, __NAMESPACE__ . '\\styles' ); }
    }
}
function styles(): void { wp_enqueue_style( 'zonesift-shipping-audit', plugins_url( 'admin.css', __FILE__ ), [], '0.1.0' ); }

function inspect_row( array $row ): array {
    $countries = WC()->countries->get_countries();
    if ( ! isset( $countries[$row['country']] ) ) { throw new \InvalidArgumentException( 'Unknown country code.' ); }
    $states = WC()->countries->get_states( $row['country'] );
    if ( is_array( $states ) && count( $states ) && ! isset( $states[$row['state']] ) ) { throw new \InvalidArgumentException( 'Enter a valid state/province code for this country.' ); }
    $package = ['destination'=>['country'=>$row['country'],'state'=>$row['state'],'postcode'=>$row['postcode'],'city'=>'','address'=>'','address_1'=>'','address_2'=>'']];
    $zone = \WC_Shipping_Zones::get_zone_matching_package( $package );
    $methods = $zone->get_shipping_methods( true );
    $fixed = []; $unknown = 0; $delivery = 0; $names = [];
    foreach ( $methods as $method ) {
        $id = (string) $method->id;
        $name = wp_strip_all_tags( (string) $method->get_title() );
        if ( ! in_array( $id, ['local_pickup','pickup_location','legacy_local_pickup'], true ) ) { ++$delivery; }
        if ( $id === 'flat_rate' && get_class( $method ) === 'WC_Shipping_Flat_Rate' ) {
            $raw = trim( (string) $method->get_option( 'cost', '' ) );
            if ( preg_match( '/^\d{1,7}(\.\d{1,4})?$/D', $raw ) ) {
                $fixed[] = (float)$raw; $name .= ' — base ' . $raw;
            } else { ++$unknown; $name .= ' — formula/blank base, not evaluated'; }
        } elseif ( $id === 'flat_rate' ) { ++$unknown; $name .= ' — customized, not evaluated'; }
        else { $name .= ' — availability not tested'; }
        $names[] = $name;
    }
    $allowed = array_key_exists( $row['country'], WC()->countries->get_shipping_countries() );
    $enabled = get_option( 'woocommerce_ship_to_countries', '' ) !== 'disabled';
    [$status,$findings] = compare_config( $row, (int)$zone->get_id(), $fixed, $unknown, $delivery, $allowed, $enabled );
    return ['zone'=>$zone->get_zone_name().' (#'.$zone->get_id().')','methods'=>$names,'status'=>$status,'findings'=>$findings];
}

function page(): void {
    if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( esc_html__( 'You do not have permission to run this audit.', 'zonesift-shipping-audit' ) ); }
    $input = ''; $results = []; $errors = [];
    if ( isset( $_POST['zssa_run'] ) ) {
        check_admin_referer( 'zssa_audit', 'zssa_nonce' );
        $input = isset($_POST['zssa_rows']) && is_string($_POST['zssa_rows']) ? sanitize_textarea_field( wp_unslash( $_POST['zssa_rows'] ) ) : '';
        [$rows,$errors] = parse_rows( $input );
        foreach ( $rows as $row ) {
            try { $results[] = [$row, inspect_row( $row )]; }
            catch ( \InvalidArgumentException $e ) { $errors[] = 'Line '.$row['line'].': '.$e->getMessage(); }
            catch ( \Throwable $e ) { $errors[] = 'Line '.$row['line'].': could not inspect configuration. Check WooCommerce and extension compatibility.'; }
        }
        if ( ! $results && ! $errors ) { $errors[] = 'Enter at least one destination.'; }
    }
    ?>
    <div class="wrap zssa">
      <div class="zssa-head"><p class="zssa-kicker">SHIPPING CONFIGURATION / BETA 0.1</p><h1>ZoneSift Shipping Audit</h1><p>Find mismatched zones and fixed base prices before they surprise your store.</p></div>
      <div class="zssa-panel"><h2>Run a destination audit</h2><p>One row per destination. Use five comma-separated fields: country, state/province, postal code, expected zone ID, expected fixed flat-rate base price (<?php echo esc_html( get_woocommerce_currency() ); ?>). The last two fields are optional; zone 0 is the fallback zone. Use a decimal point.</p>
      <form method="post">
        <?php wp_nonce_field( 'zssa_audit', 'zssa_nonce' ); ?>
        <label for="zssa-rows"><strong>Destination scenarios (maximum 30)</strong></label>
        <textarea id="zssa-rows" name="zssa_rows" rows="8" maxlength="12000" required placeholder="CA,ON,M5V 2T6,,&#10;CA,BC,V6B 1A1,,&#10;US,NY,10001,,"><?php echo esc_textarea( $input ); ?></textarea>
        <p class="description">Example with expectations: CA,ON,M5V 2T6,2,12.50. Replace the zone ID and cost with your own store’s expected configuration. Use test postal codes, not customer addresses.</p>
        <p><button type="submit" name="zssa_run" value="1" class="button button-primary">Run configuration audit</button></p>
      </form></div>
      <?php if ( $errors ) : ?><div class="notice notice-warning inline"><ul><?php foreach ( $errors as $error ) : ?><li><?php echo esc_html($error); ?></li><?php endforeach; ?></ul></div><?php endif; ?>
      <?php if ( $results ) : ?>
      <div class="zssa-panel"><h2>Audit results</h2><div class="zssa-table"><table class="widefat striped"><thead><tr><th>Destination</th><th>Matched zone</th><th>Enabled zone methods</th><th>Result</th></tr></thead><tbody>
      <?php foreach ( $results as [$row,$result] ) : ?><tr><td><?php echo esc_html( implode(' ',[$row['country'],$row['state'],$row['postcode']]) ); ?><br><small><?php echo esc_html('Expected zone: '.($row['zone'] ?? '—').' | Base: '.($row['price'] ?? '—')); ?></small></td><td><?php echo esc_html($result['zone']); ?></td><td><?php echo esc_html( $result['methods'] ? implode('; ', $result['methods']) : 'None' ); ?></td><td><strong class="zssa-status <?php echo esc_attr('zssa-'.$result['status']); ?>"><?php echo esc_html(['pass'=>'MATCH','observed'=>'OBSERVED','review'=>'REVIEW','mismatch'=>'MISMATCH'][$result['status']]); ?></strong><br><?php echo esc_html(implode(' ', $result['findings'])); ?></td></tr><?php endforeach; ?>
      </tbody></table></div></div><?php endif; ?>
      <div class="zssa-panel"><h2>What this checks</h2><p>WooCommerce zone matching, configured enabled zone methods, shipping country settings and numeric core flat-rate base costs. No orders are created and no shipping settings are changed by this plugin. Results are not saved by this plugin.</p><p><strong>Not a checkout test:</strong> shipping classes, tax, coupons, conditional availability, custom shipping filters, live carrier rates, pickup locations outside zones and actual checkout are not verified. A match only confirms entered configuration expectations. Always verify checkout on a staging store.</p></div>
    </div>
    <?php
}
