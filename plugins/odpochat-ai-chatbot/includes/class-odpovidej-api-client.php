<?php

if (!defined('ABSPATH')) {
    exit;
}

class Odpovidej_Api_Client
{
    /**
     * Backend base URL - defaults to whichever brand's backend matches the
     * WordPress site's own language (Odpovidej_I18n), overridable via the
     * `odpovidej_api_base_url` filter (e.g. to point a staging site at a
     * dev backend without patching the plugin):
     * add_filter('odpovidej_api_base_url', fn() => 'https://dev.odpovidej.cz/api/plugin');
     */
    private function get_base_url(): string
    {
        return apply_filters('odpovidej_api_base_url', Odpovidej_I18n::api_base_url());
    }

    public function register(array $payload): array
    {
        return $this->request('POST', '/register', $payload);
    }

    public function login(array $payload): array
    {
        return $this->request('POST', '/login', $payload);
    }

    public function get_me(string $auth_token): array
    {
        return $this->request('GET', '/me', [], $auth_token);
    }

    public function get_settings(string $auth_token): array
    {
        return $this->request('GET', '/settings', [], $auth_token);
    }

    public function setup_basic(string $auth_token, array $payload): array
    {
        // Nette's default router only matches lowercase/dash action
        // segments and translates them to the camelCase action method
        // (setup-basic -> actionSetupBasic), same as the existing
        // /init/get-settings endpoint - a literal /setupBasic never
        // reaches PluginPresenter at all, it 404s into the admin router.
        return $this->request('POST', '/setup-basic', $payload, $auth_token);
    }

    public function setup_resources(string $auth_token, array $payload): array
    {
        return $this->request('POST', '/setup-resources', $payload, $auth_token);
    }

    public function get_plans(string $auth_token): array
    {
        // Display-only content (pricing copy/currency) follows the
        // WordPress site's own language, not the account's stored one -
        // see PluginPresenter::resolveDisplayLocale().
        return $this->request('GET', '/plans?lang=' . rawurlencode(Odpovidej_I18n::lang_code()), [], $auth_token);
    }

    public function get_overview(string $auth_token): array
    {
        return $this->request('GET', '/overview', [], $auth_token);
    }

    public function get_inbox(string $auth_token, int $limit = 30): array
    {
        return $this->request('GET', '/inbox?limit=' . $limit, [], $auth_token);
    }

    public function get_messages_timeline(string $auth_token, string $period): array
    {
        return $this->request('GET', '/messages-timeline?period=' . rawurlencode($period), [], $auth_token);
    }

    public function get_conversation(string $auth_token, int $id): array
    {
        return $this->request('GET', '/conversation?id=' . $id, [], $auth_token);
    }

    public function update_settings(string $auth_token, array $payload): array
    {
        return $this->request('POST', '/settings-update', $payload, $auth_token);
    }

    public function upload_icon(string $auth_token, string $image_base64): array
    {
        return $this->request('POST', '/upload-icon', ['imageBase64' => $image_base64], $auth_token);
    }

    public function add_resource(string $auth_token, array $payload): array
    {
        return $this->request('POST', '/resource-add', $payload, $auth_token);
    }

    public function delete_resource(string $auth_token, int $id): array
    {
        return $this->request('POST', '/resource-delete', ['id' => $id], $auth_token);
    }

    public function get_prompt_wizard_data(string $auth_token): array
    {
        return $this->request('GET', '/prompt-wizard-data?lang=' . rawurlencode(Odpovidej_I18n::lang_code()), [], $auth_token);
    }

    public function disconnect(string $auth_token): array
    {
        return $this->request('POST', '/disconnect', [], $auth_token);
    }

    /**
     * Fire-and-forget - tracking must never slow down or risk breaking the
     * actual action it's attached to (a page render, a settings save), so
     * this fires the request with `blocking => false` and doesn't wait for
     * or parse a response at all, unlike every other client method here.
     */
    public function track_event(string $auth_token, string $event, array $meta = []): void
    {
        if ($auth_token === '') {
            return;
        }

        $payload = ['event' => $event, 'source' => 'wp_plugin'];
        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        wp_remote_post($this->get_base_url() . '/track-event', [
            'headers' => [
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $auth_token,
            ],
            'body' => wp_json_encode($payload),
            'timeout' => 1,
            'blocking' => false,
        ]);
    }

    /**
     * Stripe-hosted Checkout - returns ['url' => 'https://checkout.stripe.com/...'].
     */
    public function create_checkout_session(string $auth_token, int $plan_id, string $return_url): array
    {
        return $this->request('POST', '/create-checkout-session', [
            'mode' => 'hosted',
            'planId' => $plan_id,
            'lang' => Odpovidej_I18n::lang_code(),
            'returnUrl' => $return_url,
        ], $auth_token);
    }

    /**
     * Activates the plan right after returning from Stripe Checkout (the
     * backend's Stripe webhook does the same in the background).
     */
    public function billing_sync(string $auth_token, string $session_id): array
    {
        return $this->request('POST', '/billing-sync', ['sessionId' => $session_id], $auth_token);
    }

    /**
     * Stripe customer portal (invoices, card, billing details) - returns ['url' => ...].
     */
    public function billing_portal(string $auth_token, string $return_url): array
    {
        return $this->request('POST', '/billing-portal', [
            'returnUrl' => $return_url,
            'lang' => Odpovidej_I18n::lang_code(),
        ], $auth_token);
    }

    /**
     * For a paying customer: what switching plans costs today. ['changeable' => false]
     * means a new checkout is needed instead.
     */
    public function change_plan_preview(string $auth_token, int $plan_id): array
    {
        return $this->request('POST', '/change-plan-preview', [
            'planId' => $plan_id,
            'lang' => Odpovidej_I18n::lang_code(),
        ], $auth_token);
    }

    /**
     * Prorated plan change - ['status' => 'changed'|'payment_required', 'url' => ...].
     */
    public function change_plan(string $auth_token, int $plan_id): array
    {
        return $this->request('POST', '/change-plan', [
            'planId' => $plan_id,
            'lang' => Odpovidej_I18n::lang_code(),
        ], $auth_token);
    }

    private function request(string $method, string $path, array $payload = [], string $auth_token = ''): array
    {
        $headers = [
            'Content-Type' => 'application/json',
        ];

        if ($auth_token !== '') {
            $headers['Authorization'] = 'Bearer ' . $auth_token;
        }

        $args = [
            'method' => $method,
            'headers' => $headers,
            'timeout' => 20,
        ];

        if ($method !== 'GET') {
            $args['body'] = wp_json_encode($payload);
        }

        $response = wp_remote_request($this->get_base_url() . $path, $args);
        if (is_wp_error($response)) {
            return [
                'ok' => false,
                'status' => 0,
                'error' => $response->get_error_message(),
                'data' => null,
            ];
        }

        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        $status = (int) ($body['status'] ?? wp_remote_retrieve_response_code($response));
        $data = $body['data'] ?? null;
        $error = $body['errorMsg'] ?? null;

        return [
            'ok' => $status >= 200 && $status < 300,
            'status' => $status,
            'error' => is_string($error) ? $error : null,
            'data' => is_array($data) ? $data : null,
        ];
    }
}
