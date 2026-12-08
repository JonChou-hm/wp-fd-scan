<?php
declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Build\Services;

use JetpackSocialPostCustomizer\Build\Core\FileSystem;
use RuntimeException;

/**
 * PO Parser
 *
 * Reads gettext PO files without modifying them.
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */
final class PoParser
{
    private FileSystem $filesystem;

    public function __construct(FileSystem $filesystem)
    {
        $this->filesystem = $filesystem;
    }

    /**
     * Parse a PO file.
     *
     * The returned array contains one entry per PO record, excluding the
     * header record (the entry whose msgid is empty).
     *
     * @return array<int,array<string,mixed>>
     */
    public function parse(string $file): array
    {
        return $this->parseContent($this->filesystem->read($file));
    }

    /**
     * Parse PO content.
     *
     * @return array<int,array<string,mixed>>
     */
    public function parseContent(string $content): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $content);

        if (false === $lines) {
            throw new RuntimeException('Unable to split PO content into lines.');
        }

        $entries = [];
        $current = $this->newEntry();
        $field = null;
        $hasMessage = false;

        foreach ($lines as $lineNumber => $line) {
            $line = rtrim($line, "\r\n");

            if ('' === trim($line)) {
                $this->appendEntry($entries, $current, $hasMessage);
                $current = $this->newEntry();
                $field = null;
                $hasMessage = false;
                continue;
            }

            if (preg_match('/^#~\s?(.*)$/', $line, $matches)) {
                $current['obsolete'] = true;
                $current['comments'][] = '#~' . ('' !== $matches[1] ? ' ' . $matches[1] : '');
                continue;
            }

            if (preg_match('/^#,\s?(.*)$/', $line, $matches)) {
                foreach (array_filter(array_map('trim', explode(',', $matches[1])), static fn ($value) => '' !== $value) as $flag) {
                    $current['flags'][] = $flag;
                }
                continue;
            }

            if (preg_match('/^#:?[ \t]?(.*)$/', $line, $matches) && str_starts_with($line, '#:')) {
                $current['references'][] = $matches[1];
                continue;
            }

            if (str_starts_with($line, '#')) {
                $current['comments'][] = $line;
                continue;
            }

            if (preg_match('/^msgctxt\s+(".*")$/', $line, $matches)) {
                $current['msgctxt'] = $this->decodePoString($matches[1], $lineNumber + 1);
                $field = 'msgctxt';
                $hasMessage = true;
                continue;
            }

            if (preg_match('/^msgid_plural\s+(".*")$/', $line, $matches)) {
                $current['msgid_plural'] = $this->decodePoString($matches[1], $lineNumber + 1);
                $field = 'msgid_plural';
                $hasMessage = true;
                continue;
            }

            if (preg_match('/^msgid\s+(".*")$/', $line, $matches)) {
                $current['msgid'] = $this->decodePoString($matches[1], $lineNumber + 1);
                $field = 'msgid';
                $hasMessage = true;
                continue;
            }

            if (preg_match('/^msgstr\[(\d+)\]\s+(".*")$/', $line, $matches)) {
                $index = (int) $matches[1];
                $current['msgstr_plural'][$index] = $this->decodePoString($matches[2], $lineNumber + 1);
                $field = 'msgstr_plural:' . $index;
                $hasMessage = true;
                continue;
            }

            if (preg_match('/^msgstr\s+(".*")$/', $line, $matches)) {
                $current['msgstr'] = $this->decodePoString($matches[1], $lineNumber + 1);
                $field = 'msgstr';
                $hasMessage = true;
                continue;
            }

            if ('' === (string) $current['msgid'] && str_starts_with($line, '"')) {
                // Ignore legacy header continuation fragments.
                continue;
            }

            if (preg_match('/^".*"$/', $line)) {
                if ('' === (string) $current['msgid']) {
                    // Ignore header continuation lines. Older JSPC PO files
                    // may contain a legacy header split across physical lines.
                    continue;
                }

                if (null === $field) {
                    throw new RuntimeException(
                        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- local build diagnostic, not HTML.
                sprintf('PO continuation without a field on line %d.', $lineNumber + 1)
                    );
                }

                $value = $this->decodePoString($line, $lineNumber + 1);

                if ('msgstr' === $field) {
                    $current['msgstr'] .= $value;
                } elseif ('msgid' === $field) {
                    $current['msgid'] .= $value;
                } elseif ('msgctxt' === $field) {
                    $current['msgctxt'] .= $value;
                } elseif ('msgid_plural' === $field) {
                    $current['msgid_plural'] .= $value;
                } elseif (str_starts_with($field, 'msgstr_plural:')) {
                    $index = (int) substr($field, strlen('msgstr_plural:'));
                    $current['msgstr_plural'][$index] .= $value;
                }
                continue;
            }

            throw new RuntimeException(
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- local build diagnostic, not HTML.
                sprintf('Unsupported PO syntax on line %d.', $lineNumber + 1)
            );
        }

        $this->appendEntry($entries, $current, $hasMessage);

        return $entries;
    }

    /**
     * Get entries indexed by a stable gettext key.
     *
     * @param array<int,array<string,mixed>> $entries
     * @return array<string,array<string,mixed>>
     */
    public function indexByKey(array $entries): array
    {
        $indexed = [];

        foreach ($entries as $entry) {
            $key = (string) ($entry['msgid'] ?? '');
            $context = (string) ($entry['msgctxt'] ?? '');
            $plural = (string) ($entry['msgid_plural'] ?? '');

            if ('' !== $context) {
                $key = $context . "\x04" . $key;
            }

            if ('' !== $plural) {
                $key .= "\x00" . $plural;
            }

            if (isset($indexed[$key])) {
                throw new RuntimeException(
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- local build diagnostic, not HTML.
                sprintf('Duplicate PO entry detected for msgid: %s', $entry['msgid'] ?? '')
                );
            }

            $indexed[$key] = $entry;
        }

        return $indexed;
    }

    /**
     * @return array<string,mixed>
     */
    private function newEntry(): array
    {
        return [
            'msgid' => '',
            'msgstr' => '',
            'msgctxt' => '',
            'msgid_plural' => '',
            'msgstr_plural' => [],
            'references' => [],
            'comments' => [],
            'flags' => [],
            'obsolete' => false,
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $entries
     * @param array<string,mixed> $entry
     */
    private function appendEntry(array &$entries, array $entry, bool $hasMessage): void
    {
        if (!$hasMessage) {
            return;
        }

        // The empty msgid record is the PO header. It is intentionally kept
        // out of the translation-entry list because the current Build only
        // needs existing message translations.
        if ('' === (string) $entry['msgid']) {
            return;
        }

        $entries[] = $entry;
    }

    private function decodePoString(string $quoted, int $lineNumber): string
    {
        if (strlen($quoted) < 2 || '"' !== $quoted[0] || '"' !== substr($quoted, -1)) {
            throw new RuntimeException(
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- local build diagnostic, not HTML.
                sprintf('Invalid PO quoted string on line %d.', $lineNumber)
            );
        }

        $value = substr($quoted, 1, -1);

        return stripcslashes($value);
    }
}
