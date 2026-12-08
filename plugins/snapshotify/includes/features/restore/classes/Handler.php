<?php

namespace DaftPlug\Snapshotify\Features\Restore;

use DaftPlug\Snapshotify\Features\Backup\Backuper;
use DaftPlug\Snapshotify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

class Handler
{
  const RUN_QUERY_VAR = 'snapshotify_restore_run';

  public function __construct()
  {
    add_action('rest_api_init', [$this, 'registerRoutes']);
    // wp_loaded, not init: this constructor itself runs on init (priority 10),
    // so an init hook with a lower priority would never fire — which silently
    // killed the loopback chain (same fix as Backuper).
    add_action('wp_loaded', [$this, 'maybeHandleLoopback'], 1);
    // Front-end maintenance gate while a restore is mid-swap. Runs early on
    // template_redirect (front-end only) so admin, REST, cron and our own
    // loopback runner are never blocked.
    add_action('template_redirect', [$this, 'maybeServeMaintenance'], 0);
    // While a restore is mid-swap the operator's session can break (users table
    // gets replaced). Suppress WordPress's "session expired" interstitial so it
    // doesn't race the JS auto-relogin with a login modal.
    add_action('init', [$this, 'maybeSuppressAuthCheck']);
    // Stop WordPress auto-deactivating (and permanently stripping) the imported
    // plugins whose files haven't been copied back yet — e.g. if the operator
    // opens the Plugins screen mid-restore.
    add_filter('pre_update_option_active_plugins', [Restorer::class, 'guardActivePlugins'], 10, 2);
  }

  /**
   * Remove the wp-auth-check modal while a restore is actively swapping the DB.
   * Our JS re-establishes the session via the relogin token; the core popup
   * would otherwise pop over the progress UI the instant the cookie goes stale.
   */
  public function maybeSuppressAuthCheck()
  {
    if (!is_admin() || !Restorer::isMaintenanceActive()) {
      return;
    }
    remove_action('admin_enqueue_scripts', 'wp_auth_check_load');
    remove_action('admin_print_footer_scripts', 'wp_auth_check_html', 5);
  }

  /**
   * Show ordinary visitors a 503 maintenance page while a restore is actively
   * rewriting the database and wp-content. Admins keep full access so they can
   * watch progress; the loopback runner that drives the restore is exempt.
   */
  public function maybeServeMaintenance()
  {
    if (!Restorer::isMaintenanceActive()) {
      return;
    }
    // Never block the restore runner itself.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only exemption check; the loopback is token-authenticated elsewhere.
    if (!empty($_GET[self::RUN_QUERY_VAR])) {
      return;
    }
    // Logged-in admins keep working (monitor progress, intervene if needed).
    if (current_user_can('manage_options')) {
      return;
    }

    nocache_headers();
    header('Retry-After: 120');
    wp_die(esc_html__('This site is briefly unavailable while a backup is being restored. Please check back in a few minutes.', 'snapshotify'), esc_html__('Site under maintenance', 'snapshotify'), ['response' => 503]);
  }

  public function registerRoutes()
  {
    $permission = function () {
      return current_user_can('manage_options');
    };

    register_rest_route('snapshotify/v1', '/restore/start', [
      'methods' => 'POST',
      'callback' => [$this, 'startRestore'],
      'permission_callback' => $permission,
    ]);

    // Public on purpose: the operator is logged out by the time they call this
    // (the restore replaced the users table). Authentication is the single-use
    // token minted at restore start, validated in Restorer::consumeRelogin().
    register_rest_route('snapshotify/v1', '/restore/relogin', [
      'methods' => 'POST',
      'callback' => [$this, 'reloginRestore'],
      'permission_callback' => '__return_true',
    ]);
  }

  /**
   * Re-establish the operator's session after a cross-site restore swapped the
   * users table out from under their cookie. Token-authenticated, single use.
   */
  public function reloginRestore(\WP_REST_Request $request)
  {
    $token = (string) $request->get_param('token');
    $user = Restorer::consumeRelogin($token);
    if (!$user) {
      return new \WP_Error('relogin_failed', __('Could not restore your session automatically. Please log in.', 'snapshotify'), ['status' => 403]);
    }

    wp_set_current_user($user->ID);
    wp_set_auth_cookie($user->ID, true);

    // The browser must reload to pick up a REST nonce tied to the new session;
    // a nonce minted in this same request predates the cookie the client will
    // send next. The JS reloads on success.
    return new \WP_REST_Response(['status' => 'success', 'data' => ['user' => $user->user_login]], 200);
  }

  public function startRestore(\WP_REST_Request $request)
  {
    if (!wp_verify_nonce($request->get_header('X-WP-Nonce'), 'wp_rest')) {
      return new \WP_Error('invalid_nonce', 'Invalid nonce', ['status' => 403]);
    }

    $backupId = (int) $request->get_param('backup_id');
    if (!$backupId) {
      return new \WP_Error('invalid_id', 'Invalid backup id', ['status' => 400]);
    }

    // Lock out concurrent backup/upload/restore — same UX as create.
    global $wpdb;
    $snapshotify_tbl = Backuper::tableName();
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom backup table tracks long-running jobs.
    $running = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE status IN ('in_progress', 'restoring')", $snapshotify_tbl));
    if ($running > 0) {
      return new \WP_Error('backup_already_running', __('Another backup, upload, or restore is already in progress.', 'snapshotify'), ['status' => 409]);
    }

    try {
      $restorer = Restorer::start($backupId);
    } catch (\Throwable $e) {
      return new \WP_Error('restore_failed', $e->getMessage(), ['status' => 500]);
    }

    // Mint the operator's one-time re-login token now, while we still know who
    // they are and the session is valid. Handed to the JS so it can recover the
    // session once the imported users table invalidates the current cookie.
    $reloginToken = Restorer::primeRelogin(wp_get_current_user());

    self::scheduleLoopback($restorer->backupId(), $restorer->runToken());
    // Cron watchdog finishes the restore even if the loopback chain dies and
    // the operator's browser goes away mid-restore.
    Backuper::ensureWatchdog();

    // Surface the freshly-flipped backup row so the JS shows progress now.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fetches the custom backup row after restore starts.
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', $snapshotify_tbl, $restorer->backupId()));
    $backup = $row ? (new Backuper())->formatBackupPublic($row) : ['id' => $restorer->backupId()];

    return new \WP_REST_Response(
      [
        'status' => 'success',
        'data' => [
          'backup_id' => $restorer->backupId(),
          'backup' => $backup,
          'relogin_token' => $reloginToken,
        ],
      ],
      200,
    );
  }

  // ────────────────────────────────────────────────────────────
  // Loopback runner (mirrors Backup\Handler's pattern)
  // ────────────────────────────────────────────────────────────

  public static function scheduleLoopback($backupId, $runToken)
  {
    $url = add_query_arg(
      [
        self::RUN_QUERY_VAR => 1,
        'id' => (int) $backupId,
        'token' => (string) $runToken,
      ],
      home_url('/'),
    );

    wp_remote_post($url, [
      'timeout' => 0.01,
      'blocking' => false,
      'sslverify' => apply_filters('https_local_ssl_verify', false), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Mirrors WordPress core loopback SSL behavior.
      'cookies' => [],
    ]);
  }

  public function maybeHandleLoopback()
  {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Loopback is authenticated by a per-restore run token, not a browser nonce.
    if (empty($_GET[self::RUN_QUERY_VAR])) {
      return;
    }

    $id = isset($_GET['id']) ? (int) sanitize_text_field(wp_unslash($_GET['id'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Loopback is authenticated by the token below.
    $token = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Loopback is authenticated by hash_equals() against state.
    if (!$id || !$token) {
      status_header(400);
      exit();
    }

    Utils::relaxExecutionLimits();

    $restorer = new Restorer($id);
    $state = $restorer->loadState();
    if (!$state || !hash_equals((string) ($state['run_token'] ?? ''), $token)) {
      status_header(403);
      exit();
    }

    Backuper::flushAndDisconnectIfPossible();

    $payload = $restorer->tick();

    if ($payload && empty($payload['done'])) {
      self::scheduleLoopback($id, $token);
    }

    exit();
  }
}
