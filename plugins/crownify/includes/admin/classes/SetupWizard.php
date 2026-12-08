<?php

namespace DaftPlug\Rankify\Admin;

use DaftPlug\Rankify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * First-run setup.
 *
 * The wizard deliberately asks only the questions that change what Crownify
 * actually outputs, and that it cannot work out for itself. Everything with a
 * sensible default stays out of it — a fourteen-step wizard that re-asks what
 * the plugin already knows is how people learn to click "skip".
 *
 * It is never mandatory. Crownify produces correct output from the moment it is
 * activated, so the wizard improves the result rather than unlocking it.
 */
class SetupWizard
{
  const DONE_OPTION = 'rankify_setup_complete';
  const OFFERED_OPTION = 'rankify_setup_offered';

  public function __construct()
  {
    add_action('admin_init', [$this, 'maybeRedirect']);
    add_action('admin_notices', [$this, 'renderNotice']);
    add_action('rest_api_init', [$this, 'registerRoutes']);
  }

  public static function isComplete()
  {
    return (bool) get_option(self::DONE_OPTION);
  }

  /**
   * Open the wizard once, the first time someone visits Crownify's own dashboard.
   *
   * Deliberately not an activation redirect. Freemius performs its own redirect
   * on activation to collect a license key, and two plugins redirecting from the
   * same activation is a race that Crownify was winning — so a Pro user was never
   * asked for their key at all. Waiting for a deliberate visit to the dashboard
   * also means a bulk activation or a WP-CLI install has nothing to hijack.
   */
  public function maybeRedirect()
  {
    if (self::isComplete() || get_option(self::OFFERED_OPTION)) {
      return;
    }

    if (is_network_admin() || wp_doing_ajax() || !current_user_can('manage_options')) {
      return;
    }

    // Only from the dashboard itself. Landing on Settings or Redirects is a
    // deliberate act with somewhere specific in mind, and bouncing that to the
    // wizard would read as the plugin losing the click.
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    if ('rankify' !== $page && 'rankify-overview' !== $page) {
      return;
    }

    // Freemius still wants the screen: its license form and opt-in both render
    // over the dashboard while the plugin is in activation mode. Let it finish
    // — the next visit is not in activation mode and the wizard opens then.
    if (function_exists('DaftPlug\Rankify\rankify_pro') && \DaftPlug\Rankify\rankify_pro()->is_activation_mode()) {
      return;
    }

    // Recorded before redirecting rather than on completion, so a wizard that is
    // skipped, closed or abandoned halfway does not reopen on every visit. The
    // admin notice below is what invites the user back after that.
    update_option(self::OFFERED_OPTION, 1, false);

    wp_safe_redirect(admin_url('admin.php?page=rankify-setup'));
    exit();
  }

  /**
   * A dismissible prompt for anyone who did not land on the wizard — a bulk
   * activation, or an install done over WP-CLI.
   */
  public function renderNotice()
  {
    if (self::isComplete() || !current_user_can('manage_options')) {
      return;
    }

    $screen = get_current_screen();
    if ($screen && false !== strpos((string) $screen->id, 'rankify')) {
      return;
    }
    ?>
    <div class="notice notice-info is-dismissible" style="border-left-color:#2563eb;">
      <p style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:10px 0;">
        <strong><?php esc_html_e('Crownify is running with sensible defaults.', 'crownify'); ?></strong>
        <span><?php esc_html_e('Two minutes of setup will make it fit your site, and show you what it already found from your old SEO plugin.', 'crownify'); ?></span>
        <a href="<?php echo esc_url(admin_url('admin.php?page=rankify-setup')); ?>" class="button button-primary"><?php esc_html_e('Start setup', 'crownify'); ?></a>
      </p>
    </div>
    <?php
  }

  public function registerRoutes()
  {
    \DaftPlug\Rankify\Helpers\Utils::registerRestRoute('/setup/complete', [
      'methods' => 'POST',
      'permission_callback' => function () {
        return current_user_can('manage_options');
      },
      'callback' => [$this, 'handleComplete'],
    ]);
  }

  public function handleComplete(\WP_REST_Request $request)
  {
    if (!wp_verify_nonce($request->get_header('X-WP-Nonce'), 'wp_rest')) {
      return new \WP_Error('invalid_nonce', __('Invalid nonce', 'crownify'), ['status' => 403]);
    }

    update_option(self::DONE_OPTION, current_time('mysql', true), false);

    return new \WP_REST_Response(['complete' => true], 200);
  }

  /**
   * The one thing the wizard cannot ask about honestly without checking first:
   * a site set to discourage search engines will not be indexed no matter what
   * Crownify emits, and saying nothing about it would waste the user's time.
   */
  public static function siteIsDiscouraged()
  {
    return '0' === (string) get_option('blog_public');
  }

  /**
   * Post types worth offering, with the labels a person recognises.
   *
   * @return array<string,string>
   */
  public static function postTypes()
  {
    $types = [];

    foreach (get_post_types(['public' => true, 'show_ui' => true], 'objects') as $type) {
      if ('attachment' === $type->name) {
        continue;
      }

      $types[$type->name] = $type->labels->name;
    }

    return $types;
  }

  /**
   * Whether this site looks like a personal blog or an organisation.
   *
   * A guess, offered as a default the user can change — with one author and no
   * company name configured, "person" is right far more often than not.
   */
  public static function guessSiteType()
  {
    $current = Utils::getSetting('schemaSiteType');
    if (is_string($current) && '' !== $current) {
      return $current;
    }

    $authors = get_users(['who' => 'authors', 'number' => 2, 'fields' => 'ID']);

    return count($authors) > 1 ? 'organization' : 'person';
  }
}
