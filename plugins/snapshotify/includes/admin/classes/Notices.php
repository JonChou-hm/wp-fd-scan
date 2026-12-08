<?php

namespace DaftPlug\Snapshotify\Admin;

use DaftPlug\Snapshotify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

class Notices
{
  const INSTALL_TIME_OPTION = 'snapshotify_install_time';
  const REVIEW_DISMISS_OPTION = 'snapshotify_review_notice_dismissed';
  const UPGRADE_DISMISS_OPTION = 'snapshotify_upgrade_notice_dismissed';
  const STACK_DISMISS_OPTION = 'snapshotify_stack_notice_dismissed';

  const REVIEW_DELAY = 7 * DAY_IN_SECONDS;
  const REVIEW_DISMISS_PERIOD = 3 * MONTH_IN_SECONDS;

  const UPGRADE_DELAY = DAY_IN_SECONDS;
  const UPGRADE_DISMISS_PERIOD = MONTH_IN_SECONDS;

  const STACK_DELAY = 3 * DAY_IN_SECONDS;
  const STACK_DISMISS_PERIOD = 7 * DAY_IN_SECONDS;

  const REVIEW_URL = 'https://wordpress.org/support/plugin/snapshotify/reviews/#new-post';

  public function __construct()
  {
    add_action('admin_init', [$this, 'recordInstallTime']);
    add_action('admin_notices', [$this, 'renderNotices']);
    add_action('wp_ajax_snapshotify_dismiss_notice', [$this, 'handleDismiss']);
    add_action('wp_ajax_snapshotify_install_stack_plugin', [$this, 'handleStackInstall']);
  }

  /**
   * The DaftPlug plugin stack promoted by the cross-sell notice.
   * Keyed by the WordPress.org slug, which is also the install source.
   *
   * `folders`, when set, is the complete directory list for that plugin.
   * Crownify's free build is crownify/rankify.php. Pro keeps rankify-pro/ or
   * rankify/ with the same rankify.php main file and the RANKIFY_VERSION constant.
   * Other entries keep slug, slug-pro, and slug-premium.
   */
  private function getStackPlugins()
  {
    return [
      'lightify' => [
        'name' => __('Lightify', 'snapshotify'),
        'tagline' => __('Caching, asset & media optimization and Core Web Vitals monitoring.', 'snapshotify'),
        'constant' => 'LIGHTIFY_VERSION',
      ],
      'generatify' => [
        'name' => __('Generatify', 'snapshotify'),
        'tagline' => __('AI suite with chatbot, content generation, agents and automations.', 'snapshotify'),
        'constant' => 'GENERATIFY_VERSION',
      ],
      'progressify' => [
        'name' => __('Progressify', 'snapshotify'),
        'tagline' => __('PWA features: install prompts, offline access and push notifications.', 'snapshotify'),
        'constant' => 'PROGRESSIFY_VERSION',
      ],
      'crownify' => [
        'name' => __('Crownify', 'snapshotify'),
        'tagline' => __('SEO and GEO: meta tags, schema, sitemaps, redirects and AI citations.', 'snapshotify'),
        'constant' => 'RANKIFY_VERSION',
        'file' => 'rankify.php',
        'folders' => ['crownify', 'rankify-pro', 'rankify'],
      ],
    ];
  }

  public function recordInstallTime()
  {
    if (!get_option(self::INSTALL_TIME_OPTION)) {
      update_option(self::INSTALL_TIME_OPTION, time());
    }
  }

  public function renderNotices()
  {
    if (!current_user_can('manage_options')) {
      return;
    }

    if (Utils::hasActivePro()) {
      return;
    }

    $showReview = $this->shouldShow(self::REVIEW_DISMISS_OPTION, self::REVIEW_DELAY, self::REVIEW_DISMISS_PERIOD);
    $showUpgrade = $this->shouldShow(self::UPGRADE_DISMISS_OPTION, self::UPGRADE_DELAY, self::UPGRADE_DISMISS_PERIOD);

    $stackPlugins = [];
    $showStack = false;
    if ($this->canInstallPlugins() && $this->shouldShow(self::STACK_DISMISS_OPTION, self::STACK_DELAY, self::STACK_DISMISS_PERIOD)) {
      $stackPlugins = $this->getStackPluginsWithStatus();
      foreach ($stackPlugins as $plugin) {
        if ($plugin['state'] !== 'active') {
          $showStack = true;
          break;
        }
      }
    }

    if (!$showReview && !$showUpgrade && !$showStack) {
      return;
    }

    $this->renderStyles();
    $this->renderDismissScript();

    if ($showReview) {
      $this->renderReviewNotice();
    }

    if ($showUpgrade) {
      $this->renderUpgradeNotice();
    }

    if ($showStack) {
      $this->renderStackNotice($stackPlugins);
    }
  }

  private function canInstallPlugins()
  {
    if (Utils::hasActivePro()) {
      return false;
    }

    return current_user_can('install_plugins') && current_user_can('activate_plugins');
  }

  private function getStackPluginsWithStatus()
  {
    $plugins = $this->getStackPlugins();

    foreach ($plugins as $slug => $plugin) {
      $status = $this->getPluginStatus($slug, $plugin);
      $plugins[$slug]['state'] = $status['state'];
      $plugins[$slug]['file'] = $status['file'];
    }

    return $plugins;
  }

  /**
   * Detect whether a stack plugin is active, installed but inactive, or missing.
   * Matches the free folder and the Freemius premium folders (slug-pro / slug-premium),
   * unless the entry sets its own folder list. An entry can also require a main file.
   */
  private function getPluginStatus($slug, array $plugin)
  {
    if (defined($plugin['constant'])) {
      return ['state' => 'active', 'file' => ''];
    }

    if (!function_exists('get_plugins')) {
      require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $folders = $this->pluginFolders($slug, $plugin);
    $mainFile = isset($plugin['file']) ? strtolower((string) $plugin['file']) : '';

    foreach (get_plugins() as $file => $data) {
      if (!in_array(strtolower(dirname($file)), $folders, true)) {
        continue;
      }

      if ($mainFile !== '' && strtolower(basename($file)) !== $mainFile) {
        continue;
      }

      return [
        'state' => is_plugin_active($file) ? 'active' : 'inactive',
        'file' => $file,
      ];
    }

    return ['state' => 'missing', 'file' => ''];
  }

  /**
   * Directories that belong to one stack plugin.
   * An explicit list replaces the default. Otherwise the WordPress.org slug,
   * slug-pro, and slug-premium are used, which is what the other entries need.
   */
  private function pluginFolders($slug, array $plugin)
  {
    if (!empty($plugin['folders']) && is_array($plugin['folders'])) {
      $folders = [];
      foreach ($plugin['folders'] as $folder) {
        $folder = strtolower((string) $folder);
        if ($folder === '' || in_array($folder, $folders, true)) {
          continue;
        }
        $folders[] = $folder;
      }

      return $folders;
    }

    return [strtolower($slug), strtolower("{$slug}-pro"), strtolower("{$slug}-premium")];
  }

  private function shouldShow($dismissOption, $delay, $dismissPeriod)
  {
    $installedAt = (int) get_option(self::INSTALL_TIME_OPTION, 0);
    if (!$installedAt || time() - $installedAt < $delay) {
      return false;
    }

    $dismissedAt = (int) get_option($dismissOption, 0);
    if ($dismissedAt && time() - $dismissedAt < $dismissPeriod) {
      return false;
    }

    return true;
  }

  private function renderReviewNotice()
  {
    $nonce = wp_create_nonce('snapshotify_dismiss_notice');
    $logoUrl = plugins_url('assets/media/icons/logo.png', SNAPSHOTIFY_FILE);
    ?>
<div class="notice notice-info is-dismissible snapshotify-notice" data-snapshotify-notice="review" data-nonce="<?php echo esc_attr($nonce); ?>">
  <div class="snapshotify-notice-inner">
    <img class="snapshotify-notice-logo" src="<?php echo esc_url($logoUrl); ?>" alt="Snapshotify" />
    <div class="snapshotify-notice-body">
      <h3 class="snapshotify-notice-title"><?php esc_html_e('Enjoying Snapshotify?', 'snapshotify'); ?></h3>
      <p><?php esc_html_e('If Snapshotify has been helpful, please take a moment to leave a 5-star review on WordPress.org. It takes less than a minute and helps a lot!', 'snapshotify'); ?></p>
      <p class="snapshotify-notice-actions">
        <a href="<?php echo esc_url(self::REVIEW_URL); ?>" target="_blank" rel="noopener" class="button button-primary snapshotify-notice-action"><?php esc_html_e('Leave a 5-star review ⭐', 'snapshotify'); ?></a>
        <button type="button" class="button button-secondary snapshotify-notice-dismiss"><?php esc_html_e('Maybe later', 'snapshotify'); ?></button>
      </p>
    </div>
  </div>
</div>
<?php
  }

  private function renderUpgradeNotice()
  {
    $nonce = wp_create_nonce('snapshotify_dismiss_notice');
    $logoUrl = plugins_url('assets/media/icons/logo.png', SNAPSHOTIFY_FILE);
    ?>
<div class="notice notice-info is-dismissible snapshotify-notice" data-snapshotify-notice="upgrade" data-nonce="<?php echo esc_attr($nonce); ?>">
  <div class="snapshotify-notice-inner">
    <img class="snapshotify-notice-logo" src="<?php echo esc_url($logoUrl); ?>" alt="Snapshotify" />
    <div class="snapshotify-notice-body">
      <h3 class="snapshotify-notice-title"><?php esc_html_e('Unlock the full power of Snapshotify', 'snapshotify'); ?></h3>
      <p><?php esc_html_e('Enable Snapshotify Pro to unlock all advanced features and priority support.', 'snapshotify'); ?></p>
      <p class="snapshotify-notice-actions">
        <a href="<?php echo esc_url(Utils::getUpgradeUrl()); ?>" class="button button-primary"><?php echo esc_html(Utils::getUpgradeLabel()); ?></a>
        <button type="button" class="button button-secondary snapshotify-notice-dismiss"><?php esc_html_e('Dismiss', 'snapshotify'); ?></button>
      </p>
    </div>
  </div>
</div>
<?php
  }

  private function renderStackNotice($plugins)
  {
    $nonce = wp_create_nonce('snapshotify_dismiss_notice');
    $installNonce = wp_create_nonce('snapshotify_install_stack');
    $logoUrl = plugins_url('assets/media/icons/logo.png', SNAPSHOTIFY_FILE);

    $labels = [
      'missing' => __('Not installed', 'snapshotify'),
      'inactive' => __('Installed, inactive', 'snapshotify'),
      'active' => __('Active', 'snapshotify'),
    ];
    ?>
<div class="notice notice-info is-dismissible snapshotify-notice" data-snapshotify-notice="stack" data-nonce="<?php echo esc_attr($nonce); ?>" data-install-nonce="<?php echo esc_attr($installNonce); ?>">
  <div class="snapshotify-notice-inner">
    <img class="snapshotify-notice-logo" src="<?php echo esc_url($logoUrl); ?>" alt="Snapshotify" />
    <div class="snapshotify-notice-body">
      <h3 class="snapshotify-notice-title"><?php esc_html_e('Complete your DaftPlug stack', 'snapshotify'); ?></h3>
      <p><?php esc_html_e('Snapshotify works even better next to our other free plugins. Install and activate the missing ones in a single click.', 'snapshotify'); ?></p>
      <ul class="snapshotify-stack-list">
        <?php foreach ($plugins as $slug => $plugin): ?>
        <li class="snapshotify-stack-item" data-slug="<?php echo esc_attr($slug); ?>" data-state="<?php echo esc_attr($plugin['state']); ?>">
          <span class="snapshotify-stack-info">
            <strong><?php echo esc_html($plugin['name']); ?></strong>
            <span class="snapshotify-stack-tagline"><?php echo esc_html($plugin['tagline']); ?></span>
          </span>
          <span class="snapshotify-stack-badge <?php echo $plugin['state'] === 'active' ? 'is-done' : ''; ?>"><?php echo esc_html($labels[$plugin['state']]); ?></span>
        </li>
        <?php endforeach; ?>
      </ul>
      <p class="snapshotify-notice-actions">
        <button type="button" class="button button-primary snapshotify-stack-install"><?php esc_html_e('Install & activate for free', 'snapshotify'); ?></button>
        <button type="button" class="button button-secondary snapshotify-notice-dismiss"><?php esc_html_e('Not now', 'snapshotify'); ?></button>
      </p>
      <p class="snapshotify-stack-status" role="status" aria-live="polite"></p>
    </div>
  </div>
</div>
<?php $this->renderStackScript();
  }

  private function renderStackScript()
  {
    $strings = [
      'working' => __('Installing…', 'snapshotify'),
      /* translators: 1: plugin name, 2: current plugin number, 3: total plugins */
      'progress' => __('Installing %1$s (%2$d of %3$d)…', 'snapshotify'),
      'done' => __('Active', 'snapshotify'),
      'failed' => __('Failed', 'snapshotify'),
      'allDone' => __('All done! Your DaftPlug stack is ready. Reloading…', 'snapshotify'),
      'someFailed' => __('Some plugins could not be installed. You can install them manually from Plugins → Add New.', 'snapshotify'),
      'genericError' => __('Something went wrong. Please try again.', 'snapshotify'),
      'buttonWorking' => __('Installing…', 'snapshotify'),
      'buttonRetry' => __('Retry', 'snapshotify'),
    ];
    ?>
<script>
(function() {
  var notice = document.querySelector('.snapshotify-notice[data-snapshotify-notice="stack"]');
  if (!notice) return;

  var button = notice.querySelector('.snapshotify-stack-install');
  var statusEl = notice.querySelector('.snapshotify-stack-status');
  var ajaxUrl = <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>;
  var nonce = notice.getAttribute('data-install-nonce');
  var i18n = <?php echo wp_json_encode($strings); ?>;

  function format(template, values) {
    return template.replace(/%(\d)\$[sd]/g, function(match, index) {
      return values[index - 1];
    });
  }

  function installOne(slug) {
    var body = new URLSearchParams();
    body.append('action', 'snapshotify_install_stack_plugin');
    body.append('slug', slug);
    body.append('_wpnonce', nonce);

    return fetch(ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      body: body,
    })
      .then(function(response) {
        return response.json();
      })
      .then(function(json) {
        if (json && json.success) {
          return { ok: true };
        }
        return { ok: false, message: (json && json.data && json.data.message) || i18n.genericError };
      })
      .catch(function() {
        return { ok: false, message: i18n.genericError };
      });
  }

  button.addEventListener('click', function() {
    var items = Array.prototype.slice.call(notice.querySelectorAll('.snapshotify-stack-item')).filter(function(item) {
      return item.getAttribute('data-state') !== 'active';
    });

    if (!items.length) return;

    button.disabled = true;
    button.textContent = i18n.buttonWorking;
    statusEl.textContent = '';

    var failed = 0;

    var chain = items.reduce(function(promise, item, index) {
      return promise.then(function() {
        var slug = item.getAttribute('data-slug');
        var name = item.querySelector('strong').textContent;
        var badge = item.querySelector('.snapshotify-stack-badge');

        badge.className = 'snapshotify-stack-badge is-working';
        badge.textContent = i18n.working;
        statusEl.textContent = format(i18n.progress, [name, index + 1, items.length]);

        return installOne(slug).then(function(result) {
          if (result.ok) {
            item.setAttribute('data-state', 'active');
            badge.className = 'snapshotify-stack-badge is-done';
            badge.textContent = i18n.done;
          } else {
            failed++;
            badge.className = 'snapshotify-stack-badge is-error';
            badge.textContent = i18n.failed;
            badge.title = result.message;
          }
        });
      });
    }, Promise.resolve());

    chain.then(function() {
      if (failed) {
        statusEl.textContent = i18n.someFailed;
        button.disabled = false;
        button.textContent = i18n.buttonRetry;
        return;
      }

      statusEl.textContent = i18n.allDone;
      window.location.reload();
    });
  });
})();
</script>
<?php
  }

  private function renderStyles()
  {
    static $printed = false;
    if ($printed) {
      return;
    }
    $printed = true;?>
<style>
.snapshotify-notice {
  padding: 16px 38px 16px 16px;
}

.snapshotify-notice-inner {
  display: flex;
  align-items: flex-start;
  gap: 16px;
}

.snapshotify-notice-logo {
  width: 56px;
  height: 56px;
  flex: 0 0 56px;
  border-radius: 8px;
  object-fit: contain;
}

.snapshotify-notice-body {
  flex: 1;
  min-width: 0;
}

.snapshotify-notice-title {
  margin: 0 0 6px;
  font-size: 18px;
  line-height: 1.3;
  font-weight: 600;
}

.snapshotify-notice-body p {
  margin: 0 0 10px;
  font-size: 14px;
}

.snapshotify-notice-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin: 0 !important;
}

.snapshotify-notice[data-snapshotify-notice="upgrade"] .button-primary {
  background: linear-gradient(to right, #7c3aed, #4f46e5);
  border-color: #6d28d9;
  color: #fff;
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
}

.snapshotify-notice[data-snapshotify-notice="upgrade"] .button-primary:hover,
.snapshotify-notice[data-snapshotify-notice="upgrade"] .button-primary:focus {
  background: linear-gradient(to right, #6d28d9, #4338ca);
  border-color: #5b21b6;
  color: #fff;
  box-shadow: 0 4px 6px -1px rgb(139 92 246 / 0.3);
}

.snapshotify-stack-list {
  margin: 0 0 12px;
  padding: 0;
  list-style: none;
  display: grid;
  gap: 6px;
  max-width: 720px;
}

.snapshotify-stack-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin: 0;
  padding: 8px 12px;
  border: 1px solid #dcdcde;
  border-radius: 6px;
  background: #fff;
}

.snapshotify-stack-info {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.snapshotify-stack-tagline {
  color: #646970;
  font-size: 12px;
}

.snapshotify-stack-badge {
  flex: 0 0 auto;
  font-size: 12px;
  font-weight: 600;
  color: #646970;
  white-space: nowrap;
}

.snapshotify-stack-badge.is-done {
  color: #007017;
}

.snapshotify-stack-badge.is-working {
  color: #2271b1;
}

.snapshotify-stack-badge.is-error {
  color: #b32d2e;
  cursor: help;
}

.snapshotify-stack-status:empty {
  display: none;
}

.snapshotify-stack-status {
  margin: 10px 0 0 !important;
  font-size: 13px;
  color: #646970;
}
</style>
<?php
  }

  private function renderDismissScript()
  {
    static $printed = false;
    if ($printed) {
      return;
    }
    $printed = true;
    ?>
<script>
(function() {
  document.addEventListener('click', function(e) {
    const notice = e.target.closest('.snapshotify-notice');
    if (!notice) return;

    const isDismiss = e.target.matches('.notice-dismiss, .snapshotify-notice-dismiss');
    const isAction = e.target.closest('.snapshotify-notice-action');
    if (!isDismiss && !isAction) return;

    const key = notice.getAttribute('data-snapshotify-notice');
    const nonce = notice.getAttribute('data-nonce');
    if (!key || !nonce) return;

    const body = new URLSearchParams();
    body.append('action', 'snapshotify_dismiss_notice');
    body.append('notice', key);
    body.append('_wpnonce', nonce);

    fetch('<?php echo esc_url(admin_url('admin-ajax.php')); ?>', {
      method: 'POST',
      credentials: 'same-origin',
      body: body,
    });

    if (e.target.matches('.snapshotify-notice-dismiss')) {
      notice.style.display = 'none';
    }
  });
})();
</script>
<?php
  }

  public function handleDismiss()
  {
    check_ajax_referer('snapshotify_dismiss_notice');

    if (!current_user_can('manage_options')) {
      wp_send_json_error();
    }

    $notice = isset($_POST['notice']) ? sanitize_key(wp_unslash($_POST['notice'])) : '';
    $map = [
      'review' => self::REVIEW_DISMISS_OPTION,
      'upgrade' => self::UPGRADE_DISMISS_OPTION,
      'stack' => self::STACK_DISMISS_OPTION,
    ];

    if (!isset($map[$notice])) {
      wp_send_json_error();
    }

    update_option($map[$notice], time());
    wp_send_json_success();
  }

  /**
   * Installs (if needed) and activates a single plugin of the DaftPlug stack.
   * The JavaScript calls this once per missing plugin so each request stays short.
   */
  public function handleStackInstall()
  {
    if (Utils::hasActivePro()) {
      wp_send_json_error(['message' => __('Cross-promotion is only available in the free version.', 'snapshotify')]);
    }

    check_ajax_referer('snapshotify_install_stack');

    if (!$this->canInstallPlugins()) {
      wp_send_json_error(['message' => __('You do not have permission to install plugins on this site.', 'snapshotify')]);
    }

    $slug = isset($_POST['slug']) ? sanitize_key(wp_unslash($_POST['slug'])) : '';
    $plugins = $this->getStackPlugins();

    if (!isset($plugins[$slug])) {
      wp_send_json_error(['message' => __('Unknown plugin.', 'snapshotify')]);
    }

    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/misc.php';
    require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
    require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

    $status = $this->getPluginStatus($slug, $plugins[$slug]);

    if ($status['state'] === 'active') {
      wp_send_json_success(['state' => 'active']);
    }

    $pluginFile = $status['file'];

    if ($status['state'] === 'missing') {
      $api = plugins_api('plugin_information', [
        'slug' => $slug,
        'fields' => ['sections' => false],
      ]);

      if (is_wp_error($api)) {
        wp_send_json_error(['message' => $api->get_error_message()]);
      }

      $skin = new \WP_Ajax_Upgrader_Skin();
      $upgrader = new \Plugin_Upgrader($skin);
      $result = $upgrader->install($api->download_link);

      if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()]);
      }

      if (is_wp_error($skin->result)) {
        wp_send_json_error(['message' => $skin->result->get_error_message()]);
      }

      if ($skin->get_errors()->has_errors()) {
        wp_send_json_error(['message' => $skin->get_error_messages()]);
      }

      if ($result === null) {
        // Usually means WordPress could not write to the filesystem without FTP credentials.
        wp_send_json_error(['message' => __('WordPress could not access the filesystem to install the plugin. Please install it manually from Plugins → Add New.', 'snapshotify')]);
      }

      $pluginFile = $upgrader->plugin_info();
    }

    if (empty($pluginFile)) {
      wp_send_json_error(['message' => __('The plugin was installed but its main file could not be found.', 'snapshotify')]);
    }

    $activated = activate_plugin($pluginFile);

    if (is_wp_error($activated)) {
      wp_send_json_error(['message' => $activated->get_error_message()]);
    }

    wp_send_json_success(['state' => 'active']);
  }
}
