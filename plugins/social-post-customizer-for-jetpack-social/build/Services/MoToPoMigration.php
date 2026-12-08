<?php
declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Build\Services;

use JetpackSocialPostCustomizer\Build\Core\FileSystem;
use RuntimeException;

/**
 * One-time MO to PO migration helper.
 *
 * Build/Dev only. This class is intentionally not wired into the normal
 * LanguageTask or runtime migration flow.
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */
final class MoToPoMigration
{
    private FileSystem $filesystem;
    private PoParser $poParser;

    public function __construct(FileSystem $filesystem, PoParser $poParser)
    {
        $this->filesystem = $filesystem;
        $this->poParser = $poParser;
    }

    /**
     * Dry-run a one-time rescue from an existing MO into an existing PO.
     *
     * Only msgids absent from the PO are returned. Existing PO entries are
     * never overwritten, even when their msgstr is empty.
     *
     * @return array<int,array{msgid:string,msgstr:string}>
     */
    public function dryRun(string $moFile, string $poFile): array
    {
        if (!$this->filesystem->fileExists($moFile)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is for local build diagnostics, not HTML.
            throw new RuntimeException(sprintf('MO file not found: %s', $moFile));
        }

        if (!$this->filesystem->fileExists($poFile)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is for local build diagnostics, not HTML.
            throw new RuntimeException(sprintf('PO file not found: %s', $poFile));
        }

        $poEntries = $this->poParser->parse($poFile);
        $poMsgids = [];

        foreach ($poEntries as $entry) {
            $msgid = (string) ($entry['msgid'] ?? '');
            if ('' !== $msgid) {
                $poMsgids[$msgid] = true;
            }
        }

        $moEntries = $this->readMo($moFile);
        $rescued = [];

        foreach ($moEntries as $msgid => $msgstr) {
            if ('' === $msgid || isset($poMsgids[$msgid]) || '' === $msgstr) {
                continue;
            }

            $rescued[] = [
                'msgid' => $msgid,
                'msgstr' => $msgstr,
            ];
        }

        return $rescued;
    }

    /**
     * Build a migration preview without writing the PO file.
     *
     * The returned content is the original PO content plus only the rescued
     * entries. Existing PO bytes are preserved as-is.
     */
    public function dryRunMerge(string $moFile, string $poFile): string
    {
        $rescued = $this->dryRun($moFile, $poFile);
        $content = $this->filesystem->read($poFile);

        if ([] === $rescued) {
            return $content;
        }

        return $this->appendEntries($content, $rescued);
    }

    /**
     * Apply the one-time migration to a PO file.
     *
     * This method is intentionally explicit and is not called by the normal
     * Build or LanguageTask flow. It is idempotent: after the rescued entries
     * have been written, a second call performs no write.
     *
     * @return int Number of entries written.
     */
    public function apply(string $moFile, string $poFile): int
    {
        $rescued = $this->dryRun($moFile, $poFile);

        if ([] === $rescued) {
            return 0;
        }

        $content = $this->filesystem->read($poFile);
        $merged = $this->appendEntries($content, $rescued);

        // Validate the complete result before touching the original PO.
        $this->poParser->parseContent($merged);

        $this->filesystem->write($poFile, $merged);

        return count($rescued);
    }

    /**
     * @param array<int,array{msgid:string,msgstr:string}> $entries
     */
    private function appendEntries(string $content, array $entries): string
    {
        $suffix = '';
        if ('' !== $content && !str_ends_with($content, "\n")) {
            $suffix .= "\n";
        }

        if (!str_ends_with($content, "\n\n")) {
            $suffix .= "\n";
        }

        foreach ($entries as $entry) {
            $suffix .= 'msgid "' . $this->escape((string) $entry['msgid']) . "\"\n";
            $suffix .= 'msgstr "' . $this->escape((string) $entry['msgstr']) . "\"\n\n";
        }

        return $content . $suffix;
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
    private function readMo(string $file): array
    {
        $data = $this->filesystem->read($file);

        if (strlen($data) < 28) {
            throw new RuntimeException('Invalid MO file: header is too short.');
        }

        $magic = unpack('Vmagic', substr($data, 0, 4));
        $magic = (int) ($magic['magic'] ?? 0);

        if (0x950412de === $magic) {
            $format = 'V';
        } elseif (0xde120495 === $magic) {
            $format = 'N';
        } else {
            throw new RuntimeException('Invalid MO file: unsupported magic number.');
        }

        $header = unpack($format . '7I', substr($data, 0, 28));

        if (false === $header || 7 !== count($header)) {
            throw new RuntimeException('Invalid MO file header.');
        }

        $count = (int) $header['I3'];
        $originalTableOffset = (int) $header['I4'];
        $translationTableOffset = (int) $header['I5'];

        $this->validateMoTable($data, $originalTableOffset, $count);
        $this->validateMoTable($data, $translationTableOffset, $count);

        $result = [];

        for ($index = 0; $index < $count; $index++) {
            $original = $this->readMoString($data, $format, $originalTableOffset, $index);
            $translation = $this->readMoString($data, $format, $translationTableOffset, $index);

            $result[$original] = $translation;
        }

        return $result;
    }

    private function validateMoTable(string $data, int $tableOffset, int $count): void
    {
        $dataLength = strlen($data);

        if ($tableOffset < 28 || $tableOffset > $dataLength) {
            throw new RuntimeException('Invalid MO string table offset.');
        }

        if ($count > intdiv($dataLength - $tableOffset, 8)) {
            throw new RuntimeException('Invalid MO string table bounds.');
        }
    }

    private function readMoString(
        string $data,
        string $format,
        int $tableOffset,
        int $index
    ): string {
        $entryOffset = $tableOffset + ($index * 8);
        $pair = unpack($format . '2I', substr($data, $entryOffset, 8));

        if (false === $pair || 2 !== count($pair)) {
            throw new RuntimeException('Invalid MO string table entry.');
        }

        $length = (int) $pair['I1'];
        $offset = (int) $pair['I2'];

        if ($offset < 0 || $length < 0 || ($offset + $length) > strlen($data)) {
            throw new RuntimeException('Invalid MO string bounds.');
        }

        return substr($data, $offset, $length);
    }
}
