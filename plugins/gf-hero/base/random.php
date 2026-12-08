<?php

if ( ! defined( 'TGGH_URL' ) ) {
    exit;
}

global $tggh_random_bytes;
global $tggh_random_byte_count;
global $tggh_random_byte_index;

function tggh_next_random_byte( $pool_size = 20 ) {
    global $tggh_random_bytes;
    global $tggh_random_byte_count;
    global $tggh_random_byte_index;

    if ( $tggh_random_byte_index === $tggh_random_byte_count ) {
        $tggh_random_byte_count = $pool_size;
        $tggh_random_byte_index = 0;

        if ( function_exists( 'random_bytes' ) ) {
            $tggh_random_bytes = random_bytes( $pool_size );
        } else if ( function_exists( 'openssl_random_pseudo_bytes' ) ) {
            $tggh_random_bytes = openssl_random_pseudo_bytes( $pool_size );
        } else {
            $tggh_random_bytes = array();
            for ( $i = 0; $i < $pool_size; ++$i ) {
                $tggh_random_bytes []= chr( mt_rand( 0, 255 ) );
            }
        }
    }

    return $tggh_random_bytes[$tggh_random_byte_index++];
}

global $tggh_re_word_unsafe;

$tggh_re_word_unsafe = (
    '/(?:' .
        'a(?:n(?:al|us)|s[sn]|rs[ckq])|' .
        'b(?:ang|dsm|oob|one|utt|i?mbo?|onz|ugr|ite|ord)|' .
        'c(?:[oa][ckqn]{1,2}[oa]?|o[qn]|ovi|u[mln]t?|hu[jp]|urv|ulo|hat|lit)|' .
        'd(?:[ie]?[ckq]{2}|[iy][ckq]e)|' .
        'f(?:ag|[ei][ckq][ae]?|ist|[uickq][ckq]{1,2}|uq|o(?:tz|ll|ut)|rat)|' .
        'ga[ye]|' .
        'h(?:oo[ckq]|o[rv]n|ump|ack|ero|ij[ao])|' .
        'j(?:a?[ckq]{2}|er[ckq]|ug|eba)|' .
        'k(?:[oa][ckq][oe]|ono?|urv|a[ckq]{2})|' .
        'l(?:e(?:sb|z)|ort)|gbt|' .
        'm(?:ilf|org|op?se?|u(?:ft|sc|na)|e?rd)|' .
        'n(?:[ie]gg?[er]|ip|ud|[yi]m[pf]|a[ckq]{2}|utt?|azi)|' .
        'o(?:rg[ya]|var|rin)|' .
        'p(?:a[ckq]i|e?n?[iu]ss?|ipi|i?[zs]d|o(?:o|rn)|op[pe]|e(?:[dz]o|rv)|u[tl][aei])|' .
        'que|' .
        'r(?:ap[ei]|e[ckq]t)|' .
        's(?:[ckqr]at|ex|h[ie]?t|[lm]u?t|u[ckq]{1,2}|[ckq]{2}|ra[ct]|uli|eme|[mn]a[ckq]|a?lop?|u[ckq]e)|' .
        't(?:it|ra[nv]|wa?t|rio)|' .
        'ure|' .
        'v(?:i?ag|er?g|o[yg]e|u?lv)|' .
        'w(?:an[ckq]|hor|ich)|' .
        'z(?:mrd|rat|izi)|' .
        '666' .
    ')/i'
);

function tggh_random_int( $min, $max, $pool_size = 20 ) {
    if ( function_exists( 'random_int' ) ) {
        return random_int( $min, $max );
    } else {
        $min = ceil( $min );
        $max = floor( $max );

        return (int) (
            ( ord( tggh_next_random_byte( $pool_size ) ) / 255 ) *
            ( $max - $min ) + $min
        );
    }
}

// Format:
//
// A = alpha (uppercase)
// a = alpha (lowercase)
// B = alpha (mixed case)
// C = alphanumeric (uppercase)
// c = alphanumeric (lowercase)
// D = alphanumeric (mixed case)
// N = numeric
// M = dissimilar numeric
// P = dissimilar alpha (uppercase)
// p = dissimilar alpha (lowercase)
// Q = dissimilar alpha (mixed case)
// I = dissimilar alphanumeric (uppercase)
// i = dissimilar alphanumeric (lowercase)
// J = dissimilar alphanumeric (mixed case)
// X = hexadecimal (uppercase)
// x = hexadecimal (lowercase)
// \ = escape next character
//
// Example:
//
// ACCC-BBBB

define( 'TGGH_RND_ALPHA_UPPER',   'ABCDEFGHIJKLMNOPQRSTUVWXYZ' );
define( 'TGGH_RND_ALPHA_LOWER',   'abcdefghijklmnopqrstuvwxyz' );
define( 'TGGH_RND_ALPHA_MIXED',   'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz' );
define( 'TGGH_RND_ALNUM_UPPER',   '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ' );
define( 'TGGH_RND_ALNUM_LOWER',   '0123456789abcdefghijklmnopqrstuvwxyz' );
define( 'TGGH_RND_ALNUM_MIXED',   '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz' );
define( 'TGGH_RND_DIGITS',        '0123456789' );
define( 'TGGH_RND_D_DIGITS',      '23456789' );
define( 'TGGH_RND_D_ALPHA_UPPER', 'ABCDEFGHJKLMNPQRSTUVWXYZ' );
define( 'TGGH_RND_D_ALPHA_LOWER', 'abcdefghjkmnpqrstuvwxyz' );
define( 'TGGH_RND_D_ALPHA_MIXED', 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz' );
define( 'TGGH_RND_D_ALNUM_UPPER', '23456789ABCDEFGHJKLMNPQRSTUVWXYZ' );
define( 'TGGH_RND_D_ALNUM_LOWER', '23456789abcdefghjkmnpqrstuvwxyz' );
define( 'TGGH_RND_D_ALNUM_MIXED', '23456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz' );
define( 'TGGH_RND_HEX_UPPER',     '0123456789ABCDEF' );
define( 'TGGH_RND_HEX_LOWER',     '0123456789abcdef' );

function tggh_read_random_id_alphabet( $format_character ) {
    switch ( $format_character ) {
        case 'A': return TGGH_RND_ALPHA_UPPER;
        case 'a': return TGGH_RND_ALPHA_LOWER;
        case 'B': return TGGH_RND_ALPHA_MIXED;
        case 'C': return TGGH_RND_ALNUM_UPPER;
        case 'c': return TGGH_RND_ALNUM_LOWER;
        case 'D': return TGGH_RND_ALNUM_MIXED;
        case 'N': return TGGH_RND_DIGITS;
        case 'M': return TGGH_RND_D_DIGITS;
        case 'P': return TGGH_RND_D_ALPHA_UPPER;
        case 'p': return TGGH_RND_D_ALPHA_LOWER;
        case 'Q': return TGGH_RND_D_ALPHA_MIXED;
        case 'I': return TGGH_RND_D_ALNUM_UPPER;
        case 'i': return TGGH_RND_D_ALNUM_LOWER;
        case 'J': return TGGH_RND_D_ALNUM_MIXED;
        case 'X': return TGGH_RND_HEX_UPPER;
        case 'x': return TGGH_RND_HEX_LOWER;
        default:  return null;
    }
}

function tggh_list_random_id_slots( $format ) {
    $slots = array();
    $parse = true;

    for ( $i = 0, $len = strlen( $format ); $i < $len; ++$i ) {
        $f = $format[$i];

        if ( ! $parse ) {
            $slots []= array( 'characters' => $f, 'is_escaped' => true );
            $parse = true;
            continue;
        }

        if ( $f === '\\' ) {
            $parse = false;
            continue;
        }

        $alphabet = tggh_read_random_id_alphabet( $f );

        $slots []= array(
            'characters' => is_null( $alphabet ) ? $f : $alphabet,
            'is_escaped' => false
        );
    }

    return $slots;
}

function tggh_is_random_id_text_safe( $text ) {
    global $tggh_re_word_unsafe;

    return ! preg_match( $tggh_re_word_unsafe, $text );
}

function tggh_generate_random_id( $format, $_iter = 0 ) {
    $result = '';
    $str = '';

    foreach ( tggh_list_random_id_slots( $format ) as $slot ) {
        $characters = $slot['characters'];

        $c = strlen( $characters ) === 1
            ? $characters
            : $characters[tggh_random_int( 0, strlen( $characters ) - 1 )];

        if ( $slot['is_escaped'] || ctype_alnum( $c ) ) {
            $str .= $c;
        }

        $result .= $c;
    }

    if ( $_iter < 20 && ! tggh_is_random_id_text_safe( $str ) ) {
        $result = tggh_generate_random_id( $format, $_iter + 1 );
    }

    return $result;
}

function tggh_count_random_id_possibilities( $format ) {
    $count = 1;

    foreach ( tggh_list_random_id_slots( $format ) as $slot ) {
        $count *= strlen( $slot['characters'] );
    }

    return $count;
}

function tggh_count_random_id_bytes( $format ) {
    return count( tggh_list_random_id_slots( $format ) );
}

function tggh_list_safe_random_ids( $format ) {
    $random_ids = array( '' );

    foreach ( tggh_list_random_id_slots( $format ) as $slot ) {
        $longer_random_ids = array();

        foreach ( $random_ids as $random_id ) {
            for ( $i = 0, $len = strlen( $slot['characters'] ); $i < $len; ++$i ) {
                $longer_random_ids []= $random_id . $slot['characters'][$i];
            }
        }

        $random_ids = $longer_random_ids;
    }

    return array_values( array_filter( $random_ids, function( $random_id ) {
        return tggh_is_random_id_text_safe( preg_replace( '/[^a-zA-Z0-9]/', '', $random_id ) );
    } ) );
}
