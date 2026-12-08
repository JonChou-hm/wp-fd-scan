<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Event;
use OwnerTrail\Plugin;
use OwnerTrail\Score\TrustScore;

final class DashboardWidget
{
    /** @var Plugin */
    private $plugin;

    private function __construct(Plugin $plugin)
    {
        $this->plugin = $plugin;
    }

    public static function register(Plugin $plugin): void
    {
        $widget = new self($plugin);

        add_action('wp_dashboard_setup', static function () use ($widget) {
            if (!current_user_can(Actions::CAPABILITY_READ)) {
                return;
            }

            wp_add_dashboard_widget('ownertrail_dashboard', __('OwnerTrail', 'ownertrail'), array($widget, 'render'));
        });
    }

    public function render(): void
    {
        // The wp_dashboard_setup closure in register() already gates
        // whether this widget is even added to the dashboard, but every
        // other render callback in this plugin also checks its own
        // capability from inside itself -- nothing about the widget
        // registry guarantees render() can only ever be reached through
        // that closure.
        if (!current_user_can(Actions::CAPABILITY_READ)) {
            return;
        }

        // Counts never include a plugin that has since been deleted.
        $this->plugin->reconciler()->reconcileOnce();
        // The week's all-clear first: a quiet plugin has to show it is working.
        $summary = \OwnerTrail\Report\SiteSummary::fromPlugin($this->plugin, time());
        printf(
            '<p class="ownertrail-widget-summary"><strong>%s</strong> %s</p>',
            esc_html($summary['headline']),
            esc_html(sprintf(
                /* translators: 1: updates waiting, 2: how long ago the last full check finished */
                __('%1$s · Last checked %2$s', 'ownertrail'),
                /* translators: %d: number of plugin updates waiting */
                sprintf(_n('%d update waiting', '%d updates waiting', $summary['updates'], 'ownertrail'), $summary['updates']),
                Formatter::relativeAge($summary['lastChecked'] > 0 ? $summary['lastChecked'] : null, time())
            ))
        );

        $bands = array('risk' => 0, 'watch' => 0, 'ok' => 0, 'unknown' => 0);

        foreach ($this->plugin->state()->all() as $record) {
            $bands[TrustScore::band($record->trustScore)]++;
        }

        $total = array_sum($bands);

        // The donut and its legend, the same pair the overview leads with, so
        // the widget reads as a smaller view of the same thing rather than a
        // different report. The donut is aria-hidden; the legend carries every
        // count as text.
        echo '<div class="ownertrail-widget">';
        printf(
            '<div class="ownertrail-widget-chart">%s<span class="ownertrail-widget-total">%s</span></div>',
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Formatter::fleetDonut() returns pre-escaped SVG by contract; wp_kses_post() would strip the svg and path elements.
            Formatter::fleetDonut($bands, 104),
            esc_html(_n('plugin', 'plugins', $total, 'ownertrail'))
        );

        echo '<ul class="ownertrail-widget-legend">';
        foreach (array(
            'ok' => __('OK', 'ownertrail'),
            'watch' => __('Watch', 'ownertrail'),
            'risk' => __('Risk', 'ownertrail'),
            'unknown' => __('Not monitorable', 'ownertrail'),
        ) as $band => $label) {
            if ($bands[$band] === 0 && $band === 'unknown') {
                continue;
            }

            printf(
                '<li class="ownertrail-legend-%s"><span class="ownertrail-legend-dot"></span><b>%d</b> %s</li>',
                esc_attr($band),
                (int) $bands[$band],
                esc_html($label)
            );
        }
        echo '</ul>';
        echo '</div>';

        $open = $this->plugin->events()->openCount(Event::SEVERITY_HIGH);

        echo '<div class="ownertrail-widget-foot">';
        if ($open === 0) {
            printf(
                '<span class="ownertrail-widget-state"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>%s</span>',
                esc_html__('Nothing urgent', 'ownertrail')
            );
        } else {
            printf(
                '<span class="ownertrail-widget-state is-alert"><span class="dashicons dashicons-warning" aria-hidden="true"></span>%s</span>',
                esc_html(sprintf(
                    /* translators: %d: number of unreviewed high-severity findings. */
                    _n(
                        '%d important finding needs you',
                        '%d important findings need you',
                        $open,
                        'ownertrail'
                    ),
                    $open
                ))
            );
        }

        printf(
            '<a class="button button-secondary" href="%s">%s</a>',
            esc_url(add_query_arg(array('page' => Menu::SLUG), admin_url('admin.php'))),
            esc_html__('View plugin reports', 'ownertrail')
        );
        echo '</div>';
    }
}
