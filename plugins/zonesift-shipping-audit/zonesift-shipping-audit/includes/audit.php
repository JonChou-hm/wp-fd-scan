<?php
/** Pure parsing and comparison helpers. */
namespace ZoneSiftShippingAudit;
if ( ! defined( 'ABSPATH' ) ) { exit; }

function parse_rows( string $input ): array {
    if ( strlen( $input ) > 12000 ) { return [[], ['Input is too long. Maximum 12,000 bytes.']]; }
    $rows = []; $errors = [];
    foreach ( preg_split( '/\r\n|\n|\r/', $input ) as $i => $line ) {
        if ( trim( $line ) === '' ) { continue; }
        if ( count( $rows ) + count( $errors ) >= 30 ) { $errors[] = 'Maximum 30 nonempty rows per audit.'; break; }
        $p = array_map( 'trim', str_getcsv( $line, ',', '"', '' ) );
        $n = $i + 1;
        if ( count( $p ) !== 5 || ! preg_match( '/^[A-Za-z]{2}$/D', $p[0] ) || ! preg_match( '/^[A-Za-z0-9-]{0,12}$/D', $p[1] ) || ! preg_match( '/^[A-Za-z0-9 -]{0,20}$/D', $p[2] ) || ( $p[3] !== '' && ! preg_match( '/^\d{1,9}$/D', $p[3] ) ) || ( $p[4] !== '' && ! preg_match( '/^\d{1,7}(\.\d{1,4})?$/D', $p[4] ) ) ) {
            $errors[] = sprintf( 'Line %d: use country,state,postcode,expected zone ID,expected base price. Leave optional expectations blank.', $n ); continue;
        }
        $rows[] = ['line'=>$n,'country'=>strtoupper($p[0]),'state'=>strtoupper($p[1]),'postcode'=>strtoupper($p[2]),'zone'=>$p[3] === '' ? null : (int)$p[3],'price'=>$p[4] === '' ? null : (float)$p[4]];
    }
    return [$rows,$errors];
}

function compare_config( array $row, int $zone, array $fixed, int $unknown_flat, int $delivery, bool $allowed, bool $enabled ): array {
    $findings = []; $status = 'pass';
    if ( ! $enabled ) { $findings[] = 'Store shipping is disabled.'; $status = 'review'; }
    if ( ! $allowed ) { $findings[] = 'Country is not in the store’s shipping country list.'; $status = 'review'; }
    if ( $delivery === 0 ) { $findings[] = 'No enabled non-pickup zone method was found. Check delivery configuration.'; $status = 'review'; }
    if ( $row['zone'] !== null && $row['zone'] !== $zone ) { $findings[] = 'Expected zone does not match.'; $status = 'mismatch'; }
    if ( $row['price'] !== null ) {
        $match = false;
        foreach ( $fixed as $v ) { if ( abs( $v - $row['price'] ) < 0.00001 ) { $match = true; break; } }
        if ( ! $match ) {
            if ( $unknown_flat > 0 ) { $findings[] = 'Expected fixed base price not found; formula or blank flat-rate costs need manual review.'; if ( $status !== 'mismatch' ) { $status = 'review'; } }
            else { $findings[] = 'Expected fixed flat-rate base price not found.'; $status = 'mismatch'; }
        }
    }
    if ( $status === 'pass' && $row['zone'] === null && $row['price'] === null ) { $status = 'observed'; }
    if ( ! $findings ) { $findings[] = $status === 'pass' ? 'Entered configuration expectations match.' : 'Configuration observed; no expectations entered.'; }
    return [$status,$findings];
}
