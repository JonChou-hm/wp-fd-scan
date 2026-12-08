<?php

namespace DaftPlug\Snapshotify\Admin;

use DaftPlug\Snapshotify\Features\Backup\Backuper;
use DaftPlug\Snapshotify\Features\Backup\RemoteStorage;
use DaftPlug\Snapshotify\Features\Backup\Schedule;
use DaftPlug\Snapshotify\Helpers\Utils;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * "At a glance" widget on the WordPress dashboard.
 *
 * Answers the only question that matters between visits to the plugin's own
 * screens: is there a recent backup, and is the next one coming. Everything
 * else stays on the Backups page.
 *
 * Rendered server-side rather than through the plugin's REST endpoints — the
 * dashboard is not the plugin's screen, so it should not pull in the admin
 * bundle (a stylesheet scoped to #daftplugAdmin plus its JS) to print a few
 * numbers. Cost is three indexed queries on the plugin's own table.
 */
class DashboardWidget
{
  const WIDGET_ID = 'snapshotify_backups';

  /**
   * Shared per-request registry of dashboard columns already taken by a
   * DaftPlug widget. Plain global rather than a filter because the plugins
   * ship independently and cannot rely on each other's code being present.
   */
  const COLUMN_CLAIM_KEY = 'daftplug_dashboard_columns_claimed';

  /**
   * Columns to try, best first. These map to the four postbox containers
   * WordPress renders on the dashboard.
   *
   * Every DaftPlug plugin wants top-left, so each takes the first column no
   * sibling has claimed yet: install one and it sits top-left; install more
   * and they line up along the top row rather than stacking down column one.
   * Order between them is plugin load order, which is alphabetical.
   *
   * Columns past the user's chosen count aren't hidden — core floats them
   * right so they stack beneath column two — so nothing disappears on a
   * narrower dashboard.
   */
  const WIDGET_COLUMNS = ['normal', 'side', 'column3', 'column4'];

  /** Column claimed for this request, set during registration. */
  private $context = null;

  public function __construct()
  {
    add_action('wp_dashboard_setup', [$this, 'registerWidget']);
    // Promotion runs in its own pass at the very end of the hook. Other
    // plugins (Easy WP SMTP, for one) push their widget to the top from this
    // same hook at the default priority, so whichever runs last wins. Sorting
    // here means we go after everyone else has registered and had their turn.
    add_action('wp_dashboard_setup', [$this, 'promoteWidget'], PHP_INT_MAX);
  }

  public function registerWidget()
  {
    if (!current_user_can('manage_options')) {
      return;
    }

    wp_add_dashboard_widget(self::WIDGET_ID, $this->widgetTitle(), [$this, 'renderWidget'], null, null, $this->claimColumn());
  }

  /**
   * Take the leftmost dashboard column no sibling plugin has claimed yet.
   */
  private function claimColumn()
  {
    if ($this->context !== null) {
      return $this->context;
    }

    $claimed = isset($GLOBALS[self::COLUMN_CLAIM_KEY]) && is_array($GLOBALS[self::COLUMN_CLAIM_KEY]) ? $GLOBALS[self::COLUMN_CLAIM_KEY] : [];

    foreach (self::WIDGET_COLUMNS as $column) {
      if (!in_array($column, $claimed, true)) {
        $claimed[] = $column;
        $GLOBALS[self::COLUMN_CLAIM_KEY] = $claimed;
        $this->context = $column;

        return $column;
      }
    }

    // More DaftPlug widgets than the dashboard has columns: fall back to the
    // first and stack, which is what would have happened without any of this.
    $this->context = self::WIDGET_COLUMNS[0];

    return $this->context;
  }

  /**
   * Promote the widget to the top of the dashboard's left column.
   *
   * Only sets the default order. Once a user drags any dashboard box,
   * WordPress stores a per-user meta-box order and replays it at the 'sorted'
   * priority, ahead of 'core' — an explicit user choice should outrank ours.
   */
  public function promoteWidget()
  {
    global $wp_meta_boxes;

    if ($this->context === null || empty($wp_meta_boxes['dashboard'][$this->context]['core'][self::WIDGET_ID])) {
      return;
    }

    $boxes = $wp_meta_boxes['dashboard'][$this->context]['core'];
    $ours = [self::WIDGET_ID => $boxes[self::WIDGET_ID]];
    unset($boxes[self::WIDGET_ID]);

    $wp_meta_boxes['dashboard'][$this->context]['core'] = array_merge($ours, $boxes);
  }

  private function widgetTitle()
  {
    $title = esc_html__('Snapshotify', 'snapshotify');

    if (Utils::hasActivePro()) {
      $title = esc_html__('Snapshotify Pro', 'snapshotify');
    }

    return $title;
  }

  public function renderWidget()
  {
    $summary = class_exists(Backuper::class) ? Backuper::getSummary() : ['latest' => null, 'running' => null, 'total' => 0, 'size' => 0];

    $this->renderStyles();
    ?>
<div id="snapshotify-dashboard-widget">
  <?php $this->renderStatus($summary); ?>

  <div class="snapshotify-dw-stats">
    <div>
      <span class="snapshotify-dw-stat-value"><?php echo esc_html(number_format_i18n($summary['total'])); ?></span>
      <span class="snapshotify-dw-stat-label"><?php esc_html_e('Backups stored', 'snapshotify'); ?></span>
    </div>
    <div>
      <span class="snapshotify-dw-stat-value"><?php echo esc_html(size_format($summary['size'], 1) ?: '0 B'); ?></span>
      <span class="snapshotify-dw-stat-label"><?php esc_html_e('Total size', 'snapshotify'); ?></span>
    </div>
    <div>
      <span class="snapshotify-dw-stat-value"><?php echo esc_html($this->destinationLabel()); ?></span>
      <span class="snapshotify-dw-stat-label"><?php esc_html_e('Destination', 'snapshotify'); ?></span>
    </div>
  </div>

  <?php $this->renderSchedule(); ?>

  <?php if (!Utils::hasActivePro()): ?>
  <?php $this->renderUpgrade(); ?>
  <?php endif; ?>

  <div class="snapshotify-dw-actions">
    <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=snapshotify-backups')); ?>">
      <?php esc_html_e('Manage backups', 'snapshotify'); ?>
    </a>
    <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=snapshotify-settings')); ?>">
      <?php esc_html_e('Settings', 'snapshotify'); ?>
    </a>
  </div>
</div>
<?php
  }

  /**
   * Headline row: a running job takes precedence over the last completed one,
   * otherwise show how fresh the newest backup is.
   */
  private function renderStatus($summary)
  {
    if ($summary['running']) {
      $isRestore = ($summary['running']->status ?? '') === 'restoring'; ?>
<div class="snapshotify-dw-status is-busy">
  <span class="snapshotify-dw-dot"></span>
  <div>
    <strong><?php echo $isRestore ? esc_html__('Restore in progress', 'snapshotify') : esc_html__('Backup in progress', 'snapshotify'); ?></strong>
    <span><?php echo esc_html($summary['running']->name); ?></span>
  </div>
</div>
<?php return;
    }

    if (!$summary['latest']) { ?>
<div class="snapshotify-dw-status is-warn">
  <span class="snapshotify-dw-dot"></span>
  <div>
    <strong><?php esc_html_e('No backups yet', 'snapshotify'); ?></strong>
    <span><?php esc_html_e('Create your first backup to protect this site.', 'snapshotify'); ?></span>
  </div>
</div>
<?php return;}

    $latest = $summary['latest'];
    $age = $this->backupAge($latest);
    // A month without a backup is stale enough to flag; anything newer reads
    // as healthy. Deliberately loose — a weekly schedule is a common setup.
    $isStale = $age !== null && $age > MONTH_IN_SECONDS;

    if ($age === null) {
      $headline = __('Last backup ready', 'snapshotify');
    } else {
      /* translators: %s: human readable time difference, e.g. "2 hours". */
      $headline = sprintf(__('Last backup %s ago', 'snapshotify'), human_time_diff($this->backupTimestamp($latest)));
    }
    ?>
<div class="snapshotify-dw-status <?php echo $isStale ? 'is-warn' : 'is-ok'; ?>">
  <span class="snapshotify-dw-dot"></span>
  <div>
    <strong><?php echo esc_html($headline); ?></strong>
    <span>
      <?php
      $verification = \DaftPlug\Snapshotify\Features\Backup\Verifier::present(isset($latest->verification) ? $latest->verification : '');
      $verificationLabel = $verification['status'] === 'unchecked' ? '' : $verification['label'];
      $bits = array_filter([$latest->name, Utils::getKindLabel($latest->kind ?? 'manual'), Utils::getLocationLabel($latest->location ?: 'local'), (int) $latest->size > 0 ? size_format((int) $latest->size, 1) : '', $verificationLabel]);
      echo esc_html(implode(' · ', $bits));?>
    </span>
  </div>
</div>
<?php
  }

  /**
   * Next automatic run, or the reason there isn't one.
   *
   * Scheduled backups are premium, so free installs get a plain nudge rather
   * than a cron time. Schedule is a __premium_only class and simply does not
   * exist in free builds, hence the class_exists guard around its constant.
   */
  private function renderSchedule()
  {
    $isPro = Utils::hasActivePro();

    if (!$isPro || !class_exists(Schedule::class)) {
      return;
    }

    $enabled = Utils::getSetting('scheduledBackups') === 'on';
    $next = $enabled ? wp_next_scheduled(Schedule::CRON_HOOK) : false;

    if (!$enabled) {
      $text = __('Automatic backups are off.', 'snapshotify');
    } elseif (!$next) {
      $text = __('Automatic backups are on, but no run is scheduled yet.', 'snapshotify');
    } else {
      /* translators: %s: human readable time difference until the next run, e.g. "6 hours". */
      $text = sprintf(__('Next automatic backup in %s.', 'snapshotify'), human_time_diff(time(), $next));
    }
    ?>
<p class="snapshotify-dw-note"><?php echo esc_html($text); ?></p>
<?php
  }

  /**
   * Where new backups are headed, flagging a cloud target that isn't connected
   * — that silently degrades to local at run time, which is worth surfacing.
   */
  private function destinationLabel()
  {
    $location = Utils::getSetting('backupsLocation') ?: 'local';

    if ($location === 'local' || !class_exists(RemoteStorage::class)) {
      return Utils::getLocationLabel('local');
    }

    $provider = RemoteStorage::forLocation($location);
    if (!$provider || !$provider::isConnected()) {
      /* translators: %s: storage provider name, e.g. "Google Drive". */
      return sprintf(__('%s (offline)', 'snapshotify'), Utils::getLocationLabel($location));
    }

    return Utils::getLocationLabel($location);
  }

  /**
   * Upgrade prompt for free installs.
   *
   * URL comes from the SDK rather than being hardcoded, so it follows the
   * install's licence state and stays routed through the `pricing_url` filter
   * that Admin\UI already points at. For a free install that resolves to the
   * plugin's own page with `?upgradeToPro=true`, which opens the Pro popup.
   */
  private function renderUpgrade()
  {
    $url = \DaftPlug\Snapshotify\snapshotify_pro()->get_upgrade_url(); ?>
<div class="snapshotify-dw-upgrade">
  <p>
    <strong><?php esc_html_e('Never think about backups again', 'snapshotify'); ?></strong>
    <?php esc_html_e('Automatic schedules plus Google Drive, OneDrive and Dropbox storage.', 'snapshotify'); ?>
  </p>
  <a class="button button-primary" href="<?php echo esc_url($url); ?>">
    <?php echo esc_html(Utils::getUpgradeLabel()); ?>
  </a>
</div>
<?php
  }

  private function backupTimestamp($row)
  {
    // created_at is written with current_time('mysql', true), i.e. already UTC.
    // get_date_from_gmt() is the one that parses in UTC; mysql2date() would
    // read it as site-local and skew the age by the timezone offset.
    return (int) get_date_from_gmt($row->created_at, 'U');
  }

  private function backupAge($row)
  {
    $timestamp = $this->backupTimestamp($row);

    return $timestamp > 0 ? max(0, time() - $timestamp) : null;
  }

  /**
   * Self-contained styles. The plugin's admin stylesheet is prefixed with
   * #daftplugAdmin by the build, so none of its utilities apply out here.
   */
  private function renderStyles()
  {
    static $printed = false;
    if ($printed) {
      return;
    }
    $printed = true;?>
<style id="snapshotify-dashboard-widget-styles">
#snapshotify-dashboard-widget .snapshotify-dw-status {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 10px 12px;
  border: 1px solid #dcdcde;
  border-radius: 8px;
}

#snapshotify-dashboard-widget .snapshotify-dw-status strong {
  display: block;
  color: #1d2327;
  font-size: 13px;
}

#snapshotify-dashboard-widget .snapshotify-dw-status span:not(.snapshotify-dw-dot) {
  color: #646970;
  font-size: 12px;
  word-break: break-word;
}

#snapshotify-dashboard-widget .snapshotify-dw-dot {
  flex: 0 0 auto;
  width: 10px;
  height: 10px;
  margin-top: 4px;
  border-radius: 50%;
  background: #c3c4c7;
}

#snapshotify-dashboard-widget .is-ok .snapshotify-dw-dot {
  background: #00cc66;
}

#snapshotify-dashboard-widget .is-warn .snapshotify-dw-dot {
  background: #ffaa33;
}

#snapshotify-dashboard-widget .is-busy .snapshotify-dw-dot {
  background: #155DFC;
  animation: snapshotify-dw-pulse 1.4s ease-in-out infinite;
}

@keyframes snapshotify-dw-pulse {

  0%,
  100% {
    opacity: 1;
  }

  50% {
    opacity: .25;
  }
}

#snapshotify-dashboard-widget .snapshotify-dw-stats {
  display: flex;
  gap: 24px;
  flex-wrap: wrap;
  margin-top: 12px;
  padding-top: 12px;
  border-top: 1px solid #f0f0f1;
}

#snapshotify-dashboard-widget .snapshotify-dw-stat-value {
  display: block;
  font-size: 18px;
  font-weight: 600;
  color: #1d2327;
  line-height: 1.2;
}

#snapshotify-dashboard-widget .snapshotify-dw-stat-label {
  font-size: 12px;
  color: #646970;
}

#snapshotify-dashboard-widget .snapshotify-dw-note {
  margin: 10px 0 0;
  color: #646970;
  font-size: 12px;
}

#snapshotify-dashboard-widget .snapshotify-dw-upgrade {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
  margin-top: 12px;
  padding: 10px 12px;
  border: 1px solid #c3d4fb;
  border-radius: 8px;
  background: #f2f6ff;
}

#snapshotify-dashboard-widget .snapshotify-dw-upgrade p {
  margin: 0;
  font-size: 12px;
  color: #50575e;
}

#snapshotify-dashboard-widget .snapshotify-dw-upgrade strong {
  display: block;
  color: #1d2327;
  font-size: 13px;
}

#snapshotify-dashboard-widget .snapshotify-dw-upgrade .button-primary {
  background: linear-gradient(to right, #7c3aed, #4f46e5);
  border-color: #6d28d9;
  color: #fff;
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
}

#snapshotify-dashboard-widget .snapshotify-dw-upgrade .button-primary:hover,
#snapshotify-dashboard-widget .snapshotify-dw-upgrade .button-primary:focus {
  background: linear-gradient(to right, #6d28d9, #4338ca);
  border-color: #5b21b6;
  color: #fff;
  box-shadow: 0 4px 6px -1px rgb(139 92 246 / 0.3);
}

#snapshotify-dashboard-widget .snapshotify-dw-actions {
  display: flex;
  gap: 8px;
  margin-top: 14px;
}
</style>
<?php
  }
}
