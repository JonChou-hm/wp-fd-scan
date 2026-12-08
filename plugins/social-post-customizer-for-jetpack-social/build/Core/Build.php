<?php
declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Build\Core;

use JetpackSocialPostCustomizer\Build\Services\MoGenerator;
use JetpackSocialPostCustomizer\Build\Services\PoGenerator;
use JetpackSocialPostCustomizer\Build\Services\PotGenerator;
use JetpackSocialPostCustomizer\Build\Services\Scanner;
use JetpackSocialPostCustomizer\Build\Services\TranslationDictionary;
use JetpackSocialPostCustomizer\Build\Tasks\LanguageTask;
use JetpackSocialPostCustomizer\Core\Plugin;

final class Build
{
  private Console $console;

  public function __construct()
  {
    $this->console = new Console();
  }

  /**
   * Execute the build tasks implemented in the LTS tree.
   */
  public function run(): void
  {
    $this->header();

    $rootPath = dirname( __DIR__, 2 );
    $filesystem = new FileSystem();
    $languagesPath = $rootPath . '/languages';
    $locale = defined('JSPC_BUILD_LOCALE') ? JSPC_BUILD_LOCALE : 'ja_JP';

    if (!in_array($locale, Plugin::supportedLocales(), true)) {
      throw new \InvalidArgumentException(
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- build locale is a CLI/build diagnostic, not HTML.
       'Unsupported JSPC build locale: ' . $locale
      );
    }

    $task = new LanguageTask(
      $this->console,
      $filesystem,
      new Scanner( $filesystem ),
      new PotGenerator(
        $filesystem,
        $languagesPath . '/social-post-customizer-for-jetpack-social.pot'
      ),
      new PoGenerator(
        $filesystem,
        new TranslationDictionary(),
        $languagesPath . '/social-post-customizer-for-jetpack-' . $locale . '.po'
      ),
      new MoGenerator(
        $filesystem,
        $languagesPath . '/social-post-customizer-for-jetpack-' . $locale . '.mo'
      ),
      $rootPath,
      $locale
    );

    $task->run();
    $this->footer();
  }

  private function header(): void
  {
    $this->console->title( 'Post Customizer for Jetpack Social' );
    $this->console->line( 'Build System 3.0 LTS' );
    $this->console->separator();
  }

  private function footer(): void
  {
    $this->console->separator();
    $this->console->success( 'Build completed successfully.' );
  }
}
