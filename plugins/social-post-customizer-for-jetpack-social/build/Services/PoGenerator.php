<?php
declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Build\Services;

use JetpackSocialPostCustomizer\Build\Core\FileSystem;

/**
 * PO Generator
 *
 * Generates gettext PO translation files.
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */
final class PoGenerator
{
    private FileSystem $filesystem;
    private TranslationDictionary $dictionary;
    private string $outputFile;

    /**
     * @var array<string,string>
     */
    private array $translations = [];

    private string $currentLocale = 'ja_JP';
    private ?PoParser $poParser = null;
    private ?string $existingPoFile = null;

    /**
     * @var array<string,string>
     */
    private array $existingTranslations = [];

    /**
     * Existing PO entries retained during a merge.
     *
     * @var array<int,array<string,mixed>>
     */
    private array $existingEntries = [];

    public function __construct(
        FileSystem $filesystem,
        TranslationDictionary $dictionary,
        string $outputFile,
        ?PoParser $poParser = null,
        ?string $existingPoFile = null
    ) {
        $this->filesystem = $filesystem;
        $this->dictionary = $dictionary;
        $this->outputFile = $outputFile;
        $this->poParser = $poParser ?? new PoParser($filesystem);
        $this->existingPoFile = $existingPoFile ?? $outputFile;
    }

    /**
     * @param array<int,array<string,mixed>> $entries
     */
    public function generate(array $entries, string $locale = 'ja_JP'): void
    {
        $this->currentLocale = $locale;
        $this->translations = [];
        $this->existingTranslations = [];
        $this->existingEntries = $this->loadExistingEntries();

        $content = $this->buildHeader($locale);
        $currentMsgids = [];

        foreach ($entries as $entry) {
            $msgid = (string) ($entry['msgid'] ?? '');

            if ('' === $msgid) {
                continue;
            }

            $currentMsgids[$msgid] = true;
            $content .= $this->buildEntry($entry);
        }

        /*
         * Keep existing PO entries that are not currently returned by the
         * scanner. This prevents a source scan from destructively shrinking
         * the existing PO catalog.
         */
        foreach ($this->existingEntries as $existingEntry) {
            $msgid = (string) ($existingEntry['msgid'] ?? '');

            if ('' === $msgid || isset($currentMsgids[$msgid])) {
                continue;
            }

            $content .= $this->buildExistingEntry($existingEntry);
        }

        $this->filesystem->write(
            $this->outputFile,
            $content
        );
    }

    /**
     * @param array<string,mixed> $entry
     */
    private function buildEntry(array $entry): string
    {
        $msgid = (string) ($entry['msgid'] ?? '');
        $file = (string) ($entry['file'] ?? '');

        $msgstr = $this->resolveTranslation($msgid);
        $this->translations[$msgid] = $msgstr;

        return sprintf(
            "#: %s\nmsgid \"%s\"\nmsgstr \"%s\"\n\n",
            $this->escape($file),
            $this->escape($msgid),
            $this->escape($msgstr)
        );
    }

    /**
     * Retain an existing entry that is not present in the current source scan.
     *
     * @param array<string,mixed> $entry
     */
    private function buildExistingEntry(array $entry): string
    {
        $msgid = (string) ($entry['msgid'] ?? '');
        $msgstr = (string) ($entry['msgstr'] ?? '');

        $output = '';

        foreach ((array) ($entry['comments'] ?? []) as $comment) {
            $comment = (string) $comment;

            if ('' !== $comment) {
                $output .= $comment . "\n";
            }
        }

        foreach ((array) ($entry['flags'] ?? []) as $flag) {
            $flag = trim((string) $flag);

            if ('' !== $flag) {
                $output .= "#, {$flag}\n";
            }
        }

        foreach ((array) ($entry['references'] ?? []) as $reference) {
            $reference = trim((string) $reference);

            if ('' !== $reference) {
                $output .= "#: {$reference}\n";
            }
        }

        if ((bool) ($entry['obsolete'] ?? false)) {
            $output .= '#~ msgid "' . $this->escape($msgid) . "\"\n";
            $output .= '#~ msgstr "' . $this->escape($msgstr) . "\"\n\n";

            return $output;
        }

        $output .= 'msgid "' . $this->escape($msgid) . "\"\n";
        $output .= 'msgstr "' . $this->escape($msgstr) . "\"\n\n";

        return $output;
    }

    /**
     * Load and retain the existing PO entries.
     *
     * @return array<int,array<string,mixed>>
     */
    private function loadExistingEntries(): array
    {
        if (null === $this->poParser || null === $this->existingPoFile) {
            return [];
        }

        if (!$this->filesystem->fileExists($this->existingPoFile)) {
            return [];
        }

        $entries = $this->poParser->parse($this->existingPoFile);

        foreach ($entries as $entry) {
            $msgid = (string) ($entry['msgid'] ?? '');
            $msgstr = (string) ($entry['msgstr'] ?? '');

            if ('' !== $msgid && '' !== $msgstr) {
                $this->existingTranslations[$msgid] = $msgstr;
            }
        }

        return $entries;
    }

    /**
     * Resolve a translation with existing PO values taking precedence.
     */
    private function resolveTranslation(string $msgid): string
    {
        if (array_key_exists($msgid, $this->existingTranslations)) {
            return $this->existingTranslations[$msgid];
        }

        return $this->dictionary->translate(
            $msgid,
            $this->currentLocale
        );
    }

    private function buildHeader(string $locale): string
    {
        $lines = [
            'msgid ""',
            'msgstr ""',
            '"Project-Id-Version: Post Customizer for Jetpack Social 3.0.0 LTS\\n"',
            '"Report-Msgid-Bugs-To: \\n"',
            '"POT-Creation-Date: ' . $this->currentDate() . '\\n"',
            '"PO-Revision-Date: YEAR-MO-DA HO:MI+ZONE\\n"',
            '"Last-Translator: \\n"',
            '"Language-Team: \\n"',
            '"Language: ' . $locale . '\\n"',
            '"MIME-Version: 1.0\\n"',
            '"Content-Type: text/plain; charset=UTF-8\\n"',
            '"Content-Transfer-Encoding: 8bit\\n"',
            '"Plural-Forms: nplurals=2; plural=(n != 1);\\n"',
            '"X-Domain: social-post-customizer-for-jetpack-social\\n"',
            '"X-Generator: Post Customizer for Jetpack Social Language Builder\\n"',
            '',
        ];

        return implode("\n", $lines) . "\n";
    }

    private function currentDate(): string
    {
        return gmdate('Y-m-d H:iO');
    }

    private function escape(string $text): string
    {
        return str_replace(
            ["\\", "\"", "\n", "\r"],
            ["\\\\", "\\\"", "\\n", ""],
            $text
        );
    }

    /**
     * @return array<string,string>
     */
    public function getTranslations(): array
    {
        return $this->translations;
    }
}
