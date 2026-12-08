<?php
declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Build\Services;

use JetpackSocialPostCustomizer\Build\Core\FileSystem;

/**
 * POT Generator
 *
 * Generates gettext POT template.
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */
final class PotGenerator
{
  /**
     * FileSystem
     */
  private FileSystem $filesystem;
  
  /**
     * Output file.
     */
  private string $outputFile;
  
  public function __construct(
  FileSystem $filesystem,
  string $outputFile
  ) {
    $this->filesystem = $filesystem;
    $this->outputFile = $outputFile;
  }
  /**
 * Generate POT file.
 *
 * @param array<int,array<string,mixed>> $entries
 */
  public function generate(
  array $entries
  ): void {
    
    $content = $this->buildHeader();
    
    foreach ($entries as $entry) {
      
      $content .= sprintf(
      "#: %s\nmsgid \"%s\"\nmsgstr \"\"\n\n",
      $entry['file'],
      $this->escape($entry['msgid'])
      );
      
    }
    
    $this->filesystem->write(
    $this->outputFile,
    $content
    );
    
  }
  /**
 * Build POT header.
 */
  private function buildHeader(): string
  {
    return implode( "\n", array(
        'msgid ""',
        'msgstr ""',
        '"Project-Id-Version: Post Customizer for Jetpack Social 3.0.0 LTS\n"',
        '"Report-Msgid-Bugs-To: \n"',
        '"POT-Creation-Date: ' . $this->currentDate() . '\n"',
        '"PO-Revision-Date: YEAR-MO-DA HO:MI+ZONE\n"',
        '"Last-Translator: \n"',
        '"Language-Team: \n"',
        '"Language: \n"',
        '"MIME-Version: 1.0\n"',
        '"Content-Type: text/plain; charset=UTF-8\n"',
        '"Content-Transfer-Encoding: 8bit\n"',
        '"X-Domain: social-post-customizer-for-jetpack-social\n"',
        '"X-Generator: Post Customizer for Jetpack Social Language Builder\n"',
        '"X-Poedit-KeywordsList: __;_e;esc_html__;esc_html_e;esc_attr__;esc_attr_e;_x;_ex;_n;_nx\n"',
        '',
    ) );
}

/**
 * Current UTC date.
 */
private function currentDate(): string
{
    return gmdate('Y-m-d H:iO');
}
/**
 * Escape gettext string.
 */
private function escape(string $text): string
{
    return str_replace(
        ["\\", "\"", "\n", "\r"],
["\\\\", "\\\"", "\\n", ""],
$text
);
}
}