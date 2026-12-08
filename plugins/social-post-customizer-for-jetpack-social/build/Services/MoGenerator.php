<?php
/**
 * MO Generator
 *
 * Generates gettext MO translation files.
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Build\Services;

use JetpackSocialPostCustomizer\Build\Core\FileSystem;

defined('ABSPATH') || exit;

/**
 * Generates a gettext MO file from translation pairs.
 */
final class MoGenerator
{
    /**
     * File system.
     *
     * @var FileSystem
     */
    private FileSystem $filesystem;

    /**
     * Output file.
     *
     * @var string
     */
    private string $outputFile;

    /**
     * Constructor.
     *
     * @param FileSystem $filesystem File system.
     * @param string     $outputFile Output file.
     */
    public function __construct(
        FileSystem $filesystem,
        string $outputFile
    ) {
        $this->filesystem = $filesystem;
        $this->outputFile = $outputFile;
    }

    /**
     * Generate a gettext MO file.
     *
     * @param array<string,string> $translations Original => translated.
     *
     * @return void
     */
    public function generate(array $translations, string $locale = 'ja_JP'): void
    {
        $entries = [];

        foreach ($translations as $original => $translated) {
            $original  = (string) $original;
            $translated = (string) $translated;

            if ('' === $original || '' === $translated) {
                continue;
            }

            $entries[$original] = $translated;
        }

        // Add the gettext catalog header so the generated MO is a complete
        // locale-aware catalog for WordPress.
        $entries[''] = implode("\n", [
            'Project-Id-Version: Post Customizer for Jetpack Social 3.0.0 LTS',
            'Language: ' . $locale,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            'Plural-Forms: nplurals=2; plural=(n != 1);',
            'X-Domain: social-post-customizer-for-jetpack-social',
        ]) . "\n";

        ksort($entries, SORT_STRING);

        $count = count($entries);

        $headerSize              = 28;
        $originalTableOffset     = $headerSize;
        $translationTableOffset = $originalTableOffset + (8 * $count);
        $originalStringsOffset   = $translationTableOffset + (8 * $count);

        $originalStrings   = '';
        $translatedStrings = '';
        $originalTable     = '';
        $translationTable  = '';

        foreach ($entries as $original => $translated) {
            $original = (string) $original;
            $translated = (string) $translated;

            $originalTable .= pack(
                'VV',
                strlen($original),
                $originalStringsOffset + strlen($originalStrings)
            );

            $originalStrings .= $original . "\0";
        }

        $translationStringsOffset = $originalStringsOffset + strlen($originalStrings);

        foreach ($entries as $translated) {
            $translated = (string) $translated;

            $translationTable .= pack(
                'VV',
                strlen($translated),
                $translationStringsOffset + strlen($translatedStrings)
            );

            $translatedStrings .= $translated . "\0";
        }

        $header = pack(
            'V7',
            0x950412DE,
            0,
            $count,
            $originalTableOffset,
            $translationTableOffset,
            0,
            0
        );

        $content = $header
            . $originalTable
            . $translationTable
            . $originalStrings
            . $translatedStrings;

        $this->filesystem->write(
            $this->outputFile,
            $content
        );
    }
}
