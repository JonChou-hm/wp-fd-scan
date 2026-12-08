<?php
/**
 * Language Task
 *
 * Builds POT and PO translation files.
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Build\Tasks;

use JetpackSocialPostCustomizer\Build\Core\Console;
use JetpackSocialPostCustomizer\Build\Core\FileSystem;
use JetpackSocialPostCustomizer\Build\Services\MoGenerator;
use JetpackSocialPostCustomizer\Build\Services\PoGenerator;
use JetpackSocialPostCustomizer\Build\Services\PoParser;
use JetpackSocialPostCustomizer\Build\Services\PotGenerator;
use JetpackSocialPostCustomizer\Build\Services\Scanner;

defined('ABSPATH') || exit;

/**
 * Language build task.
 *
 * Builds POT, PO and MO files for the selected locale.
 *
 * The legacy constructor compatibility is retained for LTS safety,
 * while the explicit locale argument controls the generated PO/MO names.
 */
final class LanguageTask
{
    private Console $console;
    private FileSystem $filesystem;
    private Scanner $scanner;
    private PotGenerator $potGenerator;
    private PoGenerator $poGenerator;
    private MoGenerator $moGenerator;
    private string $rootPath;
    private string $locale;

    /**
     * Constructor.
     *
     * The sixth argument accepts the legacy MoGenerator instance for
     * backward compatibility. The seventh argument is the project root and
     * the eighth argument is the selected locale.
     *
     * @param Console                         $console       Console.
     * @param FileSystem                      $filesystem    File system.
     * @param Scanner                         $scanner       Scanner.
     * @param PotGenerator                    $potGenerator  POT generator.
     * @param PoGenerator                     $poGenerator   PO generator.
     * @param MoGenerator|string              $legacyValue  Legacy MO generator
     *                                                      or root path.
     * @param string|null                     $rootPath      Project root.
     */
    public function __construct(
        Console $console,
        FileSystem $filesystem,
        Scanner $scanner,
        PotGenerator $potGenerator,
        PoGenerator $poGenerator,
        MoGenerator|string $legacyValue,
        ?string $rootPath = null,
        string $locale = 'ja_JP'
    ) {
        $this->console = $console;
        $this->locale = $locale;
        $this->filesystem = $filesystem;
        $this->scanner = $scanner;
        $this->potGenerator = $potGenerator;
        $this->poGenerator = $poGenerator;
        $this->moGenerator = $legacyValue instanceof MoGenerator
            ? $legacyValue
            : new MoGenerator(
                $filesystem,
                rtrim($rootPath ?? '', DIRECTORY_SEPARATOR)
                    . DIRECTORY_SEPARATOR
                    . 'languages'
                    . DIRECTORY_SEPARATOR
                    . 'social-post-customizer-for-jetpack-social-' . $locale . '.mo'
            );

        // Keep the legacy argument order stable for the LTS build.

        if (is_string($legacyValue)) {
            $this->rootPath = rtrim(
                $legacyValue,
                DIRECTORY_SEPARATOR
            );
        } elseif (is_string($rootPath)) {
            $this->rootPath = rtrim(
                $rootPath,
                DIRECTORY_SEPARATOR
            );
        } else {
            throw new \InvalidArgumentException(
                'LanguageTask requires a valid project root path.'
            );
        }
    }

    /**
     * Execute the language build.
     *
     * @return void
     */
    public function run(): void
    {
        $this->console->section('Language Build');

        $entries = $this->scan();

        $this->generatePot($entries);

        $this->generatePo($entries);

        $this->generateMo($entries);

        $this->console->success(
            'Language build completed.'
        );
    }

    /**
     * Generate MO.
     *
     * @param array<int,mixed> $entries Translation entries.
     *
     * @return void
     */
    private function generateMo(array $entries): void
    {
        $this->console->info('Generating MO...');

        $poFile = rtrim($this->rootPath, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR . 'languages'
            . DIRECTORY_SEPARATOR . 'social-post-customizer-for-jetpack-social-'
            . $this->locale . '.po';

        $parser = new PoParser($this->filesystem);
        $poEntries = $parser->parse($poFile);
        $translations = [];

        foreach ($poEntries as $entry) {
            $msgid = (string) ($entry['msgid'] ?? '');
            $msgstr = (string) ($entry['msgstr'] ?? '');

            if ('' !== $msgid && '' !== $msgstr) {
                $translations[$msgid] = $msgstr;
            }
        }

        $this->moGenerator->generate(
            $translations,
            $this->locale
        );

        $this->console->success('MO generated from PO.');
    }

    /**
     * Scan source files.
     *
     * @return array<int,mixed>
     */
    private function scan(): array
    {
        $this->console->info(
            'Scanning PHP source files...'
        );

        $entries = $this->scanner->scan(
            $this->rootPath
        );

        $this->console->success(
            sprintf(
                '%d translation strings found.',
                count($entries)
            )
        );

        return $entries;
    }

    /**
     * Generate POT.
     *
     * @param array<int,mixed> $entries Translation entries.
     *
     * @return void
     */
    private function generatePot(array $entries): void
    {
        $this->console->info(
            'Generating POT...'
        );

        $this->potGenerator->generate(
            $entries
        );

        $this->console->success(
            'POT generated.'
        );
    }

    /**
     * Generate PO.
     *
     * @param array<int,mixed> $entries Translation entries.
     *
     * @return void
     */
    private function generatePo(array $entries): void
    {
        $this->console->info('Generating PO...');
        $this->poGenerator->generate($entries, $this->locale);
        $this->console->success('PO generated.');
    }
}
