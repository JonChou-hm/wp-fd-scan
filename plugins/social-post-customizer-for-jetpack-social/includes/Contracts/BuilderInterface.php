<?php
/**
 * Builder Interface
 *
 * Defines the contract for all social message builders.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Interface BuilderInterface
 *
 * Every message builder must implement this interface.
 */
interface BuilderInterface {
  
  /**
     * Build the final social message.
     *
     * @param array<string,mixed> $context Context data.
     * @return string
     */
  public function build( array $context ): string;
  
  /**
     * Validate the supplied context.
     *
     * @param array<string,mixed> $context Context data.
     * @return bool
     */
  public function validate( array $context ): bool;
  
  /**
     * Set template.
     *
     * @param string $template Template string.
     * @return self
     */
  public function setTemplate( string $template ): self;
  
  /**
     * Get current template.
     *
     * @return string
     */
  public function getTemplate(): string;
  
  /**
     * Set template variables.
     *
     * @param array<string,mixed> $variables Variables.
     * @return self
     */
  public function setVariables( array $variables ): self;
  
  /**
     * Get template variables.
     *
     * @return array<string,mixed>
     */
  public function getVariables(): array;
  
  /**
     * Reset builder state.
     *
     * @return void
     */
  public function reset(): void;
  
  /**
     * Return available placeholders.
     *
     * @return array<int,string>
     */
  public function getAvailablePlaceholders(): array;
}