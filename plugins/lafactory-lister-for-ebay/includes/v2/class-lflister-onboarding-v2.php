<?php
defined('ABSPATH') || exit;

/**
 * Onboarding v2 wizard.
 *
 * No feature flag: active at first login. When the user has already completed
 * it (user_meta lflister_onboarding_done = '1') or explicitly asked to skip through
 * ?skip_onboarding=1, there is no redirect.
 *
 * This class:
 * Hooks admin_init for the conditional redirect to ?page=lflister-onboarding.
 * Registers the hidden submenu ?page=lflister-onboarding.
 * Registers the REST routes:
 *     POST /lflister/v1/onboarding/save-step       - {step:int, data:object}
 *     POST /lflister/v1/onboarding/complete        - flip the done flag
 * 6 steps: welcome, woo-check, sync-direction, sample-import, personalize, done.
 *
 * Capability: manage_lflister.
 *
 * The wizard journal (`lflister_onboarding_state`) is only a trace, kept to
 * re-display the journey. Each step writes into the storage the rest of the
 * plugin really reads, through LFLISTER_Settings_V2::set_*: the sync cadence and
 * its cron schedule and the sync direction. Step 4
 * schedules a real import.
 *
 * The vocabularies (direction, cadence) are those of
 * LFLISTER_Settings_V2, which is the reference.
 */
class LFLISTER_Onboarding_V2 {

    const ASSET_HANDLE = 'lflister-v2-onboarding';
    const PARENT_SLUG  = 'lflister-dashboard';
    const SLUG         = 'lflister-onboarding';
    const SKIPPED_META = 'lflister_onboarding_skipped';
    const SKIP_NONCE_ACTION = 'lflister_skip_onboarding';

    /** State of the starter import (step 4), per user. */
    const SAMPLE_META = 'lflister_onboarding_sample_import';
    const SAMPLE_HOOK = 'lflister_onboarding_sample_import';
    const SAMPLE_MAX  = 50;

    /**
     * Hyphenated direction values that an existing `lflister_onboarding_state` may
     * hold. They are valid nowhere else: they are translated instead of thrown
     * away, otherwise a merchant resuming a journey in progress sees their
     * choice fall back to the default.
     */
    const DIRECTION_ALIASES = [
        'woo-to-ebay' => 'woo_to_ebay',
        'ebay-to-woo' => 'ebay_to_woo',
    ];

    public static function init(): void {
        add_action('admin_init', [self::class, 'maybe_redirect']);
        add_action('admin_menu', [self::class, 'register_menu'], 99);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_assets']);
        add_action('rest_api_init', [self::class, 'register_routes']);
    }

    // - Vocabularies, borrowed from LFLISTER_Settings_V2 when it is loaded -----

    public static function directions(): array {
        return class_exists('LFLISTER_Settings_V2')
            ? LFLISTER_Settings_V2::SYNC_DIRECTIONS
            : ['woo_to_ebay', 'ebay_to_woo', 'bidirectional'];
    }

    /**
     * Accepted vocabulary: every cadence the plugin can schedule, those of
     * the classic Settings page (30min, 2h, 4h, 12h) included. The step's
     * select pre-selects such a value, and refusing it here turned it into
     * 'disabled' and unscheduled the sync site-wide.
     */
    public static function cadences(): array {
        $base = class_exists('LFLISTER_Settings_V2')
            ? LFLISTER_Settings_V2::SYNC_CADENCES
            : ['disabled', '15m', '1h', '6h', 'daily'];
        $classic = class_exists('LFLISTER_Settings') ? array_keys(LFLISTER_Settings::SYNC_INTERVAL_SCHEDULES) : [];
        return array_values(array_unique(array_merge($base, array_map('strval', $classic))));
    }

    /**
     * The vocabulary the wizard displays: a deliberate subset, the fine-grained
     * settings live in Settings. The distinction matters: validating against
     * this short list would drop an install already set to '15m' back to
     * 'disabled' as soon as the merchant reopened the wizard.
     */
    public static function cadence_choices(): array {
        return ['disabled', '1h', '6h', 'daily'];
    }


    public static function maybe_redirect(): void {
        if (!is_admin()) return;
        if (wp_doing_ajax()) return;
        if (defined('REST_REQUEST') && REST_REQUEST) return;
        // The capability the wizard page and its REST routes ask for: a role
        // with manage_options alone would land on a page that refuses it.
        if (!current_user_can('manage_lflister')) return;
        // The network screen is no single site's: the wizard is not its door.
        if (is_network_admin()) return;

        $page = LFLISTER_View_Args::page();
        $uid = get_current_user_id();
        if ($uid <= 0) return;

        // The skip link is signed with its own nonce: an unsigned one is
        // ignored and the wizard stays in place.
        $explicit_skip = false;
        if (isset($_GET['skip_onboarding'], $_GET['_wpnonce'])) {
            $nonce = sanitize_text_field(wp_unslash((string) $_GET['_wpnonce']));
            if (wp_verify_nonce($nonce, self::SKIP_NONCE_ACTION)) {
                $explicit_skip = true;
                update_user_meta($uid, self::SKIPPED_META, '1');
            }
        }

        $done = get_user_meta($uid, 'lflister_onboarding_done', true) === '1';
        $skipped = get_user_meta($uid, self::SKIPPED_META, true) === '1';
        // A request that carries `lflister_action` is a deliberate act the merchant
        // just clicked, and one that carries `lflister_notice` is the ANSWER to such
        // an act. Redirecting either drops it silently: the act never runs, or
        // it runs and the merchant never learns what it said. A link of the
        // wizard itself (`lflister_from=onboarding`) is such a click too.
        $carries_action = LFLISTER_View_Args::key('lflister_action') !== ''
            || LFLISTER_View_Args::key('lflister_notice') !== ''
            || LFLISTER_View_Args::key('lflister_from') === 'onboarding';

        if (!self::should_redirect_state($page, $explicit_skip, $done, $skipped, $carries_action)) return;

        $url = admin_url('admin.php?page=' . self::SLUG);
        wp_safe_redirect($url);
        exit;
    }

    /**
     * $carries_action: the very first button of the wizard, "Connect eBay",
     * points at `lflister-settings&lflister_action=oauth_connect_get`. Sent back here by
     * the rule below, it did nothing at all and the merchant landed on the
     * wizard again: on a brand-new install, step 1 could not be completed and
     * only "Skip for now" moved. Found on a virgin WordPress, 2026-09-20.
     * Letting the request through grants nothing on its own: every lflister_action
     * checks its own nonce and capability where it is handled.
     *
     * The same flag covers `lflister_notice`, the answer of such an act: a refused
     * eBay connection explained itself in a sentence the merchant could act
     * on, and the redirect back ate the sentence along with the page. A button
     * that answers nothing reads as a broken button.
     */
    public static function should_redirect_state(
        string $page,
        bool $explicit_skip,
        bool $done,
        bool $skipped,
        bool $carries_action = false
    ): bool {
        if ($page === self::SLUG || $explicit_skip || $done || $skipped || $carries_action) return false;
        // lflister-network belongs to the network admin, never to a site's wizard.
        if ($page === 'lflister-network') return false;
        return strpos($page, 'lflister-') === 0;
    }

    public static function register_menu(): void {
        // Register as a hidden page: passing null as parent_slug keeps the URL
        // resolvable via admin.php?page=lflister-onboarding without injecting a visible
        // submenu entry. remove_submenu_page is destructive (breaks the URL) and
        // must NOT be used here. LFLISTER_Admin::add_hidden_page() also sets the page
        // title, which core never resolves for a page without a parent.
        if (class_exists('LFLISTER_Admin')) {
            LFLISTER_Admin::add_hidden_page(
                __('Onboarding', 'lafactory-lister-for-ebay'),
                'manage_lflister',
                self::SLUG,
                [self::class, 'render_view']
            );
            return;
        }
        add_submenu_page(
            null,
            __('Onboarding', 'lafactory-lister-for-ebay'),
            __('Onboarding', 'lafactory-lister-for-ebay'),
            'manage_lflister',
            self::SLUG,
            [self::class, 'render_view']
        );
    }

    public static function enqueue_assets($hook): void {
        $page = LFLISTER_View_Args::page();
        if ($page !== self::SLUG) return;

        wp_enqueue_style(
            'lflister-tokens-handoff',
            plugins_url('assets/css/tokens-handoff.css', LFLISTER_FILE),
            [],
            LFLISTER_VERSION
        );
        wp_enqueue_style(
            self::ASSET_HANDLE,
            plugins_url('assets/css/v2/onboarding.css', LFLISTER_FILE),
            ['lflister-tokens-handoff'],
            LFLISTER_VERSION
        );
        wp_enqueue_script(
            self::ASSET_HANDLE,
            plugins_url('assets/js/v2/onboarding.js', LFLISTER_FILE),
            [],
            LFLISTER_VERSION,
            true
        );
        wp_localize_script(self::ASSET_HANDLE, 'LFLISTER_ONBOARDING_CFG', [
            'nonce'    => wp_create_nonce('wp_rest'),
            'rest_url' => esc_url_raw(rest_url('lflister/v1/')),
            'state'    => self::current_state(),
            'sample_max'    => self::SAMPLE_MAX,
            'dashboard_url' => esc_url_raw(admin_url('admin.php?page=lflister-dashboard')),
            'skip_url'      => esc_url_raw(wp_nonce_url(
                admin_url('admin.php?page=lflister-dashboard&skip_onboarding=1'),
                self::SKIP_NONCE_ACTION
            )),
            'l10n'     => [
                'previous'      => __('Previous', 'lafactory-lister-for-ebay'),
                'next'          => __('Next', 'lafactory-lister-for-ebay'),
                'skip'          => __('Skip for now', 'lafactory-lister-for-ebay'),
                'done'          => __('Go to dashboard', 'lafactory-lister-for-ebay'),
                'saving'        => __('Saving…', 'lafactory-lister-for-ebay'),
                'save_failed'   => __('Could not save your progress.', 'lafactory-lister-for-ebay'),
                'step_label'    => __('Step', 'lafactory-lister-for-ebay'),
                'of'            => __('of', 'lafactory-lister-for-ebay'),
                /* translators: %d is the maximum number of listings for the starting batch. */
                'count_clamped' => __('The starting batch is capped at %d listings. We adjusted your value.', 'lafactory-lister-for-ebay'),
                'count_negative'=> __('A negative number of listings is not possible. We set it back to 0.', 'lafactory-lister-for-ebay'),
                'applied'       => __('Applied', 'lafactory-lister-for-ebay'),
                'not_scheduled' => __('Not scheduled', 'lafactory-lister-for-ebay'),
                'none'          => __('None', 'lafactory-lister-for-ebay'),
                'scheduled'     => __('Scheduled', 'lafactory-lister-for-ebay'),
                /* translators: %1$d is a number of listings, %2$s is a status label. */
                'sample_line'   => __('%1$d listings: %2$s', 'lafactory-lister-for-ebay'),
            ],
            // Same labels as the view: the final screen is updated live after
            // each step, it must not speak a different language from the server
            // rendering.
            'labels'   => [
                'cadence' => [
                    'disabled' => __('Disabled', 'lafactory-lister-for-ebay'),
                    '15m'      => __('Every 30 minutes', 'lafactory-lister-for-ebay'),
                    '1h'       => __('Every hour', 'lafactory-lister-for-ebay'),
                    '6h'       => __('Every 6 hours', 'lafactory-lister-for-ebay'),
                    'daily'    => __('Daily', 'lafactory-lister-for-ebay'),
                ],
                'direction' => [
                    'woo_to_ebay'   => __('Woo → eBay', 'lafactory-lister-for-ebay'),
                    'ebay_to_woo'   => __('eBay → Woo', 'lafactory-lister-for-ebay'),
                    'bidirectional' => __('Both ways', 'lafactory-lister-for-ebay'),
                ],
                'sample' => [
                    'queued'             => __('Queued, runs in the background', 'lafactory-lister-for-ebay'),
                    'running'            => __('Running', 'lafactory-lister-for-ebay'),
                    'done'                     => __('Done', 'lafactory-lister-for-ebay'),
                    'partial'                  => __('Partially completed', 'lafactory-lister-for-ebay'),
                    'error'                    => __('Failed', 'lafactory-lister-for-ebay'),
                    'blocked_no_account'       => __('Not scheduled: no eBay account connected', 'lafactory-lister-for-ebay'),
                    'blocked_account_required' => __('Not scheduled: select one eBay account', 'lafactory-lister-for-ebay'),
                    'skipped_zero'       => __('Not requested', 'lafactory-lister-for-ebay'),
                    'skipped'            => __('Not requested', 'lafactory-lister-for-ebay'),
                ],
            ],
        ]);
    }

    public static function register_routes(): void {
        $cap_check = static function () {
            return current_user_can('manage_lflister')
                ? true
                : new WP_Error('lflister_auth_cap_missing', __('Permission denied.', 'lafactory-lister-for-ebay'), ['status' => 403]);
        };
        register_rest_route('lflister/v1', '/onboarding/save-step', [
            'methods'  => 'POST',
            'callback' => [self::class, 'rest_save_step'],
            'permission_callback' => $cap_check,
        ]);
        register_rest_route('lflister/v1', '/onboarding/complete', [
            'methods'  => 'POST',
            'callback' => [self::class, 'rest_complete'],
            'permission_callback' => $cap_check,
        ]);
    }

    public static function rest_save_step(WP_REST_Request $request) {
        if (!current_user_can('manage_lflister')) {
            return new WP_REST_Response([
                'code' => 'lflister_auth_cap_missing', 'message' => __('Permission denied.', 'lafactory-lister-for-ebay'), 'status' => 403,
            ], 403);
        }
        $body = $request->get_json_params();
        if (!is_array($body)) $body = [];
        $step = isset($body['step']) ? (int)$body['step'] : 0;
        if ($step < 1 || $step > 6) {
            return new WP_REST_Response([
                'code' => 'lflister_invalid_step', 'message' => __('Invalid step number.', 'lafactory-lister-for-ebay'), 'status' => 400,
            ], 400);
        }
        $data = isset($body['data']) && is_array($body['data']) ? $body['data'] : [];
        $clean = self::sanitize_step_data($step, $data);

        $uid = get_current_user_id();
        $state = get_user_meta($uid, 'lflister_onboarding_state', true);
        if (!is_array($state)) $state = [];
        $state['step_' . $step] = $clean;
        $state['last_step'] = $step;
        $state['updated_at'] = current_time('mysql');
        update_user_meta($uid, 'lflister_onboarding_state', $state);

        // The journal above is only a trace. The setting goes into the
        // storage the rest of the plugin really reads.
        $applied = self::apply_step($step, $clean);
        // A step applied here is not replayed by rest_complete(): replaying
        // it later would revert what another admin set since, and run the
        // sample import a second time.
        $state['applied_' . $step] = empty($applied) ? 0 : 1;
        update_user_meta($uid, 'lflister_onboarding_state', $state);

        return new WP_REST_Response([
            'ok'      => true,
            'step'    => $step,
            'state'   => $state,
            'applied' => $applied,
            'summary' => self::get_summary(),
        ], 200);
    }

    public static function rest_complete(WP_REST_Request $request) {
        if (!current_user_can('manage_lflister')) {
            return new WP_REST_Response([
                'code' => 'lflister_auth_cap_missing', 'message' => __('Permission denied.', 'lafactory-lister-for-ebay'), 'status' => 403,
            ], 403);
        }
        $uid = get_current_user_id();

        // Full replay on completion. The per-step autosave may have
        // failed (network dropped, tab closed on a step), and a merchant who
        // jumps straight to the end must not leave behind a filled journal and
        // untouched settings.
        $state = get_user_meta($uid, 'lflister_onboarding_state', true);
        if (!is_array($state)) $state = [];
        $applied = [];
        foreach ([3, 4, 5] as $step) {
            $key = 'step_' . $step;
            if (!isset($state[$key]) || !is_array($state[$key])) continue;
            // Already applied by its own save: not replayed.
            if (!empty($state['applied_' . $step])) continue;
            $applied = array_merge($applied, self::apply_step($step, $state[$key]));
        }

        update_user_meta($uid, 'lflister_onboarding_done', '1');
        delete_user_meta($uid, self::SKIPPED_META);
        return new WP_REST_Response([
            'ok'      => true,
            'applied' => $applied,
            'summary' => self::get_summary(),
        ], 200);
    }

    // - Writing into the real storage ------------------------------------

    /**
     * Applies a step to the options / user_meta the plugin really reads.
     * Idempotent: replaying the same step produces the same state.
     *
     * @return array<string,mixed> what was actually written.
     */
    public static function apply_step(int $step, array $clean): array {
        $applied = [];

        switch ($step) {
            case 3:
                if (isset($clean['cadence']) && class_exists('LFLISTER_Settings_V2')
                    && LFLISTER_Settings_V2::set_cadence((string) $clean['cadence'])) {
                    $applied['cadence'] = (string) $clean['cadence'];
                    // The schedule set_cadence() really created.
                    $applied['cron_schedule'] = LFLISTER_Settings::cron_schedule_for_interval((string) $clean['cadence']);
                }
                if (isset($clean['direction']) && class_exists('LFLISTER_Settings_V2')
                    && LFLISTER_Settings_V2::set_direction((string) $clean['direction'])) {
                    $applied['direction'] = (string) $clean['direction'];
                }
                break;

            case 4:
                $applied['sample_import'] = self::schedule_sample_import(
                    (int) ($clean['count'] ?? 0),
                    (int) ($clean['account_id'] ?? 0)
                );
                break;

        }

        return $applied;
    }

    /**
     * Step 4: schedules the real import of the starter batch.
     *
     * The import goes through a one-off cron event, never through the
     * merchant's own request: GetSellerList plus one GetItem per listing is an
     * API call inside a user request, which is not acceptable in an admin page.
     * When no eBay account is connected nothing is promised: the status says so
     * and the final screen displays it.
     *
     * @return array<string,mixed> status readable by the view.
     */
    public static function schedule_sample_import(int $count, int $account_id = 0): array {
        $uid = get_current_user_id();
        $count = max(0, min(self::SAMPLE_MAX, $count));
        $account_id = self::resolve_sample_account_id($account_id);

        $status = [
            'requested'  => $count,
            'account_id' => $account_id,
            'status'     => 'skipped',
            'imported'   => 0,
            'queued'     => 0,
            'error'      => '',
            'updated_at' => current_time('mysql'),
        ];

        if ($uid <= 0) return $status;

        if ($count <= 0) {
            $status['status'] = 'skipped_zero';
        } elseif ($account_id <= 0) {
            $status['status'] = 'blocked_account_required';
            $status['error'] = __('Select one connected eBay account for the sample import.', 'lafactory-lister-for-ebay');
        } else {
            wp_clear_scheduled_hook(self::SAMPLE_HOOK, [$uid]);
            $scheduled = wp_schedule_single_event(time() + 30, self::SAMPLE_HOOK, [$uid]);
            if ($scheduled === false) {
                $status['status'] = 'error';
                $status['error'] = __('The sample import could not be scheduled.', 'lafactory-lister-for-ebay');
            } else {
                $status['status'] = 'queued';
            }
        }

        update_user_meta($uid, self::SAMPLE_META, $status);
        return $status;
    }

    /**
     * Cron callback of the starter import. Runs outside the admin request.
     */
    public static function run_sample_import($user_id = 0): void {
        $uid = (int) $user_id;
        if ($uid <= 0) return;

        $status = get_user_meta($uid, self::SAMPLE_META, true);
        if (!is_array($status)) $status = [];
        $count = max(0, min(self::SAMPLE_MAX, (int) ($status['requested'] ?? 0)));
        $account_id = self::resolve_sample_account_id((int) ($status['account_id'] ?? 0));
        if ($count <= 0) return;
        if ($account_id <= 0) {
            $status['status'] = 'error';
            $status['error'] = __('The sample import has no unambiguous eBay account.', 'lafactory-lister-for-ebay');
            $status['updated_at'] = current_time('mysql');
            update_user_meta($uid, self::SAMPLE_META, $status);
            return;
        }

        $status['account_id'] = $account_id;
        $status['status'] = 'running';
        $status['updated_at'] = current_time('mysql');
        update_user_meta($uid, self::SAMPLE_META, $status);

        try {
            $queued = LFLISTER_Import::queue_items(
                1,
                $count,
                0,
                LFLISTER_Import::QUEUE_LOOKBACK_DAYS,
                $account_id
            );
            $result = LFLISTER_Import::process_queue($count, $account_id);
            $status['queued']   = (int) ($queued['queued'] ?? 0);
            $status['imported'] = (int) ($result['imported'] ?? 0);

            $errors = [];
            foreach (array_merge((array) ($queued['errors'] ?? []), (array) ($result['errors'] ?? [])) as $error) {
                if (is_scalar($error) && (string) $error !== '') $errors[] = (string) $error;
            }
            $status['error'] = implode(' | ', $errors);
            if ($errors) {
                $status['status'] = ($status['queued'] > 0 || $status['imported'] > 0) ? 'partial' : 'error';
            } else {
                $status['status'] = 'done';
            }
        } catch (\Throwable $e) {
            $status['status'] = 'error';
            $status['error']  = $e->getMessage();
            lflister_log('[LaFactory Lister WC][onboarding] sample import failed : ' . $e->getMessage());
        }

        $status['updated_at'] = current_time('mysql');
        update_user_meta($uid, self::SAMPLE_META, $status);
    }

    private static function resolve_sample_account_id(int $account_id): int {
        if (!class_exists('LFLISTER_OAuth')) return 0;

        if ($account_id > 0) {
            $row = LFLISTER_OAuth::get_account($account_id);
            return $row && !empty($row['access_token']) ? $account_id : 0;
        }

        $connected = [];
        foreach (LFLISTER_OAuth::get_accounts() as $row) {
            if (!empty($row['access_token'])) $connected[] = $row;
        }
        if (count($connected) === 1) return (int) ($connected[0]['account_id'] ?? 0);
        foreach ($connected as $row) {
            if ((string) ($row['is_default'] ?? 'N') === 'Y') {
                return (int) ($row['account_id'] ?? 0);
            }
        }
        return 0;
    }

    public static function has_connected_account(): bool {
        if (!class_exists('LFLISTER_OAuth')) return false;
        foreach (LFLISTER_OAuth::get_accounts() as $row) {
            if (!empty($row['access_token'])) return true;
        }
        return false;
    }

    // ── Reading the real storage (view, JS) ───────────────────────────────

    /**
     * What the plugin will really apply, read where the plugin reads it. It
     * pre-fills the wizard (otherwise stepping back would overwrite the
     * merchant's choice with the template defaults) and keeps the final
     * screen accurate.
     *
     * @return array<string,mixed>
     */
    public static function get_summary(): array {
        // The cadence as it stands: an install set to '15m' from the Settings
        // page yields a value the wizard does not expose, and it is deliberately
        // displayed as is rather than brought back to a default.
        $cadence = (string) get_option('lflister_sync_interval', 'disabled');

        $direction = sanitize_key((string) get_option('lflister_sync_direction', 'bidirectional'));
        if (!in_array($direction, self::directions(), true)) $direction = 'bidirectional';

        $uid = get_current_user_id();

        $sample = $uid ? get_user_meta($uid, self::SAMPLE_META, true) : [];
        if (!is_array($sample)) $sample = [];

        $next_run = (int) wp_next_scheduled('lflister_cron_sync');

        return [
            'cadence'        => $cadence,
            'cron_scheduled' => (bool) $next_run,
            'cron_next_run'  => $next_run,
            // Formatted on the server side: the timezone and the date format are
            // the site's, the JS has no business guessing them again.
            'cron_next_display' => $next_run
                ? sprintf(
                    /* translators: %s is a date and time. */
                    __('Next run: %s', 'lafactory-lister-for-ebay'), esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $next_run)))
                : __('Not scheduled', 'lafactory-lister-for-ebay'),
            'direction'      => $direction,
            'sample_import'  => $sample,
            'has_account'    => self::has_connected_account(),
        ];
    }

    private static function sanitize_step_data(int $step, array $data): array {
        $out = [];
        switch ($step) {
            case 3:
                $direction = isset($data['direction']) ? sanitize_key((string)$data['direction']) : '';
                // Hyphenated aliases map to the canonical values of
                // LFLISTER_Settings_V2::SYNC_DIRECTIONS.
                $direction = self::DIRECTION_ALIASES[$direction] ?? $direction;
                $cadence   = isset($data['cadence']) ? sanitize_key((string)$data['cadence']) : '';
                // Only a value that was sent AND is valid is written: a
                // missing or unknown one leaves the site setting as it is,
                // never 'disabled' or 'bidirectional' by default.
                if (in_array($direction, self::directions(), true)) {
                    $out['direction'] = $direction;
                }
                if (in_array($cadence, self::cadences(), true)) {
                    $out['cadence'] = $cadence;
                }
                break;
            case 4:
                $count = isset($data['count']) ? (int)$data['count'] : 0;
                $clamped = max(0, min(self::SAMPLE_MAX, $count));
                $out['count'] = $clamped;
                $out['account_id'] = isset($data['account_id']) ? absint($data['account_id']) : 0;
                // The client clamps the count and announces it; the server
                // reports the clamp too, so a direct API call knows it.
                if ($clamped !== $count) $out['count_clamped_from'] = $count;
                break;
            default:
                foreach ($data as $k => $v) {
                    $key = sanitize_key((string)$k);
                    if (is_scalar($v)) {
                        $out[$key] = wp_strip_all_tags((string)$v);
                    }
                }
                break;
        }
        return $out;
    }

    private static function current_state(): array {
        $uid = get_current_user_id();
        $state = get_user_meta($uid, 'lflister_onboarding_state', true);
        if (!is_array($state)) $state = [];
        $state['done'] = (get_user_meta($uid, 'lflister_onboarding_done', true) === '1');
        // The journal alone is not enough to re-display the journey. It
        // is the real state that pre-fills the fields, otherwise stepping back
        // to step 3 would return the template defaults and overwrite the
        // merchant's choice on the next click on Next.
        $state['summary'] = self::get_summary();
        return $state;
    }

    /**
     * Safety net. Compares the wizard journal against the storage the
     * plugin really reads, user by user.
     *
     * Deliberately read-only and with no API call: it reports, it does not
     * repair. The status flags every answer of the merchant that did not
     * reach its destination.
     *
     * @param string $user login, e-mail or ID. Empty = every user carrying a
     *                     wizard journal.
     * @return array{status:string, checked:int, rows:array, offenders:array}
     */
    public static function audit(string $user = ''): array {
        $users = [];
        if ($user !== '') {
            $found = is_numeric($user) ? get_user_by('id', (int) $user) : get_user_by('login', $user);
            if (!$found) $found = get_user_by('email', $user);
            if ($found) $users[] = $found;
        } else {
            $users = get_users([
                'meta_key'     => 'lflister_onboarding_state',
                'meta_compare' => 'EXISTS',
                'fields'       => 'all',
            ]);
        }

        $rows = [];
        $offenders = [];
        $checked = 0;

        foreach ($users as $u) {
            $uid = (int) $u->ID;
            $state = get_user_meta($uid, 'lflister_onboarding_state', true);
            if (!is_array($state) || empty($state)) continue;

            $login = (string) $u->user_login;

            // Cadence: the option and the cron schedule. Setting one without the
            // other leaves the sync running at the wrong pace.
            if (isset($state['step_3']['cadence'])) {
                $wanted = (string) $state['step_3']['cadence'];
                $real   = (string) get_option('lflister_sync_interval', 'disabled');
                $checked++;
                $rows[] = self::audit_row($login, 'cadence', $wanted, $real, 'option lflister_sync_interval', $offenders);

                $wanted_sched = $wanted === 'disabled'
                    ? ''
                    : (class_exists('LFLISTER_Settings_V2') ? (LFLISTER_Settings_V2::CADENCE_SCHEDULES[$wanted] ?? '') : '');
                $real_sched = self::current_cron_schedule('lflister_cron_sync');
                $checked++;
                $rows[] = self::audit_row($login, 'cron schedule', $wanted_sched === '' ? '(none)' : $wanted_sched,
                    $real_sched === '' ? '(none)' : $real_sched, 'cron lflister_cron_sync', $offenders);
            }

            if (isset($state['step_3']['direction'])) {
                $wanted = self::DIRECTION_ALIASES[(string) $state['step_3']['direction']]
                    ?? (string) $state['step_3']['direction'];
                $real = (string) get_option('lflister_sync_direction', 'bidirectional');
                $checked++;
                $rows[] = self::audit_row($login, 'direction', $wanted, $real, 'option lflister_sync_direction', $offenders);
            }

            if (isset($state['step_4']['count'])) {
                $wanted = (int) $state['step_4']['count'];
                $sample = get_user_meta($uid, self::SAMPLE_META, true);
                if (!is_array($sample)) $sample = [];
                $real = isset($sample['status'])
                    ? sprintf('%d (%s)', (int) ($sample['requested'] ?? 0), (string) $sample['status'])
                    : '(never scheduled)';
                $checked++;
                // A batch requested at 0 has nothing to schedule: the comparison
                // is on the number, not on the import status, which can
                // legitimately be 'blocked_no_account'.
                $ok = isset($sample['requested']) && (int) $sample['requested'] === $wanted;
                $rows[] = self::audit_row($login, 'sample import', (string) $wanted, $real,
                    'user_meta ' . self::SAMPLE_META, $offenders, $ok);
            }

        }

        return [
            'status'    => empty($offenders) ? 'pass' : 'fail',
            'checked'   => $checked,
            'rows'      => $rows,
            'offenders' => $offenders,
        ];
    }

    private static function audit_row(string $login, string $setting, string $wanted, string $real,
                                      string $store, array &$offenders, ?bool $ok = null): array {
        if ($ok === null) $ok = ($wanted === $real);
        if (!$ok) {
            $offenders[] = [
                'user' => $login, 'setting' => $setting,
                'wizard' => $wanted, 'real_store' => $real, 'store' => $store,
            ];
        }
        return [
            'user'       => $login,
            'setting'    => $setting,
            'wizard'     => $wanted,
            'real_store' => $real,
            'verdict'    => $ok ? 'applied' : 'NEVER APPLIED',
        ];
    }

    private static function current_cron_schedule(string $hook): string {
        $crons = function_exists('_get_cron_array') ? _get_cron_array() : [];
        if (!is_array($crons)) return '';
        foreach ($crons as $events) {
            if (!is_array($events) || !isset($events[$hook]) || !is_array($events[$hook])) continue;
            foreach ($events[$hook] as $instance) {
                if (isset($instance['schedule']) && $instance['schedule'] !== false) {
                    return (string) $instance['schedule'];
                }
            }
        }
        return '';
    }

    public static function render_view(): void {
        $view = LFLISTER_DIR . 'includes/Admin/views/v2/onboarding.php';
        if (file_exists($view)) include $view;
    }
}
