<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class Rest_Controller
{
    private const TEXT_MAX_LENGTH = 255;

    private const LONG_TEXT_MAX_LENGTH = 16000;

    private Api_Client $apiClient;

    private Settings $settings;

    private Subscriber_Report $subscriberReport;

    private Hosted_Signup_Forms $hostedSignupForms;

    private WordPress_Signup_Forms $wordpressSignupForms;

    public function __construct(
        Api_Client $apiClient,
        Settings $settings,
        Subscriber_Report $subscriberReport,
        Hosted_Signup_Forms $hostedSignupForms,
        WordPress_Signup_Forms $wordpressSignupForms
    )
    {
        $this->apiClient           = $apiClient;
        $this->settings            = $settings;
        $this->subscriberReport    = $subscriberReport;
        $this->hostedSignupForms   = $hostedSignupForms;
        $this->wordpressSignupForms = $wordpressSignupForms;
    }

    public function register(): void
    {
        add_action('rest_api_init', [$this, 'register_routes']);
    }

    public function register_routes(): void
    {
        // WordPress matches the first route for the method. Named reports precede routes with an ID.
        foreach (['/account/profile' => 'account_profile', '/tags/subscriber-counts' => 'tag_counts',
            '/segments/subscriber-counts' => 'segment_counts', '/reports/forms' => 'form_report',
            '/rss-newsletters/attention' => 'rss_attention'] as $route => $callback) {
            register_rest_route('maildroppa/v1', $route, [
                'methods' => 'GET', 'callback' => [$this, $callback], 'permission_callback' => [$this, 'can_manage'],
            ]);
        }

        register_rest_route('maildroppa/v1', '/reports/subscribers', [
            'methods'             => 'GET',
            'callback'            => [$this, 'subscriber_report'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/connection-test', [
            'methods'             => 'GET',
            'callback'            => [$this, 'connection_test'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/profile/api-key-check', [
            'methods'             => 'POST',
            'callback'            => [$this, 'profile_api_key_check'],
            'permission_callback' => [$this, 'can_configure'],
        ]);

        register_rest_route('maildroppa/v1', '/profile/api-key-connect', [
            'methods'             => 'POST',
            'callback'            => [$this, 'profile_api_key_connect'],
            'permission_callback' => [$this, 'can_configure'],
        ]);

        register_rest_route('maildroppa/v1', '/profile/encryption-reset', [
            'methods'             => 'POST',
            'callback'            => [$this, 'profile_encryption_reset'],
            'permission_callback' => [$this, 'can_configure'],
        ]);

        register_rest_route('maildroppa/v1', '/profile/local-account-data-reset', [
            'methods'             => 'POST',
            'callback'            => [$this, 'profile_local_account_data_reset'],
            'permission_callback' => [$this, 'can_configure'],
        ]);

        register_rest_route('maildroppa/v1', '/profile/api-key-reset', [
            'methods'             => 'POST',
            'callback'            => [$this, 'profile_api_key_reset'],
            'permission_callback' => [$this, 'can_configure'],
        ]);

        register_rest_route('maildroppa/v1', '/signup-forms', [
            'methods'             => 'GET',
            'callback'            => [$this, 'signup_forms_get'],
            'permission_callback' => [$this, 'can_edit_posts'],
        ]);

        register_rest_route('maildroppa/v1', '/wordpress-signup-forms', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'wordpress_signup_forms_list'],
                'permission_callback' => [$this, 'can_edit_posts'],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'wordpress_signup_forms_create'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        register_rest_route('maildroppa/v1', '/wordpress-signup-forms/maildroppa-form/(?P<form_id>[^/]+)', [
            'methods'             => 'GET',
            'callback'            => [$this, 'wordpress_signup_forms_maildroppa_form'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/wordpress-signup-forms/(?P<key>[^/]+)', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'wordpress_signup_forms_get'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => 'PUT',
                'callback'            => [$this, 'wordpress_signup_forms_update'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [$this, 'wordpress_signup_forms_delete'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        register_rest_route('maildroppa/v1', '/subscribers', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'subscribers_list'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'subscribers_create'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        register_rest_route('maildroppa/v1', '/subscribers/batch/(?P<action>add-tags|remove-tags|delete)', [
            'methods' => 'POST',
            'callback' => [$this, 'subscribers_batch'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/subscribers/count', [
            'methods'             => 'GET',
            'callback'            => [$this, 'subscribers_count'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/subscribers/filtered', [
            'methods'             => 'POST',
            'callback'            => [$this, 'subscribers_filtered'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/subscribers/filtered-count', [
            'methods'             => 'POST',
            'callback'            => [$this, 'subscribers_filtered_count'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/subscribers/(?P<id>[^/]+)', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'subscribers_get'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [$this, 'subscribers_delete'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        register_rest_route('maildroppa/v1', '/subscribers/(?P<id>[^/]+)/data', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'subscriber_data_get'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => 'PUT',
                'callback'            => [$this, 'subscriber_data_replace'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        register_rest_route('maildroppa/v1', '/subscribers/(?P<id>[^/]+)/activity', [
            'methods'             => 'GET',
            'callback'            => [$this, 'subscriber_activity_get'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/fields', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'fields_list'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'fields_create'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        register_rest_route('maildroppa/v1', '/fields/(?P<id>[^/]+)', [
            [
                'methods'             => 'PUT',
                'callback'            => [$this, 'fields_update'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [$this, 'fields_archive'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        register_rest_route('maildroppa/v1', '/fields/(?P<id>[^/]+)/restore', [
            'methods'             => 'POST',
            'callback'            => [$this, 'fields_restore'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/tags', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'tags_list'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'tags_create'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        register_rest_route('maildroppa/v1', '/tags/(?P<id>[^/]+)', [
            'methods'             => 'PUT',
            'callback'            => [$this, 'tags_update'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/tags/(?P<id>[^/]+)/archive', [
            'methods'             => 'POST',
            'callback'            => [$this, 'tags_archive'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/tags/(?P<id>[^/]+)/restore', [
            'methods'             => 'POST',
            'callback'            => [$this, 'tags_restore'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/segments', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'segments_list'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'segments_create'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        register_rest_route('maildroppa/v1', '/segments/(?P<id>[^/]+)', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'segments_get'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => 'PUT',
                'callback'            => [$this, 'segments_update'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [$this, 'segments_delete'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        register_rest_route('maildroppa/v1', '/rss-newsletters/sender-profiles', [
            'methods'             => 'GET',
            'callback'            => [$this, 'rss_newsletter_sender_profiles'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/rss-newsletters/preview', [
            'methods'             => 'POST',
            'callback'            => [$this, 'rss_newsletter_preview'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/rss-newsletters', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'rss_newsletters_list'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'rss_newsletters_create'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        register_rest_route('maildroppa/v1', '/rss-newsletters/(?P<id>[^/]+)', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'rss_newsletters_get'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => 'PUT',
                'callback'            => [$this, 'rss_newsletters_update'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [$this, 'rss_newsletters_archive'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        register_rest_route('maildroppa/v1', '/rss-newsletters/(?P<id>[^/]+)/activate', [
            'methods'             => 'POST',
            'callback'            => [$this, 'rss_newsletters_activate'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/rss-newsletters/(?P<id>[^/]+)/issues/(?P<issueId>[^/]+)/preview', [
            'methods' => 'GET', 'callback' => [$this, 'rss_issue_preview'], 'permission_callback' => [$this, 'can_manage'],
        ]);
        register_rest_route('maildroppa/v1', '/subscribers/opt-in', [
            'methods' => 'POST', 'callback' => [$this, 'subscriber_opt_in'], 'permission_callback' => [$this, 'can_manage'],
        ]);
        register_rest_route('maildroppa/v1', '/signup-forms/(?P<id>[^/]+)/preview', [
            'methods' => 'GET', 'callback' => [$this, 'hosted_form_preview'], 'permission_callback' => [$this, 'can_manage'],
        ]);
        register_rest_route('maildroppa/v1', '/wordpress-signup-forms/preview', [
            'methods' => 'POST', 'callback' => [$this, 'native_form_preview'], 'permission_callback' => [$this, 'can_manage'],
        ]);
        register_rest_route('maildroppa/v1', '/profile-preferences', [
            'methods' => 'PUT', 'callback' => [$this, 'profile_preferences'], 'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/rss-newsletters/(?P<id>[^/]+)/restore', [
            'methods'             => 'POST',
            'callback'            => [$this, 'rss_newsletters_restore'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/rss-newsletters/(?P<id>[^/]+)/pause', [
            'methods'             => 'POST',
            'callback'            => [$this, 'rss_newsletters_pause'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/rss-newsletters/(?P<id>[^/]+)/resume', [
            'methods'             => 'POST',
            'callback'            => [$this, 'rss_newsletters_resume'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/rss-newsletters/(?P<id>[^/]+)/check-now', [
            'methods'             => 'POST',
            'callback'            => [$this, 'rss_newsletters_check_now'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/rss-newsletters/(?P<id>[^/]+)/test-email', [
            'methods'             => 'POST',
            'callback'            => [$this, 'rss_newsletters_test_email'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/rss-newsletters/(?P<id>[^/]+)/checks', [
            'methods'             => 'GET',
            'callback'            => [$this, 'rss_newsletter_checks'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/rss-newsletters/(?P<id>[^/]+)/issues', [
            'methods'             => 'GET',
            'callback'            => [$this, 'rss_newsletter_issues'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/rss-newsletters/(?P<id>[^/]+)/issues/(?P<issue_id>[^/]+)/release', [
            'methods'             => 'POST',
            'callback'            => [$this, 'rss_newsletter_issue_release'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/rss-newsletters/(?P<id>[^/]+)/issues/(?P<issue_id>[^/]+)/cancel', [
            'methods'             => 'POST',
            'callback'            => [$this, 'rss_newsletter_issue_cancel'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/topics', [
            'methods'             => 'GET',
            'callback'            => [$this, 'topics_list'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        register_rest_route('maildroppa/v1', '/subscribers/(?P<subscriber_id>[^/]+)/field-values/(?P<field_id>[^/]+)', [
            [
                'methods'             => 'PUT',
                'callback'            => [$this, 'subscriber_field_value_replace'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [$this, 'subscriber_field_value_clear'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        register_rest_route('maildroppa/v1', '/subscribers/by-email/(?P<email>[^/]+)/field-values/(?P<field_id>[^/]+)', [
            [
                'methods'             => 'PUT',
                'callback'            => [$this, 'subscriber_field_value_replace_by_email'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [$this, 'subscriber_field_value_clear_by_email'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        register_rest_route('maildroppa/v1', '/subscribers/(?P<subscriber_id>[^/]+)/tags/(?P<tag_id>[^/]+)', [
            [
                'methods'             => 'PUT',
                'callback'            => [$this, 'subscriber_tag_assign'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => 'DELETE',
                'callback'            => [$this, 'subscriber_tag_remove'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        register_rest_route('maildroppa/v1', '/support', [
            'methods'             => 'POST',
            'callback'            => [$this, 'support_send'],
            'permission_callback' => [$this, 'can_configure'],
        ]);

        register_rest_route('maildroppa/v1', '/global-forms', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'global_forms_get'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => 'PUT',
                'callback'            => [$this, 'global_forms_save'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);
    }

    /**
     * @return true|WP_Error
     */
    public function can_manage(?WP_REST_Request $request = null)
    {
        $configurationPermission = $this->can_configure($request);

        if ($configurationPermission !== true) {
            return $configurationPermission;
        }

        if ($request instanceof WP_REST_Request) {
            foreach ($request->get_url_params() as $name => $value) {
                if (in_array($name, ['id', 'subscriber_id', 'field_id', 'tag_id', 'issueId', 'issue_id'], true)
                    && (! is_string($value) || ! $this->is_maildroppa_uuid($value))) {
                    return new WP_Error('maildroppa_request_invalid', 'Resource identifier must be a UUID.', ['status' => 400]);
                }
            }
        }
        if (! $this->settings->has_valid_api_key()) {
            return new WP_Error(
                'maildroppa_api_key_not_validated',
                Translations::text('apiKeyNotValidated'),
                ['status' => 401]
            );
        }

        return true;
    }

    /**
     * @return true|WP_Error
     */
    public function can_configure(?WP_REST_Request $request = null)
    {
        if (! current_user_can('manage_options')) {
            return new WP_Error('maildroppa_forbidden', Translations::text('missingCapability'), ['status' => 403]);
        }

        if ($request instanceof WP_REST_Request) {
            $nonce = $this->request_nonce($request);

            if ($nonce === '' || ! wp_verify_nonce($nonce, 'wp_rest')) {
                return new WP_Error('maildroppa_nonce_invalid', Translations::text('invalidRestNonce'), ['status' => 403]);
            }
        }

        return true;
    }

    /**
     * @return true|WP_Error
     */
    public function can_edit_posts(?WP_REST_Request $request = null)
    {
        if (! current_user_can('edit_posts')) {
            return new WP_Error('maildroppa_forbidden', Translations::text('missingCapability'), ['status' => 403]);
        }

        if ($request instanceof WP_REST_Request) {
            $nonce = $this->request_nonce($request);

            if ($nonce === '' || ! wp_verify_nonce($nonce, 'wp_rest')) {
                return new WP_Error('maildroppa_nonce_invalid', Translations::text('invalidRestNonce'), ['status' => 403]);
            }
        }

        if ($request instanceof WP_REST_Request) {
            foreach ($request->get_url_params() as $name => $value) {
                if (in_array($name, ['id', 'subscriber_id', 'field_id', 'tag_id', 'issueId', 'issue_id'], true)
                    && (! is_string($value) || ! $this->is_maildroppa_uuid($value))) {
                    return new WP_Error('maildroppa_request_invalid', 'Resource identifier must be a UUID.', ['status' => 400]);
                }
            }
        }
        if (! $this->settings->has_valid_api_key()) {
            return new WP_Error(
                'maildroppa_api_key_not_validated',
                Translations::text('apiKeyNotValidated'),
                ['status' => 401]
            );
        }

        return true;
    }

    /** @return WP_REST_Response|WP_Error */
    public function subscriber_report()
    {
        try {
            $response = $this->as_rest_response($this->subscriberReport->last_thirty_days());
            if ($response instanceof WP_REST_Response) {
                $response->header('Cache-Control', 'private, no-store');
            }
            return $response;
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_report_contract_invalid', Translations::text('requestFailed'), ['status' => 502]);
        }
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function connection_test(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->connection_test());
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function profile_api_key_check(WP_REST_Request $request)
    {
        $apiKey = $this->candidate_api_key($request);

        if ($apiKey instanceof WP_Error) {
            return $apiKey;
        }

        $result = $this->apiClient->connection_test_with_api_key($apiKey);

        if (empty($result['ok'])) {
            return $this->as_rest_response($result);
        }

        return new WP_REST_Response($result['data'], (int) $result['status']);
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function profile_api_key_connect(WP_REST_Request $request)
    {
        $apiKey = $this->candidate_api_key($request);

        if ($apiKey instanceof WP_Error) {
            return $apiKey;
        }

        $result = $this->settings->connect_api_key($apiKey);

        if (empty($result['ok'])) {
            return $this->as_rest_response($result);
        }

        $setupState = get_option('maildroppa_setup_state', []);
        if (($setupState['accountIdentity'] ?? '') !== $this->settings->account_identity()
            && $this->settings->get_global_form_ids() === [] && get_option(WordPress_Signup_Forms::OPTION_KEY, []) === []) {
            update_option('maildroppa_setup_state', ['accountIdentity' => $this->settings->account_identity(), 'step' => 'form', 'completedAt' => ''], false);
        }
        return new WP_REST_Response([
            'apiKeyConnected' => true,
        ], 200);
    }

    /** @return WP_REST_Response|WP_Error */
    public function profile_encryption_reset(WP_REST_Request $request)
    {
        $payload = $this->request_body($request);
        if (($payload['confirmed'] ?? false) !== true) {
            return new WP_Error('maildroppa_encryption_confirmation_required',
                __('Confirm that the stored API key will be removed before resetting encryption.', 'maildroppa'), ['status' => 400]);
        }
        try {
            $this->settings->reset_damaged_encryption_key();
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_encryption_reset_blocked', $exception->getMessage(), ['status' => 409]);
        } catch (\RuntimeException $exception) {
            return new WP_Error('maildroppa_encryption_reset_failed', $exception->getMessage(), ['status' => 500]);
        }
        return new WP_REST_Response(['reset' => true], 200);
    }

    /**
     * Lets a site whose previous Maildroppa account is no longer reachable remove that account's local data,
     * so a different account can be connected. Nothing is revoked remotely.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function profile_local_account_data_reset(WP_REST_Request $request)
    {
        if (($this->request_body($request)['confirmed'] ?? false) !== true) {
            return new WP_Error(
                'maildroppa_local_reset_confirmation_required',
                __('Confirm that the previous account data will be removed from this site.', 'maildroppa'),
                ['status' => 400]
            );
        }

        if ($this->settings->has_valid_api_key()) {
            return new WP_Error(
                'maildroppa_local_reset_connected',
                __('Disconnect the current API key before removing local account data.', 'maildroppa'),
                ['status' => 409]
            );
        }

        return new WP_REST_Response(['removed' => $this->settings->discard_local_account_data()], 200);
    }

    /**
     * @return WP_REST_Response
     */
    public function profile_api_key_reset(WP_REST_Request $request): WP_REST_Response
    {
        unset($request);

        $this->settings->clear_api_key();

        return new WP_REST_Response([
            'apiKeyCleared' => true,
        ], 200);
    }

    /**
     * @return string|WP_Error
     */
    private function candidate_api_key(WP_REST_Request $request)
    {
        $body = $this->request_body($request);

        if (! array_key_exists('apiKey', $body) || $body['apiKey'] === '') {
            return new WP_Error('maildroppa_api_key_required', Translations::text('apiKeyRequired'), ['status' => 400]);
        }

        if (! is_string($body['apiKey'])) {
            return new WP_Error(
                'maildroppa_api_key_invalid_type',
                __('API key must be a string.', 'maildroppa'),
                ['status' => 400]
            );
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $body['apiKey']) === 1) {
            return new WP_Error('maildroppa_api_key_invalid', __('API key must not contain control characters.', 'maildroppa'), ['status' => 400]);
        }

        return $body['apiKey'];
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function signup_forms_get(WP_REST_Request $request)
    {
        try {
            $forms = $this->hostedSignupForms->for_administration($request->get_param('force') === '1');
            $cacheStatus = $this->hostedSignupForms->cache_status();
        } catch (\UnexpectedValueException $exception) {
            return $this->hosted_signup_form_contract_error();
        }

        if (($forms === [] && $cacheStatus['state'] === 'error')
            || ($request->get_param('force') === '1' && $cacheStatus['lastStatus'] > 0)) {
            return new WP_Error(
                'maildroppa_hosted_signup_forms_unavailable',
                Translations::text('requestFailed'),
                [
                    'status'    => $cacheStatus['lastStatus'] > 0 ? $cacheStatus['lastStatus'] : 503,
                    'cache'     => $cacheStatus,
                    'errorType' => 'transport',
                ]
            );
        }

        return new WP_REST_Response([
            'forms' => $forms,
            'cache' => $cacheStatus,
        ], 200);
    }

    /**
     * @return WP_REST_Response
     */
    public function wordpress_signup_forms_list(WP_REST_Request $request): WP_REST_Response
    {
        unset($request);

        return new WP_REST_Response([
            'forms' => $this->wordpressSignupForms->all(),
            'damagedForms' => $this->wordpressSignupForms->damaged(),
        ], 200);
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function wordpress_signup_forms_maildroppa_form(WP_REST_Request $request)
    {
        $nativeFormKey = $request->get_param('nativeFormKey') ?? '';
        if (! is_string($nativeFormKey)) {
            return new WP_Error('maildroppa_request_invalid', 'nativeFormKey must be a string.', ['status' => 400]);
        }
        $nativeFormKey = sanitize_key($nativeFormKey);
        $maildroppaFormId = sanitize_text_field($request->get_url_params()['form_id']);

        try {
            $maildroppaForm = $this->hostedSignupForms->find($maildroppaFormId);
        } catch (\UnexpectedValueException $exception) {
            return $this->hosted_signup_form_contract_error();
        }

        $publicForm = $this->load_wordpress_signup_maildroppa_form($maildroppaFormId);

        if ($publicForm instanceof WP_Error) {
            return $publicForm;
        }

        $nativeForm = $nativeFormKey !== '' ? $this->wordpressSignupForms->get($nativeFormKey) : null;
        $requiresReview = $nativeForm !== null
            && $nativeForm['maildroppaFormId'] === $maildroppaFormId
            && Native_Signup_Form_Contract::requires_review($nativeForm, $publicForm);

        return new WP_REST_Response([
            'id'             => $maildroppaFormId,
            'name'           => $maildroppaForm !== null ? $maildroppaForm['name'] : '',
            'type'           => $publicForm['type'],
            'fields'         => $publicForm['fields'],
            'requiresReview' => $requiresReview,
        ], 200);
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function wordpress_signup_forms_get(WP_REST_Request $request)
    {
        $form = $this->wordpressSignupForms->get($request->get_url_params()['key']);

        if ($form === null) {
            return new WP_Error('maildroppa_wordpress_signup_form_missing', Translations::text('wordpressSignupFormMissing'), ['status' => 404]);
        }

        return new WP_REST_Response($form, 200);
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function wordpress_signup_forms_create(WP_REST_Request $request)
    {
        return $this->save_wordpress_signup_form($this->request_body($request), '');
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function wordpress_signup_forms_update(WP_REST_Request $request)
    {
        $key = sanitize_key($request->get_url_params()['key']);

        if ($this->wordpressSignupForms->get($key) === null) {
            return new WP_Error('maildroppa_wordpress_signup_form_missing', Translations::text('wordpressSignupFormMissing'), ['status' => 404]);
        }

        return $this->save_wordpress_signup_form($this->request_body($request), $key);
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function wordpress_signup_forms_delete(WP_REST_Request $request)
    {
        $key = sanitize_key($request->get_url_params()['key']);

        if (! $this->wordpressSignupForms->delete($key)) {
            return new WP_Error('maildroppa_wordpress_signup_form_missing', Translations::text('wordpressSignupFormMissing'), ['status' => 404]);
        }

        return new WP_REST_Response([
            'deleted' => true,
        ], 200);
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function subscribers_batch(WP_REST_Request $request)
    {
        try {
            $action = $request->get_url_params()['action'];
            $payload = $this->request_body($request);
            $this->require_exact_payload_keys($payload, $action === 'delete' ? ['subscriberIds'] : ['subscriberIds', 'tagIds'], 'Subscriber batch');
            foreach ($payload as $values) {
                if (! is_array($values) || ! \array_is_list($values) || $values === []) {
                    throw new \UnexpectedValueException('Select at least one subscriber and, for tag actions, at least one tag.');
                }
            }
            $subscriberIds = array_values(array_unique($this->sanitize_uuid_list($payload['subscriberIds'])));
            $tagIds = $action === 'delete' ? [] : array_values(array_unique($this->sanitize_uuid_list($payload['tagIds'])));
            return $this->as_rest_response($this->apiClient->subscribers_batch($action, $subscriberIds, $tagIds));
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_request_invalid', $exception->getMessage(), ['status' => 400]);
        }
    }

    /** @return WP_REST_Response|WP_Error */
    public function subscribers_list(WP_REST_Request $request)
    {
        try {
            return $this->as_rest_response(
                $this->apiClient->get_subscribers($this->subscriber_query($request, true))
            );
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_request_invalid', $exception->getMessage(), ['status' => 400]);
        }
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function subscribers_count(WP_REST_Request $request)
    {
        try {
            return $this->as_rest_response(
                $this->apiClient->get_subscribers_count($this->subscriber_query($request, false))
            );
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_request_invalid', $exception->getMessage(), ['status' => 400]);
        }
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function subscribers_filtered(WP_REST_Request $request)
    {
        try {
            return $this->as_rest_response(
                $this->apiClient->get_filtered_subscribers(
                    $this->sanitize_filter_expression_payload($this->request_body($request)),
                    $this->subscriber_query($request, true)
                )
            );
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_request_invalid', $exception->getMessage(), ['status' => 400]);
        }
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function subscribers_filtered_count(WP_REST_Request $request)
    {
        try {
            return $this->as_rest_response(
                $this->apiClient->get_filtered_subscribers_count(
                    $this->sanitize_filter_expression_payload($this->request_body($request)),
                    $this->subscriber_query($request, false)
                )
            );
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_request_invalid', $exception->getMessage(), ['status' => 400]);
        }
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function subscribers_create(WP_REST_Request $request)
    {
        try {
            $body = $this->request_body($request);
            if (($body['consentConfirmed'] ?? false) !== true) {
                return new WP_Error('maildroppa_consent_required', __('Confirm that this person agreed to receive your emails.', 'maildroppa'), ['status' => 400]);
            }
            unset($body['consentConfirmed']);
            $payload = $this->sanitize_subscriber_data_payload($body, false);
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_subscriber_contract_invalid', $exception->getMessage(), ['status' => 400]);
        }

        return $this->as_rest_response($this->apiClient->create_subscriber($payload));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function subscribers_get(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->get_subscriber((string) $request->get_url_params()['id']));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function subscriber_data_get(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->get_subscriber_data((string) $request->get_url_params()['id']));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function subscriber_activity_get(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->get_subscriber_activity((string) $request->get_url_params()['id']));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function subscriber_data_replace(WP_REST_Request $request)
    {
        $etag = trim((string) $request->get_header('If-Match'));

        if ($etag === '') {
            return new WP_Error('maildroppa_subscriber_etag_required', 'If-Match is required.', ['status' => 428]);
        }

        try {
            $payload = $this->sanitize_subscriber_data_payload($this->request_body($request), true);
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_subscriber_contract_invalid', $exception->getMessage(), ['status' => 400]);
        }

        return $this->as_rest_response($this->apiClient->replace_subscriber_data((string) $request->get_url_params()['id'], $etag, $payload));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function subscribers_delete(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->delete_subscriber((string) $request->get_url_params()['id']));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function fields_list(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->get_fields());
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function fields_create(WP_REST_Request $request)
    {
        try {
            $payload = $this->sanitize_field_create_payload($this->request_body($request));
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_field_contract_invalid', $exception->getMessage(), ['status' => 400]);
        }

        return $this->as_rest_response($this->apiClient->create_field($payload));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function fields_update(WP_REST_Request $request)
    {
        try {
            $payload = $this->sanitize_field_update_payload($this->request_body($request));
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_field_contract_invalid', $exception->getMessage(), ['status' => 400]);
        }

        return $this->as_rest_response($this->apiClient->update_field((string) $request->get_url_params()['id'], $payload));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function fields_archive(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->archive_field((string) $request->get_url_params()['id']));
    }

    /** @return WP_REST_Response|WP_Error */
    public function fields_restore(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->restore_field((string) $request->get_url_params()['id']));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function tags_list(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->get_tags());
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function tags_create(WP_REST_Request $request)
    {
        try {
            return $this->as_rest_response($this->apiClient->create_tag($this->sanitize_tag_name_payload($this->request_body($request))));
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_request_invalid', $exception->getMessage(), ['status' => 400]);
        }
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function tags_update(WP_REST_Request $request)
    {
        try {
            return $this->as_rest_response(
                $this->apiClient->update_tag((string) $request->get_url_params()['id'], $this->sanitize_tag_name_payload($this->request_body($request)))
            );
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_request_invalid', $exception->getMessage(), ['status' => 400]);
        }
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function tags_archive(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->archive_tag((string) $request->get_url_params()['id']));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function tags_restore(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->restore_tag((string) $request->get_url_params()['id']));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function segments_list(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->get_segments());
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function segments_get(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->get_segment((string) $request->get_url_params()['id']));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function segments_create(WP_REST_Request $request)
    {
        try {
            return $this->as_rest_response(
                $this->apiClient->create_segment($this->sanitize_segment_payload($this->request_body($request)))
            );
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_request_invalid', $exception->getMessage(), ['status' => 400]);
        }
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function segments_update(WP_REST_Request $request)
    {
        try {
            return $this->as_rest_response(
                $this->apiClient->update_segment(
                    (string) $request->get_url_params()['id'],
                    $this->sanitize_segment_payload($this->request_body($request))
                )
            );
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_request_invalid', $exception->getMessage(), ['status' => 400]);
        }
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function segments_delete(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->delete_segment((string) $request->get_url_params()['id']));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function rss_newsletter_sender_profiles(WP_REST_Request $request)
    {
        unset($request);

        return $this->as_rest_response($this->apiClient->get_rss_newsletter_sender_profiles());
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function topics_list(WP_REST_Request $request)
    {
        unset($request);

        return $this->as_rest_response($this->apiClient->get_topics());
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function rss_newsletter_preview(WP_REST_Request $request)
    {
        try {
            $payload = $this->sanitize_rss_newsletter_preview_payload($this->request_body($request));
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_rss_newsletter_contract_invalid', $exception->getMessage(), ['status' => 400]);
        }

        return $this->as_rest_response($this->apiClient->preview_rss_newsletter($payload));
    }

    public function hosted_form_preview(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->as_rest_response($this->apiClient->get_form_preview((string) $request->get_url_params()['id']));
    }

    public function native_form_preview(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->save_wordpress_signup_form($this->request_body($request), '', true);
    }

    public function account_profile(): WP_REST_Response|WP_Error
    {
        $key = 'maildroppa_account_profile_' . hash('sha256', $this->settings->get_api_key() . $this->settings->get_api_base_url());
        $cached = get_transient($key);
        if ($cached !== false) {
            return new WP_REST_Response($cached, 200);
        }
        $result = $this->apiClient->get_account_profile();
        if ($result['ok']) {
            set_transient($key, $result['data'], 5 * MINUTE_IN_SECONDS);
        }
        return $this->as_rest_response($result);
    }

    public function tag_counts(): WP_REST_Response|WP_Error
    {
        return $this->as_rest_response($this->apiClient->get_tag_counts());
    }

    public function segment_counts(): WP_REST_Response|WP_Error
    {
        return $this->as_rest_response($this->apiClient->get_segment_counts());
    }

    public function rss_attention(): WP_REST_Response|WP_Error
    {
        return $this->as_rest_response($this->apiClient->get_rss_attention());
    }

    public function rss_issue_preview(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->as_rest_response($this->apiClient->get_rss_issue_preview((string) $request->get_url_params()['id'], (string) $request->get_url_params()['issueId']));
    }

    public function profile_preferences(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $body = $this->request_body($request);
        if (! isset($body['hideEmptyFields']) || ! is_bool($body['hideEmptyFields'])) {
            return new WP_Error('maildroppa_request_invalid', 'hideEmptyFields must be boolean.', ['status' => 400]);
        }
        update_user_meta(get_current_user_id(), 'maildroppa_hide_empty_fields', $body['hideEmptyFields']);
        return new WP_REST_Response(['hideEmptyFields' => $body['hideEmptyFields']], 200);
    }

    public function form_report(): WP_REST_Response|WP_Error
    {
        $today = current_datetime();
        $query = ['fromDate' => $today->modify('-29 days')->format('Y-m-d'), 'toDate' => $today->format('Y-m-d'), 'interval' => 'DAY'];
        $key = 'maildroppa_forms_report_' . hash('sha256', wp_json_encode([$this->settings->account_identity(), $this->settings->get_api_key(), $this->settings->get_api_base_url(), $query]));
        $cached = get_transient($key);
        if ($cached !== false) {
            return new WP_REST_Response($cached, 200);
        }
        $result = $this->apiClient->get_form_report($query);
        if (! $result['ok']) {
            return $this->as_rest_response($result);
        }
        $data = $result['data'];
        if (! is_array($data) || ! isset($data['formReports'], $data['reportPeriod']) || ! is_array($data['formReports'])) {
            return new WP_Error('maildroppa_response_invalid', 'Invalid form report.', ['status' => 502]);
        }
        $data['fetchedAtUtc'] = gmdate('c');
        set_transient($key, $data, 5 * MINUTE_IN_SECONDS);
        return new WP_REST_Response($data, 200);
    }

    public function subscriber_opt_in(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $body = $this->request_body($request);
        if (($body['consentConfirmed'] ?? false) !== true) {
            return new WP_Error('maildroppa_consent_required', __('Confirm that this person agreed to receive your emails.', 'maildroppa'), ['status' => 400]);
        }
        unset($body['consentConfirmed']);
        try {
            $payload = $this->sanitize_subscriber_data_payload($body, false);
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_request_invalid', $exception->getMessage(), ['status' => 400]);
        }
        unset($payload['subscriberStatus']);
        $payload['gdprAgreement'] = __('This person agreed to receive emails from this sender.', 'maildroppa');
        $payload['consentSource'] = 'WordPress admin ' . get_current_user_id() . ' at ' . gmdate('c');
        return $this->as_rest_response($this->apiClient->subscriber_opt_in($payload));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function rss_newsletters_list(WP_REST_Request $request)
    {
        $archived = $request->get_param('archived');
        if ($archived !== null && ! in_array($archived, ['true', 'false'], true)) {
            return new WP_Error('maildroppa_request_invalid', 'archived must be true or false.', ['status' => 400]);
        }
        return $this->as_rest_response($this->apiClient->get_rss_newsletters($archived === 'true'));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function rss_newsletters_get(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->get_rss_newsletter($this->rss_newsletter_id($request)));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function rss_newsletters_create(WP_REST_Request $request)
    {
        try {
            $payload = $this->sanitize_rss_newsletter_payload($this->request_body($request), null);
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_rss_newsletter_contract_invalid', $exception->getMessage(), ['status' => 400]);
        }

        return $this->as_rest_response($this->apiClient->create_rss_newsletter($payload));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function rss_newsletters_update(WP_REST_Request $request)
    {
        $newsletterId = $this->rss_newsletter_id($request);

        try {
            $requestPayload = $this->request_body($request);
            if (($requestPayload['id'] ?? null) !== $newsletterId) {
                throw new \UnexpectedValueException('RSS newsletter id does not match the request target.');
            }
            $etag = trim((string) $request->get_header('If-Match'));
            if ($etag === '') {
                return new WP_Error('maildroppa_rss_etag_required', 'If-Match is required.', ['status' => 428]);
            }
            $current = $this->apiClient->get_rss_newsletter($newsletterId);
            if (empty($current['ok'])) {
                return $this->as_rest_response($current);
            }
            if ($current['headers']['etag'] !== $etag) {
                return new WP_Error('maildroppa_rss_edit_conflict', __('This newsletter has changed elsewhere. Your changes were not saved. Reload the page to see the latest version.', 'maildroppa'), ['status' => 412]);
            }
            $payload = $this->sanitize_rss_newsletter_payload($requestPayload, $newsletterId, $current['data']);
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_rss_newsletter_contract_invalid', $exception->getMessage(), ['status' => 400]);
        }

        return $this->as_rest_response($this->apiClient->update_rss_newsletter($newsletterId, $payload, $etag));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function rss_newsletters_archive(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->archive_rss_newsletter($this->rss_newsletter_id($request)));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function rss_newsletters_activate(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->activate_rss_newsletter($this->rss_newsletter_id($request)));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function rss_newsletters_restore(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->restore_rss_newsletter($this->rss_newsletter_id($request)));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function rss_newsletters_pause(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->pause_rss_newsletter($this->rss_newsletter_id($request)));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function rss_newsletters_resume(WP_REST_Request $request)
    {
        $body = $this->request_body($request);

        try {
            $this->require_exact_payload_keys($body, ['rebaseline'], 'RSS newsletter resume');
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_rss_newsletter_contract_invalid', $exception->getMessage(), ['status' => 400]);
        }

        if (! is_bool($body['rebaseline'])) {
            return new WP_Error('maildroppa_rss_newsletter_contract_invalid', __('RSS newsletter rebaseline must be boolean.', 'maildroppa'), ['status' => 400]);
        }

        return $this->as_rest_response(
            $this->apiClient->resume_rss_newsletter($this->rss_newsletter_id($request), $body['rebaseline'])
        );
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function rss_newsletters_check_now(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->check_rss_newsletter_now($this->rss_newsletter_id($request)));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function rss_newsletters_test_email(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->send_rss_newsletter_test_email($this->rss_newsletter_id($request)));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function rss_newsletter_checks(WP_REST_Request $request)
    {
        $pagination = $this->pagination_query($request);

        return $this->as_rest_response($this->apiClient->get_rss_newsletter_checks(
            $this->rss_newsletter_id($request),
            $pagination['pageNumber'],
            $pagination['pageSize']
        ));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function rss_newsletter_issues(WP_REST_Request $request)
    {
        $pagination = $this->pagination_query($request);

        return $this->as_rest_response($this->apiClient->get_rss_newsletter_issues(
            $this->rss_newsletter_id($request),
            $pagination['pageNumber'],
            $pagination['pageSize']
        ));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function rss_newsletter_issue_release(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->release_rss_newsletter_issue(
            $this->rss_newsletter_id($request),
            $this->rss_newsletter_issue_id($request)
        ));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function rss_newsletter_issue_cancel(WP_REST_Request $request)
    {
        return $this->as_rest_response($this->apiClient->cancel_rss_newsletter_issue(
            $this->rss_newsletter_id($request),
            $this->rss_newsletter_issue_id($request)
        ));
    }

    private function rss_newsletter_id(WP_REST_Request $request): string
    {
        $urlParameters = $request->get_url_params();

        return sanitize_text_field((string) ($urlParameters['id'] ?? ''));
    }

    private function rss_newsletter_issue_id(WP_REST_Request $request): string
    {
        $urlParameters = $request->get_url_params();

        return sanitize_text_field((string) ($urlParameters['issue_id'] ?? ''));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function subscriber_field_value_replace(WP_REST_Request $request)
    {
        try {
            $value = $this->sanitize_field_value_payload($this->request_body($request));
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_field_value_contract_invalid', $exception->getMessage(), ['status' => 400]);
        }

        return $this->as_rest_response(
            $this->apiClient->replace_subscriber_field_value(
                (string) $request->get_url_params()['subscriber_id'],
                (string) $request->get_url_params()['field_id'],
                $value
            )
        );
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function subscriber_field_value_replace_by_email(WP_REST_Request $request)
    {
        try {
            $value = $this->sanitize_field_value_payload($this->request_body($request));
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error('maildroppa_field_value_contract_invalid', $exception->getMessage(), ['status' => 400]);
        }

        return $this->as_rest_response(
            $this->apiClient->replace_subscriber_field_value_by_email(
                (string) $request->get_url_params()['email'],
                (string) $request->get_url_params()['field_id'],
                $value
            )
        );
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function subscriber_field_value_clear(WP_REST_Request $request)
    {
        return $this->as_rest_response(
            $this->apiClient->clear_subscriber_field_value(
                (string) $request->get_url_params()['subscriber_id'],
                (string) $request->get_url_params()['field_id']
            )
        );
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function subscriber_field_value_clear_by_email(WP_REST_Request $request)
    {
        return $this->as_rest_response(
            $this->apiClient->clear_subscriber_field_value_by_email(
                (string) $request->get_url_params()['email'],
                (string) $request->get_url_params()['field_id']
            )
        );
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function subscriber_tag_assign(WP_REST_Request $request)
    {
        return $this->as_rest_response(
            $this->apiClient->assign_subscriber_tag((string) $request->get_url_params()['subscriber_id'], (string) $request->get_url_params()['tag_id'])
        );
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function subscriber_tag_remove(WP_REST_Request $request)
    {
        return $this->as_rest_response(
            $this->apiClient->remove_subscriber_tag(
                (string) $request->get_url_params()['subscriber_id'],
                (string) $request->get_url_params()['tag_id']
            )
        );
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function support_send(WP_REST_Request $request)
    {
        $payload     = $this->request_body($request);
        foreach (['name', 'email', 'message'] as $field) {
            if (array_key_exists($field, $payload) && ! is_string($payload[$field])) {
                return new WP_Error('maildroppa_request_invalid', 'Support fields must be strings.', ['status' => 400]);
            }
        }
        $currentUser = wp_get_current_user();
        $name        = isset($payload['name']) ? sanitize_text_field((string) $payload['name']) : '';
        $email       = isset($payload['email']) ? sanitize_email((string) $payload['email']) : '';
        $message     = isset($payload['message']) ? trim(wp_strip_all_tags((string) $payload['message'])) : '';
        $length      = function_exists('mb_strlen') ? mb_strlen($message) : strlen($message);

        if ($name === '') {
            $name = sanitize_text_field((string) ($currentUser->display_name !== '' ? $currentUser->display_name : $currentUser->user_login));
        }

        if ($email === '') {
            $email = sanitize_email((string) $currentUser->user_email);
        }

        if ($name === '') {
            return new WP_Error('maildroppa_name_required', Translations::text('supportNameRequired'), ['status' => 400]);
        }

        if ($email === '') {
            return new WP_Error('maildroppa_email_invalid', Translations::text('validSupportEmailRequired'), ['status' => 400]);
        }

        if ($length <= 50) {
            return new WP_Error('maildroppa_message_too_short', Translations::text('supportMessageTooShort'), ['status' => 400]);
        }

        if (array_key_exists('includeTechnicalDetails', $payload) && ! is_bool($payload['includeTechnicalDetails'])) {
            return new WP_Error('maildroppa_request_invalid', 'includeTechnicalDetails must be boolean.', ['status' => 400]);
        }
        if (($payload['includeTechnicalDetails'] ?? false) === true) {
            $message .= "\n\n" . __('Technical details', 'maildroppa') . ":\n" . System_Details::text($this->settings);
        }

        return $this->as_rest_response($this->apiClient->send_support_message([
            'name'    => $name,
            'email'   => $email,
            'message' => $message,
        ]));
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function global_forms_get(WP_REST_Request $request)
    {
        return new WP_REST_Response(['formIds' => $this->settings->get_global_form_ids()], 200);
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function global_forms_save(WP_REST_Request $request)
    {
        $body    = $this->request_body($request);
        $formIds = $body['formIds'] ?? null;

        if (! is_array($formIds)) {
            return new WP_Error(
                'maildroppa_global_signup_form_ids_invalid',
                Translations::text('globalSignupFormIdsInvalid'),
                ['status' => 400]
            );
        }

        try {
            $validatedFormIds = $this->hostedSignupForms->form_ids_for_placement(
                $formIds,
                Hosted_Signup_Form_Placement::GLOBAL_WEBSITE
            );
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error(
                'maildroppa_global_signup_form_placement_invalid',
                Translations::text('globalSignupFormPlacementInvalid'),
                ['status' => 422]
            );
        }

        $this->settings->set_global_form_ids($validatedFormIds);

        return new WP_REST_Response(['formIds' => $this->settings->get_global_form_ids()], 200);
    }

    /** @param array<string,mixed> $payload */
    private function validate_wordpress_signup_payload(array $payload): ?WP_Error
    {
        foreach (['name', 'maildroppaFormId', 'headline', 'description', 'submitLabel'] as $property) {
            if (array_key_exists($property, $payload) && ! is_string($payload[$property])) {
                return new WP_Error('maildroppa_request_invalid', 'Native signup form text values must be strings.', ['status' => 400]);
            }
        }
        if (array_key_exists('fields', $payload) && (! is_array($payload['fields']) || ! $this->is_list($payload['fields']))) {
            return new WP_Error('maildroppa_native_signup_field_invalid', Translations::text('nativeSignupFieldInvalid'), ['status' => 400]);
        }
        foreach ($payload['fields'] ?? [] as $field) {
            if (! is_array($field) || ! is_string($field['personalizationTagName'] ?? null)) {
                return new WP_Error('maildroppa_native_signup_field_invalid', Translations::text('nativeSignupFieldInvalid'), ['status' => 400]);
            }
            foreach (['label', 'placeholder'] as $property) {
                if (array_key_exists($property, $field) && ! is_string($field[$property])) {
                    return new WP_Error('maildroppa_native_signup_field_invalid', Translations::text('nativeSignupFieldInvalid'), ['status' => 400]);
                }
            }
            if (array_key_exists('isRequired', $field) && ! is_bool($field['isRequired'])) {
                return new WP_Error('maildroppa_native_signup_field_invalid', Translations::text('nativeSignupFieldInvalid'), ['status' => 400]);
            }
        }
        return null;
    }

    /**
     * @param array<string,mixed> $payload
     * @return WP_REST_Response|WP_Error
     */
    private function save_wordpress_signup_form(array $payload, string $existingKey, bool $preview = false)
    {
        $inputError = $this->validate_wordpress_signup_payload($payload);
        if ($inputError !== null) {
            return $inputError;
        }
        $name = sanitize_text_field(trim($payload['name'] ?? ''));
        $maildroppaFormId = sanitize_text_field(trim($payload['maildroppaFormId'] ?? ''));

        if ($name === '') {
            return new WP_Error('maildroppa_wordpress_signup_form_name_required', Translations::text('wordpressSignupFormNameRequired'), ['status' => 400]);
        }

        if ($maildroppaFormId === '') {
            return new WP_Error('maildroppa_wordpress_signup_source_form_required', Translations::text('wordpressSignupSourceFormRequired'), ['status' => 400]);
        }

        try {
            $maildroppaForm = $this->hostedSignupForms->find($maildroppaFormId);
        } catch (\UnexpectedValueException $exception) {
            return $this->hosted_signup_form_contract_error();
        }

        if ($maildroppaForm === null) {
            return new WP_Error('maildroppa_wordpress_signup_source_form_missing', Translations::text('wordpressSignupSourceFormMissing'), ['status' => 400]);
        }

        if ($maildroppaForm['type'] !== Native_Signup_Form_Contract::SOURCE_FORM_TYPE) {
            return new WP_Error(
                'maildroppa_native_signup_source_form_type_invalid',
                Translations::text('nativeSignupSourceFormTypeInvalid'),
                ['status' => 400]
            );
        }

        $publicForm = $this->load_wordpress_signup_maildroppa_form($maildroppaFormId);

        if ($publicForm instanceof WP_Error) {
            return $publicForm;
        }

        $preparedFields = $this->prepare_wordpress_signup_fields(
            $payload['fields'] ?? [],
            $publicForm['fields']
        );

        if ($preparedFields instanceof WP_Error) {
            return $preparedFields;
        }

        $formDefinition = [
            'key'                => $this->resolve_wordpress_signup_form_key($name, $existingKey),
            'name'               => $name,
            'maildroppaFormId'   => $maildroppaForm['id'],
            'maildroppaFormName' => $maildroppaForm['name'],
            'maildroppaFormType' => $publicForm['type'],
            'headline'           => sanitize_text_field($payload['headline'] ?? ''),
            'description'        => sanitize_textarea_field($payload['description'] ?? ''),
            'submitLabel'        => sanitize_text_field($payload['submitLabel'] ?? ''),
            'fields'             => $preparedFields,
        ];
        if ($preview) {
            $runtime = $this->apiClient->get_form_preview($maildroppaFormId);
            if (! $runtime['ok']) {
                return $this->as_rest_response($runtime);
            }
            $shortcode = new Shortcode($this->settings, $this->hostedSignupForms, $this->wordpressSignupForms);
            return new WP_REST_Response(['html' => $shortcode->render_preview_form($formDefinition), 'formData' => $runtime['data']], 200);
        }
        $savedForm = $this->wordpressSignupForms->save($formDefinition);
        return new WP_REST_Response($savedForm, $existingKey !== '' ? 200 : 201);
    }

    /**
     * @return array<string,mixed>|WP_Error
     */
    private function load_wordpress_signup_maildroppa_form(string $maildroppaFormId)
    {
        if ($maildroppaFormId === '') {
            return new WP_Error('maildroppa_wordpress_signup_source_form_required', Translations::text('wordpressSignupSourceFormRequired'), ['status' => 400]);
        }

        $result = $this->apiClient->get_form_embedding($maildroppaFormId);

        if (empty($result['ok']) || ! isset($result['data']) || ! is_array($result['data'])) {
            $status = isset($result['status']) ? (int) $result['status'] : 502;
            $message = Translations::text('wordpressSignupSourceFormUnavailable');

            if (isset($result['error']) && is_array($result['error']) && isset($result['error']['message']) && is_string($result['error']['message']) && $result['error']['message'] !== '') {
                $message = $result['error']['message'];
            }

            return new WP_Error('maildroppa_wordpress_signup_source_form_unavailable', $message, ['status' => $status > 0 ? $status : 502]);
        }

        return $this->normalize_wordpress_signup_maildroppa_form(
            $result['data'],
            $maildroppaFormId
        );
    }

    /**
     * @param array<string,mixed> $form
     * @return array<string,mixed>|WP_Error
     */
    private function normalize_wordpress_signup_maildroppa_form(array $form, string $expectedFormId)
    {
        try {
            $this->require_response_fields(
                $form,
                ['id', 'type', 'inputFields'],
                'Form embedding response'
            );
        } catch (\UnexpectedValueException $exception) {
            return $this->native_signup_source_contract_error();
        }

        if (! is_string($form['id'])
            || $form['id'] !== $expectedFormId) {
            return $this->native_signup_source_contract_error();
        }

        if (! is_string($form['type'])) {
            return $this->native_signup_source_contract_error();
        }

        $formType = $form['type'];

        try {
            Native_Signup_Form_Contract::ensure_source_form_type($formType);
        } catch (\UnexpectedValueException $exception) {
            return new WP_Error(
                'maildroppa_native_signup_source_form_type_invalid',
                Translations::text('nativeSignupSourceFormTypeInvalid'),
                ['status' => 422]
            );
        }

        if (! is_array($form['inputFields']) || ! $this->is_list($form['inputFields'])) {
            return $this->native_signup_source_contract_error();
        }

        $fields = [];
        $positions = [];
        $personalizationTagNames = [];

        foreach ($form['inputFields'] as $inputField) {
            if (! is_array($inputField)) {
                return $this->native_signup_source_contract_error();
            }

            try {
                $this->require_response_fields(
                    $inputField,
                    ['fieldRef', 'personalizationTagName', 'label', 'placeholder', 'isRequired', 'position', 'fieldType', 'inputControl', 'optionValues'],
                    'Form embedding field response'
                );
            } catch (\UnexpectedValueException $exception) {
                return $this->native_signup_source_contract_error();
            }

            if (! is_array($inputField['fieldRef'])
                || ! is_string($inputField['personalizationTagName'])
                || ($inputField['label'] !== null && ! is_string($inputField['label']))
                || ($inputField['placeholder'] !== null && ! is_string($inputField['placeholder']))
                || ! is_bool($inputField['isRequired'])
                || ! is_string($inputField['fieldType'])
                || ! is_string($inputField['inputControl'])
                || ! is_array($inputField['optionValues'])
                || ! $this->is_list($inputField['optionValues'])) {
                return $this->native_signup_source_contract_error();
            }

            $personalizationTagName = sanitize_text_field(trim($inputField['personalizationTagName']));
            $fieldType = $inputField['fieldType'];
            $inputControl = $inputField['inputControl'];
            $position = $inputField['position'];

            if ($personalizationTagName === ''
                || ! $this->public_form_field_reference_matches($inputField['fieldRef'], $personalizationTagName)
                || ! is_int($position)
                || $position < 0
                || isset($positions[$position])) {
                return $this->native_signup_source_contract_error();
            }

            try {
                $optionValues = $this->sanitize_native_signup_option_values($inputField['optionValues']);
                Native_Signup_Form_Contract::ensure_field(
                    $personalizationTagName,
                    $fieldType,
                    $inputControl,
                    $optionValues
                );
            } catch (\UnexpectedValueException $exception) {
                return $this->native_signup_source_contract_error();
            }

            if (isset($personalizationTagNames[$personalizationTagName])) {
                return $this->native_signup_source_contract_error();
            }

            $positions[$position] = true;
            $personalizationTagNames[$personalizationTagName] = true;
            $fields[] = [
                'personalizationTagName' => $personalizationTagName,
                'label'                  => $inputField['label'] === null ? '' : sanitize_text_field($inputField['label']),
                'placeholder'            => $inputField['placeholder'] === null ? '' : sanitize_text_field($inputField['placeholder']),
                'fieldType'              => $fieldType,
                'inputControl'           => $inputControl,
                'isRequired'             => $inputField['isRequired'],
                'position'               => $position,
                'optionValues'           => $optionValues,
            ];
        }

        usort($fields, static function (array $left, array $right): int {
            return $left['position'] <=> $right['position'];
        });

        return [
            'type'   => $formType,
            'fields' => $fields,
        ];
    }

    /**
     * @param array<string,mixed> $fieldReference
     */
    private function public_form_field_reference_matches(array $fieldReference, string $personalizationTagName): bool
    {
        $referenceType = $fieldReference['type'] ?? null;

        if ($referenceType === 'BUILT_IN') {
            try {
                $this->require_response_fields(
                    $fieldReference,
                    ['type', 'builtInField'],
                    'Public signup form built-in field reference'
                );
            } catch (\UnexpectedValueException $exception) {
                return false;
            }

            if (! is_string($fieldReference['builtInField'])) {
                return false;
            }

            $builtInPersonalizationTagName = match ($fieldReference['builtInField']) {
                'EMAIL'      => 'email',
                'FIRST_NAME' => 'first_name',
                default      => null,
            };

            return $personalizationTagName === $builtInPersonalizationTagName;
        }

        if ($referenceType === 'CUSTOM') {
            try {
                $this->require_response_fields(
                    $fieldReference,
                    ['type', 'fieldId'],
                    'Public signup form custom field reference'
                );
            } catch (\UnexpectedValueException $exception) {
                return false;
            }

            return is_string($fieldReference['fieldId'])
                && $this->is_maildroppa_uuid($fieldReference['fieldId']);
        }

        return false;
    }

    private function is_maildroppa_uuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }

    /**
     * @param array<int,mixed> $optionValues
     * @return string[]
     */
    private function sanitize_native_signup_option_values(array $optionValues): array
    {
        foreach ($optionValues as $optionValue) {
            if (! is_string($optionValue) || trim($optionValue) === '') {
                throw new \UnexpectedValueException('Native signup form option values must be non-empty strings.');
            }
        }

        // Option values are submitted to Maildroppa verbatim; rewriting them would break the submission.
        return array_values($optionValues);
    }

    private function native_signup_source_contract_error(): WP_Error
    {
        return new WP_Error(
            'maildroppa_native_signup_source_contract_unsupported',
            Translations::text('nativeSignupSourceContractUnsupported'),
            ['status' => 422]
        );
    }

    private function hosted_signup_form_contract_error(): WP_Error
    {
        return new WP_Error(
            'maildroppa_hosted_signup_form_contract_unsupported',
            Translations::text('hostedSignupFormContractUnsupported'),
            ['status' => 502]
        );
    }

    /**
     * @param array<int,mixed> $inputFields
     * @param array<int,array<string,mixed>> $maildroppaFields
     * @return array<int,array<string,mixed>>|WP_Error
     */
    private function prepare_wordpress_signup_fields(array $inputFields, array $maildroppaFields)
    {
        $selectedFields = [];
        $selectedFieldOrder = [];
        $maildroppaFieldMap = [];
        $emailPersonalizationTagName = '';
        $mandatoryPersonalizationTagNames = [];
        $mustRenderPersonalizationTagNames = [];

        foreach ($maildroppaFields as $maildroppaField) {
            if (! is_array($maildroppaField)) {
                return $this->native_signup_source_contract_error();
            }

            $personalizationTagName = (string) $maildroppaField['personalizationTagName'];

            $maildroppaFieldMap[$personalizationTagName] = $maildroppaField;

            if ($this->is_wordpress_signup_email_field($maildroppaField)) {
                $emailPersonalizationTagName = $personalizationTagName;
            }

            if ($this->is_wordpress_signup_mandatory_field($maildroppaField)) {
                $mandatoryPersonalizationTagNames[] = $personalizationTagName;
            }

            if (Native_Signup_Form_Contract::must_be_rendered($maildroppaField)) {
                $mustRenderPersonalizationTagNames[] = $personalizationTagName;
            }
        }

        if ($emailPersonalizationTagName === '') {
            return new WP_Error('maildroppa_default_email_field_missing', Translations::text('defaultEmailFieldMissing'), ['status' => 502]);
        }

        foreach ($inputFields as $inputField) {
            $personalizationTagName = sanitize_text_field(trim($inputField['personalizationTagName']));

            if ($personalizationTagName === '' || ! isset($maildroppaFieldMap[$personalizationTagName])) {
                return new WP_Error('maildroppa_native_signup_field_invalid', Translations::text('nativeSignupFieldInvalid'), ['status' => 400]);
            }

            if (isset($selectedFields[$personalizationTagName])) {
                return new WP_Error('maildroppa_native_signup_field_invalid', Translations::text('nativeSignupFieldInvalid'), ['status' => 400]);
            }

            $maildroppaField = $maildroppaFieldMap[$personalizationTagName];

            $selectedFields[$personalizationTagName] = [
                'personalizationTagName' => $personalizationTagName,
                'fieldType'              => (string) $maildroppaField['fieldType'],
                'inputControl'           => (string) $maildroppaField['inputControl'],
                'label'                  => sanitize_text_field($inputField['label'] ?? $maildroppaField['label']),
                'placeholder'            => sanitize_text_field($inputField['placeholder'] ?? $maildroppaField['placeholder']),
                'isRequired'             => $this->is_wordpress_signup_mandatory_field($maildroppaField) || ($inputField['isRequired'] ?? false),
                'isMandatory'            => $this->is_wordpress_signup_mandatory_field($maildroppaField),
                'optionValues'           => $maildroppaField['optionValues'],
            ];

            $selectedFieldOrder[] = $personalizationTagName;
        }

        foreach ($mustRenderPersonalizationTagNames as $mustRenderPersonalizationTagName) {
            if (isset($selectedFields[$mustRenderPersonalizationTagName])) {
                continue;
            }

            $selectedFields[$mustRenderPersonalizationTagName] = $this->default_wordpress_signup_field(
                $maildroppaFieldMap[$mustRenderPersonalizationTagName]
            );
            $selectedFieldOrder[] = $mustRenderPersonalizationTagName;
        }

        $orderedPersonalizationTagNames = [];

        if (isset($selectedFields[$emailPersonalizationTagName])) {
            $orderedPersonalizationTagNames[] = $emailPersonalizationTagName;
        }

        foreach ($mandatoryPersonalizationTagNames as $mandatoryPersonalizationTagName) {
            if (! isset($selectedFields[$mandatoryPersonalizationTagName])
                || in_array($mandatoryPersonalizationTagName, $orderedPersonalizationTagNames, true)) {
                continue;
            }

            $orderedPersonalizationTagNames[] = $mandatoryPersonalizationTagName;
        }

        foreach ($selectedFieldOrder as $personalizationTagName) {
            if (! isset($selectedFields[$personalizationTagName])
                || in_array($personalizationTagName, $orderedPersonalizationTagNames, true)) {
                continue;
            }

            $orderedPersonalizationTagNames[] = $personalizationTagName;
        }

        foreach (array_keys($selectedFields) as $personalizationTagName) {
            if (in_array($personalizationTagName, $orderedPersonalizationTagNames, true)) {
                continue;
            }

            $orderedPersonalizationTagNames[] = $personalizationTagName;
        }

        return array_values(array_map(
            static fn (string $personalizationTagName): array => $selectedFields[$personalizationTagName],
            $orderedPersonalizationTagNames
        ));
    }

    /**
     * @param array<string,mixed> $maildroppaField
     * @return array<string,mixed>
     */
    private function default_wordpress_signup_field(array $maildroppaField): array
    {
        return [
            'personalizationTagName' => (string) $maildroppaField['personalizationTagName'],
            'fieldType'              => (string) $maildroppaField['fieldType'],
            'inputControl'           => (string) $maildroppaField['inputControl'],
            'label'                  => (string) ($maildroppaField['label'] !== '' ? $maildroppaField['label'] : $maildroppaField['personalizationTagName']),
            'placeholder'            => (string) $maildroppaField['placeholder'],
            'isRequired'             => $this->is_wordpress_signup_mandatory_field($maildroppaField),
            'isMandatory'            => $this->is_wordpress_signup_mandatory_field($maildroppaField),
            'optionValues'           => $maildroppaField['optionValues'],
        ];
    }

    /**
     * @param array<string,mixed> $maildroppaField
     */
    private function is_wordpress_signup_email_field(array $maildroppaField): bool
    {
        $personalizationTagName = strtolower((string) $maildroppaField['personalizationTagName']);
        $fieldType = (string) $maildroppaField['fieldType'];

        return $personalizationTagName === 'email' && $fieldType === 'EMAIL';
    }

    /**
     * @param array<string,mixed> $maildroppaField
     */
    private function is_wordpress_signup_mandatory_field(array $maildroppaField): bool
    {
        return ! empty($maildroppaField['isRequired']) || $this->is_wordpress_signup_email_field($maildroppaField);
    }

    private function resolve_wordpress_signup_form_key(string $name, string $existingKey): string
    {
        if ($existingKey !== '') {
            return sanitize_key($existingKey);
        }

        $baseKey = sanitize_title($name);

        if ($baseKey === '') {
            $baseKey = 'signup-form';
        }

        $candidateKey = $baseKey;
        $suffix = 2;

        while ($this->wordpressSignupForms->get($candidateKey) !== null) {
            $candidateKey = $baseKey . '-' . $suffix;
            $suffix += 1;
        }

        return $candidateKey;
    }

    private function request_nonce(WP_REST_Request $request): string
    {
        return sanitize_text_field(wp_unslash((string) $request->get_header('X-WP-Nonce')));
    }

    /**
     * @return array<string,mixed>
     */
    private function request_body(WP_REST_Request $request): array
    {
        $body = $request->get_json_params();

        if (! is_array($body)) {
            $body = $request->get_body_params();
        }

        return is_array($body) ? $body : [];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function sanitize_subscriber_data_payload(array $payload, bool $replacement): array
    {
        $this->require_exact_payload_keys(
            $payload,
            ['email', 'firstName', 'fields', 'tags', 'subscriberStatus'],
            $replacement ? 'Subscriber data replacement' : 'Subscriber creation'
        );

        $email = $this->forwarded_email($payload['email']);

        $firstName = $payload['firstName'];
        if ($firstName !== null) {
            $firstName = $this->forwarded_text($firstName, 'Subscriber firstName', self::TEXT_MAX_LENGTH);
            if (trim($firstName) === '') {
                throw new \UnexpectedValueException('Subscriber firstName must use null when empty.');
            }
        }

        if (! is_array($payload['fields']) || ! is_array($payload['tags'])) {
            throw new \UnexpectedValueException('Subscriber fields and tags must be arrays.');
        }

        $subscriberStatus = $this->forwarded_text($payload['subscriberStatus'], 'Subscriber subscriberStatus', 50);
        if ($subscriberStatus === '') {
            throw new \UnexpectedValueException('Subscriber subscriberStatus is required.');
        }

        return [
            'email'            => $email,
            'firstName'        => $firstName,
            'fields'           => array_values(array_map(
                fn ($field): array => $this->sanitize_subscriber_field_input($field),
                $payload['fields']
            )),
            'tags'             => $this->sanitize_uuid_list($payload['tags']),
            'subscriberStatus' => $subscriberStatus,
        ];
    }

    /**
     * @param mixed $field
     * @return array<string,mixed>
     */
    private function sanitize_subscriber_field_input($field): array
    {
        if (! is_array($field)) {
            throw new \UnexpectedValueException('Subscriber fields entries must be objects.');
        }
        $this->require_exact_payload_keys($field, ['fieldId', 'value'], 'Subscriber field');

        return [
            'fieldId' => $this->uuid_value($field['fieldId'], 'Subscriber field fieldId'),
            'value'   => $this->sanitize_typed_field_value($field['value']),
        ];
    }

    /**
     * @param array<int,mixed> $values
     * @return string[]
     */
    private function sanitize_uuid_list(array $values): array
    {
        return array_values(array_map(
            fn ($value): string => $this->uuid_value($value, 'Identifier list entry'),
            $values
        ));
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function sanitize_filter_expression_payload(array $payload): array
    {
        $this->require_exact_payload_keys($payload, ['conditionGroups'], 'Segment expression');
        if (! is_array($payload['conditionGroups'])) {
            throw new \UnexpectedValueException('Segment expression.conditionGroups must be an array.');
        }

        $conditionGroups = [];
        foreach ($payload['conditionGroups'] as $group) {
            if (! is_array($group)) {
                throw new \UnexpectedValueException('Segment conditionGroups entries must be objects.');
            }
            $this->require_exact_payload_keys($group, ['conditions'], 'Segment condition group');
            if (! is_array($group['conditions'])) {
                throw new \UnexpectedValueException('Segment condition group.conditions must be an array.');
            }

            $conditions = [];
            foreach ($group['conditions'] as $condition) {
                $conditions[] = $this->sanitize_segment_condition($condition);
            }
            $conditionGroups[] = ['conditions' => $conditions];
        }

        return ['conditionGroups' => $conditionGroups];
    }

    /**
     * @param mixed $condition
     * @return array<string,mixed>
     */
    private function sanitize_segment_condition($condition): array
    {
        if (! is_array($condition)) {
            throw new \UnexpectedValueException('Segment conditions entries must be objects.');
        }
        $this->require_exact_payload_keys(
            $condition,
            ['subjectType', 'fieldRef', 'operator', 'operand'],
            'Segment condition'
        );

        $fieldRef = $condition['fieldRef'];
        if ($fieldRef !== null) {
            if (! is_array($fieldRef)) {
                throw new \UnexpectedValueException('Segment condition.fieldRef must be an object or null.');
            }

            $referenceType = $fieldRef['type'] ?? null;
            if ($referenceType === 'BUILT_IN') {
                $this->require_exact_payload_keys($fieldRef, ['type', 'builtInField'], 'Built-in field reference');
                $fieldRef = [
                    'type'         => 'BUILT_IN',
                    'builtInField' => $this->forwarded_text($fieldRef['builtInField'], 'Built-in field reference', 100),
                ];
            } elseif ($referenceType === 'CUSTOM') {
                $this->require_exact_payload_keys($fieldRef, ['type', 'fieldId'], 'Custom field reference');
                $fieldRef = [
                    'type'    => 'CUSTOM',
                    'fieldId' => $this->uuid_value($fieldRef['fieldId'], 'Custom field reference'),
                ];
            } else {
                throw new \UnexpectedValueException('Segment field reference type is unsupported.');
            }
        }

        return [
            'subjectType' => $this->forwarded_text($condition['subjectType'], 'Segment condition.subjectType', 100),
            'fieldRef'    => $fieldRef,
            'operator'    => $this->forwarded_text($condition['operator'], 'Segment condition.operator', 100),
            'operand'     => $this->sanitize_segment_operand($condition['operand']),
        ];
    }

    /**
     * @param mixed $operand
     * @return array<string,mixed>
     */
    private function sanitize_segment_operand($operand): array
    {
        if (! is_array($operand)) {
            throw new \UnexpectedValueException('Segment condition.operand must be an object.');
        }
        $this->require_exact_payload_keys(
            $operand,
            ['kind', 'text', 'number', 'date', 'optionIds', 'segmentId', 'purchase'],
            'Segment operand'
        );
        if (! is_array($operand['optionIds'])) {
            throw new \UnexpectedValueException('Segment operand.optionIds must be an array.');
        }
        $number = $operand['number'] === null ? null : Subscriber_Field_Numbers::decimal_text($operand['number']);
        if ($operand['purchase'] !== null && ! is_array($operand['purchase'])) {
            throw new \UnexpectedValueException('Segment operand.purchase must be an object or null.');
        }
        if (($operand['kind'] === 'PURCHASE') !== ($operand['purchase'] !== null)) {
            throw new \UnexpectedValueException('Segment operand.purchase does not match its kind.');
        }

        return [
            'kind'      => $this->forwarded_text($operand['kind'], 'Segment operand.kind', 50),
            'text'      => $operand['text'] === null ? null : $this->forwarded_text($operand['text'], 'Segment operand.text', self::LONG_TEXT_MAX_LENGTH),
            'number'    => $number,
            'date'      => $operand['date'] === null ? null : $this->forwarded_text($operand['date'], 'Segment operand.date', 50),
            'optionIds' => $this->sanitize_uuid_list($operand['optionIds']),
            'segmentId' => $operand['segmentId'] === null ? null : $this->uuid_value($operand['segmentId'], 'Segment operand.segmentId'),
            'purchase'  => $operand['purchase'] === null ? null : $this->sanitize_purchase_segment_condition($operand['purchase']),
        ];
    }

    /**
     * @param array<string,mixed> $purchase
     * @return array<string,mixed>
     */
    private function sanitize_purchase_segment_condition(array $purchase): array
    {
        $this->require_exact_payload_keys(
            $purchase,
            ['sourceId', 'scopeKind', 'products', 'groupId', 'period', 'count', 'currency', 'amount', 'couponCode', 'timeZoneId'],
            'Purchase segment condition'
        );
        if (! is_string($purchase['scopeKind']) || ! in_array($purchase['scopeKind'], ['ALL_PRODUCTS', 'PRODUCTS', 'VARIANTS', 'GROUP'], true)
            || ! is_array($purchase['products']) || ! $this->is_list($purchase['products'])) {
            throw new \UnexpectedValueException('Purchase segment scope is invalid.');
        }
        $products = [];
        foreach ($purchase['products'] as $product) {
            if (! is_array($product)) {
                throw new \UnexpectedValueException('Purchase segment product must be an object.');
            }
            $this->require_exact_payload_keys($product, ['productId', 'variantId'], 'Purchase segment product');
            if (! is_string($product['productId']) || $product['productId'] === ''
                || ($product['variantId'] !== null && ! is_string($product['variantId']))) {
                throw new \UnexpectedValueException('Purchase segment product identifiers are invalid.');
            }
            $products[] = [
                'productId' => $this->forwarded_text($product['productId'], 'Purchase segment productId', 255),
                'variantId' => $product['variantId'] === null ? null : $this->forwarded_text($product['variantId'], 'Purchase segment variantId', 255),
            ];
        }
        foreach (['sourceId', 'groupId', 'currency', 'couponCode', 'timeZoneId'] as $field) {
            if ($purchase[$field] !== null && ! is_string($purchase[$field])) {
                throw new \UnexpectedValueException('Purchase segment text value is invalid.');
            }
        }
        if ($purchase['count'] !== null && ! is_int($purchase['count'])) {
            throw new \UnexpectedValueException('Purchase segment count is invalid.');
        }
        $amount = $purchase['amount'] === null ? null : Subscriber_Field_Numbers::decimal_text($purchase['amount']);
        $period = $purchase['period'];
        if ($period !== null) {
            if (! is_array($period)) {
                throw new \UnexpectedValueException('Purchase segment period must be an object.');
            }
            $this->require_exact_payload_keys($period, ['kind', 'days', 'from', 'to'], 'Purchase segment period');
            if (! is_string($period['kind']) || ! in_array($period['kind'], ['LAST_DAYS', 'DATE_RANGE'], true)
                || ($period['days'] !== null && ! is_int($period['days']))
                || ($period['from'] !== null && ! is_string($period['from']))
                || ($period['to'] !== null && ! is_string($period['to']))) {
                throw new \UnexpectedValueException('Purchase segment period is invalid.');
            }
            $period = [
                'kind' => $period['kind'],
                'days' => $period['days'],
                'from' => $period['from'],
                'to' => $period['to'],
            ];
        }
        return [
            'sourceId' => $purchase['sourceId'],
            'scopeKind' => $purchase['scopeKind'],
            'products' => $products,
            'groupId' => $purchase['groupId'],
            'period' => $period,
            'count' => $purchase['count'],
            'currency' => $purchase['currency'],
            'amount' => $amount,
            'couponCode' => $purchase['couponCode'],
            'timeZoneId' => $purchase['timeZoneId'],
        ];
    }

    /**
     * @param mixed $value
     * @return array<string,mixed>
     */
    private function sanitize_typed_field_value($value): array
    {
        if (! is_array($value)) {
            throw new \UnexpectedValueException('Subscriber field value must be an object.');
        }

        $kind = $value['kind'] ?? null;
        $properties = match ($kind) {
            'TEXT', 'EMAIL'  => ['kind', 'text'],
            'NUMBER'         => ['kind', 'number'],
            'DATE'           => ['kind', 'date'],
            'BOOLEAN'        => ['kind', 'booleanValue'],
            'SINGLE_OPTION'  => ['kind', 'optionId'],
            'MULTI_OPTION'   => ['kind', 'optionIds'],
            default          => throw new \UnexpectedValueException('Subscriber field value kind is unsupported.'),
        };
        $this->require_exact_payload_keys($value, $properties, 'Subscriber field value');

        if (in_array($kind, ['TEXT', 'EMAIL'], true) && ! is_string($value['text'])) {
            throw new \UnexpectedValueException('Subscriber text field value must be a string.');
        }
        if ($kind === 'DATE' && ! is_string($value['date'])) {
            throw new \UnexpectedValueException('Subscriber date field value must be a string.');
        }
        if ($kind === 'BOOLEAN' && ! is_bool($value['booleanValue'])) {
            throw new \UnexpectedValueException('Subscriber boolean field value must be boolean.');
        }
        if ($kind === 'SINGLE_OPTION' && ! is_string($value['optionId'])) {
            throw new \UnexpectedValueException('Subscriber single-option field value must contain an option ID.');
        }

        return match ($kind) {
            'TEXT' => ['kind' => $kind, 'text' => $this->forwarded_text($value['text'], 'Subscriber text field value', self::LONG_TEXT_MAX_LENGTH, true)],
            'EMAIL' => ['kind' => $kind, 'text' => $this->forwarded_email($value['text'])],
            'NUMBER' => ['kind' => $kind, 'number' => Subscriber_Field_Numbers::decimal_text($value['number'])],
            'DATE' => ['kind' => $kind, 'date' => $this->forwarded_text($value['date'], 'Subscriber date field value', 50)],
            'BOOLEAN' => ['kind' => $kind, 'booleanValue' => (bool) $value['booleanValue']],
            'SINGLE_OPTION' => ['kind' => $kind, 'optionId' => $this->uuid_value($value['optionId'], 'Subscriber single-option field value')],
            'MULTI_OPTION' => [
                'kind'      => $kind,
                'optionIds' => is_array($value['optionIds'])
                    ? $this->sanitize_uuid_list($value['optionIds'])
                    : throw new \UnexpectedValueException('Subscriber multi-option value optionIds must be an array.'),
            ],
        };
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function sanitize_field_value_payload(array $payload): array
    {
        $this->require_exact_payload_keys($payload, ['value'], 'Subscriber field value request');

        return $this->sanitize_typed_field_value($payload['value']);
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function sanitize_field_create_payload(array $payload): array
    {
        $this->require_exact_payload_keys(
            $payload,
            ['personalizationTagName', 'label', 'fieldType', 'required', 'internal', 'options'],
            'Field creation'
        );
        if (! is_bool($payload['required']) || ! is_bool($payload['internal']) || ! is_array($payload['options'])) {
            throw new \UnexpectedValueException('Field required must be boolean and options must be an array.');
        }

        $fieldType = $payload['fieldType'];
        if (! in_array($fieldType, ['TEXT', 'LONG_TEXT', 'EMAIL', 'NUMBER', 'DATE', 'BOOLEAN', 'SINGLE_CHOICE', 'MULTI_CHOICE'], true)) {
            throw new \UnexpectedValueException('Field type is unsupported.');
        }

        return [
            'personalizationTagName' => $payload['personalizationTagName'] === null
                ? null
                : $this->forwarded_text($payload['personalizationTagName'], 'Field personalizationTagName', 100),
            'label'                  => $this->forwarded_text($payload['label'], 'Field label', self::TEXT_MAX_LENGTH),
            'fieldType'              => $fieldType,
            'required'               => $payload['required'],
            'internal'               => $payload['internal'],
            'options'                => array_values(array_map(
                fn ($option): string => $this->non_empty_forwarded_text($option, 'Field option', self::TEXT_MAX_LENGTH),
                $payload['options']
            )),
        ];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function sanitize_field_update_payload(array $payload): array
    {
        $this->require_exact_payload_keys($payload, ['label', 'required', 'internal', 'position', 'options', 'removedOptionIds'], 'Field update');
        if (! is_bool($payload['required']) || ! is_bool($payload['internal']) || ! is_int($payload['position'])
            || ! is_array($payload['options']) || ! is_array($payload['removedOptionIds'])) {
            throw new \UnexpectedValueException('Field update required, position, options or removedOptionIds has an invalid type.');
        }

        $options = array_values(array_map(function ($option): array {
            if (! is_array($option)) {
                throw new \UnexpectedValueException('Field options entries must be objects.');
            }
            $this->require_exact_payload_keys($option, ['id', 'label', 'position', 'active'], 'Field option');
            if (! is_int($option['position']) || ! is_bool($option['active'])) {
                throw new \UnexpectedValueException('Field option position or active has an invalid type.');
            }

            return [
                'id'       => $option['id'] === null ? null : $this->uuid_value($option['id'], 'Field option id'),
                'label'    => $this->non_empty_forwarded_text($option['label'], 'Field option label', self::TEXT_MAX_LENGTH),
                'position' => $option['position'],
                'active'   => $option['active'],
            ];
        }, $payload['options']));

        return [
            'label'            => $this->forwarded_text($payload['label'], 'Field label', self::TEXT_MAX_LENGTH),
            'required'         => $payload['required'],
            'internal'         => $payload['internal'],
            'position'         => $payload['position'],
            'options'          => $options,
            'removedOptionIds' => $this->sanitize_uuid_list($payload['removedOptionIds']),
        ];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{name:string}
     */
    private function sanitize_tag_name_payload(array $payload): array
    {
        $this->require_exact_payload_keys($payload, ['name'], 'Tag name');

        return ['name' => $this->non_empty_forwarded_text($payload['name'], 'Tag name', self::TEXT_MAX_LENGTH)];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{url:string}
     */
    private function sanitize_rss_newsletter_preview_payload(array $payload): array
    {
        $this->require_exact_payload_keys($payload, ['url'], 'RSS newsletter preview');

        if (! is_string($payload['url'])) {
            throw new \UnexpectedValueException('RSS newsletter preview URL must be a string.');
        }

        return ['url' => $this->sanitize_rss_newsletter_url($payload['url'], 'RSS newsletter preview URL')];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function sanitize_rss_newsletter_payload(array $payload, ?string $newsletterId, array $current = []): array
    {
        $this->require_exact_payload_keys(
            $payload,
            [
                'id',
                'name',
                'sourceUrl',
                'siteUrl',
                'feedUrl',
                'feedTitle',
                'triggerMode',
                'schedule',
                'minItems',
                'thresholdMaxAgeDays',
                'releasePolicy',
                'reviewAutoReleaseMinutes',
                'segmentId',
                'senderProfileId',
                'topicId',
                'subjectPattern',
                'htmlContent',
                'cssContent',
                'maxItemsPerIssue',
            ],
            'RSS newsletter'
        );

        $expectedId = $newsletterId === null ? null : sanitize_text_field($newsletterId);
        if ($payload['id'] !== $expectedId) {
            throw new \UnexpectedValueException('RSS newsletter id does not match the request target.');
        }

        foreach (['name', 'sourceUrl', 'feedUrl', 'triggerMode', 'releasePolicy', 'senderProfileId', 'subjectPattern', 'htmlContent', 'cssContent'] as $stringField) {
            if (! is_string($payload[$stringField])) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Field names are fixed internal contract constants.
                throw new \UnexpectedValueException('RSS newsletter ' . $stringField . ' must be a string.');
            }
        }

        foreach (['siteUrl', 'feedTitle', 'schedule', 'segmentId'] as $nullableStringField) {
            if ($payload[$nullableStringField] !== null && ! is_string($payload[$nullableStringField])) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Field names are fixed internal contract constants.
                throw new \UnexpectedValueException('RSS newsletter ' . $nullableStringField . ' must be a string or null.');
            }
        }

        foreach (['minItems', 'maxItemsPerIssue'] as $integerField) {
            if (! is_int($payload[$integerField])) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Field names are fixed internal contract constants.
                throw new \UnexpectedValueException('RSS newsletter ' . $integerField . ' must be an integer.');
            }
        }

        foreach (['thresholdMaxAgeDays', 'reviewAutoReleaseMinutes'] as $nullableIntegerField) {
            if ($payload[$nullableIntegerField] !== null && ! is_int($payload[$nullableIntegerField])) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Field names are fixed internal contract constants.
                throw new \UnexpectedValueException('RSS newsletter ' . $nullableIntegerField . ' must be an integer or null.');
            }
        }

        $name = $this->non_empty_forwarded_text($payload['name'], 'RSS newsletter name', self::TEXT_MAX_LENGTH);
        $senderProfileId = $this->uuid_value($payload['senderProfileId'], 'RSS newsletter senderProfileId');
        $topicId = $this->uuid_value($payload['topicId'], 'RSS newsletter topicId');
        $subjectPattern = $this->non_empty_forwarded_text($payload['subjectPattern'], 'RSS newsletter subjectPattern', self::TEXT_MAX_LENGTH);

        $triggerMode = $payload['triggerMode'];
        if (! in_array($triggerMode, ['INSTANT', 'SCHEDULE', 'THRESHOLD'], true)) {
            throw new \UnexpectedValueException('RSS newsletter triggerMode is unsupported.');
        }

        $releasePolicy = $payload['releasePolicy'];
        if (! in_array($releasePolicy, ['AUTO', 'REVIEW'], true)) {
            throw new \UnexpectedValueException('RSS newsletter releasePolicy is unsupported.');
        }

        $minItems = $payload['minItems'];
        if ($minItems < 1 || $minItems > 20 || ($triggerMode === 'INSTANT' && $minItems !== 1)) {
            throw new \UnexpectedValueException('RSS newsletter minItems is outside the supported range.');
        }

        $thresholdMaxAgeDays = $payload['thresholdMaxAgeDays'];
        if ($triggerMode === 'THRESHOLD') {
            if ($thresholdMaxAgeDays === null || $thresholdMaxAgeDays < 1 || $thresholdMaxAgeDays > 365) {
                throw new \UnexpectedValueException('RSS newsletter thresholdMaxAgeDays is required for threshold delivery.');
            }
        } elseif ($thresholdMaxAgeDays !== null) {
            throw new \UnexpectedValueException('RSS newsletter thresholdMaxAgeDays must be null outside threshold delivery.');
        }

        $reviewAutoReleaseMinutes = $payload['reviewAutoReleaseMinutes'];
        if ($releasePolicy === 'AUTO' && $reviewAutoReleaseMinutes !== null) {
            throw new \UnexpectedValueException('RSS newsletter reviewAutoReleaseMinutes must be null for automatic release.');
        }
        if ($reviewAutoReleaseMinutes !== null && ($reviewAutoReleaseMinutes < 15 || $reviewAutoReleaseMinutes > 10080)) {
            throw new \UnexpectedValueException('RSS newsletter reviewAutoReleaseMinutes is outside the supported range.');
        }

        $schedule = $this->sanitize_rss_newsletter_schedule($payload['schedule'], $triggerMode);
        $maxItemsPerIssue = $payload['maxItemsPerIssue'];
        if ($maxItemsPerIssue < 1 || $maxItemsPerIssue > 20) {
            throw new \UnexpectedValueException('RSS newsletter maxItemsPerIssue is outside the supported range.');
        }

        $htmlContent = isset($current['htmlContent']) && $current['htmlContent'] === $payload['htmlContent']
            ? $current['htmlContent']
            : $this->sanitize_rss_newsletter_html($payload['htmlContent']);
        $siteUrl = $payload['siteUrl'] === null
            ? null
            : $this->sanitize_rss_newsletter_url($payload['siteUrl'], 'RSS newsletter siteUrl');

        return [
            'id'                       => $expectedId,
            'name'                     => $name,
            'sourceUrl'                => $this->sanitize_rss_newsletter_url($payload['sourceUrl'], 'RSS newsletter sourceUrl'),
            'siteUrl'                  => $siteUrl,
            'feedUrl'                  => $this->sanitize_rss_newsletter_url($payload['feedUrl'], 'RSS newsletter feedUrl'),
            'feedTitle'                => $payload['feedTitle'] === null ? null : $this->forwarded_text($payload['feedTitle'], 'RSS newsletter feedTitle', self::TEXT_MAX_LENGTH),
            'triggerMode'              => $triggerMode,
            'schedule'                 => $schedule,
            'minItems'                 => $minItems,
            'thresholdMaxAgeDays'      => $thresholdMaxAgeDays,
            'releasePolicy'            => $releasePolicy,
            'reviewAutoReleaseMinutes' => $reviewAutoReleaseMinutes,
            'segmentId'                => $payload['segmentId'] === null ? null : $this->uuid_value($payload['segmentId'], 'RSS newsletter segmentId'),
            'senderProfileId'          => $senderProfileId,
            'topicId'                => $topicId,
            'subjectPattern'           => $subjectPattern,
            'htmlContent'              => $htmlContent,
            'cssContent'               => $this->forwarded_text($payload['cssContent'], 'RSS newsletter cssContent', 1000000, true),
            'maxItemsPerIssue'         => $maxItemsPerIssue,
        ];
    }

    /**
     * @param mixed $schedule
     */
    private function sanitize_rss_newsletter_schedule($schedule, string $triggerMode): ?string
    {
        if ($triggerMode !== 'SCHEDULE') {
            if ($schedule !== null) {
                throw new \UnexpectedValueException('RSS newsletter schedule must be null outside scheduled delivery.');
            }

            return null;
        }

        if (! is_string($schedule)) {
            throw new \UnexpectedValueException('RSS newsletter schedule is required for scheduled delivery.');
        }

        $decoded = json_decode($schedule, true);
        if (! is_array($decoded)) {
            throw new \UnexpectedValueException('RSS newsletter schedule must be valid JSON.');
        }
        $this->require_exact_payload_keys($decoded, ['freq', 'time', 'weekdays', 'dayOfMonth', 'zone'], 'RSS newsletter schedule');

        foreach (['freq', 'time', 'zone'] as $stringField) {
            if (! is_string($decoded[$stringField])) {
                throw new \UnexpectedValueException('RSS newsletter schedule text fields must be strings.');
            }
        }
        $frequency = sanitize_text_field($decoded['freq']);
        $time = sanitize_text_field($decoded['time']);
        $zone = sanitize_text_field($decoded['zone']);
        if (! in_array($frequency, ['DAILY', 'WEEKLY', 'MONTHLY'], true) || ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time) || $zone === '') {
            throw new \UnexpectedValueException('RSS newsletter schedule frequency, time, or zone is invalid.');
        }
        $weekdaysAreList = is_array($decoded['weekdays'])
            && ($decoded['weekdays'] === []
                || array_keys($decoded['weekdays']) === range(0, count($decoded['weekdays']) - 1));
        if (! $weekdaysAreList || ! is_int($decoded['dayOfMonth'])) {
            throw new \UnexpectedValueException('RSS newsletter schedule weekdays or dayOfMonth has an invalid type.');
        }

        $weekdays = array_values(array_map(static function ($weekday): int {
            if (! is_int($weekday) || $weekday < 1 || $weekday > 7) {
                throw new \UnexpectedValueException('RSS newsletter schedule weekdays must be integers from 1 to 7.');
            }

            return $weekday;
        }, $decoded['weekdays']));
        if (($frequency === 'WEEKLY' && $weekdays === []) || ($frequency !== 'WEEKLY' && $weekdays !== [])) {
            throw new \UnexpectedValueException('RSS newsletter schedule weekdays do not match the selected frequency.');
        }
        if (count(array_unique($weekdays)) !== count($weekdays)) {
            throw new \UnexpectedValueException('RSS newsletter schedule weekdays must not contain duplicates.');
        }
        if ($decoded['dayOfMonth'] < 1 || $decoded['dayOfMonth'] > 31) {
            throw new \UnexpectedValueException('RSS newsletter schedule dayOfMonth is outside the supported range.');
        }

        return $schedule;
    }

    private function sanitize_rss_newsletter_url(string $url, string $context): string
    {
        $scheme = wp_parse_url($url, PHP_URL_SCHEME);
        $host = wp_parse_url($url, PHP_URL_HOST);

        if (preg_match('/[\s\x00-\x1F\x7F]/', $url) === 1
            || ! in_array(is_string($scheme) ? strtolower($scheme) : '', ['http', 'https'], true)
            || ! is_string($host)
            || $host === '') {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Context is a fixed internal contract label.
            throw new \UnexpectedValueException($context . ' must be an absolute HTTP or HTTPS URL.');
        }

        // Stored feed and site URLs are forwarded unchanged so saving an unedited newsletter keeps them intact.
        return $url;
    }

    private function sanitize_rss_newsletter_html(string $htmlContent): string
    {
        if (substr_count($htmlContent, 'data-md-rss-items=') !== 1) {
            throw new \UnexpectedValueException('RSS newsletter htmlContent must contain exactly one RSS items block.');
        }

        $sanitizedHtml = wp_kses($htmlContent, [
            'p'   => [],
            'br'  => [],
            'div' => ['data-md-rss-items' => true],
        ]);

        if ($sanitizedHtml !== $htmlContent || substr_count($sanitizedHtml, 'data-md-rss-items=') !== 1) {
            throw new \UnexpectedValueException('RSS newsletter htmlContent contains unsupported markup.');
        }

        return $sanitizedHtml;
    }

    /**
     * Validates text that is forwarded unchanged to Maildroppa. WordPress text sanitizers would rewrite stored
     * subscriber data (for example drop "%20", "<…>" or non-ASCII address parts), so invalid input is rejected
     * instead of altered. Output is escaped where it is rendered.
     *
     * @param mixed $value
     */
    private function forwarded_text($value, string $context, int $maxLength, bool $multiline = false): string
    {
        $controlCharacters = $multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';

        if (! is_string($value)
            || wp_check_invalid_utf8($value) !== $value
            || preg_match($controlCharacters, $value) === 1
            || mb_strlen($value) > $maxLength) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Context is a fixed internal contract label.
            throw new \UnexpectedValueException($context . ' must be valid text of at most ' . $maxLength . ' characters.');
        }

        return $value;
    }

    /**
     * @param mixed $value
     */
    private function non_empty_forwarded_text($value, string $context, int $maxLength): string
    {
        $text = $this->forwarded_text($value, $context, $maxLength);

        if (trim($text) === '') {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Context is a fixed internal contract label.
            throw new \UnexpectedValueException($context . ' is required.');
        }

        return $text;
    }

    /**
     * Maildroppa validates addresses itself (including internationalized ones), so only the basic shape is checked.
     *
     * @param mixed $value
     */
    private function forwarded_email($value): string
    {
        $email = $this->forwarded_text($value, 'Email address', self::TEXT_MAX_LENGTH);

        if (preg_match('/^[^\s@]+@[^\s@]+$/u', $email) !== 1) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is serialized and escaped by the REST error response.
            throw new \UnexpectedValueException(Translations::text('validEmailRequired'));
        }

        return $email;
    }

    /**
     * @param mixed $value
     */
    private function uuid_value($value, string $context): string
    {
        if (! is_string($value) || ! $this->is_maildroppa_uuid($value)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Context is a fixed internal contract label.
            throw new \UnexpectedValueException($context . ' must be a UUID.');
        }

        return $value;
    }

    /**
     * @param array<string,mixed> $payload
     * @param string[] $expectedKeys
     */
    private function require_response_fields(array $payload, array $expectedKeys, string $context): void
    {
        if (array_diff($expectedKeys, array_keys($payload)) !== []) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal contract label serialized through REST.
            throw new \UnexpectedValueException($context . ' has missing fields.');
        }
    }

    private function require_exact_payload_keys(array $payload, array $expectedKeys, string $context): void
    {
        $actualKeys = array_keys($payload);
        sort($actualKeys);
        sort($expectedKeys);

        if ($actualKeys !== $expectedKeys) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Contract diagnostics are serialized and escaped by the REST error response.
            throw new \UnexpectedValueException($context . ' must contain exactly: ' . implode(', ', $expectedKeys) . '.');
        }
    }

    /**
     * @param array<mixed> $values
     */
    private function is_list(array $values): bool
    {
        return $values === [] || array_keys($values) === range(0, count($values) - 1);
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function sanitize_segment_payload(array $payload): array
    {
        $this->require_exact_payload_keys($payload, ['name', 'expression'], 'Segment');
        if (! is_array($payload['expression'])) {
            throw new \UnexpectedValueException('Segment expression must be an object.');
        }

        return [
            'name'       => $this->non_empty_forwarded_text($payload['name'], 'Segment name', self::TEXT_MAX_LENGTH),
            'expression' => $this->sanitize_filter_expression_payload($payload['expression']),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function subscriber_query(WP_REST_Request $request, bool $includePagination): array
    {
        $query = [];

        $searchQuery = $request->get_param('query');
        if ($searchQuery !== null && $searchQuery !== '') {
            $query['query'] = $this->forwarded_text($searchQuery, 'Subscriber search', self::TEXT_MAX_LENGTH);
        }

        $status = $request->get_param('status');
        if ($status !== null && $status !== '') {
            $query['status'] = $this->forwarded_text($status, 'Subscriber status filter', 50);
        }

        if (! $includePagination) {
            return $query;
        }

        $pageNumber = $request->get_param('pageNumber');
        if ($pageNumber !== null && $pageNumber !== '') {
            $query['pageNumber'] = max(1, (int) $pageNumber);
        }

        $pageSize = $request->get_param('pageSize');
        if ($pageSize !== null && $pageSize !== '') {
            $query['pageSize'] = min(200, max(1, (int) $pageSize));
        }

        return $query;
    }

    /**
     * @return array{pageNumber:int,pageSize:int}
     */
    private function pagination_query(WP_REST_Request $request): array
    {
        $pageNumber = $request->get_param('pageNumber');
        $pageSize = $request->get_param('pageSize');

        return [
            'pageNumber' => $pageNumber === null || $pageNumber === '' ? 1 : max(1, (int) $pageNumber),
            'pageSize'   => $pageSize === null || $pageSize === '' ? 10 : min(200, max(1, (int) $pageSize)),
        ];
    }

    /**
     * @param array<string,mixed> $result
     * @return WP_REST_Response|WP_Error
     */
    private function as_rest_response(array $result)
    {
        if (! empty($result['ok'])) {
            $response = new WP_REST_Response($result['data'], (int) $result['status']);

            if (isset($result['headers']) && is_array($result['headers'])) {
                foreach (['etag' => 'ETag', 'cache-control' => 'Cache-Control'] as $headerKey => $headerName) {
                    if (isset($result['headers'][$headerKey]) && is_string($result['headers'][$headerKey]) && $result['headers'][$headerKey] !== '') {
                        $response->header($headerName, $result['headers'][$headerKey]);
                    }
                }
            }

            return $response;
        }

        $message = Translations::text('requestFailed');
        $status  = isset($result['status']) ? (int) $result['status'] : 500;
        $errors  = [];
        $errorId = '';
        $errorType = 'request';

        if (isset($result['error']) && is_array($result['error'])) {
            if (isset($result['error']['message']) && is_string($result['error']['message'])) {
                $message = $result['error']['message'];
            }

            if (isset($result['error']['validationErrors']) && is_array($result['error']['validationErrors'])) {
                $errors = $result['error']['validationErrors'];
            }

            if (isset($result['error']['errorId']) && is_string($result['error']['errorId'])) {
                $errorId = $result['error']['errorId'];
            }

            if (isset($result['error']['errorType']) && is_string($result['error']['errorType'])) {
                $errorType = $result['error']['errorType'];
            }
        }

        if (isset($result['retryAfterUtc'])) {
            $message .= ' ' . __('Next retry', 'maildroppa') . ': ' . wp_date(get_option('date_format') . ' ' . get_option('time_format'), $result['retryAfterUtc']);
        }
        return new WP_Error('maildroppa_api_error', $message, [
            'status'           => $status,
            'validationErrors' => $errors,
            'errorId'          => $errorId,
            'errorType'        => $errorType,
            'retryAfterUtc'    => $result['retryAfterUtc'] ?? null,
            'response'         => isset($result['data']) ? $result['data'] : null,
        ]);
    }
}
