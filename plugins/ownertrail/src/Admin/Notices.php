<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

final class Notices
{
    /** Allow-list: an unrecognised key renders nothing at all. */
    private static function messages(): array
    {
        return array(
            'acknowledged' => __('Acknowledged.', 'ownertrail'),
            'confirmed' => __('Marked as your own change. OwnerTrail speaks up again only if those files change once more.', 'ownertrail'),
            'muted' => __('Plugin muted. It will no longer raise notifications.', 'ownertrail'),
            'unmuted' => __('Plugin unmuted.', 'ownertrail'),
            // Default only: handleScanNow() always supplies queued/scanned
            // counts and render() below replaces this with the specific
            // message. This generic text is a safety net for a 'scanned'
            // notice reached without those counts (e.g. a hand-edited URL).
            'scanned' => __('Scan run.', 'ownertrail'),
            'saved' => __('Settings saved.', 'ownertrail'),
            'reset' => __('All OwnerTrail data was deleted and a fresh scan was queued.', 'ownertrail'),
            'reset-unconfirmed' => __('Reset cancelled: the confirmation word did not match.', 'ownertrail'),
            'code-checked' => __('Code check started. Parts not finished yet continue in the background; reload in a minute or two.', 'ownertrail'),
            'code-done' => __('Code check finished: every part of the site has been checked.', 'ownertrail'),
            'zip-verified' => __('Verified against the vendor\'s zip. Every file is now compared with it; anything not in it is reported.', 'ownertrail'),
            'zip-invalid' => __('That zip could not be read (or is too large, or holds an unsafe path). Nothing was changed.', 'ownertrail'),
            'zip-mismatch' => __('That zip does not match this plugin or theme at this version. Nothing was changed.', 'ownertrail'),
            'search-view-tested' => __('Tested: the result is under "What search engines see".', 'ownertrail'),
            'search-view-unavailable' => __('This server could not reach its own pages, so the test could not run. Some hosts block a site from calling itself.', 'ownertrail'),
            'locked' => __('Code lock is on: code can now only be changed over FTP.', 'ownertrail'),
            'unlocked' => __('Code lock is lifted for one hour, then it relocks by itself.', 'ownertrail'),
            'expected' => __('Marked as expected. OwnerTrail will speak up again only if these files change.', 'ownertrail'),
            'invalid' => __('That request could not be processed.', 'ownertrail'),
        );
    }

    /** What a press of Scan now did, and what happens next. */
    private static function scanMessage(int $queued, int $scanned): string
    {
        if ($scanned === 0 && $queued > 0) {
            return __('A scan is already running in the background, so this press checked nothing new. Reload in a minute to see its results.', 'ownertrail');
        }
        if ($scanned >= $queued) {
            /* translators: %d: number of plugins checked */
            return sprintf(_n('All %d plugin checked.', 'All %d plugins checked.', $scanned, 'ownertrail'), $scanned);
        }

        return sprintf(
            /* translators: 1: plugins checked now, 2: plugins in the scan, 3: plugins still to check */
            __('Checked %1$d of %2$d plugins. The other %3$d are being checked in the background; reload in a minute or two to see them.', 'ownertrail'),
            $scanned,
            $queued,
            $queued - $scanned
        );
    }

    public static function render(): void
    {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ReviewPrompt::html() escapes everything it prints.
        echo ReviewPrompt::html(time());

        // phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the result notice after one of our own redirects: the key must be one of messages(), the counts plain digits (RequestGuard), and the notice is only displayed, escaped.
        if (!isset($_GET['ownertrail_notice'])) {
            return;
        }

        $messages = self::messages();
        $key = RequestGuard::enumValue(wp_unslash($_GET['ownertrail_notice']), array_keys($messages), '');

        if ($key === '') {
            return;
        }

        $error = in_array($key, array('invalid', 'reset-unconfirmed', 'zip-invalid', 'zip-mismatch', 'search-view-unavailable'), true);
        $message = $messages[$key];

        if ($key === 'scanned') {
            $queued = RequestGuard::count(isset($_GET['queued']) ? wp_unslash($_GET['queued']) : null);
            $scanned = RequestGuard::count(isset($_GET['scanned']) ? wp_unslash($_GET['scanned']) : null);
            // phpcs:enable

            if ($queued !== null && $scanned !== null) {
                $message = self::scanMessage($queued, $scanned);
            }
        }

        printf(
            '<div class="notice %s is-dismissible"><p>%s</p></div>',
            $error ? 'notice-error' : 'notice-success',
            esc_html($message)
        );
    }
}
