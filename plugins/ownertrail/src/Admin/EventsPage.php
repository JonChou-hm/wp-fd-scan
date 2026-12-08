<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Event;
use OwnerTrail\Plugin;

final class EventsPage
{
    const PAGE_SIZE = 100;
    const SLUG = 'ownertrail-events';

    /** @var Plugin */
    private $plugin;

    private function __construct(Plugin $plugin)
    {
        $this->plugin = $plugin;
    }

    public static function register(Plugin $plugin): void
    {
        $page = new self($plugin);

        add_action('ownertrail_admin_submenus', static function ($parent) use ($page) {
            add_submenu_page(
                $parent,
                __('Events', 'ownertrail'),
                __('Events', 'ownertrail'),
                Actions::CAPABILITY_READ,
                self::SLUG,
                array($page, 'renderGuarded')
            );
        });
    }

    public function renderGuarded(): void
    {
        if (!current_user_can(Actions::CAPABILITY_READ)) {
            wp_die(esc_html__('You do not have permission to view this page.', 'ownertrail'), '', array('response' => 403));
        }

        $this->render();
    }

    public function render(): void
    {
        $severities = array(Event::SEVERITY_INFO, Event::SEVERITY_LOW, Event::SEVERITY_MEDIUM, Event::SEVERITY_HIGH, Event::SEVERITY_CRITICAL);
        // phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only view filters from the URL; RequestGuard matches each against a fixed allow-list before use, and nothing is changed.
        $minSeverity = RequestGuard::enumValue(
            isset($_GET['severity']) ? wp_unslash($_GET['severity']) : null,
            $severities,
            Event::SEVERITY_INFO
        );
        $onlyOpen = isset($_GET['open']) && RequestGuard::flag(wp_unslash($_GET['open']));

        // The event-type chips. R4 covers both R4a and R4b, which are the two
        // halves of the same maintenance finding.
        $type = RequestGuard::enumValue(
            isset($_GET['type']) ? wp_unslash($_GET['type']) : null,
            array('all', 'R1', 'R2', 'R3', 'R4', 'R5', 'R6', 'R7', 'R8', 'R9', 'R10', 'R11', 'R12', 'R13', 'R14'),
            'all'
        );
        // phpcs:enable

        $retentionDays = (int) $this->plugin->settings()->get('retention_days', 90);
        $since = time() - (max(7, $retentionDays) * DAY_IN_SECONDS);

        // The severity floor is applied by the query itself (both
        // repositories filter server-side), not in PHP after the row limit
        // -- filtering post-fetch let a busy site's PAGE_SIZE most recent
        // events of ANY severity crowd out High-severity events that were
        // just past the window, so filtering to "High" could show few or
        // none even though they existed.
        // A type filter reads deeper, so a hundred recent changed-file rows
        // cannot hide an older ownership change.
        $limit = $type === 'all' ? self::PAGE_SIZE : 2000;
        $events = $onlyOpen
            ? $this->plugin->events()->unacknowledged($minSeverity, $limit)
            : $this->plugin->events()->since($since, $limit, $minSeverity);

        if ($type !== 'all') {
            $events = array_values(array_filter($events, static function ($event) use ($type) {
                // R4 covers R4a and R4b; every other type is exact (R1 is not R10).
                return $type === 'R4' ? strpos($event->ruleId, 'R4') === 0 : $event->ruleId === $type;
            }));
        }
        $truncated = count($events) >= self::PAGE_SIZE;
        $events = array_slice($events, 0, self::PAGE_SIZE);

        $exportUrl = wp_nonce_url(
            add_query_arg(array('action' => CsvExporter::ACTION), admin_url('admin-post.php')),
            CsvExporter::ACTION
        );
        $actionHtml = sprintf(
            '<a href="%s" class="button button-secondary">%s</a>',
            esc_url($exportUrl),
            esc_html__('Export plugin list (CSV)', 'ownertrail')
        );

        echo '<div class="wrap ownertrail-screen">';
        Menu::renderHeader(
            'ownertrail-events',
            __('Everything OwnerTrail has found, newest first.', 'ownertrail'),
            $actionHtml
        );

        echo '<hr class="wp-header-end">';

        Notices::render();
        // The same number the overview and the admin notice show.
        $review = $this->plugin->events()->openCount(Event::SEVERITY_LOW);
        $notes = $this->plugin->events()->openCount(Event::SEVERITY_INFO) - $review;
        $important = $this->plugin->events()->openCount(Event::SEVERITY_HIGH);
        printf(
            '<p class="ownertrail-open-count">%s</p>',
            esc_html(sprintf(
                /* translators: 1: findings to review, 2: open notes */
                _n('%1$d finding to review', '%1$d findings to review', $review, 'ownertrail'),
                $review
            ) . ($important > 0 ? ' · ' . sprintf(
                /* translators: %d: findings of high severity or worse */
                __('%d important', 'ownertrail'),
                $important
            ) : '') . ($notes > 0 ? ' · ' . sprintf(
                /* translators: %d: notes */
                _n('%d note', '%d notes', $notes, 'ownertrail'),
                $notes
            ) : ''))
        );
        if ($review === 0) {
            echo '<div class="notice notice-success inline"><p><strong>' . esc_html__('Nothing needs you.', 'ownertrail') . '</strong> ' . esc_html__('OwnerTrail keeps watching and will email you if something changes.', 'ownertrail') . '</p></div>';
        } else {
            echo '<div class="ownertrail-howto"><p><strong>' . esc_html__('How to review:', 'ownertrail') . '</strong> '
                . esc_html__('open "What should I do?" under each finding. If OwnerTrail asks whether a change was yours and it was, press "Yes, that was us". If it was not, or you are not sure, follow the steps. Never acknowledge anything marked Malware until it has been cleaned.', 'ownertrail')
                . '</p></div>';
        }
        $this->renderTypeChips($type, $minSeverity, $onlyOpen);
        $this->renderFilters($minSeverity, $onlyOpen, $severities, $type);

        if ($truncated) {
            printf(
                '<p class="ownertrail-truncated-notice">%s</p>',
                esc_html(sprintf(
                    /* translators: %d: maximum number of events shown */
                    __('Showing the most recent %d events only. Older events exist but are not listed here.', 'ownertrail'),
                    self::PAGE_SIZE
                ))
            );
        }

        if ($events === array()) {
            printf(
                '<div class="ownertrail-empty"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>'
                . '<strong>%s</strong><p>%s</p></div></div>',
                esc_html__('No events match this filter', 'ownertrail'),
                esc_html__('Findings appear here when a scan spots something worth reviewing — a plugin changing hands, a committer who has never shipped before, or a plugin going quiet.', 'ownertrail')
            );

            return;
        }

        // One form around the table: tick rows and acknowledge them together,
        // or acknowledge everything open, with an optional note. Each row's own
        // button submits the same form with its id, so there is no nested form.
        $canWrite = current_user_can(Actions::CAPABILITY_WRITE);
        $anyOpen = false;
        foreach ($events as $event) {
            $anyOpen = $anyOpen || $event->acknowledgedAt === null;
        }
        $bulk = $canWrite && $anyOpen;
        if ($bulk) {
            printf('<form method="post" action="%s" class="ownertrail-ack-form" data-ownertrail-ack>', esc_url(admin_url('admin-post.php')));
            wp_nonce_field(Actions::ACTION_ACK_BULK);
            printf('<input type="hidden" name="action" value="%s">', esc_attr(Actions::ACTION_ACK_BULK));
            echo '<div class="ownertrail-ack-bar">';
            printf('<label>%s <input type="text" name="ack_note" maxlength="255" class="regular-text" placeholder="%s"></label> ', esc_html__('Note (optional):', 'ownertrail'), esc_attr__('What you found, or what you did', 'ownertrail'));
            printf('<button type="submit" class="button button-primary" name="scope" value="selected">%s</button> ', esc_html__('Acknowledge selected', 'ownertrail'));
            printf('<button type="submit" class="button" name="scope" value="restored">%s</button> ', esc_html__('Acknowledge everything removed or put back', 'ownertrail'));
            printf('<button type="submit" class="button" name="scope" value="all">%s</button>', esc_html__('Acknowledge all except malware', 'ownertrail'));
            echo '</div>';
        }
        echo '<table class="widefat striped ownertrail-events-table">';
        echo '<caption class="screen-reader-text">' . esc_html__('OwnerTrail events', 'ownertrail') . '</caption>';
        echo '<thead><tr>';
        if ($bulk) {
            printf('<td class="check-column"><input type="checkbox" data-ownertrail-select-all aria-label="%s"></td>', esc_attr__('Select all', 'ownertrail'));
        }
        echo '<th scope="col">' . esc_html__('Date and time', 'ownertrail') . '</th>';
        echo '<th scope="col">' . esc_html__('Plugin', 'ownertrail') . '</th>';
        echo '<th scope="col">' . esc_html__('Event type', 'ownertrail') . '</th>';
        echo '<th scope="col">' . esc_html__('Details', 'ownertrail') . '</th>';
        echo '<th scope="col">' . esc_html__('Status', 'ownertrail') . '</th>';
        echo '</tr></thead><tbody>';

        $now = time();
        $dateFormat = (string) get_option('date_format', 'M j, Y');
        $timeFormat = (string) get_option('time_format', 'H:i');

        foreach ($events as $event) {
            echo '<tr>';
            if ($bulk) {
                echo $event->acknowledgedAt === null
                    ? '<th scope="row" class="check-column"><input type="checkbox" name="events[]" value="' . esc_attr((string) $event->id) . '" aria-label="' . esc_attr__('Select this finding', 'ownertrail') . '"></th>'
                    : '<th scope="row" class="check-column"></th>';
            }

            // Timestamps are UTC integers everywhere in the engine; this is
            // the display boundary, so wp_date() converts to the site's zone
            // and its own formats here and nowhere else.
            // data-label names each cell when a phone stacks the row into a card.
            printf(
                '<td data-label="%s"><span class="ownertrail-when-date">%s</span><span class="ownertrail-when-time">%s</span></td>',
                esc_attr__('Date and time', 'ownertrail'),
                esc_html(wp_date($dateFormat, $event->detectedAt)),
                esc_html(wp_date($timeFormat, $event->detectedAt) . ' · ' . Formatter::relativeAge($event->detectedAt, $now))
            );

            printf(
                '<td data-label="%s"><span class="ownertrail-plugin"><span class="ownertrail-avatar" aria-hidden="true">%s</span>'
                . '<a href="%s">%s</a></span></td>',
                esc_attr__('Plugin', 'ownertrail'),
                esc_html(Formatter::initial($event->slug)),
                // Code findings (WordPress, themes, uploads...) have no plugin page: they live on Code.
                esc_url($this->plugin->state()->find($event->slug) !== null
                    ? add_query_arg(array('page' => 'ownertrail-detail', 'slug' => $event->slug), admin_url('admin.php'))
                    : add_query_arg(array('page' => CodePage::SLUG), admin_url('admin.php'))),
                esc_html($event->slug)
            );

            printf(
                '<td data-label="%s"><span class="ownertrail-type ownertrail-type-%s">%s</span></td>',
                esc_attr__('Event type', 'ownertrail'),
                esc_attr(substr($event->ruleId, 0, 2)),
                esc_html(Formatter::findingLabel($event))
            );
            // The type pill already names the finding and carries its colour,
            // so this column is the explanation alone. Formatter::describe()
            // returns pre-escaped HTML by contract.
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Formatter::describe() escapes every branch with esc_html__() or esc_html(); it returns pre-escaped HTML by contract.
            $again = $event->seenCount > 1
                /* translators: 1: times seen, 2: how long ago */
                ? ' <span class="description">' . esc_html(sprintf(__('Seen %1$d times, last %2$s.', 'ownertrail'), $event->seenCount, Formatter::relativeAge($event->lastSeen !== null ? $event->lastSeen : $event->detectedAt, $now))) . '</span>'
                : '';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- describe() and Guidance::html() escape everything they print.
            printf('<td data-label="%s"><span class="ownertrail-event-detail">%s</span>%s%s</td>', esc_attr__('Details', 'ownertrail'), Formatter::describe($event), $again, Guidance::html($event, $bulk));
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderStatusCell() escapes every value it interpolates; it returns pre-escaped HTML by contract.
            echo '<td>' . $this->renderStatusCell($event) . '</td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
        if ($bulk) {
            echo '</form>';
        }
        echo '</div>';
    }

    /**
     * The event-type chips above the table. Each is a link carrying the
     * current severity floor and unacknowledged toggle along with it, so
     * switching type does not silently reset the other two filters.
     */
    private function renderTypeChips(string $active, string $minSeverity, bool $onlyOpen): void
    {
        $types = array(
            'all' => __('All events', 'ownertrail'),
            'R1' => __('Ownership changes', 'ownertrail'),
            'R2' => __('New committers', 'ownertrail'),
            'R3' => __('Dormant, then active', 'ownertrail'),
            'R4' => __('Maintenance', 'ownertrail'),
            'R5' => __('Not monitorable', 'ownertrail'),
            'R6' => __('Code changed', 'ownertrail'),
            'R7' => __('Unexpected code', 'ownertrail'),
            'R8' => __('Access changes', 'ownertrail'),
        );

        echo '<nav class="ownertrail-chips">';
        foreach ($types as $value => $label) {
            $url = add_query_arg(
                array(
                    'page' => 'ownertrail-events',
                    'type' => $value,
                    'severity' => $minSeverity,
                    'open' => $onlyOpen ? '1' : '0',
                ),
                admin_url('admin.php')
            );

            printf(
                '<a class="ownertrail-chip-link%s" href="%s" aria-current="%s">%s</a>',
                $value === $active ? ' is-active' : '',
                esc_url($url),
                $value === $active ? 'page' : 'false',
                esc_html($label)
            );
        }
        echo '</nav>';
    }

    private function renderFilters(string $minSeverity, bool $onlyOpen, array $severities, string $type = 'all'): void
    {
        echo '<form method="get" action="' . esc_url(admin_url('admin.php')) . '" class="ownertrail-filters">';
        echo '<input type="hidden" name="page" value="ownertrail-events">';
        echo '<input type="hidden" name="type" value="' . esc_attr($type) . '">';
        echo '<select name="severity">';
        foreach ($severities as $severity) {
            printf(
                '<option value="%s"%s>%s</option>',
                esc_attr($severity),
                selected($severity, $minSeverity, false),
                esc_html(Formatter::severityLabel($severity))
            );
        }
        echo '</select> ';
        printf(
            '<label><input type="checkbox" name="open" value="1"%s> %s</label> ',
            checked($onlyOpen, true, false),
            esc_html__('Unacknowledged only', 'ownertrail')
        );
        submit_button(__('Filter', 'ownertrail'), 'secondary', 'submit', false);
        echo '</form>';
    }

    private function renderStatusCell(Event $event): string
    {
        if ($event->acknowledgedAt !== null) {
            $who = $event->acknowledgedBy !== null && $event->acknowledgedBy > 0 && function_exists('get_userdata') ? get_userdata($event->acknowledgedBy) : false;

            return esc_html($who ? sprintf(
                /* translators: 1: user name, 2: date */
                __('Acknowledged by %1$s, %2$s', 'ownertrail'),
                $who->display_name,
                wp_date((string) get_option('date_format', 'M j, Y'), $event->acknowledgedAt)
            ) : __('Acknowledged', 'ownertrail'))
                . ($event->ackNote !== null ? '<br><span class="description">' . esc_html($event->ackNote) . '</span>' : '');
        }

        if (!current_user_can(Actions::CAPABILITY_WRITE)) {
            return esc_html__('Unacknowledged', 'ownertrail');
        }

        // A button of the table's form: it acknowledges this row only.
        return sprintf('<button type="submit" class="button button-small" name="single" value="%s">%s</button>', esc_attr((string) $event->id), esc_html__('Acknowledge', 'ownertrail'));
    }
}
