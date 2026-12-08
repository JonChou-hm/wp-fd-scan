<?php
declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Build\Services;

use JetpackSocialPostCustomizer\Build\Core\FileSystem;

/**
 * Scanner
 *
 * Scans PHP source files and extracts
 * translatable strings.
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */
final class Scanner
{
  /**
     * @var FileSystem
     */
  private FileSystem $filesystem;
  
  /**
     * Translation function patterns.
     *
     * @var string[]
     */
  private const PATTERNS = [
  
  '__',
  
  '_e',
  
  'esc_html__',
  
  'esc_html_e',
  
  'esc_attr__',
  
  'esc_attr_e',
  
  '_x',
  
  '_ex',
  
  '_n',
  
  '_nx',
  
  '_n_noop',
  
  '_nx_noop',
  
  'esc_html_x',
  
  'esc_attr_x',
  ];
  
  public function __construct(
  FileSystem $filesystem
  ) {
    $this->filesystem = $filesystem;
  }
  
  /**
     * Scan directory recursively.
     *
     * @return array<int,array<string,mixed>>
     */
  public function scan(
  string $directory
  ): array {
    
    $files = $this->filesystem->files(
    $directory,
    'php'
    );
    
    $entries = [];
    
    foreach ($files as $file) {
      
      foreach ($this->scanFile($file) as $entry) {
        $entries[] = $entry;
      }
      
    }
    
    return $this->unique($entries);
    
  }
  
  /**
     * Scan single file.
     *
     * @return array<int,array<string,mixed>>
     */
  private function scanFile(
  string $file
  ): array {
    
    $source = $this->filesystem->read($file);
    
    $entries = [];
    
    foreach (self::PATTERNS as $function) {
      
      $regex = sprintf(
      '/%s\s*\(\s*[\'"](.+?)[\'"]\s*,/s',
      preg_quote(
      $function,
      '/'
      )
      );
      
      if (
      !preg_match_all(
      $regex,
      $source,
      $matches,
      PREG_SET_ORDER
      )
      ) {
        continue;
      }
      
      foreach ($matches as $match) {
        
        $entries[] = [
        
        'msgid' => stripcslashes(
        trim($match[1])
        ),
        
        'file' => $file,
        
        'function' => $function,
        
        ];
        
      }
      
    }
    
    return $entries;
    
  }
  
  /**
     * Remove duplicate msgid.
     *
     * @param array<int,array<string,mixed>> $entries
     *
     * @return array<int,array<string,mixed>>
     */
  private function unique(
  array $entries
  ): array {
    
    $result = [];
    
    $seen = [];
    
    foreach ($entries as $entry) {
      
      if (
      isset(
      $seen[
      $entry['msgid']
      ]
      )
      ) {
        continue;
      }
      
      $seen[
      $entry['msgid']
      ] = true;
      
      $result[] = $entry;
      
    }
    
    usort(
    $result,
    static fn(
    array $a,
    array $b
    ) => strcmp(
    $a['msgid'],
    $b['msgid']
    )
    );
    
    return $result;
    
  }
}