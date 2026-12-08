<?php

namespace DaftPlug\Snapshotify\Admin;

use DaftPlug\Snapshotify\Features\Backup\Backuper;
use DaftPlug\Snapshotify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Snapshotify entry in the WordPress admin bar.
 *
 * Navigation and status only — no backup or restore actions. Those are heavy,
 * slow, and awkward to undo, so they stay behind the Backups screen's own
 * confirmation flow rather than sitting one stray click away on every page.
 *
 * Lives under admin/ rather than the backup feature because it neither reads
 * nor drives the backup pipeline; it links to admin screens and shows a
 * timestamp.
 */
class AdminBar
{
  public function __construct()
  {
    add_action('admin_bar_menu', [$this, 'addMenuItems'], 10000);
    add_action('wp_head', [$this, 'injectStyles']);
    add_action('admin_head', [$this, 'injectStyles']);
  }

  public function injectStyles()
  {
    if (!is_admin_bar_showing() || !current_user_can('manage_options')) {
      return;
    }

    echo '<style id="snapshotify-admin-bar-styles">#wp-admin-bar-snapshotify-upgrade > .ab-item { color: #fff !important; font-weight: 500 !important; font-size: 12px !important; line-height: 1 !important; background: linear-gradient(to right, #7c3aed, #4f46e5) !important; padding: 10px !important; height: auto !important; margin: 7px 10px 5px 10px !important; display: flex !important; align-items: center !important; justify-content: center !important; border-radius: 6px !important; border: 1px solid transparent !important; text-decoration: none !important; } #wp-admin-bar-snapshotify-upgrade > .ab-item:hover, #wp-admin-bar-snapshotify-upgrade > .ab-item:focus { background: linear-gradient(to right, #6d28d9, #4338ca) !important; color: #fff !important; }</style>';
  }

  public function addMenuItems($adminBar)
  {
    if (!current_user_can('manage_options')) {
      return;
    }

    $adminBar->add_menu([
      'id' => 'snapshotify',
      'title' => 'Snapshotify',
      'href' => admin_url('admin.php?page=snapshotify-backups'),
    ]);

    $adminBar->add_menu([
      'id' => 'snapshotify-status',
      'parent' => 'snapshotify',
      'title' => $this->statusTitle(),
      'href' => admin_url('admin.php?page=snapshotify-backups'),
    ]);

    $adminBar->add_menu([
      'id' => 'snapshotify-backups',
      'parent' => 'snapshotify',
      'title' => __('Manage backups', 'snapshotify'),
      'href' => admin_url('admin.php?page=snapshotify-backups'),
    ]);

    $adminBar->add_menu([
      'id' => 'snapshotify-settings',
      'parent' => 'snapshotify',
      'title' => __('Settings', 'snapshotify'),
      'href' => admin_url('admin.php?page=snapshotify-settings'),
    ]);

    if (!Utils::hasActivePro()) {
      $adminBar->add_menu([
        'id' => 'snapshotify-upgrade',
        'parent' => 'snapshotify',
        'title' => Utils::getUpgradeLabel(),
        // Via the SDK so the link follows the install's licence state. Admin\UI
        // filters Freemius' `pricing_url` onto Utils::getUpgradeUrl(), so this
        // opens the Pro popup without a second hardcoded copy of the URL.
        'href' => \DaftPlug\Snapshotify\snapshotify_pro()->get_upgrade_url(),
      ]);
    }
  }

  /**
   * First child item: how fresh the newest backup is, or what's running now.
   */
  private function statusTitle()
  {
    if (!class_exists(Backuper::class)) {
      return __('Backups', 'snapshotify');
    }

    $summary = Backuper::getSummary();

    if ($summary['running']) {
      return ($summary['running']->status ?? '') === 'restoring' ? __('Restore in progress…', 'snapshotify') : __('Backup in progress…', 'snapshotify');
    }

    if (!$summary['latest']) {
      return __('No backups yet', 'snapshotify');
    }

    $timestamp = (int) get_date_from_gmt($summary['latest']->created_at, 'U');
    if ($timestamp <= 0) {
      return __('Backups', 'snapshotify');
    }

    /* translators: 1: human readable time difference (e.g. "2 hours"), 2: storage location name. */
    return sprintf(__('Last backup %1$s ago · %2$s', 'snapshotify'), human_time_diff($timestamp), Utils::getLocationLabel($summary['latest']->location ?: 'local'));
  }
}
