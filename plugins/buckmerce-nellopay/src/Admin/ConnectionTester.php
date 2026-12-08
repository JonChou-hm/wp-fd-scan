<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Admin;

use Buckmerce\NelloPay\Container;
use Buckmerce\NelloPay\Exception\ConfigurationException;
use Buckmerce\NelloPay\NelloPay\Exception\NelloPayApiException;
use Buckmerce\NelloPay\NelloPay\Exception\NelloPayException;
use Buckmerce\NelloPay\NelloPay\Exception\NelloPayNetworkException;
use Buckmerce\NelloPay\Settings\Settings;

/**
 * Read-only Nello Pay readiness check: asks for the banks of the configured market
 * (GET /api/v1/checkout-banks/{country}), the only request that creates nothing. The bank list
 * itself is an optional Nello Pay product, so an account without it is told "Client is not
 * allowed to use the service" (type FAILURE) — which still proves that the key is known, while
 * an unknown key is answered with type AUTHORIZATION (docs/api/NELLO_PAY_CHECKOUT.md §9).
 * Classifies failures so the merchant knows what to fix, and stores a non-secret result. The
 * webhook cannot be tested from here: only Nello Pay can call it.
 */
final class ConnectionTester
{
    public const ACTION = 'bmnp_test_connection';
    public const TRANSIENT_PREFIX = 'bmnp_connection_test_';
    public const LAST_RESULT_OPTION = 'buckmerce_nellopay_last_connection_test';

    public const CONNECTED = 'connected';
    public const NOT_CONFIGURED = 'not_configured';
    public const INVALID_CREDENTIALS = 'invalid_credentials';
    public const RATE_LIMITED = 'rate_limited';
    public const NELLOPAY_UNAVAILABLE = 'nellopay_unavailable';
    public const NETWORK_ERROR = 'network_error';

    public function register(): void
    {
        add_action('admin_post_' . self::ACTION, array($this, 'handle'));
    }

    public function handle(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You are not allowed to run this check.', 'buckmerce-nellopay'), '', array('response' => 403));
        }
        check_admin_referer(self::ACTION);
        $result = $this->test(Settings::load());
        set_transient(self::TRANSIENT_PREFIX . get_current_user_id(), $result, 10 * MINUTE_IN_SECONDS);
        update_option(self::LAST_RESULT_OPTION, $result + array('at' => gmdate('c')), false);
        $referer = wp_get_referer();
        wp_safe_redirect($referer ? $referer : admin_url('admin.php?page=' . HealthPage::PAGE_SLUG));
        exit;
    }

    /** @return array{status:string, environment:string, country?:string, banks?:int, bank_list?:string, http_status?:int, correlation_id?:string} */
    public function test(Settings $settings): array
    {
        $environment = $settings->environment_name();
        $country = $settings->country();
        if ('' === $country) {
            return array('status' => self::NOT_CONFIGURED, 'environment' => $environment);
        }
        try {
            $banks = ( new Container($settings) )->checkouts()->banks($country);
            return array('status' => self::CONNECTED, 'environment' => $environment, 'country' => $country, 'banks' => count($banks), 'bank_list' => 'available');
        } catch (ConfigurationException $exception) {
            return array('status' => self::NOT_CONFIGURED, 'environment' => $environment);
        } catch (NelloPayApiException $exception) {
            $status = self::classify($exception);
            $result = array('status' => $status, 'environment' => $environment, 'country' => $country, 'http_status' => $exception->http_status, 'correlation_id' => $exception->correlation_id());
            if (self::CONNECTED === $status) {
                // The key was accepted; Nello Pay only has no bank list for this account or request.
                $result['bank_list'] = $exception->is_service_not_enabled() ? 'not_enabled' : 'unavailable';
            }
            return $result;
        } catch (NelloPayNetworkException $exception) {
            return array('status' => self::NETWORK_ERROR, 'environment' => $environment);
        } catch (NelloPayException $exception) {
            return array('status' => self::NELLOPAY_UNAVAILABLE, 'environment' => $environment, 'correlation_id' => $exception->correlation_id());
        }
    }

    public static function classify(NelloPayApiException $exception): string
    {
        return match (true) {
            $exception->is_authorization_failure() => self::INVALID_CREDENTIALS,
            429 === $exception->http_status => self::RATE_LIMITED,
            $exception->is_ambiguous() => self::NELLOPAY_UNAVAILABLE,
            // Any other answer comes from behind the key check: the bank list is not enabled for
            // the account, or Nello Pay has none for the request.
            default => self::CONNECTED,
        };
    }

    /** @param array<string, mixed> $result */
    public static function message(array $result): string
    {
        return match ((string) ($result['status'] ?? '')) {
            self::CONNECTED => in_array($result['bank_list'] ?? '', array('unavailable', 'not_enabled'), true)
                ? __('Connected to Nello Pay: the API key was accepted. (The optional bank list is not available for this account; it is not needed.)', 'buckmerce-nellopay')
                : sprintf(
                    /* translators: 1: two-letter country code, 2: number of banks */
                    __('Connected to Nello Pay. Banks available in %1$s: %2$d.', 'buckmerce-nellopay'),
                    preg_replace('/[^A-Z]/', '', (string) ($result['country'] ?? '')) ?? '',
                    (int) ($result['banks'] ?? 0)
                ),
            self::NOT_CONFIGURED => __('Configuration incomplete: enter the API key and select the market, save, then test again.', 'buckmerce-nellopay'),
            self::INVALID_CREDENTIALS => __('Nello Pay rejected the API key. Check that it is the key of the selected environment (Merchant Portal → Company settings → Integration).', 'buckmerce-nellopay'),
            self::RATE_LIMITED => __('Nello Pay rate-limited the check. Wait a minute and test again.', 'buckmerce-nellopay'),
            self::NELLOPAY_UNAVAILABLE => __('Nello Pay is temporarily unavailable or returned an unexpected response. Try again later; see status.neonomics.io.', 'buckmerce-nellopay'),
            self::NETWORK_ERROR => __('Nello Pay could not be reached from this server (network error). Check outbound HTTPS connectivity and firewall rules.', 'buckmerce-nellopay'),
            default => __('No connection test has been run.', 'buckmerce-nellopay'),
        };
    }
}
