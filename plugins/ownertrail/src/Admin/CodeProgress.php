<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Plugin;

/**
 * Check code now with a progress bar: the Code screen checks one part of
 * the site (core, a plugin, the theme, uploads) per admin-ajax request and
 * fills the same panel Scan now uses. Without JavaScript, the button is the
 * time-boxed form post in Actions.
 */
final class CodeProgress
{
    const START = 'ownertrail_code_start';
    const STEP = 'ownertrail_code_step';
    const NONCE = 'ownertrail_code_progress';

    /** @var callable(): int */
    private $start;
    /** @var callable(): array */
    private $step;

    public function __construct(callable $start, callable $step)
    {
        $this->start = $start;
        $this->step = $step;
    }

    public static function register(Plugin $plugin): void
    {
        $self = new self(static function () use ($plugin): int {
            return $plugin->integrity()->startCheck();
        }, static function () use ($plugin): array {
            return $plugin->integrity()->checkOne();
        });
        add_action('wp_ajax_' . self::START, array($self, 'handleStart'));
        add_action('wp_ajax_' . self::STEP, array($self, 'handleStep'));
    }

    public static function formAttributes(): string
    {
        return ScanProgress::attributes(self::NONCE, array(
            /* translators: %s: WordPress, a plugin, a theme or Uploads */
            'checking' => __('Checking %s…', 'ownertrail'),
            /* translators: 1: parts checked so far, 2: parts in the check */
            'count' => __('%1$d of %2$d', 'ownertrail'),
            'starting' => __('Getting the list of the site’s code…', 'ownertrail'),
            'busy' => __('Waiting for a background check to finish…', 'ownertrail'),
            'paused' => __('Paused: the connection dropped. The remaining parts will be checked in the background.', 'ownertrail'),
            'label' => __('Code check progress', 'ownertrail'),
        ), self::START, self::STEP, 'code-done');
    }

    public function handleStart(): void
    {
        $this->authorise();
        wp_send_json_success(array('total' => (int) ($this->start)(), 'next' => ''));
    }

    public function handleStep(): void
    {
        $this->authorise();
        $step = ($this->step)();
        // admin.js counts a step as done when it names what it read.
        wp_send_json_success(array('busy' => (bool) $step['busy'], 'slug' => (string) $step['name'], 'name' => (string) $step['name'], 'next' => (string) $step['next'], 'remaining' => (int) $step['remaining']));
    }

    private function authorise(): void
    {
        if (!current_user_can(Actions::CAPABILITY_WRITE)) {
            wp_send_json_error(array('message' => __('You do not have permission to do that.', 'ownertrail')), 403);
        }
        if (!check_ajax_referer(self::NONCE, 'nonce', false)) {
            wp_send_json_error(array('message' => __('This page has expired. Reload it and press Check code now again.', 'ownertrail')), 403);
        }
    }
}
