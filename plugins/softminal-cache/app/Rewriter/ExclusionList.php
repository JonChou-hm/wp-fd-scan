<?php

namespace SoftminalCache\App\Rewriter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The "leave these alone" lists that script and style modules share: one entry per line, matched
 * as a case-insensitive part of an address, a handle or inline code.
 */
final class ExclusionList
{
    /** Longest entry kept. */
    const MAX_LINE = 200;

    /** Most entries kept. */
    const MAX_LINES = 100;

    /**
     * Clean what was submitted (text with a line per entry, or a list).
     *
     * @param mixed $input
     * @return list<string>
     */
    public static function clean($input): array
    {
        $lines = is_string($input) ? (preg_split('/\R/', $input) ?: []) : $input;
        $kept  = [];
        foreach (is_array($lines) ? $lines : [] as $line) {
            $line = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) $line) ?? '');
            if ($line !== '' && strlen($line) <= self::MAX_LINE) {
                $kept[] = $line;
            }
        }

        return array_slice(array_values(array_unique($kept)), 0, self::MAX_LINES);
    }

    /**
     * Whether any entry is part of any of the texts.
     *
     * @param array<int|string, mixed> $entries
     */
    public static function matches(array $entries, string ...$haystacks): bool
    {
        foreach ($entries as $needle) {
            $needle = (string) $needle;
            if ($needle === '') {
                continue;
            }
            foreach ($haystacks as $hay) {
                if ($hay !== '' && stripos($hay, $needle) !== false) {
                    return true;
                }
            }
        }

        return false;
    }
}
