<?php
/**
 * Plugin Ecosystem page & Universal Event Workbench (docs/06 tree, docs/19 V32/V33, ISS-19):
 * The local openness surface and autonomous event introspection platform.
 * Three core pillars:
 * 1. Universal Plugin Scanner & Live Runtime Tracer: discovers hooks, users, and flows across ANY installed plugin.
 * 2. Visual Event Flow to Funnel Synthesizer: builds conversion funnels directly from discovered flows.
 * 3. User Governance Matrix: multi-destination routing to GA4, Meta CAPI, TikTok API, Webhook, and local attribution.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Admin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Integrations\Gr_Adapter_Registry;
use GreenPNG\Integrations\Gr_Ecosystem_Detector;
use GreenPNG\Integrations\Universal\Gr_Event_Flow;
use GreenPNG\Integrations\Universal\Gr_Plugin_Scanner;
use GreenPNG\Integrations\Universal\Gr_Runtime_Tracer;
use GreenPNG\Integrations\Universal\Gr_Universal_Dispatcher;
use GreenPNG\Storage\Gr_Audit_Repository;
use GreenPNG\Storage\Gr_Dynamic_Event_Repository;

/**
 * Ecosystem posture, dynamic sniffing rules, and universal plugin workbench.
 */
final class Gr_Ecosystem_Page {

    /** Menu slug under the top-level menu, Integrations section. */
    public const SLUG = 'greenpng-ecosystem';

    /** Nonce action for every write on this page. */
    public const NONCE_ACTION = 'greenpng_ecosystem';

    /** Nonce field name. */
    public const NONCE_FIELD = '_greenpng_ecosystem_nonce';

    /** Add-rule POST marker. */
    public const ACTION_ADD = 'add_rule';

    /** Toggle-rule POST marker. */
    public const ACTION_TOGGLE = 'toggle_rule';

    /** Delete-rule POST marker. */
    public const ACTION_DELETE = 'delete_rule';

    /**
     * Hook registration: admin POST writes on admin_init. The eight
     * interactive workbench calls ride the plugin REST namespace
     * (Gr_Universal_Controller on rest_api_init), not admin-ajax.
     *
     * @return void
     */
    public static function register_hooks(): void {
        add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
    }

    /**
     * Dispatches POST writes with the post-redirect-get pattern.
     *
     * @return void
     */
    public static function handle_actions(): void {
        if ( ! isset( $_POST[ self::NONCE_FIELD ] ) ) {
            return;
        }

        if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( self::NONCE_ACTION, self::NONCE_FIELD ) ) {
            return;
        }

        $action = isset( $_POST['greenpng_ecosystem_action'] ) ? sanitize_key( (string) wp_unslash( $_POST['greenpng_ecosystem_action'] ) ) : '';
        if ( '' === $action ) {
            return;
        }

        $audit   = new Gr_Audit_Repository();
        $user_id = get_current_user_id();
        $outcome = '';

        $id = isset( $_POST['rule_id'] ) ? absint( (int) wp_unslash( $_POST['rule_id'] ) ) : 0;

        if ( self::ACTION_ADD === $action ) {
            $outcome = self::write_rule( $audit, $user_id );
        } elseif ( self::ACTION_TOGGLE === $action ) {
            $rule = Gr_Dynamic_Event_Repository::find( $id );
            if ( null !== $rule && Gr_Dynamic_Event_Repository::toggle( $id ) ) {
                $fresh = Gr_Dynamic_Event_Repository::find( $id );
                $audit->log( 'toggle', 'dynamic_event_rule', (string) $id, array( 'is_active' => (int) $rule['is_active'] ), array( 'is_active' => (int) $fresh['is_active'] ), $user_id );
                $outcome = 'toggled';
            } else {
                $outcome = 'not_found';
            }
        } elseif ( self::ACTION_DELETE === $action ) {
            $rule = Gr_Dynamic_Event_Repository::find( $id );
            if ( null !== $rule && Gr_Dynamic_Event_Repository::delete( $id ) ) {
                $audit->log(
                    'delete',
                    'dynamic_event_rule',
                    (string) $id,
                    array(
                        'hook_name'  => (string) $rule['hook_name'],
                        'event_name' => (string) $rule['event_name'],
                    ),
                    array(),
                    $user_id
                );
                $outcome = 'deleted';
            } else {
                $outcome = 'not_found';
            }
        }

        if ( '' !== $outcome ) {
            wp_safe_redirect(
                add_query_arg(
                    array(
                        'page'        => self::SLUG,
                        'greenpng_ec' => $outcome,
                    ),
                    admin_url( 'admin.php' )
                )
            );
        }
    }

    /**
     * Page output: write notice, universal workbench, adapter posture,
     * legacy dynamic rules, and developer contract.
     *
     * @return void
     */
    public static function render(): void {
        $notices = array(
            'added'     => __( 'Rule added.', 'greenpng' ),
            'toggled'   => __( 'Rule updated.', 'greenpng' ),
            'deleted'   => __( 'Rule deleted.', 'greenpng' ),
            'not_found' => __( 'That rule no longer exists.', 'greenpng' ),
            'refused'   => __( 'The rule was refused: check the hook name, the event name, and the parameter map lines.', 'greenpng' ),
            'full'      => __( 'The rule list is full.', 'greenpng' ),
        );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only outcome flag, carries no state change on its own.
        $flag = isset( $_GET['greenpng_ec'] ) ? sanitize_key( (string) wp_unslash( $_GET['greenpng_ec'] ) ) : '';
        ?>
        <div class="wrap greenpng-ecosystem-wrap">
            <h1><?php echo esc_html__( 'Plugin Ecosystem & Universal Event Workbench', 'greenpng' ); ?></h1>
            <p class="description"><?php echo esc_html__( 'Autonomous plugin inspection: automatically scan any installed plugin, extract event names and user actors, synthesize lifecycle event flows, generate conversion funnels, and configure multi-channel routing to GA4, Meta CAPI, and TikTok.', 'greenpng' ); ?></p>
            <hr class="wp-header-end" />
            <?php if ( '' !== $flag && isset( $notices[ $flag ] ) ) : ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html( (string) $notices[ $flag ] ); ?></p></div>
            <?php endif; ?>

            <?php self::render_universal_scanner(); ?>
            <?php self::render_universal_rules(); ?>
            <?php self::render_adapters(); ?>
            <?php self::render_rules(); ?>
            <?php self::render_developer_docs(); ?>
        </div>
        <?php
    }

    /**
     * Boot data for the workbench script: the REST base and wp_rest
     * nonce the workbench calls ride (cookie auth, the X-WP-Nonce
     * header), and every interface string the script renders — PHP
     * owns the wording so translators see one copy of it.
     *
     * @return array<string, mixed>
     */
    public static function script_config(): array {
        return array(
            'restBase'  => rest_url( 'greenpng/v1/universal/' ),
            'restNonce' => wp_create_nonce( 'wp_rest' ),
            'i18n'      => array(
                'selectPluginFirst'       => __( 'Please select a plugin first.', 'greenpng' ),
                'selectTargetPluginFirst' => __( 'Please select a target plugin first.', 'greenpng' ),
                'scanFailed'              => __( 'Scan failed.', 'greenpng' ),
                'requestFailed'           => __( 'Request failed.', 'greenpng' ),
                'couldNotStartTrace'      => __( 'Could not start live trace.', 'greenpng' ),
                'liveTraceStatSuffix'     => __( ' (Live Trace)', 'greenpng' ),
                /* translators: %s: the scanned plugin's title-cased slug. */
                'funnelPrefill'           => __( '%s core conversion funnel', 'greenpng' ),
                'liveTraceFunnelName'     => __( 'Live trace conversion funnel', 'greenpng' ),
                /* translators: %d: the one-based step position. */
                'stepN'                   => __( 'Step %d', 'greenpng' ),
                /* translators: %s: the stage slug, e.g. init. */
                'stageTransition'         => __( '%s stage transition', 'greenpng' ),
                'formLabel'               => __( 'Form:', 'greenpng' ),
                'genericInteraction'      => __( 'General interaction', 'greenpng' ),
                'pageRender'              => __( 'Page render', 'greenpng' ),
                'noBlueprintSteps'        => __( 'No preset blueprint steps; select freely below.', 'greenpng' ),
                'priorityOptional'        => __( 'Supporting', 'greenpng' ),
                'priorityCritical'        => __( 'Core outcome', 'greenpng' ),
                'priorityHighIntent'      => __( 'High intent', 'greenpng' ),
                'priorityFunnelEntry'     => __( 'Funnel entry', 'greenpng' ),
                'genericFormInteraction'  => __( 'Generic form interaction', 'greenpng' ),
                'stateA'                  => __( 'State A', 'greenpng' ),
                'stateB'                  => __( 'State B', 'greenpng' ),
                'userActionFallback'      => __( 'A visitor interaction fired on the front end', 'greenpng' ),
                'monitorOnly'             => __( 'Monitor only', 'greenpng' ),
                'promoteToSignal'         => __( 'Promote to signal', 'greenpng' ),
                'runsLabel'               => __( 'Runs:', 'greenpng' ),
                'liveCapture'             => __( 'Live capture', 'greenpng' ),
                'sandboxTrigger'          => __( 'Sandbox trigger', 'greenpng' ),
                'transitionLabel'         => __( 'Transition', 'greenpng' ),
                'promoted'                => __( 'Promoted', 'greenpng' ),
                'developerHook'           => __( 'Developer-picked hook', 'greenpng' ),
                'callToReport'            => __( 'Low-level call → monitored report', 'greenpng' ),
                'selectAtLeastTwo'        => __( 'Select at least 2 steps to form a funnel.', 'greenpng' ),
                'funnelNamePrompt'        => __( 'Funnel name:', 'greenpng' ),
                'funnelNameDefault'       => __( 'Custom business funnel', 'greenpng' ),
                'creatingFunnel'          => __( 'Creating the funnel and monitoring rules…', 'greenpng' ),
                /* translators: %d: the number of monitoring rules activated with the funnel. */
                'funnelCreated'           => __( 'Funnel and %d monitoring rules created and activated. Opening the funnels page…', 'greenpng' ),
                'funnelCreateFailed'      => __( 'Could not create the funnel:', 'greenpng' ),
                'unknownError'            => __( 'unknown error', 'greenpng' ),
                'networkRetry'            => __( 'Request failed. Try again.', 'greenpng' ),
                'saveFunnelBtn'           => __( 'Save Funnel & Activate Monitoring', 'greenpng' ),
                'saving'                  => __( 'Saving…', 'greenpng' ),
                'ruleActive'              => __( 'Active', 'greenpng' ),
                'ruleSaveFailed'          => __( 'Could not save the rule.', 'greenpng' ),
                'deleteRuleConfirm'       => __( 'Delete this monitoring rule?', 'greenpng' ),
            ),
        );
    }

    /**
     * Universal Plugin Scanner & Live Tracer Workbench.
     *
     * @return void
     */
    private static function render_universal_scanner(): void {
        $plugins    = Gr_Plugin_Scanner::list_installed_plugins();
        $is_tracing = Gr_Runtime_Tracer::is_active();
        ?>
        <div class="postbox" style="margin-top:20px; border-radius:6px; box-shadow:0 2px 4px rgba(0,0,0,0.05);">
            <div class="postbox-header" style="border-bottom:1px solid #ccd0d4; padding:12px 16px;">
                <h2 style="font-size:16px; font-weight:600; margin:0;"><?php echo esc_html__( 'Universal Plugin Event Discovery & Funnel Synthesizer', 'greenpng' ); ?></h2>
            </div>
            <div class="inside" style="padding:16px 20px;">
                <p style="margin-top:0; color:#50575e;">
                    <?php echo esc_html__( 'Select any plugin installed on this WordPress site to automatically discover its internal action hooks, identify user actors, generate sequential event flows, and build conversion funnels.', 'greenpng' ); ?>
                </p>

                <div style="display:flex; flex-wrap:wrap; gap:12px; align-items:center; background:#f6f7f7; padding:12px 16px; border-radius:4px; margin-bottom:16px;">
                    <label for="greenpng-scan-plugin-select" style="font-weight:600;"><?php echo esc_html__( 'Target Plugin:', 'greenpng' ); ?></label>
                    <select id="greenpng-scan-plugin-select" style="max-width:320px;">
                        <option value=""><?php echo esc_html__( '-- Select an installed plugin --', 'greenpng' ); ?></option>
                        <?php foreach ( $plugins as $p ) : ?>
                            <option value="<?php echo esc_attr( $p['slug'] ); ?>" <?php echo $p['is_active'] ? '' : 'style="color:#8c8f94;"'; ?>>
                                <?php echo esc_html( $p['name'] ); ?> (v<?php echo esc_html( $p['version'] ); ?>) <?php echo $p['is_active'] ? esc_html__( 'active', 'greenpng' ) : esc_html__( 'inactive', 'greenpng' ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <button type="button" class="button button-primary" id="greenpng-btn-scan-static">
                        <?php echo esc_html__( 'Static Code Scan', 'greenpng' ); ?>
                    </button>

                    <button type="button" class="button button-secondary" id="greenpng-btn-trace-start" style="<?php echo $is_tracing ? 'display:none;' : ''; ?>">
                        <?php echo esc_html__( 'Start Live Sandbox Trace', 'greenpng' ); ?>
                    </button>

                    <button type="button" class="button button-primary" id="greenpng-btn-trace-stop" style="<?php echo $is_tracing ? '' : 'display:none;'; ?> background:#d63638; border-color:#d63638;">
                        <?php echo esc_html__( 'Stop Trace & Build Flow', 'greenpng' ); ?> (<span id="greenpng-trace-count">0</span> <?php echo esc_html__( 'events', 'greenpng' ); ?>)
                    </button>

                    <span id="greenpng-scan-spinner" class="spinner" style="float:none; margin:0;"></span>
                </div>

                <!-- Trace Recording Live Status Indicator -->
                <div id="greenpng-trace-status-bar" style="<?php echo $is_tracing ? '' : 'display:none;'; ?> background:#fcf0f1; border-left:4px solid #d63638; padding:10px 14px; margin-bottom:16px; border-radius:3px;">
                    <strong style="color:#d63638;"><?php echo esc_html__( 'Live Trace Recording Active', 'greenpng' ); ?>:</strong>
                    <span><?php echo esc_html__( 'Perform test submissions, clicks, or checkouts on your site in another tab. GreenPNG is isolating and recording all hooks triggered by this plugin in real time.', 'greenpng' ); ?></span>
                </div>

                <!-- Scan Results Container -->
                <div id="greenpng-scan-results-panel" style="display:none; margin-top:20px;">
                    <!-- 1. Metrics Overview Chips -->
                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:12px; margin-bottom:20px;">
                        <div style="background:#fff; border:1px solid #d0d7de; border-radius:6px; padding:12px 16px; box-shadow:0 1px 3px rgba(0,0,0,0.03);">
                            <div style="color:#57606a; font-size:12px; font-weight:600;"><?php echo esc_html__( 'Scanned Files', 'greenpng' ); ?></div>
                            <div id="greenpng-stat-files" style="font-size:20px; font-weight:700; color:#0969da; margin-top:4px;">0</div>
                        </div>
                        <div style="background:#fff; border:1px solid #d0d7de; border-radius:6px; padding:12px 16px; box-shadow:0 1px 3px rgba(0,0,0,0.03);">
                            <div style="color:#57606a; font-size:12px; font-weight:600;"><?php echo esc_html__( 'Total Raw Hooks', 'greenpng' ); ?></div>
                            <div id="greenpng-stat-hooks" style="font-size:20px; font-weight:700; color:#24292f; margin-top:4px;">0</div>
                        </div>
                        <div style="background:#fff; border:1px solid #f8d7da; border-radius:6px; padding:12px 16px; box-shadow:0 1px 3px rgba(0,0,0,0.03);">
                            <div style="color:#cf222e; font-size:12px; font-weight:600;"><?php echo esc_html__( 'Technical Noise Trimmed', 'greenpng' ); ?></div>
                            <div id="greenpng-stat-noise" style="font-size:20px; font-weight:700; color:#cf222e; margin-top:4px;">0 (0%)</div>
                        </div>
                        <div style="background:#fff; border:1px solid #aceebb; border-radius:6px; padding:12px 16px; box-shadow:0 1px 3px rgba(0,0,0,0.03);">
                            <div style="color:#1a7f37; font-size:12px; font-weight:600;"><?php echo esc_html__( 'High-Value Business Signals', 'greenpng' ); ?></div>
                            <div id="greenpng-stat-signals" style="font-size:20px; font-weight:700; color:#1a7f37; margin-top:4px;">0</div>
                        </div>
                    </div>

                    <!-- 2. AI Recommended Funnel Blueprint -->
                    <div class="postbox" style="border-radius:6px; border:1px solid #c8e1ff; background:#f0f6fc; margin-bottom:20px;">
                        <div class="postbox-header" style="border-bottom:1px solid #c8e1ff; padding:12px 16px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
                            <div>
                                <h3 style="margin:0; font-size:15px; color:#0969da; font-weight:600;"><?php echo esc_html__( 'AI Recommended Funnel Blueprint (Pre-computed Happy Path)', 'greenpng' ); ?></h3>
                                <p style="margin:4px 0 0 0; font-size:12px; color:#57606a;">
                                    <?php echo esc_html__( 'Synthesized using universal heuristic state-transition scoring. Click "Pre-select Blueprint" to load these steps into the builder below, or customize completely from scratch.', 'greenpng' ); ?>
                                </p>
                            </div>
                            <button type="button" class="button button-primary" id="greenpng-btn-apply-blueprint" style="background:#0969da; border-color:#0969da; white-space:nowrap; font-weight:600;">
                                <?php echo esc_html__( 'Pre-select Blueprint in Builder', 'greenpng' ); ?>
                            </button>
                        </div>
                        <div class="inside" style="padding:16px;">
                            <div id="greenpng-blueprint-cards-wrapper" style="display:flex; flex-wrap:wrap; gap:12px; align-items:stretch;"></div>
                        </div>
                    </div>

                    <!-- 3. Interactive Signal & Custom Funnel Builder -->
                    <div class="postbox" style="border-radius:6px; border:1px solid #ccd0d4; margin-bottom:20px; box-shadow:0 1px 3px rgba(0,0,0,0.04);">
                        <div class="postbox-header" style="border-bottom:1px solid #ccd0d4; padding:12px 16px;">
                            <h3 style="margin:0; font-size:15px; font-weight:600;"><?php echo esc_html__( 'Universal Business Signal & Conversion Funnel Builder', 'greenpng' ); ?></h3>
                            <p style="margin:4px 0 0 0; font-size:12px; color:#50575e;">
                                <?php echo esc_html__( 'You have 100% control over your funnels! Select any combination of business signals, customize step labels, and toggle real-time forwarding to Meta CAPI, GA4, and TikTok.', 'greenpng' ); ?>
                            </p>
                        </div>
                        <div class="inside" style="padding:16px;">
                            <!-- Builder Controls Toolbar -->
                            <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; background:#f6f7f7; padding:12px 16px; border-radius:6px; margin-bottom:16px; gap:12px;">
                                <div style="display:flex; flex-wrap:wrap; align-items:center; gap:8px;">
                                    <label for="greenpng-custom-funnel-name" style="font-weight:600; font-size:13px;"><?php echo esc_html__( 'Funnel Name:', 'greenpng' ); ?></label>
                                    <input type="text" id="greenpng-custom-funnel-name" style="min-width:280px; font-weight:600;" />

                                    <button type="button" class="button button-secondary button-small" id="greenpng-btn-select-all">
                                        <?php echo esc_html__( 'Select All Signals', 'greenpng' ); ?>
                                    </button>
                                    <button type="button" class="button button-secondary button-small" id="greenpng-btn-select-recommended">
                                        <?php echo esc_html__( 'Select Recommended Only', 'greenpng' ); ?>
                                    </button>
                                    <button type="button" class="button button-secondary button-small" id="greenpng-btn-clear-all">
                                        <?php echo esc_html__( 'Clear Selection', 'greenpng' ); ?>
                                    </button>
                                </div>
                                <div style="display:flex; align-items:center; gap:12px;">
                                    <span style="font-size:13px; color:#50575e;">
                                        <?php echo esc_html__( 'Selected Steps:', 'greenpng' ); ?> <strong id="greenpng-selected-step-count" style="color:#0969da; font-size:15px;">0</strong> <?php echo esc_html__( '(min. 2 required)', 'greenpng' ); ?>
                                    </span>
                                    <button type="button" class="button button-primary" id="greenpng-btn-save-custom-funnel" style="background:#00a32a; border-color:#008a20; font-weight:600; font-size:13px; padding:4px 16px;">
                                        <?php echo esc_html__( 'Save Funnel & Activate Monitoring', 'greenpng' ); ?>
                                    </button>
                                </div>
                            </div>

                            <!-- High-Value Business Signals Table -->
                            <table class="widefat striped" id="greenpng-discovered-events-table">
                                <thead>
                                    <tr>
                                        <th style="width:36px; text-align:center;"><input type="checkbox" id="greenpng-select-all-events" /></th>
                                        <th style="width:140px;"><?php echo esc_html__( 'Priority & Stage', 'greenpng' ); ?></th>
                                        <th style="width:200px;"><?php echo esc_html__( 'Form Context & Phase', 'greenpng' ); ?></th>
                                        <th style="width:220px;"><?php echo esc_html__( 'Business State Transition', 'greenpng' ); ?></th>
                                        <th><?php echo esc_html__( 'User Action & Store Owner Guide', 'greenpng' ); ?></th>
                                        <th style="width:180px;"><?php echo esc_html__( 'Step Label / Event Name', 'greenpng' ); ?></th>
                                        <th style="width:170px;"><?php echo esc_html__( 'CAPI Forwarding', 'greenpng' ); ?></th>
                                        <th style="width:90px; text-align:center;"><?php echo esc_html__( 'Action', 'greenpng' ); ?></th>
                                    </tr>
                                </thead>
                                <tbody id="greenpng-discovered-events-tbody"></tbody>
                            </table>
                        </div>
                    </div>

                    <!-- 4. Filtered Technical Plumbing / Scaffolding Noise -->
                    <details id="greenpng-filtered-noise-details" style="margin-top:16px; border:1px solid #e2e4e7; border-radius:6px; padding:12px 16px; background:#fafafa;">
                        <summary style="cursor:pointer; font-weight:600; color:#57606a;">
                            <?php echo esc_html__( 'Inspect Trimmed Technical Scaffolding / Internal Filter Hooks', 'greenpng' ); ?> (<span id="greenpng-noise-details-count">0</span> <?php echo esc_html__( 'filtered hooks', 'greenpng' ); ?>)
                        </summary>
                        <p style="margin:8px 0; font-size:12px; color:#646970;">
                            <?php echo esc_html__( 'GreenPNG autonomously trimmed these internal infrastructure hooks to protect your reporting from noise. Advanced developers can promote any hook to a monitored signal below.', 'greenpng' ); ?>
                        </p>
                        <table class="widefat" style="margin-top:8px; font-size:12px;">
                            <thead>
                                <tr>
                                    <th><?php echo esc_html__( 'Internal Hook Name', 'greenpng' ); ?></th>
                                    <th><?php echo esc_html__( 'Location', 'greenpng' ); ?></th>
                                    <th><?php echo esc_html__( 'Type', 'greenpng' ); ?></th>
                                    <th><?php echo esc_html__( 'Action', 'greenpng' ); ?></th>
                                </tr>
                            </thead>
                            <tbody id="greenpng-filtered-noise-tbody"></tbody>
                        </table>
                    </details>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Renders active user-governed universal rules.
     *
     * @return void
     */
    private static function render_universal_rules(): void {
        $rules = Gr_Universal_Dispatcher::get_rules();
        ?>
        <h2><?php echo esc_html__( 'Active Universal Monitoring Rules', 'greenpng' ); ?></h2>
        <p><?php echo esc_html__( 'Configured rules that are actively intercepted on front-end and back-end requests, dispatched onto the GreenPNG event bus, and routed to selected advertising platforms.', 'greenpng' ); ?></p>

        <table class="widefat striped" id="greenpng-universal-rules-table">
            <thead>
                <tr>
                    <th><?php echo esc_html__( 'Hook / Action', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Monitoring Event Name', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Destination Channels', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Status', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Actions', 'greenpng' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ( empty( $rules ) ) : ?>
                    <tr><td colspan="5"><?php echo esc_html__( 'No universal monitoring rules created yet. Scan a plugin above to add your first rule.', 'greenpng' ); ?></td></tr>
                <?php else : ?>
                    <?php foreach ( $rules as $r ) : ?>
                        <tr>
                            <td><code><?php echo esc_html( (string) ( $r['hook'] ?? '' ) ); ?></code></td>
                            <td><strong><?php echo esc_html( (string) ( $r['event_name'] ?? '' ) ); ?></strong></td>
                            <td>
                                <?php
                                $chs = array();
                                if ( ! empty( $r['channels']['ga4'] ) ) {
                                    $chs[] = 'GA4';
                                }
                                if ( ! empty( $r['channels']['meta'] ) ) {
                                    $chs[] = 'Meta CAPI';
                                }
                                if ( ! empty( $r['channels']['tiktok'] ) ) {
                                    $chs[] = 'TikTok';
                                }
                                if ( ! empty( $r['channels']['webhook'] ) ) {
                                    $chs[] = 'Webhook';
                                }
                                echo esc_html( implode( ', ', $chs ) );
                                ?>
                            </td>
                            <td>
                                <span class="badge" style="<?php echo ! empty( $r['is_active'] ) ? 'background:#edf7ed; color:#135e23;' : 'background:#f0f0f1; color:#50575e;'; ?> padding:2px 8px; border-radius:3px;">
                                    <?php echo ! empty( $r['is_active'] ) ? esc_html__( 'Active', 'greenpng' ) : esc_html__( 'Paused', 'greenpng' ); ?>
                                </span>
                            </td>
                            <td>
                                <button type="button" class="button button-small greenpng-btn-toggle-rule" data-id="<?php echo esc_attr( (string) $r['id'] ); ?>">
                                    <?php echo ! empty( $r['is_active'] ) ? esc_html__( 'Pause', 'greenpng' ) : esc_html__( 'Resume', 'greenpng' ); ?>
                                </button>
                                <button type="button" class="button button-small greenpng-btn-delete-rule" data-id="<?php echo esc_attr( (string) $r['id'] ); ?>" style="color:#d63638;">
                                    <?php echo esc_html__( 'Delete', 'greenpng' ); ?>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
        <?php
    }

    // ---------------- Universal workbench endpoints (REST) ----------------.

    /**
     * Owner plus a valid wp_rest nonce from the X-WP-Nonce header the
     * workbench script sends; checked here as well as in the REST
     * permission gate so a direct call cannot skip either half.
     *
     * @return bool
     */
    public static function rest_write_allowed(): bool {
        if ( ! current_user_can( 'manage_options' ) ) {
            return false;
        }

        $nonce = isset( $_SERVER['HTTP_X_WP_NONCE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_WP_NONCE'] ) ) : '';

        return false !== wp_verify_nonce( $nonce, 'wp_rest' );
    }

    /**
     * One scalar REST parameter as a string, '' when absent or not
     * scalar.
     *
     * @param \WP_REST_Request|null $request REST request.
     * @param string                $key     Parameter name.
     * @return string
     */
    private static function scalar_param( $request, string $key ): string {
        $value = $request instanceof \WP_REST_Request ? $request->get_param( $key ) : null;

        return is_scalar( $value ) ? (string) $value : '';
    }

    /**
     * One array REST parameter, array() when absent or not an array.
     *
     * @param \WP_REST_Request|null $request REST request.
     * @param string                $key     Parameter name.
     * @return array<int|string, mixed>
     */
    private static function array_param( $request, string $key ): array {
        $value = $request instanceof \WP_REST_Request ? $request->get_param( $key ) : null;

        return is_array( $value ) ? $value : array();
    }

    /**
     * Scan endpoint callback (Gr_Universal_Controller).
     *
     * @param \WP_REST_Request|null $request REST request; parameters arrive unslashed.
     * @return void
     */
    public static function ajax_scan( $request = null ): void {
        if ( ! self::rest_write_allowed() ) {
            wp_send_json_error( array( 'error' => 'Unauthorized.' ), 403 );
            return;
        }

        $slug = sanitize_text_field( self::scalar_param( $request, 'plugin_slug' ) );
        $res  = Gr_Plugin_Scanner::scan( $slug );
        wp_send_json_success( $res );
    }

    /**
     * Trace-start endpoint callback (Gr_Universal_Controller).
     *
     * @param \WP_REST_Request|null $request REST request; parameters arrive unslashed.
     * @return void
     */
    public static function ajax_trace_start( $request = null ): void {
        if ( ! self::rest_write_allowed() ) {
            wp_send_json_error( array( 'error' => 'Unauthorized.' ), 403 );
            return;
        }

        $slug = sanitize_text_field( self::scalar_param( $request, 'plugin_slug' ) );
        $ok   = Gr_Runtime_Tracer::start( $slug );
        if ( $ok ) {
            wp_send_json_success( array( 'message' => 'Tracer started.' ) );
        } else {
            wp_send_json_error( array( 'error' => 'Could not start tracer.' ) );
        }
    }

    /**
     * Trace-poll endpoint callback (Gr_Universal_Controller).
     *
     * @return void
     */
    public static function ajax_trace_poll(): void {
        if ( ! self::rest_write_allowed() ) {
            wp_send_json_error( array( 'error' => 'Unauthorized.' ), 403 );
            return;
        }

        $poll = Gr_Runtime_Tracer::poll();
        wp_send_json_success( $poll );
    }

    /**
     * Trace-stop endpoint callback (Gr_Universal_Controller).
     *
     * @return void
     */
    public static function ajax_trace_stop(): void {
        if ( ! self::rest_write_allowed() ) {
            wp_send_json_error( array( 'error' => 'Unauthorized.' ), 403 );
            return;
        }

        $traces = Gr_Runtime_Tracer::stop();
        $flow   = Gr_Event_Flow::from_runtime_trace( $traces );
        wp_send_json_success(
            array(
                'traces' => $traces,
                'flow'   => $flow,
            )
        );
    }

    /**
     * Save-rule endpoint callback (Gr_Universal_Controller).
     *
     * @param \WP_REST_Request|null $request REST request; parameters arrive unslashed.
     * @return void
     */
    public static function ajax_save_rule( $request = null ): void {
        if ( ! self::rest_write_allowed() ) {
            wp_send_json_error( array( 'error' => 'Unauthorized.' ), 403 );
            return;
        }

        $hook       = sanitize_text_field( self::scalar_param( $request, 'hook' ) );
        $event_name = sanitize_text_field( self::scalar_param( $request, 'event_name' ) );
        $event_name = '' === $event_name ? 'Lead' : $event_name;
        $channels   = map_deep( self::array_param( $request, 'channels' ), 'sanitize_text_field' );

        $rule_id = Gr_Universal_Dispatcher::save_rule(
            array(
                'hook'       => $hook,
                'event_name' => $event_name,
                'is_active'  => true,
                'channels'   => array(
                    'ga4'     => ! empty( $channels['ga4'] ),
                    'meta'    => ! empty( $channels['meta'] ),
                    'tiktok'  => ! empty( $channels['tiktok'] ),
                    'webhook' => ! empty( $channels['webhook'] ),
                    'funnel'  => true,
                ),
            )
        );

        wp_send_json_success( array( 'rule_id' => $rule_id ) );
    }

    /**
     * Rule-toggle endpoint callback (Gr_Universal_Controller).
     *
     * @param \WP_REST_Request|null $request REST request; parameters arrive unslashed.
     * @return void
     */
    public static function ajax_toggle_rule( $request = null ): void {
        if ( ! self::rest_write_allowed() ) {
            wp_send_json_error( array( 'error' => 'Unauthorized.' ), 403 );
            return;
        }

        $id = sanitize_key( self::scalar_param( $request, 'rule_id' ) );
        $ok = Gr_Universal_Dispatcher::toggle_rule( $id );
        wp_send_json_success( array( 'ok' => $ok ) );
    }

    /**
     * Rule-delete endpoint callback (Gr_Universal_Controller).
     *
     * @param \WP_REST_Request|null $request REST request; parameters arrive unslashed.
     * @return void
     */
    public static function ajax_delete_rule( $request = null ): void {
        if ( ! self::rest_write_allowed() ) {
            wp_send_json_error( array( 'error' => 'Unauthorized.' ), 403 );
            return;
        }

        $id = sanitize_key( self::scalar_param( $request, 'rule_id' ) );
        $ok = Gr_Universal_Dispatcher::delete_rule( $id );
        wp_send_json_success( array( 'ok' => $ok ) );
    }

    /**
     * Funnel-create endpoint callback (Gr_Universal_Controller).
     *
     * @param \WP_REST_Request|null $request REST request; parameters arrive unslashed.
     * @return void
     */
    public static function ajax_create_funnel( $request = null ): void {
        if ( ! self::rest_write_allowed() ) {
            wp_send_json_error( array( 'error' => 'Unauthorized.' ), 403 );
            return;
        }

        $name         = sanitize_text_field( self::scalar_param( $request, 'funnel_name' ) );
        $hooks        = map_deep( self::array_param( $request, 'hooks' ), 'sanitize_text_field' );
        $labels       = map_deep( self::array_param( $request, 'labels' ), 'sanitize_text_field' );
        $events       = map_deep( self::array_param( $request, 'events' ), 'sanitize_text_field' );
        $raw_channels = map_deep( self::array_param( $request, 'channels' ), 'sanitize_text_field' );
        $channels     = array();
        foreach ( $raw_channels as $h_k => $chs ) {
            $clean_k = sanitize_text_field( (string) $h_k );
            if ( is_array( $chs ) ) {
                $channels[ $clean_k ] = $chs;
            }
        }

        $fid = Gr_Event_Flow::create_funnel( $name, $hooks, $labels );
        if ( is_wp_error( $fid ) ) {
            wp_send_json_error( array( 'message' => $fid->get_error_message() ) );
        }

        // Auto-register and activate monitoring rules in Universal Dispatcher for the user-selected funnel steps.
        $saved_rules = 0;
        foreach ( $hooks as $hook ) {
            $ev_name  = isset( $events[ $hook ] ) && '' !== trim( (string) $events[ $hook ] )
                ? trim( (string) $events[ $hook ] )
                : ( $labels[ $hook ] ?? 'CustomEvent' );
            $hook_chs = isset( $channels[ $hook ] ) ? $channels[ $hook ] : array();

            Gr_Universal_Dispatcher::save_rule(
                array(
                    'hook'       => $hook,
                    'event_name' => $ev_name,
                    'is_active'  => true,
                    'channels'   => array(
                        'ga4'     => ! empty( $hook_chs['ga4'] ),
                        'meta'    => ! empty( $hook_chs['meta'] ),
                        'tiktok'  => ! empty( $hook_chs['tiktok'] ),
                        'webhook' => ! empty( $hook_chs['webhook'] ),
                        'funnel'  => true,
                    ),
                )
            );
            ++$saved_rules;
        }

        wp_send_json_success(
            array(
                'funnel_id'   => $fid,
                'saved_rules' => $saved_rules,
                'funnels_url' => admin_url( 'admin.php?page=greenpng-funnels' ),
            )
        );
    }

    // ---------------- Legacy Adapter Posture & Dynamic Sniffer ----------------.

    /**
     * Renders adapter posture section.
     *
     * @return void
     */
    private static function render_adapters(): void {
        $detected = Gr_Ecosystem_Detector::detect();
        $extra    = Gr_Adapter_Registry::posture();
        ?>
        <h2><?php echo esc_html__( 'Adapter posture', 'greenpng' ); ?></h2>
        <p><?php echo esc_html__( 'Built-in bridges mount only when their target plugin runs on this site. Third-party adapters register through the greenpng_registered_adapters filter with the same probe-first lifecycle.', 'greenpng' ); ?></p>
        <table class="widefat striped">
            <thead>
                <tr>
                    <th><?php echo esc_html__( 'Adapter', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Origin', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Status', 'greenpng' ); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $detected as $bridge => $info ) : ?>
                <tr>
                    <td><?php echo esc_html( (string) $bridge ); ?></td>
                    <td><?php echo esc_html__( 'built-in', 'greenpng' ); ?></td>
                    <td><?php echo ( ! empty( $info['active'] ) ) ? esc_html__( 'mounted', 'greenpng' ) : esc_html__( 'target plugin not active', 'greenpng' ); ?></td>
                </tr>
            <?php endforeach; ?>
            <?php foreach ( $extra as $id => $entry ) : ?>
                <tr>
                    <td><?php echo esc_html( (string) $id ); ?></td>
                    <td><?php echo esc_html__( 'third-party', 'greenpng' ); ?></td>
                    <td>
                    <?php
                    if ( '' !== (string) $entry['error'] ) {
                        echo esc_html( (string) $entry['error'] );
                    } elseif ( ! empty( $entry['mounted'] ) ) {
                        echo esc_html__( 'mounted', 'greenpng' );
                    } elseif ( ! empty( $entry['available'] ) ) {
                        echo esc_html__( 'probe passed, mount failed', 'greenpng' );
                    } else {
                        echo esc_html__( 'target plugin not active', 'greenpng' );
                    }
                    ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    /**
     * Renders dynamic hook listening rules table and add form.
     *
     * @return void
     */
    private static function render_rules(): void {
        $rules = Gr_Dynamic_Event_Repository::all();
        ?>
        <h2><?php echo esc_html__( 'Dynamic hook listening', 'greenpng' ); ?></h2>
        <p><?php echo esc_html__( 'Rules mount inside admin requests only; front-end and REST traffic never loads a listener. Every hit lands in the audit log, and rules with an event name also bridge the event onto the greenpng bus.', 'greenpng' ); ?></p>
        <table class="widefat striped">
            <thead>
                <tr>
                    <th><?php echo esc_html__( 'Hook', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Event name', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Parameter map', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'State', 'greenpng' ); ?></th>
                    <th><?php echo esc_html__( 'Actions', 'greenpng' ); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $rules as $rule ) : ?>
                <?php self::render_rule_row( $rule ); ?>
            <?php endforeach; ?>
            <?php if ( array() === $rules ) : ?>
                <tr><td colspan="5"><?php echo esc_html__( 'No rules configured yet.', 'greenpng' ); ?></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
        <h3><?php echo esc_html__( 'Add a rule', 'greenpng' ); ?></h3>
        <form method="post">
            <?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
            <input type="hidden" name="greenpng_ecosystem_action" value="<?php echo esc_attr( self::ACTION_ADD ); ?>" />
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="greenpng_ec_hook"><?php echo esc_html__( 'Hook name', 'greenpng' ); ?></label></th>
                    <td>
                        <input name="greenpng_ec_hook" id="greenpng_ec_hook" type="text" class="regular-text" value="" required />
                        <p class="description"><?php echo esc_html__( 'Any WordPress hook, for example save_post. Only characters used by hook names are accepted.', 'greenpng' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="greenpng_ec_event"><?php echo esc_html__( 'Event name', 'greenpng' ); ?></label></th>
                    <td>
                        <input name="greenpng_ec_event" id="greenpng_ec_event" type="text" class="regular-text" value="" />
                        <p class="description"><?php echo esc_html__( 'Optional. Empty means audit-only; otherwise the hit is bridged onto the greenpng event bus under this name.', 'greenpng' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="greenpng_ec_map"><?php echo esc_html__( 'Parameter map', 'greenpng' ); ?></label></th>
                    <td>
                        <textarea name="greenpng_ec_map" id="greenpng_ec_map" rows="4" class="large-text"></textarea>
                        <p class="description"><?php echo esc_html__( 'One line per parameter, key = expression. Expressions: args[0].total reads the first hook argument, auto:email resolves the current admin user, anything else is a literal value.', 'greenpng' ); ?></p>
                    </td>
                </tr>
            </table>
            <?php submit_button( __( 'Add rule', 'greenpng' ) ); ?>
        </form>
        <?php
    }

    /**
     * Renders a single dynamic rule row.
     *
     * @param array<string, mixed> $rule Rule record array.
     * @return void
     */
    private static function render_rule_row( array $rule ): void {
        $map = array();
        foreach ( (array) ( $rule['param_map'] ?? array() ) as $key => $expr ) {
            $map[] = $key . '=' . $expr;
        }
        ?>
        <tr>
            <td><?php echo esc_html( (string) $rule['hook_name'] ); ?></td>
            <td><?php echo '' === (string) $rule['event_name'] ? esc_html__( 'audit-only', 'greenpng' ) : esc_html( (string) $rule['event_name'] ); ?></td>
            <td><?php echo esc_html( implode( '; ', $map ) ); ?></td>
            <td><?php echo 1 === (int) $rule['is_active'] ? esc_html__( 'active', 'greenpng' ) : esc_html__( 'paused', 'greenpng' ); ?></td>
            <td>
                <form method="post" style="display:inline">
                    <?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
                    <input type="hidden" name="greenpng_ecosystem_action" value="<?php echo esc_attr( self::ACTION_TOGGLE ); ?>" />
                    <input type="hidden" name="rule_id" value="<?php echo esc_attr( (string) $rule['id'] ); ?>" />
                    <?php submit_button( 1 === (int) $rule['is_active'] ? __( 'Pause', 'greenpng' ) : __( 'Resume', 'greenpng' ), 'small', 'submit', false ); ?>
                </form>
                <form method="post" style="display:inline">
                    <?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
                    <input type="hidden" name="greenpng_ecosystem_action" value="<?php echo esc_attr( self::ACTION_DELETE ); ?>" />
                    <input type="hidden" name="rule_id" value="<?php echo esc_attr( (string) $rule['id'] ); ?>" />
                    <?php submit_button( __( 'Delete', 'greenpng' ), 'small', 'submit', false ); ?>
                </form>
            </td>
        </tr>
        <?php
    }

    /**
     * Renders developer integration documentation.
     *
     * @return void
     */
    private static function render_developer_docs(): void {
        ?>
        <h2><?php echo esc_html__( 'For developers', 'greenpng' ); ?></h2>
        <p><?php echo esc_html__( 'Registering an adapter from another plugin: implement Gr_Adapter_Interface with a constructor that needs no arguments, and return the class name on the filter below. The plugin probes is_available() first and mounts register_hooks() only when your target plugin runs. Any throw is caught, reported on the greenpng_adapter_error action, and shown in the posture table above.', 'greenpng' ); ?></p>
        <pre>add_filter( 'greenpng_registered_adapters', function ( array $classes ) : array {
    $classes[] = My_Adapter::class; // implements Gr_Adapter_Interface
    return $classes;
} );</pre>
        <p><?php echo esc_html__( 'Dynamic rules can also be created programmatically: greenpng_dynamic_event_register( array( \'hook\' => ..., \'event\' => ..., \'map\' => array( \'key\' => \'args[0].total\', \'email\' => \'auto:email\' ) ) ) stores one rule, greenpng_dynamic_events() lists them, greenpng_dynamic_event_delete( $id ) removes one, and greenpng_param_resolve( $expression, $args ) resolves one expression by hand.', 'greenpng' ); ?></p>
        <?php
    }

    /**
     * Persists a dynamic rule from user input.
     *
     * @param Gr_Audit_Repository $audit   Audit repository instance.
     * @param int                 $user_id Current user ID.
     * @return string Result status.
     */
    private static function write_rule( Gr_Audit_Repository $audit, int $user_id ): string {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_actions().
        $hook  = isset( $_POST['greenpng_ec_hook'] ) ? trim( sanitize_text_field( (string) wp_unslash( $_POST['greenpng_ec_hook'] ) ) ) : '';
        $event = isset( $_POST['greenpng_ec_event'] ) ? trim( sanitize_text_field( (string) wp_unslash( $_POST['greenpng_ec_event'] ) ) ) : '';
        $map   = isset( $_POST['greenpng_ec_map'] ) ? self::parse_map( sanitize_textarea_field( (string) wp_unslash( $_POST['greenpng_ec_map'] ) ) ) : array();
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        $id = Gr_Dynamic_Event_Repository::add( $hook, $event, $map );
        if ( 0 === $id ) {
            if ( count( Gr_Dynamic_Event_Repository::all() ) >= Gr_Dynamic_Event_Repository::CAP ) {
                return 'full';
            }
            return 'refused';
        }

        $audit->log(
            'add',
            'dynamic_event_rule',
            (string) $id,
            array(),
            array(
                'hook_name'  => $hook,
                'event_name' => $event,
                'param_map'  => $map,
            ),
            $user_id
        );
        return 'added';
    }

    /**
     * Parses key=expression mapping textarea.
     *
     * @param string $raw Raw mapping string.
     * @return array<string, string>
     */
    private static function parse_map( string $raw ): array {
        $out = array();
        foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
            $line = trim( (string) $line );
            if ( '' === $line || false === strpos( $line, '=' ) ) {
                continue;
            }
            list( $key, $expr ) = array_map( 'trim', explode( '=', $line, 2 ) );
            if ( '' === $key || '' === $expr ) {
                continue;
            }
            $out[ $key ] = $expr;
        }
        return $out;
    }
}
