<?php
declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Build\Core;

use RuntimeException;

/**
 * FileSystem
 *
 * Centralized file and directory operations for the Build System.
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */
final class FileSystem
{
  /**
     * Check whether a file exists.
     */
  public function fileExists(string $file): bool
  {
    return is_file($file);
  }
  
  /**
     * Check whether a directory exists.
     */
  public function directoryExists(string $directory): bool
  {
    return is_dir($directory);
  }
  
  /**
     * Create directory recursively.
     *
     * @throws RuntimeException
     */
  public function makeDirectory(
  string $directory,
  int $permissions = 0755
  ): void {
    
    if ($this->directoryExists($directory)) {
      return;
    }
    
     // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Local build utility writes to the build workspace.
    if (!mkdir($directory, $permissions, true)
    && !$this->directoryExists($directory)
    ) {
      throw new RuntimeException(
      // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Build-only diagnostic exception; message is not rendered as HTML.
      'Unable to create directory.'
      );
    }
  }
  
  /**
     * Delete a file.
     */
  public function deleteFile(string $file): void
  {
    if ($this->fileExists($file)) {
       // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Local build workspace cleanup.
      @unlink($file);
    }
  }
  
  /**
     * Copy a file.
     *
     * @throws RuntimeException
     */
  public function copy(
  string $source,
  string $destination
  ): void {
    
    if (!$this->fileExists($source)) {
      throw new RuntimeException(
      // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Build-only diagnostic exception; message is not rendered as HTML.
      'Source file not found.'
      );
    }
    
    $directory = dirname($destination);
    
    $this->makeDirectory($directory);
    
    if (!copy($source, $destination)) {
      throw new RuntimeException(
      // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Build-only diagnostic exception; message is not rendered as HTML.
      'Unable to copy file.'
      );
    }
  }
  
  /**
     * Write file contents.
     *
     * @throws RuntimeException
     */
  public function write(
  string $file,
  string $contents
  ): void {
    
    $this->makeDirectory(dirname($file));
    
    if (file_put_contents($file, $contents) === false) {
      throw new RuntimeException(
      // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Build-only diagnostic exception; message is not rendered as HTML.
      'Unable to write file.'
      );
    }
  }
  
  /**
     * Read file contents.
     *
     * @throws RuntimeException
     */
  public function read(string $file): string
  {
    if (!$this->fileExists($file)) {
      throw new RuntimeException(
      // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Build-only diagnostic exception; message is not rendered as HTML.
      'File not found.'
      );
    }
    
    $contents = file_get_contents($file);
    
    if ($contents === false) {
      throw new RuntimeException(
      // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Build-only diagnostic exception; message is not rendered as HTML.
      'Unable to read file.'
      );
    }
    
    return $contents;
  }
  
  /**
     * Get all files recursively.
     *
     * @return string[]
     */
  public function files(
  string $directory,
  string $extension = 'php'
  ): array {
    
    if (!$this->directoryExists($directory)) {
      return [];
    }
    
    $iterator = new \RecursiveIteratorIterator(
    new \RecursiveDirectoryIterator(
    $directory,
    \FilesystemIterator::SKIP_DOTS
    )
    );
    
    $files = [];
    
    foreach ($iterator as $file) {
      
      if (!$file->isFile()) {
        continue;
      }
      
      if (
      strtolower(
      $file->getExtension()
      ) !== strtolower($extension)
      ) {
        continue;
      }
      
      $files[] = $file->getPathname();
    }
    
    sort($files);
    
    return $files;
  }
  
  /**
     * Delete directory recursively.
     */
  public function removeDirectory(
  string $directory
  ): void {
    
    if (!$this->directoryExists($directory)) {
      return;
    }
    
    $iterator = new \RecursiveIteratorIterator(
    new \RecursiveDirectoryIterator(
    $directory,
    \FilesystemIterator::SKIP_DOTS
    ),
    \RecursiveIteratorIterator::CHILD_FIRST
    );
    
    foreach ($iterator as $item) {
      
      if ($item->isDir()) {
         // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Local build workspace cleanup.
        @rmdir($item->getPathname());
      } else {
       // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Local build workspace cleanup.
        @unlink($item->getPathname());
      }
      
    }
    
         // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Local build workspace cleanup.
    @rmdir($directory);
  }
}
