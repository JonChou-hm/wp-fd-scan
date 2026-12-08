<?php
namespace OwnerTrail\Scan;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Commit;

final class CommitterTimeline
{
    /**
     * @param array    $existing Previously stored committer map.
     * @param Commit[] $commits  Newly fetched commits, any order.
     *
     * @return array<string, array{first_rev:int, first_date:string, last_rev:int, last_date:string, commits:int}>
     */
    public static function merge(array $existing, array $commits): array
    {
        $map = array();
        foreach ($existing as $username => $entry) {
            if (is_string($username) && $username !== '' && self::isWellFormed($entry)) {
                $map[$username] = $entry;
            }
        }

        foreach ($commits as $commit) {
            if (!$commit instanceof Commit || $commit->author === '') {
                continue;
            }

            $username = $commit->author;

            if (!isset($map[$username])) {
                $map[$username] = array(
                    'first_rev' => $commit->revision,
                    'first_date' => $commit->date,
                    'last_rev' => $commit->revision,
                    'last_date' => $commit->date,
                    'commits' => 1,
                );
                continue;
            }

            $entry = $map[$username];
            $entry['commits'] = (int) $entry['commits'] + 1;

            if ($commit->revision < (int) $entry['first_rev']) {
                $entry['first_rev'] = $commit->revision;
                $entry['first_date'] = $commit->date;
            }

            if ($commit->revision > (int) $entry['last_rev']) {
                $entry['last_rev'] = $commit->revision;
                $entry['last_date'] = $commit->date;
            }

            $map[$username] = $entry;
        }

        ksort($map);

        return $map;
    }

    /**
     * True when $entry has the shape merge() always produces:
     * array{first_rev:int, first_date:string, last_rev:int, last_date:string, commits:int}.
     * Public so callers reading a persisted committer map (which round-trips
     * through JSON and so is never guaranteed to still have this shape) can
     * reuse the same check merge() uses, instead of duplicating it.
     */
    public static function isWellFormed($entry): bool
    {
        return is_array($entry)
            && isset($entry['first_rev'], $entry['first_date'], $entry['last_rev'], $entry['last_date'], $entry['commits']);
    }
}
