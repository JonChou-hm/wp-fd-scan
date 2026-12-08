<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Event;
use OwnerTrail\Storage\StateRecord;

if (defined('ABSPATH') && !class_exists('WP_List_Table')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

final class PluginListTable extends \WP_List_Table
{
    /** @var StateRecord[] */
    private $records;
    /** @var int */
    private $now;
    /** @var array<string, Event> the most recent finding per slug, if any */
    private $findings;

    /**
     * @param StateRecord[]       $records
     * @param array<string,Event> $findings most recent finding per slug; the
     *                                      caller fetches these in one query
     *                                      rather than one per row
     */
    public function __construct(array $records, int $now, array $findings = array())
    {
        parent::__construct(array('singular' => 'plugin', 'plural' => 'plugins', 'ajax' => false));

        $this->records = $records;
        $this->now = $now;
        $this->findings = $findings;
    }

    public function get_columns(): array
    {
        return array(
            'name' => __('Plugin', 'ownertrail'),
            'version' => __('Version', 'ownertrail'),
            'author' => __('Author', 'ownertrail'),
            'updated' => __('Last updated', 'ownertrail'),
            'trust' => __('Trust score', 'ownertrail'),
            'status' => __('Status', 'ownertrail'),
            'finding' => __('Key finding', 'ownertrail'),
            'actions' => __('Actions', 'ownertrail'),
        );
    }

    public function prepare_items(): void
    {
        $this->_column_headers = array($this->get_columns(), array(), array());
        $this->items = $this->records;
    }

    /** @param StateRecord $item */
    public function column_name($item): string
    {
        $name = $item->snapshot->name !== null && $item->snapshot->name !== ''
            ? $item->snapshot->name
            : $item->snapshot->slug;

        $muted = $item->muted
            ? ' <span class="ownertrail-muted-flag">' . esc_html__('muted', 'ownertrail') . '</span>'
            : '';

        // Status chips from an add-on (ownertrail_overview_chips, since 1.1.0),
        // for example an update it is holding. States are limited to the
        // stylesheet's own; labels are escaped here, at output.
        foreach (ExtensionPoints::sanitiseChips(apply_filters('ownertrail_overview_chips', array(), $item)) as $chip) {
            $muted .= sprintf(
                ' <span class="ownertrail-chip ownertrail-chip-%s">%s</span>',
                esc_attr($chip['state']),
                esc_html($chip['label'])
            );
        }

        // No plugin ships an icon we can trust to be local, and fetching one
        // would mean a third outbound host. The initial is derived from the
        // name we already have.
        return sprintf(
            '<span class="ownertrail-plugin"><span class="ownertrail-avatar ownertrail-avatar-%1$s" aria-hidden="true">%2$s</span>'
            . '<span class="ownertrail-plugin-text"><a href="%3$s"><strong>%4$s</strong></a>%5$s'
            . '<span class="ownertrail-plugin-slug">%6$s</span></span></span>',
            esc_attr(\OwnerTrail\Score\TrustScore::band($item->trustScore)),
            esc_html(Formatter::initial($name)),
            esc_url(add_query_arg(array('page' => 'ownertrail-detail', 'slug' => $item->snapshot->slug), admin_url('admin.php'))),
            esc_html($name),
            $muted,
            esc_html($item->snapshot->slug)
        );
    }

    /** @param StateRecord $item */
    public function column_version($item): string
    {
        $installed = (string) $item->snapshot->installedVersion;
        if ($installed === '') {
            return '&mdash;';
        }

        $directory = (string) $item->snapshot->directoryVersion;
        if ($directory !== '' && $directory !== $installed) {
            return sprintf(
                '%s <span class="ownertrail-update-flag">%s</span>',
                esc_html($installed),
                esc_html(sprintf(
                    /* translators: %s: the version available in the directory. */
                    __('update to %s', 'ownertrail'),
                    $directory
                ))
            );
        }

        return esc_html($installed);
    }

    /** @param StateRecord $item */
    public function column_author($item): string
    {
        $author = (string) $item->snapshot->author;

        return $author === '' ? '&mdash;' : esc_html($author);
    }

    /** @param StateRecord $item */
    public function column_updated($item): string
    {
        if ($item->snapshot->lastUpdated === null) {
            return '&mdash;';
        }

        $timestamp = strtotime($item->snapshot->lastUpdated . ' UTC');

        return esc_html(Formatter::relativeAge($timestamp === false ? null : $timestamp, $this->now));
    }

    /** @param StateRecord $item */
    public function column_trust($item): string
    {
        // The ring is decorative and aria-hidden; the pill in the status
        // column names the band in words, so colour and shape are never the
        // only signal. Formatter::scoreRing() returns pre-escaped SVG.
        return Formatter::scoreRing($item->trustScore, 36);
    }

    /** @param StateRecord $item */
    public function column_status($item): string
    {
        return sprintf(
            '<span class="ownertrail-band %s">%s</span>',
            esc_attr(Formatter::bandClass($item->trustScore)),
            esc_html(Formatter::bandLabel($item->trustScore))
        );
    }

    /** @param StateRecord $item */
    public function column_finding($item): string
    {
        $slug = $item->snapshot->slug;
        if (isset($this->findings[$slug])) {
            $event = $this->findings[$slug];

            // Two lines, the way an operator scans a list: what happened,
            // then the detail. Formatter::describe() returns pre-escaped HTML
            // by contract, so it is echoed as-is.
            //
            // R5's label is the same words the status pill already shows in
            // the column beside this one, so it drops to the detail alone
            // rather than printing "Not monitorable" twice on one row.
            if ($event->ruleId === 'R5') {
                return sprintf('<span class="ownertrail-finding"><span class="ownertrail-finding-detail">%s</span></span>', Formatter::describe($event));
            }

            return sprintf(
                '<span class="ownertrail-finding"><span class="ownertrail-finding-rule">%s</span>'
                . '<span class="ownertrail-finding-detail">%s</span></span>',
                esc_html(Formatter::findingLabel($event)),
                Formatter::describe($event)
            );
        }

        if ($item->scanError !== null) {
            return '<span class="ownertrail-scan-error">' . esc_html($item->scanError) . '</span>';
        }

        return '<span class="ownertrail-finding-none">' . esc_html__('Nothing found', 'ownertrail') . '</span>';
    }

    /** @param StateRecord $item */
    public function column_actions($item): string
    {
        return sprintf(
            '<a class="button button-small" href="%s">%s</a>',
            esc_url(add_query_arg(array('page' => 'ownertrail-detail', 'slug' => $item->snapshot->slug), admin_url('admin.php'))),
            esc_html__('View details', 'ownertrail')
        );
    }

    /** @param StateRecord $item */
    public function column_default($item, $columnName): string
    {
        return '';
    }

    /**
     * Render no table nav at all.
     *
     * WP_List_Table draws this bar above and below the rows whether or not
     * there is anything to put in it. This table has no bulk actions and no
     * pagination, so core's version renders an empty .bulkactions div and a
     * "0 items" count that is always wrong — the real count is in the filter
     * bar above, from the same filtered set the rows come from.
     *
     * @param string $which 'top' or 'bottom'
     */
    protected function display_tablenav($which): void
    {
    }

    public function no_items(): void
    {
        printf(
            '<div class="ownertrail-empty"><span class="dashicons dashicons-shield" aria-hidden="true"></span>'
            . '<strong>%s</strong><p>%s</p></div>',
            esc_html__('Nothing scanned yet', 'ownertrail'),
            esc_html__('The first scan runs within the hour. Press Scan now if you would rather not wait — every installed plugin is checked against wordpress.org and given a trust score.', 'ownertrail')
        );
    }
}
