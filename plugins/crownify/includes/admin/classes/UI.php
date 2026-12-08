<?php

namespace DaftPlug\Rankify\Admin;

use DaftPlug\Rankify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

class UI
{
  public function __construct()
  {
    add_filter('plugin_action_links_' . RANKIFY_BASENAME, [$this, 'addPluginActionLinks']);
    add_action('admin_enqueue_scripts', [$this, 'loadAssets']);
    add_action('admin_menu', [$this, 'addMenuPages']);
    add_action('admin_head', [$this, 'hideSetupMenuItem']);
    \DaftPlug\Rankify\rankify_pro()->add_filter('pricing_url', [$this, 'customizePricingUrl']);
    \DaftPlug\Rankify\rankify_pro()->add_filter('plugin_icon', [$this, 'pluginIcon']);
    \DaftPlug\Rankify\rankify_pro()->add_filter('is_submenu_visible', [$this, 'showContactOrSupportForum'], 10, 2);

    if (Utils::hasActivePro()) {
      \DaftPlug\Rankify\rankify_pro()->add_filter('show_deactivation_subscription_cancellation', '__return_false');
    }

    if (\DaftPlug\Rankify\rankify_pro()->is_premium()) {
      \DaftPlug\Rankify\rankify_pro()->add_filter('connect/before', [$this, 'customizeActivationScreen']);
    }
  }

  /**
   * Local file Freemius uses for pricing, account and the connect header.
   * A path, not a URL: the SDK turns it into an image URL itself.
   */
  public function pluginIcon()
  {
    return RANKIFY_DIR_PATH . 'assets/media/icons/icon-256x256.png';
  }

  public function customizeActivationScreen($activation_state)
  {
    $pluginIconUrl = esc_url(plugins_url('assets/media/icons/icon-256x256.png', RANKIFY_FILE));

    echo '
      <script id="rankify-activation-customization">
        document.addEventListener("DOMContentLoaded", function() {
          const pluginIconUrl = "' .
      esc_js($pluginIconUrl) .
      '";
          const pluginIconImg = document.querySelector("#fs_connect .fs-header .fs-plugin-icon img");
          if (pluginIconImg) {
            pluginIconImg.src = pluginIconUrl;
          }
        });
      </script>
    ';

    if ($activation_state['is_license_activation']) {
      echo '
        <style id="rankify-activation-customization-styles">
          #fs_connect {
            width: 530px;
            margin: 80px auto 20px;
          }

          #fs_connect .fs-box-container {
            background-color: #ffffff;
            border: 1px solid #e5e7eb;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
            border-radius: 0.75rem;
          }

          #fs_connect .fs-content {
            padding: 20px;
          }

          #fs_connect .fs-license-key-container {
            width: auto;
            margin-top: 15px;
          }

          #fs_connect .fs-header .fs-plugin-icon {
            top: -50px;
          }

          #fs_connect #fs_license_key {
            padding: 0.5rem 0.75rem;
            width: 100%;
            border: 1px solid #e5e7eb;
            border-radius: 0.5rem;
            font-size: 0.875rem;
            color: #000000;
            background-color: #ffffff;
            line-height: 1.25rem;
          }

          #fs_connect #fs_license_key:focus {
            border-color: #3b82f6;
            outline: none;
          }

          #fs_connect .dashicons-admin-network {
            display: none;
          }

          #fs_connect a.show-license-resend-modal,
          #fs_connect #license_issues_link {
            margin-top: 5px;
            font-size: 0.75rem;
            line-height: 1.25rem;
            color: #6b7280;
            cursor: pointer;
            text-decoration: none;
            outline: none;
          }

          #fs_connect a.show-license-resend-modal:hover,
          #fs_connect #license_issues_link:hover {
            color: #374151;
            text-decoration: underline;
          }

          #fs_connect .fs-actions .button-primary {
            padding: 0.625rem 1.5rem;
            font-size: 0.875rem;
            line-height: 1.25rem;
            font-weight: 600;
            border-radius: 0.5rem;
            background-color: #2563eb;
            color: #ffffff;
            cursor: pointer;
            height: auto;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05) !important;
          }

          #fs_connect .fs-actions .button-primary:hover {
            background-color: #1d4ed8;
          }

          #fs_connect .fs-actions .button-primary:disabled {
            opacity: 0.7;
            cursor: not-allowed;
          }
        </style>
      ';
    }
  }

  public function customizePricingUrl($url)
  {
    return Utils::getUpgradeUrl();
  }

  public function showContactOrSupportForum($is_visible, $menu_id)
  {
    if ($menu_id === 'contact') {
      return \DaftPlug\Rankify\rankify_pro()->can_use_premium_code();
    }

    if ($menu_id === 'support') {
      return !\DaftPlug\Rankify\rankify_pro()->can_use_premium_code();
    }

    return $is_visible;
  }

  public function addPluginActionLinks($links)
  {
    if (!Utils::hasActivePro()) {
      $links['upgrade'] = '<a href="' . Utils::getUpgradeUrl() . '" style="color:#7c3aed;font-weight:700;display:inline-flex;align-items:center;gap:4px;">' . Utils::getUpgradeLabel() . '</a>';
    }

    $links['settings'] = '<a href="' . esc_url(admin_url('admin.php?page=rankify-settings')) . '">' . __('Settings', 'crownify') . '</a>';

    return $links;
  }

  public function addMenuPages()
  {
    $menu_label = 'Crownify';
    if (Utils::hasActivePro()) {
      $menu_label .= ' Pro';
    }

    // Free builds carry core's own count bubble, the one Plugins and Comments
    // use. It is the only thing in the sidebar that reliably pulls the eye,
    // and it flags that Pro exists without spending a word on it. Menu title
    // only: the page title becomes the browser tab, where markup would show.
    $menu_title = $menu_label;
    if (!Utils::hasActivePro()) {
      $menu_title .= ' <span class="awaiting-mod"><span class="pending-count">1</span></span>';
    }

    add_menu_page($menu_label, $menu_title, 'manage_options', 'rankify', [$this, 'renderOverviewPage'], plugins_url('assets/media/icons/menu.png', RANKIFY_FILE), 55);

    add_submenu_page('rankify', 'Overview', 'Overview', 'manage_options', 'rankify-overview', [$this, 'renderOverviewPage'], 1);
    add_submenu_page('rankify', 'Redirects & Links', 'Redirects & Links', 'manage_options', 'rankify-redirects', [$this, 'renderRedirectsPage'], 2);
    add_submenu_page('rankify', 'Settings', 'Settings', 'manage_options', 'rankify-settings', [$this, 'renderSettingsPage'], 3);

    // Not in the menu: the wizard is reached from activation, the setup notice
    // or a direct link, and a permanent menu item for a one-time task is
    // clutter the moment it is done.
    //
    // The parent has to be a real menu slug. Passing null never fills the
    // global $title, and wp-admin/admin-header.php then hands that null to
    // strip_tags() on every visit. The row has to stay registered too:
    // remove_submenu_page() drops the parent lookup, user_can_access_admin_page()
    // then checks the wrong hook and answers 403. hideSetupMenuItem() keeps it
    // out of the sidebar. The load- hook sets the title before the header runs.
    $setupHook = add_submenu_page('rankify', __('Setup', 'crownify'), __('Setup', 'crownify'), 'manage_options', 'rankify-setup', [$this, 'renderSetupPage']);
    if (is_string($setupHook) && '' !== $setupHook) {
      add_action('load-' . $setupHook, [$this, 'setSetupScreenTitle']);
    }

    remove_submenu_page('rankify', 'rankify');
    $this->addMenuSeparators();
  }

  private function addMenuSeparators()
  {
    global $menu;

    $position = null;
    foreach ($menu as $key => $item) {
      if (isset($item[2]) && $item[2] === 'rankify') {
        $position = $key;
        break;
      }
    }

    if ($position !== null) {
      if (!isset($menu[(int) ($position - 1)])) {
        $menu[(int) ($position - 1)] = ['', 'read', 'separator-rankify-top', '', 'wp-menu-separator rankify'];
      }

      if (!isset($menu[(int) ($position + 1)])) {
        $menu[(int) ($position + 1)] = ['', 'read', 'separator-rankify-bottom', '', 'wp-menu-separator rankify'];
      }

      ksort($menu);
    }
  }

  /**
   * Give the hidden setup screen a title before admin-header.php prints it.
   *
   * Removing the submenu row (so the wizard stays out of the sidebar) also
   * removes the only place WordPress looks the title up. The load- hook runs
   * before that header, which is the call that passes the title to strip_tags().
   */
  public function setSetupScreenTitle()
  {
    $GLOBALS['title'] = __('Setup', 'crownify');
  }

  /**
   * Keep the wizard out of the sidebar without unregistering it.
   *
   * The submenu row is what gives the screen a title and what lets an
   * administrator open it. Hiding the list item leaves both of those intact.
   */
  public function hideSetupMenuItem()
  {
    echo '<style id="rankify-hide-setup-menu">#adminmenu a[href="admin.php?page=rankify-setup"]{display:none}#adminmenu li:has(>a[href="admin.php?page=rankify-setup"]){display:none}</style>';
  }

  /**
   * Cache-busting version for a built asset.
   *
   * RANKIFY_VERSION only changes on release, so during development every
   * `npm run dev` produced a new bundle at a URL the browser had already
   * cached — new Tailwind classes silently did not apply, which looks exactly
   * like a broken layout rather than a stale file. Falls back to the plugin
   * version when the file cannot be stat'ed.
   */
  protected function assetVersion($relativePath)
  {
    $path = RANKIFY_DIR_PATH . $relativePath;
    $modified = file_exists($path) ? filemtime($path) : false;

    return $modified ? RANKIFY_VERSION . '.' . $modified : RANKIFY_VERSION;
  }

  public function loadAssets($hook)
  {
    wp_register_script('rankify-upgrade-menu-item-edit', false, [], RANKIFY_VERSION, true);
    wp_enqueue_script('rankify-upgrade-menu-item-edit');
    $js =
      "
      document.addEventListener('DOMContentLoaded', function () {
        const fsUpgradeItems = document.querySelectorAll(
          'span.fs-submenu-item.pricing'
        );

        fsUpgradeItems.forEach(function(fsUpgradeItem) {
          const parentLink = fsUpgradeItem.closest('a');

          fsUpgradeItem.textContent = '" .
      esc_js(Utils::getUpgradeLabel()) .
      "';
          fsUpgradeItem.style.color = '#fff';
          fsUpgradeItem.style.fontWeight = '500';
          fsUpgradeItem.style.fontSize = '12px';
          fsUpgradeItem.style.lineHeight = '1';
          fsUpgradeItem.style.background = 'linear-gradient(to right, #7c3aed, #4f46e5)';
          fsUpgradeItem.style.padding = '9px';
          fsUpgradeItem.style.display = 'flex';
          fsUpgradeItem.style.alignItems = 'center';
          fsUpgradeItem.style.justifyContent = 'center';
          fsUpgradeItem.style.borderRadius = '6px';
          fsUpgradeItem.style.border = '1px solid transparent';
          fsUpgradeItem.style.textDecoration = 'none';
        });
      });
    ";
    wp_add_inline_script('rankify-upgrade-menu-item-edit', $js);

    if ($hook && strpos($hook, 'rankify') !== false) {
      remove_all_actions('admin_notices');
      remove_all_actions('all_admin_notices');

      $dependencies = [];
      $dependencies[] = 'wp-i18n';
      $dependencies[] = 'jquery';
      // components/settings.js reads wpApiSettings.root and .nonce to reach the
      // REST route. Only wp-api-request localizes that object, so without it the
      // auto-save works by luck — whenever something else in wp-admin happens to
      // enqueue it — and silently breaks when nothing does.
      $dependencies[] = 'wp-api-request';

      // load admin styles and scripts
      wp_enqueue_style('rankify-admin', plugins_url('assets/css/admin.min.css', RANKIFY_FILE), [], $this->assetVersion('assets/css/admin.min.css'));
      wp_enqueue_script('rankify-admin', plugins_url('assets/js/admin.min.js', RANKIFY_FILE), $dependencies, $this->assetVersion('assets/js/admin.min.js'), true);
      wp_set_script_translations('rankify-admin', 'crownify');
      $dependencies[] = 'rankify-admin';

      // WP media
      wp_enqueue_media();

      // Pass PHP variables to JS
      wp_localize_script(
        'rankify-admin',
        'rankify_admin_js_vars',
        apply_filters('rankify_admin_js_vars', [
          'siteName' => get_bloginfo('name'),
          'homeUrl' => Utils::getHomeUrl('/', false),
          'upgradeUrl' => Utils::getUpgradeUrl(),
          'pluginDirUrl' => RANKIFY_DIR_URL,
          'adminUrl' => trailingslashit(admin_url('/', 'https')),
          'hasActivePro' => Utils::hasActivePro(),
          'pricingUrl' => Utils::getPricingUrl(),
          'proInfoUrl' => Utils::getProInfoUrl(),
          'settings' => $this->settingsForScript(),
        ]),
      );
    }
  }

  /**
   * Settings passed to the admin script.
   *
   * The Google client secret is a credential. The settings screen still has it
   * in its own form so it can be edited and saved; it does not need to be on
   * every Crownify screen via the localized object.
   */
  protected function settingsForScript()
  {
    $settings = get_option('rankify_settings', []);
    if (!is_array($settings)) {
      return [];
    }

    unset($settings['searchConsoleClientSecret']);

    return $settings;
  }

  public function renderPage($pageId)
  {
    ?>
<style id="rankify-admin-css">
#wpfooter {
  display: none !important;
}

#wpbody-content {
  padding-top: 0 !important;
  padding-bottom: 0 !important;
}
</style>
<div id="daftplugAdmin">
  <div id="daftplugAdminWrapper" class="relative flex flex-col min-h-[calc(100vh-46px)] md:min-h-[calc(100vh-32px)] -ml-2.5 sm:-ml-5 [&_*::-webkit-scrollbar]:w-2 [&_*::-webkit-scrollbar-thumb]:rounded-full [&_*::-webkit-scrollbar-track]:bg-transparent [&_*::-webkit-scrollbar-thumb]:bg-gray-400 [&_*::-webkit-scrollbar-thumb:hover]:bg-gray-500 -daftplugLoading">
    <header id="header" class="sticky w-full bg-white top-0 md:top-8 z-[9999] border-b border-gray-200 shadow-lg">
      <div class="w-full px-2 sm:px-5">
        <div class="flex items-center justify-between max-w-6xl 2xl:max-w-7xl w-full mx-auto py-1.5">
          <a href="<?php echo esc_url(admin_url('admin.php?page=rankify')); ?>" class="flex items-center gap-2">
            <img src="<?php echo esc_url(plugins_url('assets/media/icons/logo.png', RANKIFY_FILE)); ?>" alt="<?php esc_attr_e('Crownify Logo', 'crownify'); ?>" class="size-10">
            <span class="hidden md:block text-base font-semibold text-gray-800">
              <?php esc_html_e('Crownify', 'crownify'); ?>
              <?php if (Utils::hasActivePro()): ?>
              <span class="text-blue-600">Pro</span>
              <?php endif; ?>
            </span>
          </a>
          <div class="flex items-center gap-2">
            <a href="<?php echo esc_url(admin_url('admin.php?page=rankify-settings')); ?>" class="inline-flex items-center gap-1.5 text-sm font-medium px-2.5 py-2 rounded-lg text-gray-600 hover:bg-gray-100 hover:text-gray-900<?php echo $pageId === 'settings' ? ' bg-gray-100 text-gray-900' : ''; ?>" data-dp-tour="header-settings" aria-label="<?php esc_attr_e('Settings', 'crownify'); ?>"<?php echo $pageId === 'settings' ? ' aria-current="page"' : ''; ?>>
              <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M9.671 4.136a2.34 2.34 0 0 1 4.659 0 2.34 2.34 0 0 0 3.319 1.915 2.34 2.34 0 0 1 2.33 4.033 2.34 2.34 0 0 0 0 3.831 2.34 2.34 0 0 1-2.33 4.033 2.34 2.34 0 0 0-3.319 1.915 2.34 2.34 0 0 1-4.659 0 2.34 2.34 0 0 0-3.32-1.915 2.34 2.34 0 0 1-2.33-4.033 2.34 2.34 0 0 0 0-3.831A2.34 2.34 0 0 1 6.35 6.051a2.34 2.34 0 0 0 3.319-1.915" />
                <circle cx="12" cy="12" r="3" />
              </svg>
              <span class="hidden md:block"><?php esc_html_e('Settings', 'crownify'); ?></span>
            </a>
            <?php if (Utils::hasActivePro()): ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=rankify-contact')); ?>" class="inline-flex items-center gap-1.5 text-xs md:text-sm font-medium px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-gray-800 hover:bg-gray-50 shadow-sm">
              <span class="hidden md:block">
                <?php esc_html_e('Get Support', 'crownify'); ?>
              </span>
              🛟
            </a>
            <?php else: ?>
            <button type="button" data-needs-active-pro="true" class="group/pro inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-gradient-to-r from-violet-600 to-indigo-600 px-3.5 py-2 text-xs font-medium text-white shadow-sm hover:from-violet-700 hover:to-indigo-700 hover:shadow-md hover:shadow-violet-500/30 md:text-sm">
              <span aria-hidden="true" class="relative inline-block h-4 w-7 shrink-0 rounded-full bg-white/25 transition-colors duration-200 group-hover/pro:bg-white/40"><span class="absolute left-0.5 top-0.5 size-3 rounded-full bg-white shadow-sm transition-shadow duration-200 group-hover/pro:ring-2 group-hover/pro:ring-white/40"></span></span>
              <?php echo esc_html(Utils::getUpgradeLabel()); ?>
            </button>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </header>
    <main id="content" class="flex flex-col w-full py-5 px-2 sm:px-5">
      <?php include_once path_join(RANKIFY_DIR_PATH, 'includes/admin/views/' . $pageId . '.php'); ?>
    </main>
    <footer id="footer" class="mt-auto w-full">
      <div class="w-full px-2 sm:px-5">
        <div class="flex items-center justify-between max-w-6xl 2xl:max-w-7xl w-full mx-auto pb-3">
          <span class="text-xs sm:text-sm text-gray-500">
            © <?php echo esc_html(gmdate('Y')); ?> <a href="https://daftplug.com/" target="_blank" rel="noopener noreferrer" class="hover:text-blue-600 focus:outline-hidden focus:underline">DaftPlug</a>. <?php esc_html_e('All rights reserved.', 'crownify'); ?>
          </span>
          <ul>
            <li class="m-0 p-0 inline-block relative pe-5 text-xs sm:text-sm text-text-gray-500 align-middle last:pe-0 last-of-type:before:hidden before:absolute before:top-1/2 before:end-2 before:-translate-y-1/2 before:w-px before:h-3.5 before:rotate-12 before:bg-gray-400">
              <a class="hover:text-blue-600 focus:outline-hidden focus:underline" href="https://daftplug.com/crownify/" target="_blank" rel="noopener noreferrer">
                About
              </a>
            </li>
            <?php if (Utils::hasActivePro()): ?>
            <li class="m-0 p-0 inline-block relative pe-5 text-xs sm:text-sm text-text-gray-500 align-middle last:pe-0 last-of-type:before:hidden before:absolute before:top-1/2 before:end-2 before:-translate-y-1/2 before:w-px before:h-3.5 before:rotate-12 before:bg-gray-400">
              <a class="hover:text-blue-600 focus:outline-hidden focus:underline" href="<?php echo esc_url(admin_url('admin.php?page=rankify-account')); ?>">
                License
              </a>
            </li>
            <?php else: ?>
            <li class="m-0 p-0 inline-block relative pe-5 text-xs sm:text-sm text-text-gray-500 align-middle last:pe-0 last-of-type:before:hidden before:absolute before:top-1/2 before:end-2 before:-translate-y-1/2 before:w-px before:h-3.5 before:rotate-12 before:bg-gray-400">
              <a class="hover:text-blue-600 focus:outline-hidden focus:underline" href="<?php echo esc_url('https://wordpress.org/support/plugin/crownify/'); ?>">
                Support Forum
              </a>
            </li>
            <?php endif; ?>
          </ul>
        </div>
      </div>
    </footer>
  </div>
</div>
<?php
  }

  public function renderOverviewPage()
  {
    return $this->renderPage('overview');
  }

  public function renderSettingsPage()
  {
    return $this->renderPage('settings');
  }

  public function renderRedirectsPage()
  {
    return $this->renderPage('redirects');
  }

  public function renderSetupPage()
  {
    return $this->renderPage('setup');
  }
}
