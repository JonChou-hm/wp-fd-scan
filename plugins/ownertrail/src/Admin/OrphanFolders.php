<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Scan\Reconciler;

/**
 * Folders in the plugins directory with no plugin in them, on the Overview
 * and the Code screen. Usually what a failed delete or a cleanup left
 * behind; sometimes where an attacker parked planted code. Free says what is
 * there and how to remove it by hand; an add-on can offer to do it.
 */
final class OrphanFolders
{
    /** Files shown per folder before "and N more". */
    const SHOWN = 8;

    /** @param array<string, array> $orphans Reconciler::ORPHANS_OPTION's shape */
    public static function html(array $orphans): string
    {
        $rows = array();
        foreach ($orphans as $folder => $row) {
            if (!is_array($row) || !isset($row['files'], $row['code'], $row['total'])) {
                continue;
            }
            $folder = (string) $folder;
            $chip = !empty($row['former'])
                ? __('Plugin deleted: leftover files only', 'ownertrail')
                : __('Not a plugin', 'ownertrail');
            $shown = array_slice((array) $row['files'], 0, self::SHOWN);
            $more = (int) $row['total'] - count($shown);
            $files = $shown === array()
                ? '<p class="description">' . esc_html__('Empty.', 'ownertrail') . '</p>'
                : '<ul class="ownertrail-code-files"><li><code>' . implode('</code></li><li><code>', array_map('esc_html', array_map('strval', $shown))) . '</code></li></ul>'
                    /* translators: %d: files not listed */
                    . ($more > 0 ? '<p class="description">' . esc_html(sprintf(_n('and %d more file', 'and %d more files', $more, 'ownertrail'), $more)) . '</p>' : '');
            /**
             * Extra actions beside one leftover folder, such as OwnerTrail
             * Pro's "Remove leftover folder". Passed through wp_kses_post(),
             * so links only.
             *
             * @since 1.3.0
             *
             * @param string $html
             * @param string $folder the folder's name inside the plugins directory
             * @param array  $row    name, former, files, code, total, found
             */
            $extra = (string) apply_filters('ownertrail_orphan_folder_actions', '', $folder, $row);
            $rows[] = sprintf(
                '<li><strong><code>%1$s</code></strong> <span class="ownertrail-chip ownertrail-chip-%2$s">%3$s</span>%4$s%5$s%6$s</li>',
                esc_html($folder),
                (int) $row['code'] > 0 ? 'risk' : 'watch',
                esc_html($chip),
                !empty($row['former']) && (string) $row['name'] !== $folder ? ' <span class="description">' . esc_html((string) $row['name']) . '</span>' : '',
                $files,
                $extra !== '' ? '<p>' . wp_kses_post($extra) . '</p>' : ''
            );
        }
        if ($rows === array()) {
            return '';
        }

        return '<div class="postbox ownertrail-section ownertrail-orphans"><h2 class="hndle is-non-sortable"><span>'
            . esc_html__('Folders with no plugin in them', 'ownertrail') . '</span></h2><div class="inside">'
            . '<p>' . esc_html__('WordPress does not load these, but a code file in the plugins directory can still be run from the web. Delete each folder over FTP or with your host\'s file manager once you have kept a copy of anything you need as evidence.', 'ownertrail') . '</p>'
            . '<ul class="ownertrail-orphan-list">' . implode('', $rows) . '</ul>'
            . ProMoments::note('cleanup', __('OwnerTrail Pro moves a leftover folder into quarantine in one click, and can put it back.', 'ownertrail'))
            . '</div></div>';
    }

    public static function stored(): array
    {
        $orphans = get_option(Reconciler::ORPHANS_OPTION, array());

        return is_array($orphans) ? $orphans : array();
    }
}
