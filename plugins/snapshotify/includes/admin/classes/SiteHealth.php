<?php

namespace DaftPlug\Snapshotify\Admin;

use DaftPlug\Snapshotify\Features\Backup\Backuper;
use DaftPlug\Snapshotify\Features\Backup\Storage;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Site Health tests for the free backup workflow.
 *
 * "Last successful backup" uses a 7 day threshold unless
 * snapshotify_health_backup_max_age_days changes it.
 * "Backup folder" checks that the storage directory is outside the web root
 * or, when it has to live inside one, that the server does not return the
 * archive bytes.
 */
class SiteHealth
{
  const DEFAULT_MAX_AGE_DAYS = 7;

  public function __construct()
  {
    add_filter('site_status_tests', [$this, 'registerTests']);
  }

  public function registerTests($tests)
  {
    if (!is_array($tests)) {
      $tests = [];
    }
    if (!isset($tests['direct']) || !is_array($tests['direct'])) {
      $tests['direct'] = [];
    }

    $tests['direct']['snapshotify_backup_age'] = [
      'label' => __('Last successful Snapshotify backup', 'snapshotify'),
      'test' => [$this, 'testBackupAge'],
    ];
    $tests['direct']['snapshotify_backup_folder'] = [
      'label' => __('Snapshotify backup folder is private', 'snapshotify'),
      'test' => [$this, 'testBackupFolder'],
    ];

    return $tests;
  }

  public function testBackupAge()
  {
    $maxDays = (int) apply_filters('snapshotify_health_backup_max_age_days', self::DEFAULT_MAX_AGE_DAYS);
    $verdict = self::ageVerdict($this->latestCompletedTimestamp(), time(), $maxDays);
    $backupsUrl = admin_url('admin.php?page=snapshotify');
    $actions = '<p><a href="' . esc_url($backupsUrl) . '">' . esc_html__('Open backups', 'snapshotify') . '</a></p>';

    if ($verdict['reason'] === 'none') {
      return $this->result(
        'snapshotify_backup_age',
        'recommended',
        __('No successful backup yet', 'snapshotify'),
        sprintf(
          /* translators: %d: number of days. */
          __('Snapshotify has not recorded a completed backup. Create one so this site can be restored. This test looks for a backup from the last %d days.', 'snapshotify'),
          (int) $verdict['max_days']
        ),
        $actions
      );
    }

    if ($verdict['status'] === 'good') {
      return $this->result(
        'snapshotify_backup_age',
        'good',
        __('The last backup is recent', 'snapshotify'),
        sprintf(
          /* translators: 1: age in days, 2: threshold in days. */
          __('The last successful Snapshotify backup is %1$d days old. This test warns after %2$d days.', 'snapshotify'),
          (int) $verdict['days'],
          (int) $verdict['max_days']
        ),
        $actions
      );
    }

    return $this->result(
      'snapshotify_backup_age',
      'recommended',
      __('The last backup is old', 'snapshotify'),
      sprintf(
        /* translators: 1: age in days, 2: threshold in days. */
        __('The last successful Snapshotify backup is %1$d days old, which is past the %2$d day threshold. Create a new backup, or raise the threshold with the snapshotify_health_backup_max_age_days filter if this site is backed up less often on purpose.', 'snapshotify'),
        (int) $verdict['days'],
        (int) $verdict['max_days']
      ),
      $actions
    );
  }

  public function testBackupFolder()
  {
    try {
      $root = Storage::root();
    } catch (\Throwable $e) {
      return $this->result(
        'snapshotify_backup_folder',
        'recommended',
        __('Backup folder could not be checked', 'snapshotify'),
        __('Snapshotify could not find its backup folder, so this test could not confirm that backups are private.', 'snapshotify')
      );
    }

    $webServed = self::pathIsWebServed($root);
    $guardsOk = self::guardsPresent($root);
    $httpStatus = null;
    $leaks = false;
    if ($webServed) {
      $probe = $this->probePublicUrls($root);
      $httpStatus = $probe['status'];
      $leaks = $probe['leaks'];
    }

    $verdict = self::exposureVerdict($webServed, $guardsOk, $httpStatus, $leaks);

    if ($verdict['reason'] === 'outside') {
      return $this->result(
        'snapshotify_backup_folder',
        'good',
        __('Backup folder is outside the web root', 'snapshotify'),
        __('Snapshotify stores backups outside the directories the web server publishes, so the archives are not available at a public URL.', 'snapshotify')
      );
    }

    if ($verdict['reason'] === 'denied') {
      return $this->result(
        'snapshotify_backup_folder',
        'good',
        __('Backup folder is not publicly readable', 'snapshotify'),
        __('The backup folder is inside a web-served directory, and a request for it was refused. Deny rules are in place. Keeping the folder outside the web root is still safer on servers that ignore .htaccess.', 'snapshotify')
      );
    }

    if ($verdict['reason'] === 'readable') {
      return $this->result(
        'snapshotify_backup_folder',
        'critical',
        __('Backup folder is publicly readable', 'snapshotify'),
        __('A request to the backup folder returned archive bytes or a listing of backup files. Move storage outside the web root with the snapshotify_storage_dir filter or the SNAPSHOTIFY_STORAGE_DIR constant.', 'snapshotify')
      );
    }

    if ($verdict['reason'] === 'unguarded') {
      return $this->result(
        'snapshotify_backup_folder',
        'critical',
        __('Backup folder is missing its deny rules', 'snapshotify'),
        __('The backup folder is inside a web-served directory and its deny rules are missing or incomplete. Snapshotify writes those rules when it creates the folder. Move storage outside the web root if this server does not honor them.', 'snapshotify')
      );
    }

    if ($verdict['reason'] === 'reachable') {
      return $this->result(
        'snapshotify_backup_folder',
        'recommended',
        __('Backup folder answers public requests', 'snapshotify'),
        __('The backup folder is inside a web-served directory. A request reached it, but the response did not include archive bytes. Deny rules are present. Moving the folder outside the web root avoids depending on those rules.', 'snapshotify')
      );
    }

    return $this->result(
      'snapshotify_backup_folder',
      'recommended',
      __('Backup folder privacy was not confirmed over HTTP', 'snapshotify'),
      __('The backup folder is inside a web-served directory and Snapshotify could not complete an HTTP request to it. Deny rules are present. Confirm the server refuses requests for that folder, or move storage outside the web root.', 'snapshotify')
    );
  }

  /**
   * @param int|false|null $latestTimestamp
   * @return array{status:string,reason:string,days:int|null,max_days:int}
   */
  public static function ageVerdict($latestTimestamp, $now, $maxAgeDays)
  {
    $maxAgeDays = (int) $maxAgeDays;
    if ($maxAgeDays < 1) {
      $maxAgeDays = self::DEFAULT_MAX_AGE_DAYS;
    }
    if (!$latestTimestamp) {
      return [
        'status' => 'recommended',
        'reason' => 'none',
        'days' => null,
        'max_days' => $maxAgeDays,
      ];
    }

    $age = max(0, (int) $now - (int) $latestTimestamp);
    $days = (int) floor($age / 86400);
    $recent = $days <= $maxAgeDays;

    return [
      'status' => $recent ? 'good' : 'recommended',
      'reason' => $recent ? 'recent' : 'old',
      'days' => $days,
      'max_days' => $maxAgeDays,
    ];
  }

  /**
   * @param int|null $httpStatus Null when no HTTP check ran.
   * @return array{status:string,reason:string}
   */
  public static function exposureVerdict($webServed, $guardsOk, $httpStatus, $bodyLeaks)
  {
    if (!$webServed) {
      return ['status' => 'good', 'reason' => 'outside'];
    }
    if ($bodyLeaks) {
      return ['status' => 'critical', 'reason' => 'readable'];
    }
    if ($httpStatus !== null && in_array((int) $httpStatus, [401, 403, 404], true)) {
      return ['status' => 'good', 'reason' => 'denied'];
    }
    if (!$guardsOk) {
      return ['status' => 'critical', 'reason' => 'unguarded'];
    }
    if ((int) $httpStatus === 200) {
      return ['status' => 'recommended', 'reason' => 'reachable'];
    }
    return ['status' => 'recommended', 'reason' => 'unchecked'];
  }

  public static function bodyLeaksArchive($body)
  {
    $sample = substr((string) $body, 0, 512);
    if ($sample === '') {
      return false;
    }
    if (strncmp($sample, 'PK', 2) === 0) {
      return true;
    }
    if (strpos($sample, '.zip.php') !== false) {
      return true;
    }
    if (strpos($sample, '__halt_compiler') !== false) {
      return true;
    }
    return false;
  }

  public static function pathIsWebServed($path)
  {
    if (Storage::isWebServedPath($path, Storage::webRoots())) {
      return true;
    }
    if (function_exists('wp_upload_dir')) {
      $uploads = wp_upload_dir();
      if (!empty($uploads['basedir']) && Storage::isInsideRoot($path, $uploads['basedir'])) {
        return true;
      }
    }
    return false;
  }

  public static function guardsPresent($root)
  {
    $root = rtrim(Storage::normalizePath($root), '/');
    foreach ([$root . '/.htaccess', $root . '/archives/.htaccess'] as $htaccess) {
      if (!self::htaccessDeniesAll($htaccess)) {
        return false;
      }
    }
    return is_file($root . '/index.php') && is_file($root . '/archives/index.php');
  }

  public static function htaccessDeniesAll($path)
  {
    if (!is_file($path)) {
      return false;
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the local deny rules Snapshotify wrote. The file is not remote.
    $contents = file_get_contents($path);
    if (!is_string($contents)) {
      return false;
    }
    return strpos($contents, 'Require all denied') !== false && strpos($contents, 'Deny from all') !== false;
  }

  /**
   * @return int|null Unix timestamp, or null when there is no completed backup.
   */
  protected function latestCompletedTimestamp()
  {
    global $wpdb;
    $table = Backuper::tableName();
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Site Health reads the plugin's custom backup table.
    $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
    if ($exists !== $table) {
      return null;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Newest completed backup for Site Health.
    $created = $wpdb->get_var($wpdb->prepare("SELECT created_at FROM %i WHERE status = 'completed' ORDER BY created_at DESC, id DESC LIMIT 1", $table));
    if (!is_string($created) || $created === '') {
      return null;
    }
    $timestamp = strtotime($created . ' GMT');
    return $timestamp ? (int) $timestamp : null;
  }

  /**
   * @return array{status:int|null,leaks:bool}
   */
  protected function probePublicUrls($root)
  {
    $urls = [];
    $archives = rtrim(Storage::normalizePath($root), '/') . '/archives';
    foreach ([$archives, $root] as $path) {
      $url = self::publicUrlForPath($path);
      if ($url !== '') {
        $urls[] = $url;
      }
    }

    $archiveUrl = $this->oneArchiveUrl();
    if ($archiveUrl !== '') {
      $urls[] = $archiveUrl;
    }

    $status = null;
    $leaks = false;
    foreach ($urls as $url) {
      $response = wp_remote_get($url, [
        'timeout' => 5,
        'redirection' => 0,
        'headers' => [
          'Range' => 'bytes=0-511',
        ],
      ]);
      if (is_wp_error($response)) {
        continue;
      }
      $code = (int) wp_remote_retrieve_response_code($response);
      if ($status === null || $code === 200) {
        $status = $code;
      }
      if (self::bodyLeaksArchive(wp_remote_retrieve_body($response))) {
        $leaks = true;
        $status = $code > 0 ? $code : 200;
        break;
      }
    }

    return ['status' => $status, 'leaks' => $leaks];
  }

  protected function oneArchiveUrl()
  {
    global $wpdb;
    $table = Backuper::tableName();
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Picks one local archive to test whether its URL returns bytes.
    $fileName = $wpdb->get_var($wpdb->prepare("SELECT file_name FROM %i WHERE status = 'completed' AND (location = 'local' OR location = '' OR location IS NULL) ORDER BY id DESC LIMIT 1", $table));
    if (!is_string($fileName) || $fileName === '') {
      return '';
    }
    $path = Storage::resolveArchivePath($fileName);
    if ($path === null) {
      return '';
    }
    return self::publicUrlForPath($path);
  }

  public static function publicUrlForPath($path)
  {
    $path = rtrim(Storage::normalizePath($path), '/');
    if ($path === '' || !function_exists('wp_upload_dir')) {
      return '';
    }

    $uploads = wp_upload_dir();
    $basedir = isset($uploads['basedir']) ? rtrim(Storage::normalizePath($uploads['basedir']), '/') : '';
    $baseurl = isset($uploads['baseurl']) ? untrailingslashit($uploads['baseurl']) : '';
    if ($basedir !== '' && $baseurl !== '' && ($path === $basedir || strpos($path, $basedir . '/') === 0)) {
      return $baseurl . substr($path, strlen($basedir));
    }

    if (defined('ABSPATH')) {
      $abs = rtrim(Storage::normalizePath(ABSPATH), '/');
      if ($abs !== '' && ($path === $abs || strpos($path, $abs . '/') === 0)) {
        return untrailingslashit(site_url()) . substr($path, strlen($abs));
      }
    }

    return '';
  }

  protected function result($test, $status, $label, $description, $actions = '')
  {
    return [
      'label' => $label,
      'status' => $status,
      'badge' => [
        'label' => __('Snapshotify', 'snapshotify'),
        'color' => 'blue',
      ],
      'description' => '<p>' . esc_html($description) . '</p>',
      'actions' => $actions,
      'test' => $test,
    ];
  }
}
