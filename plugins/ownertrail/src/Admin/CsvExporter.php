<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Plugin;

final class CsvExporter
{
    const ACTION = 'ownertrail_export';

    /** @var Plugin */
    private $plugin;

    private function __construct(Plugin $plugin)
    {
        $this->plugin = $plugin;
    }

    public static function register(Plugin $plugin): void
    {
        add_action('admin_post_' . self::ACTION, array(new self($plugin), 'handle'));
    }

    public function handle(): void
    {
        if (!current_user_can(Actions::CAPABILITY_READ)) {
            wp_die(esc_html__('You do not have permission to do that.', 'ownertrail'), '', array('response' => 403));
        }

        check_admin_referer(self::ACTION);

        // Opened, and its failure handled with an ordinary wp_die(), BEFORE
        // any header is sent: doing this after "Content-Type: text/csv" is
        // already on the wire would put an HTML error page inside what the
        // browser has already been told is a CSV download.
        $out = fopen('php://output', 'w');

        if ($out === false) {
            wp_die(esc_html__('Unable to generate the export.', 'ownertrail'), '', array('response' => 500));
        }

        $filename = 'ownertrail-' . gmdate('Y-m-d') . '.csv';

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        fputcsv($out, array('slug', 'name', 'origin', 'trust_score', 'author', 'committers', 'last_commit_rev', 'last_commit_date', 'last_updated', 'muted'), ',', '"', '\\');

        foreach ($this->plugin->state()->all() as $record) {
            $snapshot = $record->snapshot;

            fputcsv($out, array_map(array(Formatter::class, 'csvCell'), array(
                $snapshot->slug,
                (string) $snapshot->name,
                $snapshot->origin,
                $record->trustScore === null ? '' : (string) $record->trustScore,
                (string) $snapshot->author,
                implode(' ', $snapshot->committerNames()),
                (string) $snapshot->lastCommitRev,
                Formatter::isoDate($snapshot->lastCommitDate),
                Formatter::isoDate($snapshot->lastUpdated),
                $record->muted ? 'yes' : 'no',
            )), ',', '"', '\\');
        }

        // WP_Filesystem has no streaming API. This writes the export straight
        // to the output stream so a large fleet never has to be held in memory or
        // staged on disk first, and the handle has to be closed the same way
        // it was opened.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- the output stream, not a file on disk.
        fclose($out);
        exit;
    }
}
