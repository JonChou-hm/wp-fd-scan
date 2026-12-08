<?php
/**
 * Jetpack Detector
 *
 * Detects Jetpack availability and capabilities.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Detects Jetpack installation and available features.
 */
final class JetpackDetector {
  
  /**
     * Check whether Jetpack is installed.
     *
     * @return bool
     */
  public function isInstalled(): bool {
    
    return defined( 'JETPACK__VERSION' )
    || class_exists( '\Jetpack' )
    || class_exists( '\Automattic\Jetpack\Connection\Manager' );
  }
  
  /**
     * Check whether Jetpack is active.
     *
     * @return bool
     */
  public function isActive(): bool {
    
    return $this->isInstalled();
  }
  
  /**
     * Return Jetpack version.
     *
     * @return string
     */
  public function getVersion(): string {
    
    if ( defined( 'JETPACK__VERSION' ) ) {
      return (string) JETPACK__VERSION;
    }
    
    return '';
  }
  
  /**
     * Determine whether the connection manager is available.
     *
     * @return bool
     */
  public function hasConnectionManager(): bool {
    
    return class_exists(
    '\Automattic\Jetpack\Connection\Manager'
    );
  }
  
  /**
     * Determine whether Social-related classes appear to exist.
     *
     * This intentionally checks only for publicly detectable classes
     * and does not assume any internal API surface.
     *
     * @return bool
     */
  public function hasSocialSupport(): bool {
    
    $classes = array(
    '\Automattic\Jetpack\Social\Social',
    '\Automattic\Jetpack\Social\Connection',
    '\Automattic\Jetpack\Publicize\Publicize',
    );
    
    foreach ( $classes as $class ) {
      
      if ( class_exists( $class ) ) {
        return true;
      }
    }
    
    return false;
  }
  
  /**
     * Return capability information.
     *
     * @return array<string,bool|string>
     */
  public function capabilities(): array {
    
    return array(
    'installed'          => $this->isInstalled(),
    'active'             => $this->isActive(),
    'version'            => $this->getVersion(),
    'connection_manager' => $this->hasConnectionManager(),
    'social_support'     => $this->hasSocialSupport(),
    );
  }
  
  /**
     * Determine whether the environment is compatible.
     *
     * @return bool
     */
  public function isCompatible(): bool {
    
    return $this->isInstalled()
    && version_compare(
    PHP_VERSION,
    '8.1',
    '>='
    );
  }
}