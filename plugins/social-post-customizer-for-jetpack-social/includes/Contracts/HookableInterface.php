<?php
/**
 * Hookable Interface
 *
 * Defines the contract for classes that register
 * WordPress actions and filters.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Interface HookableInterface.
 */
interface HookableInterface {
  
  /**
     * Register WordPress hooks.
     *
     * @return void
     */
  public function register(): void;
}