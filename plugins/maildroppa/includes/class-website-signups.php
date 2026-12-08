<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if (! defined('ABSPATH')) { exit; }

final class Website_Signups
{
    private const REGISTRATION_LOCK_SECONDS = 5;
    private const PLACEMENT_NAME_MAX_UNITS = 255;
    private const STANDARD_FORM_NAME_MAX_UNITS = 80;
    public const OPTION_KEY = 'maildroppa_website_signups';

    public function __construct(private Settings $settings, private Api_Client $api, private Hosted_Signup_Forms $forms)
    {
    }

    public function register(callable $permission): void
    {
        add_action('rest_api_init', function () use ($permission): void {
            foreach (['website-signups' => ['GET', 'report'], 'website-signup-sources' => ['POST', 'sources'], 'standard-signup-form' => ['POST', 'standard_form']] as $path => $route) {
                register_rest_route('maildroppa/v1', '/' . $path, [
                    'methods' => $route[0], 'permission_callback' => $permission,
                    'callback' => function (WP_REST_Request $request) use ($route) {
                        try {
                            return $this->{$route[1]}($request);
                        } catch (\RuntimeException) {
                            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fixed diagnostic context, without form or account data.
                            error_log('Maildroppa website signup request failed during ' . $route[1] . '.');
                            return new WP_Error('maildroppa_website_registration', Translations::text('requestFailed'), ['status' => 503]);
                        }
                    },
                ]);
            }
        });
        add_action('admin_enqueue_scripts', static function (): void {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page selection.
            if ((! isset($_GET['page']) || ! is_string($_GET['page']) || sanitize_key(wp_unslash($_GET['page'])) !== 'maildroppa-forms')) return;
            wp_enqueue_script('maildroppa-website-signups', MAILDROPPA_PLUGIN_URL . 'assets/js/admin-website-signups.js', ['maildroppa-admin', 'wp-i18n'], MAILDROPPA_VERSION . '.' . filemtime(MAILDROPPA_PLUGIN_DIR . 'assets/js/admin-website-signups.js'), true);
            Translations::register_script('maildroppa-website-signups', 'assets/js/admin-website-signups.js');
        });
    }

    /** @return array<string,mixed> */
    private static function current(): array
    {
        $settings = new Settings();
        $stored = get_option(self::OPTION_KEY, []);
        return is_array($stored) && ($stored['account'] ?? '') === $settings->account_identity()
            && ($stored['api'] ?? '') === $settings->get_api_base_url() && ($stored['url'] ?? '') === home_url('/') ? $stored : [];
    }

    public static function placement(string $integration, string $key, ?string $formId): string
    {
        $stored = self::current();
        $placement = $stored['placements'][$integration . ':' . $key] ?? null;
        return $placement !== null && $placement['body']['formId'] === $formId ? $placement['id'] : '';
    }

    /** @return array<string,mixed> */
    private function state(): array
    {
        return self::current() ?: ['account' => $this->settings->account_identity(), 'api' => $this->settings->get_api_base_url(),
            'url' => home_url('/'), 'id' => wp_generate_uuid4(), 'placements' => [], 'standardForms' => []];
    }

    /** Only local option updates hold this lock. Remote registrations can run concurrently. */
    private function update_registration(?callable $change = null, ?string $siteId = null): array
    {
        global $wpdb;
        $lock = hash('sha256', DB_NAME . ':' . $wpdb->prefix . self::OPTION_KEY);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, self::REGISTRATION_LOCK_SECONDS)) !== 1) {
            throw new \RuntimeException('Maildroppa website registration is busy.');
        }
        try {
            wp_cache_delete(self::OPTION_KEY, 'options');
            wp_cache_delete('notoptions', 'options');
            $state = $this->state();
            if ($siteId !== null && $state['id'] !== $siteId) {
                throw new \RuntimeException('The Maildroppa website connection changed during registration.');
            }
            if ($change !== null) {
                $change($state);
            }
            if (! update_option(self::OPTION_KEY, $state, false) && get_option(self::OPTION_KEY) !== $state) {
                throw new \RuntimeException('Maildroppa website registration could not be stored.');
            }
            return $state;
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    public function sources(): WP_REST_Response|WP_Error
    {
        $state = $this->update_registration();
        $result = $this->api->register_website($state['id'], $state['url']);
        if (! $result['ok']) return $this->error($result);
        $placements = [];
        $forms = $this->forms->for_administration(true);
        if (! in_array($this->forms->cache_status()['state'], ['fresh', 'empty'], true)) {
            return new WP_Error('maildroppa_forms_unavailable', Translations::text('requestFailed'), ['status' => 502]);
        }
        foreach ($forms as $form) {
            if (! in_array($form['type'], ['INLINE', 'POPUP', 'SLIDER'], true)) continue;
            $placements['HOSTED:' . $form['id']] = ['formId' => $form['id'], 'integration' => 'HOSTED', 'name' => $form['name']];
        }
        foreach ((new WordPress_Signup_Forms())->all() as $form) {
            if (! in_array($form['maildroppaFormId'], array_column($forms, 'id'), true)) continue;
            $placements['NATIVE:' . $form['key']] = ['formId' => $form['maildroppaFormId'], 'integration' => 'NATIVE', 'name' => $form['name']];
        }
        foreach (get_posts(['post_type' => 'wpcf7_contact_form', 'posts_per_page' => -1, 'post_status' => 'any']) as $form) {
            $configuration = get_post_meta($form->ID, Contact_Form_Signups::META_KEY, true);
            if (! is_array($configuration) || ($configuration['accountIdentity'] ?? '') !== $state['account']
                || ($configuration['apiBaseUrl'] ?? '') !== $state['api'] || ($configuration['siteUrl'] ?? '') !== $state['url']) continue;
            $placements['CONTACT_FORM_7:' . $form->ID] = ['formId' => null, 'integration' => 'CONTACT_FORM_7', 'name' => $form->post_title];
        }
        foreach (get_posts(['post_type' => 'wpforms', 'posts_per_page' => -1, 'post_status' => 'publish']) as $form) {
            $configuration = get_post_meta($form->ID, WPForms_Signups::META_KEY, true);
            if (! is_array($configuration) || ! WPForms_Signups::still_enabled(['wpformsFormId' => $form->ID,
                'context' => WPForms_Signups::context($form->ID, $configuration)], $this->settings)) continue;
            $placements['WPFORMS:' . $form->ID] = ['formId' => null, 'integration' => 'WPFORMS', 'name' => $form->post_title];
        }
        $shopConfiguration = get_option(WooCommerce_Signups::OPTION_KEY, []);
        if (is_array($shopConfiguration) && $shopConfiguration !== []
            && $shopConfiguration['accountIdentity'] === $state['account']
            && $shopConfiguration['apiOrigin'] === $state['api']
            && $shopConfiguration['siteUrl'] === WooCommerce_Connection::site_url()
            && (new WooCommerce_Connection($this->settings))->ready()) {
            $placements['WOOCOMMERCE:checkout'] = ['formId' => null, 'integration' => 'WOOCOMMERCE', 'name' => 'WooCommerce Checkout'];
        }
        foreach ($placements as $key => $body) {
            $name = trim($body['name']);
            $body['name'] = self::name_within_limit($name === '' ? $key : $name, self::PLACEMENT_NAME_MAX_UNITS);
            $registration = $this->update_registration(static function (array &$registration) use ($key, $body): void {
                $entry = $registration['pendingPlacements'][$key] ?? $registration['placements'][$key] ?? null;
                if ($entry === null || $entry['body']['formId'] !== $body['formId']) {
                    $entry = ['id' => wp_generate_uuid4(), 'body' => $body];
                }
                $registration['pendingPlacements'][$key] = $entry;
            }, $state['id']);
            $entry = $registration['pendingPlacements'][$key];
            $result = $this->api->register_website_placement($state['id'], $entry['id'], $entry['body']);
            if (! $result['ok']) return $this->error($result);
            $this->update_registration(static function (array &$registration) use ($key, $entry): void {
                if (($registration['pendingPlacements'][$key] ?? null) === $entry) {
                    $registration['placements'][$key] = $entry;
                    unset($registration['pendingPlacements'][$key]);
                }
            }, $state['id']);
        }
        $this->update_registration(static function (array &$registration): void {
            $registration['registered'] = true;
        }, $state['id']);
        return new WP_REST_Response(['registered' => true, 'sourceCount' => count($placements)]);
    }

    public function report(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $state = self::current();
        if (empty($state['registered'])) return new WP_REST_Response(['registered' => false]);
        $days = (int) ($request['days'] ?? 7);
        $page = (int) ($request['page'] ?? 0);
        if (! in_array($days, [7, 30], true) || $page < 0) return new WP_Error('maildroppa_report_period', __('Choose 7 or 30 days.', 'maildroppa'), ['status' => 400]);
        $result = $this->api->website_signups($state['id'], $days, $page);
        if (! $result['ok']) return $this->error($result);
        $response = new WP_REST_Response(['registered' => true] + $result['data']);
        $response->header('Cache-Control', 'private, no-store');
        return $response;
    }

    public function standard_form(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $body = $request->get_json_params();
        $name = is_array($body) && is_string($body['name'] ?? null) ? trim($body['name']) : '';
        if ($name === '' || self::name_within_limit($name, self::STANDARD_FORM_NAME_MAX_UNITS) !== $name) {
            return new WP_Error('maildroppa_form_name', __('Enter a form name of up to 80 characters.', 'maildroppa'), ['status' => 400]);
        }
        $key = hash('sha256', $name);
        $state = $this->update_registration(static function (array &$registration) use ($key): void {
            $registration['standardForms'][$key] ??= wp_generate_uuid4();
        });
        $result = $this->api->create_standard_form($state['standardForms'][$key], $name);
        if (! $result['ok']) return $this->error($result);
        return new WP_REST_Response(['id' => $result['data']['id']]);
    }

    /** Java counts UTF-16 code units. Four-byte UTF-8 characters each occupy two units. */
    private static function name_within_limit(string $name, int $maxUnits): string
    {
        if (strlen($name) <= $maxUnits) return $name;
        $characters = preg_split('//u', $name, $maxUnits + 2, PREG_SPLIT_NO_EMPTY);
        if ($characters === false) throw new \RuntimeException('Invalid UTF-8 in WordPress signup name.');
        $units = 0;
        $bytes = 0;
        foreach ($characters as $character) {
            $units += strlen($character) === 4 ? 2 : 1;
            if ($units > $maxUnits) break;
            $bytes += strlen($character);
        }
        return substr($name, 0, $bytes);
    }

    /** @param array<string,mixed> $result */
    private function error(array $result): WP_Error
    {
        return new WP_Error('maildroppa_website_request', $result['error']['message'], ['status' => $result['status'] >= 400 ? $result['status'] : 502]);
    }
}
