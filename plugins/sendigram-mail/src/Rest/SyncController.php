<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail\Rest;

use SendigramMail\Api\Client;
use SendigramMail\Settings;
use SendigramMail\Sync\Confirmer;
use SendigramMail\Sync\ImportLog;
use SendigramMail\Sync\Runner;
use SendigramMail\Sync\SyncState;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for the users-sync resource (sendigram-mail/v1/sync).
 * Thin transport: capability check, gather options, kick the background runner.
 */
class SyncController
{
    /** @var string */
    public const REST_NAMESPACE = 'sendigram-mail/v1';

    /** @var string */
    private const OPTIONS_TRANSIENT = 'sendigram_mail_sync_options';

    /**
     * Fixed WordPress user fields offered as mapping sources (left column).
     *
     * @var array<int,array<string,string>>
     */
    private const WP_FIELDS = [
        ['key' => 'first_name', 'label' => 'First name'],
        ['key' => 'last_name', 'label' => 'Last name'],
        ['key' => 'display_name', 'label' => 'Display name'],
        ['key' => 'user_login', 'label' => 'Username'],
        ['key' => 'nickname', 'label' => 'Nickname'],
        ['key' => 'user_url', 'label' => 'Website'],
        ['key' => 'user_registered', 'label' => 'Registered date'],
        ['key' => 'description', 'label' => 'Biography'],
        ['key' => 'roles', 'label' => 'Roles'],
    ];

    public function register(): void
    {
        add_action('rest_api_init', [$this, 'registerRoutes']);
    }

    public function registerRoutes(): void
    {
        register_rest_route(self::REST_NAMESPACE, '/sync/options', [
            'methods' => 'GET',
            'callback' => [$this, 'getOptions'],
            'permission_callback' => [$this, 'checkPermission'],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/sync', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'getStatus'],
                'permission_callback' => [$this, 'checkPermission'],
            ],
            [
                'methods' => 'POST',
                'callback' => [$this, 'start'],
                'permission_callback' => [$this, 'checkPermission'],
            ],
            [
                'methods' => 'DELETE',
                'callback' => [$this, 'cancel'],
                'permission_callback' => [$this, 'checkPermission'],
            ],
        ]);
    }

    public function checkPermission(): bool
    {
        return current_user_can('manage_options');
    }

    /**
     * Roles (+ counts), WP fields, and the cached Sendigram groups/attributes.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function getOptions()
    {
        $remote = $this->remoteOptions();
        if (is_wp_error($remote)) {
            return $remote;
        }

        return new WP_REST_Response([
            'roles' => $this->roles(),
            'wpFields' => self::WP_FIELDS,
            'groups' => $remote['groups'],
            'attributes' => $remote['attributes'],
        ], 200);
    }

    /**
     * Returns the Sendigram groups + attributes, from the 15-min transient cache
     * or freshly fetched. Returns ['groups'=>[], 'attributes'=>[]] or a WP_Error
     * when the API is unreachable. Used by both getOptions() and start() so the
     * system-attribute keys are always available, even if the cache expired.
     *
     * @return array<string,mixed>|WP_Error
     */
    private function remoteOptions()
    {
        $remote = get_transient(self::OPTIONS_TRANSIENT);
        if (is_array($remote)) {
            return $remote;
        }

        $settings = new Settings();
        $client = new Client($settings->getApiBaseUrl(), $settings->getApiKey());
        $groups = $client->listGroups();
        $fields = $client->listFields();

        if (is_wp_error($groups) || is_wp_error($fields)) {
            $err = is_wp_error($groups) ? $groups : $fields;
            $httpStatus = (int) ($err->get_error_data()['http_status'] ?? 0);

            // 401/403 means the stored token was rejected (revoked, expired, or
            // lost its ability). Drop the active flag so the UI falls back to the
            // "not connected" state and prompts for a fresh key, and signal the
            // access error with a distinct code the frontend can branch on.
            if (in_array($httpStatus, [401, 403], true)) {
                $settings->save($settings->getApiKey(), false);

                return new WP_Error(
                    'sendigram_mail_token_invalid',
                    __('Sendigram rejected the API key. Please enter a new one.', 'sendigram-mail'),
                    ['status' => 403]
                );
            }

            return new WP_Error(
                'sendigram_mail_sync_options_failed',
                __('Could not load groups and attributes from Sendigram.', 'sendigram-mail'),
                ['status' => 502]
            );
        }

        $remote = ['groups' => $groups, 'attributes' => $fields];
        set_transient(self::OPTIONS_TRANSIENT, $remote, 15 * MINUTE_IN_SECONDS);

        return $remote;
    }

    /**
     * Validates the run, stores it, schedules the background runner.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function start(WP_REST_Request $request)
    {
        $roles = array_values(array_filter(array_map('sanitize_key', (array) $request->get_param('roles'))));
        $groups = array_values(array_map('intval', (array) $request->get_param('groups')));
        $mappingRaw = (array) $request->get_param('mapping');

        // Default to true when the param is absent: a missing flag must mean
        // "update", matching the prior behavior and the EMS default. Only an
        // explicit falsey value disables updating existing contacts.
        $rawUpdateExisting = $request->get_param('update_existing');
        $updateExisting = $rawUpdateExisting === null ? true : rest_sanitize_boolean($rawUpdateExisting);

        if (!$roles) {
            return new WP_Error(
                'sendigram_mail_empty_role',
                __('Please select at least one user role.', 'sendigram-mail'),
                ['status' => 400]
            );
        }

        // Sanitize mapping: sendigramAttributeKey => wpFieldKey. Reject duplicate targets.
        $mapping = [];
        foreach ($mappingRaw as $target => $wpField) {
            $target = sanitize_key((string) $target);
            $wpField = sanitize_key((string) $wpField);
            if ($target === '' || $wpField === '') {
                continue;
            }
            if (isset($mapping[$target])) {
                return new WP_Error(
                    'sendigram_mail_attr_duplicated',
                    __('Each Sendigram attribute can be mapped only once.', 'sendigram-mail'),
                    ['status' => 400]
                );
            }
            $mapping[$target] = $wpField;
        }

        // Only a run that is still being advanced may block a new one. A stale
        // run is one nothing is driving any more — WP-Cron never delivered the
        // event, or the batch process died — and refusing to start because of it
        // would lock the feature out permanently, since the guard itself is what
        // keeps the dead run in place. start() overwrites the state wholesale,
        // so taking over needs no separate reset; the old run's batch log stays
        // under its own run_id.
        $state = new SyncState();
        if ($state->isRunning() && !$state->isStale()) {
            return new WP_Error(
                'sendigram_mail_sync_running',
                __('A synchronization is already in progress.', 'sendigram-mail'),
                ['status' => 409]
            );
        }

        $remote = $this->remoteOptions();
        if (is_wp_error($remote)) {
            return $remote;
        }

        $systemKeys = [];
        foreach (($remote['attributes'] ?? []) as $attr) {
            if (!empty($attr['system'])) {
                $systemKeys[] = (string) $attr['key'];
            }
        }

        $total = $this->countUsers($roles);
        $state->start($roles, $groups, $mapping, $systemKeys, $total, $updateExisting);

        (new Runner())->schedule();

        return new WP_REST_Response(['status' => 'queued', 'total' => $total], 200);
    }

    public function getStatus(): WP_REST_Response
    {
        // Doubles as the driver for sites where WP-Cron never delivers: while
        // the modal is open its poll loop is the only regular signal reaching
        // the plugin, so it is what advances the run. No-ops when the cron
        // event is on time, which is every healthy site.
        (new Runner())->driveIfCronIsLate();

        // Pull fallback: confirm batches whose completion webhook has not
        // arrived (throttled inside — the modal polls every 2s). Runs before
        // the summary below so a confirmation is visible to the same poll
        // that triggered it.
        (new Confirmer())->sweepThrottled();

        $status = (new SyncState())->publicStatus();
        $status['cronFallback'] = Runner::cronFallbackInUse();

        $runId = (string) ($status['run_id'] ?? '');
        if ($runId !== '') {
            $summary = ImportLog::runSummary($runId);
            $status['lastRun'] = [
                'runId'      => $runId,
                'dispatched' => (int) $status['sent'],
                'batches'    => [
                    'total'     => $summary['total'],
                    'confirmed' => $summary['confirmed'],
                    'pending'   => $summary['pending'],
                    'stale'     => $summary['stale'],
                ],
                'totals'     => [
                    'created' => $summary['created'],
                    'updated' => $summary['updated'],
                    'skipped' => $summary['skipped'],
                    'failed'  => $summary['failed'],
                ],
            ];
        }

        return new WP_REST_Response($status, 200);
    }

    public function cancel(): WP_REST_Response
    {
        $state = new SyncState();
        $state->requestCancel();

        // The cancel flag is only ever observed by the next batch, so when no
        // batch is coming the status would stay stuck on a non-terminal value.
        // That covers a missing event (stranded by a deactivation) and an event
        // left overdue because cron is not delivering — the case the previous
        // `!wp_next_scheduled()` check missed, since an undelivered event is
        // still very much scheduled. isProcessing() keeps this from cancelling
        // out from under a batch that is running right now; that batch will see
        // the flag itself and finalize.
        if ($state->isRunning() && Runner::cronIsLate() && !Runner::isProcessing()) {
            $state->update(['status' => 'cancelled']);
        }

        return new WP_REST_Response($state->publicStatus(), 200);
    }

    /**
     * Roles with user counts.
     *
     * @return array<int,array<string,mixed>>
     */
    private function roles(): array
    {
        $counts = count_users();
        $byRole = $counts['avail_roles'] ?? [];
        $out = [];
        foreach (wp_roles()->roles as $slug => $info) {
            $out[] = [
                'slug' => $slug,
                'label' => translate_user_role($info['name']),
                'count' => (int) ($byRole[$slug] ?? 0),
            ];
        }

        return $out;
    }

    /** @param array<int,string> $roles */
    private function countUsers(array $roles): int
    {
        $q = new \WP_User_Query([
            'role__in' => $roles,
            'fields' => 'ID',
            'number' => 1,
            'count_total' => true,
        ]);

        return (int) $q->get_total();
    }

}
