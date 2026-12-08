<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Plugin;
use OwnerTrail\Score\TrustScore;
use OwnerTrail\Storage\StateRecord;

final class OverviewPage
{
    /** @var Plugin */
    private $plugin;

    public function __construct(Plugin $plugin)
    {
        $this->plugin = $plugin;
    }

    public function render(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only view filters from the URL; RequestGuard matches each against a fixed allow-list before use, and nothing is changed.
        $showMuted = isset($_GET['muted']) && RequestGuard::flag(wp_unslash($_GET['muted']));

        // A plugin deleted over FTP since the last visit leaves the list now.
        $this->plugin->reconciler()->reconcileOnce();
        $records = $this->plugin->state()->all();
        if (!$showMuted) {
            $records = array_values(array_filter($records, static function ($record) {
                return !$record->muted;
            }));
        }

        // The band scorecards double as filters. The value is allow-listed
        // against the four bands plus 'all', so nothing user-supplied ever
        // reaches the comparison.
        $band = RequestGuard::enumValue(
            isset($_GET['band']) ? wp_unslash($_GET['band']) : null,
            array('all', 'risk', 'watch', 'ok', 'unknown'),
            'all'
        );

        $visible = $records;
        if ($band !== 'all') {
            $visible = array_values(array_filter($records, static function ($record) use ($band) {
                return TrustScore::band($record->trustScore) === $band;
            }));
        }

        // Origin and score filters, both allow-listed like the band above.
        $origin = RequestGuard::enumValue(
            isset($_GET['origin']) ? wp_unslash($_GET['origin']) : null,
            array('all', 'directory', 'premium', 'unknown'),
            'all'
        );

        $scoreRange = RequestGuard::enumValue(
            isset($_GET['score']) ? wp_unslash($_GET['score']) : null,
            array('all', 'high', 'mid', 'low', 'none'),
            'all'
        );
        // phpcs:enable

        if ($origin !== 'all') {
            $visible = array_values(array_filter($visible, static function ($record) use ($origin) {
                return $record->snapshot->origin === $origin;
            }));
        }

        if ($scoreRange !== 'all') {
            $visible = array_values(array_filter($visible, static function ($record) use ($scoreRange) {
                $score = $record->trustScore;
                if ($scoreRange === 'none') {
                    return $score === null;
                }
                if ($score === null) {
                    return false;
                }
                if ($scoreRange === 'high') {
                    return $score >= 80;
                }

                return $scoreRange === 'mid' ? ($score >= 50 && $score < 80) : $score < 50;
            }));
        }

        // Free-text search over the name and slug already in memory. It never
        // reaches SQL — the rows are all loaded — so sanitising for display is
        // the whole obligation here.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- a read-only search box.
        $search = isset($_GET['s']) && is_string($_GET['s'])
            ? trim(sanitize_text_field(wp_unslash($_GET['s'])))
            : '';
        // phpcs:enable

        if ($search !== '') {
            $needle = function_exists('mb_strtolower') ? mb_strtolower($search) : strtolower($search);
            $visible = array_values(array_filter($visible, static function ($record) use ($needle) {
                $haystack = (string) $record->snapshot->name . ' ' . $record->snapshot->slug;
                $haystack = function_exists('mb_strtolower') ? mb_strtolower($haystack) : strtolower($haystack);

                return strpos($haystack, $needle) !== false;
            }));
        }

        // One query for every recent finding, then the newest per slug — the
        // alternative is a query per row.
        $findings = array();
        foreach ($this->plugin->events()->since(0, 500) as $event) {
            if (!isset($findings[$event->slug])) {
                $findings[$event->slug] = $event;
            }
        }

        $table = new PluginListTable($visible, time(), $findings);
        $table->prepare_items();

        // Scan now needs a nonce field and a POST body, so it cannot be the
        // bare <a class="page-title-action"> core normally uses; this small
        // form carries the primary button into the header instead.
        ob_start();
        // ScanProgress::formAttributes() escapes every value it prints.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- formAttributes() returns esc_url()/esc_attr() output only.
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="ownertrail-title-action" data-ownertrail-busy="' . esc_attr__('Checking plugins…', 'ownertrail') . '"' . ScanProgress::formAttributes() . '>';
        wp_nonce_field(Actions::ACTION_SCAN_NOW);
        echo '<input type="hidden" name="action" value="' . esc_attr(Actions::ACTION_SCAN_NOW) . '">';
        submit_button(__('Scan now', 'ownertrail'), 'primary', 'submit', false);
        echo '</form>';
        $actionHtml = (string) ob_get_clean();
        if (!current_user_can(Actions::CAPABILITY_WRITE)) {
            $actionHtml = '';
        }

        echo '<div class="wrap ownertrail-screen">';
        Menu::renderHeader(
            Menu::SLUG,
            __('Every plugin you have installed, and who controls it.', 'ownertrail'),
            $actionHtml,
            $this->headlineChip($records)
        );

        echo '<hr class="wp-header-end">';

        Notices::render();
        $glance = current_user_can(Actions::CAPABILITY_WRITE) && !get_user_meta(get_current_user_id(), FirstRunPanel::DONE_META, true);
        // The glance panel says the same thing with both numbers in one
        // place; two boxes with two different counts read as a contradiction.
        if (!$glance) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- AdminNotice::markup() escapes every value.
            echo \OwnerTrail\Notify\AdminNotice::markup($this->plugin, true);
        }

        if ($glance) {
            $post = admin_url('admin-post.php');
            $panel = FirstRunPanel::html(
                array_merge(
                    \OwnerTrail\Report\SiteSummary::fromPlugin($this->plugin, time()),
                    array('importantFindings' => $this->plugin->events()->openCount(\OwnerTrail\Model\Event::SEVERITY_HIGH))
                ),
                (bool) $this->plugin->settings()->get('email_enabled', false),
                wp_nonce_url(add_query_arg('action', Actions::ACTION_DISMISS_FIRST_RUN, $post), Actions::ACTION_DISMISS_FIRST_RUN),
                wp_nonce_url(add_query_arg('action', Actions::ACTION_ENABLE_ALERTS, $post), Actions::ACTION_ENABLE_ALERTS),
                $this->plugin->settings()->get('code_lock', \OwnerTrail\Security\CodeLock::EDITORS) === \OwnerTrail\Security\CodeLock::FULL
                    ? ''
                    : wp_nonce_url(add_query_arg('action', Actions::ACTION_LOCK_FULL, $post), Actions::ACTION_LOCK_FULL)
            );
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- FirstRunPanel::html() escapes everything it prints.
            echo $panel;
        }

        $toggleUrl = self::here(array('muted' => $showMuted ? '0' : '1'));

        $this->renderStatus($records, $band, $toggleUrl, $showMuted);
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- OrphanFolders::html() escapes everything it prints.
        echo OrphanFolders::html(OrphanFolders::stored());
        $this->renderFilters($search, $band, $origin, $scoreRange, $showMuted, count($visible));

        // A wide data table stays a table on a phone and scrolls sideways,
        // rather than stacking into core's label-over-value layout.
        echo '<div class="ownertrail-table-scroll">';
        $table->display();
        echo '</div>';
        echo '</div>';
    }

    /**
     * The strip under the heading: what this screen found, before the table
     * asks anyone to read rows. Counts are derived from the same
     * TrustScore::band() classification the table's own pills use, so the
     * summary and the rows can never disagree.
     *
     * @param StateRecord[] $records
     */
    /**
     * The status block under the heading: the conclusion first, then the
     * four bands as cards that double as filters.
     *
     * Counts come from the same TrustScore::band() classification the table's
     * own pills use, so the summary and the rows can never disagree. The
     * conclusion sentence names the worst band present, because that is the
     * only number that changes what someone does next.
     *
     * @param StateRecord[] $records every watched record, before band filtering
     */
    private function renderStatus(array $records, string $activeBand, string $toggleUrl, bool $showMuted): void
    {
        $counts = array('risk' => 0, 'watch' => 0, 'ok' => 0, 'unknown' => 0);
        foreach ($records as $record) {
            $band = TrustScore::band($record->trustScore);
            $counts[$band] = isset($counts[$band]) ? $counts[$band] + 1 : 1;
        }

        if ($counts['risk'] > 0) {
            $state = 'risk';
            $headline = sprintf(
                /* translators: %d: number of plugins in the risk band. */
                _n('%d plugin needs attention', '%d plugins need attention', $counts['risk'], 'ownertrail'),
                $counts['risk']
            );
        } elseif ($counts['watch'] > 0) {
            $state = 'watch';
            $headline = sprintf(
                /* translators: %d: number of plugins in the watch band. */
                _n('%d plugin is worth watching', '%d plugins are worth watching', $counts['watch'], 'ownertrail'),
                $counts['watch']
            );
        } else {
            $state = 'ok';
            $headline = $this->plugin->events()->openCount(\OwnerTrail\Model\Event::SEVERITY_LOW) > 0
                ? __('Plugin ownership looks fine', 'ownertrail')
                : __('Nothing needs your attention', 'ownertrail');
        }

        // The console: the one dark panel in the plugin, carrying the verdict
        // and the shape of the fleet together. Everything else on every screen
        // stays light and quiet, so this is the thing the eye lands on.
        printf(
            '<div class="ownertrail-console ownertrail-console-%s">'
            . '<div class="ownertrail-console-say"><p class="ownertrail-console-headline">%s</p><p class="ownertrail-console-sub">%s</p></div>'
            . '<div class="ownertrail-console-chart">%s<div class="ownertrail-console-legend">%s</div></div>'
            . '</div>',
            esc_attr($state),
            esc_html($headline),
            esc_html(sprintf(
                /* translators: %d: total number of plugins being watched. */
                _n('%d plugin watched', '%d plugins watched', count($records), 'ownertrail'),
                count($records)
            )),
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Formatter::fleetDonut() returns pre-escaped SVG by contract; wp_kses_post() would strip the svg and path elements.
            Formatter::fleetDonut($counts, 120),
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- legendHtml() builds its rows with esc_html() and esc_attr(); it returns pre-escaped HTML by contract.
            $this->legendHtml($counts)
        );

        $cards = array(
            array(
                'risk',
                $counts['risk'],
                _n('plugin at ownership risk', 'plugins at ownership risk', $counts['risk'], 'ownertrail'),
                __('Ownership or committers changed recently', 'ownertrail'),
            ),
            array(
                'watch',
                $counts['watch'],
                __('worth watching', 'ownertrail'),
                __('Something changed, but nothing alarming yet', 'ownertrail'),
            ),
            array(
                'ok',
                $counts['ok'],
                __('look fine', 'ownertrail'),
                __('Stable ownership, active maintenance', 'ownertrail'),
            ),
            array(
                'unknown',
                $counts['unknown'],
                __('not monitorable', 'ownertrail'),
                __('Not distributed through wordpress.org', 'ownertrail'),
            ),
        );

        echo '<div class="ownertrail-cards">';
        foreach ($cards as $card) {
            $isActive = $activeBand === $card[0];
            $url = self::here(array('band' => $isActive ? 'all' : $card[0]));
            $icons = array(
                'risk' => 'dashicons-warning',
                'watch' => 'dashicons-visibility',
                'ok' => 'dashicons-yes-alt',
                // An eye struck through: its history cannot be watched. A minus
                // beside the count read as a negative number ("−6").
                'unknown' => 'dashicons-hidden',
            );

            printf(
                '<a class="ownertrail-card ownertrail-card-%s%s" href="%s" aria-pressed="%s">'
                . '<span class="ownertrail-card-head"><span class="dashicons %s" aria-hidden="true"></span><b>%d</b></span>'
                . '<span class="ownertrail-card-label">%s</span><span class="ownertrail-card-note">%s</span></a>',
                esc_attr($card[0]),
                $isActive ? ' is-active' : '',
                esc_url($url),
                $isActive ? 'true' : 'false',
                esc_attr(isset($icons[$card[0]]) ? $icons[$card[0]] : 'dashicons-hidden'),
                (int) $card[1],
                esc_html($card[2]),
                esc_html($card[3])
            );
        }
        echo '</div>';

        printf(
            '<p class="ownertrail-status-links">%s<a href="%s">%s</a></p>',
            $activeBand === 'all' ? '' : sprintf(
                '<a href="%s">%s</a>',
                esc_url(self::here(array('band' => 'all'))),
                esc_html__('Clear filter', 'ownertrail')
            ),
            esc_url($toggleUrl),
            esc_html($showMuted ? __('Hide muted', 'ownertrail') : __('Show muted', 'ownertrail'))
        );
    }

    /**
     * The pill beside the title: the site's state in three words. It names
     * the worst band present, because that is the only thing that changes
     * what someone does next.
     *
     * @param StateRecord[] $records
     *
     * @return array{state:string,label:string}
     */
    /** This screen with some arguments changed: search, origin and score filters stay. */
    private static function here(array $args): string
    {
        return remove_query_arg(
            array('ownertrail_notice', 'count', 'queued', 'scanned', 'paged'),
            add_query_arg(array_merge(array('page' => Menu::SLUG), $args))
        );
    }

    private function headlineChip(array $records): array
    {
        $risk = 0;
        $watch = 0;
        foreach ($records as $record) {
            $band = TrustScore::band($record->trustScore);
            if ($band === 'risk') {
                $risk++;
            } elseif ($band === 'watch') {
                $watch++;
            }
        }

        if ($risk > 0) {
            return array(
                'state' => 'risk',
                'label' => sprintf(
                    /* translators: %d: number of plugins in the risk band. */
                    _n('%d plugin needs attention', '%d plugins need attention', $risk, 'ownertrail'),
                    $risk
                ),
            );
        }

        if ($watch > 0) {
            return array(
                'state' => 'watch',
                'label' => sprintf(
                    /* translators: %d: number of plugins in the watch band. */
                    _n('%d plugin worth watching', '%d plugins worth watching', $watch, 'ownertrail'),
                    $watch
                ),
            );
        }

        return array('state' => 'ok', 'label' => __('All plugins look fine', 'ownertrail'));
    }

    /**
     * The search row above the table: a text box over the names and slugs
     * already in memory, plus the count of what is showing. The band filter
     * and the muted toggle ride along as hidden fields so searching does not
     * silently clear them.
     */
    private function renderFilters(
        string $search,
        string $band,
        string $origin,
        string $scoreRange,
        bool $showMuted,
        int $shown
    ): void {
        echo '<form method="get" action="' . esc_url(admin_url('admin.php')) . '" class="ownertrail-filters">';
        echo '<input type="hidden" name="page" value="' . esc_attr(Menu::SLUG) . '">';
        echo '<input type="hidden" name="muted" value="' . esc_attr($showMuted ? '1' : '0') . '">';

        printf(
            '<span class="ownertrail-search"><span class="dashicons dashicons-search" aria-hidden="true"></span>'
            . '<label class="screen-reader-text" for="ownertrail-search">%s</label>'
            . '<input type="search" id="ownertrail-search" name="s" value="%s" placeholder="%s"></span>',
            esc_html__('Search plugins', 'ownertrail'),
            esc_attr($search),
            esc_attr__('Search plugins…', 'ownertrail')
        );

        $selects = array(
            array('band', $band, __('Status', 'ownertrail'), array(
                'all' => __('All statuses', 'ownertrail'),
                'risk' => __('Risk', 'ownertrail'),
                'watch' => __('Watch', 'ownertrail'),
                'ok' => __('OK', 'ownertrail'),
                'unknown' => __('Not monitorable', 'ownertrail'),
            )),
            array('origin', $origin, __('Origin', 'ownertrail'), array(
                'all' => __('All origins', 'ownertrail'),
                'directory' => __('Directory', 'ownertrail'),
                'premium' => __('Premium', 'ownertrail'),
                'unknown' => __('Unknown', 'ownertrail'),
            )),
            array('score', $scoreRange, __('Score', 'ownertrail'), array(
                'all' => __('All scores', 'ownertrail'),
                'high' => __('80 and above', 'ownertrail'),
                'mid' => __('50 to 79', 'ownertrail'),
                'low' => __('Below 50', 'ownertrail'),
                'none' => __('No score', 'ownertrail'),
            )),
        );

        foreach ($selects as $select) {
            printf(
                '<label class="screen-reader-text" for="ownertrail-filter-%1$s">%2$s</label><select id="ownertrail-filter-%1$s" name="%1$s">',
                esc_attr($select[0]),
                esc_html($select[2])
            );
            foreach ($select[3] as $value => $label) {
                printf(
                    '<option value="%s"%s>%s</option>',
                    esc_attr($value),
                    selected($value, $select[1], false),
                    esc_html($label)
                );
            }
            echo '</select>';
        }

        submit_button(__('Apply', 'ownertrail'), 'secondary', 'submit', false);

        printf(
            '<span class="ownertrail-filter-count">%s</span>',
            esc_html(sprintf(
                /* translators: %d: number of plugins currently listed. */
                _n('%d plugin', '%d plugins', $shown, 'ownertrail'),
                $shown
            ))
        );

        echo '</form>';
    }

    /**
     * The donut's legend: one line per band that has any plugins in it, each
     * naming the band and its count. This is what carries the donut's meaning
     * for anyone who cannot see it — the donut itself is aria-hidden.
     *
     * @param array<string,int> $counts
     */
    private function legendHtml(array $counts): string
    {
        $labels = array(
            'risk' => __('Risk', 'ownertrail'),
            'watch' => __('Watch', 'ownertrail'),
            'ok' => __('OK', 'ownertrail'),
            'unknown' => __('Not monitorable', 'ownertrail'),
        );

        $rows = '';
        foreach ($labels as $band => $label) {
            $count = isset($counts[$band]) ? (int) $counts[$band] : 0;
            if ($count === 0) {
                continue;
            }

            $rows .= sprintf(
                '<li class="ownertrail-legend-%s"><span class="ownertrail-legend-dot"></span>%s<b>%d</b></li>',
                esc_attr($band),
                esc_html($label),
                $count
            );
        }

        return $rows === '' ? '' : '<ul class="ownertrail-legend">' . $rows . '</ul>';
    }
}
