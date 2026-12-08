<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Cron\Scheduler;
use OwnerTrail\Plugin;

/**
 * Scan now with a progress bar: the Overview page reads one plugin per
 * admin-ajax request and fills a bar from 0 to 100%, so no request comes
 * near a host's time limit and the visitor sees each plugin go by.
 * Without JavaScript, Scan now stays the plain form post in Actions.
 */
final class ScanProgress
{
    const START = 'ownertrail_scan_start';
    const STEP = 'ownertrail_scan_step';
    const NONCE = 'ownertrail_scan_progress';

    /** @var Scheduler */
    private $scheduler;
    /** @var callable(string): string */
    private $nameOf;

    /** @param callable(string): string $nameOf a plugin's display name, '' when unknown */
    public function __construct(Scheduler $scheduler, callable $nameOf)
    {
        $this->scheduler = $scheduler;
        $this->nameOf = $nameOf;
    }

    public static function register(Plugin $plugin): void
    {
        $self = new self($plugin->scheduler(), static function (string $slug) use ($plugin): string {
            $installed = $plugin->inventory()->collect();

            return isset($installed[$slug]['name']) ? wp_strip_all_tags((string) $installed[$slug]['name']) : '';
        });
        add_action('wp_ajax_' . self::START, array($self, 'handleStart'));
        add_action('wp_ajax_' . self::STEP, array($self, 'handleStep'));
    }

    /**
     * What the Scan now form carries for admin.js: where to ask, the nonce,
     * and the panel's words, already translated.
     */
    public static function formAttributes(): string
    {
        $strings = array(
            /* translators: %s: plugin name */
            'checking' => __('Checking %s…', 'ownertrail'),
            /* translators: 1: plugins checked so far, 2: plugins in the scan */
            'count' => __('%1$d of %2$d', 'ownertrail'),
            'starting' => __('Getting the list of plugins…', 'ownertrail'),
            'busy' => __('Waiting for a background scan to finish…', 'ownertrail'),
            'paused' => __('Paused: the connection dropped. The remaining plugins will be checked in the background.', 'ownertrail'),
            'label' => __('Scan progress', 'ownertrail'),
        );

        return self::attributes(self::NONCE, $strings, self::START, self::STEP, 'scanned');
    }

    /**
     * The data attributes admin.js reads to drive a progress panel: where to
     * ask, the nonce, the two admin-ajax actions, the notice to reload with,
     * and the panel's words. Shared by Scan now and Check code now.
     */
    public static function attributes(string $nonceAction, array $strings, string $start, string $step, string $doneNotice): string
    {
        return sprintf(
            ' data-ownertrail-scan="%s" data-ownertrail-scan-nonce="%s" data-ownertrail-scan-start="%s" data-ownertrail-scan-step="%s" data-ownertrail-scan-done="%s" data-ownertrail-scan-strings="%s"',
            esc_url(admin_url('admin-ajax.php')),
            esc_attr(wp_create_nonce($nonceAction)),
            esc_attr($start),
            esc_attr($step),
            esc_attr($doneNotice),
            esc_attr((string) wp_json_encode($strings))
        );
    }

    public function handleStart(): void
    {
        $this->authorise();
        $total = $this->scheduler->startScan();
        $queue = $this->scheduler->queue();
        wp_send_json_success(array('total' => $total, 'next' => $this->name($queue !== array() ? (string) reset($queue) : '')));
    }

    public function handleStep(): void
    {
        $this->authorise();
        $step = $this->scheduler->scanOne();
        wp_send_json_success(array(
            'busy' => $step['busy'],
            'slug' => $step['slug'],
            'name' => $this->name($step['slug']),
            'next' => $this->name($step['next']),
            'remaining' => $step['remaining'],
        ));
    }

    /** A plugin's display name, its slug when it has none, '' for no plugin. */
    private function name(string $slug): string
    {
        if ($slug === '') {
            return '';
        }
        $name = (string) ($this->nameOf)($slug);

        return $name !== '' ? $name : $slug;
    }

    /** Capability first, then the nonce, as every OwnerTrail write does. */
    private function authorise(): void
    {
        if (!current_user_can(Actions::CAPABILITY_WRITE)) {
            wp_send_json_error(array('message' => __('You do not have permission to do that.', 'ownertrail')), 403);
        }
        if (!check_ajax_referer(self::NONCE, 'nonce', false)) {
            wp_send_json_error(array('message' => __('This page has expired. Reload it and press Scan now again.', 'ownertrail')), 403);
        }
    }
}
