<?php
namespace OwnerTrail\Notify;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Admin\Actions;
use OwnerTrail\Model\Event;
use OwnerTrail\Plugin;

final class AdminNotice
{
    /** Only these screens. Never site-wide: that is how plugins earn hatred. */
    const SCREENS = array('dashboard', 'plugins', 'toplevel_page_ownertrail');

    /** @var Plugin */
    private $plugin;

    private function __construct(Plugin $plugin)
    {
        $this->plugin = $plugin;
    }

    public static function register(Plugin $plugin): void
    {
        add_action('admin_notices', array(new self($plugin), 'maybeRender'));
    }

    public function maybeRender(): void
    {
        if (!current_user_can(Actions::CAPABILITY_READ)) {
            return;
        }

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        // OwnerTrail's own Overview prints it in place (OverviewPage). Printed
        // here, core's common.js moves the notice below the header after the
        // page has drawn, and the whole page jumps.
        if ($screen === null || !in_array($screen->id, self::SCREENS, true) || $screen->id === 'toplevel_page_ownertrail') {
            return;
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup() escapes every value.
        echo self::markup($this->plugin, false);
    }

    /**
     * The notice itself, or '' when there is nothing to say. $inline marks it
     * so core's script leaves it where it is printed.
     */
    public static function markup(Plugin $plugin, bool $inline): string
    {
        // Malware and suspicious findings only (critical and high): an exposure or
        // a note never raises the banner. Not capped: the count is the real one.
        $open = $plugin->events()->unacknowledged(Event::SEVERITY_HIGH, 2000);
        if ($open === array()) {
            return '';
        }

        $muted = array();
        foreach ($plugin->state()->all() as $record) {
            if ($record->muted) {
                $muted[] = $record->snapshot->slug;
            }
        }

        $open = array_values(array_filter($open, static function (Event $event) use ($muted) {
            return !in_array($event->slug, $muted, true);
        }));

        if ($open === array()) {
            return '';
        }

        return sprintf(
            '<div class="notice notice-warning%s"><p><strong>%s</strong> %s</p><p><a class="button" href="%s">%s</a></p></div>',
            $inline ? ' inline ownertrail-findings-notice' : '',
            esc_html__('OwnerTrail:', 'ownertrail'),
            esc_html(sprintf(
                /* translators: 1: number of findings, 2: what they are, e.g. "3 changed files" */
                _n('%1$d important finding needs you: %2$s.', '%1$d important findings need you: %2$s.', count($open), 'ownertrail'),
                count($open),
                \OwnerTrail\Admin\Guidance::headline($open)
            )),
            esc_url(add_query_arg(array('page' => 'ownertrail-events', 'open' => '1', 'severity' => Event::SEVERITY_HIGH), admin_url('admin.php'))),
            esc_html__('Review findings', 'ownertrail')
        );
    }
}
