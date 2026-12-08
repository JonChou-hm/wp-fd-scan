<?php
/**
 * Sanitizer Helper
 *
 * Provides sanitization utilities.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Sanitizer Helper.
 */
final class Sanitizer {
  
  /**
     * Prevent instantiation.
     */
  private function __construct() {}
  
  /**
     * Sanitize text.
     *
     * @param mixed $value Value.
     * @return string
     */
  public static function text( mixed $value ): string {
    
    return sanitize_text_field( (string) $value );
  }
  
  /**
     * Sanitize textarea.
     *
     * @param mixed $value Value.
     * @return string
     */
  public static function textarea( mixed $value ): string {
    
    return sanitize_textarea_field( (string) $value );
  }
  
  /**
     * Sanitize slug.
     *
     * @param mixed $value Value.
     * @return string
     */
  public static function slug( mixed $value ): string {
    
    return sanitize_title( (string) $value );
  }
  
  /**
     * Sanitize email.
     *
     * @param mixed $value Value.
     * @return string
     */
  public static function email( mixed $value ): string {
    
    return sanitize_email( (string) $value );
  }
  
  /**
     * Sanitize URL.
     *
     * @param mixed $value Value.
     * @return string
     */
  public static function url( mixed $value ): string {
    
    return esc_url_raw( (string) $value );
  }
  
  /**
     * Sanitize integer.
     *
     * @param mixed $value Value.
     * @return int
     */
  public static function integer( mixed $value ): int {
    
    return absint( $value );
  }
  
  /**
     * Sanitize float.
     *
     * @param mixed $value Value.
     * @return float
     */
  public static function float( mixed $value ): float {
    
    return (float) filter_var(
    $value,
    FILTER_SANITIZE_NUMBER_FLOAT,
    FILTER_FLAG_ALLOW_FRACTION
    );
  }
  
  /**
     * Sanitize boolean.
     *
     * @param mixed $value Value.
     * @return bool
     */
  public static function boolean( mixed $value ): bool {
    
    return (bool) filter_var(
    $value,
    FILTER_VALIDATE_BOOLEAN
    );
  }
  
  /**
     * Sanitize hashtag.
     *
     * @param mixed $value Value.
     * @return string
     */
  public static function hashtag( mixed $value ): string {
    
    $tag = sanitize_text_field( (string) $value );
    
    $tag = ltrim( $tag, '#' );
    
    return preg_replace(
    '/\s+/u',
    '',
    $tag
    ) ?? '';
  }
  
  /**
     * Sanitize array recursively.
     *
     * @param array<mixed> $data Data.
     * @return array<mixed>
     */
  public static function array( array $data ): array {
    
    foreach ( $data as $key => $value ) {
      
      if ( is_array( $value ) ) {
        
        $data[ $key ] = self::array( $value );
        
        continue;
      }
      
      $data[ $key ] = sanitize_text_field(
      (string) $value
      );
    }
    
    return $data;
  }
  
  /**
     * Sanitize template.
     *
     * Allow placeholders while removing unsafe HTML.
     *
     * @param string $template Template.
     * @return string
     */
  public static function template( string $template ): string {
    
    $template = wp_kses(
    $template,
    array()
    );
    
    return trim( $template );
  }
  
  /**
     * Sanitize filename.
     *
     * @param string $filename Filename.
     * @return string
     */
  public static function filename( string $filename ): string {
    
    return sanitize_file_name( $filename );
  }
}