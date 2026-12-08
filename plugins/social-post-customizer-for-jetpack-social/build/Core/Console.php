<?php
declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Build\Core;

/**
 * Console Output Helper
 *
 * Responsible only for console output.
 *
 * @package JetpackSocialPostCustomizer
 * @since   3.0.0
 */
final class Console
{
  /**
     * Print title.
     */
  public function title(string $title): void
  {
    $this->separator('=');
    $this->line($title);
    $this->separator('=');
  }
  
  /**
     * Print section title.
     */
  public function section(string $title): void
  {
    $this->blank();
    $this->separator('-');
    $this->line($title);
    $this->separator('-');
  }
  
  /**
     * Normal line.
     */
  public function line(string $message = ''): void
  {
     // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output is not HTML.
    echo $message . PHP_EOL;
  }
  
  /**
     * Success message.
     */
  public function success(string $message): void
  {
     // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output is not HTML.
    echo "[OK] {$message}" . PHP_EOL;
  }
  
  /**
     * Warning message.
     */
  public function warning(string $message): void
  {
     // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output is not HTML.
    echo "[WARN] {$message}" . PHP_EOL;
  }
  
  /**
     * Error message.
     */
  public function error(string $message): void
  {
     // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output is not HTML.
    echo "[ERROR] {$message}" . PHP_EOL;
  }
  
  /**
     * Information message.
     */
  public function info(string $message): void
  {
     // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output is not HTML.
    echo "[INFO] {$message}" . PHP_EOL;
  }
  
  /**
     * Blank line.
     */
  public function blank(): void
  {
    echo PHP_EOL;
  }
  
  /**
     * Horizontal separator.
     */
  public function separator(
  string $char = '-',
  int $length = 60
  ): void {
     // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output is not HTML.
    echo str_repeat($char, $length) . PHP_EOL;
  }
}
