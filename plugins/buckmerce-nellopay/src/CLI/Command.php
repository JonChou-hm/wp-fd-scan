<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\CLI;

use Buckmerce\NelloPay\Admin\ConnectionTester;
use Buckmerce\NelloPay\Admin\HealthPage;
use Buckmerce\NelloPay\Container;
use Buckmerce\NelloPay\Exception\PluginException;
use Buckmerce\NelloPay\NelloPay\Exception\NelloPayException;
use Buckmerce\NelloPay\NelloPay\Market;
use Buckmerce\NelloPay\Settings\Settings;

/**
 * Operational commands for the Nello Pay plugin. Output never contains secrets.
 */
final class Command
{
    /**
     * Prints the sanitized diagnostics report (safe to share with support).
     *
     * ## EXAMPLES
     *
     *     wp buckmerce-nellopay status
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc_args
     */
    public function status(array $args, array $assoc_args): void
    {
        foreach (HealthPage::report() as $label => $value) {
            \WP_CLI::line($label . ': ' . $value);
        }
    }

    /**
     * Runs the read-only Nello Pay connectivity check for the configured environment.
     *
     * @subcommand test-connection
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc_args
     */
    public function test_connection(array $args, array $assoc_args): void
    {
        $result = ( new ConnectionTester() )->test(Settings::load());
        update_option(ConnectionTester::LAST_RESULT_OPTION, $result + array('at' => gmdate('c')), false);
        ConnectionTester::CONNECTED === $result['status'] ? \WP_CLI::success(ConnectionTester::message($result)) : \WP_CLI::error(ConnectionTester::message($result));
    }

    /**
     * Lists the banks Nello Pay offers in a market (read-only).
     *
     * ## OPTIONS
     *
     * [--country=<code>]
     * : Two-letter market code (NO, SE, DK, FI). Defaults to the configured market.
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc_args
     */
    public function banks(array $args, array $assoc_args): void
    {
        $settings = Settings::load();
        $country = strtoupper((string) ($assoc_args['country'] ?? $settings->country()));
        if (! Market::is_valid($country)) {
            \WP_CLI::error('Unknown market. Use one of: ' . implode(', ', Market::countries()) . '.');
        }
        try {
            $banks = ( new Container($settings) )->checkouts()->banks($country);
        } catch (PluginException $exception) {
            self::fail($exception);
            return;
        }
        foreach ($banks as $bank) {
            \WP_CLI::line($bank['name']);
        }
        \WP_CLI::success(sprintf('%d bank(s) in %s.', count($banks), $country));
    }

    /**
     * Applies the stored Nello Pay webhook updates that are waiting (same as the background job).
     *
     * @subcommand process-events
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc_args
     */
    public function process_events(array $args, array $assoc_args): void
    {
        $result = ( new Container() )->event_processing()->run();
        \WP_CLI::line((string) wp_json_encode($result));
        'failed' === $result['status'] ? \WP_CLI::error('Processing failed; see the buckmerce-nellopay logs.') : \WP_CLI::success('Webhook updates processed.');
    }

    /**
     * Runs one bounded reconciliation pass (waiting webhook updates plus due local checks).
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc_args
     */
    public function reconcile(array $args, array $assoc_args): void
    {
        $result = ( new Container() )->reconciliation()->run();
        \WP_CLI::line((string) wp_json_encode($result));
        if ('failed' === $result['status']) {
            \WP_CLI::error('Reconciliation failed; see the buckmerce-nellopay logs.');
        }
        \WP_CLI::success('Reconciliation finished.');
    }

    /**
     * Ends a command with exit status 1 and a one-line reason when the plugin or Nello Pay refuses
     * the operation (missing key, an API error, an unreachable API), instead of an uncaught
     * exception: a PHP fatal error with a stack trace. Messages of this exception hierarchy never
     * contain credentials.
     */
    private static function fail(PluginException $exception): void
    {
        $correlation_id = $exception instanceof NelloPayException ? $exception->correlation_id() : '';
        \WP_CLI::error($exception->getMessage() . ('' === $correlation_id ? '' : ' (correlation ID ' . $correlation_id . ')'));
    }
}
