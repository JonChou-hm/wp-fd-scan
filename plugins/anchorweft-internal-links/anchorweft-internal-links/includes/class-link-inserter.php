<?php
/**
 * Text-only internal link insertion, derived from SoftForWP’s internal-link engine.
 *
 * @package SoftForWPAnchorWeft
 */

namespace SoftForWP\AnchorWeft\Directory;

if ( ! defined( 'ABSPATH' ) ) {
 exit;
}

final class Link_Inserter {

 /**
  * Find and link the first complete matching anchor outside protected markup.
  *
  * @param string $html Raw post content.
  * @param string $anchor Anchor phrase.
  * @param string $url Internal URL.
  * @param bool   $case_sensitive Whether to match exact case.
  * @return string Updated content, or the original if nothing matched.
  */
 public static function insert( $html, $anchor, $url, $case_sensitive ) {
  if ( '' === $anchor || '' === esc_url( $url, array( 'http', 'https' ) ) ) {
   return $html;
  }

  $parts = preg_split( '~(<!--.*?(?:-->|$)|<(?:[^>"\']|"[^"]*"|\'[^\']*\')+>)~s', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
  if ( ! is_array( $parts ) ) {
   return $html;
  }

  $literal = preg_quote( $anchor, '~' );
  if ( ! $case_sensitive && preg_match( '~^(?:tr|az)(?:[_-]|$)~i', get_locale() ) ) {
   $literal = strtr( $literal, array( 'i' => '(?-i:[iIİ])', 'I' => '(?-i:[ıIi])', 'ı' => '(?-i:[ıI])', 'İ' => '(?-i:[iİ])' ) );
  }
  $pattern = '~(?<![\p{L}\p{M}\p{N}_])' . $literal . '(?![\p{L}\p{M}\p{N}_])~u' . ( $case_sensitive ? '' : 'i' );
  $protected = array();
  $raw = '';
  foreach ( $parts as $index => $part ) {
   if ( '' !== $raw ) {
    if ( 1 === $index % 2 && preg_match( '~^</\s*' . preg_quote( $raw, '~' ) . '\s*>$~i', $part ) ) {
     $raw = '';
    }
    continue;
   }
   if ( 1 === $index % 2 ) {
    if ( preg_match( '~^<\s*(/?)\s*(a|script|style|textarea|pre|code|template|noscript|svg|math|button|select|title|head|iframe|kbd|samp|xmp)\b~i', $part, $tag ) ) {
     $name = strtolower( $tag[2] );
     if ( '/' === $tag[1] ) {
      if ( isset( $protected[ $name ] ) && --$protected[ $name ] < 1 ) {
       unset( $protected[ $name ] );
      }
     } elseif ( in_array( $name, array( 'script', 'style', 'textarea', 'title', 'iframe', 'xmp' ), true ) ) {
      $raw = $name;
     } else {
      $protected[ $name ] = ( $protected[ $name ] ?? 0 ) + 1;
     }
    }
    continue;
   }
   if ( $protected || '' === $part ) {
    continue;
   }
   $offset = 0;
   while ( preg_match( $pattern, $part, $match, PREG_OFFSET_CAPTURE, $offset ) ) {
    list( $text, $start ) = $match[0];
    $offset = $start + strlen( $text );
    // A match inside an HTML character reference is not visible as those letters.
    $prefix = substr( $part, max( 0, $start - 40 ), min( 40, $start ) );
    $suffix = substr( $part, $start, 40 );
    if ( preg_match( '/&[#a-z0-9]*$/i', $prefix ) && preg_match( '/^[#a-z0-9]+;/i', $suffix ) ) {
     continue;
    }
    $parts[ $index ] = substr_replace( $part, '<a href="' . esc_url( $url, array( 'http', 'https' ) ) . '">' . $text . '</a>', $start, strlen( $text ) );
    return implode( '', $parts );
   }
  }
  return $html;
 }
}
