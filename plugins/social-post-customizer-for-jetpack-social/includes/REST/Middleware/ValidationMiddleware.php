<?php
/**
 * Validation Middleware
 *
 * Validates REST API request parameters.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\REST\Middleware;

use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Validation middleware.
 */
final class ValidationMiddleware extends AbstractMiddleware {
  
  /**
     * Validation rules.
     *
     * @var array<string,array<string,mixed>>
     */
  private array $rules = array();
  
  /**
     * Constructor.
     *
     * @param array<string,array<string,mixed>> $rules Validation rules.
     */
  public function __construct( array $rules = array() ) {
    
    $this->rules = $rules;
  }
  
  /**
     * Handle validation.
     *
     * @param WP_REST_Request $request Request.
     *
     * @return bool|WP_Error
     */
  public function handle(
  WP_REST_Request $request
  ): bool|WP_Error {
    
    foreach ( $this->rules as $field => $rule ) {
      
      $value = $request->get_param( $field );
      
      /*
             * Required
             */
      if (
      ! empty( $rule['required'] ) &&
      ( null === $value || '' === $value )
      ) {
        
        return new WP_Error(
        'jspc_validation_required',
        sprintf(
        /* translators: %s: field name */
        __( '%s is required.', 'social-post-customizer-for-jetpack-social' ),
        $field
        ),
        array(
        'status' => 422,
        )
        );
      }
      
      if ( null === $value ) {
        continue;
      }
      
      /*
             * Integer
             */
      if (
      isset( $rule['type'] ) &&
      'integer' === $rule['type'] &&
      ! is_numeric( $value )
      ) {
        
        return new WP_Error(
        'jspc_validation_integer',
        sprintf(
        /* translators: %s: field name. */
        __( '%s must be an integer.', 'social-post-customizer-for-jetpack-social' ),
        $field
        ),
        array(
        'status' => 422,
        )
        );
      }
      
      /*
             * Enum
             */
      if (
      isset( $rule['enum'] ) &&
      is_array( $rule['enum'] ) &&
      ! in_array( $value, $rule['enum'], true )
      ) {
        
        return new WP_Error(
        'jspc_validation_enum',
        sprintf(
        /* translators: %s: field name. */
        __( 'Invalid value for %s.', 'social-post-customizer-for-jetpack-social' ),
        $field
        ),
        array(
        'status' => 422,
        )
        );
      }
      
      /*
             * Min Length
             */
      if (
      isset( $rule['minLength'] ) &&
      is_string( $value ) &&
      mb_strlen( $value ) < (int) $rule['minLength']
      ) {
        
        return new WP_Error(
        'jspc_validation_min_length',
        sprintf(
        /* translators: %s: field name. */
        __( '%s is too short.', 'social-post-customizer-for-jetpack-social' ),
        $field
        ),
        array(
        'status' => 422,
        )
        );
      }
      
      /*
             * Max Length
             */
      if (
      isset( $rule['maxLength'] ) &&
      is_string( $value ) &&
      mb_strlen( $value ) > (int) $rule['maxLength']
      ) {
        
        return new WP_Error(
        'jspc_validation_max_length',
        sprintf(
        /* translators: %s: field name. */
        __( '%s is too long.', 'social-post-customizer-for-jetpack-social' ),
        $field
        ),
        array(
        'status' => 422,
        )
        );
      }
    }
    
    return true;
  }
  
  /**
     * Set validation rules.
     *
     * @param array<string,array<string,mixed>> $rules Rules.
     *
     * @return self
     */
  public function setRules(
  array $rules
  ): self {
    
    $this->rules = $rules;
    
    return $this;
  }
  
  /**
     * Get validation rules.
     *
     * @return array<string,array<string,mixed>>
     */
  public function getRules(): array {
    
    return $this->rules;
  }
}
