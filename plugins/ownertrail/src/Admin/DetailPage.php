<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Plugin;
use OwnerTrail\Scan\CommitterTimeline;

final class DetailPage
{
    const HISTORY_DAYS = 365;

    /** @var Plugin */
    private $plugin;

    public function __construct(Plugin $plugin)
    {
        $this->plugin = $plugin;
    }

    public function render(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- which plugin to show, read-only; RequestGuard::slug() rejects anything that is not a wordpress.org slug.
        $slug = RequestGuard::slug(isset($_GET['slug']) ? wp_unslash($_GET['slug']) : null);

        echo '<div class="wrap ownertrail-screen">';

        if ($slug === null) {
            echo '<h1 class="wp-heading-inline">' . esc_html__('Plugin detail', 'ownertrail') . '</h1>';
            echo '<hr class="wp-header-end">';
            echo '<p>' . esc_html__('No plugin selected.', 'ownertrail') . '</p></div>';

            return;
        }

        $record = $this->plugin->state()->find($slug);
        if ($record === null) {
            echo '<h1 class="wp-heading-inline">' . esc_html($slug) . '</h1>';
            echo '<hr class="wp-header-end">';
            echo '<p>' . esc_html__('This plugin has not been scanned yet.', 'ownertrail') . '</p></div>';

            return;
        }

        $snapshot = $record->snapshot;

        $name = $snapshot->name !== null && $snapshot->name !== '' ? $snapshot->name : $slug;

        // Every other screen opens with the same header and tabs; without it
        // you land here from a table row and lose the navigation entirely.
        Menu::renderHeader(
            Menu::SLUG,
            __('One plugin: who controls it, who commits to it, and what changed.', 'ownertrail'),
            sprintf(
                '<a class="button button-secondary" href="%s">%s</a>',
                esc_url(add_query_arg(array('page' => Menu::SLUG), admin_url('admin.php'))),
                esc_html__('All plugins', 'ownertrail')
            )
        );

        // Identity first: who this plugin is, what it scores, and the one
        // action available here. The ring repeats the score the band pill
        // names in words.
        printf(
            '<div class="ownertrail-hero"><span class="ownertrail-avatar ownertrail-avatar-%1$s ownertrail-avatar-lg" aria-hidden="true">%2$s</span>'
            . '<div class="ownertrail-hero-id"><h1 class="wp-heading-inline">%3$s</h1>'
            . '<p class="ownertrail-hero-meta">%4$s</p><span class="ownertrail-band %5$s">%6$s</span></div>'
            . '<div class="ownertrail-hero-score">%7$s</div></div>',
            esc_attr(\OwnerTrail\Score\TrustScore::band($record->trustScore)),
            esc_html(Formatter::initial($name)),
            esc_html($name),
            esc_html(trim(sprintf(
                /* translators: 1: plugin slug, 2: installed version. */
                __('%1$s · version %2$s', 'ownertrail'),
                $slug,
                (string) $snapshot->installedVersion !== '' ? (string) $snapshot->installedVersion : '—'
            ))),
            esc_attr(Formatter::bandClass($record->trustScore)),
            esc_html(Formatter::bandLabel($record->trustScore)),
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Formatter::scoreRing() returns pre-escaped SVG by contract; wp_kses_post() would strip the svg and path elements.
            Formatter::scoreRing($record->trustScore, 84)
        );

        echo '<hr class="wp-header-end">';

        Notices::render();
        $this->renderAutoUpdateWarning($slug);
        if (\OwnerTrail\Security\UpdateHold::forSlug($this->plugin, $slug) !== null) {
            printf(
                '<div class="notice notice-warning inline"><p><strong>%s</strong> %s</p></div>',
                esc_html__('Updates to this plugin are held.', 'ownertrail'),
                esc_html__('Its next update waits until you have looked at the change of hands below and acknowledged it. Updates copied in over FTP, git or Composer are not held.', 'ownertrail')
            );
        }
        if (ProMoments::holdWarranted($this->plugin->events()->forSlugSince($slug, time() - (90 * DAY_IN_SECONDS)))) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ProMoments::note() escapes everything it prints.
            echo ProMoments::note('hold', __('OwnerTrail Pro holds by version: approve one exact release, see what it changes before it installs, and hold on a falling trust score too.', 'ownertrail'));
        }

        echo '<div class="ownertrail-detail-grid">';
        $this->renderSnapshot($record, $snapshot, $slug);
        $this->renderEvents($slug);
        echo '</div>';

        $this->renderCommitters($snapshot);

        // Panels from an add-on (ownertrail_detail_panels, since 1.1.0), below
        // OwnerTrail's own. The add-on draws and escapes its own markup, as it
        // does for a screen registered through ownertrail_admin_submenus.
        do_action('ownertrail_detail_panels', $slug, $record);

        // What Pro would show here, muted, for as long as it is not installed.
        foreach (PaidFeatures::at(Menu::lockedFeatures(), PaidFeatures::PLACE_DETAIL) as $key => $feature) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- PaidFeatures::panel() escapes every value it interpolates; pre-escaped by contract.
            echo PaidFeatures::panel($key, $feature);
        }

        echo '</div>';
    }

    /** A plugin that just changed hands, or was closed, and that WordPress will update by itself. */
    private function renderAutoUpdateWarning(string $slug): void
    {
        $url = \OwnerTrail\Security\AutoUpdates::disableUrl($slug);
        if ($url === '' || !current_user_can('update_plugins')) {
            return;
        }
        if (!\OwnerTrail\Security\AutoUpdates::warranted($this->plugin->events()->forSlugSince($slug, time() - (90 * DAY_IN_SECONDS)))) {
            return;
        }
        echo '<div class="notice notice-warning inline ownertrail-auto-update"><p><strong>' . esc_html__('WordPress will update this plugin by itself.', 'ownertrail') . '</strong> '
            . esc_html__('Its owner or committers changed recently, or wordpress.org closed it, so the next update could come from someone new. Turn auto-updates off and update by hand once you trust the release.', 'ownertrail') . '</p>';
        printf('<p><a class="button button-primary" href="%s">%s</a></p></div>', esc_url($url), esc_html__('Turn off auto-updates for this plugin', 'ownertrail'));
    }

    private function renderSnapshot(\OwnerTrail\Storage\StateRecord $record, \OwnerTrail\Model\Snapshot $snapshot, string $slug): void
    {
        echo '<div class="postbox ownertrail-section">';
        echo '<h2 class="hndle is-non-sortable"><span>' . esc_html__('About this plugin', 'ownertrail') . '</span></h2>';
        echo '<div class="inside">';

        printf(
            '<p class="ownertrail-section-note">%s</p>',
            esc_html(
                $record->trustScore === null
                    ? __('This plugin is not distributed through wordpress.org, so its ownership cannot be monitored.', 'ownertrail')
                    : __('The score falls when ownership or committers change, and recovers as those events age.', 'ownertrail')
            )
        );

        $lastScan = $record->lastScanned === null
            ? '—'
            : Formatter::relativeAge($record->lastScanned, time());

        $facts = array(
            array(__('Author', 'ownertrail'), (string) $snapshot->author),
            array(__('Origin', 'ownertrail'), $snapshot->origin),
            array(__('Installed version', 'ownertrail'), (string) $snapshot->installedVersion),
            array(__('Directory version', 'ownertrail'), (string) $snapshot->directoryVersion),
            array(__('Active installs', 'ownertrail'), $snapshot->activeInstalls === null ? '—' : number_format_i18n($snapshot->activeInstalls)),
            array(__('Tested up to', 'ownertrail'), (string) $snapshot->testedUpTo),
            array(__('Last commit', 'ownertrail'), $snapshot->lastCommitRev === null ? '—' : 'r' . (string) $snapshot->lastCommitRev),
            array(__('Last scanned', 'ownertrail'), $lastScan),
        );

        echo '<dl class="ownertrail-facts ownertrail-facts-stacked">';
        foreach ($facts as $fact) {
            printf(
                '<div><dt>%s</dt><dd>%s</dd></div>',
                esc_html($fact[0]),
                esc_html($fact[1] === '' ? '—' : $fact[1])
            );
        }
        echo '</dl>';

        if (!current_user_can(Actions::CAPABILITY_WRITE)) {
            echo '</div></div>';

            return;
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field(Actions::ACTION_MUTE);
        echo '<input type="hidden" name="action" value="' . esc_attr(Actions::ACTION_MUTE) . '">';
        echo '<input type="hidden" name="slug" value="' . esc_attr($slug) . '">';
        echo '<input type="hidden" name="muted" value="' . esc_attr($record->muted ? '0' : '1') . '">';
        submit_button(
            $record->muted ? __('Unmute this plugin', 'ownertrail') : __('Mute this plugin', 'ownertrail'),
            'secondary',
            'submit',
            false
        );
        echo '</form>';

        echo '</div></div>';
    }

    private function renderCommitters(\OwnerTrail\Model\Snapshot $snapshot): void
    {
        echo '<div class="postbox ownertrail-section ownertrail-section-wide">';
        echo '<h2 class="hndle is-non-sortable"><span>' . esc_html__('Committer history', 'ownertrail') . '</span></h2>';
        echo '<div class="inside">';

        if (!$snapshot->svnAvailable) {
            echo '<p>' . esc_html__('Commit history could not be read from wordpress.org. Ownership and maintenance checks still apply.', 'ownertrail') . '</p>';
            echo '</div></div>';

            return;
        }

        if ($snapshot->committers === array()) {
            echo '<p>' . esc_html__("No commits recorded yet. This plugin's committer history appears here after its next scheduled scan.", 'ownertrail') . '</p>';
            echo '</div></div>';

            return;
        }

        echo '<table class="widefat striped">';
        echo '<caption class="screen-reader-text">' . esc_html__('Committer history', 'ownertrail') . '</caption>';
        echo '<thead><tr>';
        echo '<th scope="col">' . esc_html__('Committer', 'ownertrail') . '</th>';
        echo '<th scope="col">' . esc_html__('First seen', 'ownertrail') . '</th>';
        echo '<th scope="col">' . esc_html__('Last seen', 'ownertrail') . '</th>';
        echo '<th scope="col">' . esc_html__('Commits', 'ownertrail') . '</th>';
        echo '</tr></thead><tbody>';

        foreach ($snapshot->committers as $username => $entry) {
            // committers round-trips through JSON in storage, so its shape
            // is never guaranteed; skip anything that doesn't match what
            // CommitterTimeline::merge() actually produces rather than
            // reading missing array keys.
            if (!CommitterTimeline::isWellFormed($entry)) {
                continue;
            }

            printf(
                '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
                esc_html((string) $username),
                esc_html(sprintf('r%s · %s', (string) $entry['first_rev'], (string) $entry['first_date'])),
                esc_html(sprintf('r%s · %s', (string) $entry['last_rev'], (string) $entry['last_date'])),
                esc_html((string) $entry['commits'])
            );
        }

        echo '</tbody></table>';
        echo '</div></div>';
    }

    private function renderEvents(string $slug): void
    {
        $events = $this->plugin->events()->forSlugSince($slug, time() - (self::HISTORY_DAYS * DAY_IN_SECONDS));

        echo '<div class="postbox ownertrail-section">';
        echo '<h2 class="hndle is-non-sortable"><span>' . esc_html__('Events', 'ownertrail') . '</span></h2>';
        echo '<div class="inside">';

        if ($events === array()) {
            printf(
                '<div class="ownertrail-empty"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>'
                . '<strong>%s</strong><p>%s</p></div>',
                esc_html__('Nothing to review', 'ownertrail'),
                esc_html__('An event lands here when a scan finds an ownership change, a new committer, or a plugin that has gone quiet.', 'ownertrail')
            );
            echo '</div></div>';

            return;
        }

        echo '<table class="widefat striped">';
        echo '<caption class="screen-reader-text">' . esc_html__('Events for this plugin', 'ownertrail') . '</caption>';
        echo '<thead><tr>';
        echo '<th scope="col">' . esc_html__('Severity', 'ownertrail') . '</th>';
        echo '<th scope="col">' . esc_html__('Finding', 'ownertrail') . '</th>';
        echo '<th scope="col">' . esc_html__('Description', 'ownertrail') . '</th>';
        echo '<th scope="col">' . esc_html__('When', 'ownertrail') . '</th>';
        echo '</tr></thead><tbody>';
        foreach ($events as $event) {
            printf(
                '<tr><td><span class="ownertrail-sev ownertrail-sev-%s">%s</span></td><td>%s</td><td>%s</td><td>%s</td></tr>',
                esc_attr($event->severity),
                esc_html(Formatter::severityLabel($event->severity)),
                esc_html(Formatter::findingLabel($event)),
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Formatter::describe() escapes every branch; it returns pre-escaped HTML by contract.
                Formatter::describe($event),
                esc_html(Formatter::relativeAge($event->detectedAt, time()))
            );
        }
        echo '</tbody></table>';
        echo '</div></div>';
    }
}
