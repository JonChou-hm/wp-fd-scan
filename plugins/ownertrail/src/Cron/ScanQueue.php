<?php
namespace OwnerTrail\Cron;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Api\SvnLogClient;

final class ScanQueue
{
    /**
     * @param string[] $slugs
     *
     * @return string[]
     */
    public static function enqueue(array $queue, array $slugs, bool $front = false): array
    {
        $queue = self::clean($queue);
        $incoming = self::clean($slugs);

        if ($incoming === array()) {
            return $queue;
        }

        if (!$front) {
            foreach ($incoming as $slug) {
                if (!in_array($slug, $queue, true)) {
                    $queue[] = $slug;
                }
            }

            return $queue;
        }

        $queue = array_values(array_filter($queue, static function ($slug) use ($incoming) {
            return !in_array($slug, $incoming, true);
        }));

        return array_merge($incoming, $queue);
    }

    /** @return array{taken: string[], remaining: string[]} */
    public static function take(array $queue, int $count): array
    {
        $queue = self::clean($queue);

        if ($count <= 0) {
            return array('taken' => array(), 'remaining' => $queue);
        }

        return array(
            'taken' => array_slice($queue, 0, $count),
            'remaining' => array_slice($queue, $count),
        );
    }

    /** @return string[] */
    private static function clean(array $values): array
    {
        $clean = array();

        foreach ($values as $value) {
            if (is_string($value) && \OwnerTrail\Scan\InventoryCollector::isLocalSlug($value) && !in_array($value, $clean, true)) {
                $clean[] = $value;
            }
        }

        return $clean;
    }
}
