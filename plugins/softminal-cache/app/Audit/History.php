<?php

namespace SoftminalCache\App\Audit;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Every audit that was run, kept (newest last) so the dashboard can show what each change did.
 *
 * @phpstan-type Run array{at: int, score: int, label: string, server: int, load: int, weight: int, requests: int, lcp: int, signals: array<string, mixed>}
 */
final class History
{
    const OPTION = 'softminal_cache_audits';
    const KEEP   = 30;

    /** @param Run $run */
    public static function add(array $run): void
    {
        $all   = self::all();
        $all[] = $run;
        update_option(self::OPTION, array_slice($all, -self::KEEP), false);
    }

    /** @return list<Run> */
    public static function all(): array
    {
        $stored = get_option(self::OPTION, []);
        $runs   = [];
        foreach (is_array($stored) ? $stored : [] as $run) {
            if (is_array($run) && isset($run['at'], $run['score'])) {
                $runs[] = [
                    'at'       => (int) $run['at'],
                    'score'    => max(0, min(100, (int) $run['score'])),
                    'label'    => isset($run['label']) && is_string($run['label']) ? substr($run['label'], 0, 60) : '',
                    'server'   => max(0, (int) ($run['server'] ?? 0)),
                    'load'     => max(0, (int) ($run['load'] ?? 0)),
                    'weight'   => max(0, (int) ($run['weight'] ?? 0)),
                    'requests' => max(0, (int) ($run['requests'] ?? 0)),
                    'lcp'      => max(0, (int) ($run['lcp'] ?? 0)),
                    'signals'  => isset($run['signals']) && is_array($run['signals']) ? $run['signals'] : [],
                ];
            }
        }

        return $runs;
    }

    /** @return Run|null */
    public static function latest(): ?array
    {
        $all = self::all();

        return $all === [] ? null : $all[count($all) - 1];
    }
}
